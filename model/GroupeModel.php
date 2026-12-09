<?php
// Modèle du groupe : l'entité GROUPE et ce que le groupe organise dans le MCD Graille,
// c'est-à-dire ORGANISER (groupe -> session_vote), PROPOSER / PORTER SUR / REGROUPER (proposition),
// VOTER, RETENIR (restaurant gagnant) et ÊTRE COMPATIBLE (régimes d'un restaurant).
// Les membres du groupe (association APPARTENIR) sont dans MembreModel.

class GroupeModel
{
    private $bdd;

    // Garde la connexion à la base de données pour les requêtes du modèle.
    public function __construct($bdd)
    {
        $this->bdd = $bdd;
    }

    // ---------- GROUPE ----------

    // READ : groupes de l'utilisateur, le dernier rejoint en premier, avec leur nombre de membres.
    public function lister($idUtilisateur)
    {
        $sql = "SELECT g.id_groupe AS id, g.nom_groupe AS nom, COUNT(tous.id_utilisateur) AS nb_membres
                FROM appartenir a
                JOIN groupe g ON g.id_groupe = a.id_groupe
                JOIN appartenir tous ON tous.id_groupe = g.id_groupe
                WHERE a.id_utilisateur = :id
                GROUP BY g.id_groupe, g.nom_groupe, a.date_ajout
                ORDER BY a.date_ajout DESC, g.id_groupe DESC";
        $req = $this->bdd->prepare($sql);
        $req->bindParam(":id", $idUtilisateur);
        $req->execute();
        return $req->fetchAll();
    }

    // READ : nom et code d'invitation d'un groupe.
    public function trouver($idGroupe)
    {
        $req = $this->bdd->prepare("SELECT id_groupe AS id, nom_groupe AS nom, code_invitation AS code FROM groupe WHERE id_groupe = :groupe");
        $req->bindParam(":groupe", $idGroupe);
        $req->execute();
        return $req->fetch();
    }

    // READ : id du groupe qui a ce code d'invitation (false si aucun).
    public function trouverParCode($code)
    {
        $req = $this->bdd->prepare("SELECT id_groupe FROM groupe WHERE code_invitation = :code");
        $req->bindParam(":code", $code);
        $req->execute();
        return $req->fetchColumn();
    }

    // Crée un code d'invitation qui n'existe pas encore, par exemple GRL-7K2Q
    // (sans 0, O, 1 ni I pour éviter les confusions).
    public function nouveauCode()
    {
        $lettres = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = 'GRL-';
            for ($i = 0; $i < 4; $i++) {
                $code = $code . $lettres[random_int(0, strlen($lettres) - 1)];
            }
        } while ($this->trouverParCode($code) !== false);
        return $code;
    }

    // CREATE : nouveau groupe avec son code d'invitation, renvoie son id.
    // Cardinalité 1,n : le contrôleur ajoute aussitôt le créateur (MembreModel::ajouter) dans la même transaction.
    public function creer($nom)
    {
        $code = $this->nouveauCode();
        $req = $this->bdd->prepare("INSERT INTO groupe (nom_groupe, code_invitation) VALUES (:nom, :code)");
        $req->bindParam(":nom", $nom);
        $req->bindParam(":code", $code);
        $req->execute();
        return (int) $this->bdd->lastInsertId();
    }

    // UPDATE : renomme le groupe.
    public function modifier($idGroupe, $nom)
    {
        $req = $this->bdd->prepare("UPDATE groupe SET nom_groupe = :nom WHERE id_groupe = :groupe");
        $req->bindParam(":nom", $nom);
        $req->bindParam(":groupe", $idGroupe);
        $req->execute();
    }

    // DELETE : supprime le groupe. Les clés étrangères (ON DELETE CASCADE) suppriment aussi
    // ses membres, ses sessions de vote, leurs propositions et leurs votes.
    public function supprimer($idGroupe)
    {
        $req = $this->bdd->prepare("DELETE FROM groupe WHERE id_groupe = :groupe");
        $req->bindParam(":groupe", $idGroupe);
        $req->execute();
    }

    // ---------- ORGANISER : sessions de vote du groupe ----------

    // READ (ORGANISER + RETENIR) : dernière session de vote du groupe, avec les secondes restantes
    // avant la clôture, son mode de décision et le restaurant retenu s'il y en a un.
    public function derniereSession($idGroupe)
    {
        $sql = "SELECT s.id_session AS id, s.id_groupe, s.date_sortie, s.budget_max, s.mode_decision,
                       s.id_restaurant, r.nom_restaurant AS nom_retenu,
                       TIMESTAMPDIFF(SECOND, NOW(), s.statut) AS reste,
                       (s.date_sortie >= NOW()) AS a_venir
                FROM session_vote s
                LEFT JOIN restaurant r ON r.id_restaurant = s.id_restaurant
                WHERE s.id_groupe = :groupe
                ORDER BY s.id_session DESC
                LIMIT 1";
        $req = $this->bdd->prepare($sql);
        $req->bindParam(":groupe", $idGroupe);
        $req->execute();
        return $req->fetch();
    }

    // READ (ORGANISER + APPARTENIR) : une session, seulement si l'utilisateur est membre du groupe qui l'organise.
    public function sessionDuMembre($idUtilisateur, $idSession)
    {
        $sql = "SELECT s.id_session AS id, s.id_groupe, s.budget_max, s.mode_decision, s.id_restaurant,
                       TIMESTAMPDIFF(SECOND, NOW(), s.statut) AS reste
                FROM session_vote s
                JOIN appartenir a ON a.id_groupe = s.id_groupe
                WHERE s.id_session = :session AND a.id_utilisateur = :id";
        $req = $this->bdd->prepare($sql);
        $req->bindParam(":session", $idSession);
        $req->bindParam(":id", $idUtilisateur);
        $req->execute();
        return $req->fetch();
    }

    // Statut d'une session : "ouverte" ou "close".
    // Dans la base, l'attribut statut du MCD est un DATETIME : c'est le moment où la session passe
    // de "ouverte" à "close" (clôture du vote). Elle est aussi close dès qu'un restaurant est retenu.
    public function statut($session)
    {
        if ($session['id_restaurant'] !== null || (int) $session['reste'] <= 0) {
            return 'close';
        }
        return 'ouverte';
    }

    // CREATE (ORGANISER) : le groupe ouvre une session de vote.
    // statut = clôture dans $minutes minutes, et au plus tard à l'heure de la sortie.
    // mode_decision = "majorite" (une voix par membre) ou "consensus" (plusieurs restos approuvés par membre).
    public function organiser($idGroupe, $dateSortie, $budgetMax, $minutes, $mode)
    {
        $sql = "INSERT INTO session_vote (date_sortie, budget_max, statut, mode_decision, id_groupe)
                VALUES (:sortie, :budget, LEAST(DATE_ADD(NOW(), INTERVAL :minutes MINUTE), CAST(:fin AS DATETIME)), :mode, :groupe)";
        $req = $this->bdd->prepare($sql);
        $req->bindParam(":sortie", $dateSortie);
        $req->bindParam(":budget", $budgetMax);
        $req->bindParam(":minutes", $minutes, PDO::PARAM_INT);
        $req->bindParam(":fin", $dateSortie);
        $req->bindParam(":mode", $mode);
        $req->bindParam(":groupe", $idGroupe);
        $req->execute();
    }

    // ---------- PROPOSITION : PROPOSER, PORTER SUR, REGROUPER ----------

    // READ : propositions regroupées dans une session (REGROUPER), dans l'ordre où elles ont été faites, avec :
    // l'auteur (PROPOSER), le restaurant et son type (PORTER SUR + CLASSER), ses régimes compatibles
    // (ÊTRE COMPATIBLE), le nombre de votes (VOTER) et moi = 1 si l'utilisateur a voté pour elle.
    public function propositions($idSession, $idUtilisateur)
    {
        $sql = "SELECT p.id_proposition AS id, p.id_utilisateur AS auteur, u.prenom AS prenom_auteur,
                       r.id_restaurant AS id_resto, r.nom_restaurant AS nom, r.google_place_id AS code, t.libelle_type AS type,
                       (SELECT GROUP_CONCAT(rg.libelle_regime ORDER BY rg.id_regime SEPARATOR '|') FROM compatible c
                        JOIN regime rg ON rg.id_regime = c.id_regime
                        WHERE c.id_restaurant = r.id_restaurant) AS regimes,
                       COUNT(v.id_utilisateur) AS voix,
                       COALESCE(SUM(v.id_utilisateur = :id), 0) AS moi
                FROM proposition p
                JOIN utilisateur u ON u.id_utilisateur = p.id_utilisateur
                JOIN restaurant r ON r.id_restaurant = p.id_restaurant
                JOIN type_cuisine t ON t.id_type = r.id_type
                LEFT JOIN voter v ON v.id_proposition = p.id_proposition
                WHERE p.id_session = :session
                GROUP BY p.id_proposition, p.id_utilisateur, u.prenom, r.id_restaurant, r.nom_restaurant, r.google_place_id, t.libelle_type
                ORDER BY p.id_proposition ASC";
        $req = $this->bdd->prepare($sql);
        $req->bindParam(":id", $idUtilisateur);
        $req->bindParam(":session", $idSession);
        $req->execute();
        return $req->fetchAll();
    }

    // READ (REGROUPER) : session à laquelle appartient une proposition (false si elle n'existe pas).
    public function sessionDeLaProposition($idProposition)
    {
        $req = $this->bdd->prepare("SELECT id_session FROM proposition WHERE id_proposition = :prop");
        $req->bindParam(":prop", $idProposition);
        $req->execute();
        return $req->fetchColumn();
    }

    // READ : vrai si une proposition de la session porte déjà sur ce restaurant.
    public function dejaPropose($idSession, $idRestaurant)
    {
        $req = $this->bdd->prepare("SELECT COUNT(*) FROM proposition WHERE id_session = :session AND id_restaurant = :resto");
        $req->bindParam(":session", $idSession);
        $req->bindParam(":resto", $idRestaurant);
        $req->execute();
        return $req->fetchColumn() > 0;
    }

    // CREATE (PROPOSER + PORTER SUR + REGROUPER) : une proposition a exactement un auteur,
    // un restaurant et une session (cardinalités 1,1). La date_proposition est remplie par la base.
    public function proposer($idUtilisateur, $idRestaurant, $idSession)
    {
        $req = $this->bdd->prepare("INSERT INTO proposition (id_utilisateur, id_restaurant, id_session) VALUES (:id, :resto, :session)");
        $req->bindParam(":id", $idUtilisateur);
        $req->bindParam(":resto", $idRestaurant);
        $req->bindParam(":session", $idSession);
        $req->execute();
    }

    // ---------- ÊTRE COMPATIBLE ----------

    // CREATE (ÊTRE COMPATIBLE) : enregistre les régimes avec lesquels le restaurant est compatible
    // (ex : array('Halal')). Un régime absent de la table regime est ignoré, un doublon aussi.
    public function rendreCompatible($idRestaurant, $libelles)
    {
        $req = $this->bdd->prepare("INSERT IGNORE INTO compatible (id_restaurant, id_regime)
                                    SELECT :resto, id_regime FROM regime WHERE libelle_regime = :libelle");
        foreach ($libelles as $libelle) {
            $req->bindValue(":resto", $idRestaurant);
            $req->bindValue(":libelle", $libelle);
            $req->execute();
        }
    }

    // ---------- VOTER ----------

    // READ (VOTER) : qui a voté pour quelle proposition dans une session.
    public function votants($idSession)
    {
        $sql = "SELECT v.id_proposition, u.id_utilisateur AS id, u.prenom, u.nom
                FROM voter v
                JOIN proposition p ON p.id_proposition = v.id_proposition
                JOIN utilisateur u ON u.id_utilisateur = v.id_utilisateur
                WHERE p.id_session = :session
                ORDER BY v.date_vote ASC";
        $req = $this->bdd->prepare($sql);
        $req->bindParam(":session", $idSession);
        $req->execute();
        return $req->fetchAll();
    }

    // READ (VOTER) : vrai si l'utilisateur a déjà voté pour cette proposition.
    public function aVote($idUtilisateur, $idProposition)
    {
        $req = $this->bdd->prepare("SELECT COUNT(*) FROM voter WHERE id_utilisateur = :id AND id_proposition = :prop");
        $req->bindParam(":id", $idUtilisateur);
        $req->bindParam(":prop", $idProposition);
        $req->execute();
        return $req->fetchColumn() > 0;
    }

    // CREATE (VOTER) : l'association est n,n, donc la règle dépend du mode_decision de la session :
    // - "majorite" : une seule voix par membre et par session, on retire d'abord son ancien vote ;
    // - "consensus" : le membre approuve autant de propositions qu'il veut.
    // La date_vote est remplie par la base.
    public function voter($idUtilisateur, $idProposition, $idSession, $mode)
    {
        if ($mode == 'majorite') {
            $req = $this->bdd->prepare("DELETE v FROM voter v JOIN proposition p ON p.id_proposition = v.id_proposition
                                        WHERE v.id_utilisateur = :id AND p.id_session = :session");
            $req->bindParam(":id", $idUtilisateur);
            $req->bindParam(":session", $idSession);
            $req->execute();
        }

        $req = $this->bdd->prepare("INSERT INTO voter (id_utilisateur, id_proposition) VALUES (:id, :prop)");
        $req->bindParam(":id", $idUtilisateur);
        $req->bindParam(":prop", $idProposition);
        $req->execute();
    }

    // DELETE (VOTER) : retire le vote de l'utilisateur sur cette proposition.
    public function retirerVote($idUtilisateur, $idProposition)
    {
        $req = $this->bdd->prepare("DELETE FROM voter WHERE id_utilisateur = :id AND id_proposition = :prop");
        $req->bindParam(":id", $idUtilisateur);
        $req->bindParam(":prop", $idProposition);
        $req->execute();
    }

    // ---------- RETENIR : décision de la session ----------

    // Propositions qui ont le plus de votes (tableau vide si personne n'a encore voté).
    // En "majorite" ce sont les plus votées ; en "consensus" celles approuvées par le plus de membres.
    public function enTete($propositions)
    {
        $max = 0;
        foreach ($propositions as $proposition) {
            if ((int) $proposition['voix'] > $max) {
                $max = (int) $proposition['voix'];
            }
        }

        $enTete = array();
        if ($max == 0) {
            return $enTete;
        }
        foreach ($propositions as $proposition) {
            if ((int) $proposition['voix'] == $max) {
                $enTete[] = $proposition;
            }
        }
        return $enTete;
    }

    // UPDATE (RETENIR, cardinalité 0,1) : la session retient un seul restaurant, ce qui la clôt.
    public function retenir($idSession, $idRestaurant)
    {
        $req = $this->bdd->prepare("UPDATE session_vote SET id_restaurant = :resto WHERE id_session = :session");
        $req->bindParam(":resto", $idRestaurant);
        $req->bindParam(":session", $idSession);
        $req->execute();
    }

    // Roulette : tire au sort un restaurant parmi les ex-æquo en tête, le retient pour la session
    // et renvoie son nom (null s'il n'y a aucun vote).
    public function departager($idSession)
    {
        $enTete = $this->enTete($this->propositions($idSession, 0));
        if (count($enTete) == 0) {
            return null;
        }

        $elu = $enTete[random_int(0, count($enTete) - 1)];
        $this->retenir($idSession, $elu['id_resto']);
        return $elu['nom'];
    }
}
