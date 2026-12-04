<?php
// Modèle de la page Explorer : accès à la base de données et aux APIs (restaurants + distances)

class ExplorerModel
{
    private $bdd;

    // Garde la connexion à la base de données pour les requêtes du modèle.
    public function __construct($bdd)
    {
        $this->bdd = $bdd;
    }

    // Récupère l'établissement de l'utilisateur connecté dans la base de données
    public function getEtablissement($idUtilisateur)
    {
        $req = $this->bdd->prepare("SELECT e.id_etablissement AS id, e.nom, e.adresse, e.ville, e.latitude AS lat, e.longitude AS lng
                                    FROM utilisateur u
                                    JOIN etablissement e ON e.id_etablissement = u.id_etablissement
                                    WHERE u.id_utilisateur = :id");
        $req->bindParam(':id', $idUtilisateur);
        $req->execute();
        $etablissement = $req->fetch();

        if (!$etablissement || $etablissement['lat'] === null || $etablissement['lng'] === null) {
            return null;
        }

        $etablissement['id'] = (int) $etablissement['id'];
        $etablissement['lat'] = (float) $etablissement['lat'];
        $etablissement['lng'] = (float) $etablissement['lng'];

        return $etablissement;
    }

    // Récupère tous les restaurants dans un rayon de 1200 m (~15 min à pied) autour d'une position
    public function getRestaurantsProches($lat, $lng)
    {
        // Requête envoyée à OpenStreetMap (Overpass) pour trouver les restaurants et fast-foods
        $zone = 'around:1200,' . $lat . ',' . $lng;
        $requete = '[out:json][timeout:15];('
            . 'node["amenity"~"^(restaurant|fast_food)$"]["name"](' . $zone . ');'
            . 'way["amenity"~"^(restaurant|fast_food)$"]["name"](' . $zone . ');'
            . ');out center tags;';

        $elements = $this->appelerOverpass($requete);

        $restaurants = array();
        $dejaVus = array();

        // 1. On ajoute quelques fast-foods connus des étudiants absents d'OpenStreetMap s'ils sont proches
        foreach ($this->getFastFoodsEtudiants() as $resto) {
            $metres = $this->estimerMetres($resto['lat'], $resto['lng'], $lat, $lng);
            if ($metres <= 1500) {
                $resto['metres'] = $metres;
                $resto['min'] = max(1, (int) round($metres / 80));
                $dejaVus[$this->simplifier($resto['nom'])] = true;
                $restaurants[] = $resto;
            }
        }

        // 2. On ajoute tous les restaurants renvoyés par OpenStreetMap
        foreach ($elements as $element) {
            $tags = isset($element['tags']) ? $element['tags'] : array();

            if (isset($element['lat'])) {
                $restoLat = (float) $element['lat'];
                $restoLng = (float) $element['lon'];
            } elseif (isset($element['center']['lat'])) {
                $restoLat = (float) $element['center']['lat'];
                $restoLng = (float) $element['center']['lon'];
            } else {
                continue;
            }

            $nom = isset($tags['name']) ? trim($tags['name']) : '';
            $nomSimple = $this->simplifier($nom);
            $cleUnique = $nomSimple . round($restoLat, 4);

            // On ignore les restaurants sans nom ou déjà présents dans la liste
            if ($nom == '' || isset($dejaVus[$cleUnique]) || isset($dejaVus[$nomSimple])) {
                continue;
            }
            $dejaVus[$cleUnique] = true;

            $numero = isset($tags['addr:housenumber']) ? $tags['addr:housenumber'] : '';
            $voie = isset($tags['addr:street']) ? $tags['addr:street'] : '';
            $metres = $this->estimerMetres($restoLat, $restoLng, $lat, $lng);

            $restaurants[] = array(
                'id'         => substr($element['type'], 0, 1) . $element['id'],
                'nom'        => $nom,
                'rue'        => trim($numero . ' ' . $voie),
                'lat'        => $restoLat,
                'lng'        => $restoLng,
                'metres'     => $metres,
                'min'        => max(1, (int) round($metres / 80)),
                'amenity'    => isset($tags['amenity']) ? $tags['amenity'] : 'restaurant',
                'cuisine'    => isset($tags['cuisine']) ? $tags['cuisine'] : '',
                'horaire'    => isset($tags['opening_hours']) ? $tags['opening_hours'] : '',
                'diet_halal' => isset($tags['diet:halal']) ? $tags['diet:halal'] : '',
                'diet_vegan' => isset($tags['diet:vegan']) ? $tags['diet:vegan'] : '',
            );
        }

        // Tri du plus proche au plus loin
        usort($restaurants, function ($a, $b) {
            return $a['metres'] - $b['metres'];
        });

        // Calcul de la vraie distance à pied par les rues
        return $this->calculerVraiesDistances($restaurants, $lat, $lng);
    }

    // Interroge OpenStreetMap (avec un serveur de secours si le premier est surchargé)
    private function appelerOverpass($requete)
    {
        $serveurs = array(
            'https://overpass-api.de/api/interpreter',
            'https://overpass.openstreetmap.fr/api/interpreter',
        );

        foreach ($serveurs as $url) {
            $curl = curl_init($url);
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, 'data=' . urlencode($requete));
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_TIMEOUT, 10);
            curl_setopt($curl, CURLOPT_USERAGENT, 'FoodFinderPPE/1.0');
            $reponse = curl_exec($curl);
            curl_close($curl);

            $json = json_decode($reponse, true);
            if (isset($json['elements']) && count($json['elements']) > 0) {
                return $json['elements'];
            }
        }

        return array();
    }

    // Calcule la vraie distance à pied (en suivant les rues) pour les 60 restaurants les plus proches
    public function calculerVraiesDistances($restaurants, $latDepart, $lngDepart)
    {
        if (empty($restaurants)) {
            return $restaurants;
        }

        $nb = min(count($restaurants), 60);
        $coordonnees = $lngDepart . ',' . $latDepart;

        for ($i = 0; $i < $nb; $i++) {
            $coordonnees = $coordonnees . ';' . $restaurants[$i]['lng'] . ',' . $restaurants[$i]['lat'];
        }

        $url = 'https://routing.openstreetmap.de/routed-foot/table/v1/driving/' . $coordonnees . '?sources=0&annotations=distance';

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_TIMEOUT, 5);
        curl_setopt($curl, CURLOPT_USERAGENT, 'FoodFinderPPE/1.0');
        $reponse = curl_exec($curl);
        curl_close($curl);

        $json = json_decode($reponse, true);
        if (!isset($json['distances'][0])) {
            return $restaurants;
        }

        // On met à jour la distance en mètres et le temps de marche (environ 80 m / min)
        for ($i = 0; $i < $nb; $i++) {
            $metres = $json['distances'][0][$i + 1];
            if ($metres !== null) {
                $restaurants[$i]['metres'] = (int) round($metres);
                $restaurants[$i]['min'] = max(1, (int) round($metres / 80));
            }
        }

        usort($restaurants, function ($a, $b) {
            return $a['metres'] - $b['metres'];
        });

        return $restaurants;
    }

    // Ajoute les informations nécessaires pour l'affichage et les filtres
    public function ajouterInfos($resto)
    {
        $texte = $this->simplifier($resto['nom'] . ' ' . $resto['cuisine']);
        $nomSimple = $this->simplifier($resto['nom']);

        // Régime halal
        $resto['halal'] = false;
        if ($resto['diet_halal'] == 'yes' || $resto['diet_halal'] == 'only') {
            $resto['halal'] = true;
        } elseif ($this->contientMot($texte, array('halal', 'kebab', 'taco', 'couscous', 'liban', 'turc', 'indien', 'indian', 'maroc', 'crousty', 'pepechicken', 'nach'))) {
            $resto['halal'] = true;
        }

        // Régime végétarien
        $resto['vege'] = false;
        if ($resto['diet_vegan'] == 'yes' || $resto['diet_vegan'] == 'only') {
            $resto['vege'] = true;
        } elseif ($this->contientMot($texte, array('salade', 'salad', 'vegan', 'veget'))) {
            $resto['vege'] = true;
        }

        // Estimation du budget : 8 € pour un fast-food, 14 € pour un restaurant classique
        $resto['prix'] = false;
        if ($resto['amenity'] == 'fast_food' || $this->contientMot($nomSimple, array('kebab', 'taco', 'snack', 'sandwich', 'crepe', 'burger', 'chicken', 'crousty', 'nach'))) {
            $resto['prix'] = true;
        }

        if ($resto['prix']) {
            $resto['euro'] = '8 €';
        } else {
            $resto['euro'] = '14 €';
        }

        $resto['ouvert'] = $this->estOuvert($resto['horaire']);
        $resto['horaire_connu'] = (trim($resto['horaire']) != '');
        $resto['pres'] = ($resto['min'] <= 5);

        // Filtres par type de plat
        $resto['burger'] = $this->contientMot($texte, array('burger'));
        $resto['poulet'] = $this->contientMot($texte, array('chicken', 'poulet', 'kfc', 'crousty', 'nach'));
        $resto['pizza']  = $this->contientMot($texte, array('pizza'));
        $resto['sushi']  = $this->contientMot($texte, array('sushi', 'japon'));
        $resto['tacos']  = $this->contientMot($texte, array('taco'));

        // 3 premières lettres du nom et couleur de la pastille
        $resto['sigle'] = mb_strtoupper(mb_substr(trim($resto['nom']), 0, 3));
        $resto['couleur'] = strlen($resto['nom']) % 5;

        // Couleurs et champs utilisés aussi par les autres pages (accueil, roulette, budget)
        $couleurs = array('#ff6b3d', '#e11d48', '#e7c4a0', '#f97316', '#fb7185');
        $resto['fond'] = $couleurs[$resto['couleur']];
        $resto['encre'] = ($resto['fond'] == '#e7c4a0') ? '#3f2a1d' : '#fff';
        $resto['petit'] = $resto['prix'];
        $resto['connu'] = $resto['horaire_connu'];

        $badges = array();
        if ($resto['halal']) { $badges[] = 'Halal'; }
        if ($resto['prix'])  { $badges[] = '≤ 10 €'; }
        if ($resto['vege'])  { $badges[] = 'Végé'; }
        $resto['badges'] = implode(' · ', $badges);

        return $resto;
    }

    // Méthodes de compatibilité utilisées par les pages Accueil, Budget, Compte et Roulette
    public function campusDe($idUtilisateur)
    {
        return $this->getEtablissement($idUtilisateur);
    }

    public function autour($lat, $lng)
    {
        return $this->getRestaurantsProches($lat, $lng);
    }

    public function infos($resto)
    {
        return $this->ajouterInfos($resto);
    }

    public function filtrer($tous, $recherche, $filtres, $idsRoulette)
    {
        $lieux = array();
        $roulette = array();

        foreach ($tous as $resto) {
            $resto = $this->ajouterInfos($resto);
            $resto['dans'] = in_array($resto['id'], $idsRoulette);
            if ($resto['dans']) {
                $roulette[] = $resto;
            }
            if ($resto['min'] <= 15 && $this->correspond($resto, $recherche, $filtres)) {
                $lieux[] = $resto;
            }
        }

        return array(
            'liste'    => array_slice($lieux, 0, 40),
            'lieux'    => $lieux,
            'roulette' => $roulette,
        );
    }

    // Retourne true si le restaurant correspond à la recherche et aux filtres actifs
    public function correspond($resto, $recherche, $filtres)
    {
        foreach ($filtres as $nomFiltre => $actif) {
            if ($actif && !$resto[$nomFiltre]) {
                return false;
            }
        }

        $mot = $this->simplifier($recherche);
        if ($mot == '') {
            return true;
        }

        if (str_contains($this->simplifier($resto['nom']), $mot)) {
            return true;
        }
        if (str_contains($this->simplifier($resto['rue']), $mot)) {
            return true;
        }
        if (str_contains($this->simplifier($resto['cuisine']), $mot)) {
            return true;
        }

        return false;
    }

    // Fast-foods populaires chez les étudiants non présents dans OpenStreetMap
    private function getFastFoodsEtudiants()
    {
        return array(
            array(
                'id' => 'f1', 'nom' => 'Pepe Chicken', 'rue' => "104 Rue d'Aboukir",
                'lat' => 48.8677, 'lng' => 2.3469, 'amenity' => 'fast_food',
                'cuisine' => 'chicken burger', 'horaire' => 'Mo-Su 11:30-23:30',
                'diet_halal' => 'yes', 'diet_vegan' => '',
            ),
            array(
                'id' => 'f2', 'nom' => 'Tasty Crousty', 'rue' => '26 Rue Saint-Denis',
                'lat' => 48.8605, 'lng' => 2.3486, 'amenity' => 'fast_food',
                'cuisine' => 'chicken crousty', 'horaire' => 'Mo-Su 11:30-00:00',
                'diet_halal' => 'yes', 'diet_vegan' => '',
            ),
            array(
                'id' => 'f3', 'nom' => 'Nach!', 'rue' => "63 Rue du Château d'Eau",
                'lat' => 48.8726, 'lng' => 2.3550, 'amenity' => 'fast_food',
                'cuisine' => 'chicken burger', 'horaire' => 'Mo-Su 11:30-23:30',
                'diet_halal' => 'yes', 'diet_vegan' => '',
            ),
            array(
                'id' => 'f4', 'nom' => "O'Tacos", 'rue' => '52 Boulevard de Sébastopol',
                'lat' => 48.8624, 'lng' => 2.3504, 'amenity' => 'fast_food',
                'cuisine' => 'tacos', 'horaire' => 'Mo-Su 11:00-00:00',
                'diet_halal' => 'yes', 'diet_vegan' => '',
            ),
            array(
                'id' => 'f5', 'nom' => 'G La Dalle', 'rue' => '6 Boulevard de Bonne Nouvelle',
                'lat' => 48.8705, 'lng' => 2.3508, 'amenity' => 'fast_food',
                'cuisine' => 'burger chicken', 'horaire' => 'Mo-Su 11:30-01:00',
                'diet_halal' => 'yes', 'diet_vegan' => '',
            ),
        );
    }

    // Estime la distance en mètres entre deux points GPS (vol d'oiseau x 1.25)
    private function estimerMetres($lat1, $lng1, $lat2, $lng2)
    {
        $nord = ($lat1 - $lat2) * 111320;
        $est = ($lng1 - $lng2) * 111320 * cos(deg2rad($lat2));
        $volOiseau = sqrt($nord * $nord + $est * $est);

        return (int) round($volOiseau * 1.25);
    }

    // Vérifie si un texte contient un des mots de la liste
    private function contientMot($texte, $mots)
    {
        foreach ($mots as $mot) {
            if (str_contains($texte, $mot)) {
                return true;
            }
        }
        return false;
    }

    // Met en minuscule sans accents ni espaces pour comparer facilement deux textes
    private function simplifier($valeur)
    {
        $valeur = mb_strtolower((string) $valeur);
        $avecAccents = array('à', 'â', 'ä', 'é', 'è', 'ê', 'ë', 'î', 'ï', 'ô', 'ù', 'û', 'ü', 'ç');
        $sansAccents = array('a', 'a', 'a', 'e', 'e', 'e', 'e', 'i', 'i', 'o', 'u', 'u', 'u', 'c');
        $valeur = str_replace($avecAccents, $sansAccents, $valeur);

        return str_replace(array("'", '’', '-', '_', ' ', '!', '&'), '', $valeur);
    }

    // Vérifie si le restaurant est ouvert à l'heure actuelle
    private function estOuvert($horaire)
    {
        $horaire = trim((string) $horaire);
        if ($horaire == '' || str_contains($horaire, '24/7')) {
            return true;
        }

        $maintenant = (int) date('G') * 60 + (int) date('i');
        preg_match_all('/(\d{1,2}):(\d{2})-(\d{1,2}):(\d{2})/', $horaire, $plages);

        if (empty($plages[0])) {
            return true;
        }

        for ($i = 0; $i < count($plages[0]); $i++) {
            $debut = (int) $plages[1][$i] * 60 + (int) $plages[2][$i];
            $fin = (int) $plages[3][$i] * 60 + (int) $plages[4][$i];

            if ($fin > $debut && $maintenant >= $debut && $maintenant < $fin) {
                return true;
            }
            if ($fin <= $debut && ($maintenant >= $debut || $maintenant < $fin)) {
                return true;
            }
        }

        return false;
    }
}
?>
