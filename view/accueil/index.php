<?php
// Page de présentation (visiteur non connecté).
// Styles dans public/asset/css/presentation.css : la compilation Tailwind n'est pas disponible,
// donc les nouvelles classes ne seraient pas générées dans output.css.
// Déjà connecté : la page de présentation ne sert à rien, on va directement au tableau de bord.
// (index.php démarre un ob_start, donc la redirection marche même après l'en-tête.)
if (isset($_SESSION['user_id'])) {
    header('Location: index.php?page=dashboard');
    exit;
}
?>
<link rel="stylesheet" href="public/asset/css/presentation.css?v=1">

<div class="pres">

    <!-- 1. Haut de page -->
    <section class="pres-hero">
        <div class="pres-hero-texte">
            <h1 class="pres-titre">Où manger près du campus, <span>sans exploser ton budget.</span></h1>
            <p class="pres-intro">FoodFinder affiche les restos à quelques minutes à pied de ton établissement, avec leurs prix, et t'aide à choisir seul ou avec tes potes.</p>
            <div class="pres-actions">
                <a href="index.php?page=inscription" class="pres-btn pres-btn-plein">Créer mon compte</a>
                <a href="index.php?page=connexion" class="pres-btn pres-btn-discret">J'ai déjà un compte</a>
            </div>
        </div>

        <!-- Aperçu de la carte Explorer (illustration) -->
        <div class="pres-apercu" aria-hidden="true">
            <svg class="pres-rues" viewBox="0 0 400 300" preserveAspectRatio="xMidYMid slice">
                <path d="M-10 70 L410 40 M-10 190 L410 220 M60 -10 L110 310 M250 -10 L210 310 M330 -10 L370 310" stroke="#2a2a31" stroke-width="14" fill="none"/>
                <path d="M-10 130 L410 135 M150 -10 L170 310" stroke="#222228" stroke-width="7" fill="none"/>
                <rect x="300" y="10" width="80" height="55" rx="10" fill="#16241a"/>
            </svg>
            <span class="pres-zone"></span>
            <span class="pres-campus" style="left:50%;top:40%"></span>
            <span class="pres-prix" style="left:24%;top:20%">7 €</span>
            <span class="pres-prix pres-prix-on" style="left:66%;top:22%">9 €</span>
            <span class="pres-prix" style="left:34%;top:56%">12 €</span>
            <span class="pres-prix" style="left:80%;top:50%">6 €</span>
            <span class="pres-prix" style="left:13%;top:43%">10 €</span>
            <div class="pres-fiche">
                <span class="pres-fiche-nom">Ton prochain resto</span>
                <span class="pres-fiche-detail">6 min à pied · 9 € · ouvert</span>
            </div>
        </div>
    </section>

    <!-- 2. Les fonctions -->
    <section class="pres-section">
        <h2 class="pres-h2">Ce que tu peux faire</h2>
        <div class="pres-grille">
            <article class="pres-carte">
                <span class="pres-icone">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m15.8 8.2-2.3 5.3-5.3 2.3 2.3-5.3z"/></svg>
                </span>
                <h3>Explorer</h3>
                <p>Les restos autour de ton campus sur une carte, avec le temps de marche. Filtre par prix, halal ou ouvert maintenant.</p>
            </article>
            <article class="pres-carte">
                <span class="pres-icone">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2.4"/><path d="M12 3v6.6M12 14.4V21M3 12h6.6M14.4 12H21M5.6 5.6l4.7 4.7M13.7 13.7l4.7 4.7"/></svg>
                </span>
                <h3>Roulette</h3>
                <p>Tu hésites entre plusieurs adresses ? Mets-les dans la roulette, ou laisse-la tirer au hasard parmi les restos proches.</p>
            </article>
            <article class="pres-carte">
                <span class="pres-icone">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="18" height="14" rx="3"/><path d="M3 10h18M16 15h2M6 6l9-3 1.5 3"/></svg>
                </span>
                <h3>Budget</h3>
                <p>Fixe ce que tu veux dépenser en resto chaque mois, note tes repas et vois ce qu'il te reste jusqu'à la fin du mois.</p>
            </article>
            <article class="pres-carte">
                <span class="pres-icone">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.3-5.5 6.5-5.5s5.9 1.9 6.5 5.5M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c2 .7 3.2 2.5 3.5 5.2"/></svg>
                </span>
                <h3>Vote de groupe</h3>
                <p>Chacun vote pour un resto avant la fin du compte à rebours. En cas d'égalité, la roulette départage.</p>
            </article>
        </div>
    </section>

    <!-- 3. Comment ça marche -->
    <section class="pres-section">
        <h2 class="pres-h2">Comment ça marche</h2>
        <ol class="pres-etapes">
            <li>
                <span class="pres-num">1</span>
                <h3>Inscris-toi</h3>
                <p>Indique ton établissement et choisis-le dans la liste des suggestions.</p>
            </li>
            <li>
                <span class="pres-num">2</span>
                <h3>On place ton campus</h3>
                <p>La carte s'ouvre directement autour de ton école, avec les restos à portée de pied.</p>
            </li>
            <li>
                <span class="pres-num">3</span>
                <h3>Choisis</h3>
                <p>Seul avec la roulette, ou à plusieurs avec un vote de groupe.</p>
            </li>
        </ol>
    </section>

    <!-- 4. Rappel -->

    <section class="pres-rappel">
        <h2>Tu manges où ce midi ?</h2>
        <a href="index.php?page=inscription" class="pres-btn pres-btn-plein">Créer mon compte</a>
    </section>

    <footer class="pres-pied">
        <span>FoodFinder · projet BTS SIO</span>
        <span>Données des restos © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">contributeurs OpenStreetMap</a></span>
    </footer>
</div>
