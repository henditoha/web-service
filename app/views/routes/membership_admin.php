<?php

declare(strict_types=1);

require_once APP_ROOT . '/config.php';
Session::start();
Session::requireRole(['admin']);
Csrf::token();

$repository = new MembershipRepository(getDbConnection());
$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Csrf::validateRequest()) {
            throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');
        }

        $action = (string)($_POST['action'] ?? '');
        if ($action === 'save_plan') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $name = trim((string)($_POST['name'] ?? ''));
            $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
            $days = filter_var($_POST['duration_days'] ?? null, FILTER_VALIDATE_INT);
            $expiryMode = (string)($_POST['expiry_mode'] ?? '');
            $fixedExpiresOn = trim((string)($_POST['fixed_expires_on'] ?? ''));
            $instructions = trim((string)($_POST['payment_instructions'] ?? ''));
            $active = isset($_POST['is_active']);
            if ($id === false || $price === false || $price < 0 || $days === false || $days < 0
                || !in_array($expiryMode, ['duration', 'fixed_date'], true)
                || !Validator::requiredText($name, 120)
                || ($active && ($price <= 0 || $instructions === ''
                    || ($expiryMode === 'duration' && $days <= 0)
                    || ($expiryMode === 'fixed_date' && (!Validator::date($fixedExpiresOn)
                        || $fixedExpiresOn < date('Y-m-d')))))
            ) {
                throw new RuntimeException('Paket aktif wajib memiliki nama, tarif, aturan kedaluwarsa, dan instruksi transfer yang valid.');
            }
            $repository->savePlan(
                (int)$id,
                $name,
                (float)$price,
                $expiryMode,
                (int)$days,
                $expiryMode === 'fixed_date' ? $fixedExpiresOn : null,
                $instructions,
                $active
            );
            $message = 'Paket keanggotaan diperbarui.';
        } elseif ($action === 'save_app') {
            $appId = filter_var($_POST['app_id'] ?? 0, FILTER_VALIDATE_INT);
            $name = trim((string)($_POST['name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $appUrl = trim((string)($_POST['app_url'] ?? ''));
            $validatedAppUrl = Validator::productLink($appUrl);
            $urlParts = parse_url($appUrl);
            if (!Validator::requiredText($name, 150) || mb_strlen($description) > 500
                || mb_strlen($appUrl) > 2048
                || $validatedAppUrl !== $appUrl
                || !is_array($urlParts)
                || isset($urlParts['user'])
                || isset($urlParts['pass'])
            ) {
                throw new RuntimeException('Nama aplikasi, deskripsi, atau tautan aplikasi tidak valid. Gunakan URL HTTP/HTTPS yang sah.');
            }
            $existingApp = $appId ? $repository->findApp((int)$appId, false) : null;
            if ($appId && $existingApp === null) {
                throw new RuntimeException('Aplikasi tidak ditemukan.');
            }
            if ($existingApp === null) {
                $repository->createApp($name, $description, $appUrl);
            } else {
                $repository->updateAppDetails((int)$appId, $name, $description, $appUrl);
            }
            $message = 'Tautan aplikasi berhasil disimpan.';
        } elseif ($action === 'toggle_app') {
            $appId = filter_var($_POST['app_id'] ?? null, FILTER_VALIDATE_INT);
            if ($appId === false) {
                throw new RuntimeException('ID aplikasi tidak valid.');
            }
            $repository->setAppActive((int)$appId, ($_POST['active'] ?? '') === '1');
            $message = 'Status aplikasi diperbarui.';
        } else {
            throw new RuntimeException('Aksi tidak dikenali.');
        }
    } catch (Throwable $exception) {
        $error = $exception instanceof PDOException
            ? 'Perubahan tidak dapat disimpan ke database.'
            : $exception->getMessage();
    }
}

$plans = $repository->findPlansForAdmin();
$apps = $repository->findAppsForAdmin();
$fullName = (string)Session::get('full_name', 'Pengguna');
$userRole = (string)Session::get('role', 'admin');
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Keanggotaan Berbayar | Admin HPII</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-slate-50 text-slate-800 flex h-screen overflow-hidden">
<button id="sidebarOverlay" type="button" onclick="toggleSidebar()" aria-label="Tutup Sidebar" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden transition-opacity"></button>
<?php
$adminPageTitle = 'Keanggotaan';
include_once APP_ROOT . '/app/views/partials/sidebar.php';
?>
<div class="flex-1 flex flex-col min-w-0 overflow-hidden">
    <?php include APP_ROOT . '/app/views/partials/admin_header.php'; ?>
    <main class="flex-1 overflow-y-auto bg-slate-50 p-4 sm:p-6 lg:p-8">
        <div class="max-w-7xl mx-auto space-y-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h2 class="text-3xl font-bold">Pengelolaan Keanggotaan</h2><p class="mt-1 text-slate-600">Kelola paket, anggota, aplikasi, dan konfirmasi pembayaran.</p></div>
        <div class="flex flex-wrap gap-2">
            <a href="membership_members.php" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Daftar anggota</a>
            <a href="membership_approvals.php" class="rounded-lg border bg-white px-4 py-2 text-sm font-semibold">Approval pembayaran</a>
            <a href="index.php" class="rounded-lg border bg-white px-4 py-2 text-sm font-semibold">Lihat situs</a>
        </div>
    </div>
    <?php if ($message !== ''): ?><p class="rounded-lg bg-green-50 p-4 text-green-800"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="rounded-lg bg-red-50 p-4 text-red-800"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>

    <section class="rounded-2xl border bg-white p-6">
        <h2 class="text-xl font-bold">Paket dan instruksi pembayaran</h2>
        <p class="mt-1 text-sm text-slate-600">Paket dapat menggunakan durasi dari tanggal persetujuan atau tanggal kedaluwarsa tetap. Paket baru nonaktif hingga pengaturan lengkap.</p>
        <div class="mt-5 grid gap-5 lg:grid-cols-2">
        <?php foreach ($plans as $plan): ?>
            <form method="post" class="space-y-3 rounded-xl border p-4">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="save_plan">
                <input type="hidden" name="id" value="<?= (int)$plan['id'] ?>">
                <p class="font-bold"><?= $plan['category'] === 'institution' ? 'Paket Institusi' : 'Paket Pribadi' ?></p>
                <label class="block text-sm font-semibold">Nama paket
                    <input name="name" maxlength="120" required value="<?= htmlspecialchars($plan['name'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border p-2.5">
                </label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block text-sm font-semibold">Tarif (rupiah)
                        <input name="price" type="number" min="0" step="1000" required value="<?= htmlspecialchars((string)$plan['price'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border p-2.5">
                    </label>
                    <label class="block text-sm font-semibold">Jenis kedaluwarsa
                        <select name="expiry_mode" class="mt-1 w-full rounded-lg border p-2.5">
                            <option value="duration" <?= $plan['expiry_mode'] === 'duration' ? 'selected' : '' ?>>Durasi dari persetujuan</option>
                            <option value="fixed_date" <?= $plan['expiry_mode'] === 'fixed_date' ? 'selected' : '' ?>>Tanggal tetap</option>
                        </select>
                    </label>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block text-sm font-semibold">Masa aktif (hari; untuk durasi)
                        <input name="duration_days" type="number" min="0" max="3650" required value="<?= (int)$plan['duration_days'] ?>" class="mt-1 w-full rounded-lg border p-2.5">
                    </label>
                    <label class="block text-sm font-semibold">Tanggal berakhir (untuk tanggal tetap)
                        <input name="fixed_expires_on" type="date" value="<?= htmlspecialchars((string)($plan['fixed_expires_on'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border p-2.5">
                    </label>
                </div>
                <label class="block text-sm font-semibold">Instruksi transfer
                    <textarea name="payment_instructions" rows="3" class="mt-1 w-full rounded-lg border p-2.5"><?= htmlspecialchars($plan['payment_instructions'], ENT_QUOTES, 'UTF-8') ?></textarea>
                </label>
                <label class="flex items-center gap-2 text-sm font-semibold">
                    <input type="checkbox" name="is_active" value="1" <?= (int)$plan['is_active'] === 1 ? 'checked' : '' ?>> Aktifkan paket untuk registrasi
                </label>
                <button class="rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white">Simpan paket</button>
            </form>
        <?php endforeach; ?>
        </div>
    </section>

    <section class="rounded-2xl border bg-white p-6">
        <h2 class="text-xl font-bold">Aplikasi anggota</h2>
        <p class="mt-1 text-sm text-slate-600">Simpan tautan aplikasi. Tautan hanya tersedia bagi anggota dengan keanggotaan aktif.</p>
        <form method="post" class="mt-4 grid gap-3 rounded-xl border p-4 md:grid-cols-2">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="save_app">
            <label class="block text-sm font-semibold">Nama aplikasi
                <input name="name" maxlength="150" required class="mt-1 w-full rounded-lg border p-2.5">
            </label>
            <label class="block text-sm font-semibold">Deskripsi
                <input name="description" maxlength="500" class="mt-1 w-full rounded-lg border p-2.5">
            </label>
            <label class="block text-sm font-semibold md:col-span-2">Tautan aplikasi
                <input name="app_url" type="url" maxlength="2048" placeholder="https://..." required class="mt-1 block w-full rounded-lg border p-2.5">
            </label>
            <button class="w-fit rounded-lg bg-blue-700 px-4 py-2.5 font-semibold text-white">Tambah aplikasi</button>
        </form>
        <div class="mt-4 space-y-3">
        <?php foreach ($apps as $app): ?>
            <div class="rounded-xl border p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-bold"><?= htmlspecialchars($app['name'], ENT_QUOTES, 'UTF-8') ?> <?= (int)$app['is_active'] === 1 ? '<span class="text-sm text-green-700">Aktif</span>' : '<span class="text-sm text-slate-500">Nonaktif</span>' ?></p>
                        <p class="text-sm text-slate-600"><?= htmlspecialchars($app['description'], ENT_QUOTES, 'UTF-8') ?></p>
                        <?php if (!empty($app['app_url'])): ?>
                            <a class="mt-1 inline-block break-all text-sm text-blue-700 underline" href="<?= htmlspecialchars($app['app_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars($app['app_url'], ENT_QUOTES, 'UTF-8') ?></a>
                        <?php else: ?>
                            <span class="mt-1 inline-block text-xs text-slate-500">Aplikasi lama berupa berkas</span>
                        <?php endif; ?>
                    </div>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="toggle_app">
                        <input type="hidden" name="app_id" value="<?= (int)$app['id'] ?>">
                        <input type="hidden" name="active" value="<?= (int)$app['is_active'] === 1 ? '0' : '1' ?>">
                        <button class="rounded-lg border px-3 py-2 text-sm font-semibold"><?= (int)$app['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                    </form>
                </div>
                <details class="mt-3"><summary class="cursor-pointer text-sm font-semibold text-blue-700">Edit tautan aplikasi</summary>
                    <form method="post" class="mt-3 grid gap-3 md:grid-cols-2">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="save_app">
                        <input type="hidden" name="app_id" value="<?= (int)$app['id'] ?>">
                        <label class="block text-sm font-semibold">Nama aplikasi
                            <input name="name" maxlength="150" required value="<?= htmlspecialchars($app['name'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border p-2">
                        </label>
                        <label class="block text-sm font-semibold">Deskripsi
                            <input name="description" maxlength="500" value="<?= htmlspecialchars($app['description'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border p-2">
                        </label>
                        <label class="block text-sm font-semibold md:col-span-2">Tautan aplikasi
                            <input name="app_url" type="url" maxlength="2048" required value="<?= htmlspecialchars((string)($app['app_url'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="https://..." class="mt-1 w-full rounded-lg border p-2.5">
                        </label>
                        <button class="w-fit rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white">Simpan perubahan</button>
                    </form>
                </details>
            </div>
        <?php endforeach; ?>
        <?php if ($apps === []): ?><p class="rounded-lg bg-slate-50 p-4 text-slate-600">Belum ada aplikasi untuk diunduh.</p><?php endif; ?>
        </div>
    </section>

</div>
    </main>
</div>
<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('-translate-x-full');
    document.getElementById('sidebarOverlay').classList.toggle('hidden');
}
</script>
</body>
</html>
