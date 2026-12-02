<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (($user['role_name'] ?? '') === 'student') {
    redirect('student/find_housing.php');
}
if (($user['role_name'] ?? '') === 'landlord') {
    redirect('landlord/onboarding.php');
}
if (($user['role_name'] ?? '') === 'admin') {
    redirect('admin/dashboard.php');
}
redirect('index.php');
