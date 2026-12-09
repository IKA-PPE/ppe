<?php include_once(__DIR__ . '/../../controller/GroupeController.php'); ?>
<div class="gr">

    <?php if ($flash) { ?>
        <p class="gr-flash <?php if ($flash['type'] == 'erreur') { echo 'gr-flash-erreur'; } else { echo 'gr-flash-succes'; } ?>"><?php echo texte($flash['message']); ?></p>
    <?php } ?>

    <div class="gr-grille">

        <!-- Colonne 1 : mes groupes -->
        <aside class="gr-carte gr-groupes">
            <h2>Mes groupes</h2>

            <?php if (count($mesGroupes) == 0) { ?>
                <p class="gr-discret">Tu n'as encore aucun groupe.</p>
            <?php } ?>

            <ul>
                <?php foreach ($mesGroupes as $g) { ?>
                    <li>
                        <a class="gr-groupe <?php if ($groupe && $g['id'] == $groupe['id']) { echo 'on'; } ?>" href="index.php?page=groupes&amp;groupe=<?php echo $g['id']; ?>">
                            <span class="gr-tuile gr-g<?php echo $g['couleur']; ?>"><?php echo texte($g['sigle']); ?></span>
                            <span class="gr-groupe-texte">
                                <b><?php echo texte($g['nom']); ?></b>
                                <small class="<?php if ($g['enCours']) { echo 'gr-orange'; } ?>"><?php echo texte($g['sousTitre']); ?></small>
                            </span>
                            <?php if ($g['enCours']) { ?>
                                <span class="gr-point"></span>
                            <?php } ?>
                        </a>
                    </li>
                <?php } ?>
            </ul>

            <button type="button" class="gr-bouton gr-bouton-gris gr-bas" data-ouvrir="fenetre-groupe" data-montrer="onglet-creer">
                <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                Créer un groupe
            </button>
        </aside>

        <?php if ($groupe) { ?>

            <!-- Colonne 2 : le groupe, sa sortie et les propositions -->
            <section class="gr-centre">

                <div class="gr-entete">
                    <div>
                        <h1><?php echo texte($groupe['nom']); ?></h1>
                        <p><?php echo texte($resume); ?></p>
                    </div>
                    <div class="gr-pile">
                        <?php foreach (array_slice($membres, 0, 5) as $membre) { ?>
                            <?php if ($membre['photo']) { ?>
                                <img class="gr-avatar" src="<?php echo texte($membre['photo']); ?>" alt="<?php echo texte($membre['nom']); ?>">
                            <?php } else { ?>
                                <span class="gr-avatar gr-c<?php echo $membre['couleur']; ?>" title="<?php echo texte($membre['nom']); ?>"><?php echo texte($membre['initiales']); ?></span>
                            <?php } ?>
                        <?php } ?>
                        <?php if (count($membres) > 5) { ?>
                            <span class="gr-avatar gr-plus">+<?php echo count($membres) - 5; ?></span>
                        <?php } ?>
                    </div>
                </div>

                <!-- Carte Sortie -->
                <div class="gr-carte gr-sortie">
                    <?php if ($sortie) { ?>
                        <div class="gr-sortie-infos">
                            <small class="gr-legende">Sortie</small>
                            <b><?php echo texte($sortie['quand']); ?></b>
                            <div class="gr-tags">
                                <span class="gr-tag gr-tag-orange"><?php echo texte($sortie['mode']); ?></span>
                                <span class="gr-tag">Budget max <?php echo texte($sortie['budget']); ?></span>
                                <?php foreach ($tags as $tag) { ?>
                                    <span class="gr-tag <?php if ($tag['moi']) { echo 'gr-tag-vert'; } ?>"><?php echo texte($tag['texte']); ?></span>
                                <?php } ?>
                            </div>
                        </div>
                        <div class="gr-cloture">
                            <?php if ($sortie['enCours']) { ?>
                                <small class="gr-legende">Clôture du vote</small>
                                <b id="gr-compte" data-reste="<?php echo (int) $sortie['reste']; ?>">--:--</b>
                            <?php } else { ?>
                                <small class="gr-legende">Vote</small>
                                <b class="gr-clos">Terminé</b>
                            <?php } ?>
                        </div>
                    <?php } else { ?>
                        <div class="gr-sortie-infos">
                            <small class="gr-legende">Sortie</small>
                            <b>Aucune sortie prévue</b>
                            <p class="gr-discret">Organise une sortie : chacun propose un resto selon son budget, puis tout le monde vote.</p>
                        </div>
                        <button type="button" class="gr-bouton gr-bouton-teinte gr-bouton-court" data-ouvrir="fenetre-sortie">Organiser</button>
                    <?php } ?>
                </div>

                <?php if ($sortie) { ?>

                    <div class="gr-titre">
                        <h2>Propositions</h2>
                        <?php if ($sortie['enCours'] && $sortie['consensus']) { ?>
                            <small>Coche tous les restos qui te conviennent.</small>
                        <?php } elseif ($sortie['enCours']) { ?>
                            <small>Une voix par personne.</small>
                        <?php } ?>
                    </div>
                    <div class="gr-carte gr-propositions">
                        <?php if (count($propositions) == 0) { ?>
                            <p class="gr-discret gr-vide">Aucune proposition pour l'instant.<?php if ($sortie['enCours']) { echo ' Propose le premier resto !'; } ?></p>
                        <?php } ?>

                        <?php foreach ($propositions as $proposition) { ?>
                            <div class="gr-prop">
                                <div class="gr-prop-ligne">
                                    <span class="gr-tuile gr-tuile-resto gr-r<?php echo $proposition['couleur']; ?>"><?php echo texte($proposition['sigle']); ?></span>
                                    <span class="gr-prop-texte">
                                        <b><?php echo texte($proposition['nom']); ?></b>
                                        <small><?php echo texte($proposition['detail']); ?></small>
                                    </span>
                                    <span class="gr-pile gr-pile-mini">
                                        <?php foreach (array_slice($proposition['votants'], 0, 4) as $votant) { ?>
                                            <span class="gr-avatar gr-c<?php echo $votant['couleur']; ?>"><?php echo texte($votant['initiales']); ?></span>
                                        <?php } ?>
                                    </span>
                                    <span class="gr-voix"><?php echo $proposition['voix']; ?></span>
                                    <form method="post" action="controller/GroupeController.php">
                                        <input type="hidden" name="action" value="voter">
                                        <input type="hidden" name="proposition" value="<?php echo $proposition['id']; ?>">
                                        <button class="gr-vote <?php if ($proposition['moi']) { echo 'on'; } ?>" type="submit" title="<?php if ($proposition['moi']) { echo 'Retirer mon vote'; } else { echo 'Voter pour ' . texte($proposition['nom']); } ?>" aria-pressed="<?php echo $proposition['moi'] ? 'true' : 'false'; ?>" <?php if (!$sortie['enCours']) { echo 'disabled'; } ?>>
                                            <svg viewBox="0 0 24 24"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                                        </button>
                                    </form>
                                </div>
                                <progress class="gr-barre <?php if ($proposition['moi']) { echo 'on'; } ?>" value="<?php echo $proposition['voix']; ?>" max="<?php echo $proposition['total']; ?>"><?php echo $proposition['voix']; ?> voix</progress>
                            </div>
                        <?php } ?>
                    </div>

                    <?php if ($egalite) { ?>
                        <!-- Égalité : la roulette départage les ex-æquo -->
                        <div class="gr-bandeau gr-egalite">
                            <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2.4"/><path d="M12 3v6.6M12 14.4V21M3 12h6.6M14.4 12H21M5.6 5.6l4.7 4.7M13.7 13.7l4.7 4.7"/></svg>
                            <div class="gr-bandeau-texte">
                                <b>Égalité <?php echo texte($egalite); ?></b>
                                <small>La roulette départagera les ex-æquo.</small>
                            </div>
                            <form method="post" action="controller/GroupeController.php">
                                <input type="hidden" name="action" value="departager">
                                <input type="hidden" name="session" value="<?php echo (int) $sortie['id']; ?>">
                                <button class="gr-lancer" type="submit">Lancer</button>
                            </form>
                        </div>
                    <?php } elseif ($sortie['gagnant'] != '') { ?>
                        <!-- Resto choisi par le vote (ou par la roulette) -->
                        <div class="gr-bandeau gr-gagnant">
                            <svg viewBox="0 0 24 24"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                            <div class="gr-bandeau-texte">
                                <b>On mange chez <?php echo texte($sortie['gagnant']); ?></b>
                                <small><?php echo texte($sortie['quand']); ?></small>
                            </div>
                        </div>
                    <?php } elseif (!$sortie['enCours']) { ?>
                        <p class="gr-discret">Vote terminé sans gagnant : organise une nouvelle sortie.</p>
                    <?php } ?>

                <?php } ?>
            </section>

            <!-- Colonne 3 : membres, invitation et action principale -->
            <aside class="gr-droite">

                <section class="gr-carte gr-membres">
                    <h2>Membres</h2>
                    <ul>
                        <?php foreach ($membres as $membre) { ?>
                            <li>
                                <?php if ($membre['photo']) { ?>
                                    <img class="gr-avatar" src="<?php echo texte($membre['photo']); ?>" alt="">
                                <?php } else { ?>
                                    <span class="gr-avatar gr-c<?php echo $membre['couleur']; ?>"><?php echo texte($membre['initiales']); ?></span>
                                <?php } ?>
                                <span class="gr-membre-texte">
                                    <b><?php echo texte($membre['nom']); ?></b>
                                    <small><?php echo texte($membre['infos']); ?></small>
                                </span>
                                <?php if ($membre['aVote']) { ?>
                                    <svg class="gr-ok" viewBox="0 0 24 24"><title>A voté</title><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                                <?php } elseif ($sortie && $sortie['enCours']) { ?>
                                    <span class="gr-attente">En attente</span>
                                <?php } ?>
                            </li>
                        <?php } ?>
                    </ul>
                </section>

                <section class="gr-carte gr-inviter">
                    <small class="gr-legende">Inviter des amis</small>
                    <div class="gr-code">
                        <svg viewBox="0 0 24 24"><path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1"/><path d="M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/></svg>
                        <input id="gr-code" type="text" value="<?php echo texte($groupe['code']); ?>" readonly aria-label="Code d'invitation">
                        <button type="button" class="gr-copier" id="gr-copier">
                            <svg viewBox="0 0 24 24"><rect x="8" y="8" width="12" height="12" rx="2.5"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></svg>
                            <span>Copier</span>
                        </button>
                    </div>
                </section>

                <?php if ($sortie && $sortie['enCours']) { ?>
                    <button type="button" class="gr-bouton gr-bouton-accent gr-bas" data-ouvrir="fenetre-proposer">
                        <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                        Proposer un resto
                    </button>
                <?php } else { ?>
                    <button type="button" class="gr-bouton gr-bouton-accent gr-bas" data-ouvrir="fenetre-sortie">
                        <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                        Organiser une sortie
                    </button>
                <?php } ?>
            </aside>

        <?php } else { ?>

            <!-- Aucun groupe : on explique comment commencer -->
            <section class="gr-carte gr-accueil">
                <span class="gr-accueil-icone">
                    <svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.3-5.5 6.5-5.5s5.9 1.9 6.5 5.5M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c2 .7 3.2 2.5 3.5 5.2"/></svg>
                </span>
                <h1>Mangez ensemble</h1>
                <p>Crée un groupe avec tes amis : chacun propose un resto selon son budget, tout le monde vote. En cas d'égalité, la roulette départage les ex-æquo.</p>
                <div class="gr-accueil-actions">
                    <button type="button" class="gr-bouton gr-bouton-accent" data-ouvrir="fenetre-groupe" data-montrer="onglet-creer">Créer un groupe</button>
                    <button type="button" class="gr-bouton gr-bouton-gris" data-ouvrir="fenetre-groupe" data-montrer="onglet-rejoindre">Rejoindre avec un code</button>
                </div>
            </section>

        <?php } ?>
    </div>

    <!-- Fenêtre : créer ou rejoindre un groupe -->
    <dialog class="gr-fenetre" id="fenetre-groupe" aria-labelledby="titre-fenetre-groupe">
        <div class="gr-fenetre-contenu">
            <div class="gr-fenetre-haut">
                <h2 id="titre-fenetre-groupe">Nouveau groupe</h2>
                <button type="button" class="gr-fermer" data-fermer title="Fermer">×</button>
            </div>

            <div class="gr-segment">
                <button type="button" class="on" data-onglet="onglet-creer">Créer</button>
                <button type="button" data-onglet="onglet-rejoindre">Rejoindre</button>
            </div>

            <form id="onglet-creer" class="gr-onglet" method="post" action="controller/GroupeController.php">
                <input type="hidden" name="action" value="creer">
                <label class="gr-champ">
                    <span>Nom du groupe</span>
                    <input type="text" name="nom" maxlength="50" placeholder="BTS SIO 2" required>
                </label>
                <p class="gr-aide">Un code d'invitation sera créé pour inviter tes amis.</p>
                <button type="submit" class="gr-bouton gr-bouton-accent">Créer le groupe</button>
            </form>

            <form id="onglet-rejoindre" class="gr-onglet" method="post" action="controller/GroupeController.php" hidden>
                <input type="hidden" name="action" value="rejoindre">
                <label class="gr-champ">
                    <span>Code d'invitation</span>
                    <input type="text" name="code" maxlength="10" placeholder="GRL-7K2Q" autocomplete="off" required>
                </label>
                <p class="gr-aide">Demande le code à un membre du groupe.</p>
                <button type="submit" class="gr-bouton gr-bouton-accent">Rejoindre le groupe</button>
            </form>
        </div>
    </dialog>

    <?php if ($groupe) { ?>

        <!-- Fenêtre : organiser une sortie (nouveau vote) -->
        <dialog class="gr-fenetre" id="fenetre-sortie" aria-labelledby="titre-fenetre-sortie">
            <div class="gr-fenetre-contenu">
                <div class="gr-fenetre-haut">
                    <h2 id="titre-fenetre-sortie">Organiser une sortie</h2>
                    <button type="button" class="gr-fermer" data-fermer title="Fermer">×</button>
                </div>

                <form class="gr-onglet" method="post" action="controller/GroupeController.php">
                    <input type="hidden" name="action" value="organiser">
                    <input type="hidden" name="groupe" value="<?php echo (int) $groupe['id']; ?>">
                    <label class="gr-champ">
                        <span>Date et heure</span>
                        <input type="datetime-local" name="date" min="<?php echo $maintenant; ?>" value="<?php echo $sortieConseillee; ?>" required>
                    </label>
                    <label class="gr-champ">
                        <span>Budget max par personne (€)</span>
                        <input type="number" name="budget" min="1" max="100" step="0.5" value="10" required>
                    </label>
                    <label class="gr-champ">
                        <span>Clôture du vote</span>
                        <select name="duree">
                            <option value="15">Dans 15 min</option>
                            <option value="30">Dans 30 min</option>
                            <option value="60" selected>Dans 1 h</option>
                            <option value="180">Dans 3 h</option>
                            <option value="1440">Dans 24 h</option>
                        </select>
                    </label>
                    <label class="gr-champ">
                        <span>Mode de décision</span>
                        <select name="mode">
                            <option value="majorite" selected>Majorité : une voix par personne</option>
                            <option value="consensus">Consensus : chacun coche tous les restos qui lui vont</option>
                        </select>
                    </label>
                    <p class="gr-aide">Le vote se ferme au plus tard à l'heure de la sortie.</p>
                    <div class="gr-fenetre-actions">
                        <button type="button" class="gr-bouton gr-bouton-gris" data-fermer>Annuler</button>
                        <button type="submit" class="gr-bouton gr-bouton-accent">Lancer le vote</button>
                    </div>
                </form>
            </div>
        </dialog>

    <?php } ?>

    <?php if ($sortie && $sortie['enCours']) { ?>

        <!-- Fenêtre : proposer un resto autour du campus -->
        <dialog class="gr-fenetre" id="fenetre-proposer" aria-labelledby="titre-fenetre-proposer">
            <div class="gr-fenetre-contenu">
                <div class="gr-fenetre-haut">
                    <h2 id="titre-fenetre-proposer">Proposer un resto</h2>
                    <button type="button" class="gr-fermer" data-fermer title="Fermer">×</button>
                </div>

                <form class="gr-onglet" method="post" action="controller/GroupeController.php">
                    <input type="hidden" name="action" value="proposer">
                    <input type="hidden" name="session" value="<?php echo (int) $sortie['id']; ?>">
                    <?php if (count($choixRestos) == 0) { ?>
                        <p class="gr-discret">Aucun resto autour de ton établissement ne tient dans le budget max de la sortie pour le moment.</p>
                    <?php } else { ?>
                        <label class="gr-champ">
                            <span>Resto autour du campus</span>
                            <select name="resto" required>
                                <option value="">Choisis un resto…</option>
                                <?php foreach ($choixRestos as $resto) { ?>
                                    <option value="<?php echo texte($resto['id']); ?>"><?php echo texte($resto['nom'] . ' · ' . $resto['euro'] . ' · ' . $resto['min'] . ' min'); ?><?php if ($resto['compatibles'] != '') { echo texte(' · ' . $resto['compatibles']); } ?></option>
                                <?php } ?>
                            </select>
                        </label>
                    <?php } ?>
                    <p class="gr-aide">Seuls les restos dont le prix moyen tient dans le budget max (<?php echo texte($sortie['budget']); ?> par personne) sont proposés.</p>
                    <div class="gr-fenetre-actions">
                        <button type="button" class="gr-bouton gr-bouton-gris" data-fermer>Annuler</button>
                        <button type="submit" class="gr-bouton gr-bouton-accent" <?php if (count($choixRestos) == 0) { echo 'disabled'; } ?>>Proposer</button>
                    </div>
                </form>
            </div>
        </dialog>

    <?php } ?>
</div>
