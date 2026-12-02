<?php
// sidebar.php
// Mengambil nama file yang sedang dibuka (misal: dashboard.php, users.php)
$currentPage = basename($_SERVER['PHP_SELF']);

// KONSTANTA STRING UNTUK CLASS TAILWIND (Solusi php:S1192 - Clean Code)
$activeClass = "bg-[#20394a] text-white border-l-2 border-[#bd3437]";
$inactiveClass = "text-slate-600 hover:bg-white hover:text-slate-900";
$iconActiveClass = "text-white";
$iconInactiveClass = "text-slate-400 group-hover:text-[#17608a]";
?>

<style>
    #sidebar nav.custom-scrollbar {
        scrollbar-width: thin;
        scrollbar-color: #cbd5e1 #f1f5f9;
    }

    #sidebar nav.custom-scrollbar::-webkit-scrollbar {
        width: 6px;
    }

    #sidebar nav.custom-scrollbar::-webkit-scrollbar-track {
        background: #f1f5f9;
    }

    #sidebar nav.custom-scrollbar::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 8px;
    }

    #sidebar nav.custom-scrollbar::-webkit-scrollbar-thumb:hover {
        background: #94a3b8;
    }
</style>

<!-- Perbaikan Web:S7927: Menghapus aria-label karena ini murni elemen visual/dekoratif -->
<button id="sidebarOverlay" type="button" onclick="toggleSidebar()" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden transition-opacity" tabindex="-1"></button>

<!-- Perbaikan Scroll Mobile: Mengganti struktur flex dan overflow -->
<aside id="sidebar" class="fixed inset-y-0 left-0 z-50 w-64 bg-[#f5f3ed] flex flex-col transition-transform duration-300 transform -translate-x-full lg:translate-x-0 lg:static border-r border-[#e4e1d8] h-[100dvh] lg:h-auto">

    <div class="flex items-center justify-start h-20 shrink-0 bg-[#f5f3ed] border-b border-[#e4e1d8] px-6">
        <a href="index.php" class="flex items-center space-x-3 hover:opacity-90 transition-opacity" aria-label="Ke Halaman Utama">
            <img src="assets/logo-hpii.png" alt="Logo HPII Banten" class="h-10 w-auto">
            <span class="font-bold text-xl tracking-tight text-slate-800">HPII <span class="font-medium text-slate-500">Banten</span></span>
        </a>
    </div>

    <!-- Perbaikan Scroll Mobile: Menambahkan flex-1 dan overflow-y-auto di sini -->
    <nav class="flex-1 px-4 py-6 space-y-2 overflow-y-auto custom-scrollbar">
        
        <a href="dashboard.php" class="flex items-center px-4 py-3 rounded-none transition-colors group <?= $currentPage === 'dashboard.php' ? $activeClass : $inactiveClass ?>">
            <svg class="w-5 h-5 mr-3 <?= $currentPage === 'dashboard.php' ? $iconActiveClass : $iconInactiveClass ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path></svg>
            Dashboard
        </a>

        <div class="pt-4 pb-2">
            <p class="px-4 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Manajemen</p>
        </div>

        <a href="users.php" class="flex items-center px-4 py-3 rounded-none transition-colors group <?= $currentPage === 'users.php' ? $activeClass : $inactiveClass ?>">
            <svg class="w-5 h-5 mr-3 <?= $currentPage === 'users.php' ? $iconActiveClass : $iconInactiveClass ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
            Data Pengguna
        </a>

        <div class="pt-4 pb-2">
            <p class="px-4 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Fitur</p>
        </div>

        <a href="membership_admin.php" class="flex items-center px-4 py-3 rounded-none transition-colors group <?= $currentPage === 'membership_admin.php' ? $activeClass : $inactiveClass ?>">
            <svg class="w-5 h-5 mr-3 <?= $currentPage === 'membership_admin.php' ? $iconActiveClass : $iconInactiveClass ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 3 3 3 3 .895 3 3-1.343 3-3 3m0-12V5m0 15v-2m8-6a8 8 0 11-16 0 8 8 0 0116 0z"></path></svg>
            Keanggotaan
        </a>

        <a href="membership_members.php" class="flex items-center px-4 py-3 rounded-none transition-colors group <?= $currentPage === 'membership_members.php' ? $activeClass : $inactiveClass ?>">
            <svg class="w-5 h-5 mr-3 <?= $currentPage === 'membership_members.php' ? $iconActiveClass : $iconInactiveClass ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
            Daftar Anggota
        </a>

        <a href="membership_approvals.php" class="flex items-center px-4 py-3 rounded-none transition-colors group <?= $currentPage === 'membership_approvals.php' ? $activeClass : $inactiveClass ?>">
            <svg class="w-5 h-5 mr-3 <?= $currentPage === 'membership_approvals.php' ? $iconActiveClass : $iconInactiveClass ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            Approval Pembayaran
        </a>

        <a href="identitas_admin.php" class="flex items-center px-4 py-3 rounded-none transition-colors group <?= $currentPage === 'identitas_admin.php' ? $activeClass : $inactiveClass ?>">
            <svg class="w-5 h-5 mr-3 <?= $currentPage === 'identitas_admin.php' ? $iconActiveClass : $iconInactiveClass ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"></path></svg>
            Identitas Web
        </a>

        <a href="product_admin.php" class="flex items-center px-4 py-3 rounded-none transition-colors group <?= $currentPage === 'product_admin.php' ? $activeClass : $inactiveClass ?>">
            <svg class="w-5 h-5 mr-3 <?= $currentPage === 'product_admin.php' ? $iconActiveClass : $iconInactiveClass ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path></svg>
            Data Produk
        </a>

        <a href="contents.php" class="flex items-center px-4 py-3 rounded-none transition-colors group <?= $currentPage === 'contents.php' ? $activeClass : $inactiveClass ?>">
            <svg class="w-5 h-5 mr-3 <?= $currentPage === 'contents.php' ? $iconActiveClass : $iconInactiveClass ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"></path></svg>
            Data Konten
        </a>

        <div class="pt-4 pb-2">
            <p class="px-4 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Event</p>
        </div>

        <a href="acara_admin.php" class="flex items-center px-4 py-3 rounded-none transition-colors group <?= $currentPage === 'acara_admin.php' ? $activeClass : $inactiveClass ?>">
            <svg class="w-5 h-5 mr-3 <?= $currentPage === 'acara_admin.php' ? $iconActiveClass : $iconInactiveClass ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
            Acara
        </a>

        <a href="pembayaran_verif.php" class="flex items-center px-4 py-3 rounded-none transition-colors group <?= $currentPage === 'pembayaran_verif.php' ? $activeClass : $inactiveClass ?>">
            <svg class="w-5 h-5 mr-3 <?= $currentPage === 'pembayaran_verif.php' ? $iconActiveClass : $iconInactiveClass ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            Pembayaran
        </a>
        
        <div class="pt-4 pb-2">
            <p class="px-4 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Afiliasi</p>
        </div>

        <a href="affiliator_view.php" class="flex items-center px-4 py-3 rounded-none transition-colors group <?= $currentPage === 'affiliator_view.php' ? $activeClass : $inactiveClass ?>">
            <svg class="w-5 h-5 mr-3 <?= $currentPage === 'affiliator_view.php' ? $iconActiveClass : $iconInactiveClass ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
            Data Afiliator
        </a>

        <a href="affiliator_laporan.php" class="flex items-center px-4 py-3 rounded-none transition-colors group <?= $currentPage === 'affiliator_laporan.php' ? $activeClass : $inactiveClass ?>">
            <svg class="w-5 h-5 mr-3 <?= $currentPage === 'affiliator_laporan.php' ? $iconActiveClass : $iconInactiveClass ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            Komisi Afiliator
        </a>

        <div class="pt-4 pb-2">
            <p class="px-4 text-[10px] font-bold text-slate-500 uppercase tracking-wider">Layanan</p>
        </div>

        <a href="demo_view.php" class="flex items-center px-4 py-3 rounded-none transition-colors group <?= $currentPage === 'demo_view.php' ? $activeClass : $inactiveClass ?>">
            <svg class="w-5 h-5 mr-3 <?= $currentPage === 'demo_view.php' ? $iconActiveClass : $iconInactiveClass ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"></path></svg>
            Data Request Demo
        </a>
        
        <!-- Memberikan sedikit ruang di bagian bawah agar tidak menabrak footer -->
        <div class="h-6"></div>
    </nav>

    <div class="p-4 shrink-0 bg-[#f5f3ed] border-t border-[#e4e1d8] text-xs text-slate-500 text-center">
        Portal HPII Banten<br>
        &copy; <?= date('Y'); ?> HPII Banten
    </div>
</aside>
