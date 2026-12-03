<?php

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

require_once __DIR__ . '/../../features/password-recovery/forgot_password_request.php';
require_once __DIR__ . '/../../features/password-recovery/forgot_password_repository.php';
require_once __DIR__ . '/../../features/password-recovery/password_reset_otp_repository.php';
require_once __DIR__ . '/../../features/password-recovery/password_reset_otp_service.php';
require_once __DIR__ . '/../../features/password-recovery/password_reset_email.php';

$result = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = isset($_POST['email'])
        ? trim((string) $_POST['email'])
        : '';

    try {
        $configPath = dirname(__DIR__, 2) . '/config/database_information.php';

        if (!file_exists($configPath)) {
            throw new RuntimeException(
                'Database configuration file was not found.'
            );
        }

        $config = require $configPath;

        foreach (['otp_secret', 'mail_from', 'reset_url'] as $key) {
            if (
                !isset($config[$key])
                || trim((string) $config[$key]) === ''
            ) {
                throw new RuntimeException(
                    'Missing password-reset configuration: ' . $key
                );
            }
        }

        $pdo = createForgotPasswordDatabaseConnection($configPath);

        $requestOtp = function (string $submittedEmail) use (
            $pdo,
            $config
        ): void {
            try {
                $otpResult = issuePasswordResetOtp(
                    $submittedEmail,
                    (string) $config['otp_secret'],
                    function (string $email) use ($pdo): ?array {
                        return findStudentForPasswordReset($pdo, $email);
                    },
                    function (
                        int $studentId,
                        string $notBefore
                    ) use ($pdo): bool {
                        return passwordResetOtpWasRecentlyRequested(
                            $pdo,
                            $studentId,
                            $notBefore
                        );
                    },
                    function (
                        int $studentId,
                        string $otpHash,
                        string $expiresAt,
                        string $createdAt
                    ) use ($pdo): int {
                        return replaceActivePasswordResetOtp(
                            $pdo,
                            $studentId,
                            $otpHash,
                            $expiresAt,
                            $createdAt
                        );
                    },
                    function (
                        int $otpId,
                        string $invalidatedAt
                    ) use ($pdo): void {
                        invalidatePasswordResetOtp(
                            $pdo,
                            $otpId,
                            $invalidatedAt
                        );
                    },
                    function (
                        string $recipient,
                        string $otp
                    ) use ($config): bool {
                        return sendPasswordResetOtpEmail(
                            $recipient,
                            $otp,
                            (string) $config['reset_url'],
                            (string) $config['mail_from']
                        );
                    }
                );

                if ($otpResult['delivery_failed']) {
                    error_log(
                        'Password-reset OTP email delivery failed.'
                    );
                }
            } catch (Throwable $error) {
                // Keep the public response identical for every valid email.
                error_log(
                    'Password-reset OTP processing error: '
                    . $error->getMessage()
                );
            }
        };

        $result = processForgotPasswordRequest(
            $_POST,
            $requestOtp
        );

        $email = $result['email'];
    } catch (Throwable $error) {
        error_log(
            'Forgot-password request error: ' . $error->getMessage()
        );

        $result = [
            'success' => false,
            'message' => 'Unable to process your request right now. Please try again later.',
            'email' => $email,
        ];
    }
}

http_response_code($result['success'] ? 200 : 400);
echo json_encode($result, JSON_THROW_ON_ERROR);
