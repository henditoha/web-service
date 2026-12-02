<?php

declare(strict_types=1);

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com https://cdnjs.cloudflare.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com; img-src 'self' data:");

define('DB_HOST', Env::required('DB_HOST'));
define('DB_PORT', Env::required('DB_PORT'));
define('DB_NAME', Env::required('DB_NAME'));
define('DB_USER', Env::required('DB_USER'));
define('DB_PASS', Env::get('DB_PASS', ''));

define('USER_API', Env::required('USER_API'));
define('PASSWORD_API', Env::required('PASSWORD_API'));
define('APP_ENCRYPTION_KEY', Env::required('APP_ENCRYPTION_KEY'));

define('SMTP_HOST', Env::required('SMTP_HOST'));
define('SMTP_PORT', (int)Env::required('SMTP_PORT'));
define('SMTP_USER', Env::required('SMTP_USER'));
define('SMTP_PASS', Env::required('SMTP_PASS'));
define('SMTP_FROM', Env::required('SMTP_FROM'));
define('SMTP_NAME', Env::required('SMTP_NAME'));

function appBaseUrl(): string
{
    $configured = Env::get('APP_BASE_URL');
    if ($configured !== null) {
        $parts = parse_url($configured);
        if (!is_array($parts)
            || filter_var($configured, FILTER_VALIDATE_URL) === false
            || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || preg_match('/[\r\n]/', $configured)
        ) {
            throw new RuntimeException('APP_BASE_URL harus berupa URL dasar HTTP atau HTTPS yang valid.');
        }

        return rtrim($configured, '/');
    }

    $host = strtolower((string)($_SERVER['SERVER_NAME'] ?? ''));
    if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
        $documentRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
        $appRoot = realpath(APP_ROOT);
        $path = '';
        if ($documentRoot !== false && $appRoot !== false) {
            $rootPrefix = rtrim($documentRoot, '\\/') . DIRECTORY_SEPARATOR;
            if (stripos($appRoot, $rootPrefix) === 0) {
                $relativePath = substr($appRoot, strlen($rootPrefix));
                $path = '/' . trim(str_replace('\\', '/', $relativePath), '/');
            }
        }
        $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
        return $scheme . '://' . ($host === '::1' ? '[::1]' : $host) . $path;
    }

    return 'https://hpiibanten.org';
}

function getDbConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    try {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        return $pdo;
    } catch (PDOException $e) {
        error_log('Database Connection Error: ' . $e->getMessage());
        throw new RuntimeException('Koneksi sistem gagal.');
    }
}

function encryptId($id): string
{
    if (!is_scalar($id) || !ctype_digit((string)$id) || (int)$id < 1) {
        throw new InvalidArgumentException('ID harus berupa bilangan bulat positif.');
    }

    $method = 'aes-256-gcm';
    $key = hash('sha256', APP_ENCRYPTION_KEY, true);
    $iv = random_bytes(openssl_cipher_iv_length($method));
    $tag = '';
    $encrypted = openssl_encrypt((string)$id, $method, $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($encrypted === false || strlen($tag) !== 16) {
        throw new RuntimeException('ID tidak dapat diamankan.');
    }
    $payload = base64_encode($iv . $tag . $encrypted);

    return 'v2.' . rtrim(strtr($payload, '+/', '-_'), '=');
}

function decryptId($hash, bool $allowLegacyPublicId = false): ?int
{
    if (!is_string($hash) || $hash === '') {
        return null;
    }

    $key = hash('sha256', APP_ENCRYPTION_KEY, true);
    $authenticated = str_starts_with($hash, 'v2.');
    if (!$authenticated && !$allowLegacyPublicId) {
        return null;
    }
    if ($authenticated) {
        $hash = substr($hash, 3);
        if (preg_match('/\A[A-Za-z0-9_-]+\z/', $hash) !== 1) {
            return null;
        }
    }
    $hash = strtr($hash, '-_', '+/');
    $padding = strlen($hash) % 4;
    if ($padding) {
        $hash .= str_repeat('=', 4 - $padding);
    }

    $decoded = base64_decode($hash, true);
    if ($decoded === false) {
        return null;
    }

    $method = $authenticated ? 'aes-256-gcm' : 'AES-256-CBC';
    $ivLength = openssl_cipher_iv_length($method);
    if (strlen($decoded) <= $ivLength + ($authenticated ? 16 : 0)) {
        return null;
    }
    $iv = substr($decoded, 0, $ivLength);
    if ($authenticated) {
        $tag = substr($decoded, $ivLength, 16);
        $encryptedData = substr($decoded, $ivLength + 16);
        $decrypted = openssl_decrypt($encryptedData, $method, $key, OPENSSL_RAW_DATA, $iv, $tag);
    } else {
        $encryptedData = substr($decoded, $ivLength);
        $decrypted = openssl_decrypt($encryptedData, $method, $key, OPENSSL_RAW_DATA, $iv);
    }

    if (!is_string($decrypted) || !ctype_digit($decrypted)) {
        return null;
    }
    $id = (int)$decrypted;
    return $id > 0 ? $id : null;
}
