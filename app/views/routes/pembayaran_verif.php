<?php
// pembayaran_verif.php

require_once APP_ROOT . '/config.php';
Session::start();
Session::requireRole(['admin', 'staff']);

$fullName = $_SESSION['full_name'] ?? 'Admin HPII';
$userRole = $_SESSION['role'] ?? 'admin';

// Inisialisasi awal variabel untuk menghindari error "Undefined variable" (SonarQube requirement)
$successMessage = '';
$errorMessage = '';
$totalRecords = 0;
$totalPages = 0;
$daftarPeserta = [];
$listAcara = [];

Csrf::token();

try {
    $pdo = getDbConnection();
    $participants = new ParticipantRepository($pdo);

    // PROSES AKSI VERIFIKASI / BATAL
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        $idPeserta = filter_input(INPUT_POST, 'id_peserta', FILTER_VALIDATE_INT);
        $action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

        $csrfToken = filter_input(INPUT_POST, 'csrf_token', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '';
        
        // Menggunakan hash_equals untuk keamanan Timing Attack (SonarQube requirement)
        if (empty($csrfToken) || !Csrf::validate($csrfToken)) {
            $errorMessage = "Sesi tidak valid. Silakan muat ulang halaman.";
        } elseif ($idPeserta) {
            if ($action === 'verify') {
                $participants->updatePaymentStatus($idPeserta, 'verify');
                $successMessage = "Pembayaran INV-" . str_pad((string)$idPeserta, 5, '0', STR_PAD_LEFT) . " DILUNASI. Komisi masuk antrean.";
            } elseif ($action === 'unverify') {
                $participants->updatePaymentStatus($idPeserta, 'unverify');
                $successMessage = "Status INV-" . str_pad((string)$idPeserta, 5, '0', STR_PAD_LEFT) . " DI-RESET ke Belum Bayar.";
            } elseif ($action === 'cancel') {
                $participants->updatePaymentStatus($idPeserta, 'cancel');
                $successMessage = "Tiket INV-" . str_pad((string)$idPeserta, 5, '0', STR_PAD_LEFT) . " telah DIBATALKAN.";
            }
        }
    }

    $listAcara = $participants->findEvents();

    // Tangkap parameter filter GET
    $search = filter_input(INPUT_GET, 'search', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '';
    $filterAcara = filter_input(INPUT_GET, 'filter_acara', FILTER_VALIDATE_INT) ?? '';
    $page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1;
    if ($page < 1) {
        $page = 1;
    }

    // Tangkap dan bersihkan parameter filter status (Array)
    $rawStatus = filter_input(INPUT_GET, 'status', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY);
    $validStatuses = ['belum', 'sudah', 'batal'];
    $filterStatus = is_array($rawStatus) ? array_intersect($rawStatus, $validStatuses) : [];
    
    $limit = 10;
    $offset = ($page - 1) * $limit;

    $filters = ['event_id' => $filterAcara, 'search' => $search, 'statuses' => $filterStatus];

    // --- BLOK EXPORT EXCEL (CSV) ---
    $exportAction = filter_input(INPUT_GET, 'export', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    if ($exportAction === 'excel') {
        $exportData = $participants->findForExport($filters);

        $filename = "Template_Plataran_Sehat_" . date('Ymd_His') . ".csv";
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        // UTF-8 BOM agar Excel rapi membacanya
        fputs($output, "\xEF\xBB\xBF");
        
        // Header disesuaikan persis dengan template Plataran Sehat
        fputcsv($output, [
            'No', 
            'Nama', 
            'NIK (KTP)', 
            'Email (Sesuai Profil Plataran Sehat)', 
            'No. Handphone', 
            'Status register (diisi panitia)'
        ], ';');

        $safeSpreadsheetText = static function (string $value): string {
            return preg_match('/\A[\s]*[=+\-@]/u', $value) === 1 ? "'" . $value : $value;
        };
        $no = 1;
        foreach ($exportData as $row) {
            $nikDigits = preg_replace('/\D/', '', (string)$row['nik']);
            $nikCell = strlen($nikDigits) === 16 ? '="' . $nikDigits . '"' : $safeSpreadsheetText((string)$row['nik']);
            fputcsv($output, [
                $no++,
                $safeSpreadsheetText((string)$row['nama_peserta']),
                $nikCell,
                $safeSpreadsheetText((string)$row['email']),
                $safeSpreadsheetText(AppFormatters::whatsappNumber((string)$row['no_whatsapp'])),
                '' // Kolom Status register dikosongkan untuk diisi panitia
            ], ';');
        }
        fclose($output);
        exit();
    }
    // --- AKHIR BLOK EXPORT ---

    $totalRecords = $participants->countForVerification($filters);
    $totalPages = (int)ceil($totalRecords / $limit);
    $daftarPeserta = $participants->findForVerification($filters, $limit, $offset);

} catch (PDOException $e) {
    error_log("Kesalahan query verifikasi: " . $e->getMessage());
    $errorMessage = "Terjadi gangguan saat memuat data dari database.";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Pembayaran | Portal HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; background-color: #f8fafc; }</style>
</head>
<body class="bg-slate-50 text-slate-800 flex h-screen overflow-hidden">

    <button id="sidebarOverlay" type="button" onclick="toggleSidebar()" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden transition-opacity"></button>

    <?php
    $adminPageTitle = 'Verifikasi Pembayaran';
    include_once APP_ROOT . '/app/views/partials/sidebar.php';
    ?>

    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <?php include APP_ROOT . '/app/views/partials/admin_header.php'; ?>

        <main class="flex-1 overflow-y-auto bg-slate-50 p-4 sm:p-6 lg:p-8">
            <div class="max-w-7xl mx-auto pb-10">

                <?php if (!empty($errorMessage)): ?>
                    <div class="p-4 mb-6 rounded-lg text-sm shadow-sm flex items-center bg-red-50 text-red-700 border border-red-200">
                        <svg class="w-5 h-5 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($successMessage)): ?>
                    <div class="p-4 mb-6 rounded-lg text-sm shadow-sm flex items-center bg-green-50 text-green-700 border border-green-200">
                        <svg class="w-5 h-5 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        <?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <form method="GET" action="pembayaran_verif.php" class="mb-6 bg-white p-4 rounded-xl shadow-sm border border-slate-200">
                    <div class="flex flex-col sm:flex-row gap-3 mb-3">
                        <div class="flex-1">
                            <input type="text" name="search" value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>" placeholder="Cari nama, email, WA, acara, inv..." class="w-full px-4 py-2.5 border border-slate-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 outline-none transition-all shadow-sm">
                        </div>
                        <div class="sm:w-64 shrink-0">
                            <select name="filter_acara" aria-label="Filter Acara" class="w-full px-4 py-2.5 border border-slate-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-blue-500 outline-none transition-all shadow-sm">
                                <option value="">-- Semua Acara --</option>
                                <?php foreach ($listAcara as $opt): ?>
                                    <option value="<?= $opt['id'] ?>" <?= $filterAcara == $opt['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($opt['nama_acara'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="flex gap-2 shrink-0">
                            <button type="submit" class="bg-slate-900 hover:bg-slate-800 text-white px-5 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm">Terapkan</button>
                            
                            <button type="submit" name="export" value="excel" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm flex items-center gap-1.5" title="Download Excel format Plataran Sehat">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                Export Plataran
                            </button>

                            <?php if (!empty($search) || !empty($filterAcara) || !empty($filterStatus)): ?>
                                <a href="pembayaran_verif.php" class="bg-white hover:bg-slate-100 text-slate-600 px-5 py-2.5 rounded-lg text-sm font-semibold transition-colors border border-slate-300 shadow-sm flex items-center justify-center">Reset</a>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="flex flex-wrap items-center gap-4 bg-slate-50 px-4 py-2.5 rounded-lg border border-slate-200">
                        <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Filter Status:</span>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer hover:bg-slate-100 px-2 py-1 rounded transition-colors">
                            <input type="checkbox" name="status[]" value="belum" <?= in_array('belum', $filterStatus) ? 'checked' : '' ?> class="rounded border-slate-300 text-amber-500 focus:ring-amber-500 w-4 h-4 transition-colors">
                            <span class="text-sm font-medium text-slate-700">Belum Bayar</span>
                        </label>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer hover:bg-slate-100 px-2 py-1 rounded transition-colors">
                            <input type="checkbox" name="status[]" value="sudah" <?= in_array('sudah', $filterStatus) ? 'checked' : '' ?> class="rounded border-slate-300 text-green-600 focus:ring-green-500 w-4 h-4 transition-colors">
                            <span class="text-sm font-medium text-slate-700">Lunas</span>
                        </label>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer hover:bg-slate-100 px-2 py-1 rounded transition-colors">
                            <input type="checkbox" name="status[]" value="batal" <?= in_array('batal', $filterStatus) ? 'checked' : '' ?> class="rounded border-slate-300 text-red-500 focus:ring-red-500 w-4 h-4 transition-colors">
                            <span class="text-sm font-medium text-slate-700">Dibatalkan</span>
                        </label>
                    </div>
                </form>

                <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row justify-between items-start sm:items-center space-y-4 sm:space-y-0 bg-slate-50/50">
                        <div>
                            <h2 class="text-xl font-bold text-slate-800">Daftar Transaksi Peserta</h2>
                            <p class="text-sm text-slate-500 mt-1">Kelola status tiket dan cek bukti transfer acara HPII Banten</p>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-white text-slate-500 border-b border-slate-200 text-[11px] uppercase tracking-wider">
                                    <th class="p-4 font-semibold whitespace-nowrap">INV / Tgl</th>
                                    <th class="p-4 font-semibold">Peserta</th>
                                    <th class="p-4 font-semibold">Acara & Tagihan</th>
                                    <th class="p-4 font-semibold whitespace-nowrap">Afiliator</th>
                                    <th class="p-4 font-semibold whitespace-nowrap">Status Tiket</th>
                                    <th class="p-4 font-semibold text-right whitespace-nowrap">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-sm">
                                <?php if (empty($daftarPeserta)): ?>
                                    <tr>
                                        <td colspan="6" class="p-12 text-center text-slate-500 font-medium">Data pendaftar tidak ditemukan.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($daftarPeserta as $peserta): ?>
                                        <tr class="hover:bg-slate-50/80 transition-colors">

                                            <td class="p-4 align-top whitespace-nowrap text-slate-500">
                                                <div class="font-bold text-slate-900">#INV-<?= str_pad((string)$peserta['id'], 5, '0', STR_PAD_LEFT) ?></div>
                                                <div class="text-xs mt-1"><?= date('d M Y, H:i', strtotime($peserta['created_at'])) ?></div>
                                            </td>

                                            <td class="p-4 align-top min-w-[200px]">
                                                <div class="font-bold text-slate-900"><?= htmlspecialchars($peserta['nama_peserta'], ENT_QUOTES, 'UTF-8') ?></div>
                                                <div class="text-xs text-slate-500 mt-1"><?= htmlspecialchars($peserta['email'], ENT_QUOTES, 'UTF-8') ?></div>
                                                <div class="text-xs text-slate-500"><?= htmlspecialchars($peserta['no_whatsapp'], ENT_QUOTES, 'UTF-8') ?></div>
                                                
                                                <?php 
                                                // TOMBOL WHATSAPP (Hanya jika lunas)
                                                if ($peserta['status_pembayaran'] === 'sudah'):
                                                    $namaPesertaWa = (string)$peserta['nama_peserta'];
                                                    $namaAcaraWa = (string)$peserta['nama_acara'];
                                                    $tanggalAcaraWa = AppFormatters::indonesianDate((string)$peserta['tanggal_acara'], true);
                                                    
                                                    // Format Jam Acara
                                                    $jamMulai = !empty($peserta['jam_mulai']) ? date('H.i', strtotime($peserta['jam_mulai'])) : '00.00';
                                                    $jamSelesai = !empty($peserta['jam_selesai']) ? date('H.i', strtotime($peserta['jam_selesai'])) : 'Selesai';
                                                    $waktuAcaraWa = "{$jamMulai} - {$jamSelesai} WIB";
                                                    
                                                    $teksWa = "Bapak/Ibu {$namaPesertaWa},\n\n"
                                                        . "Pembayaran Anda untuk acara *{$namaAcaraWa}* telah terverifikasi.\n"
                                                        . "Tanggal: {$tanggalAcaraWa}\n"
                                                        . "Waktu: {$waktuAcaraWa}\n\n"
                                                        . "Salam,\nTim HPII Banten";
                                                    
                                                    $linkWaFix = "https://wa.me/" . AppFormatters::whatsappNumber((string)$peserta['no_whatsapp']) . "?text=" . rawurlencode($teksWa);
                                                ?>
                                                    <a href="<?= htmlspecialchars($linkWaFix, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="mt-2 inline-flex items-center text-[10px] font-bold text-[#25D366] hover:text-white bg-green-50 hover:bg-[#25D366] px-2 py-1 rounded transition-colors border border-green-200 hover:border-[#25D366]">
                                                        <svg class="w-3 h-3 mr-1 shrink-0" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51a12.8 12.8 0 0 0-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/></svg>
                                                        Kirim Tiket WA
                                                    </a>
                                                <?php endif; ?>
                                            </td>

                                            <td class="p-4 align-top min-w-[200px]">
                                                <div class="font-semibold text-slate-800 line-clamp-2"><?= htmlspecialchars($peserta['nama_acara'], ENT_QUOTES, 'UTF-8') ?></div>
                                                <div class="font-bold text-blue-600 mt-1">Rp <?= number_format($peserta['total'], 0, ',', '.') ?></div>
                                            </td>

                                            <td class="p-4 align-top whitespace-nowrap">
                                                <?php if (!empty($peserta['nama_afiliator'])): ?>
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded bg-purple-50 text-purple-700 text-[10px] font-semibold border border-purple-100">
                                                        <?= htmlspecialchars($peserta['nama_afiliator'], ENT_QUOTES, 'UTF-8') ?>
                                                    </span>
                                                    <div class="text-[10px] text-slate-500 mt-1">Fee: Rp <?= number_format($peserta['fee_afiliator_final'], 0, ',', '.') ?></div>
                                                    
                                                    <?php if ($peserta['status_pencairan_afiliator'] === 'Sudah Cair'): ?>
                                                        <div class="text-[10px] text-green-600 font-bold mt-0.5">&check; Komisi Cair</div>
                                                    <?php elseif ($peserta['status_pencairan_afiliator'] === 'Belum Cair'): ?>
                                                        <div class="text-[10px] text-amber-600 font-bold mt-0.5">&#8987; Antrean Komisi</div>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-slate-400">-</span>
                                                <?php endif; ?>
                                            </td>

                                            <td class="p-4 align-top whitespace-nowrap">
                                                <?php 
                                                // BADGE STATUS
                                                if ($peserta['status_pembayaran'] === 'sudah'): ?>
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded bg-green-50 text-green-700 text-xs font-bold border border-green-200">
                                                        Lunas
                                                    </span>
                                                <?php elseif ($peserta['status_pembayaran'] === 'batal'): ?>
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded bg-red-50 text-red-700 text-xs font-bold border border-red-200">
                                                        Dibatalkan
                                                    </span>
                                                <?php else: ?>
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded bg-amber-50 text-amber-700 text-xs font-bold border border-amber-200">
                                                        Belum Bayar
                                                    </span>
                                                <?php endif; ?>

                                                <?php if (!empty($peserta['bukti_transfer'])): ?>
                                                    <button type="button" onclick="showBukti('proof.php?type=participant&amp;id=<?= (int)$peserta['id'] ?>', <?= PrivateFiles::isImage((string)$peserta['bukti_transfer']) ? 'true' : 'false' ?>)" class="mt-2 flex items-center gap-1 text-[10px] font-bold text-blue-600 hover:text-blue-800 transition-colors bg-blue-50 hover:bg-blue-100 px-2 py-1 rounded border border-blue-200 w-fit">
                                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                                        Lihat Bukti
                                                    </button>
                                                <?php endif; ?>
                                            </td>

                                            <td class="p-4 align-top text-right whitespace-nowrap">
                                                <div class="flex flex-col items-end gap-1.5">
                                                    <?php if ($peserta['status_pembayaran'] !== 'sudah'): ?>
                                                        <form action="?<?= htmlspecialchars(http_build_query($_GET), ENT_QUOTES, 'UTF-8') ?>" method="POST" onsubmit="return confirm('Tandai sebagai LUNAS?');">
                                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                            <input type="hidden" name="id_peserta" value="<?= (int)$peserta['id'] ?>">
                                                            <input type="hidden" name="action" value="verify">
                                                            <button type="submit" class="w-full justify-center text-white bg-blue-600 hover:bg-blue-700 px-3 py-1.5 rounded-md transition font-medium border border-blue-700 shadow-sm text-[11px]">
                                                                &#10003; Tandai Lunas
                                                            </button>
                                                        </form>
                                                    <?php else: ?>
                                                        <form action="?<?= htmlspecialchars(http_build_query($_GET), ENT_QUOTES, 'UTF-8') ?>" method="POST" onsubmit="return confirm('Batalkan status lunas?');">
                                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                            <input type="hidden" name="id_peserta" value="<?= (int)$peserta['id'] ?>">
                                                            <input type="hidden" name="action" value="unverify">
                                                            <button type="submit" class="w-full justify-center text-slate-600 bg-white hover:bg-slate-100 px-3 py-1.5 rounded-md transition font-medium border border-slate-300 shadow-sm text-[11px]">
                                                                Reset (Belum Bayar)
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>

                                                    <?php if ($peserta['status_pembayaran'] !== 'batal'): ?>
                                                        <form action="?<?= htmlspecialchars(http_build_query($_GET), ENT_QUOTES, 'UTF-8') ?>" method="POST" onsubmit="return confirm('Yakin ingin MEMBATALKAN tiket ini?');">
                                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                            <input type="hidden" name="id_peserta" value="<?= (int)$peserta['id'] ?>">
                                                            <input type="hidden" name="action" value="cancel">
                                                            <button type="submit" class="w-full justify-center text-red-600 bg-red-50 hover:bg-red-100 px-3 py-1.5 rounded-md transition font-medium border border-red-200 shadow-sm text-[11px]">
                                                                &#10005; Batalkan Tiket
                                                            </button>
                                                        </form>
                                                    <?php else: ?>
                                                        <form action="?<?= htmlspecialchars(http_build_query($_GET), ENT_QUOTES, 'UTF-8') ?>" method="POST" onsubmit="return confirm('Pulihkan tiket ini ke status Belum Bayar?');">
                                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                            <input type="hidden" name="id_peserta" value="<?= (int)$peserta['id'] ?>">
                                                            <input type="hidden" name="action" value="unverify">
                                                            <button type="submit" class="w-full justify-center text-slate-600 bg-white hover:bg-slate-100 px-3 py-1.5 rounded-md transition font-medium border border-slate-300 shadow-sm text-[11px]">
                                                                Pulihkan (Belum Bayar)
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>

                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <?php if ($totalRecords > 0): ?>
                    <div class="px-6 py-4 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between bg-slate-50/50 gap-4">
                        <div class="text-xs text-slate-500 font-medium">
                            Menampilkan <span class="font-bold text-slate-700"><?= $offset + 1 ?></span> sampai <span class="font-bold text-slate-700"><?= min($offset + $limit, $totalRecords) ?></span> dari <span class="font-bold text-slate-700"><?= $totalRecords ?></span> entri
                        </div>
                        
                        <?php if ($totalPages > 1): ?>
                        <div class="flex space-x-1">
                            <?php
                            $queryParams = $_GET;
                            
                            if ($page > 1) {
                                $queryParams['page'] = $page - 1;
                                $prevUrl = '?' . http_build_query($queryParams);
                                echo '<a href="'.htmlspecialchars($prevUrl, ENT_QUOTES, 'UTF-8').'" class="px-3 py-1.5 border border-slate-200 bg-white text-slate-600 rounded hover:bg-slate-50 text-xs font-bold transition-colors">Prev</a>';
                            }
                            
                            $startPage = max(1, $page - 2);
                            $endPage = min($totalPages, $page + 2);
                            for ($i = $startPage; $i <= $endPage; $i++) {
                                $queryParams['page'] = $i;
                                $url = '?' . http_build_query($queryParams);
                                $active = $i === $page ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50';
                                echo '<a href="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'" class="px-3 py-1.5 border rounded text-xs font-bold transition-colors '.$active.'">'.$i.'</a>';
                            }
                            
                            if ($page < $totalPages) {
                                $queryParams['page'] = $page + 1;
                                $nextUrl = '?' . http_build_query($queryParams);
                                echo '<a href="'.htmlspecialchars($nextUrl, ENT_QUOTES, 'UTF-8').'" class="px-3 py-1.5 border border-slate-200 bg-white text-slate-600 rounded hover:bg-slate-50 text-xs font-bold transition-colors">Next</a>';
                            }
                            ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                </div>
            </div>
        </main>
    </div>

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
                <iframe id="buktiFrame" src="" class="hidden w-full h-[60vh] rounded border border-slate-200 bg-white shadow-sm"></iframe>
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