<?php

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

set_exception_handler(static function (Throwable $exception): void {
    $logMessage = 'Unhandled application error: ' . $exception->getMessage();
    if (strtolower(Env::get('LOG_LEVEL', 'error') ?? 'error') === 'debug') {
        $logMessage .= "\n" . $exception->getTraceAsString();
    }
    error_log($logMessage);
    http_response_code(500);

    foreach (headers_list() as $header) {
        if (stripos($header, 'Content-Type: application/json') === 0) {
            echo json_encode(['error' => 'Permintaan gagal diproses.']);
            return;
        }
    }

    echo 'Koneksi sistem gagal. Silakan hubungi administrator.';
});

require_once APP_ROOT . '/app/Env.php';
Env::load(APP_ROOT . '/.env');

if (strtolower(Env::get('LOG_LEVEL', 'error') ?? 'error') === 'debug') {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

require_once APP_ROOT . '/app/config.php';
require_once APP_ROOT . '/app/Session.php';
require_once APP_ROOT . '/app/Csrf.php';
require_once APP_ROOT . '/app/Validator.php';
require_once APP_ROOT . '/app/Upload.php';
require_once APP_ROOT . '/app/Formatters.php';
require_once APP_ROOT . '/app/repositories/UserRepository.php';
require_once APP_ROOT . '/app/repositories/MembershipAppRepository.php';
require_once APP_ROOT . '/app/repositories/MembershipCatalogRepository.php';
require_once APP_ROOT . '/app/repositories/MembershipLicenseRepository.php';
require_once APP_ROOT . '/app/repositories/MembershipPasswordResetRepository.php';
require_once APP_ROOT . '/app/repositories/MembershipPaymentRepository.php';
require_once APP_ROOT . '/app/repositories/MembershipDirectoryRepository.php';
require_once APP_ROOT . '/app/repositories/MembershipAccountRepository.php';
require_once APP_ROOT . '/app/repositories/MembershipRepository.php';
require_once APP_ROOT . '/app/repositories/EventRepository.php';
require_once APP_ROOT . '/app/repositories/PublicSiteRepository.php';
require_once APP_ROOT . '/app/repositories/ContentRepository.php';
require_once APP_ROOT . '/app/repositories/ProductRepository.php';
require_once APP_ROOT . '/app/repositories/DemoRequestRepository.php';
require_once APP_ROOT . '/app/repositories/AffiliateRepository.php';
require_once APP_ROOT . '/app/repositories/ParticipantRepository.php';
require_once APP_ROOT . '/app/repositories/CommissionRepository.php';
require_once APP_ROOT . '/app/repositories/StaffDashboardRepository.php';
require_once APP_ROOT . '/app/repositories/KeygenRepository.php';
require_once APP_ROOT . '/app/services/AuthService.php';
require_once APP_ROOT . '/app/services/MembershipFiles.php';
require_once APP_ROOT . '/app/services/PrivateFiles.php';
require_once APP_ROOT . '/app/services/HtmlSanitizer.php';
require_once APP_ROOT . '/app/services/LoginRateLimiter.php';
require_once APP_ROOT . '/app/services/MembershipLicenseService.php';
require_once APP_ROOT . '/app/services/SmtpMailer.php';
