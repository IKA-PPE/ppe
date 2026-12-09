<?php
// Modèle des membres d'un groupe : association APPARTENIR du MCD
// (utilisateur 0,n - groupe 1,n, avec les attributs role et date_ajout).

class MembreModel
{
    private $bdd;

    // Garde la connexion à la base de données pour les requêtes du modèle.
    public function __construct($bdd)
    {
        $this->bdd = $bdd;
    }

    // READ : vrai si l'utilisateur fait partie du groupe.
    public function estMembre($idUtilisateur, $idGroupe)
    {
        $req = $this->bdd->prepare("SELECT COUNT(*) FROM appartenir WHERE id_utilisateur = :id AND id_groupe = :groupe");
        $req->bindParam(":id", $idUtilisateur);
        $req->bindParam(":groupe", $idGroupe);
        $req->execute();
        return $req->fetchColumn() > 0;
    }

    // READ : membres du groupe, du plus ancien au plus récent, avec :
    // - leur rôle dans le groupe ("createur" ou "membre"),
    // - leur budget_mensuel et ce qu'ils ont dépensé ce mois-ci (EFFECTUER -> DEPENSE),
    // - leurs régimes (SUIVRE -> REGIME), sous la forme "Halal|Végétarien".
    public function lister($idGroupe)
    {
        $sql = "SELECT u.id_utilisateur AS id, u.prenom, u.nom, u.photo, u.budget_mensuel AS budget, a.role,
                       (SELECT COALESCE(SUM(d.montant), 0) FROM depense d
                        WHERE d.id_utilisateur = u.id_utilisateur
                        AND YEAR(d.date_depense) = YEAR(NOW()) AND MONTH(d.date_depense) = MONTH(NOW())) AS depense,
                       (SELECT GROUP_CONCAT(r.libelle_regime ORDER BY r.id_regime SEPARATOR '|') FROM suivre s
                        JOIN regime r ON r.id_regime = s.id_regime
                        WHERE s.id_utilisateur = u.id_utilisateur) AS regimes
                FROM appartenir a
                JOIN utilisateur u ON u.id_utilisateur = a.id_utilisateur
                WHERE a.id_groupe = :groupe
                ORDER BY a.date_ajout ASC";
        $req = $this->bdd->prepare($sql);
        $req->bindParam(":groupe", $idGroupe);
        $req->execute();
        return $req->fetchAll();
    }

    // CREATE : ajoute l'utilisateur dans le groupe avec son rôle ("createur" ou "membre").
    // La date_ajout est remplie par la base.
    public function ajouter($idUtilisateur, $idGroupe, $role)
    {
        $req = $this->bdd->prepare("INSERT INTO appartenir (id_utilisateur, id_groupe, role) VALUES (:id, :groupe, :role)");
        $req->bindParam(":id", $idUtilisateur);
        $req->bindParam(":groupe", $idGroupe);
        $req->bindParam(":role", $role);
        $req->execute();
    }

    // DELETE : retire l'utilisateur du groupe et renvoie le nombre de membres restants.
    // À 0, le groupe doit être supprimé (GroupeModel::supprimer) pour respecter la cardinalité 1,n.
    public function retirer($idUtilisateur, $idGroupe)
    {
        $req = $this->bdd->prepare("DELETE FROM appartenir WHERE id_utilisateur = :id AND id_groupe = :groupe");
        $req->bindParam(":id", $idUtilisateur);
        $req->bindParam(":groupe", $idGroupe);
        $req->execute();

        $req = $this->bdd->prepare("SELECT COUNT(*) FROM appartenir WHERE id_groupe = :groupe");
        $req->bindParam(":groupe", $idGroupe);
        $req->execute();
        return (int) $req->fetchColumn();
    }
}
