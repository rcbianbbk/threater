<?php
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/includes/smtp_mailer.php';

function getMailer(): PHPMailer {
    return passwordResetCreateMailer();
}

function sendOtpEmail(string $toEmail, string $userName, int $otp): bool {
    $safeName = htmlspecialchars($userName, ENT_QUOTES, 'UTF-8');
    $html = '<!doctype html><html lang="en"><body style="margin:0;padding:32px;background:#080b14;color:#edf0f7;font-family:Arial,sans-serif;">'
        . '<main style="max-width:500px;margin:auto;padding:30px;border:1px solid #d6b85f55;border-radius:18px;background:#121827;">'
        . '<p style="color:#e8c66f;font-weight:700;letter-spacing:2px;">CINE-HUB</p>'
        . '<h1 style="color:#fff;">Email verification code</h1>'
        . '<p>Hello ' . $safeName . ', use this code to verify your account:</p>'
        . '<p style="color:#f5d477;text-align:center;font-size:30px;font-weight:800;letter-spacing:8px;">'
        . htmlspecialchars((string)$otp, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<p>This code expires in 5 minutes. If you did not request it, ignore this email.</p>'
        . '</main></body></html>';
    $plain = "Cine-Hub email verification code: " . $otp
        . "\nThis code expires in 5 minutes. If you did not request it, ignore this email.";

    try {
        passwordResetSendHtmlEmail($toEmail, $userName, 'Your Cine-Hub verification code', $html, $plain);
        return true;
    } catch (Throwable $exception) {
        return false;
    }
}

function sendWelcomeEmail(string $toEmail, string $userName): bool {
    $safeName = htmlspecialchars($userName, ENT_QUOTES, 'UTF-8');
    $html = '<!doctype html><html lang="en"><body style="margin:0;padding:32px;background:#080b14;color:#edf0f7;font-family:Arial,sans-serif;">'
        . '<main style="max-width:500px;margin:auto;padding:30px;border:1px solid #d6b85f55;border-radius:18px;background:#121827;">'
        . '<p style="color:#e8c66f;font-weight:700;letter-spacing:2px;">CINE-HUB</p>'
        . '<h1 style="color:#fff;">Welcome to Cine-Hub</h1>'
        . '<p>Hello ' . $safeName . ', your email has been verified. We are glad you are here.</p>'
        . '</main></body></html>';

    try {
        passwordResetSendHtmlEmail(
            $toEmail,
            $userName,
            'Welcome to Cine-Hub',
            $html,
            'Welcome to Cine-Hub, ' . $userName . '. Your email has been verified.'
        );
        return true;
    } catch (Throwable $exception) {
        return false;
    }
}

function sendBookingConfirmationEmail(string $toEmail, string $userName, array $booking): bool {
    $safeName = htmlspecialchars($userName, ENT_QUOTES, 'UTF-8');
    $movieTitle = htmlspecialchars((string)($booking['movie_title'] ?? ''), ENT_QUOTES, 'UTF-8');
    $screening = htmlspecialchars((string)($booking['screening'] ?? ''), ENT_QUOTES, 'UTF-8');
    $seats = htmlspecialchars((string)($booking['seats'] ?? ''), ENT_QUOTES, 'UTF-8');
    $ticketCode = htmlspecialchars((string)($booking['ticket_code'] ?? ''), ENT_QUOTES, 'UTF-8');
    $total = htmlspecialchars((string)($booking['total'] ?? ''), ENT_QUOTES, 'UTF-8');
    $paymentStatus = strtolower(trim((string)($booking['payment_status'] ?? 'pending')));
    $confirmed = in_array($paymentStatus, ['success', 'verified'], true);
    $statusText = $confirmed ? 'Payment verified - booking confirmed' : 'Booking received - payment pending verification';
    $nextStep = $confirmed
        ? 'Your payment is confirmed. Present your ticket code when you arrive.'
        : 'Your booking is saved, but the ticket is not valid for entry until payment is verified.';
    $subject = $confirmed ? 'Your Cine-Hub tickets are confirmed' : 'Your Cine-Hub booking was received';
    $html = '<!doctype html><html lang="en"><body style="margin:0;padding:32px;background:#080b14;color:#edf0f7;font-family:Arial,sans-serif;">'
        . '<main style="max-width:560px;margin:auto;padding:30px;border:1px solid #d6b85f55;border-radius:18px;background:#121827;">'
        . '<p style="color:#e8c66f;font-weight:700;letter-spacing:2px;">CINE-HUB</p>'
        . '<h1 style="color:#fff;">' . ($confirmed ? 'Booking confirmed' : 'Booking received') . '</h1>'
        . '<p>Hello ' . $safeName . ',</p><p>' . htmlspecialchars($nextStep, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<p><strong>Movie:</strong> ' . $movieTitle . '<br>'
        . '<strong>Screening:</strong> ' . $screening . '<br>'
        . '<strong>Seats:</strong> ' . $seats . '<br>'
        . '<strong>Payment:</strong> ' . htmlspecialchars($statusText, ENT_QUOTES, 'UTF-8') . '<br>'
        . '<strong>Total:</strong> ' . $total . '</p>'
        . '<p style="color:#f5d477;font-size:20px;font-weight:800;">Ticket code: ' . $ticketCode . '</p>'
        . '</main></body></html>';
    $plain = "Cine-Hub booking\n"
        . "Movie: " . (string)($booking['movie_title'] ?? '') . "\n"
        . "Screening: " . (string)($booking['screening'] ?? '') . "\n"
        . "Seats: " . (string)($booking['seats'] ?? '') . "\n"
        . "Payment: " . $statusText . "\n"
        . "Total: " . (string)($booking['total'] ?? '') . "\n"
        . "Ticket code: " . (string)($booking['ticket_code'] ?? '') . "\n"
        . $nextStep;

    try {
        passwordResetSendHtmlEmail($toEmail, $userName, $subject, $html, $plain);
        return true;
    } catch (Throwable $exception) {
        return false;
    }
}
