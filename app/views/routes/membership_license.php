<?php

declare(strict_types=1);

require_once APP_ROOT . '/config.php';
Session::start();
$memberId = (int)Session::get('membership_member_id', 0);
if ($memberId === 0) {
    header('Location: membership_login.php');
    exit();
}
$repository = new MembershipRepository(getDbConnection());
$member = $repository->findMemberById($memberId);
if ($member === null || !(bool)$member['is_active']) {
    http_response_code(403);
    exit('Pembuatan lisensi hanya tersedia untuk anggota aktif.');
}
Csrf::token();
$apps = $repository->findActiveApps();
$error = '';
$license = '';
$selectedAppInput = $_POST['app_id'] ?? $_GET['app'] ?? 0;
$selectedAppValue = is_scalar($selectedAppInput)
    ? filter_var($selectedAppInput, FILTER_VALIDATE_INT)
    : false;
$selectedApp = $selectedAppValue === false ? 0 : (int)$selectedAppValue;
$membershipExpiresAt = new DateTimeImmutable(
    (string)$member['expires_at'],
    new DateTimeZone('Asia/Jakarta')
);
$membershipExpiryLabel = $membershipExpiresAt->format('d-m-Y H:i');
$selectedAppName = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Csrf::validateRequest()) {
            throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');
        }
        $appIdInput = $_POST['app_id'] ?? null;
        $appId = is_scalar($appIdInput)
            ? filter_var($appIdInput, FILTER_VALIDATE_INT)
            : false;
        $machineIdInput = $_POST['machine_id'] ?? '';
        if ($appId === false || !is_string($machineIdInput)) {
            throw new RuntimeException('Pilih aplikasi yang valid.');
        }
        $license = (new MembershipLicenseService($repository))->issue(
            $memberId,
            (int)$appId,
            $machineIdInput
        );
        $selectedApp = (int)$appId;
        foreach ($apps as $app) {
            if ((int)$app['id'] === $selectedApp) {
                $selectedAppName = (string)$app['name'];
                break;
            }
        }
    } catch (Throwable $exception) {
        $error = $exception instanceof PDOException
            ? 'Lisensi tidak dapat disimpan.'
            : $exception->getMessage();
    }
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Aktivasi Aplikasi</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-50 p-4 text-slate-800">
<main class="mx-auto my-10 max-w-2xl rounded-2xl border bg-white p-6 shadow-sm sm:p-9">
    <a class="font-semibold text-blue-700" href="membership_dashboard.php">&larr; Dashboard anggota</a>
    <h1 class="mt-5 text-3xl font-bold">Aktivasi Aplikasi</h1>
    <p class="mt-2 text-slate-600">Masukkan Machine ID yang ditampilkan aplikasi. Key dibuat untuk aplikasi tersebut dan mengikuti masa aktif keanggotaan Anda.</p>
    <div class="mt-5 rounded-lg border border-blue-100 bg-blue-50 p-4 text-sm text-blue-900">
        <span class="font-semibold">Keanggotaan aktif sampai:</span>
        <?= htmlspecialchars($membershipExpiryLabel, ENT_QUOTES, 'UTF-8') ?> WIB.
        Tanggal pada key (format YYYYMMDD) diambil otomatis dari masa keanggotaan.
    </div>
    <?php if ($error !== ''): ?><p class="mt-5 rounded-lg bg-red-50 p-4 text-red-800"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <?php if ($license !== ''): ?>
        <div class="mt-5 rounded-xl border border-green-200 bg-green-50 p-5">
            <p class="font-bold text-green-900">Key aktivasi untuk <?= htmlspecialchars($selectedAppName, ENT_QUOTES, 'UTF-8') ?></p>
            <p class="mt-1 text-sm text-green-800">Tanggal kedaluwarsa pada key: <?= htmlspecialchars($membershipExpiresAt->format('d-m-Y'), ENT_QUOTES, 'UTF-8') ?>.</p>
            <code class="mt-3 block break-all rounded bg-white p-4 text-sm"><?= htmlspecialchars($license, ENT_QUOTES, 'UTF-8') ?></code>
            <button type="button" class="mt-3 rounded-lg bg-green-800 px-4 py-2 font-semibold text-white" onclick="navigator.clipboard.writeText(<?= json_encode($license) ?>)">Salin lisensi</button>
        </div>
    <?php endif; ?>
    <?php if ($apps !== []): ?>
    <form method="post" class="mt-6 space-y-4">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
        <label class="block text-sm font-semibold">Aplikasi
            <select name="app_id" required class="mt-1 w-full rounded-lg border p-3">
                <?php foreach ($apps as $app): ?>
                    <option value="<?= (int)$app['id'] ?>" <?= $selectedApp === (int)$app['id'] ? 'selected' : '' ?>><?= htmlspecialchars($app['name'], ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="block text-sm font-semibold">Machine ID dari aplikasi
            <input name="machine_id" required minlength="8" maxlength="128" pattern="[A-Za-z0-9._:-]{8,128}" autocomplete="off" class="mt-1 w-full rounded-lg border p-3">
            <span class="mt-1 block text-xs font-normal text-slate-500">Masukkan persis seperti yang tampil di PC/server tempat aplikasi digunakan.</span>
        </label>
        <button class="w-full rounded-lg bg-blue-700 p-3 font-bold text-white">Buat / perbarui key aktivasi</button>
    </form>
    <?php else: ?>
        <p class="mt-5 rounded-lg bg-amber-50 p-4 text-amber-800">Belum ada aplikasi yang tersedia untuk lisensi.</p>
    <?php endif; ?>
</main>
</body>
</html>
