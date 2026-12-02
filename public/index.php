<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/router.php';

$router = new Router();

$router->get('/health', static function (): void {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'status' => 'ok',
        'environment' => Env::get('APP_ENV', 'production'),
    ], JSON_UNESCAPED_SLASHES);
});

$legacyPages = [
    'acara_admin.php',
    'acara_list.php',
    'affiliator_daftar.php',
    'affiliator_laporan.php',
    'affiliator_view.php',
    'api_peserta.php',
    'cek_status.php',
    'content_action.php',
    'contents.php',
    'dashboard.php',
    'dashboard_affiliator.php',
    'dashboard_staff.php',
    'demo_action.php',
    'demo_request.php',
    'demo_view.php',
    'detail.php',
    'identitas_action.php',
    'identitas_admin.php',
    'index.php',
    'keygen.php',
    'login.php',
    'logout.php',
    'membership_register.php',
    'membership_login.php',
    'membership_password_reset.php',
    'membership_dashboard.php',
    'membership_logout.php',
    'membership_contents.php',
    'membership_admin.php',
    'membership_members.php',
    'membership_approvals.php',
    'membership_proof.php',
    'membership_app_download.php',
    'membership_license.php',
    'pembayaran_verif.php',
    'peserta_daftar.php',
    'product_action.php',
    'product_admin.php',
    'proof.php',
    'r.php',
    'update_nik.php',
    'user_action.php',
    'users.php',
];

$pageSources = [
    'dashboard.php' => 'app/views/admin/dashboard.php',
    'membership_members.php' => 'app/views/admin/membership_members.php',
];

foreach ($legacyPages as $page) {
    $sourceFile = $pageSources[$page] ?? 'app/views/routes/' . $page;
    $handler = static function () use ($page, $sourceFile): void {
        $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $pagePath = '/' . $page;
        $pagePosition = strrpos($requestPath, $pagePath);
        $isPagePath = $pagePosition !== false
            && ($requestPath[$pagePosition + strlen($pagePath)] ?? '/') === '/';
        $scriptName = $isPagePath
            ? substr($requestPath, 0, $pagePosition + strlen($pagePath))
            : rtrim($requestPath, '/') . $pagePath;

        $_SERVER['SCRIPT_NAME'] = $scriptName;
        $_SERVER['PHP_SELF'] = $scriptName;
        chdir(APP_ROOT);
        require APP_ROOT . '/' . $sourceFile;
    };

    $router->get('/' . $page, $handler);
    $router->post('/' . $page, $handler);
}

$router->dispatch();
