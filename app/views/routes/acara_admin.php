<?php
// acara_admin.php

require_once APP_ROOT . '/config.php';
Session::start();
Session::requireRole(['admin']);

$fullName = $_SESSION['full_name'] ?? 'Admin HPII';
$userRole = $_SESSION['role'] ?? 'admin';

$successMessage = '';
$errorMessage = '';

Csrf::token();

try {
    $pdo = getDbConnection();
    $events = new EventRepository($pdo);

    // Proses Aksi CRUD
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        $csrfToken = $_POST['csrf_token'] ?? null;

        if (!Csrf::validate($csrfToken)) {
            $errorMessage = "Sesi tidak valid. Silakan muat ulang halaman.";
        } else {
            $idAcara = Validator::integer($_POST['id'] ?? null, 1);
            $kodeAcara = is_string($_POST['kode_acara'] ?? null) ? trim($_POST['kode_acara']) : '';
            $namaAcara = is_string($_POST['nama_acara'] ?? null) ? trim($_POST['nama_acara']) : '';
            $tanggalAcara = is_string($_POST['tanggal_acara'] ?? null) ? trim($_POST['tanggal_acara']) : '';
            $jamMulai = is_string($_POST['jam_mulai'] ?? null) ? trim($_POST['jam_mulai']) : '';
            $jamSelesai = is_string($_POST['jam_selesai'] ?? null) ? trim($_POST['jam_selesai']) : '';
            $harga = Validator::integer($_POST['harga'] ?? null);
            $feeAfiliator = Validator::integer($_POST['fee_afiliator'] ?? null);
            $rekening = is_string($_POST['rekening'] ?? null) ? trim($_POST['rekening']) : '';
            $statusAktif = is_string($_POST['status_aktif'] ?? null) ? $_POST['status_aktif'] : '';

            $valid = Validator::requiredText($kodeAcara, 50)
                && Validator::requiredText($namaAcara, 255)
                && Validator::date($tanggalAcara)
                && Validator::requiredText($rekening, 255)
                && $harga !== null
                && $feeAfiliator !== null
                && in_array($statusAktif, ['aktif', 'tidak_aktif'], true)
                && ($jamMulai === '' || Validator::time($jamMulai))
                && ($jamSelesai === '' || Validator::time($jamSelesai));

            $event = [
                'kode_acara' => $kodeAcara,
                'nama_acara' => $namaAcara,
                'tanggal_acara' => $tanggalAcara,
                'jam_mulai' => $jamMulai !== '' ? $jamMulai : null,
                'jam_selesai' => $jamSelesai !== '' ? $jamSelesai : null,
                'harga' => $harga,
                'fee_afiliator' => $feeAfiliator,
                'rekening' => $rekening,
                'status_aktif' => $statusAktif,
            ];

            if ($action === 'create') {
                if (!$valid) {
                    $errorMessage = "Data acara tidak valid atau ada kolom wajib yang kosong.";
                } else {
                    $events->create($event);
                    $successMessage = "Data acara berhasil ditambahkan.";
                }
            } elseif ($action === 'update' && $idAcara) {
                if (!$valid) {
                    $errorMessage = "Data acara tidak valid atau ada kolom wajib yang kosong.";
                } else {
                    $events->update($idAcara, $event);
                    $successMessage = "Data acara berhasil diperbarui.";
                }
            } elseif ($action === 'delete' && $idAcara) {
                $events->softDelete($idAcara);
                $successMessage = "Data acara berhasil dihapus (Soft Delete).";
            } elseif (in_array($action, ['update', 'delete'], true)) {
                $errorMessage = "ID acara tidak valid.";
            } elseif (!in_array($action, ['create', 'update', 'delete'], true)) {
                $errorMessage = "Aksi acara tidak valid.";
            }
        }
    }

    $daftarAcara = $events->findAllForAdmin();

} catch (PDOException $e) {
    error_log("Kesalahan pada acara_admin.php: " . $e->getMessage());
    $errorMessage = "Sistem database sedang mengalami gangguan.";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Acara | Portal HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 flex h-screen overflow-hidden">

    <button id="sidebarOverlay" type="button" onclick="toggleSidebar()" aria-label="Tutup Sidebar" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden transition-opacity"></button>

    <?php
    $adminPageTitle = 'Manajemen Acara';
    include_once APP_ROOT . '/app/views/partials/sidebar.php';
    ?>

    <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <?php include APP_ROOT . '/app/views/partials/admin_header.php'; ?>

        <main class="flex-1 overflow-y-auto bg-slate-50 p-4 sm:p-6 lg:p-8">
            <div class="max-w-7xl mx-auto">

                <?php if (!empty($errorMessage)): ?>
                    <div class="p-4 mb-6 rounded-lg text-sm shadow-sm flex items-center bg-red-50 text-red-700 border border-red-200">
                        <svg class="w-5 h-5 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($successMessage)): ?>
                    <div class="p-4 mb-6 rounded-lg text-sm shadow-sm flex items-center bg-green-50 text-green-700 border border-green-200">
                        <svg class="w-5 h-5 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        <?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                <?php endif; ?>

                <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row justify-between items-start sm:items-center space-y-4 sm:space-y-0 bg-slate-50/50">
                        <div>
                            <h2 class="text-xl font-bold text-slate-800">Daftar Acara</h2>
                            <p class="text-sm text-slate-500 mt-1">Kelola data kegiatan dan parameter harga acara</p>
                        </div>
                        <button type="button" onclick="openModal('create')" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2.5 rounded-lg font-semibold transition-colors shadow-sm flex items-center w-full sm:w-auto justify-center">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                            Tambah Acara
                        </button>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-white text-slate-500 border-b border-slate-200 text-sm uppercase tracking-wider">
                                    <th class="p-4 font-semibold whitespace-nowrap w-40">Kode / Waktu</th>
                                    <th class="p-4 font-semibold">Nama Acara</th>
                                    <th class="p-4 font-semibold whitespace-nowrap">Harga & Fee</th>
                                    <th class="p-4 font-semibold text-center whitespace-nowrap">Status</th>
                                    <th class="p-4 font-semibold text-right whitespace-nowrap">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-sm">
                                <?php if (empty($daftarAcara)): ?>
                                    <tr><td colspan="5" class="p-12 text-center text-slate-500 font-medium">Tidak ada data acara.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($daftarAcara as $acara): ?>
                                        <tr class="hover:bg-slate-50/80 transition-colors">
                                            <td class="p-4 align-top whitespace-nowrap">
                                                <div class="flex items-center text-slate-800 bg-slate-100 px-2.5 py-1 rounded w-max text-xs font-extrabold border border-slate-200 mb-1.5">
                                                    <?= htmlspecialchars($acara['kode_acara'], ENT_QUOTES, 'UTF-8'); ?>
                                                </div>
                                                <p class="text-[11px] text-slate-500 font-bold mb-0.5">
                                                    <svg class="w-3 h-3 inline-block mr-0.5 -mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                                    <?= date('d M Y', strtotime($acara['tanggal_acara'])); ?>
                                                </p>
                                                <?php if(!empty($acara['jam_mulai'])): ?>
                                                    <p class="text-[11px] text-indigo-500 font-bold">
                                                        <svg class="w-3 h-3 inline-block mr-0.5 -mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                                        <?= date('H:i', strtotime($acara['jam_mulai'])); ?> 
                                                        <?= !empty($acara['jam_selesai']) ? '- ' . date('H:i', strtotime($acara['jam_selesai'])) : 'WIB'; ?>
                                                    </p>
                                                <?php endif; ?>
                                            </td>

                                            <td class="p-4 align-top">
                                                <p class="text-slate-900 font-bold leading-snug"><?= htmlspecialchars($acara['nama_acara'], ENT_QUOTES, 'UTF-8'); ?></p>
                                            </td>

                                            <td class="p-4 align-top whitespace-nowrap">
                                                <p class="text-xs font-bold text-slate-800">Rp <?= number_format($acara['harga'], 0, ',', '.'); ?></p>
                                                <p class="text-[11px] text-slate-500 mt-0.5">Fee: Rp <?= number_format($acara['fee_afiliator'], 0, ',', '.'); ?></p>
                                                <?php if (!empty($acara['rekening'])): ?>
                                                    <p class="text-[10px] text-slate-500 mt-1 border-t border-slate-100 pt-1 font-semibold max-w-[200px] truncate" title="<?= htmlspecialchars($acara['rekening'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        Rek: <?= htmlspecialchars(str_replace(["\r\n", "\n", "\r"], " | ", $acara['rekening']), ENT_QUOTES, 'UTF-8'); ?>
                                                    </p>
                                                <?php endif; ?>
                                            </td>

                                            <td class="p-4 align-top text-center">
                                                <?php if ($acara['status_aktif'] === 'aktif'): ?>
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded bg-green-50 text-green-700 text-xs font-bold border border-green-200">
                                                        Aktif
                                                    </span>
                                                <?php else: ?>
                                                    <span class="inline-flex items-center px-2.5 py-1 rounded bg-slate-100 text-slate-600 text-xs font-bold border border-slate-200">
                                                        Tidak Aktif
                                                    </span>
                                                <?php endif; ?>
                                            </td>

                                            <td class="p-4 align-top text-right whitespace-nowrap">
                                                <div class="flex justify-end space-x-2">
                                                    <button type="button" onclick='openModal("update", <?= json_encode($acara, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>)' class="text-amber-600 hover:text-amber-800 bg-amber-50 px-3 py-1.5 rounded-md transition font-medium border border-amber-200/50 text-xs">
                                                        Edit
                                                    </button>
                                                    <form action="acara_admin.php" method="POST" onsubmit="return confirm('Hapus acara ini secara permanen dari tampilan?');" class="inline">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?= (int)$acara['id']; ?>">
                                                        <button type="submit" class="text-red-600 hover:text-red-800 bg-red-50 px-3 py-1.5 rounded-md transition font-medium border border-red-200/50 text-xs">
                                                            Hapus
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <div id="acaraModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm hidden items-center justify-center z-50 px-4 transition-opacity overflow-y-auto pt-10 pb-10">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl mx-auto flex flex-col my-auto relative">
            <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50 rounded-t-2xl sticky top-0 z-10">
                <h3 id="modalTitle" class="text-xl font-bold text-slate-800">Tambah Acara</h3>
                <button type="button" onclick="closeModal()" class="text-slate-400 hover:text-red-500 text-2xl leading-none focus:outline-none">&times;</button>
            </div>

            <div class="p-6">
                <form id="acaraForm" action="acara_admin.php" method="POST" class="space-y-5">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="action" id="formAction" value="create">
                    <input type="hidden" name="id" id="acaraId" value="">

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <label for="kode_acara" class="block text-sm font-semibold text-slate-700 mb-1.5">Kode Acara <span class="text-red-500">*</span></label>
                            <input type="text" name="kode_acara" id="kode_acara" required placeholder="WIK-2026-01" class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all uppercase">
                        </div>
                        <div>
                            <label for="tanggal_acara" class="block text-sm font-semibold text-slate-700 mb-1.5">Tanggal Pelaksanaan <span class="text-red-500">*</span></label>
                            <input type="date" name="tanggal_acara" id="tanggal_acara" required class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all text-slate-600">
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <label for="jam_mulai" class="block text-sm font-semibold text-slate-700 mb-1.5">Jam Mulai <span class="text-xs text-slate-400 font-normal ml-1">(Opsional)</span></label>
                            <input type="time" name="jam_mulai" id="jam_mulai" class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all text-slate-600">
                        </div>
                        <div>
                            <label for="jam_selesai" class="block text-sm font-semibold text-slate-700 mb-1.5">Jam Selesai <span class="text-xs text-slate-400 font-normal ml-1">(Opsional)</span></label>
                            <input type="time" name="jam_selesai" id="jam_selesai" class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all text-slate-600">
                        </div>
                    </div>

                    <div>
                        <label for="nama_acara" class="block text-sm font-semibold text-slate-700 mb-1.5">Nama / Tema Acara <span class="text-red-500">*</span></label>
                        <input type="text" name="nama_acara" id="nama_acara" required placeholder="Workshop Informatika Dasar..." class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <label for="harga" class="block text-sm font-semibold text-slate-700 mb-1.5">Harga Tiket (Rp) <span class="text-red-500">*</span></label>
                            <input type="number" name="harga" id="harga" required min="0" placeholder="150000" class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                        </div>
                        <div>
                            <label for="fee_afiliator" class="block text-sm font-semibold text-slate-700 mb-1.5">Fee Afiliator (Rp) <span class="text-red-500">*</span></label>
                            <input type="number" name="fee_afiliator" id="fee_afiliator" required min="0" placeholder="25000" class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                        </div>
                    </div>

                    <div>
                        <label for="rekening" class="block text-sm font-semibold text-slate-700 mb-1.5">Informasi Rekening Pembayaran <span class="text-red-500">*</span></label>
                        <textarea name="rekening" id="rekening" required rows="3" placeholder="Contoh:&#10;Bank Mandiri&#10;No. Rek: 163-00-0123456-7&#10;a.n. HPII Provinsi Banten" class="w-full px-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none transition-all text-sm"></textarea>
                    </div>

                    <div>
                        <label for="status_aktif" class="block text-sm font-semibold text-slate-700 mb-1.5">Status Pendaftaran <span class="text-red-500">*</span></label>
                        <select name="status_aktif" id="status_aktif" class="w-full px-4 py-2.5 border border-slate-300 rounded-lg bg-white focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                            <option value="aktif">Aktif (Buka)</option>
                            <option value="tidak_aktif">Tidak Aktif (Tutup)</option>
                        </select>
                    </div>

                    <div class="pt-5 mt-4 border-t border-slate-100 flex justify-end space-x-3">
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
        const modal = document.getElementById('acaraModal');
        const form = document.getElementById('acaraForm');

        function toggleSidebar() {
            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        }

        function openModal(action, dataAcara = null) {
            modal.classList.replace('hidden', 'flex');
            document.getElementById('formAction').value = action;
            
            if (action === 'update' && dataAcara) {
                document.getElementById('modalTitle').innerText = 'Edit Data Acara';
                document.getElementById('acaraId').value = dataAcara.id;
                document.getElementById('kode_acara').value = dataAcara.kode_acara;
                document.getElementById('nama_acara').value = dataAcara.nama_acara;
                document.getElementById('tanggal_acara').value = dataAcara.tanggal_acara;
                
                // Set Jam
                document.getElementById('jam_mulai').value = dataAcara.jam_mulai ? dataAcara.jam_mulai.substring(0, 5) : '';
                document.getElementById('jam_selesai').value = dataAcara.jam_selesai ? dataAcara.jam_selesai.substring(0, 5) : '';
                
                document.getElementById('harga').value = dataAcara.harga;
                document.getElementById('fee_afiliator').value = dataAcara.fee_afiliator;
                document.getElementById('rekening').value = dataAcara.rekening || '';
                
                const statusVal = dataAcara.status_aktif === 'aktif' ? 'aktif' : 'tidak_aktif';
                document.getElementById('status_aktif').value = statusVal;
            } else {
                document.getElementById('modalTitle').innerText = 'Tambah Acara Baru';
                form.reset();
                document.getElementById('acaraId').value = '';
                document.getElementById('rekening').value = '';
                document.getElementById('status_aktif').value = 'aktif';
            }
        }

        function closeModal() {
            modal.classList.replace('flex', 'hidden');
        }
    </script>
</body>
</html>