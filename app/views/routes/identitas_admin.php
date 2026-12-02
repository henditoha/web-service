<?php
// identitas_admin.php

require_once APP_ROOT . '/config.php';
Session::start();
Session::requireRole(['admin']);

$fullName = $_SESSION['full_name'] ?? 'Pengguna';
$userRole = $_SESSION['role'] ?? 'staff';

Csrf::token();

$pdo = getDbConnection();
$identitas = (new PublicSiteRepository($pdo))->findIdentity()
    ?: ['title' => '', 'paragraph_1' => '', 'paragraph_2' => '', 'image_path' => ''];

$flashMessage = $_SESSION['flash_message'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash_message'], $_SESSION['flash_type']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Identitas Web | Portal HPII Banten</title>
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
    $adminPageTitle = 'Kelola Identitas Web';
    include_once APP_ROOT . '/app/views/partials/sidebar.php';
    ?>

    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <?php include APP_ROOT . '/app/views/partials/admin_header.php'; ?>

        <main class="flex-1 overflow-y-auto bg-slate-50 p-4 sm:p-6 lg:p-8 custom-scrollbar">
            <div class="max-w-4xl mx-auto">
                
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

                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden mb-8">
                    <div class="p-6 border-b border-slate-100 bg-slate-50/50">
                        <h2 class="text-lg font-bold text-slate-800">Profil "Tentang Kami"</h2>
                        <p class="text-sm text-slate-500 mt-1">Sesuaikan teks profil dan gambar ilustrasi yang akan tampil di halaman utama portal pengunjung.</p>
                    </div>
                    
                    <form action="identitas_action.php" method="POST" enctype="multipart/form-data" class="p-6 sm:p-8 space-y-6">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                        <div>
                            <label for="title" class="block text-sm font-bold text-slate-700 mb-2">Judul Bagian</label>
                            <input type="text" id="title" name="title" required value="<?= htmlspecialchars($identitas['title'], ENT_QUOTES, 'UTF-8') ?>" class="w-full px-4 py-3 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 font-bold text-lg transition-shadow">
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label for="paragraph_1" class="block text-sm font-bold text-slate-700 mb-2">Paragraf 1 (Utama)</label>
                                <textarea id="paragraph_1" name="paragraph_1" rows="6" required class="w-full px-4 py-3 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-shadow leading-relaxed"><?= htmlspecialchars($identitas['paragraph_1'], ENT_QUOTES, 'UTF-8') ?></textarea>
                            </div>
                            <div>
                                <label for="paragraph_2" class="block text-sm font-bold text-slate-700 mb-2">Paragraf 2 (Opsional)</label>
                                <textarea id="paragraph_2" name="paragraph_2" rows="6" class="w-full px-4 py-3 border border-slate-300 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-shadow leading-relaxed"><?= htmlspecialchars($identitas['paragraph_2'], ENT_QUOTES, 'UTF-8') ?></textarea>
                            </div>
                        </div>

                        <div class="bg-slate-50 p-6 rounded-xl border border-slate-200">
                            <label for="image" class="block text-sm font-bold text-slate-700 mb-2">Gambar Ilustrasi / Foto Tim (Maks 2MB)</label>
                            
                            <?php if (!empty($identitas['image_path'])): ?>
                                <div class="mb-4 relative inline-block group">
                                    <img src="<?= htmlspecialchars($identitas['image_path'], ENT_QUOTES, 'UTF-8') ?>" alt="Pratinjau Identitas" class="h-40 w-auto rounded-lg border border-slate-300 shadow-sm object-cover">
                                </div>
                            <?php endif; ?>
                            
                            <input type="file" id="image" name="image" accept="image/jpeg, image/png, image/webp" class="block w-full text-sm text-slate-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-blue-600 file:text-white hover:file:bg-blue-700 file:transition-colors file:cursor-pointer cursor-pointer">
                            <p class="text-xs text-slate-500 mt-2 flex items-center">
                                <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                Biarkan kosong jika tidak ingin mengubah gambar saat ini. Hanya mendukung JPG, PNG, WEBP.
                            </p>
                        </div>

                        <div class="pt-6 border-t border-slate-100 flex justify-end">
                            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold px-8 py-3 rounded-xl shadow-md transition-all flex items-center">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"></path></svg>
                                Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>

    <script>
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');

        function toggleSidebar() {
            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        }
    </script>
</body>
</html>
