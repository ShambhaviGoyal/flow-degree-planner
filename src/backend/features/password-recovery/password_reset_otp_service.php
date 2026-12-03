<?php

const PASSWORD_RESET_OTP_EXPIRATION_MINUTES = 10;
const PASSWORD_RESET_OTP_COOLDOWN_SECONDS = 60;

/**
 * Generate a cryptographically secure six-digit OTP.
 */
function generatePasswordResetOtp(): string
{
    return (string) random_int(100000, 999999);
}

/**
 * Create a keyed hash so the plaintext OTP is never stored.
 */
function hashPasswordResetOtp(
    string $otp,
    string $secret
): string {
    if (!preg_match('/\A[0-9]{6}\z/', $otp)) {
        throw new InvalidArgumentException(
            'OTP must contain exactly six digits.'
        );
    }

    if (strlen($secret) < 32) {
        throw new InvalidArgumentException(
            'OTP secret must contain at least 32 characters.'
        );
    }

    return hash_hmac('sha256', $otp, $secret);
}

/**
 * Issue an OTP without exposing whether the submitted account exists.
 */
function issuePasswordResetOtp(
    string $email,
    string $otpSecret,
    callable $findStudent,
    callable $wasRecentlyRequested,
    callable $storeOtp,
    callable $invalidateOtp,
    callable $sendOtpEmail,
    ?DateTimeImmutable $now = null
): array {
    $student = $findStudent($email);

    if ($student === null) {
        return [
            'account_found' => false,
            'sent' => false,
            'rate_limited' => false,
            'delivery_failed' => false,
        ];
    }

    $utc = new DateTimeZone('UTC');
    $issuedAt = $now === null
        ? new DateTimeImmutable('now', $utc)
        : $now->setTimezone($utc);

    $notBefore = $issuedAt
        ->sub(
            new DateInterval(
                'PT' . PASSWORD_RESET_OTP_COOLDOWN_SECONDS . 'S'
            )
        )
        ->format('Y-m-d H:i:s');

    $studentId = (int) $student['student_id'];

    if ($wasRecentlyRequested($studentId, $notBefore)) {
        return [
            'account_found' => true,
            'sent' => false,
            'rate_limited' => true,
            'delivery_failed' => false,
        ];
    }

    $otp = generatePasswordResetOtp();
    $otpHash = hashPasswordResetOtp($otp, $otpSecret);

    $createdAt = $issuedAt->format('Y-m-d H:i:s');
    $expiresAt = $issuedAt
        ->add(
            new DateInterval(
                'PT' . PASSWORD_RESET_OTP_EXPIRATION_MINUTES . 'M'
            )
        )
        ->format('Y-m-d H:i:s');

    $otpId = $storeOtp(
        $studentId,
        $otpHash,
        $expiresAt,
        $createdAt
    );

    try {
        $emailSent = $sendOtpEmail(
            (string) $student['email'],
            $otp
        );
    } catch (Throwable $error) {
        $invalidateOtp($otpId, $createdAt);
        throw $error;
    }

    if (!$emailSent) {
        $invalidateOtp($otpId, $createdAt);

        return [
            'account_found' => true,
            'sent' => false,
            'rate_limited' => false,
            'delivery_failed' => true,
        ];
    }

    return [
        'account_found' => true,
        'sent' => true,
        'rate_limited' => false,
        'delivery_failed' => false,
    ];
}