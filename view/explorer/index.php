<?php include('controller/explorerController.php'); ?>
<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css">
<link rel="stylesheet" href="public/asset/css/explorer.css?v=11">

<div class="ex">

    <!-- Colonne de gauche : recherche, filtres et liste des restaurants -->
    <section class="liste">
        <h1>Autour de moi</h1>

        <!-- Choix du point de départ : établissement ou position GPS -->
        <div class="modes">
            <a href="index.php?page=explorer" class="<?php if (!$maPosition) { echo 'on'; } ?>">Mon établissement</a>
            <button type="button" id="position" class="<?php if ($maPosition) { echo 'on'; } ?>">Ma position</button>
        </div>

        <p class="sous">
            <?php if ($depart) { echo texte($depart['nom']) . ' · '; } ?>
            <?php echo $nombre; ?> resto<?php if ($nombre > 1) { echo 's'; } ?> à moins de 15 min
        </p>

        <?php if ($message != '') { ?>
            <p class="message"><?php echo texte($message); ?></p>
        <?php } ?>

        <!-- Formulaire GET pour la recherche et les filtres -->
        <form action="index.php" method="get">
            <input type="hidden" name="page" value="explorer">
            <?php if ($maPosition) { ?>
                <input type="hidden" name="lat" value="<?php echo $depart['lat']; ?>">
                <input type="hidden" name="lng" value="<?php echo $depart['lng']; ?>">
            <?php } ?>
            <button type="submit" hidden></button>

            <div class="recherche">
                <input type="search" name="q" value="<?php echo texte($recherche); ?>" placeholder="Resto, cuisine, plat...">
            </div>

            <div class="filtres">
                <?php foreach ($filtresPrincipaux as $nomFiltre => $texteFiltre) { ?>
                    <label class="<?php if ($filtresActifs[$nomFiltre]) { echo 'on'; } ?>">
                        <input type="checkbox" name="<?php echo $nomFiltre; ?>" <?php if ($filtresActifs[$nomFiltre]) { echo 'checked'; } ?> onchange="this.form.submit()">
                        <?php echo $texteFiltre; ?>
                    </label>
                <?php } ?>
            </div>

            <details <?php if ($plusOuvert) { echo 'open'; } ?>>
                <summary>Plus de filtres</summary>
                <div class="filtres">
                    <?php foreach ($filtresPlus as $nomFiltre => $texteFiltre) { ?>
                        <label class="<?php if ($filtresActifs[$nomFiltre]) { echo 'on'; } ?>">
                            <input type="checkbox" name="<?php echo $nomFiltre; ?>" <?php if ($filtresActifs[$nomFiltre]) { echo 'checked'; } ?> onchange="this.form.submit()">
                            <?php echo $texteFiltre; ?>
                        </label>
                    <?php } ?>
                </div>
            </details>
        </form>

        <div class="tri">
            <span>Trier par <b>distance</b></span>
            <span><?php echo $nombre; ?> résultat<?php if ($nombre > 1) { echo 's'; } ?></span>
        </div>

        <?php if ($nombre == 0 && $message == '') { ?>
            <p class="message">Aucun restaurant trouvé.</p>
        <?php } ?>

        <!-- Liste des restaurants -->
        <?php foreach ($restaurants as $resto) { ?>
            <article class="item" id="row-<?php echo texte($resto['id']); ?>">
                <a class="ouvrir" href="#" data-id="<?php echo texte($resto['id']); ?>">
                    <span class="av c<?php echo $resto['couleur']; ?>"><?php echo texte($resto['sigle']); ?></span>
                    <span class="infos">
                        <b><?php echo texte($resto['nom']); ?></b>
                        <span class="meta"><?php echo $resto['min']; ?> min · <?php echo distance($resto['metres']); ?> · <?php echo $resto['euro']; ?></span>
                        <?php if ($resto['horaire_connu'] && $resto['ouvert']) { ?><span class="tag">Ouvert</span><?php } ?>
                        <?php if ($resto['halal']) { ?><span class="tag">Halal</span><?php } ?>
                        <?php if ($resto['vege']) { ?><span class="tag">Végé</span><?php } ?>
                    </span>
                </a>

                <!-- Formulaire POST pour ajouter ou retirer le resto de la roulette -->
                <form method="post">
                    <input type="hidden" name="id_resto" value="<?php echo texte($resto['id']); ?>">
                    <button class="plus <?php if ($resto['dans_roulette']) { echo 'dans'; } ?>" type="submit">
                        <?php echo $resto['dans_roulette'] ? '✓' : '+'; ?>
                    </button>
                </form>
            </article>
        <?php } ?>
    </section>

    <!-- Colonne de droite : carte interactive -->
    <section class="zone">
        <div id="carte"></div>

        <!-- Boutons de zoom et recentrage à droite de la carte -->
        <div class="controles-carte">
            <button id="zoom-plus" type="button" title="Zoomer">+</button>
            <button id="zoom-moins" type="button" title="Dézoomer">−</button>
            <button id="ici" class="btn-centre" type="button" title="Recentrer la carte">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="3 11 22 2 13 21 11 13 3 11"/></svg>
            </button>
        </div>

        <!-- Fiche centrée affichée quand on clique sur un restaurant -->
        <div class="fiche" id="fiche">
            <button class="fermer" id="fermer" type="button">×</button>
            <div class="haut">
                <span class="av" id="fiche-sigle"></span>
                <div class="fiche-texte">
                    <b id="fiche-nom"></b>
                    <div class="vert" id="fiche-min"></div>
                    <div class="detail" id="fiche-detail"></div>
                </div>
            </div>
            <div class="btns">
                <a class="voir" id="fiche-voir" target="_blank" rel="noopener">Voir la fiche</a>
                <a class="aller" id="fiche-aller" target="_blank" rel="noopener">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="3 11 22 2 13 21 11 13 3 11"/></svg>
                    Y aller
                </a>
            </div>
        </div>

        <!-- Barre du bas : accès rapide à la roulette -->
        <div class="bas">
            <?php foreach (array_slice($restosRoulette, 0, 3) as $resto) { ?>
                <b class="c<?php echo $resto['couleur']; ?>"><?php echo texte($resto['sigle']); ?></b>
            <?php } ?>
            <span><?php echo count($restosRoulette); ?> resto<?php if (count($restosRoulette) > 1) { echo 's'; } ?> dans ta roulette</span>
            <a href="index.php?page=roulette">Lancer</a>
        </div>
    </section>
</div>

<?php if ($depart) { ?>
    <script id="donnees-explorer" type="application/json"><?php echo json_encode(array('depart' => $depart, 'restaurants' => $restaurants), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS); ?></script>
    <script src="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.js"></script>
<?php } ?>
<script src="public/asset/js/explorer.js?v=10"></script>
