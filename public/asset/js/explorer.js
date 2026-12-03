// Script de la page Explorer : géolocalisation, carte et fiche restaurant

var carte = null;
var depart = null;
var restaurants = [];
var restoParId = {};
var bulles = {};
var maxBulles = 8; // On affiche 8 bulles au départ pour garder la carte lisible

// 1. Bouton "Ma position" : récupère les coordonnées GPS du navigateur
var btnPosition = document.getElementById('position');
if (btnPosition) {
    btnPosition.onclick = function () {
        if (!navigator.geolocation) {
            alert("La géolocalisation n'est pas supportée par ce navigateur.");
            return;
        }
        btnPosition.textContent = 'Localisation...';
        // enableHighAccuracy: false utilise le Wi-Fi/réseau (immédiat) et maximumAge garde la position 5 min en cache
        navigator.geolocation.getCurrentPosition(
            function (pos) {
                window.location.href = 'index.php?page=explorer&lat=' + pos.coords.latitude + '&lng=' + pos.coords.longitude;
            },
            function () {
                btnPosition.textContent = 'Ma position';
                alert("Impossible de récupérer ta position. Vérifie les autorisations du navigateur.");
            },
            { enableHighAccuracy: false, maximumAge: 300000, timeout: 5000 }
        );
    };
}

// 2. Initialisation de la carte si on a un point de départ
var blocDonnees = document.getElementById('donnees-explorer');
if (blocDonnees) {
    initialiserCarte(JSON.parse(blocDonnees.textContent));
}

function initialiserCarte(donnees) {
    depart = donnees.depart;
    restaurants = donnees.restaurants;

    for (var i = 0; i < restaurants.length; i++) {
        restoParId[restaurants[i].id] = restaurants[i];
    }

    carte = new maplibregl.Map({
        container: 'carte',
        style: 'https://tiles.openfreemap.org/styles/fiord',
        center: [depart.lng, depart.lat],
        zoom: 15
    });

    carte.dragRotate.disable();

    // Boutons + / - / recentrer sur la carte
    document.getElementById('zoom-plus').onclick = function () { carte.zoomIn(); };
    document.getElementById('zoom-moins').onclick = function () { carte.zoomOut(); };
    document.getElementById('ici').onclick = cadrerCarte;

    carte.on('load', function () {
        carte.resize();

        // Marqueur bleu pour l'établissement ou la position de l'étudiant
        var elDepart = document.createElement('div');
        elDepart.className = 'nous';
        elDepart.innerHTML = '<div class="point"></div><div class="campus"></div>';
        elDepart.querySelector('.campus').textContent = depart.nom;
        new maplibregl.Marker({ element: elDepart }).setLngLat([depart.lng, depart.lat]).addTo(carte);

        // Bulles de prix pour les restaurants les plus proches
        for (var i = 0; i < restaurants.length && i < maxBulles; i++) {
            creerBulle(restaurants[i]);
        }

        // Cadrage sur le point de départ et les restaurants proches
        cadrerCarte();

        if (restaurants.length > 0) {
            ouvrirFiche(restaurants[0], false);
        }
    });

    window.addEventListener('resize', function () {
        carte.resize();
    });

    document.getElementById('fermer').onclick = function () {
        document.getElementById('fiche').style.display = 'none';
    };

    // Clic sur un restaurant dans la colonne de gauche
    document.querySelector('.liste').onclick = function (e) {
        var lien = e.target.closest('.ouvrir');
        if (lien) {
            e.preventDefault();
            ouvrirFiche(restoParId[lien.getAttribute('data-id')], true);
        }
    };
}

// Centre la carte pour voir le point de départ et les restaurants autour
function cadrerCarte() {
    var zone = new maplibregl.LngLatBounds([depart.lng, depart.lat], [depart.lng, depart.lat]);
    for (var i = 0; i < restaurants.length && i < maxBulles; i++) {
        zone.extend([restaurants[i].lng, restaurants[i].lat]);
    }
    carte.fitBounds(zone, {
        padding: { top: 170, bottom: 90, left: 70, right: 70 },
        maxZoom: 15.8
    });
}

// Ajoute une bulle de prix sur la carte pour un restaurant
function creerBulle(resto) {
    var bouton = document.createElement('button');
    bouton.type = 'button';
    bouton.className = 'bulle';
    bouton.textContent = resto.euro;
    bouton.onclick = function () {
        ouvrirFiche(resto, true);
    };

    bulles[resto.id] = new maplibregl.Marker({ element: bouton, anchor: 'bottom' })
        .setLngLat([resto.lng, resto.lat])
        .addTo(carte);
}

// Formate les mètres en "350 m" ou "1,2 km"
function formaterDistance(metres) {
    if (metres < 1000) {
        return metres + ' m';
    }
    return (metres / 1000).toFixed(1).replace('.', ',') + ' km';
}

// Affiche la fiche d'un restaurant et met sa bulle en surbrillance
function ouvrirFiche(resto, deplacerCarte) {
    if (!resto) {
        return;
    }

    if (!bulles[resto.id]) {
        creerBulle(resto);
    }

    // On retire l'état actif des autres bulles et lignes
    document.querySelectorAll('.bulle.on, .item.on').forEach(function (el) {
        el.classList.remove('on');
    });

    var bulle = bulles[resto.id].getElement();
    bulle.classList.add('on');
    bulle.parentElement.style.zIndex = '8';

    var ligne = document.getElementById('row-' + resto.id);
    if (ligne) {
        ligne.classList.add('on');
        if (deplacerCarte) {
            ligne.scrollIntoView({ block: 'nearest' });
        }
    }

    // Si l'utilisateur a cliqué sur le resto, on cadre entre le départ et ce resto
    if (deplacerCarte) {
        var zone = new maplibregl.LngLatBounds([depart.lng, depart.lat], [depart.lng, depart.lat]);
        zone.extend([resto.lng, resto.lat]);
        carte.fitBounds(zone, {
            padding: { top: 170, bottom: 90, left: 90, right: 90 },
            maxZoom: 16.2
        });
    }

    // Remplissage des textes de la fiche
    var sigle = document.getElementById('fiche-sigle');
    sigle.textContent = resto.sigle;
    sigle.className = 'av c' + resto.couleur;

    var infosMarche = resto.min + ' min à pied · ' + formaterDistance(resto.metres);
    if (resto.horaire_connu && resto.ouvert) {
        infosMarche += ' · Ouvert';
    }

    document.getElementById('fiche-nom').textContent = resto.nom;
    document.getElementById('fiche-min').textContent = infosMarche;
    document.getElementById('fiche-detail').textContent = resto.rue ? (resto.euro + ' · ' + resto.rue) : resto.euro;

    // Liens Google Maps (fiche et itinéraire à pied depuis le point de départ)
    var rechercheMaps = encodeURIComponent(resto.nom + ' ' + resto.rue);
    document.getElementById('fiche-voir').href = 'https://www.google.com/maps/search/?api=1&query=' + rechercheMaps;
    document.getElementById('fiche-aller').href = 'https://www.google.com/maps/dir/?api=1&travelmode=walking'
        + '&origin=' + depart.lat + ',' + depart.lng
        + '&destination=' + resto.lat + ',' + resto.lng;

    document.getElementById('fiche').style.display = 'block';
}
