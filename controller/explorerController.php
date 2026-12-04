<?php
// Contrôleur de la page Explorer

include_once(__DIR__ . '/../model/ExplorerModel.php');
include(__DIR__ . '/../private/bdd.php');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php?page=connexion');
    exit;
}

class ExplorerController
{
    private $model;

    public function __construct($bdd)
    {
        $this->model = new ExplorerModel($bdd);
    }

    // Ajoute ou retire un restaurant dans la roulette en session
    public function gererRoulette()
    {
        if (!isset($_SESSION['roulette']) || !is_array($_SESSION['roulette'])) {
            $_SESSION['roulette'] = [];
        }
        if (isset($_POST['id_resto'])) {
            $id = $_POST['id_resto'];
            if (in_array($id, $_SESSION['roulette'])) {
                $_SESSION['roulette'] = array_values(array_diff($_SESSION['roulette'], [$id]));
            } else {
                $_SESSION['roulette'][] = $id;
            }
        }
    }

    // Point de départ : position GPS si demandée, sinon établissement de l'étudiant
    public function getDepart()
    {
        if (isset($_GET['lat']) && isset($_GET['lng'])) {
            return ['nom' => 'Ma position', 'ville' => '', 'lat' => (float) $_GET['lat'], 'lng' => (float) $_GET['lng']];
        }
        return $this->model->campusDe($_SESSION['user_id']);
    }

    // Charge les restaurants autour du départ (avec mise en cache dans la session)
    public function getRestaurants($depart)
    {
        if (isset($depart['id']) && !empty($_SESSION['pres_' . $depart['id']])) {
            return $_SESSION['pres_' . $depart['id']];
        }

        $cle = isset($depart['id']) ? 'pres_' . $depart['id'] : 'pos_' . round($depart['lat'], 3) . '_' . round($depart['lng'], 3);
        if (empty($_SESSION[$cle])) {
            $resultats = $this->model->autour($depart['lat'], $depart['lng']);
            if (count($resultats) > 10) {
                $_SESSION[$cle] = $resultats;
            }
            return $resultats;
        }
        return $_SESSION[$cle];
    }

    // Filtre les restaurants et synchronise ceux de "Ma position" avec le cache de la Roulette
    public function filtrer($tous, $recherche, $filtresActifs)
    {
        $resultat = $this->model->filtrer($tous, $recherche, $filtresActifs, $_SESSION['roulette']);

        if (!empty($resultat['roulette'])) {
            $campus = $this->model->campusDe($_SESSION['user_id']);
            if ($campus) {
                $cleCampus = 'pres_' . $campus['id'];
                if (empty($_SESSION[$cleCampus])) {
                    $_SESSION[$cleCampus] = $this->model->autour($campus['lat'], $campus['lng']);
                }
                $idsExistants = array_column($_SESSION[$cleCampus], 'id');
                foreach ($resultat['roulette'] as $resto) {
                    if (!in_array($resto['id'], $idsExistants)) {
                        $_SESSION[$cleCampus][] = $resto;
                    }
                }
            }
        }
        return $resultat;
    }
}

// Préparation des données pour la vue
$controller = new ExplorerController($bdd);
$controller->gererRoulette();

$filtresPrincipaux = ['halal' => 'Halal', 'prix' => '≤ 10 €', 'ouvert' => 'Ouvert', 'vege' => 'Végé'];
$filtresPlus       = ['pres' => '≤ 5 min', 'burger' => 'Burger', 'poulet' => 'Poulet', 'pizza' => 'Pizza', 'sushi' => 'Sushi', 'tacos' => 'Tacos'];

$recherche = trim($_GET['q'] ?? '');
$filtresActifs = [];
foreach (array_merge($filtresPrincipaux, $filtresPlus) as $cle => $label) {
    $filtresActifs[$cle] = isset($_GET[$cle]);
}

$maPosition     = isset($_GET['lat']) && isset($_GET['lng']);
$depart         = $controller->getDepart();
$restaurants    = [];
$restosRoulette = [];
$message        = '';

if (!$depart) {
    $message = "Ton établissement n'est pas encore placé sur la carte : choisis-le dans Compte (liste des suggestions) ou utilise « Ma position ».";
} else {
    $choix          = $controller->filtrer($controller->getRestaurants($depart), $recherche, $filtresActifs);
    $restaurants    = $choix['liste'];
    $restosRoulette = $choix['roulette'];
}

$nombre = count($restaurants);
$plusOuvert = false;
foreach ($filtresPlus as $cle => $label) {
    if ($filtresActifs[$cle]) { $plusOuvert = true; }
}

if (!function_exists('texte')) {
    function texte($val) { return htmlspecialchars((string) $val); }
}
function distance($m) { return $m < 1000 ? $m . ' m' : number_format($m / 1000, 1, ',', '') . ' km'; }
