<?php

// Connexion à la base. En ligne, l'hébergeur fournit les variables d'environnement DB_* ;
// en local, ce sont les valeurs par défaut qui sont utilisées.
$host = getenv('DB_HOST') ?: 'localhost';
$port = getenv('DB_PORT') ?: '3306';
$db   = getenv('DB_DATABASE') ?: 'foodfinder';
$user = getenv('DB_USERNAME') ?: 'root';

// En ligne : DB_PASSWORD. En local : 'root' (MAMP), puis '' (XAMPP).
$motsDePasse = getenv('DB_PASSWORD') !== false ? [getenv('DB_PASSWORD')] : ['root', ''];

foreach ($motsDePasse as $i => $pass) {
    try {
        $bdd = new PDO("mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4", $user, $pass);
        $bdd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $bdd->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        break;
    } catch (PDOException $e) {
        // 1045 = mot de passe refusé : on essaie le suivant s'il en reste un.
        if ($i < count($motsDePasse) - 1 && strpos($e->getMessage(), '1045') !== false) {
            continue;
        }
        print "Erreur! :" . $e->getMessage() . "<br/>";
        die();
    }
}
