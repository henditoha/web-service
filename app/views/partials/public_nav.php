<?php
$publicNavItems = [
    ['key' => 'tentang', 'label' => 'Tentang', 'href' => 'index.php#tentang-kami'],
    ['key' => 'produk', 'label' => 'Produk', 'href' => 'index.php#produk'],
    ['key' => 'solusi', 'label' => 'Solusi', 'href' => 'index.php#solusi'],
    ['key' => 'publikasi', 'label' => 'Publikasi', 'href' => 'index.php#edukasi'],
    ['key' => 'agenda', 'label' => 'Agenda', 'href' => 'acara_list.php'],
    ['key' => 'afiliasi', 'label' => 'Afiliasi', 'href' => 'affiliator_daftar.php'],
];
$currentPublicPage = isset($currentPublicPage) ? $currentPublicPage : '';
?>
<nav class="site-nav affiliate-site-nav sticky top-0 z-50 border-b border-slate-200 bg-white/95 backdrop-blur transition-colors">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="flex h-20 items-center justify-between">
            <a href="index.php" class="group flex shrink-0 items-center space-x-3 transition-opacity hover:opacity-80">
                <img src="assets/logo-hpii.png" alt="Logo HPII" class="h-11 w-auto">
                <span class="text-lg font-extrabold tracking-tight text-slate-800">HPII <span class="font-semibold text-slate-500">Banten</span></span>
            </a>

            <div class="hidden items-center gap-5 text-sm font-semibold lg:flex xl:gap-7">
                <?php foreach ($publicNavItems as $item): ?>
                    <?php $isActive = $currentPublicPage === $item['key']; ?>
                    <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
                       class="nav-link inline-flex h-20 items-center border-b-2 <?= $isActive ? 'border-red-700 text-red-700' : 'border-transparent text-slate-600' ?>"
                       <?= $isActive ? 'aria-current="page"' : '' ?>>
                        <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="hidden shrink-0 items-center gap-2 lg:flex">
                <a href="membership_register.php" class="px-3 py-2 text-sm font-semibold transition-colors hover:text-red-700 <?= $currentPublicPage === 'keanggotaan' ? 'text-red-700' : 'text-slate-700' ?>"
                   <?= $currentPublicPage === 'keanggotaan' ? 'aria-current="page"' : '' ?>>Keanggotaan</a>
                <a href="login.php" class="bg-slate-800 px-5 py-3 text-sm font-bold text-white transition-colors hover:bg-red-800">
                    Masuk Portal <span aria-hidden="true">&rarr;</span>
                </a>
            </div>

            <button id="menu-toggle" type="button" class="p-2 text-slate-600 transition-colors hover:text-red-700 focus:outline-none lg:hidden"
                    aria-label="Buka menu navigasi" aria-controls="mobile-menu" aria-expanded="false">
                <svg id="menu-icon" class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16m-7 6h7"></path>
                </svg>
            </button>
        </div>

        <div id="mobile-menu" class="overflow-hidden transition-all duration-300 lg:hidden max-h-0 opacity-0">
            <div class="flex flex-col gap-1 border-t border-slate-200 px-2 pb-5 pt-3">
                <?php foreach ($publicNavItems as $item): ?>
                    <?php $isActive = $currentPublicPage === $item['key']; ?>
                    <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
                       class="py-2 text-sm font-semibold <?= $isActive ? 'text-red-700' : 'text-slate-600 hover:text-red-700' ?>"
                       <?= $isActive ? 'aria-current="page"' : '' ?>>
                        <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                <?php endforeach; ?>
                <div class="mt-2 grid grid-cols-2 gap-2 border-t border-slate-200 pt-4">
                    <a href="membership_register.php" class="border border-slate-300 px-3 py-3 text-center text-sm font-semibold <?= $currentPublicPage === 'keanggotaan' ? 'text-red-700' : 'text-slate-700' ?>"
                       <?= $currentPublicPage === 'keanggotaan' ? 'aria-current="page"' : '' ?>>Keanggotaan</a>
                    <a href="login.php" class="bg-slate-800 px-3 py-3 text-center text-sm font-bold text-white">Masuk Portal</a>
                </div>
            </div>
        </div>
    </div>
</nav>
