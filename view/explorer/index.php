<?php include('controller/explorerController.php'); ?>
<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css">
<link rel="stylesheet" href="public/asset/css/explorer.css?v=12">

<div class="ex">
    <!-- Colonne de gauche : filtres et liste des restaurants -->
    <section class="liste">
        <h1>Autour de moi</h1>

        <div class="modes">
            <a href="index.php?page=explorer" class="<?= !$maPosition ? 'on' : '' ?>">Mon établissement</a>
            <button type="button" id="position" class="<?= $maPosition ? 'on' : '' ?>">Ma position</button>
        </div>

        <p class="sous">
            <?php if ($depart) { echo texte($depart['nom']) . ' · '; } ?>
            <?= $nombre ?> resto<?= $nombre > 1 ? 's' : '' ?> à moins de 15 min
        </p>

        <?php if ($message !== '') { ?>
            <p class="message"><?= texte($message) ?></p>
        <?php } ?>

        <form action="index.php" method="get">
            <input type="hidden" name="page" value="explorer">
            <?php if ($maPosition) { ?>
                <input type="hidden" name="lat" value="<?= $depart['lat'] ?>">
                <input type="hidden" name="lng" value="<?= $depart['lng'] ?>">
            <?php } ?>
            <button type="submit" hidden></button>

            <div class="recherche">
                <input type="search" name="q" value="<?= texte($recherche) ?>" placeholder="Resto, cuisine, plat...">
            </div>

            <div class="filtres">
                <?php foreach ($filtresPrincipaux as $nom => $label) { ?>
                    <label class="<?= $filtresActifs[$nom] ? 'on' : '' ?>">
                        <input type="checkbox" name="<?= $nom ?>" <?= $filtresActifs[$nom] ? 'checked' : '' ?> onchange="this.form.submit()">
                        <?= $label ?>
                    </label>
                <?php } ?>
            </div>

            <details <?= $plusOuvert ? 'open' : '' ?>>
                <summary>Plus de filtres</summary>
                <div class="filtres">
                    <?php foreach ($filtresPlus as $nom => $label) { ?>
                        <label class="<?= $filtresActifs[$nom] ? 'on' : '' ?>">
                            <input type="checkbox" name="<?= $nom ?>" <?= $filtresActifs[$nom] ? 'checked' : '' ?> onchange="this.form.submit()">
                            <?= $label ?>
                        </label>
                    <?php } ?>
                </div>
            </details>
        </form>

        <div class="tri">
            <span>Trier par <b>distance</b></span>
            <span><?= $nombre ?> résultat<?= $nombre > 1 ? 's' : '' ?></span>
        </div>

        <?php if ($nombre === 0 && $message === '') { ?>
            <p class="message">Aucun restaurant trouvé.</p>
        <?php } ?>

        <?php foreach ($restaurants as $resto) { ?>
            <article class="item" id="row-<?= texte($resto['id']) ?>">
                <a class="ouvrir" href="#" data-id="<?= texte($resto['id']) ?>">
                    <span class="av c<?= $resto['couleur'] ?>"><?= texte($resto['sigle']) ?></span>
                    <span class="infos">
                        <b><?= texte($resto['nom']) ?></b>
                        <span class="meta"><?= $resto['min'] ?> min · <?= distance($resto['metres']) ?> · <?= $resto['euro'] ?></span>
                        <?php if ($resto['connu'] && $resto['ouvert']) { ?><span class="tag">Ouvert</span><?php } ?>
                        <?php if ($resto['halal']) { ?><span class="tag">Halal</span><?php } ?>
                        <?php if ($resto['vege']) { ?><span class="tag">Végé</span><?php } ?>
                    </span>
                </a>
                <form method="post">
                    <input type="hidden" name="id_resto" value="<?= texte($resto['id']) ?>">
                    <button class="plus <?= $resto['dans'] ? 'dans' : '' ?>" type="submit"><?= $resto['dans'] ? '✓' : '+' ?></button>
                </form>
            </article>
        <?php } ?>
    </section>

    <!-- Colonne de droite : carte interactive -->
    <section class="zone">
        <div id="carte"></div>

        <div class="controles-carte">
            <button id="zoom-plus" type="button" title="Zoomer">+</button>
            <button id="zoom-moins" type="button" title="Dézoomer">−</button>
            <button id="ici" class="btn-centre" type="button" title="Recentrer">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="3 11 22 2 13 21 11 13 3 11"/></svg>
            </button>
        </div>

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

        <div class="bas">
            <?php foreach (array_slice($restosRoulette, 0, 3) as $resto) { ?>
                <b class="c<?= $resto['couleur'] ?>"><?= texte($resto['sigle']) ?></b>
            <?php } ?>
            <span><?= count($restosRoulette) ?> resto<?= count($restosRoulette) > 1 ? 's' : '' ?> dans ta roulette</span>
            <a href="index.php?page=roulette">Lancer</a>
        </div>
    </section>
</div>

<?php if ($depart) { ?>
    <script id="donnees-explorer" type="application/json"><?= json_encode(['depart' => $depart, 'restaurants' => $restaurants], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS) ?></script>
    <script src="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.js"></script>
<?php } ?>
<script src="public/asset/js/explorer.js?v=12"></script>
