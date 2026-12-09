// Page Groupes : compte à rebours du vote, fenêtres (créer / rejoindre, organiser, proposer)
// et copie du code d'invitation.

// Ajoute un 0 devant les nombres à un chiffre : 7 -> "07".
function deuxChiffres(nombre) {
    if (nombre < 10) {
        return '0' + nombre;
    }
    return '' + nombre;
}

// Écrit le temps restant : "00:42" (minutes:secondes), "1:05:09" au-delà d'une heure, "2 j 4 h" au-delà d'un jour.
function formaterReste(secondes) {
    var jours = Math.floor(secondes / 86400);
    var heures = Math.floor((secondes % 86400) / 3600);
    var minutes = Math.floor((secondes % 3600) / 60);
    var reste = secondes % 60;

    if (jours > 0) {
        return jours + ' j ' + heures + ' h';
    }
    if (heures > 0) {
        return heures + ':' + deuxChiffres(minutes) + ':' + deuxChiffres(reste);
    }
    return deuxChiffres(minutes) + ':' + deuxChiffres(reste);
}

// Compte à rebours "Clôture du vote" : se met à jour chaque seconde,
// puis recharge la page à la fin pour afficher le résultat du vote.
function demarrerCompte() {
    var compte = document.getElementById('gr-compte');
    if (!compte) {
        return;
    }
    var reste = parseInt(compte.dataset.reste, 10);
    var minuteur = null;

    function afficher() {
        if (reste <= 0) {
            compte.textContent = '00:00';
            clearInterval(minuteur);
            setTimeout(function () {
                window.location.reload();
            }, 1500);
            return;
        }
        compte.textContent = formaterReste(reste);
        reste = reste - 1;
    }

    afficher();
    minuteur = setInterval(afficher, 1000);
}

// Contrôle segmenté de la fenêtre "Nouveau groupe" : affiche le formulaire Créer ou Rejoindre.
function montrerOnglet(idOnglet) {
    var boutons = document.querySelectorAll('[data-onglet]');
    for (var i = 0; i < boutons.length; i++) {
        var actif = (boutons[i].dataset.onglet == idOnglet);
        boutons[i].classList.toggle('on', actif);
        document.getElementById(boutons[i].dataset.onglet).hidden = !actif;
    }
}

// Ouvre la fenêtre indiquée par data-ouvrir (et l'onglet indiqué par data-montrer s'il y en a un),
// puis place le curseur dans le premier champ.
function ouvrirFenetre(evenement) {
    var bouton = evenement.currentTarget;
    var fenetre = document.getElementById(bouton.dataset.ouvrir);
    if (!fenetre) {
        return;
    }
    if (bouton.dataset.montrer) {
        montrerOnglet(bouton.dataset.montrer);
    }
    fenetre.showModal();

    var champ = fenetre.querySelector('form:not([hidden]) input:not([type=hidden]), form:not([hidden]) select');
    if (champ) {
        champ.focus();
    }
}

// Ferme la fenêtre qui contient le bouton cliqué (× ou Annuler).
function fermerFenetre(evenement) {
    evenement.currentTarget.closest('dialog').close();
}

// Clic sur le fond sombre autour de la fenêtre : on la ferme.
function clicFond(evenement) {
    if (evenement.target == evenement.currentTarget) {
        evenement.currentTarget.close();
    }
}

// Bouton "Copier" : copie le code d'invitation et affiche "Copié" pendant 2 secondes.
function copierCode() {
    var champ = document.getElementById('gr-code');
    var texte = document.querySelector('#gr-copier span');

    function confirmer() {
        texte.textContent = 'Copié';
        setTimeout(function () {
            texte.textContent = 'Copier';
        }, 2000);
    }

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(champ.value).then(confirmer);
    } else {
        // Ancienne méthode (page servie sans HTTPS)
        champ.select();
        document.execCommand('copy');
        confirmer();
    }
}

// Branche les boutons de la page sur leurs fonctions.
function brancher(selecteur, evenement, fonction) {
    var elements = document.querySelectorAll(selecteur);
    for (var i = 0; i < elements.length; i++) {
        elements[i].addEventListener(evenement, fonction);
    }
}

demarrerCompte();
brancher('[data-ouvrir]', 'click', ouvrirFenetre);
brancher('[data-fermer]', 'click', fermerFenetre);
brancher('dialog.gr-fenetre', 'click', clicFond);
brancher('[data-onglet]', 'click', function (evenement) {
    montrerOnglet(evenement.currentTarget.dataset.onglet);
});
brancher('#gr-copier', 'click', copierCode);
