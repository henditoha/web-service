<?php

declare(strict_types=1);

require_once APP_ROOT . '/config.php';
Session::start();
Csrf::token();

function membershipPasswordResetBaseUrl(): string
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

    $host = strtolower((string)($_SERVER['SERVER_NAME'] ?? 'localhost'));
    if (!in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
        throw new RuntimeException('APP_BASE_URL harus diatur untuk mengirim tautan reset dari server publik.');
    }
    if ($host === '::1') {
        $host = '[::1]';
    }
    $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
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

    return $scheme . '://' . $host . $path;
}

$repository = new MembershipRepository(getDbConnection());
$requestToken = $_GET['token'] ?? $_POST['token'] ?? '';
$token = is_string($requestToken) ? trim($requestToken) : '';
$tokenHash = preg_match('/\A[a-f0-9]{64}\z/', $token) === 1
    ? hash('sha256', $token)
    : '';
$isResetMode = $token !== '';
$tokenValid = $tokenHash !== '' && $repository->isPasswordResetTokenValid($tokenHash);
$error = '';
$message = '';
$resetCompleted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validateRequest()) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.';
    } elseif (!$isResetMode) {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (Validator::email($email)) {
            try {
                $member = $repository->findMemberByResetEmail($email);
                if ($member !== null) {
                    $plainToken = bin2hex(random_bytes(32));
                    if ($repository->createPasswordResetToken(
                        (int)$member['id'],
                        hash('sha256', $plainToken)
                    )) {
                        $resetUrl = membershipPasswordResetBaseUrl()
                            . '/membership_password_reset.php?token=' . rawurlencode($plainToken);
                        (new SmtpMailer())->sendPasswordReset(
                            (string)$member['email'],
                            (string)$member['full_name'],
                            $resetUrl
                        );
                    }
                }
            } catch (RuntimeException $exception) {
                error_log('Membership password reset request failed: ' . $exception->getMessage());
            }
        }
        $message = 'Jika email tersebut terdaftar, tautan reset akan dikirim. Tautan berlaku selama 30 menit.';
    } else {
        try {
            $password = (string)($_POST['password'] ?? '');
            $passwordConfirmation = (string)($_POST['password_confirmation'] ?? '');
            if (!$tokenValid || $tokenHash === '') {
                throw new RuntimeException('Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.');
            }
            if (!Validator::strongPassword($password) || $password !== $passwordConfirmation) {
                throw new RuntimeException('Password minimal 8 karakter, memuat huruf besar, huruf kecil, karakter khusus, dan konfirmasi harus sama.');
            }

            $repository->resetMemberPassword($tokenHash, password_hash($password, PASSWORD_DEFAULT));
            $tokenValid = false;
            $resetCompleted = true;
            $message = 'Password berhasil diperbarui. Silakan login dengan password baru.';
        } catch (RuntimeException $exception) {
            $error = $exception instanceof PDOException
                ? 'Reset password tidak dapat diproses saat ini.'
                : $exception->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Lupa Password Anggota HPII</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-50 p-4 text-slate-800">
<main class="mx-auto my-16 max-w-md rounded-2xl border bg-white p-8 shadow-sm">
    <a class="text-sm font-semibold text-blue-700" href="membership_login.php">&larr; Kembali ke login</a>
    <h1 class="mt-5 text-3xl font-bold"><?= $isResetMode ? 'Atur Ulang Password' : 'Lupa Password' ?></h1>
    <?php if ($message !== ''): ?><p class="mt-4 rounded-lg bg-green-50 p-3 text-sm text-green-800"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <?php if ($resetCompleted): ?>
        <a class="mt-5 block w-full rounded-lg bg-blue-700 p-3 text-center font-bold text-white" href="membership_login.php">Login</a>
    <?php elseif (!$isResetMode): ?>
        <p class="mt-2 text-sm text-slate-600">Masukkan email akun Anda. Jika terdaftar, kami akan mengirim tautan reset yang berlaku 30 menit.</p>
        <form method="post" class="mt-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
            <label class="block text-sm font-semibold">Email
                <input name="email" type="email" required maxlength="190" autocomplete="email" class="mt-1 w-full rounded-lg border p-3">
            </label>
            <button class="w-full rounded-lg bg-blue-700 p-3 font-bold text-white">Kirim tautan reset</button>
        </form>
    <?php elseif ($tokenValid): ?>
        <p class="mt-2 text-sm text-slate-600">Password minimal 8 karakter dan harus memuat huruf besar, huruf kecil, serta karakter khusus.</p>
        <form method="post" class="mt-6 space-y-4" data-password-form>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <label class="block text-sm font-semibold">Password baru
                <div class="mt-1 flex rounded-lg border">
                    <input id="password" name="password" type="password" required minlength="8" pattern="(?=.*[A-Z])(?=.*[a-z])(?=.*[^A-Za-z0-9]).{8,}" title="Minimal 8 karakter, huruf besar, huruf kecil, dan karakter khusus." autocomplete="new-password" data-password-input class="w-full rounded-l-lg p-3">
                    <button type="button" data-password-toggle="password" class="px-3 text-sm font-semibold text-blue-700" aria-label="Tampilkan password" aria-pressed="false">Tampilkan</button>
                </div>
                <ul class="mt-2 space-y-1 text-xs font-normal">
                    <li data-password-rule="length"><span>Minimal 8 karakter</span> — <span data-rule-state>Belum dicek</span></li>
                    <li data-password-rule="uppercase"><span>Minimal 1 huruf besar (A-Z)</span> — <span data-rule-state>Belum dicek</span></li>
                    <li data-password-rule="lowercase"><span>Minimal 1 huruf kecil (a-z)</span> — <span data-rule-state>Belum dicek</span></li>
                    <li data-password-rule="special"><span>Minimal 1 karakter khusus</span> — <span data-rule-state>Belum dicek</span></li>
                </ul>
                <span class="mt-1 block text-xs font-normal text-slate-500" data-password-feedback role="status" aria-live="polite"></span>
            </label>
            <label class="block text-sm font-semibold">Ulangi password baru
                <div class="mt-1 flex rounded-lg border">
                    <input id="password-confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password" data-password-confirmation class="w-full rounded-l-lg p-3">
                    <button type="button" data-password-toggle="password-confirmation" class="px-3 text-sm font-semibold text-blue-700" aria-label="Tampilkan konfirmasi password" aria-pressed="false">Tampilkan</button>
                </div>
                <span class="mt-1 block text-xs font-normal text-slate-500" data-confirmation-status>Belum dicek</span>
            </label>
            <button class="w-full rounded-lg bg-blue-700 p-3 font-bold text-white">Simpan password baru</button>
        </form>
    <?php else: ?>
        <p class="mt-4 text-sm text-slate-600">Tautan reset tidak valid, sudah digunakan, atau kedaluwarsa.</p>
        <a class="mt-5 block w-full rounded-lg bg-blue-700 p-3 text-center font-bold text-white" href="membership_password_reset.php">Minta tautan baru</a>
    <?php endif; ?>
</main>
<script src="assets/password-validation.js" defer></script>
</body>
</html>
