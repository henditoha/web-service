<?php
require_once APP_ROOT . '/config.php';
Session::start();

// Generate Token CSRF
Csrf::token();

// Tangkap referensi produk dari URL
$produkRef = htmlspecialchars($_GET['ref'] ?? 'Umum', ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request Demo - HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
</head>
<body class="bg-slate-50 min-h-screen p-4 md:p-12 relative">

    <div id="loadingOverlay" class="fixed inset-0 z-[999] hidden bg-slate-900/80 backdrop-blur-sm flex-col items-center justify-center">
        <svg class="animate-spin h-14 w-14 text-blue-500 mb-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <h2 class="text-2xl font-extrabold text-white mb-2">Mohon Menunggu</h2>
        <p class="text-blue-200 text-sm font-medium tracking-wide">Kami sedang memproses permintaan Anda...</p>
    </div>

    <div class="max-w-xl mx-auto">
        <div class="bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="p-8 bg-blue-600 text-white relative overflow-hidden">
                <div class="absolute top-0 right-0 w-32 h-32 bg-white opacity-10 rounded-full -mr-10 -mt-10"></div>
                <h1 class="text-2xl font-extrabold mb-1 relative z-10">Request Demo</h1>
                <p class="text-blue-100 text-sm relative z-10">Produk Minat: <span class="font-bold border-b border-blue-200 pb-0.5"><?= $produkRef ?></span></p>
            </div>

            <form id="formRequestDemo" action="demo_action.php" method="POST" class="p-8 space-y-5">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="produk_minat" value="<?= $produkRef ?>">

                <div>
                    <label for="nama" class="block text-sm font-bold text-slate-700 mb-1.5">Nama Lengkap <span class="text-red-500">*</span></label>
                    <input type="text" id="nama" name="nama" required class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                </div>

                <div>
                    <label for="institusi" class="block text-sm font-bold text-slate-700 mb-1.5">Institusi / Rumah Sakit / Puskesmas <span class="text-red-500">*</span></label>
                    <input type="text" id="institusi" name="institusi" required class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                </div>

                <div>
                    <label for="peran" class="block text-sm font-bold text-slate-700 mb-1.5">Peran Anda <span class="text-red-500">*</span></label>
                    <select name="peran" id="peran" onchange="toggleLainnya(this)" class="w-full px-4 py-3 rounded-xl border border-slate-200 bg-white outline-none focus:ring-2 focus:ring-blue-500 transition-all cursor-pointer" required>
                        <option value="">-- Pilih Jabatan --</option>
                        <option value="Staff Keperawatan">Staff Keperawatan</option>
                        <option value="Koordinator Keperawatan">Koordinator Keperawatan</option>
                        <option value="Manajer Keperawatan">Manajer Keperawatan</option>
                        <option value="Direktur Keperawatan">Direktur Keperawatan</option>
                        <option value="Staff IT">Staff IT</option>
                        <option value="Koordinator IT">Koordinator IT</option>
                        <option value="Manajer IT">Manajer IT</option>
                        <option value="Direktur IT">Direktur IT</option>
                        <option value="Lainnya">Lainnya (Sebutkan...)</option>
                    </select>
                </div>

                <div id="div_lainnya" class="hidden">
                    <label for="peran_lainnya" class="sr-only">Sebutkan peran spesifik Anda</label>
                    <input type="text" name="peran_lainnya" id="peran_lainnya" placeholder="Sebutkan peran spesifik Anda..." class="w-full px-4 py-3 rounded-xl border border-blue-200 bg-blue-50 outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <label for="email" class="block text-sm font-bold text-slate-700 mb-1.5">Email Aktif <span class="text-red-500">*</span></label>
                        <input type="email" id="email" name="email" required class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                    </div>
                    <div>
                        <label for="no_hp" class="block text-sm font-bold text-slate-700 mb-1.5">No HP / WA <span class="text-red-500">*</span></label>
                        <input type="text" id="no_hp" name="no_hp" required placeholder="08..." class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-500 outline-none transition-all">
                    </div>
                </div>

                <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-4 rounded-xl shadow-lg shadow-blue-500/30 transition-all transform hover:-translate-y-1 flex justify-center items-center mt-6">
                    Dapatkan Link Demo &rarr;
                </button>
            </form>
        </div>
    </div>

    <script>
        // Fungsi untuk menampilkan input tambahan jika peran = 'Lainnya'
        function toggleLainnya(select) {
            const div = document.getElementById('div_lainnya');
            const input = document.getElementById('peran_lainnya');
            if(select.value === 'Lainnya') {
                div.classList.remove('hidden');
                input.required = true;
            } else {
                div.classList.add('hidden');
                input.required = false;
                input.value = '';
            }
        }

        // Event Listener untuk memunculkan loading screen saat form disubmit
        document.getElementById('formRequestDemo').addEventListener('submit', function() {
            const overlay = document.getElementById('loadingOverlay');
            overlay.classList.remove('hidden');
            overlay.classList.add('flex');
        });
    </script>
</body>
</html>
