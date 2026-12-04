// Recherche de l'établissement : c'est le navigateur de l'étudiant qui interroge OpenStreetMap
// (service Photon, prévu pour les suggestions pendant la frappe). Le serveur reçoit ensuite
// la position choisie dans des champs cachés et n'a plus besoin d'appeler un service extérieur.

document.querySelectorAll('input[data-lieu]').forEach(function (champ) {
    var form = champ.form;
    var liste = form.querySelector('.lieu-liste');
    var etat = form.querySelector('.lieu-etat');
    var lat = form.elements['etab_lat'];
    var lng = form.elements['etab_lng'];
    var ville = form.elements['etab_ville'];
    var adresse = form.elements['etab_adresse'];
    var minuteur = null;
    var numero = 0;

    function afficherEtat(texte, ok) {
        etat.textContent = texte;
        etat.classList.toggle('lieu-ok', ok);
        etat.classList.toggle('lieu-ko', !ok);
    }

    function fermer() {
        liste.hidden = true;
        liste.innerHTML = '';
    }

    function choisir(lieu) {
        champ.value = lieu.nom;
        lat.value = lieu.lat;
        lng.value = lieu.lng;
        ville.value = lieu.ville;
        adresse.value = lieu.adresse;
        fermer();
        afficherEtat('Localisé à ' + (lieu.ville || 'cet endroit'), true);
    }

    function afficher(resultats) {
        liste.innerHTML = '';
        var dejaVus = [];

        resultats.forEach(function (f) {
            var p = f.properties || {};
            var c = f.geometry && f.geometry.coordinates;
            if (!c) { return; }

            var rue = [p.housenumber, p.street].filter(Boolean).join(' ');
            var nom = p.name || rue;
            if (!nom) { return; }
            var lieuVille = p.city || p.district || p.county || p.state || '';
            var detail = [rue !== nom ? rue : '', [p.postcode, lieuVille].filter(Boolean).join(' ')].filter(Boolean).join(', ');

            var cle = nom + '|' + detail;
            if (dejaVus.indexOf(cle) !== -1) { return; }
            dejaVus.push(cle);

            var bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.className = 'lieu-choix';
            var ligneNom = document.createElement('span');
            ligneNom.className = 'lieu-nom';
            ligneNom.textContent = nom;
            var ligneDetail = document.createElement('span');
            ligneDetail.className = 'lieu-detail';
            ligneDetail.textContent = detail || 'France';
            bouton.appendChild(ligneNom);
            bouton.appendChild(ligneDetail);

            // mousedown : on garde le focus dans le champ, sinon la liste se ferme avant le clic
            bouton.addEventListener('mousedown', function (e) { e.preventDefault(); });
            bouton.addEventListener('click', function () {
                choisir({ nom: nom, lat: c[1], lng: c[0], ville: lieuVille, adresse: rue || nom });
            });
            liste.appendChild(bouton);
        });

        if (liste.children.length === 0) {
            fermer();
            afficherEtat('Aucun lieu trouvé : ajoute la ville (ex : « IUT Paris Rives de Seine »).', false);
        } else {
            liste.hidden = false;
            afficherEtat('', true);
        }
    }

    function chercher(texte) {
        var n = ++numero;
        // bbox : France métropolitaine, pour éviter les homonymes à l'étranger
        var url = 'https://photon.komoot.io/api/?limit=6&lang=fr&bbox=-5.5,41.2,9.8,51.3&q=' + encodeURIComponent(texte);
        fetch(url)
            .then(function (reponse) { return reponse.json(); })
            .then(function (donnees) {
                if (n === numero) { afficher(donnees.features || []); }
            })
            .catch(function () {
                if (n === numero) { afficherEtat("Recherche indisponible pour l'instant, réessaie dans un moment.", false); }
            });
    }

    champ.addEventListener('input', function () {
        // Le texte a changé : l'ancienne position ne correspond plus
        lat.value = '';
        lng.value = '';
        ville.value = '';
        adresse.value = '';
        afficherEtat('', true);

        clearTimeout(minuteur);
        var texte = champ.value.trim();
        if (texte.length < 3) {
            numero++;
            fermer();
            return;
        }
        minuteur = setTimeout(function () { chercher(texte); }, 350);
    });

    // Retour dans le champ sans avoir choisi : on repropose les suggestions
    champ.addEventListener('focus', function () {
        var texte = champ.value.trim();
        if (!lat.value && texte.length >= 3) { chercher(texte); }
    });
    champ.addEventListener('blur', fermer);
    champ.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { fermer(); }
    });

    form.addEventListener('submit', function (e) {
        if (!lat.value || !lng.value) {
            e.preventDefault();
            afficherEtat('Choisis ton établissement dans la liste des suggestions.', false);
            champ.focus();
        }
    });
});
