<?php
// index.php (Halaman Utama Publik)
require_once APP_ROOT . '/config.php';

// Inisialisasi variabel
$contents = [];
$productsList = [];
$identitas = [];

try {
    $siteRepository = new PublicSiteRepository(getDbConnection());
    $contents = $siteRepository->findHomepageContents();
    $productsList = $siteRepository->findActiveProducts();
    $identitas = $siteRepository->findIdentity();

    if (!$identitas) {
        $identitas = [
            'title' => 'Inovator di Bidang Informatika Keperawatan',
            'paragraph_1' => 'Kami merancang teknologi yang tepat guna dan ramah bagi tenaga kesehatan.',
            'paragraph_2' => 'Fokus kami adalah pemberdayaan digital bagi fasilitas kesehatan di Provinsi Banten.',
            'image_path' => null
        ];
    }

} catch (PDOException $e) {
    error_log("Kesalahan saat memuat data publik: " . $e->getMessage());
}

/**
 * Fungsi pembantu: Potong teks bersih dari HTML Entity dan Tag HTML
 */
function excerpt(string $text, int $maxLength = 120): string {
    $cleanText = strip_tags(html_entity_decode($text, ENT_QUOTES, 'UTF-8'));
    if (mb_strlen($cleanText) <= $maxLength) {
        return $cleanText;
    }

    $cutOff = mb_substr($cleanText, 0, $maxLength);
    $lastSpace = mb_strrpos($cutOff, ' ');
    if ($lastSpace !== false) {
        $cutOff = mb_substr($cutOff, 0, $lastSpace);
    }

    return $cutOff . '...';
}

/**
 * Fungsi pembantu: Format tanggal
 */
function formatTanggal(string $dateString): string {
    $date = new DateTime($dateString);
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return $date->format('d') . ' ' . $bulan[(int)$date->format('m')] . ' ' . $date->format('Y');
}

/**
 * Fungsi pembantu: Encode URL yang aman
 */
function secureFrontendUrl($url) {
    if (empty($url)) {
        return '#';
    }
    $decodedUrl = html_entity_decode($url, ENT_QUOTES, 'UTF-8');
    return htmlspecialchars($decodedUrl, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HPII Banten | Inovasi Teknologi Kesehatan</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Lora:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --ink: #1d2b37;
            --line: #e4e1d8;
            --red: #bd3437;
        }
        body { font-family: 'DM Sans', sans-serif; color: var(--ink); }
        h1, h2, h3 { font-family: 'Lora', Georgia, serif; }
        .site-nav { background: rgba(255,255,255,.96); border-color: var(--line); }
        .nav-link { color: #53616b; transition: color .18s ease; }
        .nav-link:hover { color: var(--red); }
        .hero { background: #f5f3ed; }
        .hero-grid { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(280px, .9fr); gap: 5rem; align-items: center; }
        .hero-kicker, .section-kicker { color: var(--red); letter-spacing: .13em; }
        .hero-title { color: var(--ink); letter-spacing: -.04em; }
        .hero-art { min-height: 390px; position: relative; display: flex; align-items: center; justify-content: center; background: #e7e9e3; overflow: hidden; }
        .hero-art::before { content: ""; position: absolute; width: 340px; height: 340px; border: 1px solid rgba(29,43,55,.16); border-radius: 50%; }
        .hero-art::after { content: ""; position: absolute; width: 255px; height: 255px; border: 1px solid rgba(29,43,55,.13); border-radius: 50%; }
        .hero-logo { position: relative; z-index: 1; width: min(58%, 230px); height: auto; }
        .hero-note { position: absolute; z-index: 2; left: 1.25rem; bottom: 1.25rem; max-width: 230px; padding: 1rem 1.1rem; background: #fff; border-left: 3px solid var(--red); }
        .section-rule { border-color: var(--line); }
        .product-card, .article-card { border: 1px solid var(--line); transition: border-color .2s ease, box-shadow .2s ease; }
        .product-card:hover, .article-card:hover { border-color: #b7c8ce; box-shadow: 0 12px 28px rgba(29,43,55,.07); }
        .solution-panel { background: #20394a; }
        .site-footer { background: #1d2b37; }
        @media (max-width: 767px) {
            .hero-grid { grid-template-columns: 1fr; gap: 2.5rem; }
            .hero-art { min-height: 290px; }
            .hero-art::before { width: 270px; height: 270px; }
            .hero-art::after { width: 205px; height: 205px; }
        }
    </style>
</head>
<body class="bg-slate-50 antialiased text-slate-800 flex flex-col min-h-screen selection:bg-blue-200">

    <?php $currentPublicPage = 'home'; include APP_ROOT . '/app/views/partials/public_nav.php'; ?>

    <section class="hero py-16 lg:py-24">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 hero-grid">
                <div>
                    <p class="hero-kicker text-xs font-bold uppercase mb-6">Himpunan Perawat Informatika Indonesia &nbsp; / &nbsp; Banten</p>
                    <h1 class="hero-title text-4xl sm:text-5xl lg:text-6xl font-extrabold leading-[1.08] mb-7">
                        Informatika untuk pelayanan keperawatan yang lebih terhubung.
                    </h1>
                    <p class="text-base sm:text-lg text-slate-600 leading-relaxed max-w-xl mb-9">
                        Menjembatani standar asuhan klinis dengan teknologi informasi yang tepat guna bagi tenaga kesehatan di Provinsi Banten.
                    </p>
                    <div class="flex flex-wrap items-center gap-x-7 gap-y-4">
                        <a href="#produk" class="inline-flex items-center gap-3 text-sm font-bold text-white bg-blue-800 px-6 py-4 hover:bg-blue-900 transition-colors">
                            Lihat produk <span aria-hidden="true">&rarr;</span>
                        </a>
                        <a href="acara_list.php" class="text-sm font-semibold text-slate-700 hover:text-red-700 border-b border-slate-400 pb-1">Agenda kegiatan</a>
                    </div>
                </div>
                <div class="hero-art">
                    <img src="assets/logo-hpii.png" alt="Logo HPII" class="hero-logo">
                    <div class="hero-note">
                        <p class="text-[10px] font-bold uppercase tracking-[.14em] text-slate-500 mb-1">Organisasi profesi</p>
                        <p class="text-sm font-bold text-slate-800">Keperawatan &amp; informatika kesehatan</p>
                    </div>
                </div>
        </div>
    </section>

    <section id="tentang-kami" class="py-20 lg:py-24 bg-white">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid lg:grid-cols-[.8fr_1.2fr] gap-12 lg:gap-24 items-start">
                <div>
                    <p class="section-kicker text-xs font-bold uppercase mb-5">Tentang HPII Banten</p>
                    <h2 class="text-3xl md:text-4xl font-bold leading-tight tracking-tight text-slate-900">
                        <?= htmlspecialchars($identitas['title'], ENT_QUOTES, 'UTF-8'); ?>
                    </h2>
                    <?php if (!empty($identitas['image_path'])): ?>
                        <div class="relative mt-9 aspect-[4/3] overflow-hidden bg-slate-100">
                            <div class="absolute inset-0 flex flex-col justify-end p-6 border-l-4 border-red-700">
                                <span class="text-xs font-bold uppercase tracking-widest text-slate-500">HPII Banten</span>
                                <span class="mt-1 text-lg font-semibold text-slate-800">Profil organisasi</span>
                            </div>
                            <img src="<?= htmlspecialchars($identitas['image_path'], ENT_QUOTES, 'UTF-8'); ?>" alt="Profil HPII Banten" class="absolute inset-0 w-full h-full object-cover" onerror="this.remove()">
                        </div>
                    <?php else: ?>
                        <div class="mt-9 bg-slate-100 border-l-4 border-red-700 px-6 py-7">
                            <p class="text-xs font-bold uppercase tracking-widest text-slate-500">Fokus kami</p>
                            <p class="mt-2 text-lg font-semibold leading-relaxed text-slate-800">Teknologi yang dekat dengan kebutuhan praktik keperawatan.</p>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="pt-1 lg:pt-10">
                    <p class="text-lg text-slate-700 leading-[1.9]">
                        <?= nl2br(htmlspecialchars($identitas['paragraph_1'], ENT_QUOTES, 'UTF-8')); ?>
                    </p>
                    <?php if (!empty($identitas['paragraph_2'])): ?>
                        <p class="mt-7 pt-7 border-t section-rule text-slate-600 leading-[1.9]">
                            <?= nl2br(htmlspecialchars($identitas['paragraph_2'], ENT_QUOTES, 'UTF-8')); ?>
                        </p>
                    <?php endif; ?>
                    <a href="membership_register.php" class="inline-flex items-center gap-3 mt-9 text-sm font-bold text-blue-800 hover:text-red-700">
                        Bergabung sebagai anggota <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <section id="produk" class="py-20 lg:py-24 bg-[#f5f3ed] border-y section-rule">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-5 mb-11">
                <div>
                    <p class="section-kicker text-xs font-bold uppercase mb-4">Yang kami kembangkan</p>
                    <h2 class="text-3xl md:text-4xl font-bold text-slate-900 tracking-tight">Produk digital</h2>
                </div>
                <p class="text-sm text-slate-600 max-w-md leading-relaxed">Perangkat dan layanan digital untuk mendukung kebutuhan tenaga keperawatan.</p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                <?php foreach ($productsList as $index => $prod): ?>
                    <article class="product-card bg-white p-7 sm:p-8 flex flex-col min-h-[230px]">
                        <p class="text-xs font-bold tracking-widest text-red-700 mb-7"><?= str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT); ?></p>
                        <h3 class="text-xl font-bold text-slate-900 mb-3"><?= htmlspecialchars($prod['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                        <p class="text-sm text-slate-600 leading-relaxed mb-7 flex-grow"><?= htmlspecialchars($prod['description'], ENT_QUOTES, 'UTF-8') ?></p>
                        <a href="<?= secureFrontendUrl($prod['product_link'] ?? '#') ?>" class="text-sm text-blue-800 font-bold hover:text-red-700">Lihat detail <span aria-hidden="true">&rarr;</span></a>
                    </article>
                <?php endforeach; ?>
                <?php if (empty($productsList)): ?>
                    <p class="text-slate-600 md:col-span-2 lg:col-span-3 py-8">Informasi produk akan segera tersedia.</p>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section id="solusi" class="solution-panel py-20 lg:py-24 text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid lg:grid-cols-[.8fr_1.2fr] gap-12 lg:gap-24">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[.13em] text-sky-300 mb-5">Kolaborasi</p>
                    <h2 class="text-3xl md:text-4xl font-bold mb-6 tracking-tight">Teknologi yang berangkat dari kebutuhan layanan.</h2>
                    <p class="text-slate-300 leading-relaxed">
                        Kami merancang alur kerja digital untuk mendukung operasional layanan kesehatan dan praktik keperawatan.
                    </p>
                </div>
                <div class="grid sm:grid-cols-2 gap-8">
                    <div class="border-t border-slate-500 pt-6">
                        <p class="text-xs font-bold tracking-widest text-sky-300 mb-5">01</p>
                        <h3 class="text-lg font-bold mb-3">Integrasi rekam medis</h3>
                        <p class="text-slate-300 text-sm leading-relaxed">Mendukung peralihan pencatatan manual ke sistem elektronik yang lebih terpadu.</p>
                    </div>
                    <div class="border-t border-slate-500 pt-6">
                        <p class="text-xs font-bold tracking-widest text-sky-300 mb-5">02</p>
                        <h3 class="text-lg font-bold mb-3">Pengelolaan SDM</h3>
                        <p class="text-slate-300 text-sm leading-relaxed">Menyederhanakan pengelolaan jadwal kerja dan verifikasi lisensi tenaga kesehatan.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="edukasi" class="py-20 lg:py-24 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="mb-11">
                <p class="section-kicker text-xs font-bold uppercase mb-4">Wawasan &amp; kegiatan</p>
                <h2 class="text-3xl md:text-4xl font-bold text-slate-900 tracking-tight">Edukasi dan publikasi</h2>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                <?php foreach ($contents as $content): ?>
                    <article class="article-card bg-white overflow-hidden flex flex-col h-full group">
                        <div class="relative h-52 overflow-hidden bg-slate-100">
                            <?php if (!empty($content['image_path'])): ?>
                                <div class="absolute inset-0 flex items-end p-5 border-l-4 border-red-700">
                                    <span class="text-xs font-bold uppercase tracking-widest text-slate-500">HPII Banten</span>
                                </div>
                                <img src="<?= htmlspecialchars($content['image_path'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?= htmlspecialchars($content['title'], ENT_QUOTES, 'UTF-8'); ?>" class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" onerror="this.remove()">
                            <?php else: ?>
                                <div class="w-full h-full flex items-center justify-center text-slate-300">
                                    <svg class="w-12 h-12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="p-6 sm:p-7 flex flex-col flex-grow text-left">
                            <div class="text-xs font-bold text-slate-500 uppercase tracking-wide mb-3"><?= htmlspecialchars(formatTanggal($content['created_at']), ENT_QUOTES, 'UTF-8'); ?></div>
                            <h3 class="text-lg font-bold text-slate-900 mb-3"><?= htmlspecialchars($content['title'], ENT_QUOTES, 'UTF-8'); ?></h3>
                            <p class="text-slate-600 text-sm mb-7 flex-grow leading-relaxed"><?= (int)$content['is_premium'] === 1 ? 'Konten khusus untuk anggota berbayar.' : htmlspecialchars(excerpt($content['body']), ENT_QUOTES, 'UTF-8'); ?></p>
                            <?php if ((int)$content['is_premium'] === 1): ?>
                                <span class="mb-3 w-fit rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800">KHUSUS ANGGOTA</span>
                            <?php endif; ?>
                            <a href="detail.php?id=<?= encryptId($content['id']); ?>" class="text-sm text-blue-800 font-bold hover:text-red-700 transition-colors inline-flex items-center">Baca selengkapnya &rarr;</a>
                        </div>
                    </article>
                <?php endforeach; ?>
                <?php if (empty($contents)): ?>
                    <p class="text-slate-600 md:col-span-2 lg:col-span-3 py-8">Belum ada publikasi untuk ditampilkan.</p>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <footer class="site-footer py-10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <p class="text-white font-bold">HPII <span class="font-normal text-slate-300">Banten</span></p>
            <p class="text-slate-300 text-xs">&copy; <?= date('Y'); ?> Himpunan Perawat Informatika Indonesia Provinsi Banten.</p>
        </div>
    </footer>
    <script>
        // Script untuk Mobile Menu Navbar
        document.addEventListener('DOMContentLoaded', function() {
            const btn = document.getElementById('menu-toggle');
            const menu = document.getElementById('mobile-menu');
            const icon = document.getElementById('menu-icon');

            if (btn && menu) {
                btn.addEventListener('click', () => {
                    if (menu.classList.contains('max-h-0')) {
                        menu.classList.remove('max-h-0', 'opacity-0');
                        menu.classList.add('max-h-[500px]', 'opacity-100');
                        icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>';
                        btn.setAttribute('aria-expanded', 'true');
                    } else {
                        menu.classList.add('max-h-0', 'opacity-0');
                        menu.classList.remove('max-h-[500px]', 'opacity-100');
                        icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16m-7 6h7"></path>';
                        btn.setAttribute('aria-expanded', 'false');
                    }
                });
            }
        });
    </script>
</body>
</html>
