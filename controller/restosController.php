<?php
// Reçoit les restos trouvés par le navigateur quand le serveur n'a pas pu joindre OpenStreetMap
// (voir public/asset/js/restos.js). Ils sont gardés en base pour tout le campus.

include_once(__DIR__ . '/../model/ExplorerModel.php');
include(__DIR__ . '/../private/bdd.php');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

function repondreRestos($code, $donnees)
{
    http_response_code($code);
    echo json_encode($donnees);
    exit;
}

if (!isset($_SESSION['user_id']) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    repondreRestos(403, ['ok' => false]);
}

// On n'accepte que la zone que le serveur a lui-même demandée à ce navigateur
$cle = $_POST['cle'] ?? '';
if (!is_string($cle) || !isset($_SESSION['restos_attendus'][$cle])) {
    repondreRestos(400, ['ok' => false]);
}

$elements = json_decode(is_string($_POST['elements'] ?? null) ? $_POST['elements'] : '', true);
if (!is_array($elements)) {
    repondreRestos(400, ['ok' => false]);
}

list($lat, $lng) = $_SESSION['restos_attendus'][$cle];
$explorer = new ExplorerModel($bdd);
$nb = $explorer->enregistrerDepuisNavigateur($lat, $lng, $elements);
unset($_SESSION['restos_attendus'][$cle]);

repondreRestos(200, ['ok' => true, 'nb' => $nb]);
