<?php

require_once __DIR__ . '/../backend/features/password-recovery/password_reset_email.php';

$failureCount = 0;

$check = function (bool $condition, string $name) use (&$failureCount): void {
    if ($condition) {
        echo "[PASS] {$name}\n";
        return;
    }

    $failureCount++;
    echo "[FAIL] {$name}\n";
};

$capturedEmail = [];

$fakeMailTransport = function (
    string $recipient,
    string $subject,
    string $message,
    string $headers
) use (&$capturedEmail): bool {
    $capturedEmail = [
        'recipient' => $recipient,
        'subject' => $subject,
        'message' => $message,
        'headers' => $headers,
    ];

    return true;
};

$result = sendPasswordResetOtpEmail(
    'student@buffalo.edu',
    '123456',
    'https://example.com/PasswordRecovery/stu-reset-password.php',
    'sender@buffalo.edu',
    $fakeMailTransport
);

$check($result === true, 'reports successful delivery');
$check(
    $capturedEmail['recipient'] === 'student@buffalo.edu',
    'addresses the registered student'
);
$check(
    strpos($capturedEmail['subject'], 'password reset') !== false,
    'uses a password-reset subject'
);
$check(
    strpos($capturedEmail['message'], '123456') !== false,
    'includes the OTP in the email'
);
$check(
    strpos(
        $capturedEmail['message'],
        'https://example.com/PasswordRecovery/stu-reset-password.php'
    ) !== false,
    'includes the reset-password URL'
);
$check(
    strpos($capturedEmail['message'], '10 minutes') !== false,
    'includes the OTP expiration period'
);
$check(
    strpos($capturedEmail['headers'], 'sender@buffalo.edu') !== false,
    'uses the configured sender address'
);

$failedTransportResult = sendPasswordResetOtpEmail(
    'student@buffalo.edu',
    '123456',
    'https://example.com/PasswordRecovery/stu-reset-password.php',
    'sender@buffalo.edu',
    function (): bool {
        return false;
    }
);

$check(
    $failedTransportResult === false,
    'reports a mail transport failure'
);

try {
    sendPasswordResetOtpEmail(
        'not-an-email',
        '123456',
        'https://example.com/PasswordRecovery/stu-reset-password.php',
        'sender@buffalo.edu',
        $fakeMailTransport
    );

    $check(false, 'rejects an invalid recipient');
} catch (InvalidArgumentException $error) {
    $check(true, 'rejects an invalid recipient');
}

try {
    sendPasswordResetOtpEmail(
        'student@buffalo.edu',
        '12345',
        'https://example.com/PasswordRecovery/stu-reset-password.php',
        'sender@buffalo.edu',
        $fakeMailTransport
    );

    $check(false, 'rejects an invalid OTP');
} catch (InvalidArgumentException $error) {
    $check(true, 'rejects an invalid OTP');
}

echo "\n";

if ($failureCount === 0) {
    echo "All password-reset email tests passed.\n";
    exit(0);
}

echo "{$failureCount} password-reset email test(s) failed.\n";
exit(1);