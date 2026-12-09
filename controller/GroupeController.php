<?php
include_once(__DIR__ . '/../model/GroupeModel.php');
include_once(__DIR__ . '/../model/MembreModel.php');
include_once(__DIR__ . '/../model/ExplorerModel.php');
include_once(__DIR__ . '/../model/AccueilModel.php');
include(__DIR__ . '/../private/bdd.php');
date_default_timezone_set('Europe/Paris');

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

class GroupeController
{
    private $bdd;
    private $groupe;
    private $membre;
    private $explorer;
    private $accueil;
    private $idUtilisateur;

    private $jours = array('Dim.', 'Lun.', 'Mar.', 'Mer.', 'Jeu.', 'Ven.', 'Sam.');
    private $mois = array('', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.');

    // Crée les modèles utilisés par la page : Groupe (le groupe et ses votes), Membre (APPARTENIR),
    // Explorer (restos autour du campus) et Accueil (rangement d'un resto dans la table restaurant),
    // et retient la connexion (pour la transaction de création) et l'utilisateur connecté.
    public function __construct($bdd, $idUtilisateur)
    {
        $this->bdd = $bdd;
        $this->groupe = new GroupeModel($bdd);
        $this->membre = new MembreModel($bdd);
        $this->explorer = new ExplorerModel($bdd);
        $this->accueil = new AccueilModel($bdd);
        $this->idUtilisateur = $idUtilisateur;
    }

    // GROUPE + APPARTENIR (rôle "createur") : fenêtre "Nouveau groupe", onglet Créer.
    // Cardinalité 1,n : le groupe et son créateur sont enregistrés ensemble (transaction),
    // un groupe n'existe donc jamais sans membre. Renvoie l'id du groupe à afficher après la redirection.
    public function creer()
    {
        $nom = preg_replace('/\s+/', ' ', $this->champ('nom'));
        if ($nom == '' || mb_strlen($nom) > 50) {
            $this->flash('erreur', 'Donne un nom à ton groupe (50 caractères max).');
            return 0;
        }

        $this->bdd->beginTransaction();
        try {
            $idGroupe = $this->groupe->creer($nom);
            $this->membre->ajouter($this->idUtilisateur, $idGroupe, 'createur');
            $this->bdd->commit();
        } catch (PDOException $e) {
            $this->bdd->rollBack();
            throw $e;
        }
        $this->flash('succes', 'Groupe « ' . $nom . ' » créé. Partage le code pour inviter tes amis.');
        return $idGroupe;
    }

    // APPARTENIR (rôle "membre") : fenêtre "Nouveau groupe", onglet Rejoindre avec le code d'invitation.
    public function rejoindre()
    {
        $code = mb_strtoupper(str_replace(' ', '', $this->champ('code')));
        $idGroupe = $this->groupe->trouverParCode($code);
        if ($idGroupe === false) {
            $this->flash('erreur', 'Aucun groupe ne correspond à ce code.');
            return 0;
        }

        if ($this->membre->estMembre($this->idUtilisateur, $idGroupe)) {
            $this->flash('succes', 'Tu fais déjà partie de ce groupe.');
            return (int) $idGroupe;
        }

        $this->membre->ajouter($this->idUtilisateur, $idGroupe, 'membre');
        $this->flash('succes', 'Bienvenue dans le groupe !');
        return (int) $idGroupe;
    }

    // ORGANISER : fenêtre "Organiser une sortie". Le groupe ouvre une SESSION_VOTE avec
    // date_sortie, budget_max, statut (clôture du vote) et mode_decision.
    // Une seule session ouverte à la fois par groupe.
    public function organiser()
    {
        $idGroupe = (int) $this->champ('groupe');
        if (!$this->membre->estMembre($this->idUtilisateur, $idGroupe)) {
            $this->flash('erreur', "Ce groupe n'existe pas.");
            return 0;
        }

        $derniere = $this->groupe->derniereSession($idGroupe);
        if ($derniere && $this->groupe->statut($derniere) == 'ouverte') {
            $this->flash('erreur', 'Un vote est déjà en cours dans ce groupe.');
            return $idGroupe;
        }

        // date_sortie : au moins 10 minutes après maintenant, au plus 60 jours.
        $date = DateTime::createFromFormat('Y-m-d\TH:i', $this->champ('date'));
        if ($date == false || $date->getTimestamp() < time() + 600 || $date->getTimestamp() > strtotime('+60 days')) {
            $this->flash('erreur', 'Choisis une date de sortie à venir (au moins dans 10 minutes).');
            return $idGroupe;
        }

        // budget_max par personne
        $budget = str_replace(array(',', ' ', '€'), array('.', '', ''), $this->champ('budget'));
        if (!is_numeric($budget) || (float) $budget < 1 || (float) $budget > 100) {
            $this->flash('erreur', 'Entre un budget max entre 1 et 100 € par personne.');
            return $idGroupe;
        }

        // statut : clôture du vote dans 15 min à 24 h
        $minutes = (int) $this->champ('duree');
        if (!in_array($minutes, array(15, 30, 60, 180, 1440))) {
            $minutes = 60;
        }

        // mode_decision : les deux valeurs de l'ENUM
        $mode = $this->champ('mode');
        if ($mode != 'majorite' && $mode != 'consensus') {
            $mode = 'majorite';
        }

        $this->groupe->organiser($idGroupe, $date->format('Y-m-d H:i:00'), round((float) $budget, 2), $minutes, $mode);
        $this->flash('succes', 'Sortie créée : proposez vos restos et votez !');
        return $idGroupe;
    }

    // PROPOSER + PORTER SUR + REGROUPER : fenêtre "Proposer un resto".
    // Le resto vient de la liste autour du campus, son prix moyen doit tenir dans le budget_max
    // de la session, et on enregistre les régimes avec lesquels il est compatible (ÊTRE COMPATIBLE).
    public function proposer()
    {
        $session = $this->groupe->sessionDuMembre($this->idUtilisateur, (int) $this->champ('session'));
        if (!$session) {
            $this->flash('erreur', "Cette sortie n'existe pas.");
            return 0;
        }
        if ($this->groupe->statut($session) == 'close') {
            $this->flash('erreur', 'Le vote de cette sortie est terminé.');
            return (int) $session['id_groupe'];
        }

        $campus = $this->explorer->campusDe($this->idUtilisateur);
        $choisi = null;
        if ($campus) {
            foreach ($this->restosAutour($campus) as $resto) {
                if ($resto['id'] == $this->champ('resto')) {
                    $choisi = $resto;
                }
            }
        }
        if ($choisi == null) {
            $this->flash('erreur', 'Choisis un resto dans la liste.');
            return (int) $session['id_groupe'];
        }
        if ($this->prixMoyen($choisi) > (float) $session['budget_max']) {
            $this->flash('erreur', $choisi['nom'] . ' dépasse le budget max de la sortie (' . $this->euros($session['budget_max']) . ').');
            return (int) $session['id_groupe'];
        }

        $idRestaurant = $this->accueil->enregistrerRestaurant($choisi, $campus['ville']);
        if ($this->groupe->dejaPropose($session['id'], $idRestaurant)) {
            $this->flash('erreur', $choisi['nom'] . ' est déjà dans les propositions.');
            return (int) $session['id_groupe'];
        }

        $this->groupe->rendreCompatible($idRestaurant, $this->regimesDuResto($choisi));
        $this->groupe->proposer($this->idUtilisateur, $idRestaurant, $session['id']);
        $this->flash('succes', $choisi['nom'] . ' ajouté aux propositions.');
        return (int) $session['id_groupe'];
    }

    // VOTER : rond à droite d'une proposition. Re-cliquer sur son vote le retire.
    // En "majorite" la voix se déplace, en "consensus" on peut approuver plusieurs restos.
    public function voter()
    {
        $idProposition = (int) $this->champ('proposition');
        $idSession = $this->groupe->sessionDeLaProposition($idProposition);
        $session = false;
        if ($idSession !== false) {
            $session = $this->groupe->sessionDuMembre($this->idUtilisateur, $idSession);
        }
        if (!$session) {
            $this->flash('erreur', "Ce vote n'est plus disponible.");
            return 0;
        }
        if ($this->groupe->statut($session) == 'close') {
            $this->flash('erreur', 'Le vote de cette sortie est terminé.');
            return (int) $session['id_groupe'];
        }

        if ($this->groupe->aVote($this->idUtilisateur, $idProposition)) {
            $this->groupe->retirerVote($this->idUtilisateur, $idProposition);
            $this->flash('succes', 'Ton vote est retiré.');
        } else {
            $this->groupe->voter($this->idUtilisateur, $idProposition, $session['id'], $session['mode_decision']);
            $this->flash('succes', 'Ton vote est enregistré.');
        }
        return (int) $session['id_groupe'];
    }

    // RETENIR par la roulette : bouton "Lancer" du bandeau Égalité, un gagnant est tiré parmi les ex-æquo.
    public function departager()
    {
        $session = $this->groupe->sessionDuMembre($this->idUtilisateur, (int) $this->champ('session'));
        if (!$session) {
            $this->flash('erreur', "Cette sortie n'existe pas.");
            return 0;
        }
        if ($session['id_restaurant'] !== null) {
            $this->flash('erreur', 'Le resto de cette sortie est déjà choisi.');
            return (int) $session['id_groupe'];
        }

        $nom = $this->groupe->departager($session['id']);
        if ($nom == null) {
            $this->flash('erreur', 'Aucun vote à départager.');
            return (int) $session['id_groupe'];
        }
        $this->flash('succes', 'La roulette a choisi : ' . $nom . ' !');
        return (int) $session['id_groupe'];
    }

    // Prépare tout ce que la vue doit afficher : la liste "Mes groupes", puis le groupe choisi
    // avec ses membres, sa session (sortie), ses propositions et les restos que l'on peut proposer.
    public function afficher($idGroupe)
    {
        // Groupe affiché : celui demandé dans l'URL, sinon le premier de mes groupes.
        if (!$this->membre->estMembre($this->idUtilisateur, $idGroupe)) {
            $idGroupe = 0;
            $groupes = $this->groupe->lister($this->idUtilisateur);
            if (count($groupes) > 0) {
                $idGroupe = (int) $groupes[0]['id'];
            }
        }

        $donnees = array(
            'mesGroupes' => array(),
            'groupe' => null,
            'resume' => '',
            'membres' => array(),
            'sortie' => null,
            'tags' => array(),
            'propositions' => array(),
            'egalite' => null,
            'choixRestos' => array(),
        );
        if ($idGroupe == 0) {
            $donnees['mesGroupes'] = $this->listeGroupes();
            return $donnees;
        }

        $groupe = $this->groupe->trouver($idGroupe);
        $groupe['sigle'] = $this->sigle($groupe['nom']);
        $groupe['couleur'] = $groupe['id'] % 5;

        $sortie = $this->sortieAffichee($idGroupe);
        $votants = array();
        if ($sortie) {
            $votants = $this->groupe->votants($sortie['id']);
        }

        $membres = $this->membre->lister($idGroupe);
        $regimesGroupe = $this->regimesDuGroupe($membres);
        $donnees['groupe'] = $groupe;
        $donnees['membres'] = $this->preparerMembres($membres, $votants);
        $donnees['tags'] = $this->preparerTags($membres);
        $donnees['resume'] = $this->resume(count($membres), $votants, $sortie);

        if ($sortie) {
            $restos = array();
            $campus = $this->explorer->campusDe($this->idUtilisateur);
            if ($campus) {
                $restos = $this->restosAutour($campus);
            }

            $propositions = $this->groupe->propositions($sortie['id'], $this->idUtilisateur);
            $sortie = $this->cloturer($sortie, $propositions);

            $total = $this->totalPourLaBarre($propositions, $sortie, count($membres));
            $donnees['propositions'] = $this->preparerPropositions($propositions, $votants, $restos, $total, $regimesGroupe);
            $donnees['egalite'] = $this->egalite($propositions, $sortie);
            if ($sortie['enCours']) {
                $donnees['choixRestos'] = $this->choixRestos($restos, $sortie, $regimesGroupe);
            }
        }
        $donnees['sortie'] = $sortie;

        // En dernier : la liste tient compte du resto que cloturer() vient peut-être de retenir.
        $donnees['mesGroupes'] = $this->listeGroupes();
        return $donnees;
    }

    // "Mes groupes" : sigle, couleur et ligne d'état de chaque groupe
    // ("Vote en cours", ou date et resto retenu de la dernière session).
    private function listeGroupes()
    {
        $liste = array();
        foreach ($this->groupe->lister($this->idUtilisateur) as $groupe) {
            $enCours = false;
            $sousTitre = $groupe['nb_membres'] . ' membre';
            if ($groupe['nb_membres'] > 1) {
                $sousTitre = $sousTitre . 's';
            }

            $derniere = $this->groupe->derniereSession($groupe['id']);
            if ($derniere && $this->groupe->statut($derniere) == 'ouverte') {
                $enCours = true;
                $sousTitre = 'Vote en cours';
            } elseif ($derniere && $derniere['nom_retenu'] !== null) {
                $sousTitre = $this->dateCourte($derniere['date_sortie']) . ' · ' . $derniere['nom_retenu'];
            } elseif ($derniere) {
                $sousTitre = 'Vote terminé';
            }

            $liste[] = array(
                'id' => (int) $groupe['id'],
                'nom' => $groupe['nom'],
                'sigle' => $this->sigle($groupe['nom']),
                'couleur' => $groupe['id'] % 5,
                'sousTitre' => $sousTitre,
                'enCours' => $enCours,
            );
        }
        return $liste;
    }

    // Session affichée dans le groupe : la dernière, tant que son statut est "ouverte"
    // ou que la date de sortie n'est pas passée (null sinon).
    private function sortieAffichee($idGroupe)
    {
        $sortie = $this->groupe->derniereSession($idGroupe);
        if (!$sortie) {
            return null;
        }

        $sortie['enCours'] = ($this->groupe->statut($sortie) == 'ouverte');
        if (!$sortie['enCours'] && $sortie['a_venir'] == 0) {
            return null;
        }

        $sortie['quand'] = $this->dateSortie($sortie['date_sortie']);
        $sortie['budget'] = $this->euros($sortie['budget_max']);
        $sortie['gagnant'] = (string) $sortie['nom_retenu'];
        $sortie['consensus'] = ($sortie['mode_decision'] == 'consensus');
        $sortie['mode'] = 'Majorité';
        if ($sortie['consensus']) {
            $sortie['mode'] = 'Consensus';
        }
        return $sortie;
    }

    // Session close sans restaurant retenu : si une seule proposition est en tête, elle est retenue (RETENIR).
    private function cloturer($sortie, $propositions)
    {
        $enTete = $this->groupe->enTete($propositions);
        if ($sortie['enCours'] || $sortie['gagnant'] != '' || count($enTete) != 1) {
            return $sortie;
        }

        $this->groupe->retenir($sortie['id'], $enTete[0]['id_resto']);
        $sortie['gagnant'] = $enTete[0]['nom'];
        return $sortie;
    }

    // Bandeau "Égalité 2 – 2" : plusieurs propositions en tête et aucun resto retenu (null sinon).
    private function egalite($propositions, $sortie)
    {
        $enTete = $this->groupe->enTete($propositions);
        if ($sortie['gagnant'] != '' || count($enTete) < 2) {
            return null;
        }

        $scores = array();
        foreach ($enTete as $proposition) {
            $scores[] = (int) $proposition['voix'];
        }
        return implode(' – ', $scores);
    }

    // Base de la barre de chaque proposition :
    // en "majorite" le nombre de voix exprimées, en "consensus" le nombre de membres (part de ceux d'accord).
    private function totalPourLaBarre($propositions, $sortie, $nbMembres)
    {
        if ($sortie['consensus']) {
            return max(1, $nbMembres);
        }

        $total = 0;
        foreach ($propositions as $proposition) {
            $total = $total + (int) $proposition['voix'];
        }
        return max(1, $total);
    }

    // Sous le nom du groupe : "5 membres · 4 ont voté".
    private function resume($nbMembres, $votants, $sortie)
    {
        $texte = $nbMembres . ' membre';
        if ($nbMembres > 1) {
            $texte = $texte . 's';
        }
        if (!$sortie) {
            return $texte;
        }

        $ids = array();
        foreach ($votants as $votant) {
            $ids[$votant['id']] = true;
        }
        if (count($ids) > 1) {
            return $texte . ' · ' . count($ids) . ' ont voté';
        }
        return $texte . ' · ' . count($ids) . ' a voté';
    }

    // Ligne de chaque membre : "Amina (toi)", "Max 10 € · halal", ses initiales et s'il a déjà voté.
    // Le max vient de son budget_mensuel : ce qu'il lui reste à dépenser par jour ce mois-ci.
    private function preparerMembres($membres, $votants)
    {
        $ontVote = array();
        foreach ($votants as $votant) {
            $ontVote[] = $votant['id'];
        }
        $joursRestants = (int) date('t') - (int) date('j') + 1;

        $liste = array();
        foreach ($membres as $membre) {
            $nom = $membre['prenom'];
            if ($membre['id'] == $this->idUtilisateur) {
                $nom = $nom . ' (toi)';
            }

            $infos = array();
            if ($membre['budget'] !== null && (float) $membre['budget'] > 0) {
                $restant = max(0, (float) $membre['budget'] - (float) $membre['depense']);
                $infos[] = 'Max ' . floor($restant / $joursRestants) . ' €';
            }
            foreach ($this->libelles($membre['regimes']) as $libelle) {
                $infos[] = $this->regimeCourt($libelle);
            }
            if (count($infos) == 0) {
                $infos[] = 'Pas de budget défini';
            }

            $liste[] = array(
                'id' => (int) $membre['id'],
                'nom' => $nom,
                'initiales' => $this->initiales($membre['prenom'], $membre['nom']),
                'photo' => $membre['photo'],
                'couleur' => $membre['id'] % 6,
                'infos' => implode(' · ', $infos),
                'aVote' => in_array($membre['id'], $ontVote),
            );
        }
        return $liste;
    }

    // Étiquettes de la carte Sortie (SUIVRE) : "2 halal", "1 végé"…
    // en vert si l'utilisateur suit lui-même ce régime.
    private function preparerTags($membres)
    {
        $compte = array();
        $miens = array();
        foreach ($membres as $membre) {
            foreach ($this->libelles($membre['regimes']) as $libelle) {
                if (!isset($compte[$libelle])) {
                    $compte[$libelle] = 0;
                }
                $compte[$libelle] = $compte[$libelle] + 1;
                if ($membre['id'] == $this->idUtilisateur) {
                    $miens[] = $libelle;
                }
            }
        }

        $tags = array();
        foreach ($compte as $libelle => $nombre) {
            $tags[] = array('texte' => $nombre . ' ' . $this->regimeCourt($libelle), 'moi' => in_array($libelle, $miens));
        }
        return $tags;
    }

    // Régimes suivis par au moins un membre du groupe (SUIVRE), sans doublon : array('Halal', 'Végétarien').
    private function regimesDuGroupe($membres)
    {
        $regimes = array();
        foreach ($membres as $membre) {
            foreach ($this->libelles($membre['regimes']) as $libelle) {
                if (!in_array($libelle, $regimes)) {
                    $regimes[] = $libelle;
                }
            }
        }
        return $regimes;
    }

    // Ligne de chaque proposition : sigle, prix moyen estimé (ou type de cuisine), régimes du groupe
    // qu'elle respecte (ÊTRE COMPATIBLE), auteur (PROPOSER), initiales des votants (VOTER) et barre.
    private function preparerPropositions($propositions, $votants, $restos, $total, $regimesGroupe)
    {
        // Prix moyen estimé par la page Explorer, retrouvé grâce au google_place_id ("osm:...").
        $prix = array();
        foreach ($restos as $resto) {
            $prix['osm:' . $resto['id']] = $resto['euro'];
        }

        $liste = array();
        $i = 0;
        foreach ($propositions as $proposition) {
            $detail = $proposition['type'];
            if (isset($prix[$proposition['code']])) {
                $detail = $prix[$proposition['code']];
            }
            $compatibles = $this->compatibles($this->libelles($proposition['regimes']), $regimesGroupe);
            if ($compatibles != '') {
                $detail = $detail . ' · ' . $compatibles;
            }
            if ($proposition['auteur'] == $this->idUtilisateur) {
                $detail = $detail . ' · proposé par toi';
            } else {
                $detail = $detail . ' · ' . $proposition['prenom_auteur'];
            }

            $avatars = array();
            foreach ($votants as $votant) {
                if ($votant['id_proposition'] == $proposition['id']) {
                    $avatars[] = array(
                        'initiales' => $this->initiales($votant['prenom'], $votant['nom']),
                        'couleur' => $votant['id'] % 6,
                    );
                }
            }

            $liste[] = array(
                'id' => (int) $proposition['id'],
                'nom' => $proposition['nom'],
                'sigle' => mb_strtoupper(mb_substr(trim($proposition['nom']), 0, 3)),
                'couleur' => $i % 5,
                'detail' => $detail,
                'voix' => (int) $proposition['voix'],
                'total' => $total,
                'moi' => $proposition['moi'] > 0,
                'votants' => $avatars,
            );
            $i++;
        }
        return $liste;
    }

    // Restos que l'on peut proposer : ceux autour du campus dont le prix moyen tient dans le budget_max
    // de la session (40 au plus), avec les régimes du groupe qu'ils respectent pour le libellé de la liste.
    private function choixRestos($restos, $sortie, $regimesGroupe)
    {
        $choix = array();
        foreach ($restos as $resto) {
            if ($this->prixMoyen($resto) > (float) $sortie['budget_max']) {
                continue;
            }
            $resto['compatibles'] = $this->compatibles($this->regimesDuResto($resto), $regimesGroupe);
            $choix[] = $resto;
            if (count($choix) >= 40) {
                break;
            }
        }
        return $choix;
    }

    // Prix moyen d'un resto. Le MCD prévoit RESTAURANT.prix_moyen mais la table ne l'a pas :
    // on reprend l'estimation de la page Explorer (8 € pour un petit prix, 14 € sinon).
    private function prixMoyen($resto)
    {
        if ($resto['prix']) {
            return 8;
        }
        return 14;
    }

    // Régimes avec lesquels un resto est compatible (pour ÊTRE COMPATIBLE),
    // d'après ce que la page Explorer sait de lui : array('Halal', 'Végétarien').
    private function regimesDuResto($resto)
    {
        $libelles = array();
        if ($resto['halal']) {
            $libelles[] = 'Halal';
        }
        if ($resto['vege']) {
            $libelles[] = 'Végétarien';
        }
        return $libelles;
    }

    // Régimes du groupe respectés par un resto, en version courte : "halal · végé" ('' si aucun).
    private function compatibles($regimesResto, $regimesGroupe)
    {
        $communs = array();
        foreach ($regimesGroupe as $libelle) {
            if (in_array($libelle, $regimesResto)) {
                $communs[] = $this->regimeCourt($libelle);
            }
        }
        return implode(' · ', $communs);
    }

    // Restos autour du campus : on réutilise ceux déjà chargés par les pages Explorer et Roulette.
    private function restosAutour($campus)
    {
        $cle = 'pres_' . $campus['id'];

        if (empty($_SESSION[$cle]) || !is_array($_SESSION[$cle])) {
            $charges = $this->explorer->autour($campus['lat'], $campus['lng']);
            if (count($charges) > 10) {
                $_SESSION[$cle] = $charges;
            }
        } else {
            $charges = $_SESSION[$cle];
        }

        $tous = array();
        foreach ($charges as $resto) {
            $tous[] = $this->explorer->infos($resto);
        }
        return $tous;
    }

    // Découpe une liste de régimes venant de la base ("Halal|Végétarien") en tableau.
    private function libelles($texte)
    {
        if ($texte === null || $texte == '') {
            return array();
        }
        return explode('|', $texte);
    }

    // Version courte d'un régime pour les étiquettes : "Halal" -> "halal", "Végétarien" -> "végé".
    private function regimeCourt($libelle)
    {
        $court = mb_strtolower($libelle);
        if ($court == 'végétarien') {
            $court = 'végé';
        }
        return $court;
    }

    // Sigle d'un groupe : initiales des deux derniers mots (BTS SIO 2 -> S2),
    // ou les deux premières lettres s'il n'y a qu'un mot.
    private function sigle($nom)
    {
        $mots = preg_split('/\s+/', trim($nom));
        if (count($mots) < 2) {
            return mb_strtoupper(mb_substr(trim($nom), 0, 2));
        }
        $avant = $mots[count($mots) - 2];
        $dernier = $mots[count($mots) - 1];
        return mb_strtoupper(mb_substr($avant, 0, 1) . mb_substr($dernier, 0, 1));
    }

    // Initiales d'une personne : Amina Kaba -> AK.
    private function initiales($prenom, $nom)
    {
        $initiales = mb_strtoupper(mb_substr(trim($prenom), 0, 1) . mb_substr(trim((string) $nom), 0, 1));
        if ($initiales == '') {
            return '?';
        }
        return $initiales;
    }

    // Date courte pour la liste des groupes : "Aujourd'hui", "Hier", "Demain" ou "12 nov.".
    private function dateCourte($date)
    {
        $moment = strtotime($date);
        $jour = date('Y-m-d', $moment);
        if ($jour == date('Y-m-d')) {
            return "Aujourd'hui";
        }
        if ($jour == date('Y-m-d', strtotime('-1 day'))) {
            return 'Hier';
        }
        if ($jour == date('Y-m-d', strtotime('+1 day'))) {
            return 'Demain';
        }
        return date('j', $moment) . ' ' . $this->mois[(int) date('n', $moment)];
    }

    // Date de la carte Sortie : "Ven. 20 nov. · 12 h 30".
    private function dateSortie($date)
    {
        $moment = strtotime($date);
        $heure = date('G', $moment) . ' h';
        if (date('i', $moment) != '00') {
            $heure = $heure . ' ' . date('i', $moment);
        }
        return $this->jours[(int) date('w', $moment)] . ' ' . date('j', $moment) . ' ' . $this->mois[(int) date('n', $moment)] . ' · ' . $heure;
    }

    // Montant en euros : 10 -> "10 €", 9.5 -> "9,50 €".
    private function euros($valeur)
    {
        if (round($valeur, 2) == round($valeur)) {
            return number_format($valeur, 0, ',', ' ') . ' €';
        }
        return number_format($valeur, 2, ',', ' ') . ' €';
    }

    // Valeur texte d'un champ du formulaire, sans espaces autour ('' s'il est absent).
    private function champ($nom)
    {
        if (isset($_POST[$nom]) && is_string($_POST[$nom])) {
            return trim($_POST[$nom]);
        }
        return '';
    }

    // Message affiché une seule fois en haut de la page après une action (succès ou erreur).
    private function flash($type, $message)
    {
        $_SESSION['flash'] = array('type' => $type, 'message' => $message);
    }
}

// 1. Formulaires de la page : action = creer, rejoindre, organiser, proposer, voter ou departager.
if (isset($_POST['action'])) {

    if (!isset($_SESSION['user_id'])) {
        header('Location: ../index.php?page=connexion');
        exit;
    }

    $groupeController = new GroupeController($bdd, (int) $_SESSION['user_id']);
    $idGroupe = 0;

    switch ($_POST['action']) {
        case 'creer':
            $idGroupe = $groupeController->creer();
            break;
        case 'rejoindre':
            $idGroupe = $groupeController->rejoindre();
            break;
        case 'organiser':
            $idGroupe = $groupeController->organiser();
            break;
        case 'proposer':
            $idGroupe = $groupeController->proposer();
            break;
        case 'voter':
            $idGroupe = $groupeController->voter();
            break;
        case 'departager':
            $idGroupe = $groupeController->departager();
            break;
    }

    $retour = '../index.php?page=groupes';
    if ($idGroupe > 0) {
        $retour = $retour . '&groupe=' . $idGroupe;
    }
    header('Location: ' . $retour);
    exit;
}

// 2. Page : on prépare les données, puis la vue les affiche.
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php?page=connexion');
    exit;
}

$flash = null;
if (isset($_SESSION['flash'])) {
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
}

$groupeController = new GroupeController($bdd, (int) $_SESSION['user_id']);
$idGroupe = 0;
if (isset($_GET['groupe'])) {
    $idGroupe = (int) $_GET['groupe'];
}

$donnees = $groupeController->afficher($idGroupe);
$mesGroupes   = $donnees['mesGroupes'];
$groupe       = $donnees['groupe'];
$resume       = $donnees['resume'];
$membres      = $donnees['membres'];
$sortie       = $donnees['sortie'];
$tags         = $donnees['tags'];
$propositions = $donnees['propositions'];
$egalite      = $donnees['egalite'];
$choixRestos  = $donnees['choixRestos'];

// Valeurs par défaut de la fenêtre "Organiser une sortie" : aujourd'hui 12 h 30, ou demain si midi est passé.
$maintenant = date('Y-m-d\TH:i');
$sortieConseillee = date('Y-m-d') . 'T12:30';
if (time() > strtotime('today 12:00')) {
    $sortieConseillee = date('Y-m-d', strtotime('+1 day')) . 'T12:30';
}

// Sécurise les chaînes affichées dans le HTML (protection XSS).
if (!function_exists('texte')) {
    function texte($valeur)
    {
        return htmlspecialchars((string) $valeur);
    }
}
