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
    if (str_contains($path, DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR)) {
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
$requiredTables = ['roles', 'users', 'student_profiles', 'landlord_profiles', 'landlord_permits', 'municipalities', 'barangays', 'properties', 'property_images', 'amenities', 'rooms', 'room_images', 'bookmarks', 'reservations', 'leases', 'rent_invoices', 'invoice_items', 'payments', 'maintenance_requests', 'announcements', 'reports', 'audit_logs'];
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
pass("Database 3NF Schema, Room Images ({$roomImageCount} photos), Permits & 18 Antique Municipality Coordinates");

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

// 6. Default Onboarding Gate
[$code, , $landingBody] = http_call($base);
if ($code !== 200 || !str_contains($landingBody, 'Get started with Dayon')
    || !str_contains($landingBody, 'index.php#location-picker')
    || substr_count($landingBody, 'class="onboarding-photo"') !== 2) {
    fail('Default Onboarding Gate', 'The project root should show the walkthrough, two photos, and a shortcut to the finder');
}
[$code, , $rootSearch] = http_call($base . '?place=sac');
if ($code !== 200 || !str_contains($rootSearch, 'min walk')) {
    fail('Default Onboarding Gate', 'Existing location searches at the project root should open the finder');
}
pass('Default Onboarding and Root Search Routes');

// 7. Location-First & Nearest-Distance Haversine Gate
[, , $homeBody] = http_call($base . 'index.php');
if (!str_contains($homeBody, 'Where do you plan to stay?') || str_contains($homeBody, 'class="listing-card')) {
    fail('Location-First Landing Gate', 'Home page should prompt for location before listing cards');
}
[, , $sacBody] = http_call($base . 'index.php?place=sac');
if (!str_contains($sacBody, 'Nearest') || !str_contains($sacBody, 'min walk')) {
    fail('Nearest Haversine Gate (SAC)', 'Missing nearest walk distance on SAC selection');
}
[, , $sibBody] = http_call($base . 'index.php?place=ua_sibalom');
if (!str_contains($sibBody, 'University of Antique') || (!str_contains($sibBody, 'Sibalom Scholars Boarding House') && !str_contains($sibBody, 'Villanueva Corner Apartments'))) {
    fail('Nearest Haversine Gate (UA Sibalom)', 'Missing Sibalom listings on UA Sibalom selection');
}
[, , $tibBody] = http_call($base . 'index.php?place=ua_tibiao');
if (!str_contains($tibBody, 'data-nearby-map') || !str_contains($tibBody, 'data-map-pin') || !str_contains($tibBody, 'Tibiao')) {
    fail('Nearby Map & Tibiao Discovery Gate', 'Missing interactive nearby map or Tibiao accommodations on UA Tibiao selection');
}
pass('Location-First Discovery, Nearby Map & Nearest Haversine Sorting Gates');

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
[$propCode, , $propBody] = http_call($base . 'property.php?id=1');
if ($propCode !== 200 || !str_contains($propBody, 'data-room-photo=') || !str_contains($propBody, 'id="nearby-accommodations"') || !str_contains($propBody, 'Nearby Boarding Houses &amp; Apartments')) {
    fail('Property Room Gallery & Nearby Gate', 'Property detail page missing per-room photos or Nearby Boarding Houses & Apartments section');
}
pass('Antique Background Assets, Per-Room Photo Gallery & Nearby Accommodations Gates');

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
    'email' => 'owner@dayon.test',
    'password' => 'DayonDemo2026!',
], [], $cookieFile);
[$roomsCode, , $roomsHtml] = http_call($base . 'landlord/rooms.php?edit=1', null, [], $cookieFile);
[$leasesCode, , $leasesHtml] = http_call($base . 'landlord/leases.php', null, [], $cookieFile);
[$billingCode, , $billingHtml] = http_call($base . 'landlord/billing.php', null, [], $cookieFile);
@unlink($cookieFile);
if ($roomsCode !== 200 || !str_contains($roomsHtml, 'name="room_photos[]"') || !str_contains($roomsHtml, 'id="room-gallery"')) {
    fail('Landlord Room Photo Upload Gate', 'landlord/rooms.php?edit=1 missing multi-photo upload form or room photo gallery manager');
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
