<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$photos = [
    'listing-1.webp' => ['alt' => 'Two single beds beside a sunlit window', 'width' => 720, 'height' => 358],
    'listing-2.webp' => ['alt' => 'A row of apartments with landscaped entrances', 'width' => 720, 'height' => 358],
    'listing-3.webp' => ['alt' => 'A single room with a desk and a wood-paneled wall', 'width' => 720, 'height' => 358],
    'listing-4.webp' => ['alt' => 'A blue house with a covered porch', 'width' => 720, 'height' => 358],
    'listing-5.webp' => ['alt' => 'A twin room with blue curtains and a shared bedside table', 'width' => 720, 'height' => 358],
    'listing-6.webp' => ['alt' => 'A loft bed above a study desk next to a window', 'width' => 720, 'height' => 358],
    'san-jose-bedroom.webp' => ['alt' => 'A bedroom with a double bed and a chair by the window', 'width' => 720, 'height' => 358],
    'san-jose-building.webp' => ['alt' => 'A residence with a covered front entrance and plants', 'width' => 720, 'height' => 358],
    'san-jose-kitchen.webp' => ['alt' => 'A kitchen with a long dining table', 'width' => 720, 'height' => 358],
    'san-jose-lounge.webp' => ['alt' => 'A living room with a sofa, television, and large window', 'width' => 720, 'height' => 358],
    'san-jose-reading.webp' => ['alt' => 'A reading room with bookshelves and seats near a window', 'width' => 720, 'height' => 358],
    'san-jose-study.webp' => ['alt' => 'A student room with a bed and a desk beside the window', 'width' => 1200, 'height' => 800],
];

$guides = [
    'student' => [
        'label' => 'Students',
        'icon' => 'pin',
        'steps' => [
            [
                'label' => 'Choose a location',
                'title' => 'Find housing near your campus',
                'intro' => 'Choose a destination to see boarding houses, apartments, dormitories, and bedspaces sorted by distance.',
                'tasks' => [
                    'Pick a campus, choose a municipality and an optional barangay, or use your current location.',
                    'Filter by monthly budget, room type, and available beds. Open a listing for photos, rates, and house rules.',
                ],
                'action' => ['path' => 'index.php#location-picker', 'label' => 'Open the housing finder'],
                'public' => true,
                'photos' => ['san-jose-study.webp', 'san-jose-building.webp'],
            ],
            [
                'label' => 'Save and compare',
                'title' => 'Make a housing shortlist',
                'intro' => 'Use a student account to keep the places you want to revisit in one list.',
                'tasks' => [
                    'Select the bookmark icon on a listing to save it.',
                    'Open Saved housing to add personal notes. Select two to four listings to compare rates, utilities, and amenities.',
                ],
                'action' => ['path' => 'student/bookmarks.php', 'label' => 'Open saved housing'],
                'photos' => ['listing-1.webp', 'listing-6.webp'],
            ],
            [
                'label' => 'Request a room',
                'title' => 'Arrange a visit or request a bed hold',
                'intro' => 'Send a request to the landlord from a property page when you find a room that suits you.',
                'tasks' => [
                    'Choose a room, then select Schedule Visit or Request Bed Hold when available.',
                    'Enter your preferred date and submit the details. Check My requests for the landlord’s response.',
                ],
                'action' => ['path' => 'student/reservations.php', 'label' => 'Open my requests'],
                'photos' => ['listing-4.webp', 'listing-3.webp'],
            ],
            [
                'label' => 'Manage your stay',
                'title' => 'Keep track of rent and repairs',
                'intro' => 'Your student overview shows lease details and rent information once your landlord has activated your lease.',
                'tasks' => [
                    'Open Rent & receipts to submit payment proof and view receipts for verified payments.',
                    'Open Maintenance to report a repair or read property advisories.',
                ],
                'action' => ['path' => 'student/dashboard.php', 'label' => 'Open student overview'],
                'photos' => ['san-jose-kitchen.webp', 'san-jose-lounge.webp'],
            ],
        ],
    ],
    'landlord' => [
        'label' => 'Landlords',
        'icon' => 'building',
        'steps' => [
            [
                'label' => 'Set up an account',
                'title' => 'Create your landlord account',
                'intro' => 'Use a landlord account to list student housing in ' . DAYON_PROVINCE . ', upload room photo galleries, and manage tenant rent & bills.',
                'tasks' => [
                    'Choose Landlord or owner on the registration page and enter your name, email, and mobile number.',
                    'After signing in, open Upload & app guide or Properties & photos from your landlord sidebar.',
                ],
                'action' => ['path' => 'landlord/onboarding.php', 'label' => 'Open landlord upload guide'],
                'photos' => ['listing-2.webp', 'san-jose-building.webp'],
            ],
            [
                'label' => 'Upload property & photos',
                'title' => 'Post your property and upload photos',
                'intro' => 'Upload up to 12 JPG, PNG, or WebP photos per batch (5 MB max each) so students can inspect your rooms before visiting.',
                'tasks' => [
                    'Enter the property name, type, Antique municipality/barangay, curfew, utilities, and accepted payment methods.',
                    'Drag & drop exterior and shared-area photos, pick your Cover Photo, add captions, then open Rooms & occupancy to upload per-room photo galleries.',
                ],
                'action' => ['path' => 'landlord/properties.php?new=1#property-form', 'label' => 'Post a property & upload photos'],
                'photos' => ['listing-5.webp', 'san-jose-kitchen.webp'],
            ],
            [
                'label' => 'Add rooms & permits',
                'title' => 'Configure rooms, rates & optional permits',
                'intro' => 'Set Solo, Shared, or Studio room rates and live bed slots. Local Antique permits are optional and earn verified trust badges.',
                'tasks' => [
                    'In Rooms & occupancy, add monthly ₱ rent per bed, capacity, floor level, room amenities, and individual room photos.',
                    'Optional: submit Barangay Clearance, Mayor’s/BPLO Permit, BFP FSIC, or Sanitary Permit in Permits & trust.',
                ],
                'action' => ['path' => 'landlord/rooms.php', 'label' => 'Configure rooms & photos'],
                'photos' => ['san-jose-bedroom.webp', 'san-jose-reading.webp'],
            ],
            [
                'label' => 'Manage tenants & bills',
                'title' => 'Approve visits, leases, and monthly rent',
                'intro' => 'Once your listing is live, run daily boarding house operations from your landlord dashboard.',
                'tasks' => [
                    'Approve student ocular visits & bed holds in Visit & bed requests, then activate leases in Tenant leases.',
                    'Generate monthly invoices, split ANTECO/water bills with the Utility Splitter, and verify GCash/cash proofs in Billing & utilities.',
                ],
                'action' => ['path' => 'landlord/onboarding.php', 'label' => 'Open full landlord guide'],
                'photos' => ['san-jose-lounge.webp', 'listing-3.webp'],
            ],
        ],
    ],
];

$accountRole = $user['role_name'] ?? '';
$requestedRole = $_GET['role'] ?? $accountRole;
$guideRole = is_string($requestedRole) && isset($guides[$requestedRole])
    ? $requestedRole
    : ($accountRole === 'landlord' ? 'landlord' : 'student');
$guide = $guides[$guideRole];
$stepCount = count($guide['steps']);
$stepNumber = filter_var($_GET['step'] ?? 1, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => $stepCount],
]) ?: 1;
$step = $guide['steps'][$stepNumber - 1];
$stepHref = static fn (int $number): string => url('onboarding.php?role=' . $guideRole . '&step=' . $number . '#walkthrough-step');
$publicRegistrationPath = 'register.php?role=' . $guideRole;

$action = match (true) {
    !empty($step['public']) || $accountRole === $guideRole => $step['action'],
    !$user => ['path' => $publicRegistrationPath, 'label' => 'Create a ' . $guideRole . ' account'],
    default => null,
};
$finishAction = $action ?? ['path' => dashboard_path($accountRole), 'label' => 'Open my workspace'];

$pageTitle = 'Getting started';
$onboardingPage = true;
require __DIR__ . '/includes/header.php';
?>
<main id="main" class="container onboarding-main">
    <header class="onboarding-intro">
        <h1>Get started with Dayon</h1>
        <p>Find a place to stay near your campus or learn how to list and manage student housing in <?= e(DAYON_PROVINCE) ?>.</p>
    </header>

    <nav class="onboarding-tracks" aria-label="Choose a walkthrough">
        <?php foreach ($guides as $role => $track): ?>
            <a class="button secondary" href="<?= e(url('onboarding.php?role=' . $role)) ?>"<?= $guideRole === $role ? ' aria-current="page"' : '' ?>>
                <?= icon($track['icon']) ?> <?= e($track['label']) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="onboarding-layout">
        <nav class="onboarding-outline" aria-labelledby="onboarding-steps-title">
            <h2 id="onboarding-steps-title">Walkthrough steps</h2>
            <ol role="list">
                <?php foreach ($guide['steps'] as $index => $item): ?>
                    <?php $number = $index + 1; ?>
                    <li>
                        <a href="<?= e($stepHref($number)) ?>"<?= $number === $stepNumber ? ' aria-current="step"' : '' ?>>
                            <span class="onboarding-step-number" aria-hidden="true"><?= e($number) ?></span>
                            <span><?= e($item['label']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ol>
        </nav>

        <article class="onboarding-step" id="walkthrough-step" aria-labelledby="walkthrough-title" tabindex="-1">
            <div class="onboarding-copy">
                <p class="onboarding-position">Step <?= e($stepNumber) ?> of <?= e($stepCount) ?></p>
                <h2 id="walkthrough-title"><?= e($step['title']) ?></h2>
                <p class="onboarding-summary"><?= e($step['intro']) ?></p>
                <ul class="onboarding-tasks">
                    <?php foreach ($step['tasks'] as $task): ?>
                        <li><?= e($task) ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($action && $stepNumber < $stepCount): ?>
                    <a class="onboarding-shortcut" href="<?= e(url($action['path'])) ?>">
                        <?= e($action['label']) ?> <?= icon('arrow') ?>
                    </a>
                <?php endif; ?>
            </div>
            <nav class="onboarding-controls" aria-label="Walkthrough navigation">
                <?php if ($stepNumber > 1): ?>
                    <a class="button secondary" href="<?= e($stepHref($stepNumber - 1)) ?>" rel="prev"><?= icon('arrow-left') ?> Previous</a>
                <?php endif; ?>
                <?php if ($stepNumber < $stepCount): ?>
                    <a class="button onboarding-next" href="<?= e($stepHref($stepNumber + 1)) ?>" rel="next">Next step <?= icon('arrow') ?></a>
                <?php else: ?>
                    <a class="button onboarding-next" href="<?= e(url($finishAction['path'])) ?>"><?= e($finishAction['label']) ?> <?= icon('arrow') ?></a>
                <?php endif; ?>
            </nav>
            <div class="onboarding-gallery">
                <?php foreach ($step['photos'] as $position => $filename): ?>
                    <?php $photo = $photos[$filename]; ?>
                    <img class="onboarding-photo" src="<?= e(url('assets/images/' . $filename)) ?>" alt="<?= e($photo['alt']) ?>"
                         width="<?= e($photo['width']) ?>" height="<?= e($photo['height']) ?>"
                         decoding="async"<?= $position === 0 ? ' fetchpriority="high"' : ' loading="lazy"' ?>>
                <?php endforeach; ?>
            </div>
        </article>
    </div>
</main>
<?php require __DIR__ . '/includes/footer.php'; ?>
