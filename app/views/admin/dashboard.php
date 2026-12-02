<?php
// dashboard.php

require_once dirname(__DIR__, 3) . '/config.php';
Session::start();
Session::requireRole(['admin']);

$fullName = $_SESSION['full_name'] ?? 'Pengguna';
$role = $_SESSION['role'] ?? 'staff';
$pdo = getDbConnection();
$membershipRepository = new MembershipRepository($pdo);
$membershipSummary = $membershipRepository->getMembershipSummary();
$provinceMemberCounts = $membershipRepository->getMemberCountsByProvince();
$userCount = (new UserRepository($pdo))->countActive();
$contentCount = (new ContentRepository($pdo))->countActive();
$maxProvinceCount = max(1, ...array_column($provinceMemberCounts, 'member_count'));

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | Portal HPII Banten</title>
    
    <!-- Script Konfigurasi Tailwind untuk Menghilangkan Warning Console -->
    <script>
        window.tailwind = { config: { corePlugins: { preflight: true } } }
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Lora:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        .admin-dashboard { background: #f5f3ed; color: #1d2b37; font-family: 'DM Sans', sans-serif; }
        .admin-dashboard h1, .admin-dashboard h2, .admin-dashboard h3, .admin-dashboard h4 { font-family: 'Lora', Georgia, serif; }
        .admin-dashboard header { box-shadow: none; border-color: #e4e1d8; }
        .admin-dashboard main { background: #f5f3ed; }
        .admin-module { border-color: #e4e1d8; border-radius: 0; box-shadow: none; transition: border-color .2s ease, box-shadow .2s ease; }
        .admin-module:hover { border-color: #a9bdc7; box-shadow: 0 10px 24px rgba(29,43,55,.07); }
        .admin-icon { background: #f5f3ed; color: #17608a; border-radius: 0; }
    </style>
</head>
<body class="admin-dashboard text-slate-800 flex h-screen overflow-hidden">

    <button id="sidebarOverlay" type="button" onclick="toggleSidebar()" aria-label="Tutup Sidebar" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden transition-opacity"></button>

    <?php include_once dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        
        <header class="bg-white shadow-sm border-b border-slate-200 z-30">
            <div class="flex items-center justify-between h-20 px-4 sm:px-6 lg:px-8">
                
                <div class="flex items-center">
                    <button type="button" onclick="toggleSidebar()" class="text-slate-500 hover:text-red-700 focus:outline-none focus:ring-2 focus:ring-blue-500 p-2 transition-colors lg:hidden mr-3">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                    </button>
                    <h1 class="text-xl font-bold text-slate-800 hidden sm:block">Dashboard HPII Banten</h1>
                </div>

                <div class="flex items-center space-x-4">
                    <div class="hidden sm:flex flex-col text-right">
                        <span class="text-sm font-bold text-slate-800"><?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="text-xs font-semibold text-blue-600 capitalize">Role: <?= htmlspecialchars($role, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <div class="w-10 h-10 bg-slate-800 border border-slate-700 flex items-center justify-center text-white font-bold">
                        <?= strtoupper(substr(htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8'), 0, 1)); ?>
                    </div>
                    <div class="h-8 w-px bg-slate-200 mx-2"></div>
                    <form action="logout.php" method="post" onsubmit="return confirm('Apakah Anda yakin ingin keluar dari sistem?');">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                        <button type="submit" class="text-sm bg-white text-slate-700 hover:bg-red-700 hover:text-white px-4 py-2.5 rounded-none font-semibold transition-all border border-slate-200 flex items-center">Logout</button>
                    </form>
                </div>
            </div>
        </header>
        
        <main class="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8">
            <div class="max-w-7xl mx-auto">
                <h2 class="text-lg font-bold text-slate-800 mb-4">Ringkasan Sistem</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-8">
                    <a href="users.php" class="admin-module bg-white p-5 border transition-all group">
                        <p class="text-sm font-semibold text-slate-500">Pengguna sistem</p>
                        <p class="mt-2 text-3xl font-bold text-slate-800"><?= number_format($userCount) ?></p>
                        <span class="mt-3 inline-block text-sm font-semibold text-blue-700">Lihat pengguna</span>
                    </a>
                    <a href="contents.php" class="admin-module bg-white p-5 border transition-all group">
                        <p class="text-sm font-semibold text-slate-500">Konten aktif</p>
                        <p class="mt-2 text-3xl font-bold text-slate-800"><?= number_format($contentCount) ?></p>
                        <span class="mt-3 inline-block text-sm font-semibold text-blue-700">Lihat konten</span>
                    </a>
                </div>

                <h2 class="text-lg font-bold text-slate-800 mb-4">Ringkasan Keanggotaan</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-8">
                    <a href="membership_members.php" class="admin-module bg-white p-5 border transition-all group">
                        <p class="text-sm font-semibold text-slate-500">Total anggota</p>
                        <p class="mt-2 text-3xl font-bold text-slate-800"><?= number_format($membershipSummary['total']) ?></p>
                        <span class="mt-3 inline-block text-sm font-semibold text-blue-700">Lihat daftar anggota</span>
                    </a>
                    <a href="membership_members.php?membership_type=free" class="admin-module bg-white p-5 border transition-all group">
                        <p class="text-sm font-semibold text-slate-500">Free</p>
                        <p class="mt-2 text-3xl font-bold text-slate-800"><?= number_format($membershipSummary['free']) ?></p>
                        <span class="mt-3 inline-block text-sm font-semibold text-blue-700">Anggota non-premium</span>
                    </a>
                    <a href="membership_members.php?membership_type=premium_personal" class="admin-module bg-white p-5 border transition-all group">
                        <p class="text-sm font-semibold text-slate-500">Premium pribadi</p>
                        <p class="mt-2 text-3xl font-bold text-slate-800"><?= number_format($membershipSummary['premium_personal']) ?></p>
                        <span class="mt-3 inline-block text-sm font-semibold text-blue-700">Lihat anggota</span>
                    </a>
                    <a href="membership_members.php?membership_type=premium_institution" class="admin-module bg-white p-5 border transition-all group">
                        <p class="text-sm font-semibold text-slate-500">Premium institusi</p>
                        <p class="mt-2 text-3xl font-bold text-slate-800"><?= number_format($membershipSummary['premium_institution']) ?></p>
                        <span class="mt-3 inline-block text-sm font-semibold text-blue-700">Lihat anggota</span>
                    </a>
                </div>

                <section class="admin-module mb-8 border bg-white">
                    <div class="border-b border-[#e4e1d8] p-5">
                        <h3 class="text-lg font-bold text-slate-800">Anggota berdasarkan provinsi</h3>
                        <p class="mt-1 text-sm text-slate-500">Jumlah semua anggota yang terdaftar di tiap provinsi.</p>
                    </div>
                    <?php if ($provinceMemberCounts === []): ?>
                        <p class="p-5 text-sm text-slate-500">Belum ada data anggota.</p>
                    <?php else: ?>
                        <div class="divide-y divide-[#e4e1d8]">
                            <?php foreach ($provinceMemberCounts as $province): ?>
                                <?php
                                $provinceFilter = $province['province_code'] !== ''
                                    ? '?province=' . rawurlencode($province['province_code'])
                                    : '';
                                $barWidth = min(100, (int)round($province['member_count'] / $maxProvinceCount * 100));
                                ?>
                                <a href="membership_members.php<?= htmlspecialchars($provinceFilter, ENT_QUOTES, 'UTF-8') ?>" class="block p-4 transition-colors hover:bg-slate-50">
                                    <div class="mb-2 flex items-center justify-between gap-4">
                                        <span class="font-semibold text-slate-800"><?= htmlspecialchars($province['province_name'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <span class="shrink-0 text-sm font-bold text-slate-700"><?= number_format($province['member_count']) ?></span>
                                    </div>
                                    <div class="h-2 overflow-hidden bg-slate-100">
                                        <div class="h-full bg-[#17608a]" style="width: <?= $barWidth ?>%"></div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <h3 class="text-lg font-bold text-slate-800 mb-4">Pintasan Modul</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
                    
                    <a href="users.php" class="admin-module bg-white p-6 border transition-all group">
                        <div class="admin-icon w-12 h-12 flex items-center justify-center mb-4">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                        </div>
                        <h4 class="font-bold text-lg text-slate-800 mb-1">Manajemen Pengguna</h4>
                        <p class="text-sm text-slate-500">Kelola akses, peranan, dan akun tenaga medis di dalam sistem.</p>
                    </a>

                    <a href="contents.php" class="admin-module bg-white p-6 border transition-all group">
                        <div class="admin-icon w-12 h-12 flex items-center justify-center mb-4">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"></path></svg>
                        </div>
                        <h4 class="font-bold text-lg text-slate-800 mb-1">Manajemen Konten</h4>
                        <p class="text-sm text-slate-500">Publikasikan artikel edukasi dan pembaruan sistem ke halaman publik.</p>
                    </a>

                </div>
            </div>
        </main>
    </div>

    <script>
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            // Animasi geser sidebar
            sidebar.classList.toggle('-translate-x-full');
            // Menampilkan/menyembunyikan overlay gelap
            overlay.classList.toggle('hidden');
        }
    </script>
</body>
</html>
