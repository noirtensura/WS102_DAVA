<?php
declare(strict_types=1);

require_once __DIR__ . '/_support.php';

$landlordId = landlord_page();
$properties = rows(
    'SELECT p.*, b.barangay_name, m.municipality_name,
            (SELECT COUNT(*) FROM rooms r WHERE r.property_id = p.property_id) AS room_count,
            (SELECT COUNT(*) FROM property_images pi WHERE pi.property_id = p.property_id) AS photo_count,
            (SELECT image_path FROM property_images pi WHERE pi.property_id = p.property_id ORDER BY is_primary DESC, image_id LIMIT 1) AS cover_path
     FROM properties p JOIN barangays b ON b.barangay_id = p.barangay_id
     JOIN municipalities m ON m.municipality_id = b.municipality_id
     WHERE p.landlord_id = ? ORDER BY p.updated_at DESC, p.property_name',
    [$landlordId]
);
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$propertyCount = count($properties);
if ($propertyCount === 1 && !$editId) {
    $editId = (int) $properties[0]['property_id'];
}
$editing = $editId ? row('SELECT p.*, b.municipality_id FROM properties p JOIN barangays b ON b.barangay_id = p.barangay_id WHERE p.property_id = ? AND p.landlord_id = ?', [$editId, $landlordId]) : null;
$singleProperty = $propertyCount === 1 ? $properties[0] : null;
$singleRooms = $singleProperty ? rows(
    'SELECT v.*, (SELECT COUNT(*) FROM room_images ri WHERE ri.room_id = v.room_id) AS photo_count
     FROM vw_room_vacancy v WHERE v.property_id = ? ORDER BY v.floor_number, v.room_number',
    [(int) $singleProperty['property_id']]
) : [];
$singleActiveRooms = array_filter($singleRooms, static fn (array $r): bool => (bool) $r['is_active']);
$singleCapacity = (int) array_sum(array_column($singleActiveRooms, 'max_capacity'));
$singleAvailable = (int) array_sum(array_column($singleActiveRooms, 'available_beds'));

// New accounts (0 properties) immediately see the All-in-One Setup Form; existing accounts edit their property location only
$showForm = !$properties || $editing !== null;

if ($showForm) {
    $locationParams = [DAYON_PROVINCE, $editing['municipality_id'] ?? 0, DAYON_MUNICIPALITY];
    $supportedPlace = 'm.province_name = ? OR m.municipality_id = ?';
    $municipalities = rows('SELECT m.* FROM municipalities m WHERE ' . $supportedPlace . ' ORDER BY (m.municipality_name = ?) DESC, m.municipality_name', $locationParams);
    $barangays = rows('SELECT b.*, m.municipality_name FROM barangays b JOIN municipalities m USING (municipality_id)
        WHERE ' . $supportedPlace . ' ORDER BY (m.municipality_name = ?) DESC, m.municipality_name, b.barangay_name', $locationParams);
    $municipalityId = $editing['municipality_id'] ?? ($municipalities[0]['municipality_id'] ?? null);
    $amenities = $editing
        ? rows("SELECT * FROM amenities WHERE scope = 'property' OR amenity_id IN (SELECT amenity_id FROM property_amenities WHERE property_id = ?) ORDER BY amenity_name", [$editId])
        : rows("SELECT * FROM amenities WHERE scope = 'property' ORDER BY amenity_name");
    $selected = $editing ? array_column(rows('SELECT amenity_id FROM property_amenities WHERE property_id = ?', [$editId]), 'amenity_id') : [];
    $photos = $editing ? rows('SELECT * FROM property_images WHERE property_id = ? ORDER BY is_primary DESC, image_id', [$editId]) : [];
    $selectedPayments = $editing && !empty($editing['payment_methods'])
        ? array_map('trim', explode(',', (string) $editing['payment_methods']))
        : [];
    $customDetails = $editing ? parse_custom_details($editing['custom_details'] ?? null) : [];
    $feedback = null;
    if ($editing && in_array($editing['approval_status'], ['rejected', 'revision_requested'], true)) {
        $feedback = scalar("SELECT details FROM audit_logs WHERE target_table = 'properties' AND target_id = ? AND action_type = ? ORDER BY log_id DESC LIMIT 1", [$editId, 'property_' . $editing['approval_status']]);
    }
}

$pageTitle = $propertyCount <= 1 ? 'My Property & Rooms' : 'Properties & Photos';
$pageDescription = $propertyCount === 0
    ? 'Set up your single boarding house or apartment location in Antique, configure your rooms & vacancies, and list necessities.'
    : 'Manage your single property location, room vacancies, photos, and living necessities.';
$pageScripts = ['landlord/properties.js'];
$pageActions = static function () use ($propertyCount, $editing, $singleProperty): void {
    if ($propertyCount === 1 && $singleProperty): ?>
        <a href="<?= e(url('landlord/rooms.php?property_id=' . (int) $singleProperty['property_id'])) ?>" class="button"><?= icon('bed') ?> Manage Room Vacancies</a>
        <a href="<?= e(url('property.php?id=' . (int) $singleProperty['property_id'])) ?>" class="button secondary">Preview Public View <?= icon('external') ?></a>
    <?php elseif ($editing): ?>
        <a href="<?= e(url('landlord/rooms.php?property_id=' . (int) $editing['property_id'])) ?>" class="button"><?= icon('bed') ?> Manage Rooms</a>
    <?php endif;
};
require __DIR__ . '/../includes/portal_header.php';
?>

<?php if ($singleProperty): ?>
<section class="panel" aria-labelledby="single-property-heading">
    <div class="single-property-summary">
        <div class="single-property-media">
            <?php if (!empty($singleProperty['cover_path'])): ?>
                <img src="<?= e(media_url($singleProperty['cover_path'])) ?>" alt="<?= e($singleProperty['property_name']) ?>">
            <?php else: ?>
                <div class="image-placeholder" aria-hidden="true"><?= icon('building') ?></div>
            <?php endif; ?>
        </div>
        <div class="single-property-info">
            <div class="panel-head">
                <div>
                    <h2 id="single-property-heading"><?= e($singleProperty['property_name']) ?></h2>
                    <p class="muted">
                        <?= e(($singleProperty['street_address'] ? $singleProperty['street_address'] . ', ' : '') . $singleProperty['barangay_name'] . ', ' . $singleProperty['municipality_name'] . ', ' . DAYON_PROVINCE) ?>
                        <?php if (!empty($singleProperty['nearest_school'])): ?> · Near <?= e($singleProperty['nearest_school']) ?><?php endif; ?>
                    </p>
                </div>
                <?= landlord_badge($singleProperty['approval_status']) ?>
            </div>
            <div class="single-property-badges">
                <span class="badge"><?= e(property_type_label($singleProperty['property_type'] ?? 'boarding_house')) ?></span>
                <span class="badge num-tabular"><?= count($singleRooms) ?> <?= count($singleRooms) === 1 ? 'Room' : 'Rooms' ?></span>
                <span class="badge <?= $singleAvailable > 0 ? 'verified' : 'full' ?> num-tabular"><?= $singleAvailable ?> / <?= $singleCapacity ?> Vacant Beds</span>
                <span class="badge num-tabular"><?= (int) $singleProperty['photo_count'] ?> Photos</span>
            </div>
        </div>
    </div>

    <div class="panel-head" style="margin-top: 20px;">
        <div>
            <h3>Your Room Vacancies</h3>
            <p class="muted">Only rooms and available beds belonging to <?= e($singleProperty['property_name']) ?> appear here.</p>
        </div>
        <a class="button small" href="<?= e(url('landlord/rooms.php?property_id=' . (int) $singleProperty['property_id'] . '&new=1#room-form')) ?>"><?= icon('plus') ?> Add Room Vacancy</a>
    </div>

    <?php if (!$singleRooms): ?>
        <p class="empty-state">No rooms configured yet. <a href="<?= e(url('landlord/rooms.php?property_id=' . (int) $singleProperty['property_id'] . '&new=1#room-form')) ?>">Add your first room</a> so students can see rates and vacancies.</p>
    <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Room</th><th>Type</th><th>Can Accommodate</th><th>Vacancy</th><th>Monthly Rate</th><th>Photos</th><th>Manage</th></tr></thead>
            <tbody><?php foreach ($singleRooms as $room):
                $roomAvail = (int) $room['available_beds'];
                $roomCap = (int) $room['max_capacity'];
            ?>
                <tr>
                    <td><strong>Room <?= e($room['room_number']) ?></strong><br><small class="muted">Floor <?= (int) $room['floor_number'] ?></small></td>
                    <td><?= e(ucfirst((string) $room['room_type'])) ?></td>
                    <td class="num-tabular"><?= $roomCap ?> <?= $roomCap === 1 ? 'person' : 'persons' ?></td>
                    <td>
                        <?php if (!$room['is_active']): ?>
                            <span class="badge">Inactive</span>
                        <?php elseif ($roomAvail > 0): ?>
                            <span class="badge available num-tabular"><?= $roomAvail ?> open / <?= $roomCap ?></span>
                        <?php else: ?>
                            <span class="badge full num-tabular">Full (0 open)</span>
                        <?php endif; ?>
                    </td>
                    <td class="num-tabular"><?= e(money($room['monthly_rate_per_bed'])) ?> / mo</td>
                    <td class="num-tabular"><?= (int) $room['photo_count'] ?></td>
                    <td><a class="button small secondary" href="<?= e(url('landlord/rooms.php?property_id=' . (int) $singleProperty['property_id'] . '&edit=' . (int) $room['room_id'] . '#room-form')) ?>">Edit / Photos</a></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php elseif ($propertyCount > 1): ?>
<section class="panel">
    <div class="section-head">
        <h2>Your Listings (<?= $propertyCount ?>)</h2>
        <span class="muted">Select any property to edit details, upload more photos, or manage room vacancies.</span>
    </div>
    <div class="table-wrap"><table>
        <thead><tr><th>Property</th><th>Type</th><th>Location</th><th>Photos</th><th>Rooms</th><th>Status</th><th>Manage</th></tr></thead>
        <tbody><?php foreach ($properties as $property): ?>
            <tr>
                <td>
                    <div class="table-property-cell">
                        <?php if (!empty($property['cover_path'])): ?>
                            <img src="<?= e(media_url($property['cover_path'])) ?>" alt="" class="table-thumb" loading="lazy">
                        <?php endif; ?>
                        <strong><?= e($property['property_name']) ?></strong>
                    </div>
                </td>
                <td><?= e(property_type_label($property['property_type'] ?? 'boarding_house')) ?></td>
                <td><?= e($property['barangay_name']) ?>, <?= e($property['municipality_name']) ?></td>
                <td><?= (int) $property['photo_count'] ?></td>
                <td><?= (int) $property['room_count'] ?></td>
                <td><?= landlord_badge($property['approval_status']) ?></td>
                <td><div class="actions">
                    <a class="button small secondary" href="<?= e(url('landlord/properties.php?edit=' . $property['property_id'] . '#property-form')) ?>">Edit</a>
                    <a class="button small secondary" href="<?= e(url('landlord/rooms.php?property_id=' . $property['property_id'])) ?>">Rooms</a>
                    <a class="button small secondary" href="<?= e(url('property.php?id=' . $property['property_id'])) ?>">Preview</a>
                </div></td>
            </tr>
        <?php endforeach; ?></tbody>
    </table></div>
</section>
<?php endif; ?>

<?php if ($showForm): ?>
<section class="panel property-editor-panel" id="property-form">
    <div class="panel-head">
        <div>
            <h2><?= $editing ? 'Edit ' . e($editing['property_name']) : 'Set Up Your Single Property Location & Rooms' ?></h2>
            <p class="muted"><?= $editing
                ? 'Update your property location, photos, utilities, or living necessities. Only filled fields are shown to students.'
                : "Each landlord account manages one property location (e.g. Rodriguez St., Barangay 8, San Jose de Buenavista near St. Anthony's College). Configure all your rooms, capacities, and necessities below." ?></p>
        </div>
        <?php if ($editing): ?>
            <a class="button small secondary" href="<?= e(url('property.php?id=' . $editId)) ?>">Preview Public View <?= icon('external') ?></a>
        <?php endif; ?>
    </div>

    <?php if ($feedback): ?>
        <div class="flash flash-error" role="status"><strong>Reviewer feedback:</strong> <?= e($feedback) ?></div>
    <?php endif; ?>

    <form class="property-editor-form" method="post" enctype="multipart/form-data" action="<?= e(url('actions/property_save.php')) ?>" data-location-form data-barangay-url="<?= e(url('api/get_barangays.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="operation" value="save">
        <input type="hidden" name="property_id" value="<?= e($editId && $editing ? $editId : '') ?>">

        <!-- 1. Single Property Location & Essentials -->
        <div class="editor-section">
            <div class="editor-section-head">
                <h3>1. Property Identity &amp; Exact Location</h3>
                <span class="badge active">One location per account</span>
            </div>
            <div class="form-grid">
                <label class="form-field">Property / Apartment name
                    <input name="property_name" required maxlength="150" placeholder="e.g. Rodriguez St. Student Apartments" value="<?= e($editing['property_name'] ?? '') ?>">
                </label>
                <label class="form-field">Property type
                    <select name="property_type" required>
                        <?php foreach (PROPERTY_TYPES as $typeKey => $typeLabel): ?>
                            <option value="<?= e($typeKey) ?>"<?= ($editing['property_type'] ?? 'boarding_house') === $typeKey ? ' selected' : '' ?>><?= e($typeLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-field">Municipality (Antique)
                    <select data-municipality>
                        <option value="">Choose a municipality</option>
                        <?php foreach ($municipalities as $place): ?>
                            <option value="<?= e($place['municipality_id']) ?>" data-lat="<?= e($place['latitude'] ?? '') ?>" data-lng="<?= e($place['longitude'] ?? '') ?>" <?= $municipalityId == $place['municipality_id'] ? 'selected' : '' ?>><?= e($place['municipality_name']) ?>, <?= e($place['province_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-field">Barangay
                    <select name="barangay_id" data-barangay required>
                        <option value="">Choose a barangay</option>
                        <?php foreach ($barangays as $place): ?>
                            <option value="<?= e($place['barangay_id']) ?>" data-municipality="<?= e($place['municipality_id']) ?>" data-lat="<?= e($place['latitude'] ?? '') ?>" data-lng="<?= e($place['longitude'] ?? '') ?>" <?= ($editing['barangay_id'] ?? null) == $place['barangay_id'] ? 'selected' : '' ?>><?= e($place['barangay_name']) ?> · <?= e($place['municipality_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-field">Street address / Sitio
                    <input name="street_address" maxlength="255" placeholder="e.g. Rodriguez St." value="<?= e($editing['street_address'] ?? '') ?>">
                </label>
                <label class="form-field">Nearest school / landmark area
                    <input name="nearest_school" maxlength="150" list="antique-schools" placeholder="e.g. St. Anthony's College (San Jose)" value="<?= e($editing['nearest_school'] ?? '') ?>">
                    <datalist id="antique-schools">
                        <?php foreach (ANTIQUE_SCHOOL_PRESETS as $school): ?><option value="<?= e($school) ?>"><?php endforeach; ?>
                    </datalist>
                </label>
            </div>

            <?php
            $hasInitialPin = !empty($editing['latitude']) && !empty($editing['longitude']);
            $initialPinLat = $hasInitialPin ? number_format((float) $editing['latitude'], 6, '.', '') : '';
            $initialPinLng = $hasInitialPin ? number_format((float) $editing['longitude'], 6, '.', '') : '';
            $initialExternalUrl = $hasInitialPin
                ? google_maps_place_url((float) $editing['latitude'], (float) $editing['longitude'])
                : google_maps_place_url(10.7453, 121.9410);
            ?>
            <div class="property-map-picker" data-map-picker data-default-lat="10.745300" data-default-lng="121.941000">
                <div class="map-picker-head">
                    <div>
                        <h4><?= icon('pin') ?> Pinpoint Exact Location on Google Maps</h4>
                        <p class="muted">Click anywhere on the map or drag the red pin to mark your exact building entrance or roof. Switch to Satellite view to see roofs and streets clearly.</p>
                    </div>
                    <span class="badge <?= $hasInitialPin ? 'verified' : '' ?> num-tabular" data-pin-status>
                        <?= $hasInitialPin ? ('Pinned: ' . e($initialPinLat) . ', ' . e($initialPinLng)) : 'Click map to drop pin' ?>
                    </span>
                </div>

                <div class="map-picker-toolbar">
                    <div class="map-layer-switch" role="group" aria-label="Google Map view layer">
                        <button type="button" class="button small secondary is-active" data-picker-layer="m" aria-pressed="true"><?= icon('map') ?> Roadmap</button>
                        <button type="button" class="button small secondary" data-picker-layer="y" aria-pressed="false"><?= icon('layers') ?> Satellite</button>
                    </div>
                    <div class="map-picker-actions">
                        <button type="button" class="button small secondary" data-picker-gps><?= icon('pin') ?> Use My GPS</button>
                        <button type="button" class="button small secondary" data-picker-jump-area>Center on Selected Area</button>
                        <button type="button" class="button small secondary" data-picker-clear<?= $hasInitialPin ? '' : ' hidden' ?>>Clear Pin</button>
                        <a class="button small secondary" href="<?= e($initialExternalUrl) ?>" target="_blank" rel="noopener" data-picker-external>Open in Google Maps <?= icon('external') ?></a>
                    </div>
                </div>

                <div class="map-picker-quickbar">
                    <label class="form-field map-picker-search-field">
                        <span class="visually-hidden">Paste Google Maps link, coordinates, or Antique place</span>
                        <input type="text" data-picker-paste placeholder="Paste Google Maps link, coordinates (e.g. 10.7453, 121.9410), or type a town / campus...">
                    </label>
                    <button type="button" class="button small secondary" data-picker-parse><?= icon('search') ?> Locate on Map</button>
                </div>
                <p class="map-picker-feedback muted" data-picker-feedback role="status" hidden></p>

                <div class="map-picker-stage" data-picker-stage tabindex="0" role="application" aria-label="Interactive Google Map for pinpointing your property. Click or tap to place your exact pin, drag to pan, scroll or press plus and minus to zoom, and use arrow keys to nudge the pin.">
                    <div class="map-picker-tiles" data-picker-tiles aria-hidden="true"></div>
                    <div class="map-picker-pin" data-picker-pin<?= $hasInitialPin ? '' : ' hidden' ?> aria-label="Property location pin — drag to move">
                        <svg viewBox="0 0 32 46" width="32" height="46" aria-hidden="true">
                            <ellipse cx="16" cy="43" rx="6" ry="2.2" fill="rgba(17,24,21,0.28)"/>
                            <path d="M16 1C8.268 1 2 7.268 2 15c0 10.2 12.2 24.4 13.1 25.4a1.2 1.2 0 0 0 1.8 0C17.8 39.4 30 25.2 30 15 30 7.268 23.732 1 16 1Z" fill="#dc2626" stroke="#ffffff" stroke-width="2"/>
                            <circle cx="16" cy="15" r="5" fill="#ffffff"/>
                        </svg>
                    </div>
                    <div class="map-picker-zoom" role="group" aria-label="Map zoom controls">
                        <button type="button" class="map-zoom-btn" data-picker-zoom="in" aria-label="Zoom in" title="Zoom in">+</button>
                        <span class="map-zoom-level num-tabular" data-picker-zoom-label>16x</span>
                        <button type="button" class="map-zoom-btn" data-picker-zoom="out" aria-label="Zoom out" title="Zoom out">−</button>
                    </div>
                    <div class="map-picker-hint" aria-hidden="true">Click map to pinpoint · Drag to pan</div>
                </div>

                <div class="form-grid map-picker-coords">
                    <label class="form-field">Pinned Latitude
                        <input name="latitude" type="number" step="0.0000001" min="-90" max="90" placeholder="e.g. 10.745300" value="<?= e($editing['latitude'] ?? '') ?>" data-picker-lat>
                    </label>
                    <label class="form-field">Pinned Longitude
                        <input name="longitude" type="number" step="0.0000001" min="-180" max="180" placeholder="e.g. 121.941000" value="<?= e($editing['longitude'] ?? '') ?>" data-picker-lng>
                    </label>
                </div>
            </div>
        </div>

        <!-- 2. Photos (Multi-Upload!) -->
        <div class="editor-section">
            <div class="editor-section-head">
                <h3>2. Property Photos</h3>
                <span class="badge">Optional · Multiple pictures supported</span>
            </div>
            <div class="upload-dropzone" data-multi-dropzone>
                <input id="property-photos-input" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple data-multi-photo-input>
                <label for="property-photos-input" class="dropzone-label">
                    <?= icon('upload') ?>
                    <strong><?= $editing ? 'Upload additional photos' : 'Select or drop property photos' ?></strong>
                    <span>Choose up to 12 JPG, PNG, or WebP photos (max 5 MB each). First photo becomes cover if none exists.</span>
                </label>
                <div class="photo-preview-grid" data-multi-photo-preview hidden></div>
            </div>
        </div>

        <?php if (!$editing): ?>
        <!-- 3. All-in-One Multi-Room Builder (New Landlord Account) -->
        <details class="editor-section editor-disclosure" open>
            <summary>
                <span><strong>3. Rooms, Types, Capacity &amp; Monthly Rates</strong> <span class="badge active">Configure all rooms</span></span>
                <small class="muted">Specify how many rooms you have, each room's type, how many tenants it can accommodate, and its monthly ₱ rate.</small>
            </summary>
            <div class="rooms-builder" data-rooms-builder>
                <div class="rooms-builder-toolbar">
                    <label class="form-field room-count-field">How many rooms do you have?
                        <input type="number" min="1" max="30" value="1" data-room-count-input>
                    </label>
                    <button type="button" class="button secondary" data-generate-rooms>Generate Room Rows</button>
                    <button type="button" class="button small secondary" data-add-room-row><?= icon('plus') ?> Add Room</button>
                </div>

                <div class="room-builder-list" data-room-rows>
                    <div class="room-builder-row" data-room-row>
                        <div class="room-builder-row-head">
                            <strong data-room-row-title>Room #1</strong>
                            <button type="button" class="button small secondary icon-only" data-remove-room-row aria-label="Remove room row"><?= icon('trash') ?></button>
                        </div>
                        <div class="room-builder-fields">
                            <label class="form-field">Room / Unit name
                                <input type="text" name="rooms_number[]" maxlength="30" value="Room 101" placeholder="e.g. Room 101, Unit A">
                            </label>
                            <label class="form-field">Room type
                                <select name="rooms_type[]">
                                    <option value="solo">Solo Room</option>
                                    <option value="shared" selected>Shared Room</option>
                                    <option value="studio">Studio / Apartment Unit</option>
                                </select>
                            </label>
                            <label class="form-field">Can accommodate (persons / beds)
                                <input type="number" name="rooms_capacity[]" min="1" max="255" value="2" placeholder="e.g. 2">
                            </label>
                            <label class="form-field">Monthly rent per bed / unit (₱)
                                <input type="number" name="rooms_rate[]" min="0.01" step="0.01" max="99999999.99" placeholder="e.g. 2500">
                            </label>
                            <label class="form-field">Floor
                                <input type="number" name="rooms_floor[]" min="1" max="50" value="1">
                            </label>
                            <label class="form-field span-2">Room notes / inclusions (optional)
                                <input type="text" name="rooms_description[]" maxlength="500" placeholder="e.g. Own CR, study desk, electric fan, good ventilation">
                            </label>
                        </div>
                    </div>
                </div>

                <div class="upload-dropzone" data-multi-dropzone style="margin-top: 12px;">
                    <input id="initial-room-photos-input" type="file" name="initial_room_photos[]" accept="image/jpeg,image/png,image/webp" multiple data-multi-photo-input>
                    <label for="initial-room-photos-input" class="dropzone-label">
                        <?= icon('image') ?>
                        <strong>Add photos of Room #1 (optional)</strong>
                        <span>Upload up to 8 JPG, PNG, or WebP pictures now—you can add individual photos for every room afterward under Room Vacancies.</span>
                    </label>
                    <div class="photo-preview-grid" data-multi-photo-preview hidden></div>
                </div>
            </div>
        </details>
        <?php endif; ?>

        <!-- 4. Distance & Landmarks -->
        <details class="editor-section editor-disclosure"<?= $editing && (!empty($editing['distance_to_campus_m']) || !empty($editing['nearest_landmark'])) ? ' open' : '' ?>>
            <summary>
                <span><strong><?= $editing ? '3' : '4' ?>. Campus Distance &amp; Nearby Landmarks</strong> <span class="badge">Optional</span></span>
                <small class="muted">Helps students estimate walking distance and recognize nearby landmarks.</small>
            </summary>
            <div class="form-grid">
                <label class="form-field">Distance to campus (meters) <input type="number" name="distance_to_campus_m" min="0" max="1000000" placeholder="e.g. 350 (leave blank if unsure)" value="<?= e($editing['distance_to_campus_m'] ?? '') ?>"></label>
                <label class="form-field">Nearby landmarks <input name="nearest_landmark" maxlength="255" placeholder="e.g. Walking distance to St. Anthony's College, beside Rodriguez St." value="<?= e($editing['nearest_landmark'] ?? '') ?>"></label>
            </div>
        </details>

        <!-- 5. Utilities, Terms & Living Policies -->
        <details class="editor-section editor-disclosure" open>
            <summary>
                <span><strong><?= $editing ? '4' : '5' ?>. Utilities, Terms &amp; Living Necessities</strong> <span class="badge">Optional · Only filled items display</span></span>
                <small class="muted">Water, electricity, Wi-Fi, deposit terms, curfew, cooking, visitors &amp; pets.</small>
            </summary>
            <div class="form-grid">
                <label class="form-field">Water billing
                    <select name="water_billing">
                        <option value="">Leave unspecified</option>
                        <?php foreach (WATER_BILLING_LABELS as $k => $v): ?>
                            <option value="<?= e($k) ?>"<?= ($editing['water_billing'] ?? '') === $k ? ' selected' : '' ?>><?= e($v) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-field">Water details / rate <input name="water_notes" maxlength="150" placeholder="e.g. ₱150/head, 24/7 overhead tank" value="<?= e($editing['water_notes'] ?? '') ?>"></label>

                <label class="form-field">Electricity billing
                    <select name="electricity_billing">
                        <option value="">Leave unspecified</option>
                        <?php foreach (ELECTRICITY_BILLING_LABELS as $k => $v): ?>
                            <option value="<?= e($k) ?>"<?= ($editing['electricity_billing'] ?? '') === $k ? ' selected' : '' ?>><?= e($v) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-field">Electricity details / rate <input name="electricity_notes" maxlength="150" placeholder="e.g. ANTECO sub-meter ₱16/kWh" value="<?= e($editing['electricity_notes'] ?? '') ?>"></label>

                <label class="form-field">Wi-Fi / Internet
                    <select name="wifi_policy">
                        <option value="">Leave unspecified</option>
                        <?php foreach (WIFI_POLICY_LABELS as $k => $v): ?>
                            <option value="<?= e($k) ?>"<?= ($editing['wifi_policy'] ?? '') === $k ? ' selected' : '' ?>><?= e($v) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-field">Wi-Fi details <input name="wifi_notes" maxlength="150" placeholder="e.g. PLDT Fiber 200 Mbps, ₱150/mo optional" value="<?= e($editing['wifi_notes'] ?? '') ?>"></label>

                <label class="form-field">Furnishing status
                    <select name="furnishing_status">
                        <option value="">Leave unspecified</option>
                        <?php foreach (FURNISHING_LABELS as $k => $v): ?>
                            <option value="<?= e($k) ?>"<?= ($editing['furnishing_status'] ?? '') === $k ? ' selected' : '' ?>><?= e($v) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="form-field">Gender policy
                    <select name="gender_policy">
                        <option value="">Leave unspecified</option>
                        <?php foreach (['all' => 'All genders', 'female_only' => 'Female only', 'male_only' => 'Male only'] as $policy => $label): ?>
                            <option value="<?= e($policy) ?>"<?= ($editing['gender_policy'] ?? '') === $policy ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="form-field">Advance &amp; deposit terms <input name="deposit_terms" maxlength="200" placeholder="e.g. 1 month advance, 1 month deposit (or No deposit)" value="<?= e($editing['deposit_terms'] ?? '') ?>"></label>
                <label class="form-field">Minimum stay <input name="minimum_stay" maxlength="100" placeholder="e.g. Month-to-month, 1 semester (5 months)" value="<?= e($editing['minimum_stay'] ?? '') ?>"></label>

                <label class="form-field">Curfew time <input type="time" name="curfew_time" value="<?= e(substr($editing['curfew_time'] ?? '', 0, 5)) ?>"></label>
                <div class="form-field checkbox-align">
                    <span>24/7 Access</span>
                    <label class="check-label"><input type="checkbox" name="no_curfew" value="1"<?= !empty($editing['no_curfew']) ? ' checked' : '' ?>> No curfew (24/7 tenant gate access)</label>
                </div>

                <label class="form-field">Cooking policy <input name="cooking_policy" maxlength="200" placeholder="e.g. Shared kitchen with stove, rice cooker allowed" value="<?= e($editing['cooking_policy'] ?? '') ?>"></label>
                <label class="form-field">Visitor policy <input name="visitor_policy" maxlength="200" placeholder="e.g. Daytime visitors until 8 PM, no overnight" value="<?= e($editing['visitor_policy'] ?? '') ?>"></label>
                <label class="form-field">Pet policy <input name="pet_policy" maxlength="150" placeholder="e.g. No pets, or Small indoor pets allowed" value="<?= e($editing['pet_policy'] ?? '') ?>"></label>
                <fieldset class="payment-methods-field">
                    <legend>Accepted payment methods</legend>
                    <div class="actions">
                        <?php foreach (PAYMENT_METHOD_OPTIONS as $method): ?>
                            <label class="check-label"><input type="checkbox" name="payment_methods[]" value="<?= e($method) ?>"<?= in_array($method, $selectedPayments, true) ? ' checked' : '' ?>> <?= e($method) ?></label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
            </div>
        </details>

        <!-- 6. Description, Amenities, Rules & Custom Necessities -->
        <details class="editor-section editor-disclosure" open>
            <summary>
                <span><strong><?= $editing ? '5' : '6' ?>. Description, Amenities, House Rules &amp; Custom Info</strong> <span class="badge">Optional</span></span>
                <small class="muted">Check available facilities and add any custom necessities unique to your house.</small>
            </summary>
            <div class="form-grid">
                <label class="form-field span-2">Description (optional)
                    <textarea name="description" maxlength="5000" rows="3" placeholder="Tell students what makes your boarding house or apartment comfortable..."><?= e($editing['description'] ?? '') ?></textarea>
                </label>
                <fieldset class="span-2 amenity-picker" data-custom-amenities>
                    <legend>Available Amenities &amp; Necessities</legend>
                    <div class="amenity-pill-grid" data-amenity-grid>
                        <?php foreach ($amenities as $amenity): ?>
                            <label class="amenity-pill-option">
                                <input name="amenities[]" type="checkbox" value="<?= e($amenity['amenity_id']) ?>" <?= in_array($amenity['amenity_id'], $selected) ? 'checked' : '' ?>>
                                <span><?= e($amenity['amenity_name']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="custom-amenity-adder">
                        <label class="form-field custom-amenity-input-wrap">
                            <span class="visually-hidden">Add a custom property amenity</span>
                            <input type="text" name="custom_amenity_pending" maxlength="80" data-custom-amenity-input placeholder="Add your own amenity (e.g. Rooftop Drying Area, Water Heater, Biometric Gate)...">
                        </label>
                        <button type="button" class="button small secondary" data-add-custom-amenity><?= icon('plus') ?> Add Amenity</button>
                    </div>
                    <p class="muted custom-amenity-hint" data-custom-amenity-feedback>Type custom amenities and press Enter or click Add Amenity (comma-separated supported).</p>
                </fieldset>
                <label class="form-field span-2">House rules (optional)
                    <textarea name="house_rules" maxlength="5000" rows="3" placeholder="Quiet hours, shared cleaning rotation, appliance rules..."><?= e($editing['house_rules'] ?? '') ?></textarea>
                </label>

                <div class="span-2 custom-details-editor" data-custom-details>
                    <div class="section-head">
                        <div>
                            <strong>Custom Necessities / Extra Details (Optional)</strong>
                            <p class="muted">Add any extra info students ask about (e.g. Flood Status, Tricycle Fare, Mattress Included, Appliance Fee).</p>
                        </div>
                        <button type="button" class="button small secondary" data-add-custom-row><?= icon('plus') ?> Add info row</button>
                    </div>
                    <div class="custom-rows" data-custom-rows>
                        <?php if (!$customDetails): ?>
                            <div class="custom-detail-row" data-custom-row>
                                <input type="text" name="custom_label[]" maxlength="80" aria-label="Custom detail label" placeholder="Label (e.g. Flood Status)">
                                <input type="text" name="custom_value[]" maxlength="240" aria-label="Custom detail value" placeholder="Detail (e.g. Elevated, flood-free lot)">
                                <button type="button" class="button small secondary icon-only" data-remove-custom-row aria-label="Remove row"><?= icon('trash') ?></button>
                            </div>
                        <?php else: ?>
                            <?php foreach ($customDetails as $detail): ?>
                                <div class="custom-detail-row" data-custom-row>
                                    <input type="text" name="custom_label[]" maxlength="80" aria-label="Custom detail label" placeholder="Label" value="<?= e($detail['label']) ?>">
                                    <input type="text" name="custom_value[]" maxlength="240" aria-label="Custom detail value" placeholder="Detail" value="<?= e($detail['value']) ?>">
                                    <button type="button" class="button small secondary icon-only" data-remove-custom-row aria-label="Remove row"><?= icon('trash') ?></button>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </details>

        <!-- 7. Contact & Viewing Details -->
        <details class="editor-section editor-disclosure"<?= $editing && (!empty($editing['contact_phone']) || !empty($editing['contact_person']) || !empty($editing['contact_social'])) ? ' open' : '' ?>>
            <summary>
                <span><strong><?= $editing ? '6' : '7' ?>. Public Contact &amp; Viewing Schedule</strong> <span class="badge">Optional</span></span>
                <small class="muted">Only the contact info you enter here will be displayed on your public listing.</small>
            </summary>
            <div class="form-grid">
                <label class="form-field">Contact person / Caretaker name <input name="contact_person" maxlength="120" placeholder="e.g. Mila Santos (Owner) or Ate Rose (Caretaker)" value="<?= e($editing['contact_person'] ?? '') ?>"></label>
                <label class="form-field">Public contact number <input type="tel" name="contact_phone" maxlength="30" placeholder="e.g. 0917 123 4567" value="<?= e($editing['contact_phone'] ?? '') ?>"></label>
                <label class="form-field">Facebook / Messenger page or link <input name="contact_social" maxlength="200" placeholder="e.g. fb.com/balaysanjose or Messenger name" value="<?= e($editing['contact_social'] ?? '') ?>"></label>
                <label class="form-field">Viewing / Ocular hours <input name="viewing_hours" maxlength="150" placeholder="e.g. Mon–Sat, 8:00 AM – 6:00 PM" value="<?= e($editing['viewing_hours'] ?? '') ?>"></label>
            </div>
        </details>

        <div class="editor-submit-bar">
            <p class="muted"><?= $editing && $editing['approval_status'] === 'approved' ? 'Updates to your published listing save immediately.' : 'New listings are sent to an administrator for quick approval.' ?></p>
            <div class="actions">
                <a class="button secondary" href="<?= e(url('landlord/properties.php')) ?>">Cancel</a>
                <button type="submit" class="button"><?= $editing ? 'Save Property Changes' : 'Save & Submit Property' ?></button>
            </div>
        </div>
    </form>
</section>

<?php if ($editing): ?>
<section class="panel" id="property-gallery">
    <div class="panel-head">
        <div>
            <h2>Property Gallery (<?= count($photos) ?> <?= count($photos) === 1 ? 'photo' : 'photos' ?>)</h2>
            <p class="muted">Set your cover photo, add optional room/area captions, or upload multiple new pictures at once.</p>
        </div>
    </div>
    <?php if ($photos): ?>
        <div class="gallery-manager-grid">
            <?php foreach ($photos as $photo): ?>
                <article class="gallery-manager-card">
                    <div class="gallery-manager-thumb">
                        <img src="<?= e(media_url($photo['image_path'])) ?>" loading="lazy" alt="Photo of <?= e($editing['property_name']) ?>">
                        <?php if ($photo['is_primary']): ?><span class="badge approved cover-pill">Cover Photo</span><?php endif; ?>
                    </div>
                    <form method="post" action="<?= e(url('actions/property_save.php')) ?>" class="caption-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="property_id" value="<?= e($editId) ?>">
                        <input type="hidden" name="image_id" value="<?= e($photo['image_id']) ?>">
                        <input type="hidden" name="operation" value="image_caption">
                        <input type="text" name="caption" maxlength="120" value="<?= e($photo['caption'] ?? '') ?>" placeholder="Optional label (e.g. Kitchen, Exterior)">
                        <button type="submit" class="button small secondary">Save label</button>
                    </form>
                    <form method="post" action="<?= e(url('actions/property_save.php')) ?>" class="actions">
                        <?= csrf_field() ?>
                        <input type="hidden" name="property_id" value="<?= e($editId) ?>">
                        <input type="hidden" name="image_id" value="<?= e($photo['image_id']) ?>">
                        <?php if (!$photo['is_primary']): ?>
                            <button class="button small secondary" name="operation" value="image_primary">Set as Cover</button>
                        <?php endif; ?>
                        <button class="button small danger" name="operation" value="image_delete" data-confirm="Remove this photo from the listing gallery?" data-confirm-label="Remove photo">Remove</button>
                    </form>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="empty-state">No photos uploaded yet. Upload pictures below so students can inspect your property.</p>
    <?php endif; ?>
    <form method="post" enctype="multipart/form-data" action="<?= e(url('actions/property_save.php')) ?>" class="gallery-batch-form">
        <?= csrf_field() ?>
        <input type="hidden" name="property_id" value="<?= e($editId) ?>">
        <input type="hidden" name="operation" value="image_add">
        <div class="upload-dropzone" data-multi-dropzone>
            <input id="gallery-add-input" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required data-multi-photo-input>
            <label for="gallery-add-input" class="dropzone-label">
                <?= icon('upload') ?>
                <strong>Upload more photos</strong>
                <span>Select one or multiple JPG, PNG, or WebP pictures (up to 12 at once, 5 MB each).</span>
            </label>
            <div class="photo-preview-grid" data-multi-photo-preview hidden></div>
        </div>
        <div class="actions"><button type="submit" class="button">Upload Selected Photos</button></div>
    </form>
</section>

<section class="panel">
    <h2>Remove Property</h2>
    <p class="muted">Properties with reservation, lease, or report history are retained for records.</p>
    <form method="post" action="<?= e(url('actions/property_save.php')) ?>">
        <?= csrf_field() ?><input type="hidden" name="property_id" value="<?= e($editId) ?>">
        <button class="button danger small" name="operation" value="delete" data-confirm="Remove this property and all its gallery photos?">Remove Property</button>
    </form>
</section>
<?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/portal_footer.php'; ?>
