// Script Explorer : géolocalisation, carte MapLibre et fiche restaurant

var carte = null;
var depart = null;
var restaurants = [];
var restoParId = {};
var bulles = {};
var maxBulles = 8;

// Bouton "Ma position" : récupère la position Wi-Fi/GPS rapidement
var btnPosition = document.getElementById('position');
if (btnPosition) {
    btnPosition.onclick = function () {
        if (!navigator.geolocation) {
            alert("Géolocalisation non supportée.");
            return;
        }
        btnPosition.textContent = 'Localisation...';
        navigator.geolocation.getCurrentPosition(
            function (pos) {
                window.location.href = 'index.php?page=explorer&lat=' + pos.coords.latitude + '&lng=' + pos.coords.longitude;
            },
            function () {
                btnPosition.textContent = 'Ma position';
                alert("Position introuvable. Autorise la localisation dans le navigateur.");
            },
            { enableHighAccuracy: false, maximumAge: 300000, timeout: 5000 }
        );
    };
}

// Initialisation de la carte
var blocDonnees = document.getElementById('donnees-explorer');
if (blocDonnees) {
    var donnees = JSON.parse(blocDonnees.textContent);
    depart = donnees.depart;
    restaurants = donnees.restaurants;
    restaurants.forEach(function (r) { restoParId[r.id] = r; });

    carte = new maplibregl.Map({
        container: 'carte',
        style: 'https://tiles.openfreemap.org/styles/fiord',
        center: [depart.lng, depart.lat],
        zoom: 15
    });
    carte.dragRotate.disable();

    document.getElementById('zoom-plus').onclick = function () { carte.zoomIn(); };
    document.getElementById('zoom-moins').onclick = function () { carte.zoomOut(); };
    document.getElementById('ici').onclick = cadrerCarte;
    document.getElementById('fermer').onclick = function () { document.getElementById('fiche').style.display = 'none'; };

    carte.on('load', function () {
        carte.resize();

        var elDepart = document.createElement('div');
        elDepart.className = 'nous';
        elDepart.innerHTML = '<div class="point"></div><div class="campus"></div>';
        elDepart.querySelector('.campus').textContent = depart.nom;
        new maplibregl.Marker({ element: elDepart }).setLngLat([depart.lng, depart.lat]).addTo(carte);

        restaurants.slice(0, maxBulles).forEach(creerBulle);
        cadrerCarte();
        if (restaurants.length > 0) {
            ouvrirFiche(restaurants[0], false);
        }
    });

    window.addEventListener('resize', function () { carte.resize(); });

    document.querySelector('.liste').onclick = function (e) {
        var lien = e.target.closest('.ouvrir');
        if (lien) {
            e.preventDefault();
            ouvrirFiche(restoParId[lien.getAttribute('data-id')], true);
        }
    };
}

function cadrerCarte() {
    var zone = new maplibregl.LngLatBounds([depart.lng, depart.lat], [depart.lng, depart.lat]);
    restaurants.slice(0, maxBulles).forEach(function (r) { zone.extend([r.lng, r.lat]); });
    carte.fitBounds(zone, { padding: { top: 170, bottom: 90, left: 70, right: 70 }, maxZoom: 15.8 });
}

function creerBulle(resto) {
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'bulle';
    btn.textContent = resto.euro;
    btn.onclick = function () { ouvrirFiche(resto, true); };
    bulles[resto.id] = new maplibregl.Marker({ element: btn, anchor: 'bottom' }).setLngLat([resto.lng, resto.lat]).addTo(carte);
}

function ouvrirFiche(resto, deplacer) {
    if (!resto) { return; }
    if (!bulles[resto.id]) { creerBulle(resto); }

    document.querySelectorAll('.bulle.on, .item.on').forEach(function (el) { el.classList.remove('on'); });
    var bulle = bulles[resto.id].getElement();
    bulle.classList.add('on');
    bulle.parentElement.style.zIndex = '8';

    var ligne = document.getElementById('row-' + resto.id);
    if (ligne) {
        ligne.classList.add('on');
        if (deplacer) { ligne.scrollIntoView({ block: 'nearest' }); }
    }

    if (deplacer) {
        var zone = new maplibregl.LngLatBounds([depart.lng, depart.lat], [depart.lng, depart.lat]);
        zone.extend([resto.lng, resto.lat]);
        carte.fitBounds(zone, { padding: { top: 170, bottom: 90, left: 90, right: 90 }, maxZoom: 16.2 });
    }

    var dist = resto.metres < 1000 ? resto.metres + ' m' : (resto.metres / 1000).toFixed(1).replace('.', ',') + ' km';
    var sigle = document.getElementById('fiche-sigle');
    sigle.textContent = resto.sigle;
    sigle.className = 'av c' + resto.couleur;

    document.getElementById('fiche-nom').textContent = resto.nom;
    document.getElementById('fiche-min').textContent = resto.min + ' min à pied · ' + dist + (resto.connu && resto.ouvert ? ' · Ouvert' : '');
    document.getElementById('fiche-detail').textContent = resto.rue ? resto.euro + ' · ' + resto.rue : resto.euro;
    document.getElementById('fiche-voir').href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(resto.nom + ' ' + resto.rue);
    document.getElementById('fiche-aller').href = 'https://www.google.com/maps/dir/?api=1&travelmode=walking&origin=' + depart.lat + ',' + depart.lng + '&destination=' + resto.lat + ',' + resto.lng;
    document.getElementById('fiche').style.display = 'block';
}
