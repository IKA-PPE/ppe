<?php
// Modèle Explorer : récupère le campus, les restaurants proches et leurs distances

class ExplorerModel
{
    private $bdd;

    public function __construct($bdd)
    {
        $this->bdd = $bdd;
    }

    // Récupère l'établissement de l'étudiant connecté
    public function campusDe($idUtilisateur)
    {
        $req = $this->bdd->prepare("SELECT e.id_etablissement AS id, e.nom, e.ville, e.latitude AS lat, e.longitude AS lng
                                    FROM utilisateur u
                                    JOIN etablissement e ON e.id_etablissement = u.id_etablissement
                                    WHERE u.id_utilisateur = :id");
        $req->bindParam(':id', $idUtilisateur);
        $req->execute();
        $campus = $req->fetch();

        if (!$campus || $campus['lat'] === null || $campus['lng'] === null) {
            return null;
        }

        $campus['id']  = (int) $campus['id'];
        $campus['lat'] = (float) $campus['lat'];
        $campus['lng'] = (float) $campus['lng'];
        return $campus;
    }

    // Les restos d'une zone sont gardés en base 7 jours : OpenStreetMap n'est appelé qu'une fois par campus.
    const DUREE_CACHE = 604800;

    // Zone que le navigateur doit charger lui-même quand le serveur n'a pas pu joindre OpenStreetMap
    // (lue par view/layout/footer.php, qui ajoute alors public/asset/js/restos.js).
    public static $aCharger = null;

    // Une zone = position arrondie à ~100 m : le campus et « Ma position » partagent le même cache.
    public static function cleZone($lat, $lng)
    {
        return sprintf('%.3f_%.3f', $lat, $lng);
    }

    // Récupère les restaurants dans un rayon de 1200 m (~15 min à pied)
    public function autour($lat, $lng)
    {
        $cle = self::cleZone($lat, $lng);
        $cache = $this->lireCache($cle);
        if ($cache && strtotime($cache['date_maj']) > time() - self::DUREE_CACHE) {
            return $cache['restos'];
        }

        // Si le serveur n'a pas pu joindre OpenStreetMap il y a moins de 15 min, on ne refait pas
        // attendre l'étudiant (jusqu'à 10 s) : on passe directement par son navigateur.
        $elements = null;
        $serveurBloque = isset($_SESSION['overpass_ko']) && time() - $_SESSION['overpass_ko'] < 900;
        if (!$serveurBloque) {
            $elements = $this->appelerOverpass($this->requeteOverpass($lat, $lng));
            if ($elements === null) {
                $_SESSION['overpass_ko'] = time();
            }
        }
        if ($elements !== null) {
            $restaurants = $this->restosDepuis($elements, $lat, $lng, true);
            $this->ecrireCache($cle, $restaurants);
            return $restaurants;
        }

        // OpenStreetMap ne répond pas au serveur : une liste un peu ancienne vaut mieux que rien
        if ($cache) {
            return $cache['restos'];
        }

        // Rien en base : le navigateur de l'étudiant va interroger OpenStreetMap à la place du serveur
        self::$aCharger = ['cle' => $cle, 'requete' => $this->requeteOverpass($lat, $lng)];
        $_SESSION['restos_attendus'][$cle] = [$lat, $lng];
        return $this->restosDepuis([], $lat, $lng, false);
    }

    // Enregistre les restos trouvés par le navigateur (voir controller/restosController.php).
    // Les données viennent du client : on ne garde que les champs utiles, et seulement près de la zone.
    public function enregistrerDepuisNavigateur($lat, $lng, $elements)
    {
        $tagsUtiles = ['name', 'amenity', 'cuisine', 'opening_hours', 'addr:housenumber', 'addr:street', 'diet:halal', 'diet:vegan'];
        $propres = [];

        foreach (array_slice($elements, 0, 4000) as $el) {
            if (!is_array($el) || !isset($el['id'], $el['lat'], $el['lon']) || !is_numeric($el['id']) || !is_numeric($el['lat']) || !is_numeric($el['lon'])) {
                continue;
            }
            if ($this->estimerMetres((float) $el['lat'], (float) $el['lon'], $lat, $lng) > 2500) {
                continue;
            }
            $tags = [];
            foreach ($tagsUtiles as $tag) {
                if (isset($el['tags'][$tag]) && is_string($el['tags'][$tag])) {
                    $tags[$tag] = mb_substr($el['tags'][$tag], 0, 200);
                }
            }
            if (!in_array($tags['amenity'] ?? '', ['restaurant', 'fast_food'])) {
                continue;
            }
            $propres[] = [
                'type' => ($el['type'] ?? '') === 'way' ? 'way' : 'node',
                'id'   => (int) $el['id'],
                'lat'  => (float) $el['lat'],
                'lon'  => (float) $el['lon'],
                'tags' => $tags,
            ];
        }

        $restaurants = $this->restosDepuis($propres, $lat, $lng, true);
        $this->ecrireCache(self::cleZone($lat, $lng), $restaurants);
        return count($restaurants);
    }

    private function requeteOverpass($lat, $lng)
    {
        $zone = 'around:1200,' . $lat . ',' . $lng;
        return '[out:json][timeout:25];(node["amenity"~"^(restaurant|fast_food)$"]["name"](' . $zone . ');way["amenity"~"^(restaurant|fast_food)$"]["name"](' . $zone . '););out center tags;';
    }

    // Transforme la réponse d'OpenStreetMap en liste de restos triés par distance
    private function restosDepuis($elements, $lat, $lng, $calculerDistances)
    {
        $restaurants = [];
        $dejaVus = [];

        // Fast-foods populaires absents d'OpenStreetMap
        foreach ($this->fastFoodsEtudiants() as $resto) {
            $metres = $this->estimerMetres($resto['lat'], $resto['lng'], $lat, $lng);
            if ($metres <= 1200) {
                $resto['metres'] = $metres;
                $resto['min'] = max(1, (int) round($metres / 80));
                $dejaVus[$this->simplifier($resto['nom'])] = true;
                $restaurants[] = $resto;
            }
        }

        // Restaurants renvoyés par OpenStreetMap
        foreach ($elements as $el) {
            $tags = $el['tags'] ?? [];
            $rLat = $el['lat'] ?? ($el['center']['lat'] ?? null);
            $rLng = $el['lon'] ?? ($el['center']['lon'] ?? null);
            $nom  = trim($tags['name'] ?? '');

            if ($nom === '' || $rLat === null) {
                continue;
            }

            $nomSimple = $this->simplifier($nom);
            $cle = $nomSimple . round($rLat, 4);
            if (isset($dejaVus[$cle]) || isset($dejaVus[$nomSimple])) {
                continue;
            }
            $dejaVus[$cle] = true;

            $metres = $this->estimerMetres((float) $rLat, (float) $rLng, $lat, $lng);
            $restaurants[] = [
                'id'         => substr($el['type'], 0, 1) . $el['id'],
                'nom'        => $nom,
                'rue'        => trim(($tags['addr:housenumber'] ?? '') . ' ' . ($tags['addr:street'] ?? '')),
                'lat'        => (float) $rLat,
                'lng'        => (float) $rLng,
                'metres'     => $metres,
                'min'        => max(1, (int) round($metres / 80)),
                'amenity'    => $tags['amenity'] ?? 'restaurant',
                'cuisine'    => $tags['cuisine'] ?? '',
                'horaire'    => $tags['opening_hours'] ?? '',
                'diet_halal' => $tags['diet:halal'] ?? '',
                'diet_vegan' => $tags['diet:vegan'] ?? '',
            ];
        }

        usort($restaurants, function ($a, $b) { return $a['metres'] - $b['metres']; });
        return $calculerDistances ? $this->vraiesDistances($restaurants, $lat, $lng) : $restaurants;
    }

    // Interroge OpenStreetMap avec un serveur de secours.
    // Renvoie la liste (éventuellement vide) ou null si aucun serveur n'a répondu correctement.
    private function appelerOverpass($requete)
    {
        $serveurs = ['https://overpass-api.de/api/interpreter', 'https://overpass.openstreetmap.fr/api/interpreter'];
        foreach ($serveurs as $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => 'data=' . urlencode($requete),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_USERAGENT      => 'FoodFinderPPE/1.0',
            ]);
            $json = json_decode((string) curl_exec($ch), true);
            curl_close($ch);
            // « remark » = Overpass a coupé la requête (surcharge) : la réponse n'est pas complète
            if (isset($json['elements']) && is_array($json['elements']) && empty($json['remark'])) {
                return $json['elements'];
            }
        }
        return null;
    }

    // Cache des restos par zone. La table est aussi dans script.sql ; on la crée ici
    // pour les bases déjà en place (hébergement) qui ne l'ont pas encore.
    private function preparerCache()
    {
        $this->bdd->exec("CREATE TABLE IF NOT EXISTS restos_zone (
                              cle VARCHAR(30) PRIMARY KEY,
                              restos MEDIUMTEXT NOT NULL,
                              date_maj DATETIME NOT NULL
                          )");
    }

    private function lireCache($cle)
    {
        $this->preparerCache();
        $req = $this->bdd->prepare("SELECT restos, date_maj FROM restos_zone WHERE cle = ?");
        $req->execute([$cle]);
        $ligne = $req->fetch();
        if (!$ligne) {
            return null;
        }
        $restos = json_decode($ligne['restos'], true);
        return is_array($restos) ? ['restos' => $restos, 'date_maj' => $ligne['date_maj']] : null;
    }

    private function ecrireCache($cle, $restaurants)
    {
        $this->preparerCache();
        $req = $this->bdd->prepare("INSERT INTO restos_zone (cle, restos, date_maj) VALUES (?, ?, NOW())
                                    ON DUPLICATE KEY UPDATE restos = VALUES(restos), date_maj = NOW()");
        $req->execute([$cle, json_encode($restaurants, JSON_UNESCAPED_UNICODE)]);
    }

    // Calcule la vraie distance à pied par les rues pour les 60 restos les plus proches
    private function vraiesDistances($restaurants, $latDepart, $lngDepart)
    {
        if (empty($restaurants)) {
            return $restaurants;
        }

        $nb = min(count($restaurants), 60);
        $coords = $lngDepart . ',' . $latDepart;
        for ($i = 0; $i < $nb; $i++) {
            $coords .= ';' . $restaurants[$i]['lng'] . ',' . $restaurants[$i]['lat'];
        }

        $ch = curl_init('https://routing.openstreetmap.de/routed-foot/table/v1/driving/' . $coords . '?sources=0&annotations=distance');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_USERAGENT => 'FoodFinderPPE/1.0']);
        $json = json_decode((string) curl_exec($ch), true);
        curl_close($ch);

        if (!isset($json['distances'][0])) {
            return $restaurants;
        }

        for ($i = 0; $i < $nb; $i++) {
            if ($json['distances'][0][$i + 1] !== null) {
                $metres = (int) round($json['distances'][0][$i + 1]);
                $restaurants[$i]['metres'] = $metres;
                $restaurants[$i]['min']    = max(1, (int) round($metres / 80));
            }
        }

        usort($restaurants, function ($a, $b) { return $a['metres'] - $b['metres']; });
        return $restaurants;
    }

    // Complète les infos d'un restaurant (filtres, prix, badge, couleur)
    public function infos($resto)
    {
        if (!isset($resto['metres'])) {
            $resto['metres'] = $resto['min'] * 80;
        }

        $texte = $this->simplifier($resto['nom'] . ' ' . $resto['cuisine']);
        $nom   = $this->simplifier($resto['nom']);

        $resto['halal']  = in_array($resto['diet_halal'], ['yes', 'only']) || $this->contient($texte, ['halal', 'kebab', 'taco', 'couscous', 'liban', 'turc', 'indien', 'indian', 'maroc', 'crousty', 'pepechicken', 'nach']);
        $resto['vege']   = in_array($resto['diet_vegan'], ['yes', 'only']) || $this->contient($texte, ['salade', 'salad', 'vegan', 'veget']);
        $resto['prix']   = ($resto['amenity'] === 'fast_food') || $this->contient($nom, ['kebab', 'taco', 'snack', 'sandwich', 'crepe', 'burger', 'chicken', 'crousty', 'nach']);
        $resto['petit']  = $resto['prix'];
        $resto['euro']   = $resto['prix'] ? '8 €' : '14 €';
        $resto['ouvert'] = $this->estOuvert($resto['horaire']);
        $resto['connu']  = trim($resto['horaire']) !== '';
        $resto['pres']   = $resto['min'] <= 5;

        $resto['burger'] = $this->contient($texte, ['burger']);
        $resto['poulet'] = $this->contient($texte, ['chicken', 'poulet', 'kfc', 'crousty', 'nach']);
        $resto['pizza']  = $this->contient($texte, ['pizza']);
        $resto['sushi']  = $this->contient($texte, ['sushi', 'japon']);
        $resto['tacos']  = $this->contient($texte, ['taco']);

        $couleurs = ['#ff6b3d', '#e11d48', '#e7c4a0', '#f97316', '#fb7185'];
        $resto['sigle']   = mb_strtoupper(mb_substr(trim($resto['nom']), 0, 3));
        $resto['couleur'] = strlen($resto['nom']) % 5;
        $resto['fond']    = $couleurs[$resto['couleur']];
        $resto['encre']   = ($resto['fond'] === '#e7c4a0') ? '#3f2a1d' : '#fff';

        $badges = [];
        if ($resto['halal']) { $badges[] = 'Halal'; }
        if ($resto['prix'])  { $badges[] = '≤ 10 €'; }
        if ($resto['vege'])  { $badges[] = 'Végé'; }
        $resto['badges'] = implode(' · ', $badges);

        return $resto;
    }

    // Filtre la liste complète selon la recherche et les filtres cochés
    public function filtrer($tous, $recherche, $filtres, $idsRoulette)
    {
        $lieux = [];
        $roulette = [];
        $mot = $this->simplifier($recherche);

        foreach ($tous as $resto) {
            $resto = $this->infos($resto);
            $resto['dans'] = in_array($resto['id'], $idsRoulette);
            if ($resto['dans']) {
                $roulette[] = $resto;
            }
            if ($resto['min'] > 15) {
                continue;
            }

            $garde = true;
            foreach ($filtres as $cle => $actif) {
                if ($actif && empty($resto[$cle])) {
                    $garde = false;
                    break;
                }
            }
            if ($garde && $mot !== '') {
                $garde = str_contains($this->simplifier($resto['nom'] . ' ' . $resto['rue'] . ' ' . $resto['cuisine']), $mot);
            }
            if ($garde) {
                $lieux[] = $resto;
            }
        }

        return ['liste' => array_slice($lieux, 0, 60), 'lieux' => $lieux, 'roulette' => $roulette];
    }

    // Fast-foods étudiants absents d'OpenStreetMap
    private function fastFoodsEtudiants()
    {
        return [
            ['id' => 'f1', 'nom' => 'Pepe Chicken',  'rue' => "104 Rue d'Aboukir",            'lat' => 48.8677, 'lng' => 2.3469, 'amenity' => 'fast_food', 'cuisine' => 'chicken burger',  'horaire' => 'Mo-Su 11:30-23:30', 'diet_halal' => 'yes', 'diet_vegan' => ''],
            ['id' => 'f2', 'nom' => 'Tasty Crousty', 'rue' => '26 Rue Saint-Denis',           'lat' => 48.8605, 'lng' => 2.3486, 'amenity' => 'fast_food', 'cuisine' => 'chicken crousty', 'horaire' => 'Mo-Su 11:30-00:00', 'diet_halal' => 'yes', 'diet_vegan' => ''],
            ['id' => 'f3', 'nom' => 'Nach!',         'rue' => "63 Rue du Château d'Eau",      'lat' => 48.8726, 'lng' => 2.3550, 'amenity' => 'fast_food', 'cuisine' => 'chicken burger',  'horaire' => 'Mo-Su 11:30-23:30', 'diet_halal' => 'yes', 'diet_vegan' => ''],
            ['id' => 'f4', 'nom' => "O'Tacos",       'rue' => '52 Boulevard de Sébastopol',   'lat' => 48.8624, 'lng' => 2.3504, 'amenity' => 'fast_food', 'cuisine' => 'tacos',           'horaire' => 'Mo-Su 11:00-00:00', 'diet_halal' => 'yes', 'diet_vegan' => ''],
            ['id' => 'f5', 'nom' => 'G La Dalle',    'rue' => '6 Boulevard de Bonne Nouvelle','lat' => 48.8705, 'lng' => 2.3508, 'amenity' => 'fast_food', 'cuisine' => 'burger chicken',  'horaire' => 'Mo-Su 11:30-01:00', 'diet_halal' => 'yes', 'diet_vegan' => ''],
        ];
    }

    private function estimerMetres($lat1, $lng1, $lat2, $lng2)
    {
        $nord = ($lat1 - $lat2) * 111320;
        $est  = ($lng1 - $lng2) * 111320 * cos(deg2rad($lat2));
        return (int) round(sqrt($nord * $nord + $est * $est) * 1.25);
    }

    private function contient($texte, $mots)
    {
        foreach ($mots as $mot) {
            if (str_contains($texte, $mot)) {
                return true;
            }
        }
        return false;
    }

    private function simplifier($valeur)
    {
        $valeur = str_replace(
            ['à', 'â', 'ä', 'é', 'è', 'ê', 'ë', 'î', 'ï', 'ô', 'ù', 'û', 'ü', 'ç', "'", '’', '-', '_', ' ', '!', '&'],
            ['a', 'a', 'a', 'e', 'e', 'e', 'e', 'i', 'i', 'o', 'u', 'u', 'u', 'c', '',  '',  '',  '',  '',  '',  ''],
            mb_strtolower((string) $valeur)
        );
        return $valeur;
    }

    private function estOuvert($horaire)
    {
        $horaire = trim((string) $horaire);
        if ($horaire === '' || str_contains($horaire, '24/7')) {
            return true;
        }
        preg_match_all('/(\d{1,2}):(\d{2})-(\d{1,2}):(\d{2})/', $horaire, $plages);
        if (empty($plages[0])) {
            return true;
        }
        $maintenant = (int) date('G') * 60 + (int) date('i');
        for ($i = 0; $i < count($plages[0]); $i++) {
            $debut = (int) $plages[1][$i] * 60 + (int) $plages[2][$i];
            $fin   = (int) $plages[3][$i] * 60 + (int) $plages[4][$i];
            if (($fin > $debut && $maintenant >= $debut && $maintenant < $fin) || ($fin <= $debut && ($maintenant >= $debut || $maintenant < $fin))) {
                return true;
            }
        }
        return false;
    }
}
