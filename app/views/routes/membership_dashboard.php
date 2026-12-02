<?php

declare(strict_types=1);

require_once APP_ROOT . '/config.php';
Session::start();
if (!Session::has('membership_member_id')) {
    header('Location: membership_login.php');
    exit();
}

$repository = new MembershipRepository(getDbConnection());
$memberId = (int)Session::get('membership_member_id');
$member = $repository->findMemberById($memberId);
if ($member === null) {
    Session::remove('membership_member_id');
    header('Location: membership_login.php');
    exit();
}

if (isset($_GET['regions'])) {
    header('Content-Type: application/json; charset=utf-8');
    $parentCode = $_GET['parent'] ?? '0';
    if (!is_string($parentCode) || strlen($parentCode) > 20) {
        http_response_code(400);
        echo json_encode(['error' => 'Kode wilayah tidak valid.']);
        exit();
    }
    try {
        echo json_encode(
            $repository->findRegionOptions($parentCode),
            JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
    } catch (Throwable $exception) {
        error_log('Failed to load membership region options: ' . $exception->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Data wilayah tidak dapat dimuat.']);
    }
    exit();
}

Csrf::token();
$message = '';
$error = '';
$issuedLicense = '';
$issuedAppId = 0;
$sectionNames = ['overview', 'profile', 'downloads', 'billing'];
$requestedSection = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['section'] ?? 'overview')
    : ($_GET['section'] ?? 'overview');
$activeSection = is_string($requestedSection) && in_array($requestedSection, $sectionNames, true)
    ? $requestedSection
    : 'overview';
$formMember = $member;
$postString = static function (string $key): string {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $proofPath = null;
    try {
        if (!Csrf::validateRequest()) {
            throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');
        }
        $action = $postString('action');
        if ($action === 'save_profile') {
            $category = $postString('category');
            $fullName = $postString('full_name');
            $institution = $postString('institution_name');
            $phone = $postString('phone');
            $gender = $postString('gender');
            $occupation = $postString('occupation');
            $institutionType = $postString('institution_type');
            $contactPosition = $postString('contact_position');
            $addressLine = $postString('address_line');
            $regionCode = $postString('region_code');
            $postalCode = $postString('postal_code');
            $formMember = array_merge($member, [
                'category' => $category,
                'full_name' => $fullName,
                'institution_name' => $institution,
                'phone' => $phone,
                'gender' => $gender,
                'occupation' => $occupation,
                'institution_type' => $institutionType,
                'contact_position' => $contactPosition,
                'address_line' => $addressLine,
                'region_code' => $regionCode,
                'postal_code' => $postalCode,
            ]);

            $validCategory = in_array($category, ['personal', 'institution'], true);
            $validPersonalData = $category !== 'personal'
                || (in_array($gender, ['Laki-laki', 'Perempuan', 'Lainnya'], true)
                    && Validator::requiredText($occupation, 120));
            $validInstitutionData = $category !== 'institution'
                || (Validator::requiredText($institution, 180)
                    && Validator::requiredText($institutionType, 120)
                    && Validator::requiredText($contactPosition, 120));
            if (!$validCategory
                || !Validator::requiredText($fullName, 180)
                || !Validator::whatsapp($phone)
                || !$validPersonalData
                || !$validInstitutionData
                || !Validator::requiredText($addressLine, 500)
                || strlen($postalCode) > 12
                || $regionCode === ''
                || strlen($regionCode) > 20
                || !$repository->isLeafRegion($regionCode)
            ) {
                throw new RuntimeException('Lengkapi biodata wajib dan pilih wilayah sampai tingkat paling akhir yang tersedia.');
            }

            $repository->updateMemberProfile(
                $memberId,
                $category,
                $fullName,
                $category === 'institution' ? $institution : null,
                $phone,
                $category === 'personal' ? $gender : null,
                $category === 'personal' ? $occupation : null,
                $category === 'institution' ? $institutionType : null,
                $category === 'institution' ? $contactPosition : null,
                $addressLine,
                $regionCode,
                $postalCode !== '' ? $postalCode : null
            );
            $message = 'Biodata berhasil disimpan.';
        } elseif ($action === 'submit_payment') {
            $planInput = $_POST['plan_id'] ?? null;
            $planId = is_scalar($planInput) ? filter_var($planInput, FILTER_VALIDATE_INT) : false;
            if ($planId === false
                || !isset($_FILES['proof']) || !is_array($_FILES['proof'])
                || !isset($_POST['confirm_payment'])
            ) {
                throw new RuntimeException('Pilih paket, unggah bukti pembayaran, dan konfirmasi pembayaran.');
            }
            $proofPath = MembershipFiles::saveProof($_FILES['proof']);
            $repository->createPayment($memberId, (int)$planId, $proofPath);
            $message = 'Konfirmasi pembayaran terkirim. Keanggotaan menunggu verifikasi admin.';
        } elseif ($action === 'issue_license') {
            $appInput = $_POST['app_id'] ?? null;
            $appId = is_scalar($appInput) ? filter_var($appInput, FILTER_VALIDATE_INT) : false;
            $machineId = $postString('machine_id');
            if ($appId === false || $machineId === '') {
                throw new RuntimeException('Pilih aplikasi dan masukkan Machine ID.');
            }
            $issuedLicense = (new MembershipLicenseService($repository))->issue(
                $memberId,
                (int)$appId,
                $machineId
            );
            $issuedAppId = (int)$appId;
            $activeSection = 'downloads';
        } else {
            throw new RuntimeException('Permintaan tidak valid.');
        }
    } catch (Throwable $exception) {
        if ($proofPath !== null) {
            $savedFile = MembershipFiles::absolutePath($proofPath);
            if ($savedFile !== null && is_file($savedFile) && !unlink($savedFile)) {
                error_log('Failed to remove an unassociated membership payment proof.');
            }
        }
        $error = $exception instanceof PDOException
            ? 'Permintaan tidak dapat diproses karena terjadi kesalahan database.'
            : $exception->getMessage();
    }
}

$member = $repository->findMemberById($memberId) ?? $member;
if ($message !== '') {
    $formMember = $member;
}
$plans = array_values(array_filter(
    $repository->findActivePlans(),
    static fn(array $plan): bool => $plan['category'] === $member['category']
));
$apps = $repository->findActiveApps();
$payments = $repository->findPaymentsForMember($memberId);
$isActive = (bool)$member['is_active'];
$profileCategory = (string)($formMember['category'] ?? $member['category']);
$profileComplete = trim((string)$member['full_name']) !== ''
    && trim((string)$member['phone']) !== ''
    && trim((string)($member['address_line'] ?? '')) !== ''
    && trim((string)($member['region_code'] ?? '')) !== ''
    && ($member['category'] === 'personal'
        ? trim((string)($member['gender'] ?? '')) !== ''
            && trim((string)($member['occupation'] ?? '')) !== ''
        : trim((string)($member['institution_name'] ?? '')) !== ''
            && trim((string)($member['institution_type'] ?? '')) !== ''
            && trim((string)($member['contact_position'] ?? '')) !== '');
$hasPendingPayment = count(array_filter(
    $payments,
    static fn(array $payment): bool => $payment['status'] === 'submitted'
)) > 0;
$regionCodeForForm = trim((string)($formMember['region_code'] ?? ''));
$regionPath = $regionCodeForForm !== ''
    ? $repository->findRegionPath($regionCodeForForm)
    : [];
$issuedAppName = '';
foreach ($apps as $app) {
    if ((int)$app['id'] === $issuedAppId) {
        $issuedAppName = (string)$app['name'];
        break;
    }
}
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$membershipExpiry = $member['expires_at']
    ? date('d-m-Y H:i', strtotime((string)$member['expires_at'])) . ' WIB'
    : 'Belum aktif';
$statusLabel = $isActive
    ? 'Premium aktif'
    : ($member['status'] === 'suspended'
        ? 'Ditangguhkan'
        : ($hasPendingPayment ? 'Menunggu aktivasi admin' : 'Akun reguler'));
$statusClass = $isActive
    ? 'bg-green-100 text-green-800'
    : ($member['status'] === 'suspended' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800');
$regionPathJson = json_encode(
    $regionPath,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
);
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard Anggota HPII</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Lora:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        .member-dashboard { background: #f5f3ed; color: #1d2b37; font-family: 'DM Sans', sans-serif; }
        .member-dashboard h1, .member-dashboard h2, .member-dashboard h3 { font-family: 'Lora', Georgia, serif; }
        #member-sidebar { background: #f5f3ed; color: #1d2b37; border-right: 1px solid #e4e1d8; box-shadow: none; }
        #member-sidebar > div:first-child { border-color: #e4e1d8; }
        #member-sidebar .border-t { border-color: #e4e1d8; }
        #member-sidebar #member-sidebar-close { color: #53616b; }
        #member-sidebar nav a { border-radius: 0; }
        #member-main > header { border-color: #e4e1d8; box-shadow: none; }
        #member-main main > section,
        #member-main main > section > article,
        #member-main main > section > a { border-color: #e4e1d8; border-radius: 0; box-shadow: none; }
        #member-main main .rounded-xl, #member-main main .rounded-lg, #member-main main .rounded-2xl { border-radius: 0; }
        #member-main main input, #member-main main select, #member-main main textarea { border-color: #d7d4cb; }
        #member-main main > section.member-welcome { background: #20394a; border-left: 4px solid #bd3437; }
    </style>
</head>
<body class="member-dashboard min-h-screen text-slate-800">
<div id="member-sidebar-overlay" class="fixed inset-0 z-30 hidden bg-slate-950/50 md:hidden"></div>
<aside id="member-sidebar" class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col text-slate-700 transition-all duration-200 md:translate-x-0">
    <div class="flex h-20 shrink-0 items-center gap-3 border-b border-slate-800 px-5">
        <img src="assets/logo-hpii.png" alt="Logo HPII" class="h-10 w-10 shrink-0 object-contain">
        <div class="sidebar-label min-w-0">
            <p class="font-bold text-slate-800">HPII Banten</p>
            <p class="text-xs text-slate-400">Portal Anggota</p>
        </div>
        <button id="member-sidebar-close" type="button" class="ml-auto rounded-lg p-2 hover:bg-white md:hidden" aria-label="Tutup menu">×</button>
    </div>
    <nav class="flex-1 space-y-2 overflow-y-auto p-3" aria-label="Menu anggota">
        <?php
        $menuItems = [
            'overview' => ['Ringkasan', 'RG'],
            'profile' => ['Biodata', 'BD'],
            'downloads' => ['Unduhan & Lisensi', 'UL'],
            'billing' => ['Tagihan & Masa Aktif', 'TM'],
        ];
        foreach ($menuItems as $key => [$label, $abbreviation]):
            $active = $activeSection === $key;
        ?>
            <a href="membership_dashboard.php?section=<?= $e($key) ?>"
               class="flex items-center gap-3 border-l-2 px-3 py-3 text-sm font-semibold transition <?= $active ? 'border-[#bd3437] bg-[#20394a] text-white' : 'border-transparent text-slate-600 hover:bg-white hover:text-slate-900' ?>">
                <span class="grid h-8 w-8 shrink-0 place-items-center bg-slate-200 text-xs font-bold text-slate-700"><?= $e($abbreviation) ?></span>
                <span class="sidebar-label"><?= $e($label) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="border-t border-slate-800 p-3">
        <form action="membership_logout.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= $e(Csrf::token()) ?>">
            <button class="flex w-full items-center gap-3 px-3 py-3 text-sm font-semibold text-slate-600 hover:bg-white hover:text-slate-900">
                <span class="grid h-8 w-8 shrink-0 place-items-center bg-slate-200 text-xs font-bold text-slate-700">KL</span>
                <span class="sidebar-label">Keluar</span>
            </button>
        </form>
        <p class="sidebar-label px-3 pt-3 text-center text-xs text-slate-500">&copy; <?= date('Y') ?> HPII Banten</p>
    </div>
</aside>

<div class="min-h-screen md:pl-64" id="member-main">
    <header class="sticky top-0 z-20 border-b bg-white/95 backdrop-blur">
        <div class="flex min-h-20 flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
            <div class="flex items-center gap-3">
                <button id="member-sidebar-open" type="button" class="border border-slate-300 p-2 md:hidden" aria-label="Buka menu">☰</button>
                <button id="member-sidebar-collapse" type="button" class="hidden border border-slate-300 p-2 text-sm md:inline-flex" aria-label="Ciutkan sidebar" title="Ciutkan sidebar">☰</button>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Dashboard Anggota</p>
                    <h1 class="text-lg font-bold"><?= $e($menuItems[$activeSection][0]) ?></h1>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <div class="max-w-36 text-right sm:max-w-56">
                    <p class="truncate text-sm font-semibold"><?= $e($member['full_name']) ?></p>
                    <p class="truncate text-xs text-slate-500"><?= $e($member['email']) ?></p>
                </div>
                <span class="rounded-full px-3 py-1.5 text-xs font-bold <?= $statusClass ?>"><?= $e($statusLabel) ?></span>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
        <?php if ($message !== ''): ?><div role="status" class="rounded-xl border border-green-200 bg-green-50 p-4 text-green-800"><?= $e($message) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-4 text-red-800"><?= $e($error) ?></div><?php endif; ?>

        <?php if ($activeSection === 'overview'): ?>
            <section class="member-welcome p-6 text-white sm:p-8">
                <p class="text-sm text-blue-100">Selamat datang,</p>
                <h2 class="mt-1 text-2xl font-bold"><?= $e($member['full_name']) ?></h2>
                <p class="mt-2 text-sm text-blue-100"><?= $member['category'] === 'institution' ? 'Anggota Institusi' : 'Anggota Pribadi' ?> · <?= $e($member['email']) ?></p>
                <div class="mt-5 flex flex-wrap items-center gap-3">
                    <span class="rounded-full bg-white/15 px-3 py-1.5 text-sm font-semibold"><?= $e($statusLabel) ?></span>
                    <span class="text-sm text-blue-100">Berlaku sampai: <?= $e($membershipExpiry) ?></span>
                </div>
            </section>
            <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <a href="membership_dashboard.php?section=profile" class="rounded-2xl border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow">
                    <p class="text-sm text-slate-500">Biodata</p>
                    <p class="mt-2 font-bold"><?= $profileComplete ? 'Lengkap' : 'Perlu dilengkapi' ?></p>
                </a>
                <a href="membership_dashboard.php?section=downloads" class="rounded-2xl border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow">
                    <p class="text-sm text-slate-500">Aplikasi</p>
                    <p class="mt-2 font-bold"><?= count($apps) ?> tersedia</p>
                </a>
                <a href="membership_dashboard.php?section=billing" class="rounded-2xl border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow">
                    <p class="text-sm text-slate-500">Tagihan</p>
                    <p class="mt-2 font-bold"><?= $hasPendingPayment ? 'Menunggu verifikasi' : 'Lihat tagihan' ?></p>
                </a>
                <a href="membership_dashboard.php?section=billing" class="rounded-2xl border bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow">
                    <p class="text-sm text-slate-500">Masa aktif</p>
                    <p class="mt-2 font-bold"><?= $e($membershipExpiry) ?></p>
                </a>
            </section>
            <?php if (!$profileComplete): ?>
                <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-amber-900">
                    Lengkapi biodata terlebih dahulu agar kategori dan informasi keanggotaan Anda akurat.
                    <a class="ml-1 font-bold underline" href="membership_dashboard.php?section=profile">Lengkapi biodata</a>
                </section>
            <?php endif; ?>

        <?php elseif ($activeSection === 'profile'): ?>
            <section class="rounded-2xl border bg-white p-5 shadow-sm sm:p-7">
                <div class="mb-6">
                    <h2 class="text-xl font-bold">Biodata Anggota</h2>
                    <p class="mt-1 text-sm text-slate-500">Isi data sesuai kategori keanggotaan. Alamat wilayah dipilih dari data region.</p>
                </div>
                <form method="post" class="grid gap-5 md:grid-cols-2">
                    <input type="hidden" name="csrf_token" value="<?= $e(Csrf::token()) ?>">
                    <input type="hidden" name="action" value="save_profile">
                    <input type="hidden" name="section" value="profile">
                    <label class="text-sm font-semibold">Kategori anggota
                        <select name="category" id="profile-category" required class="mt-1 w-full rounded-xl border p-3">
                            <option value="personal" <?= $profileCategory === 'personal' ? 'selected' : '' ?>>Pribadi</option>
                            <option value="institution" <?= $profileCategory === 'institution' ? 'selected' : '' ?>>Institusi</option>
                        </select>
                    </label>
                    <label class="text-sm font-semibold">Email
                        <input value="<?= $e($member['email']) ?>" readonly class="mt-1 w-full rounded-xl border bg-slate-50 p-3 text-slate-500">
                    </label>
                    <label class="text-sm font-semibold"><span id="name-label"><?= $profileCategory === 'institution' ? 'Nama penanggung jawab' : 'Nama lengkap' ?></span>
                        <input name="full_name" required maxlength="180" value="<?= $e($formMember['full_name']) ?>" class="mt-1 w-full rounded-xl border p-3">
                    </label>
                    <label class="text-sm font-semibold">WhatsApp
                        <input name="phone" required maxlength="32" autocomplete="tel" value="<?= $e($formMember['phone']) ?>" class="mt-1 w-full rounded-xl border p-3">
                    </label>
                    <div data-category-fields="personal" class="<?= $profileCategory === 'personal' ? '' : 'hidden' ?>">
                        <label class="block text-sm font-semibold">Jenis kelamin
                            <select name="gender" data-required-category="personal" class="mt-1 w-full rounded-xl border p-3">
                                <option value="">Pilih jenis kelamin</option>
                                <?php foreach (['Laki-laki', 'Perempuan', 'Lainnya'] as $genderOption): ?>
                                    <option value="<?= $e($genderOption) ?>" <?= ($formMember['gender'] ?? '') === $genderOption ? 'selected' : '' ?>><?= $e($genderOption) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <div data-category-fields="personal" class="<?= $profileCategory === 'personal' ? '' : 'hidden' ?>">
                        <label class="block text-sm font-semibold">Pekerjaan / profesi
                            <input name="occupation" data-required-category="personal" maxlength="120" value="<?= $e($formMember['occupation'] ?? '') ?>" class="mt-1 w-full rounded-xl border p-3">
                        </label>
                    </div>
                    <div data-category-fields="institution" class="<?= $profileCategory === 'institution' ? '' : 'hidden' ?>">
                        <label class="block text-sm font-semibold">Nama institusi
                            <input name="institution_name" data-required-category="institution" maxlength="180" value="<?= $e($formMember['institution_name'] ?? '') ?>" class="mt-1 w-full rounded-xl border p-3">
                        </label>
                    </div>
                    <div data-category-fields="institution" class="<?= $profileCategory === 'institution' ? '' : 'hidden' ?>">
                        <label class="block text-sm font-semibold">Jenis institusi
                            <input name="institution_type" data-required-category="institution" maxlength="120" value="<?= $e($formMember['institution_type'] ?? '') ?>" class="mt-1 w-full rounded-xl border p-3">
                        </label>
                    </div>
                    <div data-category-fields="institution" class="<?= $profileCategory === 'institution' ? '' : 'hidden' ?>">
                        <label class="block text-sm font-semibold">Jabatan penanggung jawab
                            <input name="contact_position" data-required-category="institution" maxlength="120" value="<?= $e($formMember['contact_position'] ?? '') ?>" class="mt-1 w-full rounded-xl border p-3">
                        </label>
                    </div>
                    <label class="text-sm font-semibold md:col-span-2">Alamat lengkap
                        <textarea name="address_line" required maxlength="500" rows="3" class="mt-1 w-full rounded-xl border p-3"><?= $e($formMember['address_line'] ?? '') ?></textarea>
                    </label>
                    <div class="md:col-span-2">
                        <p class="text-sm font-semibold">Wilayah</p>
                        <div id="region-selectors" class="mt-2 grid gap-3 sm:grid-cols-2"></div>
                        <input type="hidden" id="region-code" name="region_code" value="<?= $e($regionCodeForForm) ?>">
                        <p id="region-error" class="mt-2 text-sm text-red-700" role="status"></p>
                        <p class="mt-2 text-xs text-slate-500">Pilih wilayah berurutan sampai tingkat terakhir yang tersedia.</p>
                    </div>
                    <label class="text-sm font-semibold">Kode pos (opsional)
                        <input name="postal_code" maxlength="12" value="<?= $e($formMember['postal_code'] ?? '') ?>" class="mt-1 w-full rounded-xl border p-3">
                    </label>
                    <div class="flex items-end">
                        <button class="w-full rounded-xl bg-blue-700 p-3 font-bold text-white hover:bg-blue-800">Simpan biodata</button>
                    </div>
                </form>
            </section>
            <script type="application/json" id="region-path"><?= $regionPathJson ?: '[]' ?></script>

        <?php elseif ($activeSection === 'downloads'): ?>
            <?php if (!$isActive): ?>
                <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-amber-900">
                    Unduhan dan key aktivasi tersedia setelah keanggotaan Premium aktif.
                    <a class="ml-1 font-bold underline" href="membership_dashboard.php?section=billing">Lihat tagihan</a>
                </section>
            <?php else: ?>
                <section class="rounded-2xl border bg-white p-5 shadow-sm sm:p-7">
                    <div class="mb-5">
                        <h2 class="text-xl font-bold">Unduhan Aplikasi</h2>
                        <p class="mt-1 text-sm text-slate-500">Buka tautan aplikasi anggota. Akses tersedia selama keanggotaan aktif.</p>
                    </div>
                    <?php if ($apps !== []): ?>
                        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                            <?php foreach ($apps as $app): ?>
                                <article class="rounded-xl border p-4">
                                    <h3 class="font-bold"><?= $e($app['name']) ?></h3>
                                    <p class="mt-2 min-h-10 text-sm text-slate-600"><?= $e($app['description']) ?></p>
                                    <?php if (!empty($app['app_url'])): ?>
                                        <a class="mt-4 inline-flex rounded-lg bg-blue-700 px-4 py-2 text-sm font-bold text-white hover:bg-blue-800" href="<?= $e($app['app_url']) ?>" target="_blank" rel="noopener noreferrer">Buka aplikasi</a>
                                    <?php else: ?>
                                        <a class="mt-4 inline-flex rounded-lg bg-blue-700 px-4 py-2 text-sm font-bold text-white hover:bg-blue-800" href="membership_app_download.php?id=<?= (int)$app['id'] ?>">Unduh <?= $e($app['original_name']) ?></a>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="rounded-lg bg-slate-50 p-4 text-slate-600">Belum ada aplikasi yang tersedia.</p>
                    <?php endif; ?>
                </section>
                <section class="rounded-2xl border bg-white p-5 shadow-sm sm:p-7">
                    <div class="mb-5">
                        <h2 class="text-xl font-bold">Key Aktivasi</h2>
                        <p class="mt-1 text-sm text-slate-500">Key dibuat untuk Machine ID dan mengikuti tanggal kedaluwarsa keanggotaan.</p>
                    </div>
                    <?php if ($issuedLicense !== ''): ?>
                        <div class="mb-5 rounded-xl border border-green-200 bg-green-50 p-4">
                            <p class="font-bold text-green-900">Key untuk <?= $e($issuedAppName) ?></p>
                            <p class="mt-1 text-sm text-green-800">Tanggal kedaluwarsa: <?= $e(date('d-m-Y', strtotime((string)$member['expires_at']))) ?></p>
                            <code class="mt-3 block break-all rounded-lg bg-white p-4 text-sm"><?= $e($issuedLicense) ?></code>
                            <button type="button" id="copy-license" class="mt-3 rounded-lg bg-green-800 px-4 py-2 text-sm font-bold text-white">Salin key</button>
                        </div>
                    <?php endif; ?>
                    <?php if ($apps !== []): ?>
                        <form method="post" class="grid gap-4 md:grid-cols-2">
                            <input type="hidden" name="csrf_token" value="<?= $e(Csrf::token()) ?>">
                            <input type="hidden" name="action" value="issue_license">
                            <input type="hidden" name="section" value="downloads">
                            <label class="text-sm font-semibold">Aplikasi
                                <select name="app_id" required class="mt-1 w-full rounded-xl border p-3">
                                    <?php foreach ($apps as $app): ?>
                                        <option value="<?= (int)$app['id'] ?>" <?= $issuedAppId === (int)$app['id'] ? 'selected' : '' ?>><?= $e($app['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="text-sm font-semibold">Machine ID dari aplikasi
                                <input name="machine_id" required minlength="8" maxlength="128" pattern="[A-Za-z0-9._:-]{8,128}" autocomplete="off" class="mt-1 w-full rounded-xl border p-3">
                            </label>
                            <p class="text-xs text-slate-500 md:col-span-2">Masukkan Machine ID persis seperti yang ditampilkan aplikasi. Key menggunakan tanggal kedaluwarsa keanggotaan.</p>
                            <button class="rounded-xl bg-indigo-700 p-3 font-bold text-white hover:bg-indigo-800 md:col-span-2">Buat / perbarui key aktivasi</button>
                        </form>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

        <?php elseif ($activeSection === 'billing'): ?>
            <section class="grid gap-4 sm:grid-cols-3">
                <article class="rounded-2xl border bg-white p-5 shadow-sm">
                    <p class="text-sm text-slate-500">Status</p>
                    <p class="mt-2 font-bold"><?= $e($statusLabel) ?></p>
                </article>
                <article class="rounded-2xl border bg-white p-5 shadow-sm">
                    <p class="text-sm text-slate-500">Berlaku sampai</p>
                    <p class="mt-2 font-bold"><?= $e($membershipExpiry) ?></p>
                </article>
                <article class="rounded-2xl border bg-white p-5 shadow-sm">
                    <p class="text-sm text-slate-500">Tagihan tercatat</p>
                    <p class="mt-2 font-bold"><?= count($payments) ?> transaksi</p>
                </article>
            </section>
            <?php if (!$profileComplete): ?>
                <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-amber-900">
                    Lengkapi biodata sebelum mengirim pembayaran.
                    <a class="ml-1 font-bold underline" href="membership_dashboard.php?section=profile">Lengkapi biodata</a>
                </section>
            <?php elseif ($hasPendingPayment): ?>
                <section class="rounded-2xl border border-blue-200 bg-blue-50 p-5 text-blue-900">
                    Bukti pembayaran sudah diterima dan sedang menunggu verifikasi admin. Pengajuan baru dapat dikirim setelah pengajuan ini ditinjau.
                </section>
            <?php elseif ($plans !== []): ?>
                <section class="rounded-2xl border bg-white p-5 shadow-sm sm:p-7">
                    <h2 class="text-xl font-bold"><?= $isActive ? 'Perpanjang Keanggotaan' : 'Upgrade ke Premium' ?></h2>
                    <p class="mt-1 text-sm text-slate-500">Pilih paket, lakukan pembayaran sesuai instruksi, lalu unggah buktinya.</p>
                    <form method="post" enctype="multipart/form-data" class="mt-5 grid gap-4 md:grid-cols-2">
                        <input type="hidden" name="csrf_token" value="<?= $e(Csrf::token()) ?>">
                        <input type="hidden" name="action" value="submit_payment">
                        <input type="hidden" name="section" value="billing">
                        <label class="text-sm font-semibold">Paket keanggotaan
                            <select name="plan_id" id="renewal-plan" required class="mt-1 w-full rounded-xl border p-3">
                                <?php foreach ($plans as $plan): ?>
                                    <option value="<?= (int)$plan['id'] ?>" data-instructions="<?= $e($plan['payment_instructions']) ?>">
                                        <?= $e($plan['name']) ?> — Rp <?= number_format((float)$plan['price'], 0, ',', '.') ?> /
                                        <?= $plan['expiry_mode'] === 'fixed_date' ? 'sampai ' . $e($plan['fixed_expires_on']) : (int)$plan['duration_days'] . ' hari' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="text-sm font-semibold">Bukti transfer (PDF/JPG/PNG, maks. 10 MB)
                            <input name="proof" type="file" accept=".pdf,.jpg,.jpeg,.png" required class="mt-1 w-full rounded-xl border p-3">
                        </label>
                        <div id="payment-instructions" class="whitespace-pre-line rounded-xl bg-blue-50 p-4 text-sm text-blue-900 md:col-span-2"></div>
                        <label class="flex items-start gap-2 text-sm md:col-span-2">
                            <input name="confirm_payment" type="checkbox" value="1" required class="mt-1">
                            <span>Saya telah membayar sesuai instruksi dan bukti yang diunggah benar.</span>
                        </label>
                        <button class="rounded-xl bg-blue-700 p-3 font-bold text-white hover:bg-blue-800 md:col-span-2">Unggah bukti & ajukan verifikasi</button>
                    </form>
                </section>
            <?php else: ?>
                <section class="rounded-2xl border bg-white p-5 text-slate-600">Belum ada paket aktif untuk kategori anggota ini. Silakan hubungi admin.</section>
            <?php endif; ?>
            <section class="overflow-hidden rounded-2xl border bg-white shadow-sm">
                <div class="border-b p-5 sm:p-6">
                    <h2 class="text-xl font-bold">Riwayat Tagihan dan Pembayaran</h2>
                    <p class="mt-1 text-sm text-slate-500">Setiap pengajuan dan perpanjangan dicatat sebagai transaksi tersendiri.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[700px] text-left text-sm">
                        <thead class="bg-slate-50"><tr><th class="p-3">Diajukan</th><th class="p-3">Paket</th><th class="p-3">Jumlah</th><th class="p-3">Status</th><th class="p-3">Catatan admin</th></tr></thead>
                        <tbody>
                        <?php foreach ($payments as $payment): ?>
                            <tr class="border-t align-top">
                                <td class="p-3"><?= $e(date('d-m-Y H:i', strtotime((string)$payment['submitted_at']))) ?></td>
                                <td class="p-3"><?= $e($payment['plan_name']) ?><br><span class="text-xs text-slate-500"><?= $payment['expiry_mode'] === 'fixed_date' ? 'Sampai ' . $e($payment['fixed_expires_on']) : (int)$payment['duration_days'] . ' hari' ?></span></td>
                                <td class="p-3">Rp <?= number_format((float)$payment['amount'], 0, ',', '.') ?></td>
                                <td class="p-3"><?= $e(match ($payment['status']) { 'approved' => 'Disetujui', 'rejected' => 'Ditolak', default => 'Menunggu verifikasi' }) ?></td>
                                <td class="p-3"><?= $e($payment['review_note'] ?? '') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($payments === []): ?><tr><td class="p-5 text-slate-500" colspan="5">Belum ada tagihan atau pembayaran.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    </main>
</div>

<script>
const sidebar = document.getElementById('member-sidebar');
const overlay = document.getElementById('member-sidebar-overlay');
const main = document.getElementById('member-main');
const menuLabels = document.querySelectorAll('.sidebar-label');
const applyCollapsed = (collapsed) => {
    if (!sidebar || !main) return;
    sidebar.classList.toggle('md:w-20', collapsed);
    sidebar.classList.toggle('md:w-64', !collapsed);
    main.classList.toggle('md:pl-20', collapsed);
    main.classList.toggle('md:pl-64', !collapsed);
    menuLabels.forEach((label) => label.classList.toggle('md:hidden', collapsed));
    document.getElementById('member-sidebar-collapse')?.setAttribute('aria-label', collapsed ? 'Perlebar sidebar' : 'Ciutkan sidebar');
};
applyCollapsed(localStorage.getItem('member-sidebar-collapsed') === 'true');
document.getElementById('member-sidebar-collapse')?.addEventListener('click', () => {
    const collapsed = localStorage.getItem('member-sidebar-collapsed') !== 'true';
    localStorage.setItem('member-sidebar-collapsed', String(collapsed));
    applyCollapsed(collapsed);
});
const closeMobileSidebar = () => {
    sidebar?.classList.add('-translate-x-full');
    overlay?.classList.add('hidden');
};
document.getElementById('member-sidebar-open')?.addEventListener('click', () => {
    sidebar?.classList.remove('-translate-x-full');
    overlay?.classList.remove('hidden');
});
document.getElementById('member-sidebar-close')?.addEventListener('click', closeMobileSidebar);
overlay?.addEventListener('click', closeMobileSidebar);
sidebar?.querySelectorAll('nav a').forEach((link) => link.addEventListener('click', closeMobileSidebar));

const categorySelect = document.getElementById('profile-category');
const updateCategoryFields = () => {
    if (!categorySelect) return;
    const category = categorySelect.value;
    document.querySelectorAll('[data-category-fields]').forEach((group) => {
        const visible = group.dataset.categoryFields === category;
        group.classList.toggle('hidden', !visible);
        group.querySelectorAll('[data-required-category]').forEach((field) => {
            field.required = visible;
        });
    });
    const nameLabel = document.getElementById('name-label');
    if (nameLabel) nameLabel.textContent = category === 'institution' ? 'Nama penanggung jawab' : 'Nama lengkap';
};
categorySelect?.addEventListener('change', updateCategoryFields);
updateCategoryFields();

const regionContainer = document.getElementById('region-selectors');
if (regionContainer) {
    const regionCodeInput = document.getElementById('region-code');
    const regionError = document.getElementById('region-error');
    const pathElement = document.getElementById('region-path');
    const savedPath = pathElement ? JSON.parse(pathElement.textContent || '[]') : [];
    const labels = ['Provinsi', 'Kabupaten/Kota', 'Kecamatan', 'Desa/Kelurahan'];
    const loadRegionLevel = async (parentCode, depth, expectedCode = '') => {
        try {
            const query = new URLSearchParams({regions: '1', parent: parentCode});
            const response = await fetch(`membership_dashboard.php?${query.toString()}`, {headers: {'Accept': 'application/json'}});
            if (!response.ok) throw new Error('Wilayah tidak dapat dimuat.');
            const options = await response.json();
            if (!Array.isArray(options)) throw new Error('Data wilayah tidak valid.');
            if (options.length === 0) {
                regionCodeInput.value = parentCode === '0' ? '' : parentCode;
                return;
            }
            const wrapper = document.createElement('label');
            wrapper.className = 'text-sm font-semibold';
            wrapper.textContent = labels[depth] || `Wilayah tingkat ${depth + 1}`;
            const select = document.createElement('select');
            select.required = true;
            select.className = 'mt-1 w-full rounded-xl border p-3';
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = `Pilih ${labels[depth] || 'wilayah'}`;
            select.appendChild(placeholder);
            options.forEach((region) => {
                const option = document.createElement('option');
                option.value = region.region_code;
                option.textContent = region.region_name;
                select.appendChild(option);
            });
            wrapper.appendChild(select);
            regionContainer.appendChild(wrapper);
            if (expectedCode && options.some((region) => region.region_code === expectedCode)) {
                select.value = expectedCode;
                regionCodeInput.value = expectedCode;
                await loadRegionLevel(expectedCode, depth + 1, savedPath[depth + 1]?.region_code || '');
            }
            select.addEventListener('change', async () => {
                while (regionContainer.children.length > depth + 1) {
                    regionContainer.removeChild(regionContainer.lastElementChild);
                }
                regionCodeInput.value = '';
                if (select.value !== '') {
                    await loadRegionLevel(select.value, depth + 1);
                }
            });
        } catch (error) {
            regionError.textContent = error.message || 'Data wilayah tidak dapat dimuat.';
        }
    };
    loadRegionLevel('0', 0, savedPath[0]?.region_code || '');
}

const planSelect = document.getElementById('renewal-plan');
const instructions = document.getElementById('payment-instructions');
if (planSelect && instructions) {
    const renderInstructions = () => {
        instructions.textContent = planSelect.selectedOptions[0]?.dataset.instructions || '';
    };
    planSelect.addEventListener('change', renderInstructions);
    renderInstructions();
}
const copyLicense = document.getElementById('copy-license');
copyLicense?.addEventListener('click', async () => {
    const key = document.querySelector('code')?.textContent || '';
    await navigator.clipboard.writeText(key);
    copyLicense.textContent = 'Tersalin';
});
</script>
</body>
</html>
