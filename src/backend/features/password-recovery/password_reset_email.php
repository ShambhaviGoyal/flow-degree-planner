<?php

/**
 * Send a password-reset OTP through an injectable mail transport.
 */
function sendPasswordResetOtpEmail(
    string $recipient,
    string $otp,
    string $resetUrl,
    string $fromAddress,
    ?callable $mailTransport = null
): bool {
    if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
        throw new InvalidArgumentException('Invalid recipient email address.');
    }

    if (filter_var($fromAddress, FILTER_VALIDATE_EMAIL) === false) {
        throw new InvalidArgumentException('Invalid sender email address.');
    }

    if (!preg_match('/\A[0-9]{6}\z/', $otp)) {
        throw new InvalidArgumentException('OTP must contain exactly six digits.');
    }

    if (filter_var($resetUrl, FILTER_VALIDATE_URL) === false) {
        throw new InvalidArgumentException('Invalid reset-password URL.');
    }

    $subject = 'Your Flow password reset code';

    $message = implode(
        PHP_EOL . PHP_EOL,
        [
            'A password reset was requested for your Flow account.',
            'Your verification code is: ' . $otp,
            'This code expires in 10 minutes and can be used only once.',
            'Reset your password here: ' . $resetUrl,
            'If you did not request this reset, you can ignore this email.',
        ]
    );

    $headers = implode(
        "\r\n",
        [
            'From: Flow <' . $fromAddress . '>',
            'Content-Type: text/plain; charset=UTF-8',
        ]
    );

    $transport = $mailTransport ?? 'mail';

    return $transport(
        $recipient,
        $subject,
        $message,
        $headers
    );
}