<?php
// acara_list.php

require_once APP_ROOT . '/config.php';

$daftarAcara = [];
$errorMessage = '';

// Fungsi pembantu untuk menentukan status dan warna badge acara
function getEventStatusBadge(string $tanggalAcara, string $statusAktif): array {
    $today = date('Y-m-d');
    
    // Status default jika tidak memenuhi syarat aktif
    $statusData = [
        'label' => 'Pendaftaran Tutup',
        'badge_bg' => 'bg-amber-100',
        'badge_text' => 'text-amber-800',
        'button_style' => 'bg-slate-200 text-slate-500 cursor-not-allowed',
        'button_text' => 'Pendaftaran Ditutup',
        'can_register' => false
    ];

    if ($tanggalAcara < $today) {
        $statusData['label'] = 'Sudah Selesai';
        $statusData['badge_bg'] = 'bg-slate-100';
        $statusData['badge_text'] = 'text-slate-500';
        $statusData['button_style'] = 'bg-slate-100 text-slate-400 cursor-not-allowed border border-slate-200';
        $statusData['button_text'] = 'Acara Selesai';
    } elseif ($statusAktif === 'aktif') {
        $statusData['label'] = 'Pendaftaran Buka';
        $statusData['badge_bg'] = 'bg-green-100 border border-green-200';
        $statusData['badge_text'] = 'text-green-700 font-bold';
        $statusData['button_style'] = 'bg-blue-600 hover:bg-blue-700 text-white shadow-lg shadow-blue-200 transition-colors';
        $statusData['button_text'] = 'Daftar Sekarang &rarr;';
        $statusData['can_register'] = true;
    }

    return $statusData;
}

try {
    $daftarAcara = (new EventRepository(getDbConnection()))->findAllForPublicListing();
} catch (PDOException $e) {
    error_log("Kesalahan mengambil daftar acara: " . $e->getMessage());
    $errorMessage = "Sistem database mengalami gangguan. Tidak dapat memuat daftar acara saat ini.";
}
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Acara - HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .site-nav { font-family: 'DM Sans', sans-serif; }
        .card-hover { transition: all 0.3s ease; }
        .card-hover:hover { transform: translateY(-4px); box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col antialiased selection:bg-blue-200">

    <nav class="site-nav affiliate-site-nav sticky top-0 z-50 border-b border-slate-200 bg-white/95 backdrop-blur transition-colors">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-20">
                <a href="index.php" class="flex items-center space-x-3 hover:opacity-80 transition-opacity group">
                    <img src="assets/logo-hpii.png" alt="Logo HPII" class="h-11 w-auto">
                    <span class="font-extrabold text-lg tracking-tight text-slate-800">HPII <span class="font-semibold text-slate-500">Banten</span></span>
                </a>
                
                <div class="hidden items-center gap-5 text-sm font-semibold lg:flex xl:gap-7">
                    <a href="index.php#tentang-kami" class="text-slate-600 transition-colors hover:text-red-700">Tentang</a>
                    <a href="index.php#produk" class="text-slate-600 transition-colors hover:text-red-700">Produk</a>
                    <a href="index.php#solusi" class="text-slate-600 transition-colors hover:text-red-700">Solusi</a>
                    <a href="index.php#edukasi" class="text-slate-600 transition-colors hover:text-red-700">Publikasi</a>
                    <a href="acara_list.php" class="border-b-2 border-red-700 py-7 font-bold text-red-700" aria-current="page">Agenda</a>
                    <a href="affiliator_daftar.php" class="text-slate-600 transition-colors hover:text-red-700">Afiliasi</a>
                </div>
                
                <div class="hidden shrink-0 items-center gap-2 lg:flex">
                    <a href="membership_register.php" class="px-3 py-2 text-sm font-semibold text-slate-700 transition-colors hover:text-red-700">Keanggotaan</a>
                    <a href="login.php" class="bg-slate-800 px-5 py-3 text-sm font-bold text-white transition-colors hover:bg-red-800">Masuk Portal <span aria-hidden="true">&rarr;</span></a>
                </div>

                <div class="lg:hidden flex items-center">
                    <button id="menu-toggle" type="button" class="text-slate-600 transition-colors hover:text-red-700 focus:outline-none p-2" aria-label="Buka menu navigasi" aria-controls="mobile-menu" aria-expanded="false">
                        <svg id="menu-icon" class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16m-7 6h7"></path>
                        </svg>
                    </button>
                </div>
            </div>

            <div id="mobile-menu" class="overflow-hidden transition-all duration-300 lg:hidden max-h-0 opacity-0">
                <div class="flex flex-col gap-1 border-t border-slate-200 px-2 pb-5 pt-3">
                    <a href="index.php#tentang-kami" class="py-2 text-sm font-semibold text-slate-600 hover:text-red-700">Tentang</a>
                    <a href="index.php#produk" class="py-2 text-sm font-semibold text-slate-600 hover:text-red-700">Produk</a>
                    <a href="index.php#solusi" class="py-2 text-sm font-semibold text-slate-600 hover:text-red-700">Solusi</a>
                    <a href="index.php#edukasi" class="py-2 text-sm font-semibold text-slate-600 hover:text-red-700">Publikasi</a>
                    <a href="acara_list.php" class="py-2 text-sm font-bold text-red-700" aria-current="page">Agenda</a>
                    <a href="affiliator_daftar.php" class="py-2 text-sm font-semibold text-slate-600 hover:text-red-700">Afiliasi</a>
                    <div class="mt-2 grid grid-cols-2 gap-2 border-t border-slate-200 pt-4">
                        <a href="membership_register.php" class="border border-slate-300 px-3 py-3 text-center text-sm font-semibold text-slate-700">Keanggotaan</a>
                        <a href="login.php" class="bg-slate-800 px-3 py-3 text-center text-sm font-bold text-white">Masuk Portal</a>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <header class="bg-white border-b border-slate-200 pt-16 pb-16">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
            <h1 class="text-3xl md:text-5xl font-extrabold text-slate-900 tracking-tight mb-4">Agenda & Workshop</h1>
            <p class="text-lg text-slate-500 max-w-2xl mx-auto font-medium">Temukan dan ikuti berbagai kegiatan peningkatan kompetensi informatika keperawatan bersama HPII Provinsi Banten.</p>
        </div>
    </header>

    <main class="flex-grow max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 w-full">
        
        <?php if (!empty($errorMessage)): ?>
            <div class="bg-red-50 text-red-600 p-6 rounded-2xl text-center border border-red-100 max-w-2xl mx-auto">
                <p class="font-bold"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        <?php elseif (empty($daftarAcara)): ?>
            <div class="bg-white p-12 rounded-3xl border border-slate-200 text-center max-w-2xl mx-auto shadow-sm">
                <svg class="w-16 h-16 text-slate-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                <h3 class="text-xl font-bold text-slate-900 mb-2">Belum Ada Agenda</h3>
                <p class="text-slate-500">Saat ini belum ada data acara yang tercatat di dalam sistem kami.</p>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                <?php foreach ($daftarAcara as $acara): ?>
                    <?php
                        $statusUI = getEventStatusBadge($acara['tanggal_acara'], $acara['status_aktif']);
                        $isPastEvent = ($acara['tanggal_acara'] < date('Y-m-d'));
                    ?>
                    
                    <article class="bg-white rounded-3xl border border-slate-200 overflow-hidden flex flex-col card-hover <?= $isPastEvent ? 'opacity-80 hover:opacity-100 grayscale-[20%]' : '' ?>">
                        <div class="p-8 flex flex-col flex-grow relative">
                            <div class="absolute top-6 right-6">
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold <?= $statusUI['badge_bg'] ?> <?= $statusUI['badge_text'] ?>">
                                    <?= $statusUI['label'] ?>
                                </span>
                            </div>
                            
                            <div class="text-xs font-bold text-slate-400 tracking-wider uppercase mb-4 mt-2">
                                KODE: <?= htmlspecialchars($acara['kode_acara'], ENT_QUOTES, 'UTF-8') ?>
                            </div>
                            
                            <h2 class="text-xl font-extrabold text-slate-900 mb-4 leading-tight">
                                <?= htmlspecialchars($acara['nama_acara'], ENT_QUOTES, 'UTF-8') ?>
                            </h2>
                            
                            <div class="space-y-3 mb-8 flex-grow">
                                <div class="flex items-center text-slate-600 text-sm font-medium">
                                    <svg class="w-5 h-5 mr-3 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                    <div>
                                        <?= AppFormatters::indonesianDate((string)$acara['tanggal_acara'], false, '') ?>
                                        <?php if (!empty($acara['jam_mulai'])): ?>
                                            <div class="text-xs text-indigo-500 font-bold mt-0.5 flex items-center">
                                                <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                                <?= date('H:i', strtotime($acara['jam_mulai'])) ?> 
                                                <?= !empty($acara['jam_selesai']) ? '- ' . date('H:i', strtotime($acara['jam_selesai'])) : 'WIB' ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="flex items-center text-slate-600 text-sm font-medium">
                                    <svg class="w-5 h-5 mr-3 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                    Rp <?= number_format($acara['harga'], 0, ',', '.') ?>
                                </div>
                            </div>
                            
                            <?php if ($statusUI['can_register']): ?>
                                <a href="peserta_daftar.php/<?= urlencode($acara['kode_acara']) ?>" aria-label="Daftar ke acara <?= htmlspecialchars($acara['nama_acara'], ENT_QUOTES, 'UTF-8') ?>" class="block text-center w-full font-bold py-3.5 rounded-xl <?= $statusUI['button_style'] ?>">
                                    <?= $statusUI['button_text'] ?>
                                </a>
                            <?php else: ?>
                                <div class="block text-center w-full font-bold py-3.5 rounded-xl <?= $statusUI['button_style'] ?>">
                                    <?= $statusUI['button_text'] ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <footer class="bg-white border-t border-slate-200 py-10 mt-auto">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
            <p class="text-slate-400 text-sm font-medium">&copy; <?= date('Y') ?> HPII Provinsi Banten.</p>
        </div>
    </footer>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const btn = document.getElementById('menu-toggle');
            const menu = document.getElementById('mobile-menu');
            const icon = document.getElementById('menu-icon');

            if (btn && menu && icon) {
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