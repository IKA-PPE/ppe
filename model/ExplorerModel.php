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

    // Récupère les restaurants dans un rayon de 1200 m (~15 min à pied)
    public function autour($lat, $lng)
    {
        $zone = 'around:1200,' . $lat . ',' . $lng;
        $requete = '[out:json][timeout:15];(node["amenity"~"^(restaurant|fast_food)$"]["name"](' . $zone . ');way["amenity"~"^(restaurant|fast_food)$"]["name"](' . $zone . '););out center tags;';

        $elements = $this->appelerOverpass($requete);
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
        return $this->vraiesDistances($restaurants, $lat, $lng);
    }

    // Interroge OpenStreetMap avec un serveur de secours
    private function appelerOverpass($requete)
    {
        $serveurs = ['https://overpass-api.de/api/interpreter', 'https://overpass.openstreetmap.fr/api/interpreter'];
        foreach ($serveurs as $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => 'data=' . urlencode($requete),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_USERAGENT      => 'FoodFinderPPE/1.0',
            ]);
            $json = json_decode((string) curl_exec($ch), true);
            curl_close($ch);
            if (!empty($json['elements'])) {
                return $json['elements'];
            }
        }
        return [];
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
