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
            throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.');
        }

        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $passwordConfirmation = (string)($_POST['password_confirmation'] ?? '');
        if (!Validator::requiredText($fullName, 180)
            || !Validator::email($email)
            || !Validator::strongPassword($password)
            || $password !== $passwordConfirmation
        ) {
            throw new RuntimeException('Periksa nama dan email. Password minimal 8 karakter, memuat huruf besar, huruf kecil, karakter khusus, dan konfirmasi harus sama.');
        }

        $repository = new MembershipRepository(getDbConnection());
        if ($repository->findMemberByEmail($email) !== null) {
            throw new RuntimeException('Email tersebut sudah terdaftar. Silakan masuk.');
        }
        $repository->createMemberAccount($fullName, $email, $password);
        header('Location: membership_login.php?registered=1');
        exit();
    } catch (Throwable $exception) {
        $error = $exception instanceof PDOException
            ? 'Registrasi akun gagal disimpan. Periksa apakah email sudah terdaftar.'
            : $exception->getMessage();
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registrasi Akun HPII</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>.site-nav { font-family: 'DM Sans', sans-serif; }</style>
</head>
<body class="flex min-h-screen flex-col bg-slate-50 text-slate-800">
<?php $currentPublicPage = 'keanggotaan'; include APP_ROOT . '/app/views/partials/public_nav.php'; ?>
<main class="mx-auto my-12 w-[calc(100%-2rem)] max-w-md rounded-2xl border bg-white p-8 shadow-sm">
    <a class="text-sm font-semibold text-blue-700" href="index.php">&larr; Beranda</a>
    <h1 class="mt-5 text-3xl font-bold">Registrasi Akun</h1>
    <p class="mt-2 text-slate-600">Buat akun terlebih dahulu. Setelah login, lengkapi profil dan ajukan upgrade Premium.</p>
    <?php if ($error !== ''): ?><p class="mt-5 rounded-lg bg-red-50 p-3 text-sm text-red-700"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <form class="mt-6 space-y-4" method="post" data-password-form>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
        <label class="block text-sm font-semibold">Nama lengkap
            <input name="full_name" required maxlength="180" autocomplete="name" class="mt-1 w-full rounded-lg border p-3">
        </label>
        <label class="block text-sm font-semibold">Email
            <input name="email" type="email" required maxlength="190" autocomplete="email" class="mt-1 w-full rounded-lg border p-3">
        </label>
        <label class="block text-sm font-semibold">Password
            <span class="font-normal text-slate-500">Penuhi semua syarat berikut:</span>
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
        <label class="block text-sm font-semibold">Konfirmasi password
            <div class="mt-1 flex rounded-lg border">
                <input id="password-confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password" data-password-confirmation class="w-full rounded-l-lg p-3">
                <button type="button" data-password-toggle="password-confirmation" class="px-3 text-sm font-semibold text-blue-700" aria-label="Tampilkan konfirmasi password" aria-pressed="false">Tampilkan</button>
            </div>
            <span class="mt-1 block text-xs font-normal text-slate-500" data-confirmation-status>Belum dicek</span>
        </label>
        <button class="w-full rounded-lg bg-blue-700 p-3 font-bold text-white hover:bg-blue-800">Buat akun</button>
    </form>
    <p class="mt-5 text-sm text-slate-600">Sudah punya akun? <a class="font-semibold text-blue-700" href="membership_login.php">Masuk</a></p>
</main>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const button = document.getElementById('menu-toggle');
        const menu = document.getElementById('mobile-menu');
        const icon = document.getElementById('menu-icon');

        if (!button || !menu || !icon) return;

        button.addEventListener('click', function() {
            const isExpanded = button.getAttribute('aria-expanded') === 'true';
            menu.classList.toggle('max-h-0', isExpanded);
            menu.classList.toggle('opacity-0', isExpanded);
            menu.classList.toggle('max-h-[500px]', !isExpanded);
            menu.classList.toggle('opacity-100', !isExpanded);
            button.setAttribute('aria-expanded', String(!isExpanded));
            icon.innerHTML = isExpanded
                ? '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16m-7 6h7"></path>'
                : '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>';
        });
    });
</script>
<script src="assets/password-validation.js" defer></script>
</body>
</html>
