<?php
// dashboard_staff.php (Dashboard Khusus Staff / Operator - View Only)

require_once APP_ROOT . '/config.php';
Session::start();
Session::requireRole(['staff']);

$fullName = $_SESSION['full_name'] ?? 'Staff HPII';
$userRole = $_SESSION['role'] ?? 'staff';

// Tangkap tab aktif dari parameter URL (default: dashboard)
$activeTab = filter_input(INPUT_GET, 'tab', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?: 'dashboard';
if (!in_array($activeTab, ['dashboard', 'peserta', 'komisi'])) {
    $activeTab = 'dashboard';
}

$successMessage = '';
$errorMessage = '';

try {
    $pdo = getDbConnection();
    $dashboard = new StaffDashboardRepository($pdo);

    // Ambil daftar acara untuk dropdown filter secara global
    $listAcara = $dashboard->findEvents();

    // Tangkap parameter filter_acara secara global agar sinkron di semua tab
    $filterAcara = filter_input(INPUT_GET, 'filter_acara', FILTER_VALIDATE_INT) ?: '';

    // ==========================================
    // 1. DATA PINTASAN & STATISTIK (DASHBOARD)
    // ==========================================
    
    $statistics = $dashboard->findStatistics();
    $totalPeserta = (int)($statistics['total_peserta'] ?? 0);
    $totalLunas = (int)($statistics['total_lunas'] ?? 0);
    $totalBelumBayar = (int)($statistics['total_belum_bayar'] ?? 0);
    $totalAcara = (int)($statistics['total_acara'] ?? 0);
    $totalAfiliator = (int)($statistics['total_afiliator'] ?? 0);
    $totalKomisi = (int)($statistics['total_komisi'] ?? 0);

    // ==========================================
    // 2. DATA PESERTA (VIEW ONLY)
    // ==========================================
    $daftarPeserta = [];
    if ($activeTab === 'peserta' || $activeTab === 'dashboard') {
        $searchPeserta = filter_input(INPUT_GET, 'search_peserta', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '';
        $pagePeserta = filter_input(INPUT_GET, 'page_peserta', FILTER_VALIDATE_INT) ?: 1;
        if ($pagePeserta < 1) $pagePeserta = 1;
        
        $limitPeserta = 15;
        $offsetPeserta = ($pagePeserta - 1) * $limitPeserta;
        $eventId = $filterAcara ? (int)$filterAcara : null;
        $totalRecordsPeserta = $dashboard->countParticipants($eventId, $searchPeserta);
        $totalPagesPeserta = (int)ceil($totalRecordsPeserta / $limitPeserta);

        $daftarPeserta = $dashboard->findParticipants($eventId, $searchPeserta, $limitPeserta, $offsetPeserta);
    }

    // ==========================================
    // 3. KOMISI AFILIATOR (VIEW ONLY)
    // ==========================================
    $rekapAfiliator = [];
    $riwayatPencairan = [];
    if ($activeTab === 'komisi' || $activeTab === 'dashboard') {
        $searchAff = filter_input(INPUT_GET, 'search_aff', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '';
        $pageAff = filter_input(INPUT_GET, 'page_aff', FILTER_VALIDATE_INT) ?: 1;
        if ($pageAff < 1) $pageAff = 1;

        $limitAff = 15;
        $offsetAff = ($pageAff - 1) * $limitAff;

        $eventId = $filterAcara ? (int)$filterAcara : null;
        $totalRecordsAff = $dashboard->countAffiliatesWithCommission($eventId, $searchAff);
        $totalPagesAff = (int)ceil($totalRecordsAff / $limitAff);

        $rekapAfiliator = $dashboard->findAffiliateCommissions($eventId, $searchAff, $limitAff, $offsetAff);
        $riwayatPencairan = $dashboard->findRecentPayouts();
    }

} catch (PDOException $e) {
    error_log("Kesalahan pada dashboard_staff.php: " . $e->getMessage());
    $errorMessage = "Sistem database sedang mengalami gangguan.";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Staff | Portal HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 flex h-screen overflow-hidden">

    <!-- Mobile Sidebar Overlay -->
    <button id="sidebarOverlay" type="button" onclick="toggleSidebar()" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden transition-opacity" tabindex="-1"></button>

    <!-- Sidebar Khusus Staff (Simplified & Elegant) -->
    <aside id="sidebar" class="fixed inset-y-0 left-0 z-50 w-64 bg-slate-900 flex flex-col transition-transform duration-300 transform -translate-x-full lg:translate-x-0 lg:static shadow-xl lg:shadow-none h-[100dvh]">
        <div class="flex items-center justify-start h-20 shrink-0 bg-slate-950 border-b border-slate-800 px-6">
            <div class="flex items-center space-x-3">
                <img src="assets/logo-hpii.png" alt="Logo HPII Banten" class="h-10 w-auto">
                <span class="font-bold text-xl tracking-tight text-red-600">HPII <span class="text-blue-500">Banten</span></span>
            </div>
        </div>

        <nav class="flex-1 px-4 py-6 space-y-2 overflow-y-auto">
            <div class="px-4 pb-2">
                <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">Navigasi Staff</p>
            </div>
            
            <a href="?tab=dashboard" class="flex items-center px-4 py-3 rounded-lg transition-colors group <?= $activeTab === 'dashboard' ? 'bg-blue-600 text-white shadow-sm' : 'hover:bg-slate-800 hover:text-white text-slate-300' ?>">
                <svg class="w-5 h-5 mr-3 <?= $activeTab === 'dashboard' ? 'text-white' : 'text-slate-400 group-hover:text-blue-400' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path></svg>
                Ringkasan Utama
            </a>

            <a href="?tab=peserta" class="flex items-center px-4 py-3 rounded-lg transition-colors group <?= $activeTab === 'peserta' ? 'bg-blue-600 text-white shadow-sm' : 'hover:bg-slate-800 hover:text-white text-slate-300' ?>">
                <svg class="w-5 h-5 mr-3 <?= $activeTab === 'peserta' ? 'text-white' : 'text-slate-400 group-hover:text-blue-400' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                Data Peserta
            </a>

            <a href="?tab=komisi" class="flex items-center px-4 py-3 rounded-lg transition-colors group <?= $activeTab === 'komisi' ? 'bg-blue-600 text-white shadow-sm' : 'hover:bg-slate-800 hover:text-white text-slate-300' ?>">
                <svg class="w-5 h-5 mr-3 <?= $activeTab === 'komisi' ? 'text-white' : 'text-slate-400 group-hover:text-blue-400' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                Komisi Afiliator
            </a>
        </nav>

        <div class="p-4 shrink-0 bg-slate-950 border-t border-slate-800 text-xs text-slate-500 text-center">
            Portal Staff v1.0<br>
            &copy; <?= date('Y'); ?> HPII Banten
        </div>
    </aside>

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        
        <?php
        $adminPageTitle = 'Pusat Kendali Staff';
        if ($activeTab === 'peserta') {
            $adminPageTitle = 'Data Registrasi Peserta (View Only)';
        } elseif ($activeTab === 'komisi') {
            $adminPageTitle = 'Rekapitulasi Komisi Afiliator (View Only)';
        }
        include APP_ROOT . '/app/views/partials/admin_header.php';
        ?>

        <!-- Main Body Scrollable -->
        <main class="flex-1 overflow-y-auto bg-slate-50 p-4 sm:p-6 lg:p-8">
            <div class="max-w-7xl mx-auto space-y-8">
                
                <?php if (!empty($errorMessage)): ?>
                    <div class="p-4 rounded-lg text-sm shadow-sm flex items-center bg-red-50 text-red-700 border border-red-200">
                        <svg class="w-5 h-5 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <!-- TAB 1: RINGKASAN UTAMA (DASHBOARD) -->
                <?php if ($activeTab === 'dashboard'): ?>
                    
                    <!-- Welcome Jumbotron -->
                    <div class="bg-white rounded-3xl shadow-sm border border-slate-200 p-8 relative overflow-hidden">
                        <div class="relative z-10">
                            <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-800 mb-2">
                                Selamat Datang, <?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?>! 👋
                            </h2>
                            <p class="text-slate-500 max-w-2xl text-sm leading-relaxed font-medium">
                                Anda login dengan otoritas **Staff / Operator**. Di portal ini Anda dapat memantau data pendaftaran peserta secara real-time dan melihat statistik pembagian komisi afiliasi tanpa memiliki hak akses modifikasi data.
                            </p>
                        </div>
                        <div class="absolute right-0 top-0 h-full w-1/3 bg-gradient-to-l from-blue-50/50 to-transparent z-0"></div>
                    </div>

                    <!-- Stats Cards Grid -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                        
                        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex items-center">
                            <div class="w-12 h-12 bg-blue-50 text-blue-600 rounded-xl flex items-center justify-center mr-4 shrink-0">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                            </div>
                            <div>
                                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Total Pendaftar</p>
                                <h3 class="text-2xl font-extrabold text-slate-800 mt-1"><?= number_format($totalPeserta) ?></h3>
                            </div>
                        </div>

                        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex items-center">
                            <div class="w-12 h-12 bg-green-50 text-green-600 rounded-xl flex items-center justify-center mr-4 shrink-0">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            </div>
                            <div>
                                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Tiket Lunas (LUNAS)</p>
                                <h3 class="text-2xl font-extrabold text-green-600 mt-1"><?= number_format($totalLunas) ?></h3>
                            </div>
                        </div>

                        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex items-center">
                            <div class="w-12 h-12 bg-purple-50 text-purple-600 rounded-xl flex items-center justify-center mr-4 shrink-0">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                            </div>
                            <div>
                                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Total Afiliator</p>
                                <h3 class="text-2xl font-extrabold text-purple-600 mt-1"><?= number_format($totalAfiliator) ?></h3>
                            </div>
                        </div>

                        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex items-center">
                            <div class="w-12 h-12 bg-amber-50 text-amber-600 rounded-xl flex items-center justify-center mr-4 shrink-0">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            </div>
                            <div>
                                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Akumulasi Komisi</p>
                                <h3 class="text-2xl font-extrabold text-amber-600 mt-1">Rp <?= number_format($totalKomisi, 0, ',', '.') ?></h3>
                            </div>
                        </div>

                    </div>

                    <!-- Shortcut Links/Cards -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
                            <h3 class="font-extrabold text-lg text-slate-800 mb-2">Menu Cepat Data Peserta</h3>
                            <p class="text-sm text-slate-500 mb-4 leading-relaxed font-medium">Buka menu data peserta untuk melakukan pencarian detail pendaftar, mengecek email, nomor WhatsApp, status pendaftaran, serta bukti transfer biner dari pendaftar.</p>
                            <a href="?tab=peserta" class="inline-flex items-center text-xs font-bold uppercase tracking-wider text-blue-600 hover:text-blue-700 bg-blue-50/50 hover:bg-blue-100/50 px-4 py-2.5 rounded-xl border border-blue-100 transition-colors">Buka Data Peserta &rarr;</a>
                        </div>
                        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
                            <h3 class="font-extrabold text-lg text-slate-800 mb-2">Menu Cepat Komisi Afiliator</h3>
                            <p class="text-sm text-slate-500 mb-4 leading-relaxed font-medium">Lihat detail total referensi tiket, komisi yang berhasil dikumpulkan oleh affiliator HPII Banten, nominal pencairan dana, serta sisa saldo komisi aktif.</p>
                            <a href="?tab=komisi" class="inline-flex items-center text-xs font-bold uppercase tracking-wider text-blue-600 hover:text-blue-700 bg-blue-50/50 hover:bg-blue-100/50 px-4 py-2.5 rounded-xl border border-blue-100 transition-colors">Buka Komisi Afiliator &rarr;</a>
                        </div>
                    </div>

                <!-- TAB 2: DATA PESERTA (VIEW ONLY) -->
                <?php elseif ($activeTab === 'peserta'): ?>
                    
                    <!-- Form Filter & Pencarian Peserta -->
                    <form method="GET" action="dashboard_staff.php" class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 space-y-4">
                        <input type="hidden" name="tab" value="peserta">
                        <div class="flex flex-col md:flex-row gap-4">
                            <div class="flex-1">
                                <label for="search_peserta" class="block text-xs font-bold text-slate-500 uppercase mb-1.5">Cari Peserta</label>
                                <input type="text" id="search_peserta" name="search_peserta" value="<?= htmlspecialchars($searchPeserta, ENT_QUOTES, 'UTF-8') ?>" placeholder="Cari nama, email, WhatsApp, nama acara..." class="w-full px-4 py-2.5 border border-slate-300 rounded-xl text-sm focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                            </div>
                            <div class="md:w-72 shrink-0">
                                <label for="filter_acara" class="block text-xs font-bold text-slate-500 uppercase mb-1.5">Agenda Acara</label>
                                <select id="filter_acara" name="filter_acara" class="w-full px-4 py-2.5 border border-slate-300 rounded-xl text-sm bg-white focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                                    <option value="">-- Semua Acara --</option>
                                    <?php foreach ($listAcara as $opt): ?>
                                        <option value="<?= $opt['id'] ?>" <?= $filterAcara == $opt['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($opt['nama_acara'], ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="shrink-0 flex items-end gap-2">
                                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2.5 rounded-xl text-sm font-bold transition-all shadow-sm">Filter</button>
                                <?php if (!empty($searchPeserta) || !empty($filterAcara)): ?>
                                    <a href="?tab=peserta" class="bg-white border border-slate-200 text-slate-600 px-6 py-2.5 rounded-xl text-sm font-semibold hover:bg-slate-50 transition-all flex items-center justify-center">Reset</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>

                    <!-- Table Peserta -->
                    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-white text-slate-500 border-b border-slate-200 text-[11px] uppercase tracking-wider font-bold">
                                        <th class="p-4">INV / Tgl Daftar</th>
                                        <th class="p-4">Nama Peserta</th>
                                        <th class="p-4">Acara & Tagihan</th>
                                        <th class="p-4">Afiliator</th>
                                        <th class="p-4 text-center">Status</th>
                                        <th class="p-4 text-center">Bukti Bayar</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-sm font-medium text-slate-700">
                                    <?php if (empty($daftarPeserta)): ?>
                                        <tr><td colspan="6" class="p-12 text-center text-slate-500">Tidak ada data pendaftar ditemukan.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($daftarPeserta as $ps): ?>
                                            <tr class="hover:bg-slate-50/50 transition-colors">
                                                <td class="p-4 align-middle whitespace-nowrap text-xs font-bold text-slate-500">
                                                    <span class="text-slate-900 font-extrabold text-sm block">#INV-<?= str_pad((string)$ps['id'], 5, '0', STR_PAD_LEFT) ?></span>
                                                    <?= date('d M Y, H:i', strtotime($ps['created_at'])) ?>
                                                </td>
                                                <td class="p-4 align-middle">
                                                    <div class="font-extrabold text-slate-900"><?= htmlspecialchars($ps['nama_peserta'], ENT_QUOTES, 'UTF-8') ?></div>
                                                    <div class="text-[11px] text-slate-500 mt-1"><?= htmlspecialchars($ps['email'], ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars($ps['no_whatsapp'], ENT_QUOTES, 'UTF-8') ?></div>
                                                </td>
                                                <td class="p-4 align-middle">
                                                    <div class="font-semibold text-slate-800 leading-snug line-clamp-2"><?= htmlspecialchars($ps['nama_acara'], ENT_QUOTES, 'UTF-8') ?></div>
                                                    <div class="font-bold text-blue-600 mt-1 text-xs">Rp <?= number_format($ps['total'], 0, ',', '.') ?></div>
                                                </td>
                                                <td class="p-4 align-middle whitespace-nowrap">
                                                    <?php if (!empty($ps['nama_afiliator'])): ?>
                                                        <span class="inline-flex items-center px-2 py-0.5 rounded bg-purple-50 text-purple-700 text-[10px] font-bold border border-purple-100">
                                                            <?= htmlspecialchars($ps['nama_afiliator'], ENT_QUOTES, 'UTF-8') ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-slate-400">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="p-4 align-middle text-center whitespace-nowrap">
                                                    <?php if ($ps['status_pembayaran'] === 'sudah'): ?>
                                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-green-50 text-green-700 text-xs font-bold border border-green-200">Lunas</span>
                                                    <?php elseif ($ps['status_pembayaran'] === 'batal'): ?>
                                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-red-50 text-red-700 text-xs font-bold border border-red-200">Dibatalkan</span>
                                                    <?php else: ?>
                                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 text-xs font-bold border border-amber-200">Belum Bayar</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="p-4 align-middle text-center whitespace-nowrap">
                                                    <?php if (!empty($ps['bukti_transfer'])): ?>
                                                        <button type="button" onclick="showBukti('proof.php?type=participant&amp;id=<?= (int)$ps['id'] ?>', <?= PrivateFiles::isImage((string)$ps['bukti_transfer']) ? 'true' : 'false' ?>)" class="mx-auto flex items-center justify-center gap-1.5 text-[11px] font-bold text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 px-3 py-1.5 rounded-xl border border-blue-200 transition-colors">
                                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                                            Lihat Bukti
                                                        </button>
                                                    <?php else: ?>
                                                        <span class="text-xs text-slate-400 font-bold">Belum Upload</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination Peserta -->
                        <?php if ($totalRecordsPeserta > 0 && $totalPagesPeserta > 1): ?>
                            <div class="px-6 py-4 border-t border-slate-100 flex items-center justify-between bg-slate-50/50">
                                <div class="text-xs font-bold text-slate-500">
                                    Total data: <?= $totalRecordsPeserta ?> entri
                                </div>
                                <div class="flex space-x-1">
                                    <?php
                                    $qParams = $_GET;
                                    if ($pagePeserta > 1) {
                                        $qParams['page_peserta'] = $pagePeserta - 1;
                                        echo '<a href="?'.http_build_query($qParams).'" class="px-3 py-1.5 border border-slate-200 bg-white text-slate-600 rounded-lg hover:bg-slate-50 text-xs font-bold">Prev</a>';
                                    }
                                    for ($i = max(1, $pagePeserta - 2); $i <= min($totalPagesPeserta, $pagePeserta + 2); $i++) {
                                        $qParams['page_peserta'] = $i;
                                        $act = $i === $pagePeserta ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50';
                                        echo '<a href="?'.http_build_query($qParams).'" class="px-3 py-1.5 border rounded-lg text-xs font-bold '.$act.'">'.$i.'</a>';
                                    }
                                    if ($pagePeserta < $totalPagesPeserta) {
                                        $qParams['page_peserta'] = $pagePeserta + 1;
                                        echo '<a href="?'.http_build_query($qParams).'" class="px-3 py-1.5 border border-slate-200 bg-white text-slate-600 rounded-lg hover:bg-slate-50 text-xs font-bold">Next</a>';
                                    }
                                    ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                <!-- TAB 3: KOMISI AFILIATOR (VIEW ONLY) -->
                <?php elseif ($activeTab === 'komisi'): ?>
                    
                    <!-- Search Input Afiliator -->
                    <form method="GET" action="dashboard_staff.php" class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex flex-col md:flex-row gap-4">
                        <input type="hidden" name="tab" value="komisi">
                        <div class="flex-1">
                            <label for="search_aff" class="block text-xs font-bold text-slate-500 uppercase mb-1.5">Cari Afiliator</label>
                            <input type="text" id="search_aff" name="search_aff" value="<?= htmlspecialchars($searchAff, ENT_QUOTES, 'UTF-8') ?>" placeholder="Cari nama afiliator, kode referral, no WA..." class="w-full px-4 py-2.5 border border-slate-300 rounded-xl text-sm focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                        </div>
                        <div class="md:w-72 shrink-0">
                            <label for="filter_acara_aff" class="block text-xs font-bold text-slate-500 uppercase mb-1.5">Agenda Acara</label>
                            <select id="filter_acara_aff" name="filter_acara" class="w-full px-4 py-2.5 border border-slate-300 rounded-xl text-sm bg-white focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                                <option value="">-- Semua Acara --</option>
                                <?php foreach ($listAcara as $opt): ?>
                                    <option value="<?= $opt['id'] ?>" <?= $filterAcara == $opt['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($opt['nama_acara'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="shrink-0 flex items-end gap-2">
                            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2.5 rounded-xl text-sm font-bold transition-all shadow-sm">Filter</button>
                            <?php if (!empty($searchAff) || !empty($filterAcara)): ?>
                                <a href="?tab=komisi" class="bg-white border border-slate-200 text-slate-600 px-6 py-2.5 rounded-xl text-sm font-semibold hover:bg-slate-50 transition-all flex items-center justify-center">Reset</a>
                            <?php endif; ?>
                        </div>
                    </form>

                    <!-- Table Komisi Afiliator -->
                    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-white text-slate-500 border-b border-slate-200 text-[11px] uppercase tracking-wider font-bold">
                                        <th class="p-4">Afiliator</th>
                                        <th class="p-4 text-center">Total Referensi</th>
                                        <th class="p-4">Total Komisi</th>
                                        <th class="p-4">Sudah Dibayar</th>
                                        <th class="p-4">Sisa Saldo</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-sm font-medium text-slate-700">
                                    <?php if (empty($rekapAfiliator)): ?>
                                        <tr><td colspan="5" class="p-12 text-center text-slate-500">Tidak ada data saldo komisi afiliator ditemukan.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($rekapAfiliator as $af): ?>
                                            <tr class="hover:bg-slate-50/50 transition-colors">
                                                <td class="p-4 align-middle whitespace-nowrap">
                                                    <div class="font-extrabold text-slate-900"><?= htmlspecialchars($af['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></div>
                                                    <div class="text-xs text-purple-600 font-bold mt-1 bg-purple-50 inline-block px-2.5 py-0.5 rounded border border-purple-100"><?= htmlspecialchars($af['kode_referral'], ENT_QUOTES, 'UTF-8') ?></div>
                                                </td>
                                                <td class="p-4 align-middle text-center">
                                                    <span class="font-extrabold text-slate-700 bg-slate-100 px-3 py-1 rounded-full text-xs border border-slate-200">
                                                        <?= (int)$af['total_referensi'] ?> Tiket
                                                    </span>
                                                </td>
                                                <td class="p-4 align-middle font-bold text-slate-700">
                                                    Rp <?= number_format($af['total_komisi'], 0, ',', '.') ?>
                                                </td>
                                                <td class="p-4 align-middle font-bold text-slate-500">
                                                    Rp <?= number_format($af['total_dibayar'], 0, ',', '.') ?>
                                                </td>
                                                <td class="p-4 align-middle">
                                                    <div class="font-extrabold text-blue-600">Rp <?= number_format($af['sisa_saldo'], 0, ',', '.') ?></div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination Afiliator -->
                        <?php if ($totalRecordsAff > 0 && $totalPagesAff > 1): ?>
                            <div class="px-6 py-4 border-t border-slate-100 flex items-center justify-between bg-slate-50/50">
                                <div class="text-xs font-bold text-slate-500">
                                    Total data: <?= $totalRecordsAff ?> entri
                                </div>
                                <div class="flex space-x-1">
                                    <?php
                                    $qParamsAff = $_GET;
                                    if ($pageAff > 1) {
                                        $qParamsAff['page_aff'] = $pageAff - 1;
                                        echo '<a href="?'.http_build_query($qParamsAff).'" class="px-3 py-1.5 border border-slate-200 bg-white text-slate-600 rounded-lg hover:bg-slate-50 text-xs font-bold">Prev</a>';
                                    }
                                    for ($i = max(1, $pageAff - 2); $i <= min($totalPagesAff, $pageAff + 2); $i++) {
                                        $qParamsAff['page_aff'] = $i;
                                        $act = $i === $pageAff ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50';
                                        echo '<a href="?'.http_build_query($qParamsAff).'" class="px-3 py-1.5 border rounded-lg text-xs font-bold '.$act.'">'.$i.'</a>';
                                    }
                                    if ($pageAff < $totalPagesAff) {
                                        $qParamsAff['page_aff'] = $pageAff + 1;
                                        echo '<a href="?'.http_build_query($qParamsAff).'" class="px-3 py-1.5 border border-slate-200 bg-white text-slate-600 rounded-lg hover:bg-slate-50 text-xs font-bold">Next</a>';
                                    }
                                    ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Riwayat Payouts (View Only) -->
                    <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                        <div class="p-6 border-b border-slate-100 bg-slate-50/50">
                            <h3 class="font-extrabold text-lg text-slate-800">Riwayat Pembayaran Payout Afiliator</h3>
                            <p class="text-xs text-slate-500 mt-1 font-medium">Log riwayat transfer dana komisi yang telah sukses dikirimkan ke bank afiliator.</p>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-white text-slate-500 border-b border-slate-200 text-[11px] uppercase tracking-wider font-bold">
                                        <th class="p-4">Tanggal Payout</th>
                                        <th class="p-4">Nama Afiliator</th>
                                        <th class="p-4">Nominal Transfer</th>
                                        <th class="p-4 text-center">Bukti Transfer</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-sm font-medium text-slate-700">
                                    <?php if (empty($riwayatPencairan)): ?>
                                        <tr><td colspan="4" class="p-12 text-center text-slate-500">Belum ada riwayat pencairan dana payout.</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($riwayatPencairan as $rw): ?>
                                            <tr class="hover:bg-slate-50/50 transition-colors">
                                                <td class="p-4 align-middle whitespace-nowrap text-xs text-slate-500">
                                                    <?= date('d M Y, H:i', strtotime($rw['tanggal_pencairan'])) ?>
                                                </td>
                                                <td class="p-4 align-middle">
                                                    <div class="font-extrabold text-slate-900"><?= htmlspecialchars($rw['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></div>
                                                    <div class="text-[10px] text-slate-500 mt-0.5">Kode: <?= htmlspecialchars($rw['kode_referral'], ENT_QUOTES, 'UTF-8') ?></div>
                                                </td>
                                                <td class="p-4 align-middle font-bold text-green-600">
                                                    Rp <?= number_format($rw['nominal'], 0, ',', '.') ?>
                                                </td>
                                                <td class="p-4 align-middle text-center whitespace-nowrap">
                                                    <button type="button" onclick="showBukti('proof.php?type=payout&amp;id=<?= (int)$rw['id'] ?>', <?= PrivateFiles::isImage((string)$rw['bukti_transfer']) ? 'true' : 'false' ?>)" class="mx-auto flex items-center justify-center gap-1.5 text-[11px] font-bold text-blue-600 hover:text-blue-800 bg-blue-50 hover:bg-blue-100 px-3 py-1.5 rounded-xl border border-blue-200 transition-colors">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                                        Lihat Bukti
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                <?php endif; ?>

            </div>
        </main>
    </div>

    <!-- Modal Bukti PDF / Image Pratinjau (View Only) -->
    <div id="buktiModal" class="fixed inset-0 z-[100] hidden bg-slate-900/60 backdrop-blur-sm items-center justify-center p-4 transition-opacity">
        <div class="bg-white rounded-2xl w-full max-w-2xl mx-auto overflow-hidden shadow-2xl flex flex-col max-h-[90vh]">
            <div class="flex justify-between items-center p-4 border-b border-slate-100 bg-slate-50">
                <h3 class="font-bold text-slate-800 text-sm">Pratinjau Bukti Transfer</h3>
                <button type="button" onclick="closeBukti()" class="text-slate-400 hover:text-red-500 transition-colors bg-white hover:bg-red-50 p-1.5 rounded-lg border border-slate-200">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            <div class="p-4 bg-slate-100 flex-1 overflow-hidden flex justify-center items-center relative min-h-[50vh]">
                <img id="buktiImg" src="" alt="Bukti" class="hidden w-full h-[60vh] object-contain rounded bg-transparent">
                <iframe id="buktiFrame" src="" class="hidden w-full h-[60vh] rounded border border-slate-200 bg-white shadow-sm" title="Pratinjau PDF"></iframe>
            </div>
        </div>
    </div>

    <script>
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const modal = document.getElementById('buktiModal');
        const img = document.getElementById('buktiImg');
        const frame = document.getElementById('buktiFrame');

        function toggleSidebar() {
            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        }

        function showBukti(url, isImage) {
            if (modal && img && frame) {
                const timestampedUrl = url + (url.includes('?') ? '&' : '?') + 't=' + new Date().getTime();
                if (isImage) {
                    img.src = timestampedUrl;
                    img.classList.remove('hidden');
                    frame.classList.add('hidden');
                } else {
                    frame.src = timestampedUrl;
                    frame.classList.remove('hidden');
                    img.classList.add('hidden');
                }
                modal.classList.replace('hidden', 'flex');
            }
        }

        function closeBukti() {
            if (modal && img && frame) {
                img.src = '';
                frame.src = ''; 
                modal.classList.replace('flex', 'hidden');
            }
        }
    </script>
</body>
</html>
