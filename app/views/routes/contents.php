<?php
// contents.php

require_once APP_ROOT . '/config.php';
Session::start();
Session::requireRole(['admin']);

$fullName = $_SESSION['full_name'] ?? 'Pengguna';
$userRole = $_SESSION['role'] ?? 'staff';

Csrf::token();

$pdo = getDbConnection();
$contentsRepository = new ContentRepository($pdo);

// Tangkap flash message
$flashMessage = $_SESSION['flash_message'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash_message'], $_SESSION['flash_type']);

// Menentukan tampilan: 'list' (tabel) atau 'form' (tambah/edit)
$view = filter_input(INPUT_GET, 'view', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?: 'list';
$contentData = null;
$editId = 0;

if ($view === 'form') {
    // Jika ada parameter ID, berarti mode Edit
    $editId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if ($editId) {
        $contentData = $contentsRepository->findActiveById($editId);
        
        // Jika data tidak ditemukan, kembalikan ke list
        if (!$contentData) {
            $_SESSION['flash_message'] = 'Konten tidak ditemukan.';
            $_SESSION['flash_type'] = 'error';
            header("Location: contents.php");
            exit();
        }
    }
} else {
    // Mode List: Ambil semua data konten
    $contents = $contentsRepository->findAllActiveForAdmin();
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Konten | Portal HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <link rel="stylesheet" href="assets/jodit.min.css" />
    
    <style>
        body { font-family: 'Inter', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        .jodit-container { border-radius: 0.5rem !important; border-color: #cbd5e1 !important; }
        .jodit-toolbar__box { border-top-left-radius: 0.5rem !important; border-top-right-radius: 0.5rem !important; background-color: #f8fafc !important; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 flex h-screen overflow-hidden">

    <button id="sidebarOverlay" type="button" onclick="toggleSidebar()" aria-label="Tutup Sidebar" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden transition-opacity"></button>

    <?php
    $adminPageTitle = 'Manajemen Konten';
    include_once APP_ROOT . '/app/views/partials/sidebar.php';
    ?>

    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <?php include APP_ROOT . '/app/views/partials/admin_header.php'; ?>

        <main class="flex-1 overflow-y-auto bg-slate-50 p-4 sm:p-6 lg:p-8 custom-scrollbar">
            <div class="max-w-7xl mx-auto pb-12">
                <?php if (!empty($flashMessage)): ?>
                    <div class="p-4 mb-6 rounded-lg text-sm shadow-sm flex items-center <?= $flashType === 'success' ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200' ?>">
                        <?php if($flashType === 'success'): ?>
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        <?php else: ?>
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <?php endif; ?>
                        <?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <?php if ($view === 'list'): ?>
                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
                        <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row justify-between items-start sm:items-center space-y-4 sm:space-y-0 bg-slate-50/50">
                            <div>
                                <h2 class="text-xl font-bold text-slate-800">Daftar Konten Publikasi</h2>
                                <p class="text-sm text-slate-500 mt-1">Kelola artikel edukasi dan solusi untuk halaman utama</p>
                            </div>
                            <a href="contents.php?view=form" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-lg font-semibold transition-colors shadow-sm flex items-center w-full sm:w-auto justify-center">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                                Tambah Konten Baru
                            </a>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-white text-slate-500 border-b border-slate-200 text-sm uppercase tracking-wider">
                                        <th class="p-4 font-semibold w-24 text-center">Gambar</th>
                                        <th class="p-4 font-semibold w-1/4">Judul</th>
                                        <th class="p-4 font-semibold">Cuplikan Isi</th>
                                        <th class="p-4 font-semibold w-40 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php foreach ($contents as $content): ?>
                                        <tr class="hover:bg-slate-50/80 transition-colors">
                                            <td class="p-4 text-center">
                                                <?php if (!empty($content['image_path'])): ?>
                                                    <img src="<?= htmlspecialchars($content['image_path'], ENT_QUOTES, 'UTF-8'); ?>" alt="Thumbnail Konten" class="w-16 h-16 object-cover rounded-lg border border-slate-200 shadow-sm mx-auto">
                                                <?php else: ?>
                                                    <div class="w-16 h-16 bg-slate-100 rounded-lg border border-slate-200 flex items-center justify-center text-xs text-slate-400 mx-auto">No Img</div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-4 text-sm text-slate-900 font-bold align-top">
                                                <?= htmlspecialchars($content['title'], ENT_QUOTES, 'UTF-8'); ?>
                                                <?php if ((int)$content['is_premium'] === 1): ?>
                                                    <span class="ml-1 rounded bg-amber-100 px-2 py-1 text-[10px] font-bold text-amber-800">PREMIUM</span>
                                                <?php endif; ?>
                                                <div class="text-xs font-normal text-slate-500 mt-1 flex items-center">
                                                    <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                                    <?= date('d M Y', strtotime($content['created_at'])); ?>
                                                </div>
                                            </td>
                                            <td class="p-4 text-sm text-slate-600 align-top">
                                                <?= htmlspecialchars(mb_strimwidth(strip_tags($content['body']), 0, 100, '...'), ENT_QUOTES, 'UTF-8'); ?>
                                            </td>
                                            <td class="p-4 text-sm text-right align-top">
                                                <div class="flex justify-end space-x-2 mt-1">
                                                    <a href="contents.php?view=form&id=<?= htmlspecialchars($content['id'], ENT_QUOTES, 'UTF-8'); ?>" class="text-amber-600 hover:text-amber-800 bg-amber-50 hover:bg-amber-100 px-3 py-1.5 rounded-md transition font-medium border border-amber-200/50">Edit</a>
                                                    <form action="content_action.php" method="POST" onsubmit="return confirm('Apakah Anda yakin ingin menghapus konten ini?');" class="inline">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?= htmlspecialchars($content['id'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <button type="submit" class="text-red-600 hover:text-red-800 bg-red-50 hover:bg-red-100 px-3 py-1.5 rounded-md transition font-medium border border-red-200/50">Hapus</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($contents)): ?>
                                        <tr><td colspan="4" class="p-12 text-center text-slate-500">Belum ada konten yang dipublikasikan.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden max-w-5xl mx-auto relative">
                        <div id="joditErrorWarning" class="hidden bg-red-50 p-4 border-b border-red-200 text-red-700 text-sm flex items-center">
                            <svg class="w-5 h-5 mr-2 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                            <span><b>Sistem Peringatan:</b> Jodit Editor gagal dimuat dari file lokal. Pastikan file <b>assets/jodit.min.js</b> sudah terupload dengan benar di server.</span>
                        </div>
                        <div class="p-6 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                            <h2 class="text-xl font-bold text-slate-800"><?= $editId ? 'Edit Konten' : 'Tambah Konten Baru' ?></h2>
                            <a href="contents.php" class="text-sm font-semibold text-slate-500 hover:text-slate-800 flex items-center transition-colors">
                                <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                                Kembali
                            </a>
                        </div>
                        <div class="p-8">
                            <form action="content_action.php" method="POST" enctype="multipart/form-data" class="space-y-6">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="hidden" name="action" value="<?= $editId ? 'update' : 'create' ?>">
                                <?php if ($editId): ?>
                                    <input type="hidden" name="id" value="<?= htmlspecialchars($editId, ENT_QUOTES, 'UTF-8'); ?>">
                                <?php endif; ?>
                                <div>
                                    <label for="title" class="block text-sm font-semibold text-slate-700 mb-1.5">Judul Konten / Produk <span class="text-red-500">*</span></label>
                                    <input type="text" id="title" name="title" required value="<?= htmlspecialchars($contentData['title'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" class="w-full px-4 py-3 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all text-lg font-medium">
                                </div>
                                <div>
                                    <label for="link_download" class="block text-sm font-semibold text-slate-700 mb-1.5">Link Download (Google Drive / Lainnya) <span class="text-xs text-slate-400 font-normal ml-1">(Opsional)</span></label>
                                    <input type="url" id="link_download" name="link_download" value="<?= htmlspecialchars($contentData['link_download'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="https://drive.google.com/..." class="w-full px-4 py-3 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all font-medium">
                                </div>
                                <label class="flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm">
                                    <input type="checkbox" name="is_premium" value="1" <?= !empty($contentData['is_premium']) ? 'checked' : ''; ?> class="mt-1">
                                    <span><strong>Konten khusus anggota berbayar</strong><br><span class="text-slate-600">Isi artikel hanya dapat dibaca anggota yang masa aktifnya belum berakhir.</span></span>
                                </label>
                                <div>
                                    <label for="image" class="block text-sm font-semibold text-slate-700 mb-1.5">Gambar Cover <span class="text-xs text-slate-400 font-normal ml-1">(Opsional. Maks 2MB. Format: JPG/PNG/WEBP)</span></label>
                                    <input type="file" id="image" name="image" accept=".jpg,.jpeg,.png,.webp" class="w-full px-4 py-2 border border-slate-300 rounded-lg bg-slate-50 file:mr-4 file:py-2.5 file:px-5 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-blue-100 file:text-blue-700 hover:file:bg-blue-200 outline-none transition-colors cursor-pointer">
                                    <?php if (!empty($contentData['image_path'])): ?>
                                        <div class="mt-4 p-4 bg-slate-50 border border-slate-200 rounded-lg inline-block">
                                            <p class="text-xs font-semibold text-slate-500 mb-2 uppercase tracking-wide">Gambar Saat Ini:</p>
                                            <img src="<?= htmlspecialchars($contentData['image_path'], ENT_QUOTES, 'UTF-8'); ?>" alt="Tampilan Saat Ini" class="h-32 w-auto object-cover rounded shadow-sm border border-slate-200">
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <label for="body" class="block text-sm font-semibold text-slate-700 mb-1.5">Isi Konten <span class="text-red-500">*</span></label>
                                    <textarea name="body" id="body" rows="6" class="w-full px-4 py-3 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all"><?= htmlspecialchars($contentData['body'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                                </div>
                                <div class="pt-6 mt-4 border-t border-slate-100 flex justify-end space-x-4">
                                    <a href="contents.php" class="px-6 py-3 bg-slate-100 text-slate-700 font-semibold rounded-lg hover:bg-slate-200 transition-colors">Batal</a>
                                    <button type="submit" class="px-6 py-3 bg-blue-600 text-white font-bold rounded-lg hover:bg-blue-700 shadow-md transition-colors flex items-center">
                                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"></path></svg>
                                        Simpan Konten
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <script src="assets/jodit.min.js"></script>

    <script>
        function toggleSidebar() {
            document.getElementById('sidebar').classList.toggle('-translate-x-full');
            document.getElementById('sidebarOverlay').classList.toggle('hidden');
        }
        
        document.addEventListener("DOMContentLoaded", function() {
            const bodyEl = document.getElementById('body');
            if (bodyEl) {
                if (typeof Jodit === 'undefined') {
                    document.getElementById('joditErrorWarning').classList.remove('hidden');
                    return;
                }
                try {
                    Jodit.make('#body', {
                        height: 500,
                        toolbarSticky: true,
                        placeholder: 'Ketik isi konten di sini...',
                        
                        // INI KUNCI UTAMANYA: Mencegah Jodit men-download ace.js dari internet
                        sourceEditor: 'area',
                        useAceEditor: false,
                        
                        buttons: "source,bold,italic,underline,strikethrough,ul,ol,font,fontsize,paragraph,lineHeight,image,link,align,undo,redo,hr,fullsize",
                        beautifyHTML: false,
                        cleanHTML: { fillEmptyParagraph: false, replaceOldTags: false, removeEmptyNodes: false },
                        enter: "P"
                    });
                } catch (e) {
                    console.error("Error saat load Jodit: ", e);
                    document.getElementById('joditErrorWarning').classList.remove('hidden');
                }
            }
        });
    </script>
</body>
</html>
