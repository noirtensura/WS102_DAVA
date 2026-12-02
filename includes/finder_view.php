<?php
declare(strict_types=1);

$finderPath ??= 'index.php';
$isPortalFinder = !empty($isPortalFinder);
$heroHeadingTag = $isPortalFinder ? 'h2' : 'h1';

$stats = row(
    "SELECT COUNT(DISTINCT p.property_id) AS verified_listings,
            COALESCE(SUM(CASE WHEN v.is_active = 1 THEN v.available_beds ELSE 0 END), 0) AS open_beds,
            COUNT(DISTINCT m.municipality_id) AS active_towns
     FROM properties p
     JOIN landlord_profiles lp USING (landlord_id)
     JOIN users owner ON owner.user_id = p.landlord_id
     JOIN barangays b USING (barangay_id)
     JOIN municipalities m USING (municipality_id)
     LEFT JOIN vw_room_vacancy v ON v.property_id = p.property_id
     WHERE " . PUBLIC_APPROVAL . " AND " . PUBLIC_LOCATION,
    [DAYON_PROVINCE]
);

$areaHighlights = rows(
    "SELECT m.municipality_id, m.municipality_name,
            COUNT(DISTINCT p.property_id) AS listing_count,
            COALESCE(SUM(CASE WHEN v.is_active = 1 THEN v.available_beds ELSE 0 END), 0) AS open_beds,
            MIN(CASE WHEN v.is_active = 1 THEN v.monthly_rate_per_bed END) AS min_rate
     FROM properties p
     JOIN landlord_profiles lp USING (landlord_id)
     JOIN users owner ON owner.user_id = p.landlord_id
     JOIN barangays b USING (barangay_id)
     JOIN municipalities m USING (municipality_id)
     LEFT JOIN vw_room_vacancy v ON v.property_id = p.property_id
     WHERE " . PUBLIC_APPROVAL . " AND " . PUBLIC_LOCATION . "
     GROUP BY m.municipality_id, m.municipality_name
     ORDER BY listing_count DESC, m.municipality_name",
    [DAYON_PROVINCE]
);

$amenities = rows('SELECT amenity_id, amenity_name FROM amenities ORDER BY amenity_name');
$municipalities = rows(
    'SELECT municipality_id, municipality_name FROM municipalities WHERE province_name = ? ORDER BY FIELD(municipality_name, ?, ?, ?) DESC, municipality_name',
    [DAYON_PROVINCE, 'San Jose de Buenavista', 'Sibalom', 'Hamtic']
);
$areas = rows(
    'SELECT b.barangay_id, b.barangay_name, b.municipality_id, m.municipality_name
     FROM barangays b JOIN municipalities m USING (municipality_id)
     WHERE ' . PUBLIC_LOCATION . ' ORDER BY FIELD(m.municipality_name, ?, ?, ?) DESC, m.municipality_name, b.barangay_name',
    [DAYON_PROVINCE, 'San Jose de Buenavista', 'Sibalom', 'Hamtic']
);

$selectedRadius = $filters['radius'] !== null
    ? $filters['radius']
    : ($targetLocation ? (int) $targetLocation['default_radius'] : 5000);
?>
<div class="<?= $isPortalFinder ? 'portal-finder-wrap' : 'container finder-main' ?>">
    <!-- STEP 1: LOCATION-FIRST SELECTOR -->
    <section class="location-hero<?= $locationChosen ? ' is-compact' : '' ?>" id="location-picker" aria-labelledby="finder-title">
        <?php if (!$locationChosen): ?>
            <div class="finder-hero">
                <div class="hero-copy">
                    <p class="hero-location"><?= icon('pin') ?> Student housing in <?= e(DAYON_PROVINCE) ?></p>
                    <<?= $heroHeadingTag ?> id="finder-title">Where do you plan to stay?</<?= $heroHeadingTag ?>>
                    <p class="hero-description">
                        <?= $isPortalFinder
                            ? 'Search boarding houses and apartments near your campus or town, inspect room vacancies &amp; photos, bookmark, and request a bed hold or ocular visit.'
                            : 'Search boarding houses and apartments near your campus, filter by type &amp; monthly budget, and log in or sign up to check rooms and book.' ?>
                    </p>
                    <div class="hero-stats" aria-label="Live housing statistics">
                        <div><strong><?= e((int) ($stats['verified_listings'] ?? 0)) ?></strong><span>Verified listings</span></div>
                        <div><strong><?= e((int) ($stats['open_beds'] ?? 0)) ?></strong><span>Open beds</span></div>
                        <div><strong><?= e((int) ($stats['active_towns'] ?? 0)) ?></strong><span>Towns with listings</span></div>
                    </div>
                </div>
                <div class="hero-picture">
                    <img src="<?= e(url('assets/images/san-jose-study.webp')) ?>" width="1200" height="800" alt="Sunlit student room with a single bed and a study desk by the window" fetchpriority="high">
                </div>
            </div>
        <?php else: ?>
            <div class="active-location-bar">
                <div class="active-location-info">
                    <span class="active-location-icon"><?= icon('pin') ?></span>
                    <div>
                        <small><?= e($targetLocation ? 'Housing near' : 'Housing across') ?></small>
                        <<?= $heroHeadingTag ?> id="finder-title"><?= e($targetLocation ? $targetLocation['label'] : 'All of Antique') ?></<?= $heroHeadingTag ?>>
                    </div>
                </div>
                <div class="active-location-controls">
                    <?php if ($targetLocation):
                        $isScopedArea = in_array($targetLocation['mode'] ?? '', ['place', 'municipality', 'barangay'], true);
                        $scopedZeroLabel = 'All in ' . ($targetLocation['municipality_name'] ?? $targetLocation['short_label']);
                    ?>
                        <label class="inline-radius-label">
                            <span>Radius</span>
                            <select name="radius" form="finder-form" data-quick-filter>
                                <?php foreach (SEARCH_RADIUS_OPTIONS as $rVal => $rLabel): ?>
                                    <option value="<?= $rVal ?>"<?= $selectedRadius === $rVal ? ' selected' : '' ?>><?= e($isScopedArea && $rVal === 0 ? $scopedZeroLabel : $rLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endif; ?>
                    <button type="button" class="button small secondary" data-toggle-location-panel aria-expanded="false" aria-controls="location-selector-card">
                        <?= icon('map') ?> Change location
                    </button>
                </div>
            </div>
        <?php endif; ?>

        <div class="location-selector-card" id="location-selector-card"<?= $locationChosen ? ' hidden' : '' ?>>
            <div class="location-card-head">
                <div>
                    <h2>Choose a location</h2>
                    <p class="muted">Search by town, barangay, or school, filter by municipality, or use GPS.</p>
                </div>
                <button type="button" class="button small secondary" data-use-gps data-finder-url="<?= e(url($finderPath)) ?>">
                    <?= icon('pin') ?> Use my location
                </button>
            </div>
            <p class="gps-status muted" data-gps-status role="status" hidden></p>

            <form method="get" action="<?= e(url($finderPath)) ?>" class="location-quick-search" aria-label="Search nearby Antique boarding houses and apartments">
                <label class="quick-search-input">
                    <span class="visually-hidden">Search location, campus, or landmark in Antique</span>
                    <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Search San Jose, Sibalom, Tibiao, Barangay 8, SAC, UA, or apartment name..." maxlength="100">
                </label>
                <label class="quick-search-type">
                    <span class="visually-hidden">Accommodation type</span>
                    <select name="property_type">
                        <option value="">Boarding houses &amp; apartments</option>
                        <?php foreach (PROPERTY_TYPES as $typeKey => $typeLabel): ?>
                            <option value="<?= e($typeKey) ?>"<?= $filters['property_type'] === $typeKey ? ' selected' : '' ?>><?= e($typeLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="button"><?= icon('search') ?> Search</button>
            </form>

            <form method="get" action="<?= e(url($finderPath)) ?>" class="location-custom-form" data-location-step-form>
                <label>Municipality in Antique
                    <select name="municipality" data-step-municipality required>
                        <option value="">Choose a municipality</option>
                        <?php foreach ($municipalities as $town): ?>
                            <option value="<?= (int) $town['municipality_id'] ?>"<?= $filters['municipality'] === (int) $town['municipality_id'] ? ' selected' : '' ?>><?= e($town['municipality_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Barangay (optional)
                    <select name="barangay" data-step-barangay>
                        <option value="">Any barangay in selected town</option>
                        <?php foreach ($areas as $area): ?>
                            <option value="<?= (int) $area['barangay_id'] ?>" data-municipality="<?= (int) $area['municipality_id'] ?>"<?= $filters['barangay'] === (int) $area['barangay_id'] ? ' selected' : '' ?>><?= e($area['barangay_name']) ?> (<?= e($area['municipality_name']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Search radius
                    <select name="radius">
                        <option value="0"<?= ($filters['radius'] === null || $filters['radius'] === 0) ? ' selected' : '' ?>>All in selected town</option>
                        <?php foreach (SEARCH_RADIUS_OPTIONS as $rVal => $rLabel): if ($rVal === 0) continue; ?>
                            <option value="<?= $rVal ?>"<?= $filters['radius'] === $rVal ? ' selected' : '' ?>><?= e($rLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="button location-submit">Find nearby housing <?= icon('arrow') ?></button>
            </form>

            <div class="location-card-footer">
                <a href="<?= e(url($finderPath . '?browse=all')) ?>">Browse all listings in Antique <?= icon('arrow') ?></a>
            </div>
        </div>
    </section>

    <?php if (!$locationChosen): ?>
        <!-- GUIDED AREA PREVIEW BEFORE LOCATION SELECTION -->
        <section class="area-preview-section" id="listings" aria-labelledby="areas-heading">
            <div class="section-head">
                <div>
                    <h2 id="areas-heading">Explore housing by municipality</h2>
                    <p class="muted">See listings, open beds, and starting rents in each area.</p>
                </div>
            </div>
            <div class="area-preview-grid">
                <?php foreach ($areaHighlights as $hub): ?>
                    <a class="area-hub-card" href="<?= e(url($finderPath . '?municipality=' . (int) $hub['municipality_id'])) ?>">
                        <div class="area-hub-top">
                            <span class="area-hub-icon"><?= icon('building') ?></span>
                            <span class="badge available"><?= (int) $hub['open_beds'] ?> open <?= (int) $hub['open_beds'] === 1 ? 'bed' : 'beds' ?></span>
                        </div>
                        <h3><?= e($hub['municipality_name']) ?></h3>
                        <p class="muted">
                            <?= (int) $hub['listing_count'] ?> verified <?= (int) $hub['listing_count'] === 1 ? 'listing' : 'listings' ?>
                            <?php if ($hub['min_rate'] !== null): ?> · From <strong><?= e(display_price($hub['min_rate'])) ?>/mo</strong><?php endif; ?>
                        </p>
                        <span class="area-hub-cta">Find nearest in <?= e($hub['municipality_name']) ?> <?= icon('arrow') ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php else: ?>
        <!-- STEP 2: REFINE NEAREST RESULTS -->
        <form id="finder-form" class="finder-sticky-bar" method="get" action="<?= e(url($finderPath)) ?>" aria-label="Refine nearest boarding houses and apartments">
            <?php if ($filters['place']): ?><input type="hidden" name="place" value="<?= e($filters['place']) ?>"><?php endif; ?>
            <?php if ($filters['municipality']): ?><input type="hidden" name="municipality" value="<?= (int) $filters['municipality'] ?>"><?php endif; ?>
            <?php if ($filters['barangay']): ?><input type="hidden" name="barangay" value="<?= (int) $filters['barangay'] ?>"><?php endif; ?>
            <?php if ($filters['lat'] !== null && $filters['lng'] !== null): ?>
                <input type="hidden" name="lat" value="<?= e((string) $filters['lat']) ?>">
                <input type="hidden" name="lng" value="<?= e((string) $filters['lng']) ?>">
            <?php endif; ?>
            <?php if ($filters['browse']): ?><input type="hidden" name="browse" value="all"><?php endif; ?>

            <?php
            $moreFiltersCount = ($filters['available'] ? 1 : 0)
                + ($filters['walkable'] ? 1 : 0)
                + ($filters['no_curfew'] ? 1 : 0)
                + ($filters['with_permits'] ? 1 : 0)
                + count($filters['amenities']);
            $resetLocationQuery = array_filter([
                'place' => $filters['place'],
                'municipality' => $filters['municipality'] ?: null,
                'barangay' => $filters['barangay'] ?: null,
                'lat' => $filters['lat'],
                'lng' => $filters['lng'],
                'radius' => $filters['radius'],
                'browse' => $filters['browse'] ?: ($targetLocation ? null : 'all'),
            ], static fn ($v) => $v !== null && $v !== '');
            $resetFiltersUrl = $finderPath . '?' . http_build_query($resetLocationQuery);
            ?>
            <div class="finder-top-row">
                <div class="type-pills" role="group" aria-label="Property type filter">
                    <label class="type-pill">
                        <input class="visually-hidden" type="radio" name="property_type" value=""<?= $filters['property_type'] === '' ? ' checked' : '' ?> data-quick-filter>
                        <span><?= icon('grid') ?> All Housing</span>
                    </label>
                    <?php foreach (PROPERTY_TYPES as $typeKey => $typeLabel): ?>
                        <label class="type-pill">
                            <input class="visually-hidden" type="radio" name="property_type" value="<?= e($typeKey) ?>"<?= $filters['property_type'] === $typeKey ? ' checked' : '' ?> data-quick-filter>
                            <span><?= icon($typeKey === 'apartment' ? 'building' : ($typeKey === 'bedspace' ? 'bed' : 'home')) ?> <?= e($typeLabel) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <details class="filter-menu">
                    <summary><?= icon('filter') ?> More filters <span class="filter-menu-count" data-more-filter-count<?= $moreFiltersCount ? '' : ' hidden' ?>><?= $moreFiltersCount ?></span></summary>
                    <div class="advanced-content" role="dialog" aria-label="More stay preferences and amenities">
                        <div class="sheet-handle" aria-hidden="true"></div>
                        <div class="sheet-header">
                            <strong>More filters</strong>
                            <button type="button" class="button small secondary icon-only sheet-close" data-close-filter-sheet aria-label="Close filters"><?= icon('close') ?></button>
                        </div>
                        <fieldset>
                            <legend>Stay &amp; house preferences</legend>
                            <div class="preferences-checks">
                                <label class="check-label"><input type="checkbox" name="available" value="1"<?= $filters['available'] ? ' checked' : '' ?>> Available now</label>
                                <label class="check-label" title="Within 800 m of your selected destination"><input type="checkbox" name="walkable" value="1"<?= $filters['walkable'] ? ' checked' : '' ?>> Walking distance (&le;800m)</label>
                                <label class="check-label"><input type="checkbox" name="no_curfew" value="1"<?= $filters['no_curfew'] ? ' checked' : '' ?>> No curfew</label>
                                <label class="check-label" title="Listings with verified Antique local permits on file"><input type="checkbox" name="with_permits" value="1"<?= $filters['with_permits'] ? ' checked' : '' ?>> Permits on file</label>
                            </div>
                        </fieldset>
                        <fieldset>
                            <legend>Amenities &amp; necessities</legend>
                            <div class="amenities-checks">
                                <?php foreach ($amenities as $amenity): ?>
                                    <label class="check-label"><input type="checkbox" name="amenities[]" value="<?= (int) $amenity['amenity_id'] ?>"<?= in_array((int) $amenity['amenity_id'], $filters['amenities'], true) ? ' checked' : '' ?>> <?= e($amenity['amenity_name']) ?></label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                        <div class="actions sheet-actions">
                            <button type="submit" class="button small">Apply filters</button>
                            <a class="button small secondary" href="<?= e(url($resetFiltersUrl)) ?>" data-clear-refine>Reset all</a>
                        </div>
                    </div>
                </details>
            </div>

            <div class="finder-fields finder-fields-refine">
                <label class="finder-search-field">Filter by keyword
                    <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Name, street, landmark, or school" maxlength="100">
                </label>
                <label>Monthly budget
                    <select name="budget">
                        <option value="">Any budget</option>
                        <?php foreach (array_unique([1500, 2000, 2500, 3500, 5000, 7000, 10000, $filters['budget']]) as $budget): if (!$budget) continue; ?>
                            <option value="<?= $budget ?>"<?= $filters['budget'] === $budget ? ' selected' : '' ?>>Up to <?= e(display_price($budget)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Room type
                    <select name="room_type">
                        <option value="">Any room type</option>
                        <?php foreach (ROOM_TYPES as $key => $label): ?>
                            <option value="<?= e($key) ?>"<?= $filters['room_type'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Gender policy
                    <select name="gender">
                        <option value="">Any gender policy</option>
                        <?php foreach (GENDER_POLICIES as $key => $label): ?>
                            <option value="<?= e($key) ?>"<?= $filters['gender'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button class="button finder-submit" type="submit"><?= icon('search') ?> Refine</button>
            </div>
        </form>
        <div class="filter-sheet-scrim" data-filter-scrim hidden></div>

        <p id="finder-status" class="visually-hidden" role="status"></p>
        <section id="listings" class="listing-section" data-finder-results aria-labelledby="results-title">
            <?php require __DIR__ . '/listing_results.php'; ?>
        </section>
    <?php endif; ?>
</div>
