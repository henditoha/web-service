<?php

declare(strict_types=1);

require_once APP_ROOT . '/config.php';
Session::start();
Csrf::token();

if (Session::has('membership_member_id')) {
    header('Location: membership_dashboard.php');
    exit();
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Csrf::validateRequest()) {
            throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');
        }
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        if (LoginRateLimiter::isBlocked('membership', $email)) {
            throw new RuntimeException('Terlalu banyak percobaan masuk. Silakan tunggu 15 menit.');
        }
        $member = (new MembershipRepository(getDbConnection()))->findMemberByEmail($email);
        if ($member === null || !password_verify($password, (string)$member['password_hash'])) {
            LoginRateLimiter::recordFailure('membership', $email);
            throw new RuntimeException('Email atau password tidak valid.');
        }

        LoginRateLimiter::clear('membership', $email);
        Session::regenerate();
        $_SESSION['membership_member_id'] = (int)$member['id'];
        header('Location: membership_dashboard.php');
        exit();
    } catch (Throwable $exception) {
        $error = $exception instanceof PDOException
            ? 'Login sementara tidak dapat diproses.'
            : $exception->getMessage();
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk Anggota HPII</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-50 p-4 text-slate-800">
<main class="mx-auto my-16 max-w-md rounded-2xl border bg-white p-8 shadow-sm">
    <a class="text-sm font-semibold text-blue-700" href="index.php">&larr; Beranda</a>
    <h1 class="mt-5 text-3xl font-bold">Portal Anggota</h1>
    <?php if (($_GET['registered'] ?? '') === '1'): ?><p class="mt-4 rounded-lg bg-green-50 p-3 text-sm text-green-800">Akun berhasil dibuat. Silakan login untuk melengkapi profil dan mengajukan upgrade Premium.</p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <form method="post" class="mt-6 space-y-4">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
        <label class="block text-sm font-semibold">Email
            <input name="email" type="email" required autocomplete="email" class="mt-1 w-full rounded-lg border p-3">
        </label>
        <label class="block text-sm font-semibold">Password
            <div class="mt-1 flex rounded-lg border">
                <input id="login-password" name="password" type="password" required autocomplete="current-password" class="w-full rounded-l-lg p-3">
                <button type="button" data-password-toggle="login-password" class="px-3 text-sm font-semibold text-blue-700" aria-label="Tampilkan password" aria-pressed="false">Tampilkan</button>
            </div>
        </label>
        <button class="w-full rounded-lg bg-blue-700 p-3 font-bold text-white">Masuk</button>
    </form>
    <p class="mt-5 text-sm">Belum punya akun? <a class="font-semibold text-blue-700" href="membership_register.php">Registrasi</a></p>
    <p class="mt-2 text-sm"><a class="font-semibold text-blue-700" href="membership_password_reset.php">Lupa password?</a></p>
</main>
<script>
document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.dataset.passwordToggle);
    if (!input) return;
    button.addEventListener('click', () => {
        const showPassword = input.type === 'password';
        input.type = showPassword ? 'text' : 'password';
        button.textContent = showPassword ? 'Sembunyikan' : 'Tampilkan';
        button.setAttribute('aria-pressed', String(showPassword));
    });
});
</script>
</body>
</html>
