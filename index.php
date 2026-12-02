<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if ($user) {
    if ($user['role_name'] === 'student') {
        if (active_lease((int) $user['user_id'])) {
            redirect('student/dashboard.php');
        }
        $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
        redirect('student/find_housing.php' . ($qs !== '' ? '?' . $qs : ''));
    }
    redirect(dashboard_path($user['role_name']));
}

require __DIR__ . '/includes/finder.php';

$finderPath = 'index.php';
$isPortalFinder = false;
$filters = finder_filters($_GET);
$targetLocation = resolve_target_location($filters);
$locationChosen = has_location_selection($filters, $targetLocation);
$favorites = favorites_for($user);

$searchMeta = ['listings' => [], 'expanded' => false, 'radius_m' => 0, 'sort' => 'featured'];
$listings = [];
$featuredListings = [];
$municipalities = [];

if ($locationChosen) {
    $searchMeta = find_nearest_properties($filters, $targetLocation);
    $listings = $searchMeta['listings'];
} else {
    $municipalities = rows(
        'SELECT municipality_id, municipality_name FROM municipalities WHERE province_name = ? ORDER BY FIELD(municipality_name, ?, ?, ?) DESC, municipality_name',
        [DAYON_PROVINCE, 'San Jose de Buenavista', 'Sibalom', 'Hamtic']
    );
    $featuredPool = rows(
        "SELECT p.property_id, p.property_name, p.property_type, p.nearest_school, p.is_featured,
                b.barangay_name, m.municipality_name,
                (SELECT pi.image_path FROM property_images pi WHERE pi.property_id = p.property_id ORDER BY pi.is_primary DESC, pi.image_id ASC LIMIT 1) AS cover_image,
                MIN(CASE WHEN v.is_active = 1 THEN v.monthly_rate_per_bed END) AS from_rate,
                COALESCE(SUM(CASE WHEN v.is_active = 1 THEN v.available_beds ELSE 0 END), 0) AS beds_available,
                COALESCE(SUM(CASE WHEN v.is_active = 1 THEN v.max_capacity ELSE 0 END), 0) AS bed_capacity
         FROM properties p
         JOIN landlord_profiles lp USING (landlord_id)
         JOIN users owner ON owner.user_id = p.landlord_id
         JOIN barangays b USING (barangay_id)
         JOIN municipalities m USING (municipality_id)
         LEFT JOIN vw_room_vacancy v ON v.property_id = p.property_id
         WHERE " . PUBLIC_APPROVAL . " AND " . PUBLIC_LOCATION . "
         GROUP BY p.property_id, p.property_name, p.property_type, p.nearest_school, p.is_featured, b.barangay_name, m.municipality_name
         HAVING cover_image IS NOT NULL AND from_rate IS NOT NULL
         ORDER BY p.is_featured DESC, beds_available DESC, p.property_id ASC
         LIMIT 12",
        [DAYON_PROVINCE]
    );
    $pickedIds = [];
    $byType = [];
    foreach ($featuredPool as $item) {
        $byType[$item['property_type']][] = $item;
    }
    foreach (['boarding_house', 'apartment', 'boarding_house'] as $preferredType) {
        if (!empty($byType[$preferredType])) {
            $chosen = array_shift($byType[$preferredType]);
            $featuredListings[] = $chosen;
            $pickedIds[(int) $chosen['property_id']] = true;
        }
    }
    foreach ($featuredPool as $item) {
        if (count($featuredListings) >= 3) {
            break;
        }
        if (!isset($pickedIds[(int) $item['property_id']])) {
            $featuredListings[] = $item;
            $pickedIds[(int) $item['property_id']] = true;
        }
    }
}

if (($_GET['fragment'] ?? '') === 'listings') {
    header('Content-Type: text/html; charset=UTF-8');
    require __DIR__ . '/includes/listing_results.php';
    exit;
}

$isHomeLanding = !$locationChosen;
$isFinderResults = $locationChosen;
$pageTitle = $targetLocation
    ? 'Nearest housing to ' . $targetLocation['short_label']
    : 'Find Your Next Home in ' . DAYON_PROVINCE;
$hasAuthModal = true;
$suppressHeaderFlash = in_array($_GET['auth'] ?? '', ['login', 'register'], true);
$pageScripts = ['assets/js/finder.js', 'assets/js/account.js'];
require __DIR__ . '/includes/header.php';
?>
<main id="main">
<?php if (!$locationChosen): ?>
    <!-- HERO SECTION -->
    <section class="landing-hero" aria-labelledby="hero-title">
        <div class="landing-hero-media" aria-hidden="true">
            <img src="<?= e(url('assets/images/antique-bg-apartment.jpg')) ?>" width="1600" height="900" alt="" fetchpriority="high">
            <div class="landing-hero-fade"></div>
        </div>
        <div class="container landing-hero-inner">
            <div class="landing-hero-copy">
                <span class="hero-eyebrow-pill"><?= icon('building') ?> Boarding House &amp; Apartment Finder</span>
                <h1 id="hero-title">Find Your<br>Next <span class="hero-accent">Home</span></h1>
                <p class="landing-hero-sub">Discover safe, affordable, and convenient boarding houses and apartments for students and residents across <?= e(DAYON_PROVINCE) ?>.</p>
                <div class="landing-hero-actions">
                    <a class="button is-pill" href="<?= e(url('index.php?browse=all')) ?>">Browse Listings <?= icon('arrow') ?></a>
                    <a class="button is-pill button-hero-outline" href="#why-choose-dayon"><?= icon('play') ?> How It Works</a>
                </div>
            </div>
        </div>
        <div class="hero-wave-wrap" aria-hidden="true">
            <svg class="hero-wave" viewBox="0 0 1440 84" preserveAspectRatio="none">
                <path d="M0,44 C260,88 540,12 860,44 C1120,70 1300,52 1440,34 L1440,84 L0,84 Z"></path>
            </svg>
        </div>
    </section>

    <!-- FLOATING PILL SEARCH BAR -->
    <div class="container hero-search-dock">
        <form class="hero-search-pill" method="get" action="<?= e(url('index.php')) ?>" aria-label="Search boarding houses and apartments in Antique">
            <input type="hidden" name="from_hero" value="1">
            <div class="hero-search-field">
                <span class="hero-search-icon" aria-hidden="true"><?= icon('pin') ?></span>
                <div class="hero-search-meta">
                    <label class="hero-search-label" for="hero-location">Location</label>
                    <select id="hero-location" name="location">
                        <option value="">Any location</option>
                        <optgroup label="Popular Campuses &amp; Hubs">
                            <?php foreach (POPULAR_STAY_PLACES as $placeKey => $placeInfo): ?>
                                <option value="place:<?= e($placeKey) ?>"><?= e($placeInfo['name']) ?> (<?= e($placeInfo['area']) ?>)</option>
                            <?php endforeach; ?>
                        </optgroup>
                        <optgroup label="Municipalities in <?= e(DAYON_PROVINCE) ?>">
                            <?php foreach ($municipalities as $town): ?>
                                <option value="mun:<?= (int) $town['municipality_id'] ?>"><?= e($town['municipality_name']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    </select>
                </div>
            </div>
            <span class="hero-search-divider" aria-hidden="true"></span>
            <div class="hero-search-field">
                <span class="hero-search-icon" aria-hidden="true"><?= icon('home') ?></span>
                <div class="hero-search-meta">
                    <label class="hero-search-label" for="hero-property-type">Property Type</label>
                    <select id="hero-property-type" name="property_type">
                        <option value="">Boarding House / Apartment</option>
                        <?php foreach (PROPERTY_TYPES as $typeKey => $typeLabel): ?>
                            <option value="<?= e($typeKey) ?>"><?= e($typeLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <span class="hero-search-divider" aria-hidden="true"></span>
            <div class="hero-search-field">
                <span class="hero-search-icon" aria-hidden="true"><?= icon('bed') ?></span>
                <div class="hero-search-meta">
                    <label class="hero-search-label" for="hero-budget">Price Range</label>
                    <select id="hero-budget" name="budget">
                        <option value="">Any price</option>
                        <?php foreach ([1500, 2500, 3500, 5000, 7000, 10000] as $budgetOpt): ?>
                            <option value="<?= $budgetOpt ?>">Up to <?= e(display_price($budgetOpt)) ?>/mo</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <button type="submit" class="button hero-search-submit"><?= icon('search') ?> Search</button>
        </form>
    </div>

    <!-- SECTION 2: COMFORTABLE STAYS CLOSER TO YOUR LIFE -->
    <section class="landing-section" id="about" aria-labelledby="about-title">
        <div class="container about-split">
            <div class="about-photo-frame">
                <img src="<?= e(url('assets/images/san-jose-study.webp')) ?>" width="1200" height="800" alt="Bright student bedroom with wooden study desk and natural window light" loading="lazy">
            </div>
            <div class="about-copy">
                <span class="hero-eyebrow-pill"><?= icon('users') ?> For Students &amp; Residents</span>
                <h2 id="about-title">Comfortable Stays<br>Closer to <span class="text-forest">Your Life</span></h2>
                <p>Whether you are a student looking for a quiet boarding house near campus or a working resident seeking a comfortable apartment in Antique, Dayon helps you compare verified stays with clear monthly rates.</p>
                <a class="button is-pill" href="#why-choose-dayon">Learn More <?= icon('arrow') ?></a>
            </div>
            <ul class="about-benefits" role="list">
                <li class="about-benefit-item">
                    <span class="benefit-medallion" aria-hidden="true"><?= icon('graduation') ?></span>
                    <div class="about-benefit-text">
                        <strong>Student-Friendly</strong>
                        <span class="about-benefit-desc">Stay near SAC, UA campuses, and daily study essentials</span>
                    </div>
                </li>
                <li class="about-benefit-item">
                    <span class="benefit-medallion" aria-hidden="true"><?= icon('briefcase') ?></span>
                    <div class="about-benefit-text">
                        <strong>Convenient Locations</strong>
                        <span class="about-benefit-desc">Walking or short tricycle access to town centers and hubs</span>
                    </div>
                </li>
                <li class="about-benefit-item">
                    <span class="benefit-medallion" aria-hidden="true"><?= icon('shield') ?></span>
                    <div class="about-benefit-text">
                        <strong>Safe &amp; Verified</strong>
                        <span class="about-benefit-desc">Admin-reviewed stays with real room photos and local permits</span>
                    </div>
                </li>
            </ul>
        </div>
    </section>

    <!-- SECTION 3: FEATURED LISTINGS (3-CARD SHOWCASE) -->
    <?php if ($featuredListings): ?>
    <section class="landing-section" id="featured-listings" aria-labelledby="featured-heading">
        <div class="container">
            <div class="featured-head">
                <div class="featured-title-group">
                    <h2 id="featured-heading"><?= icon('home') ?> Featured Listings</h2>
                    <p>Verified boarding houses and apartments with open rooms across <?= e(DAYON_PROVINCE) ?></p>
                </div>
                <a class="featured-view-all" href="<?= e(url('index.php?browse=all')) ?>">View All <?= icon('arrow') ?></a>
            </div>
            <div class="featured-stays-grid">
                <?php foreach ($featuredListings as $item):
                    $propId = (int) $item['property_id'];
                    $gateHref = url('login.php?next=' . rawurlencode('property.php?id=' . $propId));
                    $typeLabel = PROPERTY_TYPES[$item['property_type']] ?? 'Boarding House';
                    $openBeds = (int) $item['beds_available'];
                    if (!empty($item['nearest_school'])) {
                        $schoolName = (string) $item['nearest_school'];
                        $munName = (string) $item['municipality_name'];
                        $locSummary = stripos($schoolName, $munName) !== false
                            ? 'Near ' . $schoolName
                            : 'Near ' . $schoolName . ', ' . $munName;
                    } else {
                        $locSummary = $item['barangay_name'] . ', ' . $item['municipality_name'];
                    }
                ?>
                    <article class="featured-stay-card">
                        <div class="stay-card-media">
                            <a class="stay-card-img-link" href="<?= e($gateHref) ?>" aria-label="Sign in to inspect <?= e($item['property_name']) ?>">
                                <img src="<?= e(media_url((string) $item['cover_image'])) ?>" width="640" height="400" alt="<?= e($item['property_name']) ?>" loading="lazy">
                            </a>
                            <span class="stay-type-pill"><?= e($typeLabel) ?></span>
                            <a class="stay-fav-btn" href="<?= e($gateHref) ?>" aria-label="Sign in to save <?= e($item['property_name']) ?>">
                                <?= icon('heart') ?>
                            </a>
                        </div>
                        <div class="stay-card-body">
                            <h3><a href="<?= e($gateHref) ?>"><?= e($item['property_name']) ?></a></h3>
                            <p class="stay-card-loc"><?= icon('pin') ?> <span><?= e($locSummary) ?></span></p>
                            <div class="stay-card-foot">
                                <span class="stay-card-avail">
                                    <?= icon('check-circle') ?>
                                    <?= $openBeds > 0 ? e($openBeds . ($openBeds === 1 ? ' bed open' : ' beds open')) : 'Verified stay' ?>
                                </span>
                                <span class="stay-card-price">
                                    <strong><?= e(display_price($item['from_rate'])) ?></strong>/month
                                </span>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- SECTION 4: WHY CHOOSE DAYON? -->
    <section class="landing-section landing-section-last" id="why-choose-dayon" aria-labelledby="why-choose-heading">
        <div class="container why-choose-grid">
            <div class="why-choose-intro">
                <div class="why-choose-heading">
                    <?= icon('check-circle') ?>
                    <h2 id="why-choose-heading">Why Choose<br><span class="text-forest">Dayon</span>?</h2>
                </div>
                <p>A clearer, safer way to compare verified stays across <?= e(DAYON_PROVINCE) ?></p>
            </div>
            <article class="why-card">
                <span class="why-card-icon" aria-hidden="true"><?= icon('pin') ?></span>
                <h3>Prime Locations</h3>
                <p>Near campuses, town plazas, and key establishments</p>
            </article>
            <article class="why-card">
                <span class="why-card-icon" aria-hidden="true"><?= icon('layers') ?></span>
                <h3>Wide Selection</h3>
                <p>Boarding houses, apartments, dorms, and bedspaces</p>
            </article>
            <article class="why-card">
                <span class="why-card-icon" aria-hidden="true"><?= icon('shield') ?></span>
                <h3>Verified Listings</h3>
                <p>Admin-reviewed details, real room photos, and permits</p>
            </article>
            <article class="why-card">
                <span class="why-card-icon" aria-hidden="true"><?= icon('zap') ?></span>
                <h3>Quick &amp; Easy</h3>
                <p>Compare rates, live walk &amp; tricycle routes, and request a stay</p>
            </article>
        </div>
    </section>
<?php else: ?>
    <?php require __DIR__ . '/includes/finder_view.php'; ?>
<?php endif; ?>
</main>
<?php require __DIR__ . '/includes/auth_modal.php'; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
