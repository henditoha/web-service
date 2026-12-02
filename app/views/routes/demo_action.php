<?php
// demo_action.php - Proses Simpan & Tampilkan Tautan (Tanpa Email)
require_once APP_ROOT . '/config.php';
Session::start();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. Validasi Keamanan (Wajib Lolos SonarQube)
    if (!Csrf::validateRequest()) {
        die("Akses ditolak. Sesi keamanan tidak valid. Silakan kembali ke form.");
    }

    $pdo = getDbConnection();

    $readText = static function (string $key): string {
        $value = $_POST[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    };
    $nama = $readText('nama');
    $institusi = $readText('institusi');
    $email = $readText('email');
    $no_hp = $readText('no_hp');
    $produk = $readText('produk_minat');
    $peran = $readText('peran') === 'Lainnya'
        ? $readText('peran_lainnya')
        : $readText('peran');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        die("Format email tidak valid.");
    }

    try {
        $contents = new ContentRepository($pdo);
        if ($contents->isPremiumTitle($produk)) {
            $memberId = (int)Session::get('membership_member_id', 0);
            if ($memberId === 0 || !(new MembershipRepository($pdo))->isMemberActive($memberId)) {
                http_response_code(403);
                exit('Tautan ini hanya tersedia untuk anggota aktif.');
            }
        }

        (new DemoRequestRepository($pdo))->create($nama, $institusi, $peran, $email, $no_hp, $produk);

        // 4. Ambil Link Download
        $downloadLink = $contents->findDownloadLinkByTitle($produk);
        $finalDownloadLink = is_string($downloadLink) && Validator::productLink($downloadLink) !== null
            ? $downloadLink
            : 'https://drive.google.com/';

        // 5. TAMPILAN HALAMAN SUKSES
        ?>
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Permintaan Berhasil - Portal HPII Banten</title>
            <script src="https://cdn.tailwindcss.com"></script>
            <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
            <style>
                body { font-family: 'Plus Jakarta Sans', sans-serif; }
                #copyTooltip { opacity: 0; transition: opacity 0.2s ease-in-out; pointer-events: none; }
                #copyTooltip.show { opacity: 1; }
            </style>
        </head>
        <body class="bg-slate-50 min-h-screen flex items-center justify-center p-4">

            <div class="max-w-2xl w-full bg-white rounded-3xl shadow-xl border border-slate-200 overflow-hidden transform hover:-translate-y-1 transition-all duration-300">

                <div class="p-10 border-b border-slate-100 text-center">
                    <div class="w-20 h-20 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-6 border-4 border-white shadow-inner">
                        <svg class="w-10 h-10 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path>
                        </svg>
                    </div>
                    <h2 class="text-3xl font-extrabold text-slate-900 tracking-tight">Permintaan Berhasil!</h2>
                    <p class="text-slate-600 mt-2 text-base font-medium">Terima kasih, <?= htmlspecialchars($nama, ENT_QUOTES, 'UTF-8') ?>.</p>
                </div>

                <div class="p-10 space-y-8">
                    <p class="text-slate-700 text-lg leading-relaxed">
                        Data Anda telah kami catat. Berikut adalah tautan unduhan dokumen / akses demo untuk Sistem <b><?= htmlspecialchars($produk, ENT_QUOTES, 'UTF-8') ?></b>:
                    </p>

                    <div class="bg-white border-2 border-blue-200 rounded-2xl p-2.5 relative flex items-center shadow-sm hover:border-blue-400 transition-colors">

                        <div class="flex-shrink-0 w-12 h-12 rounded-xl bg-blue-50 flex items-center justify-center mr-4 border border-blue-100">
                             <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                 <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path>
                             </svg>
                        </div>

                        <input type="text" id="linkDownload" value="<?= htmlspecialchars($finalDownloadLink, ENT_QUOTES, 'UTF-8') ?>"
                               class="bg-transparent w-full text-slate-800 font-bold outline-none text-base pr-28 truncate selection:bg-blue-200" readonly>

                        <div class="absolute right-3 flex items-center space-x-2">

                            <a href="<?= htmlspecialchars($finalDownloadLink, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer"
                               class="w-10 h-10 bg-blue-50 hover:bg-blue-600 rounded-lg text-blue-600 hover:text-white flex items-center justify-center border border-blue-100 transition-all active:scale-95 group" title="Buka Tautan">
                                 <svg class="w-5 h-5 group-hover:scale-110 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                     <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path>
                                 </svg>
                            </a>

                            <div class="relative">
                                <span id="copyTooltip" class="absolute -top-10 left-1/2 -translate-x-1/2 bg-slate-800 text-white text-xs font-bold py-1.5 px-3 rounded shadow-lg whitespace-nowrap z-10">Tersalin!</span>
                                <button type="button" onclick="copyToClipboard()"
                                        class="w-10 h-10 bg-blue-50 hover:bg-blue-600 rounded-lg text-blue-600 hover:text-white flex items-center justify-center border border-blue-100 transition-all active:scale-95 group" title="Salin Tautan">
                                     <svg id="copyIcon" class="w-5 h-5 group-hover:scale-110 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                         <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path>
                                     </svg>
                                </button>
                            </div>

                        </div>
                    </div>

                    <hr class="border-t-2 border-slate-100 my-8">

                    <div class="flex justify-center mt-8">
                        <a href="index.php" class="w-full text-center bg-red-600 hover:bg-red-700 text-white font-extrabold py-4 px-6 rounded-xl transition-all shadow-lg shadow-red-500/30 flex items-center justify-center transform hover:-translate-y-1 active:scale-95 text-base">
                            <svg class="w-5 h-5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"></path>
                            </svg>
                            Kembali ke Beranda
                        </a>
                    </div>
                </div>

                <div class="p-5 bg-slate-50 border-t border-slate-100 text-center">
                    <p class="text-xs text-slate-400 font-semibold tracking-wide uppercase">&copy; <?= date('Y') ?> HPII Provinsi Banten - Partner Solusi Digital</p>
                </div>
            </div>

            <script>
                function copyToClipboard() {
                    const copyText = document.getElementById("linkDownload");
                    const tooltip = document.getElementById("copyTooltip");

                    copyText.select();
                    copyText.setSelectionRange(0, 99999);

                    navigator.clipboard.writeText(copyText.value).then(() => {
                        tooltip.classList.add('show');
                        setTimeout(() => tooltip.classList.remove('show'), 2000);
                    }).catch(err => {
                        alert('Gagal menyalin tautan. Silakan salin secara manual.');
                    });
                }
            </script>
        </body>
        </html>
        <?php
        exit();

    } catch (PDOException $e) {
        error_log("Database Error: " . $e->getMessage());
        echo "<script>alert('Terjadi kesalahan database saat memproses permintaan Anda.'); window.history.back();</script>";
    }
} else {
    header("Location: index.php");
    exit();
}
