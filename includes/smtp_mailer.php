<?php
function passwordResetSmtpRead($socket) {
    $response = '';
    do {
        $line = fgets($socket, 520);
        if ($line === false) {
            throw new RuntimeException('The SMTP server closed the connection.');
        }
        $response .= $line;
    } while (strlen($line) >= 4 && $line[3] === '-');

    if (preg_match('/^(\d{3})/', $response, $matches) !== 1) {
        throw new RuntimeException('The SMTP server returned an invalid response.');
    }

    return (int)$matches[1];
}

function passwordResetSmtpWrite($socket, $data) {
    $offset = 0;
    $length = strlen($data);
    while ($offset < $length) {
        $written = fwrite($socket, substr($data, $offset));
        if ($written === false || $written === 0) {
            throw new RuntimeException('Unable to write to the SMTP server.');
        }
        $offset += $written;
    }
}

function passwordResetSmtpCommand($socket, $command, $expectedStatus) {
    passwordResetSmtpWrite($socket, $command . "\r\n");
    $status = passwordResetSmtpRead($socket);
    if ($status !== $expectedStatus) {
        throw new RuntimeException('The SMTP server rejected a mail command.');
    }
}

function passwordResetSendSmtp($recipient, $resetUrl) {
    $localConfig = [];
    $localConfigPath = __DIR__ . '/../config/database.local.php';
    if (is_file($localConfigPath)) {
        $loadedConfig = require $localConfigPath;
        if (!is_array($loadedConfig)) {
            throw new RuntimeException('config/database.local.php must return an array.');
        }
        $localConfig = $loadedConfig;
    }

    $setting = static function ($environmentKey, $configKey, $default = null) use ($localConfig) {
        $environmentValue = getenv($environmentKey);
        if ($environmentValue !== false && trim((string)$environmentValue) !== '') {
            return trim((string)$environmentValue);
        }
        return $localConfig[$configKey] ?? $default;
    };

    $host = trim((string)$setting('SMTP_HOST', 'smtp_host', ''));
    $port = filter_var($setting('SMTP_PORT', 'smtp_port', '587'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    $encryption = strtolower(trim((string)$setting('SMTP_ENCRYPTION', 'smtp_encryption', 'tls')));
    $username = trim((string)$setting('SMTP_USERNAME', 'smtp_username', ''));
    $password = (string)$setting('SMTP_PASSWORD', 'smtp_password', '');
    $fromEmail = trim((string)$setting('SMTP_FROM_EMAIL', 'smtp_from_email', ''));
    if ($fromEmail === '') {
        $fromEmail = $username;
    }
    $fromName = trim((string)$setting('SMTP_FROM_NAME', 'smtp_from_name', 'Cinema World'));

    $resetUrlParts = is_string($resetUrl) ? parse_url($resetUrl) : false;
    if ($host === '' || $port === false
        || !in_array($encryption, ['tls', 'ssl', 'none'], true)
        || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)
        || !filter_var($recipient, FILTER_VALIDATE_EMAIL)
        || !filter_var($resetUrl, FILTER_VALIDATE_URL)
        || !is_array($resetUrlParts)
        || !in_array(strtolower((string)($resetUrlParts['scheme'] ?? '')), ['http', 'https'], true)
        || empty($resetUrlParts['host'])
        || preg_match('/[\r\n]/', $host . $fromName) === 1
        || ($username !== '' && $password === '')
        || ($username !== '' && $encryption === 'none')) {
        throw new RuntimeException('SMTP settings are incomplete or invalid.');
    }

    $serverName = preg_replace('/[^A-Za-z0-9.-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'localhost'));
    $serverName = $serverName !== '' ? $serverName : 'localhost';
    $sslContext = stream_context_create([
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
            'peer_name' => $host,
        ],
    ]);
    $transport = $encryption === 'ssl' ? 'ssl://' : 'tcp://';
    $socket = @stream_socket_client(
        $transport . $host . ':' . $port,
        $errorNumber,
        $errorMessage,
        10,
        STREAM_CLIENT_CONNECT,
        $sslContext
    );
    if ($socket === false) {
        throw new RuntimeException('Unable to connect to the SMTP server.');
    }

    stream_set_timeout($socket, 10);
    try {
        if (passwordResetSmtpRead($socket) !== 220) {
            throw new RuntimeException('The SMTP server did not greet the client.');
        }
        passwordResetSmtpCommand($socket, 'EHLO ' . $serverName, 250);

        if ($encryption === 'tls') {
            passwordResetSmtpCommand($socket, 'STARTTLS', 220);
            if (stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                throw new RuntimeException('Unable to establish a secure SMTP connection.');
            }
            passwordResetSmtpCommand($socket, 'EHLO ' . $serverName, 250);
        }

        if ($username !== '') {
            passwordResetSmtpCommand($socket, 'AUTH LOGIN', 334);
            passwordResetSmtpCommand($socket, base64_encode($username), 334);
            passwordResetSmtpCommand($socket, base64_encode($password), 235);
        }

        passwordResetSmtpCommand($socket, 'MAIL FROM:<' . $fromEmail . '>', 250);
        passwordResetSmtpCommand($socket, 'RCPT TO:<' . $recipient . '>', 250);
        passwordResetSmtpCommand($socket, 'DATA', 354);

        $boundary = '=_CinemaWorld_' . bin2hex(random_bytes(12));
        $encodedSubject = '=?UTF-8?B?' . base64_encode('Cinema World password reset link') . '?=';
        $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $plainBody = "Use this link to reset your Cinema World password:\n{$resetUrl}\n\n"
            . "This link expires in 15 minutes and can only be used once. If you did not request a password reset, you can ignore this message.";
        $escapedResetUrl = htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8');
        $htmlBody = '<!doctype html><html lang="en"><body style="margin:0;padding:32px;background:#090d16;color:#e2e8f0;font-family:Arial,sans-serif;">'
            . '<div style="max-width:480px;margin:auto;padding:28px;border:1px solid #293449;border-radius:16px;background:#111827;">'
            . '<h1 style="margin:0 0 12px;color:#fff;font-size:22px;">Reset your password</h1>'
            . '<p style="color:#cbd5e1;line-height:1.6;">Follow this one-time link to choose a new password:</p>'
            . '<p style="margin:24px 0;text-align:center;"><a href="' . $escapedResetUrl . '" style="display:inline-block;padding:14px 22px;border-radius:10px;background:#d4af37;color:#111827;text-decoration:none;font-weight:700;">Reset password</a></p>'
            . '<p style="color:#94a3b8;line-height:1.6;">This link expires in 15 minutes and can only be used once. If you did not request a password reset, you can ignore this email.</p>'
            . '<p style="color:#64748b;font-size:12px;line-height:1.6;word-break:break-all;">' . $escapedResetUrl . '</p>'
            . '</div></body></html>';

        $message = [
            'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
            'From: ' . $encodedFromName . ' <' . $fromEmail . '>',
            'To: <' . $recipient . '>',
            'Subject: ' . $encodedSubject,
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            '',
            '--' . $boundary,
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            chunk_split(base64_encode($plainBody), 76, "\r\n"),
            '--' . $boundary,
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            '',
            chunk_split(base64_encode($htmlBody), 76, "\r\n"),
            '--' . $boundary . '--',
            '',
        ];
        $messageData = implode("\r\n", $message);
        passwordResetSmtpWrite($socket, $messageData . "\r\n.\r\n");
        if (passwordResetSmtpRead($socket) !== 250) {
            throw new RuntimeException('The SMTP server did not accept the email.');
        }

        passwordResetSmtpWrite($socket, "QUIT\r\n");
        passwordResetSmtpRead($socket);
    } finally {
        fclose($socket);
    }
}
