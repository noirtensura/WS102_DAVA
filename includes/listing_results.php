<?php
declare(strict_types=1);
$activeSort = $searchMeta['sort'] ?? ($targetLocation ? 'nearest' : 'featured');
$expanded = !empty($searchMeta['expanded']);
$effectiveRadius = (int) ($searchMeta['radius_m'] ?? 0);

$refineActive = [
    $filters['q'],
    $filters['property_type'],
    $filters['budget'],
    $filters['room_type'],
    $filters['gender'],
    $filters['available'],
    $filters['walkable'],
    $filters['no_curfew'],
    $filters['with_permits'],
    $filters['amenities'],
];
$refineCount = count(array_filter($refineActive, static fn ($v) => is_array($v) ? $v !== [] : (bool) $v));

// Prepare plotted coordinates for the interactive Antique Nearby Accommodations Map
$mapPoints = [];
foreach ($listings as $idx => $item) {
    if ($item['effective_lat'] === null || $item['effective_lng'] === null) {
        continue;
    }
    $mapPoints[] = [
        'index' => $idx,
        'id' => (int) $item['property_id'],
        'name' => (string) $item['property_name'],
        'type' => (string) ($item['property_type'] ?? 'boarding_house'),
        'type_label' => property_type_label($item['property_type'] ?? 'boarding_house'),
        'area' => $item['barangay_name'] . ', ' . $item['municipality_name'],
        'lat' => (float) $item['effective_lat'],
        'lng' => (float) $item['effective_lng'],
        'distance_m' => $item['distance_from_target_m'] !== null ? (int) $item['distance_from_target_m'] : null,
        'from_rate' => $item['from_rate'] !== null ? display_price($item['from_rate']) . '/mo' : 'Inquire for rates',
        'availability' => availability_label((int) $item['beds_available'], (int) $item['bed_capacity']),
        'avail_class' => availability_class((int) $item['beds_available'], (int) $item['bed_capacity']),
        'image' => $item['image_path'] ? media_url((string) $item['image_path']) : '',
        'url' => url('property.php?id=' . (int) $item['property_id']),
    ];
}
$hasTargetPin = $targetLocation !== null && $targetLocation['lat'] !== null && $targetLocation['lng'] !== null;
$showNearbyMap = count($mapPoints) > 0;
if ($showNearbyMap) {
    $lats = array_column($mapPoints, 'lat');
    $lngs = array_column($mapPoints, 'lng');
    if ($hasTargetPin) {
        $lats[] = (float) $targetLocation['lat'];
        $lngs[] = (float) $targetLocation['lng'];
    }
    $minLat = min($lats);
    $maxLat = max($lats);
    $minLng = min($lngs);
    $maxLng = max($lngs);
    $latSpan = max($maxLat - $minLat, 0.008);
    $lngSpan = max($maxLng - $minLng, 0.008);
    $padLat = $latSpan * 0.16;
    $padLng = $lngSpan * 0.16;
    $minLat -= $padLat;
    $maxLat += $padLat;
    $minLng -= $padLng;
    $maxLng += $padLng;

    $toPercent = static function (float $lat, float $lng) use ($minLat, $maxLat, $minLng, $maxLng): array {
        $x = (($lng - $minLng) / max($maxLng - $minLng, 0.0001)) * 100.0;
        $y = (1.0 - (($lat - $minLat) / max($maxLat - $minLat, 0.0001))) * 100.0;
        return [
            round(max(8.0, min(92.0, $x)), 2),
            round(max(10.0, min(90.0, $y)), 2),
        ];
    };

    foreach ($mapPoints as &$pt) {
        [$pt['x'], $pt['y']] = $toPercent($pt['lat'], $pt['lng']);
    }
    unset($pt);
    $targetPinPos = $hasTargetPin ? $toPercent((float) $targetLocation['lat'], (float) $targetLocation['lng']) : null;
    $osmCenterLat = $hasTargetPin ? (float) $targetLocation['lat'] : ($minLat + $maxLat) / 2;
    $osmCenterLng = $hasTargetPin ? (float) $targetLocation['lng'] : ($minLng + $maxLng) / 2;
    $osmAreaUrl = 'https://www.openstreetmap.org/?mlat=' . rawurlencode(number_format($osmCenterLat, 6, '.', ''))
        . '&mlon=' . rawurlencode(number_format($osmCenterLng, 6, '.', '')) . '#map=15/'
        . rawurlencode(number_format($osmCenterLat, 5, '.', '')) . '/'
        . rawurlencode(number_format($osmCenterLng, 5, '.', ''));
    $firstPin = $mapPoints[0];
}
?>

<?php if ($expanded && $targetLocation): ?>
    <div class="flash flash-info nearest-fallback-notice" role="status">
        <strong>No listings inside <?= e(campus_distance($effectiveRadius)) ?> of <?= e($targetLocation['label']) ?> yet.</strong>
        Showing the nearest available boarding houses &amp; apartments across Antique sorted closest first.
    </div>
<?php endif; ?>

<div class="listing-heading">
    <div>
        <h2 id="results-title" tabindex="-1">
            <?php if ($targetLocation): ?>
                Nearest <?= $filters['property_type'] ? e(strtolower(property_type_label($filters['property_type']))) . 's' : 'boarding houses & apartments' ?>
                to <?= e($targetLocation['short_label']) ?>
            <?php else: ?>
                <?= $filters['property_type'] ? e(property_type_label($filters['property_type'])) . 's' : 'All boarding houses & apartments in Antique' ?>
            <?php endif; ?>
        </h2>
        <p data-finder-count>
            <?= count($listings) ?> verified <?= count($listings) === 1 ? 'listing' : 'listings' ?>
            <?php if ($targetLocation && !$expanded && $effectiveRadius > 0): ?>
                within <?= e(campus_distance($effectiveRadius)) ?>
            <?php endif; ?>
            <?= $refineCount ? ' · ' . $refineCount . ' ' . ($refineCount === 1 ? 'filter' : 'filters') . ' active' : '' ?>
        </p>
    </div>
    <div class="actions">
        <?php if ($refineCount): ?>
            <a class="clear-filters" data-clear-refine href="<?= e(url('index.php?' . http_build_query(array_filter([
                'place' => $filters['place'],
                'municipality' => $filters['municipality'] ?: null,
                'barangay' => $filters['barangay'] ?: null,
                'lat' => $filters['lat'],
                'lng' => $filters['lng'],
                'radius' => $filters['radius'],
                'browse' => $filters['browse'],
            ], static fn ($v) => $v !== null && $v !== '')) . '#listings')) ?>">Reset filters</a>
        <?php endif; ?>
        <label class="sort-label"><span>Sort by</span>
            <select name="sort" form="finder-form" data-finder-sort>
                <?php if ($targetLocation): ?>
                    <option value="nearest"<?= $activeSort === 'nearest' ? ' selected' : '' ?>>Nearest first</option>
                <?php endif; ?>
                <option value="featured"<?= $activeSort === 'featured' ? ' selected' : '' ?>>Recommended</option>
                <option value="price"<?= $activeSort === 'price' ? ' selected' : '' ?>>Lowest price</option>
                <?php if (!$targetLocation): ?>
                    <option value="nearest"<?= $activeSort === 'nearest' ? ' selected' : '' ?>>Nearest to campus</option>
                <?php endif; ?>
                <option value="recent"<?= $activeSort === 'recent' ? ' selected' : '' ?>>Newest verified</option>
            </select>
        </label>
        <noscript><button type="submit" form="finder-form" class="button small secondary">Sort</button></noscript>
    </div>
</div>

<?php if ($showNearbyMap): ?>
    <details class="nearby-map-panel" open data-nearby-map>
        <summary class="nearby-map-summary">
            <span class="nearby-map-title"><?= icon('map') ?> <strong>Nearby Accommodations Map</strong> <small class="muted">(<?= count($mapPoints) ?> plotted<?= $hasTargetPin ? ' around ' . e($targetLocation['short_label']) : ' in Antique' ?>)</small></span>
            <span class="nearby-map-toggle-hint">Toggle map</span>
        </summary>
        <div class="nearby-map-body">
            <div class="nearby-map-stage" role="region" aria-label="Interactive proximity map of nearby boarding houses and apartments">
                <div class="nearby-map-grid" aria-hidden="true"></div>
                <?php if ($targetPinPos): ?>
                    <div class="nearby-map-ring ring-inner" style="left:<?= e((string) $targetPinPos[0]) ?>%;top:<?= e((string) $targetPinPos[1]) ?>%;" aria-hidden="true"></div>
                    <div class="nearby-map-ring ring-outer" style="left:<?= e((string) $targetPinPos[0]) ?>%;top:<?= e((string) $targetPinPos[1]) ?>%;" aria-hidden="true"></div>
                    <div class="map-pin-target" style="left:<?= e((string) $targetPinPos[0]) ?>%;top:<?= e((string) $targetPinPos[1]) ?>%;">
                        <?= icon('pin') ?>
                        <span><?= e($targetLocation['short_label']) ?></span>
                    </div>
                <?php endif; ?>
                <?php foreach ($mapPoints as $ptIdx => $pt):
                    $distLabel = $pt['distance_m'] !== null
                        ? campus_distance($pt['distance_m']) . ' · ' . walk_or_ride_label($pt['distance_m'])
                        : $pt['area'];
                ?>
                    <button
                        type="button"
                        class="map-pin-item type-<?= e($pt['type']) ?><?= $ptIdx === 0 ? ' is-active' : '' ?>"
                        style="left:<?= e((string) $pt['x']) ?>%;top:<?= e((string) $pt['y']) ?>%;"
                        data-map-pin
                        data-pin-name="<?= e($pt['name']) ?>"
                        data-pin-type="<?= e($pt['type_label']) ?>"
                        data-pin-area="<?= e($pt['area']) ?>"
                        data-pin-distance="<?= e($distLabel) ?>"
                        data-pin-rate="<?= e($pt['from_rate']) ?>"
                        data-pin-avail="<?= e($pt['availability']) ?>"
                        data-pin-image="<?= e($pt['image']) ?>"
                        data-pin-url="<?= e($pt['url']) ?>"
                        aria-label="<?= e($pt['name']) ?> (<?= e($pt['type_label']) ?>, <?= e($distLabel) ?>, <?= e($pt['from_rate']) ?>)"
                        aria-pressed="<?= $ptIdx === 0 ? 'true' : 'false' ?>"
                    >
                        <span class="map-pin-dot"><?= $ptIdx + 1 ?></span>
                        <span class="map-pin-label"><?= e(mb_strimwidth($pt['name'], 0, 22, '…')) ?></span>
                    </button>
                <?php endforeach; ?>
                <div class="nearby-map-legend" aria-label="Map legend">
                    <?php if ($targetPinPos): ?><span><i class="legend-dot is-target"></i> Selected location</span><?php endif; ?>
                    <span><i class="legend-dot is-boarding"></i> Boarding House</span>
                    <span><i class="legend-dot is-apartment"></i> Apartment</span>
                    <span><i class="legend-dot is-other"></i> Dorm / Bedspace</span>
                </div>
            </div>

            <aside class="nearby-map-preview" data-map-preview aria-live="polite">
                <?php if ($firstPin['image']): ?>
                    <img class="map-preview-img" data-preview-img src="<?= e($firstPin['image']) ?>" alt="<?= e($firstPin['name']) ?>">
                <?php else: ?>
                    <img class="map-preview-img" data-preview-img src="" alt="" hidden>
                <?php endif; ?>
                <div class="map-preview-content">
                    <div class="map-preview-badges">
                        <span class="type-pill-inline" data-preview-type><?= e($firstPin['type_label']) ?></span>
                        <span class="vacancy-chip<?= e($firstPin['avail_class']) ?>" data-preview-avail><?= e($firstPin['availability']) ?></span>
                    </div>
                    <h3 data-preview-name><?= e($firstPin['name']) ?></h3>
                    <p class="muted map-preview-meta" data-preview-area><?= e($firstPin['area']) ?></p>
                    <p class="nearest-distance-pill" data-preview-distance>
                        <?= icon('pin') ?>
                        <span><?= e($firstPin['distance_m'] !== null ? campus_distance($firstPin['distance_m']) . ' · ' . walk_or_ride_label($firstPin['distance_m']) : $firstPin['area']) ?></span>
                    </p>
                    <p class="map-preview-rate"><strong data-preview-rate><?= e($firstPin['from_rate']) ?></strong></p>
                    <div class="actions">
                        <a class="button small" data-preview-link href="<?= e($firstPin['url']) ?>">View Rooms &amp; Photos <?= icon('arrow') ?></a>
                        <a class="button small secondary" target="_blank" rel="noopener" href="<?= e($osmAreaUrl) ?>"><?= icon('external') ?> OpenStreetMap</a>
                    </div>
                </div>
            </aside>
        </div>
    </details>
<?php endif; ?>

<?php if (!$listings): ?>
    <div class="empty-state">
        <?= icon('search') ?>
        <h2>No boarding houses or apartments match these filters.</h2>
        <p>Try widening the distance radius, switching property types, or clearing your filters.</p>
        <div class="actions" style="justify-content:center; margin-top:12px;">
            <a href="<?= e(url('index.php?browse=all#listings')) ?>" class="button secondary" data-clear-filters>Show all in Antique</a>
        </div>
    </div>
<?php else: ?>
    <div class="listing-grid">
        <?php foreach ($listings as $position => $listing):
            $id = (int) $listing['property_id'];
            $beds = (int) $listing['beds_available'];
            $capacity = (int) $listing['bed_capacity'];
            $detail = 'property.php?id=' . $id;
            $saved = isset($favorites[$id]);
            $amenitiesOnCard = array_filter(explode('|', (string) ($listing['amenities'] ?? '')));
            $priorityAmenities = array_intersect(array_keys(SHORT_AMENITIES), $amenitiesOnCard);
            $tags = [];
            foreach (array_slice($priorityAmenities ?: $amenitiesOnCard, 0, 2) as $tag) {
                $tags[] = SHORT_AMENITIES[$tag] ?? $tag;
            }
            if (($listing['water_billing'] ?? '') === 'included' && count($tags) < 3) {
                $tags[] = 'Water Included';
            } elseif (($listing['electricity_billing'] ?? '') === 'own_meter' && count($tags) < 3) {
                $tags[] = 'Own Meter';
            }
            $ruleTag = null;
            if (!empty($listing['no_curfew'])) {
                $ruleTag = 'No Curfew';
            } elseif (!empty($listing['curfew_time'])) {
                $ruleTag = 'Curfew ' . date('g:i A', strtotime((string) $listing['curfew_time']));
            }
            $permitCount = (int) ($listing['verified_permit_count'] ?? 0);
            $photoCount = (int) ($listing['photo_count'] ?? 0);
            $roomPhotoCount = (int) ($listing['room_photo_count'] ?? 0);
            $totalPhotos = $photoCount + $roomPhotoCount;
            $distFromTarget = $listing['distance_from_target_m'] !== null ? (int) $listing['distance_from_target_m'] : null;
        ?>
        <article class="listing-card<?= !empty($listing['is_featured']) ? ' is-featured' : '' ?>">
            <div class="listing-image">
                <a class="image-link" href="<?= e(url($detail)) ?>" aria-label="View <?= e($listing['property_name']) ?>">
                    <?php if ($listing['image_path']): ?>
                        <img<?= $position >= 3 ? ' loading="lazy"' : '' ?> decoding="async" src="<?= e(media_url($listing['image_path'])) ?>" alt="<?= e($listing['property_name']) ?>">
                    <?php else: ?>
                        <span class="image-placeholder"><?= icon('building') ?></span>
                    <?php endif; ?>
                </a>
                <div class="card-badges-top">
                    <span class="vacancy-chip is-glass<?= availability_class($beds, $capacity) ?>"><?= e(availability_label($beds, $capacity)) ?></span>
                    <?php if (($user['role_name'] ?? '') === 'student'): ?>
                        <form method="post" action="<?= e(url('api/toggle_bookmark.php')) ?>" data-bookmark class="card-bookmark-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="property_id" value="<?= $id ?>">
                            <button class="bookmark-fab<?= $saved ? ' is-saved' : '' ?>" type="submit" aria-label="<?= $saved ? 'Remove bookmark for ' : 'Bookmark ' ?><?= e($listing['property_name']) ?>" aria-pressed="<?= $saved ? 'true' : 'false' ?>" title="<?= $saved ? 'Bookmarked' : 'Bookmark this house' ?>">
                                <?= icon('bookmark') ?>
                            </button>
                        </form>
                    <?php elseif (!$user): ?>
                        <a class="bookmark-fab" href="<?= e(url('login.php?next=' . rawurlencode($detail))) ?>" aria-label="Sign in as student to bookmark <?= e($listing['property_name']) ?>" title="Sign in as student to bookmark">
                            <?= icon('bookmark') ?>
                        </a>
                    <?php endif; ?>
                </div>
                <div class="card-badges-bottom">
                    <?php if ($listing['from_rate'] !== null): ?>
                        <span class="photo-price-chip"><?= e(display_price($listing['from_rate'])) ?>/mo</span>
                    <?php endif; ?>
                    <span class="type-chip"><?= e(property_type_label($listing['property_type'] ?? 'boarding_house')) ?></span>
                    <?php if ($totalPhotos > 1): ?>
                        <span class="photo-count-chip" title="<?= $photoCount ?> property &amp; <?= $roomPhotoCount ?> room photos"><?= icon('image') ?> <?= $totalPhotos ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="listing-card-content">
                <div class="listing-title">
                    <h3><a href="<?= e(url($detail)) ?>"><?= e($listing['property_name']) ?></a></h3>
                </div>
                <?php if ($distFromTarget !== null && $targetLocation): ?>
                    <div class="nearest-distance-pill">
                        <?= icon('pin') ?>
                        <strong><?= e(campus_distance($distFromTarget)) ?></strong>
                        <span>from <?= e($targetLocation['short_label']) ?> · <?= e(walk_or_ride_label($distFromTarget)) ?></span>
                    </div>
                <?php endif; ?>
                <p class="listing-location">
                    <?= icon('map') ?>
                    <span>
                        <?= e($listing['barangay_name']) ?>, <?= e($listing['municipality_name']) ?>
                        <?php if ($distFromTarget === null && $listing['distance_to_campus_m'] !== null): ?>
                            <span class="area-name num-tabular">· <?= e(campus_walk_label((int) $listing['distance_to_campus_m'], $listing['nearest_school'] ?: null)) ?></span>
                        <?php elseif (!empty($listing['nearest_landmark'])): ?>
                            <span class="area-name">· <?= e(mb_strimwidth((string) $listing['nearest_landmark'], 0, 44, '…')) ?></span>
                        <?php endif; ?>
                    </span>
                </p>
                <?php if ($tags || $ruleTag || $permitCount > 0 || $roomPhotoCount > 0): ?>
                    <div class="listing-tags">
                        <?php if ($ruleTag): ?>
                            <span class="rule-chip"><?= icon('clock') ?> <?= e($ruleTag) ?></span>
                        <?php endif; ?>
                        <?php foreach ($tags as $tag): ?><span><?= e($tag) ?></span><?php endforeach; ?>
                        <?php if ($roomPhotoCount > 0): ?>
                            <span><?= icon('image') ?> Room photos</span>
                        <?php endif; ?>
                        <?php if ($permitCount > 0): ?>
                            <span class="permit-mini-tag" title="Verified optional Antique permit(s) on file"><?= icon('shield') ?> <?= $permitCount ?> <?= $permitCount === 1 ? 'Permit' : 'Permits' ?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="listing-price">
                    <?php if ($listing['from_rate'] !== null): ?>
                        <span>From <strong><?= e(display_price($listing['from_rate'])) ?></strong> <small class="muted">/ mo</small></span>
                    <?php else: ?>
                        <span class="muted"><strong>Inquire</strong> for rates</span>
                    <?php endif; ?>
                    <a class="button small secondary" href="<?= e(url($detail)) ?>">View Details</a>
                </div>
            </div>
        </article>
        <?php endforeach; ?>
    </div>
    <?php if ($showNearbyMap): ?>
        <div class="view-toggle-dock" role="group" aria-label="Switch between list and map view">
            <div class="view-toggle-pill" data-view-toggle-group>
                <button type="button" class="is-active" data-view-toggle="split" aria-pressed="true"><?= icon('layers') ?> Split</button>
                <button type="button" data-view-toggle="list" aria-pressed="false"><?= icon('grid') ?> List</button>
                <button type="button" data-view-toggle="map" aria-pressed="false"><?= icon('map') ?> Map</button>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>
