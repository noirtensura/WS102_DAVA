<?php
declare(strict_types=1);

require __DIR__ . '/../landlord/_support.php';

landlord_post('landlord/profile.php', static function (int $landlordId): string {
    $phone = field('phone_number');
    if (!preg_match('/^[0-9+().\s-]{7,20}$/D', $phone) || strlen((string) preg_replace('/\D/', '', $phone)) < 7) {
        throw new DomainException('Enter a valid phone number.');
    }

    query('UPDATE users SET phone_number = ? WHERE user_id = ?', [$phone, $landlordId]);
    return 'Your account details were updated.';
});
