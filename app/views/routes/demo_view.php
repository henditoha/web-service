<?php
// demo_view.php

require_once APP_ROOT . '/config.php';
Session::start();

Session::requireRole(['admin']);

$fullName = $_SESSION['full_name'] ?? 'Administrator';
$userRole = $_SESSION['role'] ?? 'staff';

$demoRequests = new DemoRequestRepository(getDbConnection());

// --- KONFIGURASI PAGINASI ---
$limit = 10;
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = ($page && $page > 0) ? $page : 1;
$offset = ($page - 1) * $limit;

try {
    $totalData = $demoRequests->countAll();
    $totalPages = (int)ceil($totalData / $limit);
    $requests = $demoRequests->findPage($limit, $offset);
} catch (PDOException $e) {
    error_log("Database Error: " . $e->getMessage());
    $requests = [];
    $totalData = 0;
    $totalPages = 0;
    $errorMsg = "Gagal memuat data.";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekap Request Demo | Portal HPII Banten</title>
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
<body class="bg-slate-50 text-slate-800 flex h-screen overflow-hidden">

    <button id="sidebarOverlay" type="button" onclick="toggleSidebar()" aria-label="Tutup Sidebar" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden transition-opacity"></button>

    <?php
    $adminPageTitle = 'Data Request Demo';
    include_once APP_ROOT . '/app/views/partials/sidebar.php';
    ?>

    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <?php include APP_ROOT . '/app/views/partials/admin_header.php'; ?>

        <main class="flex-1 overflow-y-auto bg-slate-50 p-4 sm:p-6 lg:p-8 custom-scrollbar">
            <div class="max-w-7xl mx-auto pb-12">
                <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
                    <div class="p-6 border-b border-slate-100 bg-slate-50/50 flex flex-col sm:flex-row justify-between items-start sm:items-center space-y-4 sm:space-y-0">
                        <div>
                            <h2 class="text-xl font-bold text-slate-800">Daftar Calon Pengguna (Leads)</h2>
                            <p class="text-sm text-slate-500 mt-1">Rekap data pengunjung portal.</p>
                        </div>
                        <div class="bg-blue-100 text-blue-800 text-sm font-bold px-4 py-2 rounded-lg border border-blue-200 shadow-sm flex items-center">
                            Total: <?= htmlspecialchars((string)$totalData, ENT_QUOTES, 'UTF-8'); ?> Data
                        </div>
                    </div>

                    <div class="overflow-x-auto custom-scrollbar">
                        <table class="w-full text-left border-collapse whitespace-nowrap">
                            <thead>
                                <tr class="bg-white text-slate-500 border-b border-slate-200 text-xs uppercase tracking-wider font-bold">
                                    <th class="p-4 font-bold w-16 text-center">No</th>
                                    <th class="p-4 font-bold">Tanggal</th>
                                    <th class="p-4 font-bold">Nama & Kontak</th>
                                    <th class="p-4 font-bold">Institusi & Peran</th>
                                    <th class="p-4 font-bold">Produk</th>
                                    <th class="p-4 font-bold text-center">Aksi WA</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-sm">
                                <?php if (empty($requests)) : ?>
                                    <tr><td colspan="6" class="p-12 text-center text-slate-500 font-medium">Belum ada data.</td></tr>
                                <?php else : ?>
                                    <?php $no = $offset + 1; ?>
                                    <?php foreach ($requests as $row) : ?>
                                        <tr class="hover:bg-slate-50 transition-colors">
                                            <td class="p-4 text-center text-slate-500 font-medium"><?= $no++; ?></td>
                                            <td class="p-4 text-slate-600">
                                                <div class="font-bold text-slate-800"><?= date('d M Y', strtotime($row['created_at'])); ?></div>
                                                <div class="text-xs mt-0.5"><?= date('H:i', strtotime($row['created_at'])); ?> WIB</div>
                                            </td>
                                            <td class="p-4">
                                                <div class="font-bold text-slate-900"><?= htmlspecialchars($row['nama'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                <div class="text-slate-500 text-xs mt-1 italic"><?= htmlspecialchars($row['email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                            </td>
                                            <td class="p-4">
                                                <div class="font-bold text-slate-800"><?= htmlspecialchars($row['institusi'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                <div class="text-xs text-slate-500 mt-1 inline-flex items-center px-2 py-0.5 rounded-full bg-slate-100 border border-slate-200"><?= htmlspecialchars($row['peran'], ENT_QUOTES, 'UTF-8'); ?></div>
                                            </td>
                                            <td class="p-4">
                                                <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200"><?= htmlspecialchars($row['produk_minat'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            </td>
                                            <td class="p-4 text-center">
                                                <?php
                                                    $no_wa = preg_replace('/^0/', '62', $row['no_hp']);
                                                    $no_wa = preg_replace('/\D/', '', $no_wa);
                                                    $p_wa = urlencode("Halo Bapak/Ibu " . $row['nama'] . ", perkenalkan kami dari Tim HPII Provinsi Banten.");
                                                ?>
                                                <a href="https://wa.me/<?= htmlspecialchars($no_wa, ENT_QUOTES, 'UTF-8') ?>?text=<?= $p_wa ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center justify-center bg-emerald-500 hover:bg-emerald-600 text-white p-2 rounded-lg transition-colors shadow-sm" aria-label="WA">
                                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766.001-3.187-2.575-5.77-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.299.045-.677.063-1.092-.069-.252-.08-.575-.187-.988-.365-1.739-.751-2.874-2.502-2.961-2.617-.087-.116-.708-.94-.708-1.793s.448-1.273.607-1.446c.159-.173.346-.217.462-.217l.332.006c.106.005.249-.04.39.298.144.347.491 1.2.534 1.287.043.087.072.188.014.304-.058.116-.087.188-.173.289l-.26.304c-.087.086-.177.18-.076.354.101.174.449.741.964 1.201.662.591 1.221.774 1.394.86s.274.072.376-.043c.101-.116.433-.506.549-.68.116-.173.231-.145.39-.087s1.011.477 1.184.564.289.13.332.202c.045.072.045.419-.098.824z"></path></svg>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($totalPages > 1) : ?>
                    <nav class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex items-center justify-between" aria-label="Pagination Nav">
                        <div class="hidden sm:block text-sm text-slate-600 font-bold">Data ke-<?= htmlspecialchars((string)($offset + 1), ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="isolate inline-flex -space-x-px rounded-md shadow-sm">
                            <?php if ($page > 1) : ?>
                                <a href="?page=<?= $page - 1; ?>" class="relative inline-flex items-center rounded-l-md px-2 py-2 text-slate-400 ring-1 ring-inset ring-slate-300 hover:bg-slate-100 transition-colors" aria-label="Prev">
                                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M12.79 5.23a.75.75 0 01-.02 1.06L8.832 10l3.938 3.71a.75.75 0 11-1.04 1.08l-4.5-4.25a.75.75 0 010-1.08l4.5-4.25a.75.75 0 011.06.02z" clip-rule="evenodd" /></svg>
                                </a>
                            <?php endif; ?>
                            <span class="relative z-10 inline-flex items-center bg-blue-600 px-4 py-2 text-sm font-bold text-white"><?= $page; ?></span>
                            <?php if ($page < $totalPages) : ?>
                                <a href="?page=<?= $page + 1; ?>" class="relative inline-flex items-center rounded-r-md px-2 py-2 text-slate-400 ring-1 ring-inset ring-slate-300 hover:bg-slate-100 transition-colors" aria-label="Next">
                                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M7.21 14.77a.75.75 0 01.02-1.06L11.168 10 7.23 6.29a.75.75 0 111.04-1.08l4.5 4.25a.75.75 0 010 1.08l-4.5 4.25a.75.75 0 01-1.06-.02z" clip-rule="evenodd" /></svg>
                                </a>
                            <?php endif; ?>
                        </div>
                    </nav>
                    <?php endif; ?>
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
