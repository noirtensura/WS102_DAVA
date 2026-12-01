<?php
declare(strict_types=1);

require_once __DIR__ . '/_support.php';

$landlordId = landlord_page();
$profile = row('SELECT verification_status FROM landlord_profiles WHERE landlord_id = ?', [$landlordId]);
$verificationStatus = (string) ($profile['verification_status'] ?? 'pending');

$propertyCount = (int) scalar('SELECT COUNT(*) FROM properties WHERE landlord_id = ?', [$landlordId]);
$approvedPropertyCount = (int) scalar("SELECT COUNT(*) FROM properties WHERE landlord_id = ? AND approval_status = 'approved'", [$landlordId]);
$propertyPhotoCount = (int) scalar(
    'SELECT COUNT(*) FROM property_images pi JOIN properties p ON p.property_id = pi.property_id WHERE p.landlord_id = ?',
    [$landlordId]
);
$roomCount = (int) scalar(
    'SELECT COUNT(*) FROM rooms r JOIN properties p ON p.property_id = r.property_id WHERE p.landlord_id = ?',
    [$landlordId]
);
$roomPhotoCount = (int) scalar(
    'SELECT COUNT(*) FROM room_images ri JOIN rooms r ON r.room_id = ri.room_id JOIN properties p ON p.property_id = r.property_id WHERE p.landlord_id = ?',
    [$landlordId]
);
$permitCount = (int) scalar('SELECT COUNT(*) FROM landlord_permits WHERE landlord_id = ?', [$landlordId]);
$leaseCount = (int) scalar(
    'SELECT COUNT(*) FROM leases l JOIN rooms r ON r.room_id = l.room_id JOIN properties p ON p.property_id = r.property_id WHERE p.landlord_id = ?',
    [$landlordId]
);
$invoiceCount = (int) scalar(
    'SELECT COUNT(*) FROM rent_invoices i JOIN leases l ON l.lease_id = i.lease_id JOIN rooms r ON r.room_id = l.room_id JOIN properties p ON p.property_id = r.property_id WHERE p.landlord_id = ?',
    [$landlordId]
);
$firstPropertyId = (int) scalar('SELECT property_id FROM properties WHERE landlord_id = ? ORDER BY property_id ASC LIMIT 1', [$landlordId]);
$firstRoomId = (int) scalar(
    'SELECT r.room_id FROM rooms r JOIN properties p ON p.property_id = r.property_id WHERE p.landlord_id = ? ORDER BY r.room_id ASC LIMIT 1',
    [$landlordId]
);

$propertyEditUrl = $firstPropertyId > 0
    ? 'landlord/properties.php?edit=' . $firstPropertyId . '#property-form'
    : 'landlord/properties.php?new=1#property-form';
$roomUploadUrl = $firstRoomId > 0
    ? 'landlord/rooms.php?edit=' . $firstRoomId . '#room-gallery'
    : 'landlord/rooms.php';

$milestones = [
    [
        'num' => 1,
        'title' => 'Post your boarding house or apartment',
        'summary' => 'Add your property name, type, Antique municipality/barangay, curfew rules, utilities, and contact info.',
        'done' => $propertyCount > 0,
        'status' => $propertyCount > 0 ? "{$propertyCount} listed ({$approvedPropertyCount} approved)" : 'Start here',
        'href' => 'landlord/properties.php?new=1#property-form',
        'cta' => $propertyCount > 0 ? 'Add another property' : 'Post property now',
    ],
    [
        'num' => 2,
        'title' => 'Upload property exterior & common area photos',
        'summary' => 'Drag and drop up to 12 JPG/PNG/WebP photos (max 5 MB each), set a bright cover image, and add captions.',
        'done' => $propertyPhotoCount > 0,
        'status' => $propertyPhotoCount > 0 ? "{$propertyPhotoCount} property photo(s) live" : 'Needs cover photo',
        'href' => $propertyEditUrl,
        'cta' => 'Upload property photos',
    ],
    [
        'num' => 3,
        'title' => 'Add rooms, monthly rent & bed capacity',
        'summary' => 'Create Solo, Shared, or Studio rooms with monthly ₱ rates, bed counts, floor level, and room inclusions.',
        'done' => $roomCount > 0,
        'status' => $roomCount > 0 ? "{$roomCount} room(s) configured" : 'No rooms added yet',
        'href' => 'landlord/rooms.php',
        'cta' => 'Manage rooms',
    ],
    [
        'num' => 4,
        'title' => 'Upload per-room interior photo galleries',
        'summary' => 'Edit any room to upload its own bed, study desk, and CR photos so students inspect every option clearly.',
        'done' => $roomPhotoCount > 0,
        'status' => $roomPhotoCount > 0 ? "{$roomPhotoCount} room photo(s) live" : 'Add room photos',
        'href' => $roomUploadUrl,
        'cta' => 'Upload room photos',
    ],
    [
        'num' => 5,
        'title' => 'Optional: Add Antique permits for trust badges',
        'summary' => 'Never required to post—upload Barangay Clearance, BPLO, BFP FSIC, or MHO Sanitary Permit to earn verified badges.',
        'done' => $permitCount > 0,
        'status' => $permitCount > 0 ? "{$permitCount} permit(s) submitted" : 'Optional trust boost',
        'href' => 'landlord/verification.php',
        'cta' => 'Permits & trust',
    ],
    [
        'num' => 6,
        'title' => 'Track tenant leases, bills & payment receipts',
        'summary' => 'Approve visits/bed holds, activate student leases, split ANTECO/water utilities, and verify GCash or cash proofs.',
        'done' => $leaseCount > 0 || $invoiceCount > 0,
        'status' => ($leaseCount > 0 || $invoiceCount > 0) ? "{$leaseCount} lease(s) · {$invoiceCount} bill(s)" : 'Ready once booked',
        'href' => 'landlord/billing.php',
        'cta' => 'Open billing & leases',
    ],
];

$completedCount = count(array_filter($milestones, static fn (array $item): bool => $item['done']));
$totalMilestones = count($milestones);
$progressPct = (int) round(($completedCount / $totalMilestones) * 100);

$pageTitle = 'Landlord onboarding & upload guide';
$pageDescription = 'Step-by-step instructions to upload properties, add room photo galleries, and manage student tenants in Antique.';
$pixelMorphism = true;
$pageScripts = ['assets/js/landlord-onboarding.js'];
$pageActions = static function (): void {
    ?>
    <a class="button" href="<?= e(url('landlord/properties.php?new=1#property-form')) ?>"><?= icon('upload') ?> Post &amp; Upload Now</a>
    <a class="button secondary" href="<?= e(url('landlord/dashboard.php')) ?>"><?= icon('grid') ?> Dashboard</a>
    <?php
};
require __DIR__ . '/../includes/portal_header.php';
?>
<div class="pixel-guide-page">
    <section class="pixel-hero-banner is-landlord-scene" aria-labelledby="landlord-guide-hero-title">
        <div class="pixel-hero-content">
            <span class="pixel-eyebrow"><?= icon('book') ?> Landlord Playbook</span>
            <h2 id="landlord-guide-hero-title" class="pixel-hero-title">Upload rooms &amp; run your boarding house in 4 steps</h2>
            <p class="pixel-hero-subtitle">Everything you need to list your boarding house or apartment in <?= e(DAYON_PROVINCE) ?>, upload crisp room photos, approve student visits, and automate monthly rent &amp; utility billing.</p>

            <div class="actions">
                <a class="pixel-btn" href="<?= e(url('landlord/properties.php?new=1#property-form')) ?>"><?= icon('upload') ?> Start Uploading Property</a>
                <a class="pixel-btn secondary" href="#upload-playbook"><?= icon('camera') ?> Photo Upload Guide</a>
            </div>
        </div>

        <div class="pixel-trust-strip" aria-label="Landlord upload highlights">
            <span class="pixel-trust-pill"><?= icon('camera', 'icon-teal') ?> Up to 12 Photos / Upload (5 MB)</span>
            <span class="pixel-trust-pill"><?= icon('shield', 'icon-emerald') ?> No Permit Required To Start</span>
            <span class="pixel-trust-pill"><?= icon('wallet', 'icon-amber') ?> Built-In Utility &amp; Rent Ledger</span>
        </div>
    </section>

    <section class="panel pixel-guide-progress-card" style="margin-top: 24px;" aria-labelledby="readiness-heading">
        <div class="panel-head">
            <div>
                <h2 id="readiness-heading">Your Live Launch Checklist</h2>
                <p class="muted">Tracks your real account progress automatically as you post properties, upload photos, and manage tenants.</p>
            </div>
            <?= landlord_badge($verificationStatus) ?>
        </div>

        <div class="guide-progress-bar-wrap">
            <div class="guide-progress-head">
                <span>Workspace Setup Progress</span>
                <span class="num-tabular"><?= $completedCount ?> / <?= $totalMilestones ?> Completed (<?= $progressPct ?>%)</span>
            </div>
            <div class="guide-progress-track" role="progressbar" aria-valuenow="<?= $progressPct ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Landlord onboarding completion percentage">
                <div class="guide-progress-fill" style="width: <?= $progressPct ?>%;"></div>
            </div>
        </div>

        <ol class="guide-checklist-grid">
            <?php foreach ($milestones as $item): ?>
                <li class="guide-checklist-item<?= $item['done'] ? ' is-done' : '' ?>">
                    <span class="guide-step-num" aria-hidden="true"><?= $item['done'] ? icon('check') : e($item['num']) ?></span>
                    <div class="guide-checklist-body">
                        <strong><?= e($item['title']) ?></strong>
                        <p><?= e($item['summary']) ?></p>
                        <div class="guide-checklist-foot">
                            <span class="badge <?= $item['done'] ? 'verified' : 'pending' ?>"><?= e($item['status']) ?></span>
                            <a class="button small <?= $item['done'] ? 'secondary' : '' ?>" href="<?= e(url($item['href'])) ?>"><?= e($item['cta']) ?> <?= icon('arrow') ?></a>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    </section>

    <section class="panel" id="upload-playbook" style="margin-top: 24px;" aria-labelledby="playbook-heading">
        <div class="panel-head">
            <div>
                <h2 id="playbook-heading">Interactive Step-by-Step Guide: How to Upload &amp; Use Dayon</h2>
                <p class="muted">Select a stage below to see exact upload rules, tips, and where each tool lives.</p>
            </div>
        </div>

        <div class="guide-module-tabs" role="tablist" aria-label="Landlord onboarding stages" data-guide-tablist>
            <button type="button" class="guide-tab-btn" role="tab" id="tab-property" aria-selected="true" aria-controls="step-property">
                <?= icon('building') ?> 1. Post Property
            </button>
            <button type="button" class="guide-tab-btn" role="tab" id="tab-upload" aria-selected="false" aria-controls="step-upload" tabindex="-1">
                <?= icon('camera') ?> 2. Upload Photos
            </button>
            <button type="button" class="guide-tab-btn" role="tab" id="tab-rooms" aria-selected="false" aria-controls="step-rooms" tabindex="-1">
                <?= icon('bed') ?> 3. Rooms &amp; Leases
            </button>
            <button type="button" class="guide-tab-btn" role="tab" id="tab-billing" aria-selected="false" aria-controls="step-billing" tabindex="-1">
                <?= icon('wallet') ?> 4. Billing &amp; Permits
            </button>
        </div>

        <!-- Stage 1: Post Property -->
        <div class="guide-module-panel" role="tabpanel" id="step-property" aria-labelledby="tab-property">
            <div class="guide-steps-cards">
                <article class="guide-step-card">
                    <span class="badge">Step 1A</span>
                    <h3>Choose Property Type &amp; Antique Area</h3>
                    <p>Go to <strong>Properties &amp; photos → Post Property</strong>. Enter your boarding house or apartment name, select the Antique municipality and barangay, and pick the closest school (e.g., SAC San Jose, UA Sibalom, UA Hamtic, UA Tibiao).</p>
                </article>
                <article class="guide-step-card">
                    <span class="badge">Step 1B</span>
                    <h3>Set Clear House Rules &amp; Utilities</h3>
                    <p>Specify gender policy, curfew time (or No Curfew), water &amp; ANTECO electricity billing (Included / Sub-metered / Shared), Wi-Fi policy, and accepted payment methods like Cash, GCash, or Maya.</p>
                </article>
                <article class="guide-step-card">
                    <span class="badge">Step 1C</span>
                    <h3>Pin Coordinates &amp; Custom Details</h3>
                    <p>Add map coordinates (optional) so students searching nearby see accurate walking times and map pins. Add custom lines like laundry access, visitor hours, or study area rules—students only see fields you fill out.</p>
                </article>
            </div>
            <div class="actions">
                <a class="button" href="<?= e(url('landlord/properties.php?new=1#property-form')) ?>"><?= icon('plus') ?> Open Property Editor</a>
            </div>
        </div>

        <!-- Stage 2: Upload Photos -->
        <div class="guide-module-panel" role="tabpanel" id="step-upload" aria-labelledby="tab-upload" hidden>
            <dl class="guide-spec-list" aria-label="Photo upload specifications">
                <div><dt>Supported Formats</dt><dd>JPG, PNG, WebP</dd></div>
                <div><dt>Max Size / Photo</dt><dd>5 MB per file</dd></div>
                <div><dt>Batch Limit</dt><dd>Up to 12 photos</dd></div>
                <div><dt>Security Check</dt><dd>Verified image bytes</dd></div>
            </dl>

            <div class="guide-steps-cards">
                <article class="guide-step-card">
                    <span class="badge">Step 2A · Property Photos</span>
                    <h3>Upload Exterior &amp; Shared Spaces</h3>
                    <p>In <strong>Properties &amp; photos</strong>, drag photos into the upload box (or tap to pick from your phone). Start with a bright front-gate or building facade shot, then add the hallway, kitchen, laundry area, and study lounge.</p>
                </article>
                <article class="guide-step-card">
                    <span class="badge">Step 2B · Cover &amp; Captions</span>
                    <h3>Pick Your Cover &amp; Label Each Photo</h3>
                    <p>Open <strong>Edit &amp; Photos</strong> on any listing to click <strong>Set as Cover</strong> on your sharpest horizontal photo and add helpful captions (e.g., "Front entrance beside highway", "Shared kitchen &amp; sink").</p>
                </article>
                <article class="guide-step-card">
                    <span class="badge">Step 2C · Per-Room Gallery</span>
                    <h3>Upload Individual Room Photos</h3>
                    <p>Open <strong>Rooms &amp; occupancy</strong>, click <strong>Edit</strong> on any room, and upload room-specific photos showing the actual bed/double-deck, study table, window ventilation, and comfort room so students know exactly what they are reserving.</p>
                </article>
            </div>

            <div class="guide-tips-grid">
                <div class="guide-tip-box is-do">
                    <h3><?= icon('check') ?> Photo Best Practices</h3>
                    <ul>
                        <li>Shoot horizontally (landscape) during daytime with curtains open and lights on.</li>
                        <li>Include at least 3 photos: exterior landmark, room interior, and CR/kitchen.</li>
                        <li>Add room captions so students scanning the gallery lightbox understand every angle.</li>
                    </ul>
                </div>
                <div class="guide-tip-box is-avoid">
                    <h3><?= icon('info') ?> Common Upload Pitfalls to Avoid</h3>
                    <ul>
                        <li>Avoid uploading screenshots or HEIC files directly—convert iPhone HEIC shots to JPG/PNG under 5 MB.</li>
                        <li>Do not leave blurry dark shots as your Cover Photo; switch cover anytime with one click.</li>
                        <li>Avoid embedding phone numbers inside images—use the dedicated Contact &amp; Viewing fields instead.</li>
                    </ul>
                </div>
            </div>

            <div class="actions">
                <a class="button" href="<?= e(url($propertyEditUrl)) ?>"><?= icon('upload') ?> Upload Property Photos</a>
                <a class="button secondary" href="<?= e(url($roomUploadUrl)) ?>"><?= icon('camera') ?> Upload Room Photos</a>
            </div>
        </div>

        <!-- Stage 3: Rooms, Visits & Leases -->
        <div class="guide-module-panel" role="tabpanel" id="step-rooms" aria-labelledby="tab-rooms" hidden>
            <div class="guide-steps-cards">
                <article class="guide-step-card">
                    <span class="badge">Step 3A</span>
                    <h3>Configure Rooms &amp; Bed Slots</h3>
                    <p>In <strong>Rooms &amp; occupancy</strong>, add each room with its room number, type (Solo / Shared / Studio), floor, monthly rent per bed (₱), and maximum bed capacity. Dayon computes vacant slots live.</p>
                </article>
                <article class="guide-step-card">
                    <span class="badge">Step 3B</span>
                    <h3>Approve Visits &amp; Bed Holds</h3>
                    <p>When students submit an Ocular Visit or Bed Reservation request, review it under <strong>Visit &amp; bed requests</strong>. Approve or decline with one click—approved holds automatically protect open bed capacity.</p>
                </article>
                <article class="guide-step-card">
                    <span class="badge">Step 3C</span>
                    <h3>Activate Student Leases</h3>
                    <p>When a tenant moves in, create their active lease in <strong>Tenant leases</strong> with agreed monthly rent, advance rent, security deposit, and monthly billing due day. Occupied bed counts update instantly.</p>
                </article>
            </div>
            <div class="actions">
                <a class="button" href="<?= e(url('landlord/rooms.php')) ?>"><?= icon('bed') ?> Open Rooms &amp; Occupancy</a>
                <a class="button secondary" href="<?= e(url('landlord/reservations.php')) ?>"><?= icon('calendar') ?> Visit &amp; Bed Requests</a>
                <a class="button secondary" href="<?= e(url('landlord/leases.php')) ?>"><?= icon('users') ?> Tenant Leases</a>
            </div>
        </div>

        <!-- Stage 4: Billing, Receipts & Optional Permits -->
        <div class="guide-module-panel" role="tabpanel" id="step-billing" aria-labelledby="tab-billing" hidden>
            <div class="guide-steps-cards">
                <article class="guide-step-card">
                    <span class="badge">Step 4A</span>
                    <h3>Generate Bills &amp; Split Utilities</h3>
                    <p>In <strong>Billing &amp; utilities</strong>, pick a billing month to generate rent invoices for all active tenants. Use the <strong>Shared Utility Bill Splitter</strong> to divide ANTECO electricity or water sub-meter totals fairly per room.</p>
                </article>
                <article class="guide-step-card">
                    <span class="badge">Step 4B</span>
                    <h3>Verify Payment Proofs &amp; Issue Receipts</h3>
                    <p>Review GCash/Bank/Cash proofs submitted by students or record walk-in cash payments directly. Verifying a payment automatically generates an official printable receipt number for both landlord and tenant.</p>
                </article>
                <article class="guide-step-card">
                    <span class="badge">Step 4C · Optional Permits</span>
                    <h3>Earn Antique Trust Badges</h3>
                    <p>In <strong>Permits &amp; trust</strong>, optionally upload your Barangay Clearance, Mayor's/BPLO Permit, BFP Fire Safety Certificate (FSIC), or Sanitary Permit (JPG/PNG/WebP/PDF) to display Verified Badges on your listings.</p>
                </article>
            </div>
            <div class="actions">
                <a class="button" href="<?= e(url('landlord/billing.php')) ?>"><?= icon('wallet') ?> Open Billing &amp; Utilities</a>
                <a class="button secondary" href="<?= e(url('landlord/maintenance.php')) ?>"><?= icon('tool') ?> Maintenance &amp; Notices</a>
                <a class="button secondary" href="<?= e(url('landlord/verification.php')) ?>"><?= icon('shield') ?> Optional Antique Permits</a>
            </div>
        </div>
    </section>

    <section class="panel" style="margin-top: 24px;" aria-labelledby="workspace-map-heading">
        <div class="panel-head">
            <div>
                <h2 id="workspace-map-heading">Landlord Workspace Quick Reference</h2>
                <p class="muted">Jump directly to any landlord tool in your sidebar.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Workspace Section</th>
                        <th scope="col">What You Do Here</th>
                        <th scope="col">Accepted Uploads</th>
                        <th scope="col">Shortcut</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>Properties &amp; photos</strong></td>
                        <td>Create/edit boarding houses &amp; apartments, set rules, utilities, cover photo, and captions.</td>
                        <td>JPG, PNG, WebP (up to 12 / batch, 5 MB each)</td>
                        <td><a class="button small secondary" href="<?= e(url('landlord/properties.php')) ?>">Open</a></td>
                    </tr>
                    <tr>
                        <td><strong>Rooms &amp; occupancy</strong></td>
                        <td>Manage Solo/Shared/Studio rooms, monthly rent (₱), live bed slots, and per-room photo galleries.</td>
                        <td>JPG, PNG, WebP room galleries (5 MB each)</td>
                        <td><a class="button small secondary" href="<?= e(url('landlord/rooms.php')) ?>">Open</a></td>
                    </tr>
                    <tr>
                        <td><strong>Visit &amp; bed requests</strong></td>
                        <td>Approve or decline student ocular visits and bed reservation holds.</td>
                        <td>None required</td>
                        <td><a class="button small secondary" href="<?= e(url('landlord/reservations.php')) ?>">Open</a></td>
                    </tr>
                    <tr>
                        <td><strong>Tenant leases</strong></td>
                        <td>Activate student leases, track move-in dates, advance rent, deposits, and rent roll.</td>
                        <td>None required</td>
                        <td><a class="button small secondary" href="<?= e(url('landlord/leases.php')) ?>">Open</a></td>
                    </tr>
                    <tr>
                        <td><strong>Billing &amp; utilities</strong></td>
                        <td>Generate monthly rent bills, split electricity/water bills, record cash, and verify student proofs.</td>
                        <td>View student GCash/bank payment proofs</td>
                        <td><a class="button small secondary" href="<?= e(url('landlord/billing.php')) ?>">Open</a></td>
                    </tr>
                    <tr>
                        <td><strong>Maintenance &amp; notices</strong></td>
                        <td>Resolve tenant repair tickets and broadcast water/power/curfew advisories.</td>
                        <td>View tenant repair issue photos</td>
                        <td><a class="button small secondary" href="<?= e(url('landlord/maintenance.php')) ?>">Open</a></td>
                    </tr>
                    <tr>
                        <td><strong>Permits &amp; trust</strong></td>
                        <td>Optional: Submit Antique local permits for admin review and Verified Trust Badges.</td>
                        <td>JPG, PNG, WebP, or PDF (max 5 MB)</td>
                        <td><a class="button small secondary" href="<?= e(url('landlord/verification.php')) ?>">Open</a></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</div>
<?php require __DIR__ . '/../includes/portal_footer.php'; ?>
