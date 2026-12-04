<?php

/**
 * Validate an email submitted through the student forgot-password form.
 *
 * Returns null when the email is valid. Otherwise, returns the exact
 * error message that should be shown to the user.
 */
function validateForgotPasswordEmail($email): ?string
{
    $email = trim((string) $email);

    if ($email === '') {
        return 'Email address is required.';
    }

    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return 'Enter a valid email address.';
    }

    return null;
}