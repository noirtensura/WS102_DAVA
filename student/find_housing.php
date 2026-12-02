<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/finder.php';

$student = require_role('student');
$finderPath = 'student/find_housing.php';
$isPortalFinder = true;
$filters = finder_filters($_GET);
$targetLocation = resolve_target_location($filters);
$locationChosen = has_location_selection($filters, $targetLocation);
$favorites = favorites_for($student);

$searchMeta = ['listings' => [], 'expanded' => false, 'radius_m' => 0, 'sort' => 'featured'];
$listings = [];
if ($locationChosen) {
    $searchMeta = find_nearest_properties($filters, $targetLocation);
    $listings = $searchMeta['listings'];
}

if (($_GET['fragment'] ?? '') === 'listings') {
    header('Content-Type: text/html; charset=UTF-8');
    require __DIR__ . '/../includes/listing_results.php';
    exit;
}

$savedCount = student_bookmark_count($student);
$pageTitle = $targetLocation ? 'Find housing · ' . $targetLocation['short_label'] : 'Find housing';
$pageDescription = 'Search boarding houses & apartments by location, type, and budget, inspect rooms, bookmark, and book.';
$pageActions = static function () use ($student, $savedCount): void {
    ?>
    <a class="button small secondary" href="<?= e(url('student/bookmarks.php')) ?>">
        <?= icon('bookmark') ?> Saved housing <span class="nav-count" data-nav-bookmark-count<?= $savedCount ? '' : ' hidden' ?>><?= $savedCount ?></span>
    </a>
    <a class="avatar" href="<?= e(url('student/profile.php')) ?>" aria-label="<?= e(user_initials($student) . ' · My profile') ?>"><?= e(user_initials($student)) ?></a>
    <?php
};
$pageScripts = ['assets/js/finder.js'];
require __DIR__ . '/../includes/portal_header.php';
require __DIR__ . '/../includes/finder_view.php';
require __DIR__ . '/../includes/portal_footer.php';
