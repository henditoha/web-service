<?php

$adminTitle = (string)($adminPageTitle ?? 'Portal Admin');
$adminName = (string)($fullName ?? Session::get('full_name', 'Pengguna'));
$adminRole = (string)($userRole ?? Session::get('role', 'admin'));
?>
<header class="bg-white shadow-sm border-b border-slate-200 z-30">
    <div class="flex items-center justify-between h-20 px-4 sm:px-6 lg:px-8">
        <div class="flex items-center">
            <button type="button" onclick="toggleSidebar()" aria-label="Buka menu" class="text-slate-500 hover:text-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-500 rounded-lg p-2 transition-colors lg:hidden mr-3">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
            </button>
            <h1 class="text-xl font-bold text-slate-800"><?= htmlspecialchars($adminTitle, ENT_QUOTES, 'UTF-8') ?></h1>
        </div>
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="hidden sm:flex flex-col text-right">
                <span class="text-sm font-bold text-slate-800"><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="text-xs font-semibold text-blue-600 capitalize">Role: <?= htmlspecialchars($adminRole, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="w-10 h-10 rounded-full bg-blue-100 border border-blue-200 flex items-center justify-center text-blue-700 font-bold">
                <?= htmlspecialchars(strtoupper(substr($adminName, 0, 1)), ENT_QUOTES, 'UTF-8') ?>
            </div>
            <form action="logout.php" method="post" onsubmit="return confirm('Apakah Anda yakin ingin keluar dari sistem?');">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="text-sm bg-red-50 text-red-600 hover:bg-red-600 hover:text-white px-4 py-2.5 rounded-lg font-semibold border border-red-100">Logout</button>
            </form>
        </div>
    </div>
</header>
