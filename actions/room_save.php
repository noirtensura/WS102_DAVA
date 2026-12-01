<?php
declare(strict_types=1);

require_once __DIR__ . '/../landlord/_support.php';

$propertyFilter = (int) filter_input(INPUT_POST, 'property_filter', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$editRoomPreview = filter_var(field('room_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$opPreview = field('operation');

$returnPath = 'landlord/rooms.php' . ($propertyFilter ? '?property_id=' . $propertyFilter : '');
if ($editRoomPreview !== false && str_starts_with($opPreview, 'image_')) {
    $returnPath .= ($propertyFilter ? '&' : '?') . 'edit=' . $editRoomPreview . '#room-gallery';
}

landlord_post($returnPath, function (int $landlordId, array &$newUploads, array &$obsoleteUploads): string {
    $operation = field_choice('operation', ['save', 'delete', 'image_add', 'image_delete', 'image_primary', 'image_caption']);
    $roomId = field('room_id') === '' ? null : field_integer('room_id', 'room');
    $room = $roomId === null ? null : owned_room($landlordId, $roomId, true);

    if ($operation !== 'save' && $room === null) {
        throw new DomainException('Choose one of your rooms.');
    }

    if ($operation === 'delete') {
        if (scalar('SELECT EXISTS (SELECT 1 FROM leases WHERE room_id = ?) OR EXISTS (SELECT 1 FROM reservations WHERE room_id = ?)', [$roomId, $roomId])) {
            throw new DomainException('Set rooms with lease or reservation history to inactive after move-out.');
        }
        $obsoleteUploads = array_column(rows('SELECT image_path FROM room_images WHERE room_id = ?', [$roomId]), 'image_path');
        query('DELETE FROM rooms WHERE room_id = ?', [$roomId]);
        audit($landlordId, 'room_deleted', 'rooms', $roomId);
        return 'Room removed.';
    }

    if (in_array($operation, ['image_delete', 'image_primary', 'image_caption'], true)) {
        $imageId = field_integer('room_image_id', 'room photo');
        $image = row('SELECT * FROM room_images WHERE room_id = ? AND room_image_id = ? FOR UPDATE', [$roomId, $imageId]);
        if (!$image) {
            throw new DomainException('That room photo is unavailable.');
        }
        if ($operation === 'image_primary') {
            query('UPDATE room_images SET is_primary = (room_image_id = ?) WHERE room_id = ?', [$imageId, $roomId]);
            return 'Room cover photo updated.';
        }
        if ($operation === 'image_caption') {
            $caption = field_text('caption', 'photo label', 120, false) ?: null;
            query('UPDATE room_images SET caption = ? WHERE room_image_id = ?', [$caption, $imageId]);
            return 'Room photo label saved.';
        }
        query('DELETE FROM room_images WHERE room_image_id = ?', [$imageId]);
        if ($image['is_primary']) {
            query('UPDATE room_images SET is_primary = 1 WHERE room_id = ? ORDER BY room_image_id LIMIT 1', [$roomId]);
        }
        $obsoleteUploads[] = $image['image_path'];
        return 'Room photo removed.';
    }

    if ($operation === 'save') {
        $propertyId = $room['property_id'] ?? field_integer('property_id', 'property');
        owned_property($landlordId, (int) $propertyId, true);
        $capacity = field_integer('max_capacity', 'bed capacity', 1, 255);
        $active = field_choice('is_active', ['0', '1']);
        if ($room !== null) {
            $occupied = (int) scalar("SELECT COUNT(*) FROM leases WHERE room_id = ? AND lease_status = 'active'", [$roomId]);
            if ($occupied > $capacity || ($occupied > 0 && $active === '0')) {
                throw new DomainException('Keep the room active and its capacity at or above the occupied bed count.');
            }
        }
        $fields = [
            field_text('room_number', 'room number', 30),
            field_integer('floor_number', 'floor', 0, 255),
            field_choice('room_type', ['solo', 'shared', 'studio']),
            $capacity,
            decimal_amount(amount_cents(field('monthly_rate_per_bed'))),
            field_text('description', 'room description', 500, false) ?: null,
            $active,
        ];

        if ($room !== null) {
            query(
                'UPDATE rooms SET room_number = ?, floor_number = ?, room_type = ?, max_capacity = ?, monthly_rate_per_bed = ?, description = ?, is_active = ? WHERE room_id = ?',
                [...$fields, $roomId]
            );
        } else {
            global $pdo;
            query(
                'INSERT INTO rooms (room_number, floor_number, room_type, max_capacity, monthly_rate_per_bed, description, is_active, property_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [...$fields, $propertyId]
            );
            $roomId = (int) $pdo->lastInsertId();
        }
        replace_amenities('room', $roomId);
    }

    $uploadedPaths = save_uploads('room_photos', 'rooms', 8);
    if ($operation === 'image_add' && !$uploadedPaths) {
        throw new DomainException('Choose at least one room photo to upload.');
    }
    if ($uploadedPaths) {
        $hasPrimary = (bool) scalar('SELECT COUNT(*) > 0 FROM room_images WHERE room_id = ? AND is_primary = 1', [$roomId]);
        foreach ($uploadedPaths as $idx => $path) {
            $newUploads[] = $path;
            $isPrimary = (!$hasPrimary && $idx === 0) ? 1 : 0;
            query('INSERT INTO room_images (room_id, image_path, is_primary) VALUES (?, ?, ?)', [$roomId, $path, $isPrimary]);
        }
    }
    if ($operation === 'image_add') {
        $count = count($uploadedPaths);
        return $count === 1 ? '1 room photo added.' : "{$count} room photos added.";
    }
    return $uploadedPaths ? 'Room details and photos saved.' : 'Room saved.';
});
