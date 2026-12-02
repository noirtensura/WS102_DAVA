<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/mailer.php';
require __DIR__ . '/../student/_support.php';

$student = require_role('student');
require_post();
$studentId = (int) $student['user_id'];
$lease = student_active_lease_or_redirect($studentId);
$category = student_post_text('category');
$description = student_post_text('description');
$priority = student_post_text('priority');
$photo = null;

try {
    if (!in_array($category, ['electrical', 'plumbing', 'furniture', 'internet', 'other'], true) ||
        !in_array($priority, ['low', 'medium', 'high'], true) || $description === '' || strlen($description) > 5000) {
        throw new DomainException('Choose a category and priority, then describe the issue within 5,000 characters.');
    }

    $pdo->beginTransaction();
    $lockedLease = row(
        "SELECT l.lease_id, r.room_number, p.property_id, p.property_name, p.street_address,
                b.barangay_name, m.municipality_name, p.landlord_id,
                owner.email AS landlord_email,
                CONCAT(owner.first_name, ' ', owner.last_name) AS landlord_name
         FROM leases l
         JOIN rooms r ON r.room_id = l.room_id
         JOIN properties p ON p.property_id = r.property_id
         JOIN barangays b ON b.barangay_id = p.barangay_id
         JOIN municipalities m ON m.municipality_id = b.municipality_id
         JOIN users owner ON owner.user_id = p.landlord_id
         WHERE l.lease_id = ? AND l.student_id = ? AND l.lease_status = 'active'
         FOR UPDATE",
        [$lease['lease_id'], $studentId]
    );
    if (!$lockedLease) {
        throw new DomainException('This room assignment is no longer active.');
    }

    $ownerEmail = (string) $lockedLease['landlord_email'];
    $ownerName = (string) $lockedLease['landlord_name'];
    $photo = save_upload('photo', 'maintenance');

    query(
        "INSERT INTO maintenance_requests (lease_id, category, description, photo_path, priority, notified_email, email_status)
         VALUES (?, ?, ?, ?, ?, ?, 'pending')",
        [$lockedLease['lease_id'], $category, $description, $photo, $priority, $ownerEmail]
    );
    $ticketId = (int) $pdo->lastInsertId();
    audit(
        $studentId,
        'maintenance_created',
        'maintenance_requests',
        $ticketId,
        sprintf(
            'property=%d room=%s owner=%d email=%s',
            (int) $lockedLease['property_id'],
            (string) $lockedLease['room_number'],
            (int) $lockedLease['landlord_id'],
            $ownerEmail
        )
    );
    $pdo->commit();

    // Dispatch owner Gmail notification outside the DB transaction so network I/O never holds locks
    $categoryLabel = ucfirst($category);
    $priorityLabel = ucfirst($priority);
    $residenceLine = $lockedLease['property_name'] . ' — Room ' . $lockedLease['room_number'];
    $addressLine = trim(
        implode(', ', array_filter([
            (string) ($lockedLease['street_address'] ?? ''),
            (string) ($lockedLease['barangay_name'] ?? ''),
            (string) ($lockedLease['municipality_name'] ?? ''),
            DAYON_PROVINCE,
        ]))
    );
    $subject = sprintf(
        '[Dayon Repair #%d] %s (%s) — %s',
        $ticketId,
        $categoryLabel,
        $priorityLabel,
        $residenceLine
    );
    $bodyLines = [
        'Hello ' . $ownerName . ',',
        '',
        'A tenant has submitted a new maintenance repair request on Dayon:',
        '',
        'Ticket ID: #' . $ticketId,
        'Residence: ' . $lockedLease['property_name'],
        'Room: Room ' . $lockedLease['room_number'],
        'Address: ' . $addressLine,
        'Student Sender: ' . $student['full_name'],
        'Student Email: ' . $student['email'],
        'Student Phone: ' . ($student['phone_number'] ?: 'Not provided'),
        'Category: ' . $categoryLabel,
        'Priority: ' . $priorityLabel,
        'Photo Attached: ' . ($photo !== null ? 'Yes (inspect inside Maintenance & notices)' : 'No'),
        'Submitted: ' . date('M j, Y g:i A') . ' PHT',
        '',
        'Issue Description:',
        $description,
        '',
        'Open your Maintenance & notices workspace on Dayon to review and update this ticket.',
    ];

    $mailResult = dayon_send_gmail(
        $ownerEmail,
        $ownerName,
        $subject,
        implode("\n", $bodyLines),
        (string) $student['email'],
        (string) $student['full_name']
    );

    query(
        'UPDATE maintenance_requests SET email_status = ?, email_sent_at = ? WHERE ticket_id = ?',
        [$mailResult['status'], $mailResult['sent_at'], $ticketId]
    );

    if ($mailResult['status'] === 'sent') {
        flash('success', sprintf('Repair request #%d sent to %s (%s) and Maintenance & notices.', $ticketId, $ownerName, $ownerEmail));
    } elseif ($mailResult['status'] === 'queued_local') {
        flash('success', sprintf('Repair request #%d posted to %s\'s Maintenance & notices and queued for %s.', $ticketId, $ownerName, $ownerEmail));
    } else {
        flash('info', sprintf('Repair request #%d posted to %s\'s Maintenance & notices (Gmail delivery to %s failed — check SMTP settings).', $ticketId, $ownerName, $ownerEmail));
    }
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    remove_upload($photo);
    if ($error instanceof DomainException || $error instanceof InvalidArgumentException) {
        $message = $error->getMessage();
    } else {
        error_log($error->getMessage());
        $message = 'Your repair request could not be submitted. Please try again.';
    }
    flash('error', $message);
}

redirect('student/maintenance.php');
