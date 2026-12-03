<?php

const ADVISOR_OTP_EXPIRATION_MINUTES = 10;

function generateAdvisorOtp(): string
{
    return (string) random_int(100000, 999999);
}

function hashAdvisorOtp(string $otp, string $secret): string
{
    if (!preg_match('/\A[0-9]{6}\z/', $otp)) {
        throw new InvalidArgumentException('OTP must contain exactly six digits.');
    }

    if (strlen($secret) < 32) {
        throw new InvalidArgumentException(
            'OTP secret must contain at least 32 characters.'
        );
    }

    return hash_hmac(
        'sha256',
        'advisor-registration:' . $otp,
        $secret
    );
}
