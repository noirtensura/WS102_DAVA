<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/finder.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, max-age=300');

$origLat = valid_coord($_GET['orig_lat'] ?? null, 90.0);
$origLng = valid_coord($_GET['orig_lng'] ?? null, 180.0);
$destLat = valid_coord($_GET['dest_lat'] ?? null, 90.0);
$destLng = valid_coord($_GET['dest_lng'] ?? null, 180.0);

if ($origLat === null || $origLng === null || $destLat === null || $destLng === null) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Valid origin and destination coordinates are required.']);
    exit;
}

function haversine_meters(float $lat1, float $lng1, float $lat2, float $lng2): int
{
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return (int) round(6371000 * 2 * asin(min(1.0, sqrt($a))));
}

$directMeters = haversine_meters($origLat, $origLng, $destLat, $destLng);
$distanceMeters = $directMeters > 50 ? (int) round($directMeters * 1.2) : $directMeters;
$coordinates = [
    [round($origLat, 6), round($origLng, 6)],
    [round($destLat, 6), round($destLng, 6)],
];
$source = 'direct';

if ($directMeters >= 15 && function_exists('curl_init')) {
    $osrmUrl = sprintf(
        'https://router.project-osrm.org/route/v1/driving/%.6F,%.6F;%.6F,%.6F?overview=full&geometries=geojson',
        $origLng,
        $origLat,
        $destLng,
        $destLat
    );
    $ch = curl_init($osrmUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_USERAGENT => 'DayonAntiqueHousingFinder/1.0',
    ]);
    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    unset($ch);

    if ($httpCode === 200 && is_string($raw)) {
        $decoded = json_decode($raw, true);
        $route = $decoded['routes'][0] ?? null;
        $rawCoords = $route['geometry']['coordinates'] ?? null;
        if (is_array($rawCoords) && count($rawCoords) >= 2 && isset($route['distance']) && is_numeric($route['distance'])) {
            $roadPoints = [];
            foreach ($rawCoords as $pair) {
                if (is_array($pair) && count($pair) >= 2 && is_numeric($pair[0]) && is_numeric($pair[1])) {
                    $roadPoints[] = [round((float) $pair[1], 6), round((float) $pair[0], 6)];
                }
            }
            if (count($roadPoints) >= 2) {
                $startGap = haversine_meters($origLat, $origLng, $roadPoints[0][0], $roadPoints[0][1]);
                if ($startGap > 12) {
                    array_unshift($roadPoints, [round($origLat, 6), round($origLng, 6)]);
                }
                $lastIdx = count($roadPoints) - 1;
                $endGap = haversine_meters($destLat, $destLng, $roadPoints[$lastIdx][0], $roadPoints[$lastIdx][1]);
                if ($endGap > 12) {
                    $roadPoints[] = [round($destLat, 6), round($destLng, 6)];
                }
                $coordinates = $roadPoints;
                $distanceMeters = max(1, (int) round((float) $route['distance']));
                $source = 'road';
            }
        }
    }
}

// Local Antique travel estimates (Walk ~4.7 km/h, Tricycle ~21 km/h + 1m, Jeepney ~27 km/h + 3m wait/stops)
$walkMin = max(1, (int) round($distanceMeters / 78));
$tricMin = max(2, (int) round($distanceMeters / 350) + 1);
$jeepMin = max(4, (int) round($distanceMeters / 450) + 3);
$availableModes = $distanceMeters >= 2500 ? ['walk', 'tric', 'jeep'] : ['walk', 'tric'];

echo json_encode([
    'ok' => true,
    'source' => $source,
    'distance_m' => $distanceMeters,
    'distance_label' => campus_distance($distanceMeters),
    'coordinates' => $coordinates,
    'available_modes' => $availableModes,
    'modes' => [
        'walk' => [
            'label' => 'Walk',
            'minutes' => $walkMin,
            'note' => 'On foot (~4.7 km/h)',
        ],
        'tric' => [
            'label' => 'Tricycle',
            'minutes' => $tricMin,
            'note' => 'Local tric (~21 km/h)',
        ],
        'jeep' => [
            'label' => 'Jeepney',
            'minutes' => $jeepMin,
            'note' => 'Highway jeep + stops',
        ],
    ],
], JSON_UNESCAPED_SLASHES);
