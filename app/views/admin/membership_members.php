<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/config.php';
Session::start();
Session::requireRole(['admin']);

$searchInput = $_GET['q'] ?? '';
$search = is_string($searchInput) ? mb_substr(trim($searchInput), 0, 100) : '';
$membershipTypeInput = $_GET['membership_type'] ?? '';
$membershipType = is_string($membershipTypeInput) ? $membershipTypeInput : '';
$statusInput = $_GET['status'] ?? '';
$status = is_string($statusInput) ? $statusInput : '';
if (!in_array($membershipType, ['', 'free', 'premium_personal', 'premium_institution'], true)) {
    $membershipType = '';
}
if (!in_array($status, ['', 'active', 'expired', 'pending', 'suspended'], true)) {
    $status = '';
}

$pageSize = 50;
$pageInput = $_GET['page'] ?? 1;
$requestedPage = is_scalar($pageInput) ? filter_var($pageInput, FILTER_VALIDATE_INT) : false;
$page = $requestedPage === false ? 1 : max(1, (int)$requestedPage);
$repository = new MembershipRepository(getDbConnection());
$provinceOptions = $repository->findRegionOptions('0');
$provinceInput = $_GET['province'] ?? '';
$province = is_string($provinceInput) ? $provinceInput : '';
if (!in_array($province, array_column($provinceOptions, 'region_code'), true)) {
    $province = '';
}
$cityOptions = $province !== '' ? $repository->findRegionOptions($province) : [];
$cityInput = $_GET['city'] ?? '';
$city = is_string($cityInput) ? $cityInput : '';
if (!in_array($city, array_column($cityOptions, 'region_code'), true)) {
    $city = '';
}
$totalMembers = $repository->countMembersForAdmin($search, $membershipType, $status, $province, $city);
$totalPages = max(1, (int)ceil($totalMembers / $pageSize));
$page = min($page, $totalPages);
$members = $repository->searchMembersForAdmin(
    $search,
    $membershipType,
    $status,
    $province,
    $city,
    $pageSize,
    ($page - 1) * $pageSize
);
$regionPaths = $repository->findRegionPaths(array_column($members, 'region_code'));
$query = array_filter([
    'q' => $search,
    'membership_type' => $membershipType,
    'status' => $status,
    'province' => $province,
    'city' => $city,
], static fn(string $value): bool => $value !== '');
$previousUrl = 'membership_members.php?' . http_build_query($query + ['page' => max(1, $page - 1)]);
$nextUrl = 'membership_members.php?' . http_build_query($query + ['page' => min($totalPages, $page + 1)]);
$fullName = (string)Session::get('full_name', 'Pengguna');
$userRole = (string)Session::get('role', 'admin');
$adminPageTitle = 'Daftar Anggota';
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Daftar Anggota | Admin HPII</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-slate-50 text-slate-800 flex h-screen overflow-hidden">
<button id="sidebarOverlay" type="button" onclick="toggleSidebar()" aria-label="Tutup Sidebar" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden transition-opacity"></button>
<?php include_once dirname(__DIR__) . '/partials/sidebar.php'; ?>
<div class="flex-1 flex flex-col min-w-0 overflow-hidden">
    <?php include dirname(__DIR__) . '/partials/admin_header.php'; ?>
    <main class="flex-1 overflow-y-auto bg-slate-50 p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><p class="text-sm text-slate-500">Manajemen Keanggotaan</p><h2 class="mt-1 text-3xl font-bold">Daftar Anggota</h2></div>
        <div class="flex flex-wrap gap-2">
            <a href="membership_approvals.php" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white">Approval pembayaran</a>
            <a href="membership_admin.php" class="rounded-lg border bg-white px-4 py-2 text-sm font-semibold">Pengelolaan Keanggotaan</a>
        </div>
    </div>

    <section class="rounded-2xl border bg-white p-5">
        <form method="get" class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
            <label class="text-sm font-semibold md:col-span-2">Cari nama, email, institusi, atau WhatsApp
                <input name="q" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" maxlength="100" class="mt-1 w-full rounded-lg border p-3">
            </label>
            <label class="text-sm font-semibold">Provinsi
                <select name="province" onchange="this.form.submit()" class="mt-1 w-full rounded-lg border p-3">
                    <option value="">Semua provinsi</option>
                    <?php foreach ($provinceOptions as $option): ?>
                        <option value="<?= htmlspecialchars($option['region_code'], ENT_QUOTES, 'UTF-8') ?>" <?= $province === $option['region_code'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($option['region_name'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="text-sm font-semibold">Kota/Kabupaten
                <select name="city" <?= $province === '' ? 'disabled' : '' ?> class="mt-1 w-full rounded-lg border p-3 disabled:bg-slate-100">
                    <option value="">Semua kota/kabupaten</option>
                    <?php foreach ($cityOptions as $option): ?>
                        <option value="<?= htmlspecialchars($option['region_code'], ENT_QUOTES, 'UTF-8') ?>" <?= $city === $option['region_code'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($option['region_name'], ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="text-sm font-semibold">Jenis keanggotaan
                <select name="membership_type" class="mt-1 w-full rounded-lg border p-3">
                    <option value="">Semua jenis</option>
                    <option value="free" <?= $membershipType === 'free' ? 'selected' : '' ?>>Free</option>
                    <option value="premium_personal" <?= $membershipType === 'premium_personal' ? 'selected' : '' ?>>Premium pribadi</option>
                    <option value="premium_institution" <?= $membershipType === 'premium_institution' ? 'selected' : '' ?>>Premium institusi</option>
                </select>
            </label>
            <label class="text-sm font-semibold">Status
                <select name="status" class="mt-1 w-full rounded-lg border p-3">
                    <option value="">Semua status</option>
                    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Premium aktif</option>
                    <option value="expired" <?= $status === 'expired' ? 'selected' : '' ?>>Kedaluwarsa</option>
                    <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Belum Premium</option>
                    <option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>Ditangguhkan</option>
                </select>
            </label>
            <div class="flex gap-2 md:col-span-2 xl:col-span-4">
                <button class="rounded-lg bg-blue-700 px-5 py-2.5 font-semibold text-white">Filter</button>
                <a href="membership_members.php" class="rounded-lg border px-5 py-2.5 font-semibold">Reset</a>
            </div>
        </form>
    </section>

    <section class="overflow-hidden rounded-2xl border bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b p-5">
            <h2 class="text-lg font-bold"><?= number_format($totalMembers) ?> anggota ditemukan</h2>
            <p class="text-sm text-slate-500">Halaman <?= $page ?> dari <?= $totalPages ?></p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1250px] text-left text-sm">
                <thead class="bg-slate-50"><tr><th class="p-3">Nama / Email</th><th class="p-3">Kategori</th><th class="p-3">WhatsApp</th><th class="p-3">Alamat lengkap</th><th class="p-3">Jenis keanggotaan</th><th class="p-3">Status</th><th class="p-3">Kedaluwarsa</th></tr></thead>
                <tbody>
                <?php foreach ($members as $member): ?>
                    <?php
                    $addressParts = [];
                    $addressLine = trim((string)($member['address_line'] ?? ''));
                    if ($addressLine !== '') {
                        $addressParts[] = $addressLine;
                    }
                    $memberRegionCode = (string)($member['region_code'] ?? '');
                    $regionPath = $regionPaths[$memberRegionCode] ?? [];
                    if ($regionPath !== []) {
                        $addressParts[] = implode(', ', $regionPath);
                    }
                    $postalCode = trim((string)($member['postal_code'] ?? ''));
                    if ($postalCode !== '') {
                        $addressParts[] = 'Kode Pos ' . $postalCode;
                    }
                    $fullAddress = implode(', ', $addressParts);
                    $expired = $member['status'] === 'active'
                        && ($member['expires_at'] === null || strtotime((string)$member['expires_at']) <= time());
                    $membershipTypeLabels = [
                        'free' => 'Free',
                        'premium_personal' => 'Premium pribadi',
                        'premium_institution' => 'Premium institusi',
                    ];
                    $statusLabel = match (true) {
                        $member['status'] === 'suspended' => 'Ditangguhkan',
                        $member['status'] === 'pending' => 'Belum Premium',
                        $expired => 'Kedaluwarsa',
                        default => 'Premium aktif',
                    };
                    ?>
                    <tr class="border-t">
                        <td class="p-3"><?= htmlspecialchars($member['full_name'], ENT_QUOTES, 'UTF-8') ?><br><span class="text-slate-500"><?= htmlspecialchars($member['email'], ENT_QUOTES, 'UTF-8') ?></span>
                            <?php if ($member['category'] === 'institution' && !empty($member['institution_name'])): ?><br><span class="text-xs text-slate-500"><?= htmlspecialchars($member['institution_name'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                        </td>
                        <td class="p-3"><?= $member['category'] === 'institution' ? 'Institusi' : 'Pribadi' ?></td>
                        <td class="p-3"><?= htmlspecialchars($member['phone'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="p-3"><?= $fullAddress !== '' ? htmlspecialchars($fullAddress, ENT_QUOTES, 'UTF-8') : '<span class="text-slate-400">Belum dilengkapi</span>' ?></td>
                        <td class="p-3"><?= htmlspecialchars($membershipTypeLabels[$member['membership_type']] ?? 'Free', ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="p-3"><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="p-3"><?= $member['expires_at'] ? htmlspecialchars(date('d-m-Y H:i', strtotime($member['expires_at'])), ENT_QUOTES, 'UTF-8') : 'Belum ada' ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($members === []): ?><tr><td class="p-5 text-slate-500" colspan="7">Tidak ada anggota yang cocok dengan filter.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="flex justify-between border-t p-4">
            <?php if ($page > 1): ?><a href="<?= htmlspecialchars($previousUrl, ENT_QUOTES, 'UTF-8') ?>" class="rounded-lg border px-4 py-2 text-sm font-semibold">Sebelumnya</a><?php else: ?><span></span><?php endif; ?>
            <?php if ($page < $totalPages): ?><a href="<?= htmlspecialchars($nextUrl, ENT_QUOTES, 'UTF-8') ?>" class="rounded-lg border px-4 py-2 text-sm font-semibold">Berikutnya</a><?php endif; ?>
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
