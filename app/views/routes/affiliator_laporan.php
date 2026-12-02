<?php
// affiliator_laporan.php

require_once APP_ROOT . '/config.php';
Session::start();
Session::requireRole(['admin']);

$fullName = $_SESSION['full_name'] ?? 'Admin HPII';
$userRole = $_SESSION['role'] ?? 'admin';

$successMessage = '';
$errorMessage = '';
$listAcara = [];
$pendingJson = '{}'; // Nilai default agar Javascript tidak SyntaxError jika terjadi kegagalan sistem

Csrf::token();

// Menangkap parameter filter dari URL
$filterAcara = filter_input(INPUT_GET, 'filter_acara', FILTER_VALIDATE_INT) ?? '';

try {
    $pdo = getDbConnection();
    $commissions = new CommissionRepository($pdo);

    // PROSES PENCAIRAN DANA (DENGAN CHECKBOX PESERTA)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cairkan') {
        $idAffiliator = filter_input(INPUT_POST, 'id_affiliator', FILTER_VALIDATE_INT);
        $csrfToken = filter_input(INPUT_POST, 'csrf_token', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $pesertaIds = $_POST['peserta_ids'] ?? [];

        if (!$csrfToken || !Csrf::validate($csrfToken)) {
            $errorMessage = "Sesi tidak valid. Silakan muat ulang halaman.";
        } elseif (!$idAffiliator || empty($pesertaIds) || !is_array($pesertaIds)) {
            $errorMessage = "Pilih minimal satu peserta untuk dicairkan komisinya.";
        } elseif (isset($_FILES['bukti_transfer']) && ($_FILES['bukti_transfer']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            try {
                $tujuanPath = PrivateFiles::saveProof($_FILES['bukti_transfer'], 'payout-proofs');
                try {
                    $commissions->createPayout($idAffiliator, $pesertaIds, $tujuanPath);
                    $successMessage = "Pencairan berhasil. Status komisi peserta telah diperbarui.";
                } catch (Throwable $exception) {
                    if (!PrivateFiles::delete($tujuanPath)) {
                        error_log('Gagal menghapus bukti transfer setelah transaksi pencairan gagal: ' . $tujuanPath);
                    }
                    error_log('Gagal memproses pencairan afiliator: ' . $exception->getMessage());
                    $errorMessage = $exception instanceof DomainException || $exception instanceof InvalidArgumentException
                        ? $exception->getMessage()
                        : "Gagal memproses pencairan. Silakan coba kembali.";
                }
            } catch (RuntimeException $exception) {
                $errorMessage = $exception->getMessage();
            }
        } else {
            $errorMessage = "Anda harus mengunggah file bukti transfer.";
        }
    }

    // Mengambil daftar acara untuk dropdown filter
    $listAcara = $commissions->findEvents();

    // 1. AMBIL REKAP AFILIATOR
    $eventFilter = $filterAcara ? (int)$filterAcara : null;
    $rekapAfiliator = $commissions->findSummary($eventFilter);

    // ==========================================
    // LOGIKA EXPORT KE EXCEL (XLS)
    // ==========================================
    if (isset($_GET['action']) && $_GET['action'] === 'export_excel') {
        $filename = "Laporan_Komisi_Afiliator_" . date('Y-m-d_H-i-s') . ".xls";
        
        header("Content-Type: application/vnd.ms-excel; charset=utf-8");
        header("Content-Disposition: attachment; filename=\"$filename\"");
        header("Pragma: no-cache");
        header("Expires: 0");

        $safeSpreadsheetText = static function ($value): string {
            $value = (string)($value ?? '');
            return preg_match('/\A[\s]*[=+\-@]/u', $value) === 1 ? "'" . $value : $value;
        };
        echo '<table border="1">';
        echo '<tr>';
        echo '<th style="background-color: #f8fafc;">Nama Afiliator</th>';
        echo '<th style="background-color: #f8fafc;">Kode Referral</th>';
        echo '<th style="background-color: #f8fafc;">No. WhatsApp</th>';
        echo '<th style="background-color: #f8fafc;">Nama Bank</th>';
        echo '<th style="background-color: #f8fafc;">No. Rekening</th>';
        echo '<th style="background-color: #f8fafc;">Atas Nama</th>';
        echo '<th style="background-color: #f8fafc;">Total Referensi</th>';
        echo '<th style="background-color: #f8fafc;">Total Komisi (Rp)</th>';
        echo '<th style="background-color: #f8fafc;">Sudah Dibayar (Rp)</th>';
        echo '<th style="background-color: #f8fafc;">Sisa Saldo (Rp)</th>';
        echo '</tr>';

        foreach ($rekapAfiliator as $af) {
            echo '<tr>';
            echo '<td>' . htmlspecialchars($safeSpreadsheetText($af['nama_lengkap']), ENT_QUOTES, 'UTF-8') . '</td>';
            echo '<td>' . htmlspecialchars($safeSpreadsheetText($af['kode_referral']), ENT_QUOTES, 'UTF-8') . '</td>';
            echo '<td>' . htmlspecialchars($safeSpreadsheetText($af['no_whatsapp']), ENT_QUOTES, 'UTF-8') . '</td>';
            echo '<td>' . htmlspecialchars($safeSpreadsheetText($af['nama_bank'] ?: '-'), ENT_QUOTES, 'UTF-8') . '</td>';
            echo '<td style="mso-number-format:\'\@\';">' . htmlspecialchars($safeSpreadsheetText($af['no_rek'] ?: '-'), ENT_QUOTES, 'UTF-8') . '</td>';
            echo '<td>' . htmlspecialchars($safeSpreadsheetText($af['nama_pemilik'] ?: '-'), ENT_QUOTES, 'UTF-8') . '</td>';
            echo '<td>' . (int)$af['total_referensi'] . '</td>';
            echo '<td>' . (int)$af['total_komisi'] . '</td>';
            echo '<td>' . (int)$af['total_dibayar'] . '</td>';
            echo '<td>' . (int)$af['sisa_saldo'] . '</td>';
            echo '</tr>';
        }
        echo '</table>';
        exit();
    }

    // 2. AMBIL RIWAYAT PENCAIRAN
    $riwayatPencairan = $commissions->findPayoutHistory();

    // 3. AMBIL DATA PESERTA YANG BELUM CAIR (Untuk Form Modal JSON)
    $allPending = $commissions->findPendingParticipants($eventFilter);
    
    $pendingByAff = [];
    foreach($allPending as $row) {
        $pendingByAff[$row['id_affiliator']][$row['nama_acara']][] = $row;
    }
    // Encode data ke JSON agar bisa dibaca Javascript
    if (!empty($pendingByAff)) {
        $pendingJson = json_encode($pendingByAff, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
    }

} catch (PDOException $e) {
    error_log("Kesalahan query laporan afiliator: " . $e->getMessage());
    $errorMessage = "Terjadi gangguan saat memuat data dari database.";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Komisi Afiliator | Portal HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        /* Kustom scrollbar untuk area checkbox */
        .custom-scroll::-webkit-scrollbar { width: 6px; }
        .custom-scroll::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 4px; }
        .custom-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
        .custom-scroll::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 flex h-screen overflow-hidden">

    <button id="sidebarOverlay" type="button" onclick="toggleSidebar()" aria-label="Tutup Sidebar" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden transition-opacity"></button>

    <?php
    $adminPageTitle = 'Pembayaran Komisi Afiliator';
    include_once APP_ROOT . '/app/views/partials/sidebar.php';
    ?>

    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <?php include APP_ROOT . '/app/views/partials/admin_header.php'; ?>

        <main class="flex-1 overflow-y-auto bg-slate-50 p-4 sm:p-6 lg:p-8">
            <div class="max-w-7xl mx-auto space-y-8">

                <?php if (!empty($errorMessage)): ?>
                    <div class="p-4 rounded-lg text-sm shadow-sm flex items-center bg-red-50 text-red-700 border border-red-200">
                        <svg class="w-5 h-5 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($successMessage)): ?>
                    <div class="p-4 rounded-lg text-sm shadow-sm flex items-center bg-green-50 text-green-700 border border-green-200">
                        <svg class="w-5 h-5 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        <?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
                    
                    <div class="p-6 border-b border-slate-100 bg-slate-50/50 flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
                        <div>
                            <h2 class="text-xl font-bold text-slate-800">Daftar Saldo Afiliator</h2>
                            <p class="text-sm text-slate-500 mt-1">Akumulasi komisi berdasarkan tiket yang sudah lunas dibayar peserta.</p>
                        </div>
                        
                        <form method="GET" action="affiliator_laporan.php" class="w-full lg:w-auto flex flex-wrap items-center gap-2">
                            <select name="filter_acara" onchange="this.form.submit()" class="flex-1 lg:w-72 px-4 py-2.5 border border-slate-300 rounded-lg text-sm font-medium bg-white focus:ring-2 focus:ring-blue-500 outline-none transition-all shadow-sm">
                                <option value="">-- Semua Agenda --</option>
                                <?php foreach ($listAcara as $opt): ?>
                                    <option value="<?= $opt['id'] ?>" <?= $filterAcara == $opt['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($opt['nama_acara'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            
                            <?php if (!empty($filterAcara)): ?>
                                <a href="affiliator_laporan.php" class="shrink-0 text-xs font-bold text-slate-500 hover:text-slate-700 bg-white hover:bg-slate-100 px-3 py-2.5 rounded-lg transition-colors border border-slate-200 shadow-sm" title="Reset Filter">
                                    Reset
                                </a>
                            <?php endif; ?>

                            <button type="submit" name="action" value="export_excel" class="shrink-0 bg-green-600 hover:bg-green-700 text-white font-bold py-2.5 px-4 rounded-lg text-sm shadow-sm transition-colors border border-green-700 flex items-center gap-2">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                Unduh XLS
                            </button>
                        </form>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-white text-slate-500 border-b border-slate-200 text-[11px] uppercase tracking-wider">
                                    <th class="p-4 font-semibold whitespace-nowrap">Afiliator & Info Bank</th>
                                    <th class="p-4 font-semibold text-center whitespace-nowrap">Total Referensi</th>
                                    <th class="p-4 font-semibold whitespace-nowrap">Total Komisi</th>
                                    <th class="p-4 font-semibold whitespace-nowrap">Sudah Dibayar</th>
                                    <th class="p-4 font-semibold whitespace-nowrap">Sisa Saldo</th>
                                    <th class="p-4 font-semibold text-center whitespace-nowrap">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-sm">
                                <?php if (empty($rekapAfiliator)): ?>
                                    <tr>
                                        <td colspan="6" class="p-12 text-center text-slate-500 font-medium">Belum ada komisi yang terkumpul pada filter yang dipilih.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($rekapAfiliator as $af): ?>
                                        <tr class="hover:bg-slate-50/80 transition-colors">
                                            <td class="p-4 align-middle whitespace-nowrap">
                                                <div class="font-bold text-slate-900"><?= htmlspecialchars($af['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></div>
                                                <div class="text-xs text-purple-600 font-bold mt-1 bg-purple-50 inline-block px-2 py-0.5 rounded border border-purple-100"><?= htmlspecialchars($af['kode_referral'], ENT_QUOTES, 'UTF-8') ?></div>
                                                
                                                <div class="text-xs text-slate-600 mt-2 flex items-center gap-1.5 bg-slate-100 p-1.5 rounded-md border border-slate-200">
                                                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path></svg>
                                                    <?php if (!empty($af['nama_bank']) && !empty($af['no_rek'])): ?>
                                                        <span class="font-semibold"><?= htmlspecialchars($af['nama_bank'], ENT_QUOTES, 'UTF-8') ?></span> - <?= htmlspecialchars($af['no_rek'], ENT_QUOTES, 'UTF-8') ?> <span class="text-slate-400">a.n</span> <?= htmlspecialchars($af['nama_pemilik'], ENT_QUOTES, 'UTF-8') ?>
                                                    <?php else: ?>
                                                        <span class="italic text-slate-400">Data rekening belum lengkap</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            
                                            <td class="p-4 align-middle text-center">
                                                <span class="font-extrabold text-slate-700 bg-slate-100 px-3 py-1 rounded-full text-xs border border-slate-200">
                                                    <?= (int)$af['total_referensi'] ?> Tiket
                                                </span>
                                            </td>
                                            
                                            <td class="p-4 align-middle font-semibold text-slate-700 whitespace-nowrap">
                                                Rp <?= number_format($af['total_komisi'], 0, ',', '.') ?>
                                            </td>

                                            <td class="p-4 align-middle font-semibold text-slate-500 whitespace-nowrap">
                                                Rp <?= number_format($af['total_dibayar'], 0, ',', '.') ?>
                                            </td>

                                            <td class="p-4 align-middle whitespace-nowrap">
                                                <div class="font-extrabold text-blue-600">Rp <?= number_format($af['sisa_saldo'], 0, ',', '.') ?></div>
                                            </td>

                                            <td class="p-4 align-middle text-center whitespace-nowrap">
                                                <?php if ($af['sisa_saldo'] > 0): ?>
                                                    <button type="button" onclick="openBayarModal(<?= (int)$af['id'] ?>, '<?= htmlspecialchars($af['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?>')" class="text-white bg-blue-600 hover:bg-blue-700 px-4 py-2 rounded-md transition font-bold shadow-sm text-xs border border-blue-700">
                                                        Cairkan Dana
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-xs font-bold text-green-600 bg-green-50 px-3 py-1.5 rounded-md border border-green-200 inline-block">Lunas</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden flex flex-col h-full">
                    <div class="p-6 border-b border-slate-100 bg-slate-50/50">
                        <h2 class="text-xl font-bold text-slate-800">Riwayat Pencairan Payout</h2>
                        <p class="text-sm text-slate-500 mt-1">Daftar transfer dana komisi yang telah dikirimkan ke afiliator.</p>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-white text-slate-500 border-b border-slate-200 text-[11px] uppercase tracking-wider">
                                    <th class="p-4 font-semibold whitespace-nowrap">Tanggal</th>
                                    <th class="p-4 font-semibold whitespace-nowrap">Afiliator</th>
                                    <th class="p-4 font-semibold whitespace-nowrap">Nominal Transfer</th>
                                    <th class="p-4 font-semibold text-center whitespace-nowrap">Bukti Transfer</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-sm">
                                <?php if (empty($riwayatPencairan)): ?>
                                    <tr>
                                        <td colspan="4" class="p-12 text-center text-slate-500 font-medium">Belum ada riwayat pembayaran.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($riwayatPencairan as $rw): ?>
                                        <tr class="hover:bg-slate-50/80 transition-colors">
                                            <td class="p-4 align-middle whitespace-nowrap text-slate-500 text-xs">
                                                <?= date('d M Y, H:i', strtotime($rw['tanggal_pencairan'])) ?>
                                            </td>
                                            
                                            <td class="p-4 align-middle whitespace-nowrap">
                                                <div class="font-bold text-slate-900"><?= htmlspecialchars($rw['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></div>
                                                <div class="text-[10px] text-slate-500 mt-0.5">Kode: <?= htmlspecialchars($rw['kode_referral'], ENT_QUOTES, 'UTF-8') ?></div>
                                            </td>

                                            <td class="p-4 align-middle whitespace-nowrap">
                                                <div class="font-extrabold text-green-600">Rp <?= number_format($rw['nominal'], 0, ',', '.') ?></div>
                                            </td>

                                            <td class="p-4 align-middle text-center whitespace-nowrap">
                                                <button type="button" onclick="showBukti('proof.php?type=payout&amp;id=<?= (int)$rw['id'] ?>', <?= PrivateFiles::isImage((string)$rw['bukti_transfer']) ? 'true' : 'false' ?>)" class="inline-flex items-center gap-1.5 text-xs font-bold text-blue-600 hover:text-blue-800 transition-colors bg-blue-50 hover:bg-blue-100 px-3 py-1.5 rounded border border-blue-200">
                                                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                                    Lihat PDF/Foto
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <div id="bayarModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm hidden items-center justify-center z-50 px-4 transition-opacity">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg mx-auto overflow-hidden flex flex-col max-h-[90vh]">
            <div class="p-5 border-b border-slate-100 flex justify-between items-center bg-slate-50 shrink-0">
                <h3 class="text-lg font-bold text-slate-800">Pencairan Dana Afiliator</h3>
                <button type="button" onclick="closeBayarModal()" class="text-slate-400 hover:text-red-500 text-2xl leading-none" aria-label="Tutup Form">&times;</button>
            </div>
            
            <div class="p-6 overflow-y-auto custom-scroll">
                <form action="affiliator_laporan.php" method="POST" enctype="multipart/form-data" class="space-y-4" onsubmit="return validatePencairan()">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="cairkan">
                    <input type="hidden" name="id_affiliator" id="form_id_affiliator" value="">

                    <div class="bg-blue-50 p-4 rounded-xl border border-blue-100 mb-2 flex justify-between items-center">
                        <div>
                            <p class="text-[11px] text-blue-600 font-bold uppercase mb-1">Penerima Dana:</p>
                            <p class="font-extrabold text-slate-900 text-lg" id="form_nama_affiliator">-</p>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1.5" for="filter_acara_modal">Tampilkan Tiket Berdasarkan Agenda:</label>
                        <select id="filter_acara_modal" onchange="applyFilterAcara()" class="w-full px-4 py-2 border border-slate-300 rounded-lg text-sm bg-white focus:ring-2 focus:ring-blue-500 outline-none transition-all shadow-sm">
                            <option value="all">-- Semua Agenda --</option>
                            </select>
                    </div>

                    <div>
                        <div class="flex justify-between items-end mb-2 mt-4">
                            <label class="block text-sm font-semibold text-slate-700">Pilih Tiket (Peserta)</label>
                            <button type="button" onclick="selectAllPeserta()" class="text-[11px] font-bold text-blue-600 hover:underline">Pilih Semua (Yang Tampil)</button>
                        </div>
                        
                        <div id="container_checkbox" class="max-h-56 overflow-y-auto border border-slate-200 rounded-xl p-1 bg-slate-50 custom-scroll">
                            </div>
                        <p id="error_checkbox" class="text-xs text-red-500 font-bold hidden mt-1">Silakan pilih minimal satu tiket!</p>
                    </div>

                    <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 flex justify-between items-center mt-2">
                        <span class="text-sm font-semibold text-slate-500">Total Dicairkan:</span>
                        <span class="text-2xl font-extrabold text-slate-900" id="display_nominal">Rp 0</span>
                    </div>

                    <div>
                        <label for="bukti_transfer" class="block text-sm font-semibold text-slate-700 mb-1.5">Unggah Bukti Transfer <span class="text-red-500">*</span></label>
                        <input type="file" id="bukti_transfer" name="bukti_transfer" accept=".jpg,.jpeg,.png,.pdf" required class="block w-full text-sm text-slate-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-sm file:font-bold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 cursor-pointer border border-slate-300 rounded-xl bg-white p-1 transition-all focus:ring-2 focus:ring-blue-500 outline-none">
                        <p class="text-[10px] text-slate-500 mt-1">Format: JPG, PNG, PDF. Maksimal 2MB.</p>
                    </div>

                    <div class="pt-5 mt-2 border-t border-slate-100 flex justify-end space-x-3">
                        <button type="button" onclick="closeBayarModal()" class="px-5 py-2.5 bg-white border border-slate-300 text-slate-700 font-semibold rounded-lg hover:bg-slate-50 transition-colors text-sm">Batal</button>
                        <button type="submit" class="px-5 py-2.5 bg-blue-600 text-white font-bold rounded-lg hover:bg-blue-700 shadow-sm transition-colors text-sm flex items-center">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                            Konfirmasi Pencairan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div id="buktiModal" class="fixed inset-0 z-[100] hidden bg-slate-900/60 backdrop-blur-sm items-center justify-center p-4 transition-opacity">
        <div class="bg-white rounded-2xl w-full max-w-2xl mx-auto overflow-hidden shadow-2xl flex flex-col max-h-[90vh]">
            <div class="flex justify-between items-center p-4 border-b border-slate-100 bg-slate-50">
                <h3 class="font-bold text-slate-800 text-sm">Bukti Pembayaran Komisi</h3>
                <button type="button" onclick="closeBukti()" class="text-slate-400 hover:text-red-500 transition-colors bg-white hover:bg-red-50 p-1.5 rounded-lg border border-slate-200" aria-label="Tutup Popup">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            <div class="p-4 bg-slate-100 flex-1 overflow-hidden flex justify-center items-center relative min-h-[50vh]">
                <img id="buktiImg" src="" alt="Bukti Transfer" class="hidden w-full h-[60vh] object-contain rounded bg-transparent">
                <iframe id="buktiFrame" src="" class="hidden w-full h-[60vh] rounded border border-slate-200 bg-white shadow-sm" title="Pratinjau Bukti"></iframe>
            </div>
        </div>
    </div>

    <script>
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const bayarModal = document.getElementById('bayarModal');
        
        const buktiModal = document.getElementById('buktiModal');
        const img = document.getElementById('buktiImg');
        const frame = document.getElementById('buktiFrame');

        // Mengambil data JSON yang disiapkan oleh PHP (Sudah di-group by id_affiliator lalu nama_acara)
        const pendingData = <?= $pendingJson ?>;

        function toggleSidebar() {
            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        }

        // Fungsi membuka modal pencairan
        function openBayarModal(idAff, namaAff) {
            document.getElementById('form_id_affiliator').value = idAff;
            document.getElementById('form_nama_affiliator').innerText = namaAff;
            
            const filterSelect = document.getElementById('filter_acara_modal');
            const container = document.getElementById('container_checkbox');
            
            // Reset Dropdown & Container
            filterSelect.innerHTML = '<option value="all">-- Semua Agenda --</option>';
            container.innerHTML = '';
            
            if (pendingData[idAff] && Object.keys(pendingData[idAff]).length > 0) {
                // Iterasi per grup nama_acara untuk memasukkan dropdown dan merender list
                for (const [namaAcara, pesertaList] of Object.entries(pendingData[idAff])) {
                    
                    // Tambahkan ke dropdown filter
                    const opt = document.createElement('option');
                    opt.value = namaAcara;
                    opt.innerText = namaAcara;
                    filterSelect.appendChild(opt);
                    
                    // Buat wadah group peserta
                    const groupContainer = document.createElement('div');
                    groupContainer.className = 'peserta-group mb-3 border border-slate-200 rounded-xl bg-white shadow-sm overflow-hidden last:mb-0';
                    groupContainer.setAttribute('data-acara', namaAcara);
                    
                    // Header Grup Acara
                    const groupHeader = document.createElement('div');
                    groupHeader.className = 'bg-slate-100 px-3 py-2 border-b border-slate-200 flex justify-between items-center';
                    const eventName = document.createElement('span');
                    eventName.className = 'text-xs font-bold text-slate-700 uppercase truncate pr-2';
                    eventName.textContent = namaAcara;
                    const eventCount = document.createElement('span');
                    eventCount.className = 'text-[10px] bg-blue-100 text-blue-700 font-extrabold px-2 py-0.5 rounded-full shrink-0';
                    eventCount.textContent = `${pesertaList.length} Tiket`;
                    groupHeader.append(eventName, eventCount);
                    groupContainer.appendChild(groupHeader);
                    
                    // Body Peserta dalam Grup
                    const groupBody = document.createElement('div');
                    groupBody.className = 'p-1.5 space-y-1';
                    
                    pesertaList.forEach(function(ps) {
                        const div = document.createElement('div');
                        div.className = 'flex items-center justify-between p-2 hover:bg-blue-50 rounded-lg transition-colors cursor-pointer';
                        
                        const label = document.createElement('label');
                        label.className = 'flex items-center flex-1 cursor-pointer';
                        const checkbox = document.createElement('input');
                        checkbox.type = 'checkbox';
                        checkbox.name = 'peserta_ids[]';
                        checkbox.value = String(Number(ps.id));
                        checkbox.dataset.fee = String(Number(ps.fee_afiliator_final));
                        checkbox.className = 'w-4 h-4 text-blue-600 bg-slate-100 border-slate-300 rounded focus:ring-blue-500 cb-peserta';
                        checkbox.addEventListener('change', calculateTotal);
                        const nameContainer = document.createElement('div');
                        nameContainer.className = 'ml-3 flex flex-col';
                        const participantName = document.createElement('span');
                        participantName.className = 'text-sm font-bold text-slate-800 leading-tight';
                        participantName.textContent = ps.nama_peserta;
                        nameContainer.appendChild(participantName);
                        label.append(checkbox, nameContainer);
                        const fee = document.createElement('span');
                        fee.className = 'text-xs font-extrabold text-blue-600 shrink-0 ml-2';
                        fee.textContent = `Rp ${Number(ps.fee_afiliator_final).toLocaleString('id-ID')}`;
                        div.append(label, fee);
                        groupBody.appendChild(div);
                    });
                    
                    groupContainer.appendChild(groupBody);
                    container.appendChild(groupContainer);
                }
            } else {
                container.innerHTML = '<div class="p-4 text-center text-xs text-slate-500">Tidak ada tiket yang perlu dicairkan.</div>';
            }
            
            // Terapkan filter awal (Semua) dan tampilkan Modal
            filterSelect.value = 'all';
            applyFilterAcara();
            document.getElementById('error_checkbox').classList.add('hidden');
            bayarModal.classList.replace('hidden', 'flex');
        }

        // Fungsi Filter untuk Hide/Show elemen (Group Agenda) berdasarkan Dropdown Modal
        function applyFilterAcara() {
            const filterValue = document.getElementById('filter_acara_modal').value;
            const groups = document.querySelectorAll('.peserta-group');
            
            groups.forEach(group => {
                if (filterValue === 'all' || group.getAttribute('data-acara') === filterValue) {
                    group.style.display = 'block'; // Tampilkan grup ini
                } else {
                    group.style.display = 'none'; // Sembunyikan grup ini
                }
            });
        }

        function closeBayarModal() {
            bayarModal.classList.replace('flex', 'hidden');
        }

        // Kalkulasi total nominal berdasarkan checkbox
        function calculateTotal() {
            let total = 0;
            const checkboxes = document.querySelectorAll('.cb-peserta:checked');
            checkboxes.forEach(function(cb) {
                total += parseInt(cb.getAttribute('data-fee'));
            });
            document.getElementById('display_nominal').innerText = 'Rp ' + total.toLocaleString('id-ID');
            return total;
        }

        // Fitur pilih semua checkbox (Hanya memilih checkbox yang SEDANG TAMPIL di filter)
        function selectAllPeserta() {
            const allGroups = document.querySelectorAll('.peserta-group');
            let visibleCheckboxes = [];
            
            allGroups.forEach(group => {
                if (group.style.display !== 'none') {
                    const cbs = group.querySelectorAll('.cb-peserta');
                    cbs.forEach(cb => visibleCheckboxes.push(cb));
                }
            });
            
            let allChecked = true;
            visibleCheckboxes.forEach(function(cb) {
                if (!cb.checked) allChecked = false;
            });
            
            visibleCheckboxes.forEach(function(cb) {
                cb.checked = !allChecked;
            });
            
            calculateTotal();
        }

        // Validasi minimal 1 checkbox sebelum submit
        function validatePencairan() {
            const checkboxes = document.querySelectorAll('.cb-peserta:checked');
            if (checkboxes.length === 0) {
                document.getElementById('error_checkbox').classList.remove('hidden');
                return false; // Batalkan submit
            }
            return true; // Lanjutkan submit
        }

        // Fungsi pratinjau bukti PDF / Gambar
        function showBukti(url, isImage) {
            if (buktiModal && img && frame) {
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
                
                buktiModal.classList.replace('hidden', 'flex');
            }
        }

        function closeBukti() {
            if (buktiModal && img && frame) {
                img.src = '';
                frame.src = '';
                buktiModal.classList.replace('flex', 'hidden');
            }
        }
    </script>
</body>
</html>