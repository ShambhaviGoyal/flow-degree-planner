<?php

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

require_once __DIR__ . '/../../features/password-recovery/forgot_password_repository.php';
require_once __DIR__ . '/../../features/password-recovery/password_reset_request.php';
require_once __DIR__
    . '/../../features/password-recovery/password_reset_completion_repository.php';

header('Cache-Control: no-store');

$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $configPath = dirname(__DIR__, 2) . '/config/database_information.php';

        if (!file_exists($configPath)) {
            throw new RuntimeException(
                'Database configuration file was not found.'
            );
        }

        $config = require $configPath;

        if (
            !isset($config['otp_secret'])
            || trim((string) $config['otp_secret']) === ''
        ) {
            throw new RuntimeException(
                'Password-reset OTP secret is missing.'
            );
        }

        $pdo = createForgotPasswordDatabaseConnection($configPath);

        $result = processPasswordResetSubmission(
            $_POST,
            (string) $config['otp_secret'],
            function (
                string $otpHash,
                string $passwordHash,
                string $completedAt
            ) use ($pdo): bool {
                return completeStudentPasswordReset(
                    $pdo,
                    $otpHash,
                    $passwordHash,
                    $completedAt
                );
            }
        );
    } catch (Throwable $error) {
        error_log(
            'Password-reset completion error: '
            . $error->getMessage()
        );

        $result = [
            'success' => false,
            'message' => 'Unable to reset your password right now. Please try again later.',
        ];
    }
}

http_response_code($result['success'] ? 200 : 400);
echo json_encode($result, JSON_THROW_ON_ERROR);
