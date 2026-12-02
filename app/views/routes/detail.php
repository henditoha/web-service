<?php
// detail.php (Halaman Baca Artikel Publik)

require_once APP_ROOT . '/config.php';

// 1. Tangkap parameter ID yang sudah terenkripsi dari URL
$encryptedId = $_GET['id'] ?? '';

// 2. Dekripsi ID kembali menjadi angka menggunakan fungsi di config.php
$articleId = decryptId($encryptedId, true);

// Inisialisasi variabel
$article = null;
$relatedArticles = [];
$error_message = '';
$isPremiumLocked = false;

if ($articleId) {
    try {
        $siteRepository = new PublicSiteRepository(getDbConnection());
        $article = $siteRepository->findPublishedContent((int)$articleId);

        if (!$article) {
            $error_message = 'Artikel tidak ditemukan atau telah ditarik dari publikasi.';
        } else {
            if ((int)$article['is_premium'] === 1) {
                Session::start();
                $memberId = (int)Session::get('membership_member_id', 0);
                $isPremiumLocked = $memberId === 0
                    || !(new MembershipRepository(getDbConnection()))->isMemberActive($memberId);
            }
            if (!$isPremiumLocked) {
                $relatedArticles = $siteRepository->findRelatedPublishedContents((int)$articleId);
            }
        }
    } catch (PDOException $e) {
        error_log("Kesalahan saat memuat detail artikel ID $articleId: " . $e->getMessage());
        $error_message = 'Terjadi kesalahan sistem saat memuat artikel.';
    }
} else {
    $error_message = 'Parameter artikel tidak valid atau rusak.';
}

/**
 * Fungsi untuk memformat tanggal secara elegan
 */
function formatTanggalLengkap(string $dateString): string {
    $date = new DateTime($dateString);
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];

    $tanggal = $date->format('d');
    $namaBulan = $bulan[(int)$date->format('m')];
    $tahun = $date->format('Y');

    return "$tanggal $namaBulan $tahun";
}

// Tentukan URL absolut untuk halaman dan gambar
$requestUri = $_SERVER['REQUEST_URI'];
$absolutePageUrl = appBaseUrl() . $requestUri;

$absoluteImageUrl = '';
if ($article && !empty($article['image_path'])) {
    $imgPath = ltrim($article['image_path'], '/');
    $absoluteImageUrl = appBaseUrl() . '/' . $imgPath;
}
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?= $article ? htmlspecialchars($article['title'], ENT_QUOTES, 'UTF-8') . ' | HPII Banten' : 'Terjadi Kesalahan | HPII Banten'; ?>
    </title>

    <?php if ($article): ?>
        <!-- Open Graph / Facebook / WhatsApp Share Metadata -->
        <meta property="og:type" content="article">
        <meta property="og:title" content="<?= htmlspecialchars($article['title'], ENT_QUOTES, 'UTF-8'); ?>">
        <meta property="og:description" content="<?= htmlspecialchars($isPremiumLocked ? 'Konten khusus untuk anggota HPII.' : mb_strimwidth(strip_tags(html_entity_decode($article['body'], ENT_QUOTES, 'UTF-8')), 0, 160, '...'), ENT_QUOTES, 'UTF-8'); ?>">
        <meta property="og:url" content="<?= htmlspecialchars($absolutePageUrl, ENT_QUOTES, 'UTF-8'); ?>">
        <?php if (!empty($absoluteImageUrl)): ?>
            <meta property="og:image" content="<?= htmlspecialchars($absoluteImageUrl, ENT_QUOTES, 'UTF-8'); ?>">
            <meta property="og:image:alt" content="<?= htmlspecialchars($article['title'], ENT_QUOTES, 'UTF-8'); ?>">
        <?php endif; ?>
    <?php endif; ?>

    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .article-body p { margin-bottom: 1.5rem; line-height: 1.8; color: #475569; font-weight: 500;}
        .article-body h1, .article-body h2, .article-body h3, .article-body h4 { color: #0f172a; font-weight: 800; margin-top: 2.5rem; margin-bottom: 1.25rem; line-height: 1.3; tracking: tight; }
        .article-body h1 { font-size: 2.25rem; }
        .article-body h2 { font-size: 1.875rem; }
        .article-body h3 { font-size: 1.5rem; }
        .article-body ul { list-style-type: disc; margin-left: 1.5rem; margin-bottom: 1.5rem; color: #475569; font-weight: 500;}
        .article-body ol { list-style-type: decimal; margin-left: 1.5rem; margin-bottom: 1.5rem; color: #475569; font-weight: 500;}
        .article-body li { margin-bottom: 0.5rem; line-height: 1.6; }
        .article-body strong, .article-body b { font-weight: 800; color: #0f172a; }
        .article-body em, .article-body i { font-style: italic; color: #64748b;}
        .article-body a { color: #2563eb; text-decoration: underline; text-underline-offset: 2px; font-weight: 600;}
        .article-body a:hover { color: #1d4ed8; }
        .article-body blockquote { border-left: 4px solid #cbd5e1; padding-left: 1.25rem; margin-bottom: 1.5rem; font-style: italic; color: #64748b; background-color: #f8fafc; padding: 1rem 1.25rem; border-radius: 0 0.5rem 0.5rem 0;}
        .article-body img { max-width: 100%; height: auto; border-radius: 1rem; margin-top: 2rem; margin-bottom: 2rem; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06); }
        .sidebar-card-hover { transition: all 0.3s ease; }
        .sidebar-card-hover:hover { transform: translateY(-2px); box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1); border-color: #bfdbfe; }
    </style>
</head>
<body class="bg-slate-50 antialiased text-slate-800 flex flex-col min-h-screen selection:bg-blue-200 selection:text-blue-900">

    <nav class="bg-white/80 backdrop-blur-xl sticky top-0 z-50 border-b border-slate-100 shadow-sm transition-all duration-300">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-20">
                <a href="index.php" class="flex items-center space-x-3 hover:opacity-80 transition-opacity py-2.5 group">
                    <img src="assets/logo-hpii.png" alt="Logo HPII Banten" class="h-11 w-auto group-hover:scale-105 transition-transform duration-300">
                    <span class="font-extrabold text-xl tracking-tight text-red-600 hidden sm:block">HPII <span class="text-blue-600">Banten</span></span>
                </a>
                <div class="hidden md:flex space-x-10 text-sm font-semibold">
                    <a href="index.php#tentang-kami" class="text-slate-500 hover:text-blue-600 transition-colors">Tentang Kami</a>
                    <a href="index.php#produk" class="text-slate-500 hover:text-blue-600 transition-colors">Produk</a>
                    <a href="index.php#solusi" class="text-slate-500 hover:text-blue-600 transition-colors">Solusi</a>
                    <a href="index.php#edukasi" class="text-slate-500 hover:text-blue-600 transition-colors">Edukasi</a>
                </div>
                <div>
                    <a href="login.php" class="text-sm font-bold text-blue-600 bg-blue-50 hover:bg-blue-600 hover:text-white px-6 py-2.5 rounded-full border border-blue-100 transition-all duration-300 shadow-sm">
                        Portal Karyawan &rarr;
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <main class="flex-grow max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 lg:py-16 w-full">
        <?php if ($article): ?>
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-12">
                <div class="lg:col-span-2">
                    <article class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden">
                        <header class="p-8 md:p-12 border-b border-slate-100 bg-slate-50/50">
                            <a href="index.php#edukasi" class="inline-flex items-center text-xs font-bold uppercase tracking-wider text-blue-600 mb-6 hover:text-blue-700 transition-colors group">
                                <span class="w-6 h-6 rounded-full bg-blue-100 flex items-center justify-center mr-2 group-hover:bg-blue-200 transition-colors">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                                </span>
                                Kembali ke Daftar Artikel
                            </a>
                            <h1 class="text-3xl md:text-4xl lg:text-5xl font-extrabold text-slate-900 mb-6 leading-tight tracking-tight">
                                <?= htmlspecialchars($article['title'], ENT_QUOTES, 'UTF-8'); ?>
                            </h1>
                            <div class="flex items-center text-sm font-semibold text-slate-500 bg-white inline-flex px-4 py-2 rounded-xl border border-slate-200 shadow-sm">
                                <svg class="w-5 h-5 mr-2 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                </svg>
                                Diterbitkan pada <?= htmlspecialchars(formatTanggalLengkap($article['created_at']), ENT_QUOTES, 'UTF-8'); ?>
                            </div>
                        </header>

                        <?php if (!empty($article['image_path'])): ?>
                            <div class="w-full bg-slate-100 relative border-b border-slate-100">
                                <img src="<?= htmlspecialchars($article['image_path'], ENT_QUOTES, 'UTF-8'); ?>"
                                     alt="Cover: <?= htmlspecialchars($article['title'], ENT_QUOTES, 'UTF-8'); ?>"
                                     class="w-full max-h-[500px] object-cover">
                            </div>
                        <?php endif; ?>

                        <div class="p-8 md:p-12 article-body text-lg">
                            <?php if ($isPremiumLocked): ?>
                                <div class="rounded-2xl bg-amber-50 p-8 text-center">
                                    <h2 class="text-2xl font-bold text-slate-900">Konten khusus anggota</h2>
                                    <p class="mt-3 text-slate-600">Daftar atau masuk dengan keanggotaan aktif untuk membaca artikel ini.</p>
                                    <div class="mt-6 flex justify-center gap-3">
                                        <a class="rounded-lg bg-blue-700 px-5 py-3 font-bold text-white" href="membership_register.php">Daftar anggota</a>
                                        <a class="rounded-lg border border-blue-700 px-5 py-3 font-bold text-blue-700" href="membership_login.php">Masuk anggota</a>
                                    </div>
                                </div>
                            <?php else: ?>
                            <?php
                                $rawBody = $article['body'];
                                $safeTitle = urlencode($article['title']);
                                $processedBody = str_replace('[TITLE]', $safeTitle, $rawBody);
                                echo HtmlSanitizer::sanitize(html_entity_decode($processedBody, ENT_QUOTES, 'UTF-8'));

                                // Format konten artikel untuk dibagikan ke WhatsApp secara utuh
                                $waBody = html_entity_decode($processedBody, ENT_QUOTES, 'UTF-8');
                                // Ganti tag HTML penataan teks agar rapi saat dikirim ke WA
                                $waBody = str_replace(
                                    ['<p>', '</p>', '<br>', '<br/>', '<br />', '<h2>', '</h2>', '<h3>', '</h3>', '<h4>', '</h4>', '<li>', '</li>'],
                                    ['', "\n\n", "\n", "\n", "\n", "\n\n*", "*\n\n", "\n\n*", "*\n\n", "\n\n*", "*\n\n", "- ", "\n"],
                                    $waBody
                                );
                                $waBody = strip_tags($waBody);
                                $waBody = preg_replace("/\n{3,}/", "\n\n", $waBody);
                                $waBody = trim($waBody);

                                // Batasi panjang teks agar tidak melebihi limit URL WhatsApp Web (sekitar 3000 karakter)
                                if (mb_strlen($waBody) > 3000) {
                                    $waBody = mb_substr($waBody, 0, 2900) . "...\n\n(Sebagian konten dipotong agar pas di WhatsApp)";
                                }

                                // Gabungkan judul, tanggal, gambar, isi artikel, dan tautan baca selengkapnya
                                $waText = "*" . $article['title'] . "*\n";
                                $waText .= "_" . formatTanggalLengkap($article['created_at']) . "_\n\n";

                                // Masukkan gambar cover di pesan WA jika ada
                                if (!empty($absoluteImageUrl)) {
                                    $waText .= "*Gambar Cover:* " . $absoluteImageUrl . "\n\n";
                                }

                                $waText .= $waBody . "\n\n";
                                $waText .= "*Baca selengkapnya di:* " . $absolutePageUrl;
                            ?>
                            <?php endif; ?>
                        </div>

                        <?php if (!$isPremiumLocked): ?>
                        <footer class="bg-slate-50 p-8 md:p-12 border-t border-slate-100 flex flex-col sm:flex-row justify-between items-center gap-4">
                            <span class="text-sm text-slate-500 font-bold uppercase tracking-wider">Bagikan Wawasan Ini</span>
                            <div class="flex flex-col sm:flex-row gap-3 w-full sm:w-auto">
                                <!-- Tombol Bagikan WhatsApp -->
                                <a href="https://api.whatsapp.com/send?text=<?= htmlspecialchars(urlencode($waText), ENT_QUOTES, 'UTF-8'); ?>" target="_blank"
                                   class="bg-emerald-50 border border-emerald-100 hover:bg-emerald-600 hover:text-white text-emerald-600 px-6 py-3 rounded-xl text-sm font-bold transition-all duration-300 shadow-sm hover:shadow-md flex items-center group w-full sm:w-auto justify-center">
                                    <svg class="w-4 h-4 mr-2 text-emerald-500 group-hover:text-white transition-colors" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946C.06 5.348 5.397.01 12.008.01c3.202.001 6.212 1.246 8.477 3.513 2.266 2.268 3.507 5.28 3.505 8.484-.004 6.657-5.34 11.997-11.953 11.997-2.005-.001-3.973-.5-5.729-1.448L0 24zm6.59-4.846c1.666.988 3.311 1.485 5.35 1.486 5.517 0 10.005-4.487 10.008-10.007.001-2.673-1.036-5.187-2.92-7.073-1.884-1.885-4.394-2.923-7.07-2.923-5.523 0-10.012 4.488-10.015 10.01-.001 2.069.544 4.079 1.58 5.829l-.995 3.637 3.73-.978zm11.367-7.46c-.08-.13-.29-.21-.61-.37s-1.89-.93-2.185-1.04-.5-.16-.71.16-.83.95-1.02 1.16-.38.24-.7.08c-.32-.16-1.34-.49-2.55-1.57-.94-.84-1.57-1.87-1.75-2.18-.18-.31-.02-.48.14-.64.14-.14.32-.37.48-.56.16-.18.21-.31.32-.51.11-.2.05-.38-.03-.54s-.71-1.71-.97-2.33c-.26-.6-.52-.51-.71-.52-.18-.01-.39-.01-.6-.01-.21 0-.55.08-.84.38-.29.3-1.1 1.07-1.1 2.62s1.13 3.05 1.29 3.26c.16.2 2.22 3.39 5.37 4.75.75.32 1.33.52 1.79.66.75.24 1.43.2 1.97.12.6-.09 1.83-.75 2.09-1.47.26-.71.26-1.32.18-1.45z"/>
                                    </svg>
                                    Bagikan ke WhatsApp
                                </a>

                                <!-- Tombol Salin Tautan -->
                                <button onclick="navigator.clipboard.writeText(window.location.href); alert('Tautan artikel berhasil disalin!');"
                                        class="bg-white border border-slate-200 hover:border-blue-500 hover:text-blue-600 text-slate-700 px-6 py-3 rounded-xl text-sm font-bold transition-all shadow-sm hover:shadow-md flex items-center group w-full sm:w-auto justify-center">
                                    <svg class="w-4 h-4 mr-2 text-slate-400 group-hover:text-blue-500 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 00-5.656 0l4-4a4 4 0 105.656-5.656l-1.1 1.1"></path>
                                    </svg>
                                    Salin Tautan
                                </button>
                            </div>
                        </footer>
                        <?php endif; ?>
                    </article>
                </div>

                <aside class="lg:col-span-1">
                    <div class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden sticky top-28">
                        <div class="p-6 bg-slate-50/50 border-b border-slate-100 flex items-center">
                            <span class="w-8 h-8 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center mr-3">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"></path></svg>
                            </span>
                            <h3 class="text-lg font-extrabold text-slate-800 tracking-tight text-sm font-bold">Bacaan Terkait</h3>
                        </div>
                        <div class="p-6 space-y-5">
                            <?php if (!empty($relatedArticles)): ?>
                                <?php foreach($relatedArticles as $rel): ?>
                                    <?php $encryptedRelId = encryptId($rel['id']); ?>
                                    <a href="detail.php?id=<?= htmlspecialchars($encryptedRelId, ENT_QUOTES, 'UTF-8'); ?>" class="flex items-start group sidebar-card-hover p-3 -mx-3 rounded-2xl">
                                        <div class="flex-shrink-0 w-20 h-20 rounded-xl overflow-hidden bg-slate-100 border border-slate-200">
                                            <?php if (!empty($rel['image_path'])): ?>
                                                <img src="<?= htmlspecialchars($rel['image_path'], ENT_QUOTES, 'UTF-8'); ?>" alt="Thumbnail: <?= htmlspecialchars($rel['title'], ENT_QUOTES, 'UTF-8'); ?>" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">
                                            <?php else: ?>
                                                <div class="w-full h-full flex items-center justify-center text-slate-300">
                                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="ml-4 flex flex-col justify-center h-full">
                                            <h4 class="text-sm font-bold text-slate-800 leading-snug group-hover:text-blue-600 transition-colors line-clamp-2 mb-1.5"><?= htmlspecialchars($rel['title'], ENT_QUOTES, 'UTF-8'); ?></h4>
                                            <span class="text-xs font-semibold text-slate-400"><?= htmlspecialchars(formatTanggalLengkap($rel['created_at']), ENT_QUOTES, 'UTF-8'); ?></span>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="bg-slate-50 border border-dashed border-slate-200 p-6 rounded-xl text-center">
                                    <p class="text-sm font-medium text-slate-500">Belum ada artikel terkait lainnya.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </aside>
            </div>
        <?php else: ?>
            <div class="bg-white rounded-3xl shadow-sm border border-slate-200 p-16 text-center max-w-2xl mx-auto flex flex-col items-center">
                <div class="w-24 h-24 rounded-full bg-red-50 text-red-500 flex items-center justify-center mb-8 border border-red-100">
                    <svg class="w-12 h-12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                </div>
                <h2 class="text-3xl font-extrabold text-slate-900 mb-4 tracking-tight text-sm font-bold">Ups! Terjadi Kesalahan</h2>
                <p class="text-slate-500 text-lg font-medium mb-10 max-w-md"><?= htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8'); ?></p>
                <a href="index.php" class="bg-blue-600 hover:bg-blue-700 text-white font-bold px-8 py-4 rounded-xl transition-all shadow-md hover:shadow-blue-500/30 inline-flex items-center">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                    Kembali ke Beranda
                </a>
            </div>
        <?php endif; ?>
    </main>

    <footer class="bg-white border-t border-slate-200 pt-16 pb-8 mt-auto">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col md:flex-row justify-between items-center mb-12 text-sm font-semibold">
                <div class="flex items-center space-x-3 mb-6 md:mb-0">
                    <img src="assets/logo-hpii.png" alt="Logo HPII Banten" class="h-12 w-auto grayscale opacity-80 hover:grayscale-0 hover:opacity-100 transition-all duration-300">
                    <div>
                        <span class="font-extrabold text-xl text-red-600 block">HPII <span class="text-slate-900">Banten</span></span>
                        <span class="text-xs font-semibold text-slate-400 tracking-wider">TEKNOLOGI KESEHATAN TERDEPAN</span>
                    </div>
                </div>
                <div class="flex space-x-6">
                    <a href="index.php#tentang-kami" class="text-slate-500 hover:text-blue-600 transition-colors">Profil</a>
                    <a href="index.php#produk" class="text-slate-500 hover:text-blue-600 transition-colors">Ekosistem</a>
                    <a href="index.php#edukasi" class="text-slate-500 hover:text-blue-600 transition-colors">Pusat Edukasi</a>
                </div>
            </div>
            <div class="border-t border-slate-100 pt-8 flex flex-col md:flex-row justify-between items-center">
                <p class="text-slate-400 text-sm text-center md:text-left font-medium mb-4 md:mb-0">
                    &copy; <?= date('Y'); ?> Himpunan Perawat Informatika Indonesia Provinsi Banten. Hak Cipta Dilindungi.
                </p>
                <div class="flex space-x-4">
                    <span class="w-8 h-8 rounded-full bg-slate-100 flex items-center justify-center text-slate-400 cursor-pointer hover:bg-blue-50 hover:text-blue-600 transition-colors">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M24 4.557c-.883.392-1.832.656-2.828.775 1.017-.609 1.798-1.574 2.165-2.724-.951.564-2.005.974-3.127 1.195-.897-.957-2.178-1.555-3.594-1.555-3.179 0-5.515 2.966-4.797 6.045-4.091-.205-7.719-2.165-10.148-5.144-1.29 2.213-.669 5.108 1.523 6.574-.806-.026-1.566-.247-2.229-.616-.054 2.281 1.581 4.415 3.949 4.89-.693.188-1.452.232-2.224.084.626 1.956 2.444 3.379 4.6 3.419-2.07 1.623-4.678 2.348-7.29 2.04 2.179 1.397 4.768 2.212 7.548 2.212 9.142 0 14.307-7.721 13.995-14.646.962-.695 1.797-1.562 2.457-2.549z"/></svg>
                    </span>
                </div>
            </div>
        </div>
    </footer>

</body>
</html>
