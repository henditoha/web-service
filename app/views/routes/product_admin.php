<?php
// product_admin.php

require_once APP_ROOT . '/config.php';
Session::start();
Session::requireRole(['admin']);

$fullName = $_SESSION['full_name'] ?? 'Pengguna';
$userRole = $_SESSION['role'] ?? 'staff';

Csrf::token();

$products = (new ProductRepository(getDbConnection()))->findAllActive();

// 3. Tangkap Flash Message
$flashMessage = $_SESSION['flash_message'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash_message'], $_SESSION['flash_type']);

/**
 * Fungsi untuk decode HTML Entity ke string asli, lalu di-encode dengan aman untuk atribut HTML.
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
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Produk | Portal HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 flex h-screen overflow-hidden">

    <button id="sidebarOverlay" type="button" onclick="toggleSidebar()" aria-label="Tutup Sidebar" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden transition-opacity"></button>

    <?php
    $adminPageTitle = 'Manajemen Produk Unggulan';
    include_once APP_ROOT . '/app/views/partials/sidebar.php';
    ?>

    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <?php include APP_ROOT . '/app/views/partials/admin_header.php'; ?>

        <main class="flex-1 overflow-y-auto p-4 sm:p-8 custom-scrollbar">
            <div class="max-w-7xl mx-auto">
                
                <?php if ($flashMessage): ?>
                    <div class="mb-6 p-4 rounded-xl border flex items-start <?= $flashType === 'success' ? 'bg-green-50 border-green-200 text-green-700' : 'bg-red-50 border-red-200 text-red-700' ?>">
                        <svg class="w-5 h-5 mr-3 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <?php if ($flashType === 'success'): ?>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            <?php else: ?>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            <?php endif; ?>
                        </svg>
                        <span><?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endif; ?>

                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row justify-between items-start sm:items-center bg-slate-50/50 gap-4">
                        <div>
                            <h2 class="text-lg font-bold text-slate-800">Daftar Produk Aktif</h2>
                            <p class="text-sm text-slate-500 mt-1">Produk yang akan tampil di halaman utama pengunjung</p>
                        </div>
                        <button type="button" onclick="openModal('create')" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-xl font-bold transition-all shadow-sm flex items-center w-full sm:w-auto justify-center">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                            Tambah Produk Baru
                        </button>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200">
                                <tr>
                                    <th class="p-5 font-bold">Ikon & Judul</th>
                                    <th class="p-5 font-bold">Deskripsi Singkat</th>
                                    <th class="p-5 font-bold">Tautan (Link)</th>
                                    <th class="p-5 font-bold text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if (!empty($products)): ?>
                                    <?php foreach ($products as $p): ?>
                                    <tr class="hover:bg-slate-50/80 transition-colors">
                                        <td class="p-5 align-top">
                                            <div class="flex items-start space-x-4">
                                                <div class="w-12 h-12 rounded-xl bg-<?= htmlspecialchars($p['color_theme'], ENT_QUOTES, 'UTF-8') ?>-50 text-<?= htmlspecialchars($p['color_theme'], ENT_QUOTES, 'UTF-8') ?>-600 flex flex-shrink-0 items-center justify-center border border-<?= htmlspecialchars($p['color_theme'], ENT_QUOTES, 'UTF-8') ?>-100">
                                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="<?= htmlspecialchars($p['icon_svg'], ENT_QUOTES, 'UTF-8') ?>"></path></svg>
                                                </div>
                                                <div class="flex flex-col pt-1">
                                                    <span class="font-bold text-slate-900"><?= htmlspecialchars($p['title'], ENT_QUOTES, 'UTF-8') ?></span>
                                                    <span class="text-[10px] font-bold uppercase tracking-wider text-<?= htmlspecialchars($p['color_theme'], ENT_QUOTES, 'UTF-8') ?>-600 mt-1"><?= htmlspecialchars($p['color_theme'], ENT_QUOTES, 'UTF-8') ?> Theme</span>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="p-5 align-top">
                                            <p class="text-sm text-slate-600 max-w-sm line-clamp-2" title="<?= htmlspecialchars($p['description'], ENT_QUOTES, 'UTF-8') ?>">
                                                <?= htmlspecialchars($p['description'], ENT_QUOTES, 'UTF-8') ?>
                                            </p>
                                        </td>
                                        <td class="p-5 align-top">
                                            <a href="<?= secureFrontendUrl($p['product_link']) ?>" target="_blank" rel="noopener noreferrer" class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-medium bg-slate-100 text-slate-600 border border-slate-200 max-w-[160px] truncate hover:bg-blue-50 hover:text-blue-600 transition-colors" title="<?= secureFrontendUrl($p['product_link']) ?>">
                                                <svg class="w-3 h-3 mr-1.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path></svg>
                                                <?= secureFrontendUrl($p['product_link']) ?>
                                            </a>
                                        </td>
                                        <td class="p-5 text-right align-top whitespace-nowrap">
                                            <button type="button" onclick="openModal('edit', <?= htmlspecialchars(json_encode($p), ENT_QUOTES, 'UTF-8') ?>)" class="inline-flex items-center text-amber-600 hover:text-amber-700 font-bold text-sm bg-amber-50 hover:bg-amber-100 px-3 py-1.5 rounded-lg border border-amber-200 transition-colors mr-2">
                                                Edit
                                            </button>
                                            <form action="product_action.php" method="POST" class="inline-block" onsubmit="return confirm('Apakah Anda yakin ingin menghapus produk ini dari halaman utama?')">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                                <button type="submit" class="inline-flex items-center text-red-600 hover:text-red-700 font-bold text-sm bg-red-50 hover:bg-red-100 px-3 py-1.5 rounded-lg border border-red-200 transition-colors">
                                                    Hapus
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="p-8 text-center text-slate-500 italic">Belum ada data produk yang terdaftar.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <div id="productModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm hidden items-center justify-center z-50 p-4 transition-opacity">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden transform transition-all">
            <div class="p-6 border-b border-slate-100 bg-slate-50 flex justify-between items-center">
                <h3 id="modalTitle" class="text-xl font-bold text-slate-800">Tambah Produk Baru</h3>
                <button type="button" onclick="closeModal()" class="text-slate-400 hover:text-red-500 text-2xl focus:outline-none">&times;</button>
            </div>
            
            <form action="product_action.php" method="POST" class="p-6 space-y-5">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="id" id="productId" value="">
                
                <div>
                    <label for="title" class="block text-sm font-bold text-slate-700 mb-1">Nama Produk</label>
                    <input type="text" name="title" id="title" required class="w-full px-4 py-2.5 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-shadow" placeholder="Contoh: Sistem E-Credentialing">
                </div>
                
                <div>
                    <label for="description" class="block text-sm font-bold text-slate-700 mb-1">Deskripsi Singkat</label>
                    <textarea name="description" id="description" rows="3" required class="w-full px-4 py-2.5 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-shadow" placeholder="Jelaskan fungsi utama dari produk ini..."></textarea>
                </div>
                
                <div>
                    <label for="product_link" class="block text-sm font-bold text-slate-700 mb-1">Tautan URL / Tautan Jangkar (Opsional)</label>
                    <input type="text" name="product_link" id="product_link" class="w-full px-4 py-2.5 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-shadow font-mono text-sm" placeholder="Contoh: https://link-anda.com atau #solusi">
                </div>
                
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5 border-t border-slate-100 pt-5">
                    <div>
                        <label for="color_theme" class="block text-sm font-bold text-slate-700 mb-1">Warna Tema (Kartu)</label>
                        <select name="color_theme" id="color_theme" class="w-full px-4 py-2.5 border border-slate-300 rounded-xl bg-white focus:ring-2 focus:ring-blue-500 outline-none transition-shadow cursor-pointer">
                            <option value="blue">Blue</option>
                            <option value="teal">Teal</option>
                            <option value="indigo">Indigo</option>
                            <option value="amber">Amber</option>
                            <option value="red">Red</option>
                            <option value="emerald">Emerald</option>
                        </select>
                    </div>
                    <div>
                        <label for="icon_svg" class="block text-sm font-bold text-slate-700 mb-1">Icon SVG Path</label>
                        <input type="text" name="icon_svg" id="icon_svg" class="w-full px-4 py-2.5 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none transition-shadow font-mono text-sm">
                    </div>
                </div>
                
                <div class="pt-2 flex justify-end space-x-3">
                    <button type="button" onclick="closeModal()" class="px-5 py-2.5 border border-slate-300 rounded-xl font-bold text-slate-600 hover:bg-slate-50 transition-colors">Batal</button>
                    <button type="submit" class="px-6 py-2.5 bg-blue-600 text-white font-bold rounded-xl shadow-md hover:bg-blue-700 transition-all flex items-center">
                        Simpan Data
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openModal(mode, data = null) {
            const modal = document.getElementById('productModal');
            modal.classList.replace('hidden', 'flex');
            
            if (mode === 'edit') {
                document.getElementById('modalTitle').innerText = "Edit Produk Unggulan";
                document.getElementById('formAction').value = "update";
                document.getElementById('productId').value = data.id;
                document.getElementById('title').value = data.title;
                document.getElementById('description').value = data.description;
                document.getElementById('color_theme').value = data.color_theme;
                document.getElementById('icon_svg').value = data.icon_svg;
                
                const doc = new DOMParser().parseFromString(data.product_link || '#', "text/html");
                document.getElementById('product_link').value = doc.documentElement.textContent;
            } else {
                document.getElementById('modalTitle').innerText = "Tambah Produk Baru";
                document.getElementById('formAction').value = "create";
                document.getElementById('productId').value = "";
                document.getElementById('title').value = "";
                document.getElementById('description').value = "";
                document.getElementById('icon_svg').value = "";
                document.getElementById('product_link').value = "#";
                document.getElementById('color_theme').value = "blue";
            }
        }

        function closeModal() {
            document.getElementById('productModal').classList.replace('flex', 'hidden');
        }

        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            if (sidebar && overlay) {
                sidebar.classList.toggle('-translate-x-full');
                overlay.classList.toggle('hidden');
            }
        }
    </script>
</body>
</html>
