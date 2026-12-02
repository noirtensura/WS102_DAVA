<?php
declare(strict_types=1);

/**
 * Dayon Gmail SMTP mailer powered by PHPMailer (vendor/phpmailer/phpmailer)
 * with protected local .eml outbox fallback when SMTP credentials are not configured.
 */

$vendorAutoload = APP_ROOT . '/vendor/autoload.php';
if (is_file($vendorAutoload)) {
    require_once $vendorAutoload;
}

use PHPMailer\PHPMailer\PHPMailer;

function dayon_mail_clean_header(string $value): string
{
    return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
}

function dayon_mail_env(array $keys, string $default = ''): string
{
    foreach ($keys as $key) {
        $value = getenv($key);
        if ($value !== false && trim($value) !== '') {
            return trim($value);
        }
    }
    return $default;
}

function dayon_mail_smtp_configured(): bool
{
    $user = dayon_mail_clean_header(dayon_mail_env(['DAYON_SMTP_USER', 'SMTP_USER', 'SMTP_USERNAME', 'MAIL_USERNAME']));
    $pass = str_replace(["\r", "\n", "\0"], '', dayon_mail_env(['DAYON_SMTP_PASS', 'SMTP_PASS', 'SMTP_PASSWORD', 'MAIL_PASSWORD']));
    return $user !== '' && $pass !== '';
}

function dayon_mail_write_outbox(string $rawMessage): ?string
{
    $dir = APP_ROOT . '/storage/mail_outbox';
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        return null;
    }
    $htaccess = $dir . '/.htaccess';
    if (!is_file($htaccess)) {
        @file_put_contents($htaccess, "Require all denied\n");
    }
    $filename = date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.eml';
    $path = $dir . '/' . $filename;
    return @file_put_contents($path, $rawMessage) !== false ? $filename : null;
}

/**
 * Sends a UTF-8 email via PHPMailer (vendor/phpmailer/phpmailer) over Gmail SMTP when configured in .env,
 * or saves an RFC 5322 .eml copy in storage/mail_outbox/ when local SMTP credentials are empty.
 *
 * @return array{status: string, recipient: string, sent_at: ?string, outbox_file: ?string, error: ?string}
 */
function dayon_send_gmail(
    string $toEmail,
    string $toName,
    string $subject,
    string $textBody,
    ?string $replyToEmail = null,
    ?string $replyToName = null,
    ?string $htmlBody = null
): array {
    $recipient = dayon_mail_clean_header($toEmail);
    if ($recipient === '' || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
        return [
            'status' => 'failed',
            'recipient' => $recipient,
            'sent_at' => null,
            'outbox_file' => null,
            'error' => 'Invalid recipient email address.',
        ];
    }

    if (!class_exists(PHPMailer::class)) {
        error_log('[Dayon Mailer] PHPMailer vendor package is missing. Run composer install.');
        return [
            'status' => 'failed',
            'recipient' => $recipient,
            'sent_at' => null,
            'outbox_file' => null,
            'error' => 'PHPMailer vendor autoloader is missing. Run composer install.',
        ];
    }

    $smtpHost = dayon_mail_clean_header(dayon_mail_env(['DAYON_SMTP_HOST', 'SMTP_HOST', 'MAIL_HOST'], 'smtp.gmail.com'));
    $smtpPort = (int) dayon_mail_env(['DAYON_SMTP_PORT', 'SMTP_PORT', 'MAIL_PORT'], '587');
    if ($smtpPort < 1 || $smtpPort > 65535) {
        $smtpPort = 587;
    }
    $smtpEncryption = strtolower(dayon_mail_clean_header(dayon_mail_env(
        ['DAYON_SMTP_ENCRYPTION', 'SMTP_ENCRYPTION', 'MAIL_ENCRYPTION'],
        $smtpPort === 465 ? 'ssl' : 'tls'
    )));
    $smtpUser = dayon_mail_clean_header(dayon_mail_env(['DAYON_SMTP_USER', 'SMTP_USER', 'SMTP_USERNAME', 'MAIL_USERNAME']));
    $smtpPassRaw = str_replace(["\r", "\n", "\0"], '', dayon_mail_env(['DAYON_SMTP_PASS', 'SMTP_PASS', 'SMTP_PASSWORD', 'MAIL_PASSWORD']));
    // Google App Passwords are displayed with spaces (xxxx xxxx xxxx xxxx); strip spaces for Gmail SMTP
    $smtpPass = str_contains(strtolower($smtpHost), 'gmail.com')
        ? preg_replace('/\s+/', '', $smtpPassRaw)
        : $smtpPassRaw;

    $fromEmail = dayon_mail_clean_header(dayon_mail_env(
        ['DAYON_MAIL_FROM', 'MAIL_FROM', 'MAIL_FROM_ADDRESS'],
        $smtpUser !== '' ? $smtpUser : 'no-reply@dayon.local'
    ));
    if (filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
        $fromEmail = filter_var($smtpUser, FILTER_VALIDATE_EMAIL) !== false ? $smtpUser : 'no-reply@dayon.local';
    }
    $fromName = dayon_mail_clean_header(dayon_mail_env(['DAYON_MAIL_FROM_NAME', 'MAIL_FROM_NAME'], 'Dayon Antique Housing'));

    $mail = new PHPMailer(true);
    try {
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Encoding = PHPMailer::ENCODING_BASE64;
        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($recipient, dayon_mail_clean_header($toName));
        if ($replyToEmail !== null && filter_var(dayon_mail_clean_header($replyToEmail), FILTER_VALIDATE_EMAIL) !== false) {
            $mail->addReplyTo(dayon_mail_clean_header($replyToEmail), dayon_mail_clean_header((string) ($replyToName ?? '')));
        }
        $mail->Subject = dayon_mail_clean_header($subject);

        $normalizedText = str_replace(["\r\n", "\r"], "\n", $textBody);
        if ($htmlBody !== null && trim($htmlBody) !== '') {
            $mail->isHTML(true);
            $mail->Body = $htmlBody;
            $mail->AltBody = $normalizedText;
        } else {
            $mail->isHTML(false);
            $mail->Body = $normalizedText;
        }

        if ($smtpUser === '' || $smtpPass === '') {
            $mail->preSend();
            $outboxFile = dayon_mail_write_outbox($mail->getSentMIMEMessage());
            return [
                'status' => 'queued_local',
                'recipient' => $recipient,
                'sent_at' => null,
                'outbox_file' => $outboxFile,
                'error' => null,
            ];
        }

        $mail->isSMTP();
        $mail->Host = $smtpHost;
        $mail->SMTPAuth = true;
        $mail->Username = $smtpUser;
        $mail->Password = (string) $smtpPass;
        $mail->Port = $smtpPort;
        $mail->Timeout = 12;
        $mail->SMTPSecure = ($smtpEncryption === 'ssl' || $smtpEncryption === 'smtps' || $smtpPort === 465)
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;

        $mail->send();

        return [
            'status' => 'sent',
            'recipient' => $recipient,
            'sent_at' => date('Y-m-d H:i:s'),
            'outbox_file' => null,
            'error' => null,
        ];
    } catch (Throwable $exception) {
        $errorMsg = trim($mail->ErrorInfo !== '' ? $mail->ErrorInfo : $exception->getMessage());
        error_log('[Dayon PHPMailer] ' . $errorMsg);
        $outboxFile = null;
        try {
            $raw = $mail->getSentMIMEMessage();
            if ($raw === '') {
                $mail->preSend();
                $raw = $mail->getSentMIMEMessage();
            }
            if ($raw !== '') {
                $outboxFile = dayon_mail_write_outbox($raw);
            }
        } catch (Throwable) {
            // Ignore secondary outbox write failures.
        }
        return [
            'status' => 'failed',
            'recipient' => $recipient,
            'sent_at' => null,
            'outbox_file' => $outboxFile,
            'error' => $errorMsg,
        ];
    }
}
