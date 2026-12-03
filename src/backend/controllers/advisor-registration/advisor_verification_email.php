<?php

function sendAdvisorVerificationEmail(
    string $recipient,
    string $otp,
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

    $subject = 'Your Flow Advisor verification code';

    $message = implode(
        PHP_EOL . PHP_EOL,
        [
            'A Flow Advisor account registration was requested for this email.',
            'Your verification code is: ' . $otp,
            'This code expires in 10 minutes and can be used only once.',
            'If you did not request this registration, you can ignore this email.',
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
