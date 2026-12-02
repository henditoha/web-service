<?php
// users.php

require_once APP_ROOT . '/config.php';
Session::start();
Session::requireRole(['admin']);

$fullName = $_SESSION['full_name'] ?? 'Pengguna';
$userRole = $_SESSION['role'] ?? 'staff';

Csrf::token();

$users = (new UserRepository(getDbConnection()))->findAllActive();

// Tangkap flash message
$flashMessage = $_SESSION['flash_message'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash_message'], $_SESSION['flash_type']);

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Pengguna | Portal HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 flex h-screen overflow-hidden">

    <button id="sidebarOverlay" type="button" onclick="toggleSidebar()" aria-label="Tutup Sidebar" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden transition-opacity"></button>

    <?php
    $adminPageTitle = 'Manajemen Pengguna';
    include_once APP_ROOT . '/app/views/partials/sidebar.php';
    ?>

    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <?php include APP_ROOT . '/app/views/partials/admin_header.php'; ?>

        <main class="flex-1 overflow-y-auto bg-slate-50 p-4 sm:p-6 lg:p-8">
            <div class="max-w-7xl mx-auto">
                <?php if (!empty($flashMessage)): ?>
                    <div class="p-4 mb-6 rounded-lg text-sm shadow-sm flex items-center <?= $flashType === 'success' ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-red-50 text-red-700 border border-red-200' ?>">
                        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="<?= $flashType === 'success' ? 'M5 13l4 4L19 7' : 'M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z' ?>"></path></svg>
                        <?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row justify-between items-start sm:items-center space-y-4 sm:space-y-0 bg-slate-50/50">
                        <div>
                            <h2 class="text-xl font-bold text-slate-800">Daftar Pengguna Sistem</h2>
                            <p class="text-sm text-slate-500 mt-1">Kelola akses kredensial pengguna HPII Banten</p>
                        </div>
                        <button type="button" onclick="openModal('create')" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-lg font-semibold transition-colors shadow-sm flex items-center w-full sm:w-auto justify-center">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                            Tambah Pengguna
                        </button>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-white text-slate-500 border-b border-slate-200 text-sm uppercase tracking-wider">
                                    <th class="p-4 font-semibold text-center w-16">ID</th>
                                    <th class="p-4 font-semibold">Nama Lengkap</th>
                                    <th class="p-4 font-semibold">Username</th>
                                    <th class="p-4 font-semibold">Peranan</th>
                                    <th class="p-4 font-semibold text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-sm">
                                <?php foreach ($users as $user): ?>
                                    <tr class="hover:bg-slate-50/80 transition-colors">
                                        <td class="p-4 text-slate-500 text-center">#<?= htmlspecialchars($user['id'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="p-4 text-slate-900 font-bold"><?= htmlspecialchars($user['full_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="p-4">
                                            <div class="flex items-center text-slate-500 bg-slate-100 px-2 py-1 rounded w-max text-xs font-semibold">
                                                <?= htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8'); ?>
                                            </div>
                                        </td>
                                        <td class="p-4">
                                            <span class="px-2.5 py-1 <?= $user['role'] === 'admin' ? 'bg-indigo-50 text-indigo-700 border-indigo-100' : 'bg-blue-50 text-blue-700 border-blue-100' ?> rounded text-xs font-bold border">
                                                <?= ucfirst(htmlspecialchars($user['role'], ENT_QUOTES, 'UTF-8')); ?>
                                            </span>
                                        </td>
                                        <td class="p-4 text-right flex justify-end space-x-2">
                                            <button type="button" onclick="openModal('update', <?= htmlspecialchars(json_encode($user), ENT_QUOTES, 'UTF-8'); ?>)" class="text-amber-600 hover:text-amber-800 bg-amber-50 px-3 py-1.5 rounded-md transition font-medium border border-amber-200/50">Edit</button>
                                            <form action="user_action.php" method="POST" onsubmit="return confirm('Hapus pengguna ini?');" class="inline">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= htmlspecialchars($user['id'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <button type="submit" class="text-red-600 hover:text-red-800 bg-red-50 px-3 py-1.5 rounded-md transition font-medium border border-red-200/50">Hapus</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($users)): ?>
                                    <tr><td colspan="5" class="p-12 text-center text-slate-500 font-medium">Tidak ada data pengguna.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <div id="userModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm hidden items-center justify-center z-50 px-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md mx-auto overflow-hidden">
            <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50">
                <h3 id="modalTitle" class="text-xl font-bold text-slate-800">Tambah Pengguna</h3>
                <button type="button" onclick="closeModal()" class="text-slate-400 hover:text-red-500 text-2xl leading-none">&times;</button>
            </div>
            <div class="p-6">
                <form id="userForm" action="user_action.php" method="POST" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="action" id="formAction" value="create">
                    <input type="hidden" name="id" id="userId" value="">

                    <div>
                        <label for="full_name" class="block text-sm font-semibold text-slate-700 mb-1.5">Nama Lengkap <span class="text-red-500">*</span></label>
                        <input type="text" name="full_name" id="full_name" required class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                    </div>

                    <div>
                        <label for="username" class="block text-sm font-semibold text-slate-700 mb-1.5">Username <span class="text-red-500">*</span></label>
                        <input type="text" name="username" id="username" required class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                    </div>

                    <div>
                        <label for="role" class="block text-sm font-semibold text-slate-700 mb-1.5">Peranan <span class="text-red-500">*</span></label>
                        <select name="role" id="role" class="w-full px-4 py-2.5 border border-slate-300 rounded-lg bg-white focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                            <option value="staff">Staff</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>

                    <div>
                        <label for="password" class="block text-sm font-semibold text-slate-700 mb-1.5">
                            Password
                            <span id="passwordHint" class="text-xs text-slate-400 font-normal hidden ml-1">(Biarkan kosong jika tidak ingin mengubah)</span>
                            <span id="passwordRequired" class="text-red-500 ml-1">*</span>
                        </label>
                        <input type="password" name="password" id="password" minlength="8" maxlength="128" class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all" placeholder="••••••••">
                        <p class="mt-1 text-xs text-slate-500">Minimal 8 karakter, dengan huruf besar, huruf kecil, dan simbol.</p>
                    </div>

                    <div class="pt-5 mt-2 border-t border-slate-100 flex justify-end space-x-3">
                        <button type="button" onclick="closeModal()" class="px-5 py-2.5 bg-slate-100 text-slate-700 font-semibold rounded-lg hover:bg-slate-200 transition-colors">Batal</button>
                        <button type="submit" class="px-5 py-2.5 bg-blue-600 text-white font-bold rounded-lg hover:bg-blue-700 shadow-sm transition-colors">Simpan Data</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const modal = document.getElementById('userModal');
        const form = document.getElementById('userForm');

        function toggleSidebar() {
            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        }

        function openModal(action, userData = null) {
            modal.classList.replace('hidden', 'flex');
            document.getElementById('formAction').value = action;
            if (action === 'update' && userData) {
                document.getElementById('modalTitle').innerText = 'Edit Pengguna';
                document.getElementById('userId').value = userData.id;
                document.getElementById('full_name').value = userData.full_name;
                document.getElementById('username').value = userData.username;
                document.getElementById('role').value = userData.role;
                document.getElementById('password').required = false;
                document.getElementById('passwordHint').classList.remove('hidden');
                document.getElementById('passwordRequired').classList.add('hidden');
            } else {
                document.getElementById('modalTitle').innerText = 'Tambah Pengguna';
                form.reset();
                document.getElementById('userId').value = '';
                document.getElementById('password').required = true;
                document.getElementById('passwordHint').classList.add('hidden');
                document.getElementById('passwordRequired').classList.remove('hidden');
            }
        }

        function closeModal() {
            modal.classList.replace('flex', 'hidden');
        }
    </script>
</body>
</html>
