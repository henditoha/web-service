<?php
// affiliator_view.php

require_once APP_ROOT . '/config.php';
Session::start();
Session::requireRole(['admin']);

$fullName = $_SESSION['full_name'] ?? 'Pengguna';
$userRole = $_SESSION['role'] ?? 'staff';

// Generate CSRF Token
Csrf::token();

$pdo = getDbConnection();

// Tangkap flash message
$flashMessage = $_SESSION['flash_message'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash_message'], $_SESSION['flash_type']);

// Proses Reset PIN Afiliator
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reset_pin') {
    $csrfToken = filter_input(INPUT_POST, 'csrf_token', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '';
    
    // Menggunakan hash_equals untuk keamanan Timing Attack (SonarQube requirement)
    if (!empty($csrfToken) && Csrf::validate($csrfToken)) {
        $resetId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        if ($resetId) {
            try {
                // Generate PIN baru 6 digit secara acak dan aman
                $newPin = (string)random_int(100000, 999999);
                
                // Enkripsi PIN baru sebelum masuk database
                $hashedPin = password_hash($newPin, PASSWORD_DEFAULT);
                
                (new AffiliateRepository($pdo))->resetPin($resetId, $hashedPin);
                
                // Berikan flash message berisi PIN baru agar Admin bisa memberitahu afiliator
                $_SESSION['flash_message'] = "PIN berhasil direset! PIN Baru: " . $newPin . " (Harap salin dan infokan ke afiliator).";
                $_SESSION['flash_type'] = "success";
                header("Location: affiliator_view.php");
                exit();
            } catch (Throwable $e) {
                error_log('Gagal mereset PIN afiliator: ' . $e->getMessage());
                $_SESSION['flash_message'] = "Gagal mereset PIN. Silakan coba kembali.";
                $_SESSION['flash_type'] = "error";
                header("Location: affiliator_view.php");
                exit();
            }
        }
    } else {
        $_SESSION['flash_message'] = "Validasi token keamanan gagal. Silakan muat ulang halaman.";
        $_SESSION['flash_type'] = "error";
        header("Location: affiliator_view.php");
        exit();
    }
}

// Ambil semua data afiliator
$affiliators = [];
try {
    $affiliators = (new AffiliateRepository($pdo))->findAll();
} catch (PDOException $e) {
    error_log('Gagal memuat data afiliator: ' . $e->getMessage());
    $flashMessage = 'Gagal memuat data afiliator. Silakan coba kembali.';
    $flashType = 'error';
}

// Fungsi format nomor WA untuk link
function formatWaLink(string $nomor): string {
    $nomor = preg_replace('/\D/', '', $nomor);
    if (strpos($nomor, '0') === 0) {
        $nomor = '62' . substr($nomor, 1);
    }
    return $nomor;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Afiliator | Portal Admin HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 flex h-screen overflow-hidden selection:bg-blue-200">

    <button id="sidebarOverlay" type="button" onclick="toggleSidebar()" aria-label="Tutup Sidebar" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden transition-opacity"></button>

    <?php
    $adminPageTitle = 'Manajemen Afiliator';
    include_once APP_ROOT . '/app/views/partials/sidebar.php';
    ?>

    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <?php include APP_ROOT . '/app/views/partials/admin_header.php'; ?>

        <main class="flex-1 overflow-y-auto bg-slate-50 p-4 sm:p-6 lg:p-8 custom-scrollbar">
            <div class="max-w-7xl mx-auto pb-12">
                
                <?php if (!empty($flashMessage)): ?>
                    <div class="p-4 mb-6 rounded-xl text-sm shadow-sm flex items-center <?= $flashType === 'success' ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200' ?>">
                        <?php if($flashType === 'success'): ?>
                            <svg class="w-5 h-5 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        <?php else: ?>
                            <svg class="w-5 h-5 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <?php endif; ?>
                        <span class="font-semibold"><?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                <?php endif; ?>

                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row justify-between items-start sm:items-center space-y-4 sm:space-y-0 bg-slate-50/50">
                        <div>
                            <h2 class="text-xl font-extrabold text-slate-800">Daftar Afiliator Terdaftar</h2>
                            <p class="text-sm text-slate-500 mt-1 font-medium">Data mitra yang membantu mempromosikan agenda HPII Banten.</p>
                        </div>
                        <div class="bg-indigo-50 text-indigo-700 px-4 py-2 rounded-lg font-bold text-sm border border-indigo-100 shadow-sm flex items-center">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                            Total: <?= count($affiliators) ?> Mitra
                        </div>
                    </div>
                    
                    <div class="overflow-x-auto custom-scrollbar">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-white text-slate-400 border-b border-slate-200 text-[11px] uppercase tracking-wider">
                                    <th class="p-5 font-bold w-12 text-center">No</th>
                                    <th class="p-5 font-bold">Identitas Mitra</th>
                                    <th class="p-5 font-bold">Kode Referal</th>
                                    <th class="p-5 font-bold">Info Rekening</th>
                                    <th class="p-5 font-bold text-center">Trafik / Klik</th>
                                    <th class="p-5 font-bold text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-sm">
                                <?php if (empty($affiliators)): ?>
                                    <tr>
                                        <td colspan="6" class="p-12 text-center text-slate-500 font-medium">Belum ada afiliator yang terdaftar.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php $no = 1; foreach ($affiliators as $aff): ?>
                                        <tr class="hover:bg-slate-50/80 transition-colors">
                                            <td class="p-5 text-center text-slate-400 font-medium align-top">
                                                <?= $no++; ?>
                                            </td>
                                            
                                            <td class="p-5 align-top">
                                                <p class="font-extrabold text-slate-900 text-base mb-1">
                                                    <?= htmlspecialchars($aff['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?>
                                                </p>
                                                <div class="flex flex-col space-y-1">
                                                    <div class="flex items-center text-xs text-slate-500">
                                                        <svg class="w-3.5 h-3.5 mr-1.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                                                        <?= htmlspecialchars($aff['email'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </div>
                                                    <a href="https://wa.me/<?= formatWaLink($aff['no_whatsapp']) ?>" target="_blank" class="flex items-center text-xs text-[#25D366] font-semibold hover:underline w-max">
                                                        <svg class="w-3.5 h-3.5 mr-1.5 shrink-0" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51a12.8 12.8 0 0 0-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/></svg>
                                                        <?= htmlspecialchars($aff['no_whatsapp'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </a>
                                                </div>
                                                <div class="text-[10px] font-medium text-slate-400 mt-2 flex items-center">
                                                    <svg class="w-3 h-3 mr-1 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                                    Daftar: <?= date('d M Y, H:i', strtotime($aff['created_at'])); ?>
                                                </div>
                                            </td>

                                            <td class="p-5 align-top">
                                                <span class="inline-block bg-blue-50 text-blue-700 font-extrabold px-3 py-1.5 rounded-lg border border-blue-200 tracking-widest shadow-sm">
                                                    <?= htmlspecialchars($aff['kode_referral'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                            </td>

                                            <td class="p-5 align-top">
                                                <?php if (empty($aff['nama_bank']) || empty($aff['no_rek'])): ?>
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded-md text-[10px] font-bold bg-amber-50 text-amber-600 border border-amber-200 uppercase">
                                                        Belum Diatur
                                                    </span>
                                                <?php else: ?>
                                                    <div class="bg-slate-50 border border-slate-200 p-2.5 rounded-lg">
                                                        <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-0.5"><?= htmlspecialchars($aff['nama_bank'], ENT_QUOTES, 'UTF-8'); ?></p>
                                                        <p class="text-sm font-extrabold text-slate-800 tracking-wide mb-0.5"><?= htmlspecialchars($aff['no_rek'], ENT_QUOTES, 'UTF-8'); ?></p>
                                                        <p class="text-xs font-semibold text-slate-600 truncate max-w-[150px]" title="<?= htmlspecialchars($aff['nama_pemilik'], ENT_QUOTES, 'UTF-8'); ?>">
                                                            a.n <?= htmlspecialchars($aff['nama_pemilik'], ENT_QUOTES, 'UTF-8'); ?>
                                                        </p>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            
                                            <td class="p-5 text-center align-top">
                                                <div class="inline-flex flex-col items-center">
                                                    <span class="text-2xl font-extrabold text-slate-800 leading-none">
                                                        <?= number_format($aff['total_klik'] ?? 0, 0, ',', '.'); ?>
                                                    </span>
                                                    <span class="text-[10px] font-bold text-slate-400 uppercase mt-1">Klik Link</span>
                                                </div>
                                            </td>

                                            <td class="p-5 text-right align-top">
                                                <form action="affiliator_view.php" method="POST" onsubmit="return confirm('Apakah Anda yakin ingin mereset PIN afiliator ini? Sistem akan membuatkan 6 digit angka acak baru.');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <input type="hidden" name="action" value="reset_pin">
                                                    <input type="hidden" name="id" value="<?= htmlspecialchars((string)$aff['id'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <button type="submit" class="text-amber-600 hover:text-amber-800 bg-amber-50 hover:bg-amber-100 px-3 py-1.5 rounded-lg transition font-bold border border-amber-200 shadow-sm text-xs inline-flex items-center">
                                                        <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"></path></svg>
                                                        Reset PIN
                                                    </button>
                                                </form>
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

    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('-translate-x-full');
            document.getElementById('sidebarOverlay').classList.toggle('hidden');
        }
    </script>
</body>
</html>