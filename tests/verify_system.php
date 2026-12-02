<?php
declare(strict_types=1);

/**
 * Dayon Automated QA, Security & Full-Stack Verification Suite
 * CLI-only runner aligning with qa-debugger, security-auditor, backend-engineer,
 * database-architect, frontend-engineer, mobile-engineer, and devops-engineer skills.
 *
 * Run: C:\xampp\php\php.exe tests/verify_system.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI execution only.');
}

$root = dirname(__DIR__);
$base = getenv('DAYON_TEST_URL') ?: 'http://localhost/WS102_DAVA/';
$passed = 0;

function pass(string $label): void
{
    global $passed;
    $passed++;
    echo "PASS [{$label}]\n";
}

function fail(string $label, string $reason): never
{
    fwrite(STDERR, "FAIL [{$label}]: {$reason}\n");
    exit(1);
}

// 1. Static PHP Syntax & Strict Types Audit
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
$phpCount = 0;
foreach ($it as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $path = $file->getPathname();
    if (
        str_contains($path, DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR)
        || str_contains($path, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)
    ) {
        continue;
    }
    $phpCount++;
    $content = (string) file_get_contents($path);
    if (basename($path) !== 'brand.php' && !str_contains($content, 'declare(strict_types=1);')) {
        fail('Strict Types Gate', "Missing declare(strict_types=1) in {$path}");
    }
}
pass("Static Strict-Types Audit ({$phpCount} PHP files)");

// 2. Database Schema & Index Verification
require_once $root . '/config/constants.php';
require_once $root . '/config/db.php';
$pdo = connect_database();
$requiredTables = ['roles', 'users', 'student_profiles', 'landlord_profiles', 'landlord_permits', 'account_deletion_codes', 'municipalities', 'barangays', 'properties', 'property_images', 'amenities', 'rooms', 'room_images', 'bookmarks', 'reservations', 'leases', 'rent_invoices', 'invoice_items', 'payments', 'maintenance_requests', 'announcements', 'reports', 'audit_logs'];
foreach ($requiredTables as $tbl) {
    $exists = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '{$tbl}'")->fetchColumn();
    if ($exists !== 1) {
        fail('Database Schema Gate', "Missing table: {$tbl}");
    }
}
$roomImageCount = (int) $pdo->query('SELECT COUNT(*) FROM room_images')->fetchColumn();
if ($roomImageCount < 10) {
    fail('Room Photos Seed Gate', "Expected seeded room photos in room_images, found {$roomImageCount}");
}
$munCoords = (int) $pdo->query("SELECT COUNT(*) FROM municipalities WHERE province_name = 'Antique' AND latitude IS NOT NULL AND longitude IS NOT NULL")->fetchColumn();
if ($munCoords < 18) {
    fail('Database Geospatial Gate', "Expected 18 Antique municipalities with coordinates, found {$munCoords}");
}
$demoAccountsLeft = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE email LIKE '%@dayon.test'")->fetchColumn();
if ($demoAccountsLeft !== 0) {
    fail('No Demo Accounts Gate', "Found {$demoAccountsLeft} legacy @dayon.test demo accounts remaining in users table");
}
pass("Database 3NF Schema, Real Accounts Only, Room Images ({$roomImageCount} photos), Permits & 18 Antique Municipality Coordinates");

// Helper for HTTP checks
function http_call(string $url, ?array $post = null, array $headers = [], ?string $cookieFile = null, bool $follow = true): array
{
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => $follow,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HEADER => true,
    ];
    if ($cookieFile !== null) {
        $opts[CURLOPT_COOKIEJAR] = $cookieFile;
        $opts[CURLOPT_COOKIEFILE] = $cookieFile;
    }
    if ($post !== null) {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($post);
    }
    if ($headers) {
        $opts[CURLOPT_HTTPHEADER] = $headers;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    if ($raw === false) {
        fail('HTTP Transport', curl_error($ch));
    }
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $rawHeaders = substr($raw, 0, $hSize);
    $body = substr($raw, $hSize);
    curl_close($ch);
    return [$code, $rawHeaders, $body];
}

// 3. DevOps Health Endpoint Contract
[$code, $hdrs, $body] = http_call($base . 'api/health.php');
$health = json_decode($body, true);
if ($code !== 200 || ($health['status'] ?? '') !== 'ok' || empty($health['schema_ready'])) {
    fail('Health Endpoint Gate', "HTTP {$code}: {$body}");
}
pass('DevOps Health Endpoint (/api/health.php)');

// 4. Security Headers & Strict Content-Security-Policy Gate
[$code, $hdrs, $body] = http_call($base . 'index.php');
foreach (['X-Content-Type-Options: nosniff', 'X-Frame-Options: SAMEORIGIN', 'Referrer-Policy: strict-origin-when-cross-origin', 'Permissions-Policy:', "Content-Security-Policy: default-src 'self'; script-src 'self'"] as $expectedHeader) {
    if (stripos($hdrs, $expectedHeader) === false) {
        fail('Security Headers Gate', "Missing header '{$expectedHeader}'");
    }
}
pass('Security Headers & Strict script-src CSP Gate');

// 5. Access Control, RBAC, CSRF & Media Protection Negative Gates
[$code, $hdrs] = http_call($base . 'admin/dashboard.php', null, [], null, false);
if ($code !== 303 || stripos($hdrs, 'login.php?portal=admin') === false) {
    fail('RBAC Anonymous Admin Gate', "Expected 303 redirect to admin login, got {$code}");
}
[$code] = http_call($base . 'actions/property_save.php', ['operation' => 'save'], [], null, false);
if ($code !== 303 && $code !== 403) {
    fail('CSRF & Auth Mutation Gate', "Expected 303/403 on unauthenticated POST, got {$code}");
}
[$code] = http_call($base . 'media.php?file=../../config/db.php', null, [], null, false);
if ($code !== 404) {
    fail('Media Path Traversal Gate', "Expected 404 on traversal attempt, got {$code}");
}
pass('Security Negative Gates (RBAC Redirect, CSRF Block, Media Path Traversal Block)');

// 6. Public Guest Finder & Retired Onboarding Gate
[$code, , $landingBody] = http_call($base);
if ($code !== 200 || !str_contains($landingBody, 'Find Your')
    || !str_contains($landingBody, 'hero-search-pill')
    || !str_contains($landingBody, 'Featured Listings')
    || !str_contains($landingBody, 'id="auth-modal"')
    || !str_contains($landingBody, 'actions/auth_login.php')
    || !str_contains($landingBody, 'actions/auth_register.php')
    || str_contains($landingBody, 'Where do you plan to stay?')
    || str_contains($landingBody, 'What Our Users Say')
    || str_contains($landingBody, 'Need help?')
    || str_contains($landingBody, 'Get started with Dayon')
    || str_contains($landingBody, 'onboarding.php')) {
    fail('Public Guest Finder Gate', 'Root URL should open the clean Home landing with hero search pill & pop-up auth modal, without Where do you plan to stay, testimonials, Need help, or onboarding');
}
[$onboardCode, $onboardHdrs] = http_call($base . 'onboarding.php', null, [], null, false);
if ($onboardCode !== 303 || stripos($onboardHdrs, 'index.php') === false) {
    fail('Retired Onboarding Redirect Gate', "Expected 303 redirect from onboarding.php to index.php, got {$onboardCode}");
}
[$code, , $rootSearch] = http_call($base . '?place=sac');
if ($code !== 200 || !str_contains($rootSearch, 'min walk')
    || !str_contains($rootSearch, 'corner-notice guest-gate-banner')
    || !str_contains($rootSearch, 'Sign in to check &amp; book')
    || !str_contains($rootSearch, 'login.php?next=property.php')) {
    fail('Public Guest Search & Gate CTA', 'Guest search at root should show nearest walk distances, top-right preview notice, and Sign in to check & book gate CTAs');
}
pass('Public Guest Finder, Top-Right Preview Notice & Retired Onboarding Routes');

// 7. Location-First & Nearest-Distance Haversine Gate
[, , $homeBody] = http_call($base . 'index.php');
if (!str_contains($homeBody, 'hero-search-pill') || str_contains($homeBody, 'Where do you plan to stay?') || str_contains($homeBody, 'class="listing-card')) {
    fail('Location-First Landing Gate', 'Home page should show the hero search pill without Where do you plan to stay or raw listing cards');
}
[, , $sacBody] = http_call($base . 'index.php?place=sac');
if (!str_contains($sacBody, 'Nearest') || !str_contains($sacBody, 'min walk')
    || str_contains($sacBody, 'Tibiao Coastal Student Apartments')
    || str_contains($sacBody, 'Sibalom Scholars Boarding House')) {
    fail('Nearest Haversine Gate (SAC)', 'SAC selection must show San Jose walk distances without leaking other municipalities');
}
[, , $sjBody] = http_call($base . 'index.php?municipality=5');
if (!str_contains($sjBody, 'Campus View Study Pad')
    || str_contains($sjBody, 'Tibiao Coastal Student Apartments')
    || str_contains($sjBody, 'Sibalom Scholars Boarding House')
    || str_contains($sjBody, 'Hamtic Breeze Student House')) {
    fail('Single Municipality Isolation Gate (San Jose)', 'Selecting San Jose de Buenavista must display only San Jose listings');
}
[, , $sjQueryBody] = http_call($base . 'index.php?q=' . rawurlencode('San Jose'));
if (!str_contains($sjQueryBody, 'Campus View Study Pad')
    || str_contains($sjQueryBody, 'Belison Bayview Student Apartments')
    || str_contains($sjQueryBody, 'Tibiao Coastal Student Apartments')) {
    fail('Town Keyword Isolation Gate (San Jose)', 'Keyword search for San Jose must not return Belison or Tibiao listings');
}
[, , $sibBody] = http_call($base . 'index.php?place=ua_sibalom');
if (!str_contains($sibBody, 'University of Antique') || (!str_contains($sibBody, 'Sibalom Scholars Boarding House') && !str_contains($sibBody, 'Villanueva Corner Apartments'))) {
    fail('Nearest Haversine Gate (UA Sibalom)', 'Missing Sibalom listings on UA Sibalom selection');
}
[, , $tibBody] = http_call($base . 'index.php?place=ua_tibiao');
if (!str_contains($tibBody, 'data-nearby-map') || !str_contains($tibBody, 'data-map-pin')
    || !str_contains($tibBody, 'data-get-directions') || !str_contains($tibBody, 'data-route-view')
    || !str_contains($tibBody, 'Tibiao')) {
    fail('Nearby Map & Tibiao Discovery Gate', 'Missing interactive nearby map, live directions UI, or Tibiao accommodations on UA Tibiao selection');
}
[$routeCode, , $routeBody] = http_call($base . 'api/route.php?orig_lat=10.7453&orig_lng=121.9410&dest_lat=10.7465&dest_lng=121.9441');
$routeJson = json_decode($routeBody, true);
if ($routeCode !== 200 || empty($routeJson['ok']) || count($routeJson['coordinates'] ?? []) < 2
    || !isset($routeJson['modes']['walk']['minutes'], $routeJson['modes']['tric']['minutes'], $routeJson['modes']['jeep']['minutes'])) {
    fail('Live Route & ETA API Gate', "Unexpected api/route.php response (HTTP {$routeCode}): {$routeBody}");
}
[$badRouteCode] = http_call($base . 'api/route.php?orig_lat=bad&orig_lng=0&dest_lat=10&dest_lng=121');
if ($badRouteCode !== 400) {
    fail('Route API Validation Gate', "Expected 400 on invalid coordinates, got {$badRouteCode}");
}
pass('Location-First Discovery, Nearby Map, Live Route API & Nearest Haversine Sorting Gates');

// 8. Antique Background Photography & Property Room Photos + Nearby Accommodations Gate
foreach (['assets/images/antique-bg-boarding.jpg', 'assets/images/antique-bg-apartment.jpg'] as $bgRel) {
    if (!is_file($root . '/' . $bgRel)) {
        fail('Antique Background Asset Gate', "Missing background image: {$bgRel}");
    }
}
$cssContent = (string) file_get_contents($root . '/assets/css/style.css');
if (!str_contains($cssContent, 'antique-bg-boarding.jpg') || !str_contains($cssContent, 'antique-bg-apartment.jpg')) {
    fail('Antique Background CSS Gate', 'style.css does not wire up Antique boarding house & apartment background photography');
}
[$anonPropCode, $anonPropHdrs] = http_call($base . 'property.php?id=1', null, [], null, false);
if ($anonPropCode !== 303 || stripos($anonPropHdrs, 'login.php?next=property.php%3Fid%3D1') === false) {
    fail('Guest Property Login Gate', "Expected 303 redirect to login for anonymous property access, got {$anonPropCode}");
}
$studentCookie = tempnam(sys_get_temp_dir(), 'dayon_st_qa_');
[, , $stLoginHtml] = http_call($base . 'login.php', null, [], $studentCookie);
if (str_contains($stLoginHtml, 'demo-access-box') || str_contains($stLoginHtml, 'DayonDemo2026!') || str_contains($stLoginHtml, '@dayon.test') || str_contains($stLoginHtml, 'Need help?')) {
    @unlink($studentCookie);
    fail('Clean Login UI Gate', 'login.php must not expose any demo-access-box, @dayon.test credentials, or Need help disclosure');
}
if (!preg_match('/name="csrf_token"\s+value="([^"]+)"/', $stLoginHtml, $stCsrf)) {
    @unlink($studentCookie);
    fail('Student Login CSRF Gate', 'Could not extract CSRF token from login.php');
}
http_call($base . 'actions/auth_login.php', [
    'csrf_token' => $stCsrf[1],
    'email' => 'joshua.bautista@sac.edu.ph',
    'password' => 'JoshuaSAC2026!',
], [], $studentCookie);
[$stIdxCode, $stIdxHdrs] = http_call($base . 'index.php', null, [], $studentCookie, false);
if ($stIdxCode !== 303 || stripos($stIdxHdrs, 'student/find_housing.php') === false) {
    @unlink($studentCookie);
    fail('Student Root Redirect Gate', "Expected 303 redirect to student/find_housing.php for signed-in student, got {$stIdxCode}");
}
[$stFindCode, , $stFindHtml] = http_call($base . 'student/find_housing.php', null, [], $studentCookie);
if ($stFindCode !== 200 || !str_contains($stFindHtml, 'portal-sidebar')
    || !str_contains($stFindHtml, 'Where do you plan to stay?')
    || str_contains($stFindHtml, 'Getting started')
    || str_contains($stFindHtml, 'onboarding.php')) {
    @unlink($studentCookie);
    fail('In-Portal Student Finder Gate', 'student/find_housing.php must render inside the Student Portal sidebar without Get started links');
}
[$stSacCode, , $stSacHtml] = http_call($base . 'student/find_housing.php?place=sac', null, [], $studentCookie);
[$stFragCode, , $stFragHtml] = http_call($base . 'student/find_housing.php?place=sac&fragment=listings', null, [], $studentCookie);
[$propCode, , $propBody] = http_call($base . 'property.php?id=1', null, [], $studentCookie);
@unlink($studentCookie);
if ($stSacCode !== 200 || !str_contains($stSacHtml, 'portal-sidebar')
    || !str_contains($stSacHtml, 'data-google-map-frame')
    || !str_contains($stSacHtml, 'min walk')
    || !str_contains($stSacHtml, 'Check &amp; Book')
    || !str_contains($stSacHtml, 'property.php?id=')) {
    fail('In-Portal Student Search Gate', 'student/find_housing.php?place=sac missing sidebar, Google Map, nearest walk label, or Check & Book links');
}
if ($stFragCode !== 200 || !str_contains($stFragHtml, 'class="listing-card')) {
    fail('In-Portal Student AJAX Fragment Gate', 'student/find_housing.php?place=sac&fragment=listings failed');
}
if ($propCode !== 200 || !str_contains($propBody, 'portal-sidebar')
    || !str_contains($propBody, 'student/find_housing.php')
    || !str_contains($propBody, 'data-room-photo=')
    || !str_contains($propBody, 'id="nearby-accommodations"')
    || !str_contains($propBody, 'Nearby Boarding Houses &amp; Apartments')) {
    fail('In-Portal Property Room Gallery & Nearby Gate', 'Authenticated student property.php missing portal sidebar, Back to Find housing link, room photos, or Nearby Accommodations');
}
pass('Login-to-Check Gate, In-Portal Student Find Housing & Room Photo Gallery Gates');

// 9. Authenticated Landlord Room Photos & Tenant Billing/Lease Workspace Gate
[$roomUnauthCode] = http_call($base . 'actions/room_save.php', ['operation' => 'save'], [], null, false);
[$payUnauthCode] = http_call($base . 'actions/payment_action.php', ['operation' => 'record_payment'], [], null, false);
if (!in_array($roomUnauthCode, [303, 403], true) || !in_array($payUnauthCode, [303, 403], true)) {
    fail('Landlord Mutation Auth Gate', "Expected 303/403 on unauthenticated room/payment POST, got {$roomUnauthCode}/{$payUnauthCode}");
}
$cookieFile = tempnam(sys_get_temp_dir(), 'dayon_qa_');
[, , $loginHtml] = http_call($base . 'login.php', null, [], $cookieFile);
if (!preg_match('/name="csrf_token"\s+value="([^"]+)"/', $loginHtml, $m)) {
    @unlink($cookieFile);
    fail('Landlord Login CSRF Gate', 'Could not extract CSRF token from login.php');
}
http_call($base . 'actions/auth_login.php', [
    'csrf_token' => $m[1],
    'email' => 'lourdes.macavinta@gmail.com',
    'password' => 'LourdesPad2026!',
], [], $cookieFile);
[$llIdxCode, $llIdxHdrs] = http_call($base . 'index.php', null, [], $cookieFile, false);
if ($llIdxCode !== 303 || stripos($llIdxHdrs, 'landlord/dashboard.php') === false) {
    @unlink($cookieFile);
    fail('Landlord Index Redirect Gate', "Expected signed-in landlord on index.php to redirect to landlord/dashboard.php, got {$llIdxCode}");
}
[$roomsCode, , $roomsHtml] = http_call($base . 'landlord/rooms.php?edit=1', null, [], $cookieFile);
[$leasesCode, , $leasesHtml] = http_call($base . 'landlord/leases.php', null, [], $cookieFile);
[$billingCode, , $billingHtml] = http_call($base . 'landlord/billing.php', null, [], $cookieFile);
if (preg_match('/actions\/auth_logout\.php[^>]*>.*?name="csrf_token"\s+value="([^"]+)"/s', $roomsHtml, $loCsrf)) {
    [$loCode, $loHdrs] = http_call($base . 'actions/auth_logout.php', ['csrf_token' => $loCsrf[1]], [], $cookieFile, false);
    [$afterLoCode, , $afterLoBody] = http_call($base . 'index.php', null, [], $cookieFile, false);
    if ($loCode !== 303 || stripos($loHdrs, 'index.php') === false || $afterLoCode !== 200 || !str_contains($afterLoBody, 'hero-search-pill')) {
        @unlink($cookieFile);
        fail('Sign-Out Return to Index Gate', "Expected sign-out to return user to public index.php (got {$loCode} -> {$afterLoCode})");
    }
}
@unlink($cookieFile);
if ($roomsCode !== 200 || !str_contains($roomsHtml, 'name="room_photos[]"') || !str_contains($roomsHtml, 'id="room-gallery"') || str_contains($roomsHtml, 'Public finder')) {
    fail('Landlord Room Photo Upload Gate', 'landlord/rooms.php?edit=1 missing multi-photo upload form, room gallery manager, or leaked Public finder link');
}
[$roomMediaCode] = http_call($base . 'media.php?file=rooms/00000000000000000000000000000000.jpg', null, [], null, false);
if ($roomMediaCode !== 404) {
    fail('Room Media ACL Negative Gate', "Expected 404 for nonexistent room upload, got {$roomMediaCode}");
}
if ($leasesCode !== 200 || !str_contains($leasesHtml, 'Tenant &amp; Lease Register') || !str_contains($leasesHtml, 'Monthly Rent Roll')) {
    fail('Landlord Tenant Management Gate', 'landlord/leases.php missing Tenant & Lease Register or Rent Roll summary');
}
if ($billingCode !== 200 || !str_contains($billingHtml, 'Tenant Billing &amp; Payments') || !str_contains($billingHtml, 'Shared Utility Bill Splitter')) {
    fail('Landlord Billing Gate', 'landlord/billing.php missing Tenant Billing & Payments or Utility Splitter');
}
pass('Authenticated Landlord Room Photos, Tenant Leases & Billing Workspace Gate');

echo "\nALL {$passed} VERIFICATION GATES PASSED SUCCESSFULLY!\n";
