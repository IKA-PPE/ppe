// Le serveur n'a pas pu joindre OpenStreetMap (hébergeur qui bloque, Overpass qui refuse…).
// Le navigateur de l'étudiant cherche donc les restos à sa place, les envoie au serveur
// (qui les garde en base 7 jours pour tout le campus), puis recharge la page.

(function () {
    var bloc = document.getElementById('restos-a-charger');
    if (!bloc) { return; }
    var zone = JSON.parse(bloc.textContent);

    // Une seule tentative par minute et par zone, pour ne jamais recharger en boucle
    var marque = 'restos-' + zone.cle;
    var derniere = Number(sessionStorage.getItem(marque) || 0);
    if (Date.now() - derniere < 60000) { return; }
    sessionStorage.setItem(marque, String(Date.now()));

    var avis = document.createElement('div');
    avis.setAttribute('role', 'status');
    avis.style.cssText = 'position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:9999;'
        + 'padding:12px 18px;border-radius:14px;background:#1c1c21;border:1px solid rgba(255,255,255,.12);'
        + 'color:#f5f5f7;font-size:14px;box-shadow:0 12px 30px rgba(0,0,0,.5);max-width:90vw;';
    avis.textContent = 'Recherche des restos autour de toi…';
    document.body.appendChild(avis);

    var serveurs = ['https://overpass-api.de/api/interpreter', 'https://overpass.openstreetmap.fr/api/interpreter'];
    var tagsUtiles = ['name', 'amenity', 'cuisine', 'opening_hours', 'addr:housenumber', 'addr:street', 'diet:halal', 'diet:vegan'];

    function essayer(i) {
        if (i >= serveurs.length) { return Promise.reject(new Error('overpass')); }
        return fetch(serveurs[i], { method: 'POST', body: new URLSearchParams({ data: zone.requete }) })
            .then(function (reponse) {
                if (!reponse.ok) { throw new Error('http'); }
                return reponse.json();
            })
            .then(function (donnees) {
                if (!Array.isArray(donnees.elements) || donnees.remark) { throw new Error('incomplet'); }
                return donnees.elements;
            })
            .catch(function () { return essayer(i + 1); });
    }

    // On n'envoie au serveur que ce qui sert (position et quelques tags)
    function compacter(elements) {
        return elements.map(function (el) {
            var tags = {};
            tagsUtiles.forEach(function (t) { if (el.tags && el.tags[t]) { tags[t] = el.tags[t]; } });
            return {
                type: el.type,
                id: el.id,
                lat: el.lat !== undefined ? el.lat : (el.center && el.center.lat),
                lon: el.lon !== undefined ? el.lon : (el.center && el.center.lon),
                tags: tags
            };
        });
    }

    essayer(0)
        .then(function (elements) {
            var corps = new URLSearchParams({ cle: zone.cle, elements: JSON.stringify(compacter(elements)) });
            return fetch('controller/restosController.php', { method: 'POST', body: corps, credentials: 'same-origin' });
        })
        .then(function (reponse) { return reponse.json(); })
        .then(function (resultat) {
            if (!resultat || !resultat.ok) { throw new Error('serveur'); }
            avis.textContent = resultat.nb + ' restos trouvés, mise à jour…';
            window.location.reload();
        })
        .catch(function () {
            avis.textContent = "OpenStreetMap ne répond pas pour l'instant. Réessaie dans quelques minutes.";
            avis.style.borderColor = 'rgba(255,69,58,.5)';
        });
})();
