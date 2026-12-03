<?php
// Contrôleur de la page Explorer : prépare les données pour la vue

include_once(__DIR__ . '/../model/ExplorerModel.php');
include(__DIR__ . '/../private/bdd.php');

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Vérifie que l'étudiant est connecté
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php?page=connexion');
    exit;
}

class ExplorerController
{
    private $explorerModel;

    public function __construct($bdd)
    {
        $this->explorerModel = new ExplorerModel($bdd);
    }

    // Ajoute ou retire un restaurant dans la roulette (stockée en session)
    public function gererRoulette()
    {
        if (!isset($_SESSION['roulette'])) {
            $_SESSION['roulette'] = array();
        }

        if (isset($_POST['id_resto'])) {
            $idResto = $_POST['id_resto'];
            $nouvelleRoulette = array();
            $dejaPresent = false;

            foreach ($_SESSION['roulette'] as $id) {
                if ($id == $idResto) {
                    $dejaPresent = true;
                } else {
                    $nouvelleRoulette[] = $id;
                }
            }

            if (!$dejaPresent) {
                $nouvelleRoulette[] = $idResto;
            }

            $_SESSION['roulette'] = $nouvelleRoulette;
        }
    }

    // Retourne le point de départ : position GPS si demandée, sinon établissement de l'étudiant
    public function getDepart()
    {
        if (isset($_GET['lat']) && isset($_GET['lng'])) {
            return array(
                'nom'   => 'Ma position',
                'ville' => '',
                'lat'   => (float) $_GET['lat'],
                'lng'   => (float) $_GET['lng'],
            );
        }

        return $this->explorerModel->getEtablissement($_SESSION['user_id']);
    }

    // Récupère les restaurants autour du point de départ (avec mise en session pour éviter de rappeler l'API)
    public function getRestaurants($depart)
    {
        // Arrondi à 3 décimales (~100 m) pour réutiliser le cache même si le GPS bouge légèrement
        $cleSession = 'restos_v2_' . round($depart['lat'], 3) . '_' . round($depart['lng'], 3);

        // Si c'est l'établissement et que l'Accueil a déjà chargé ses restos, on les réutilise directement
        if (isset($depart['id']) && !empty($_SESSION['pres_' . $depart['id']])) {
            return $_SESSION['pres_' . $depart['id']];
        }

        if (empty($_SESSION[$cleSession])) {
            $resultats = $this->explorerModel->getRestaurantsProches($depart['lat'], $depart['lng']);
            // On ne met en session que si l'API OpenStreetMap a bien répondu
            if (count($resultats) > 10) {
                $_SESSION[$cleSession] = $resultats;
            }
            return $resultats;
        }

        return $_SESSION[$cleSession];
    }

    // Applique la recherche et les filtres, puis récupère aussi les restos de la roulette
    public function filtrerRestaurants($tousLesRestos, $recherche, $filtresActifs)
    {
        $restaurants = array();
        $restosRoulette = array();

        foreach ($tousLesRestos as $resto) {
            $resto = $this->explorerModel->ajouterInfos($resto);
            $resto['dans_roulette'] = in_array($resto['id'], $_SESSION['roulette']);

            if ($resto['dans_roulette']) {
                $restosRoulette[] = $resto;
            }

            if ($resto['min'] <= 15 && $this->explorerModel->correspond($resto, $recherche, $filtresActifs)) {
                $restaurants[] = $resto;
            }
        }

        return array(
            'restaurants'    => array_slice($restaurants, 0, 60),
            'restosRoulette' => $restosRoulette,
        );
    }

    // Ajoute les restos sélectionnés (y compris depuis "Ma position") dans le cache lu par la Roulette
    public function synchroniserRoulette($restosRoulette)
    {
        if (empty($restosRoulette)) {
            return;
        }

        $campus = $this->explorerModel->getEtablissement($_SESSION['user_id']);
        if (!$campus) {
            return;
        }

        $cleCampus = 'pres_' . $campus['id'];
        if (empty($_SESSION[$cleCampus]) || !is_array($_SESSION[$cleCampus])) {
            $_SESSION[$cleCampus] = $this->explorerModel->getRestaurantsProches($campus['lat'], $campus['lng']);
        }

        foreach ($restosRoulette as $resto) {
            $dejaPresent = false;
            foreach ($_SESSION[$cleCampus] as $existant) {
                if ($existant['id'] == $resto['id']) {
                    $dejaPresent = true;
                    break;
                }
            }
            if (!$dejaPresent) {
                $_SESSION[$cleCampus][] = $resto;
            }
        }
    }
}

// --- Exécution du contrôleur pour préparer les variables de la vue ---

$explorerController = new ExplorerController($bdd);
$explorerController->gererRoulette();

$filtresPrincipaux = array(
    'halal'  => 'Halal',
    'prix'   => '≤ 10 €',
    'ouvert' => 'Ouvert',
    'vege'   => 'Végé',
);

$filtresPlus = array(
    'pres'   => '≤ 5 min',
    'burger' => 'Burger',
    'poulet' => 'Poulet',
    'pizza'  => 'Pizza',
    'sushi'  => 'Sushi',
    'tacos'  => 'Tacos',
);

$tousLesFiltres = array_merge($filtresPrincipaux, $filtresPlus);

$recherche = '';
if (isset($_GET['q'])) {
    $recherche = trim($_GET['q']);
}

$filtresActifs = array();
foreach ($tousLesFiltres as $cle => $libelle) {
    $filtresActifs[$cle] = isset($_GET[$cle]);
}

$maPosition = (isset($_GET['lat']) && isset($_GET['lng']));
$depart = $explorerController->getDepart();

$message = '';
$restaurants = array();
$restosRoulette = array();

if ($depart == null) {
    $message = "Adresse de l'établissement introuvable. Utilise le bouton « Ma position ».";
} else {
    $tousLesRestos = $explorerController->getRestaurants($depart);
    $resultat = $explorerController->filtrerRestaurants($tousLesRestos, $recherche, $filtresActifs);
    $restaurants = $resultat['restaurants'];
    $restosRoulette = $resultat['restosRoulette'];
    $explorerController->synchroniserRoulette($restosRoulette);
}

$nombre = count($restaurants);

// Ouvre le bloc "Plus de filtres" si un filtre supplémentaire est coché
$plusOuvert = false;
foreach ($filtresPlus as $cle => $libelle) {
    if ($filtresActifs[$cle]) {
        $plusOuvert = true;
    }
}

// Sécurise les chaînes affichées dans le HTML (protection XSS)
if (!function_exists('texte')) {
    function texte($valeur)
    {
        return htmlspecialchars((string) $valeur);
    }
}

// Formate une distance en mètres ou en kilomètres (ex: 350 m ou 1,2 km)
function distance($metres)
{
    if ($metres < 1000) {
        return $metres . ' m';
    }
    return number_format($metres / 1000, 1, ',', '') . ' km';
}
?>
