<?php
// login.php

require_once APP_ROOT . '/config.php';
Session::start();

// DEFINISI KONSTANTA (Solusi php:S1192 - Menghindari Duplikasi Literal)
define('REDIRECT_DASHBOARD', 'Location: dashboard.php');

// Jika sudah login, langsung arahkan ke dashboard
if (Session::has('user_id')) {
    header(REDIRECT_DASHBOARD);
    exit();
}

// Generate CSRF Token
Csrf::token();

$error_message = '';

// Proses Form Login
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_token = $_POST['csrf_token'] ?? '';
    
    // Validasi CSRF Token
    if (!Csrf::validate($post_token)) {
        $error_message = 'Validasi keamanan gagal. Silakan muat ulang halaman.';
    } else {
        // Sanitasi dasar untuk username
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($username) || empty($password)) {
            $error_message = 'Username dan password wajib diisi.';
        } elseif (LoginRateLimiter::isBlocked('admin', $username)) {
            $error_message = 'Terlalu banyak percobaan masuk. Silakan tunggu 15 menit.';
        } else {
            $pdo = getDbConnection();
            
            $auth = new AuthService(new UserRepository($pdo));
            $user = $auth->authenticate($username, $password);

            // Verifikasi Password
            if ($user) {
                LoginRateLimiter::clear('admin', $username);
                // Cegah serangan Session Fixation
                Session::regenerate();
                
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['role'] = $user['role'];
                
                if ($user['role'] === 'staff') {
                    header("Location: dashboard_staff.php");
                } else {
                    header(REDIRECT_DASHBOARD);
                }
                exit();
            } else {
                LoginRateLimiter::recordFailure('admin', $username);
                // Pesan generik agar attacker tidak tahu username mana yang valid
                $error_message = 'Kredensial yang Anda masukkan tidak valid.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Portal - HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-slate-50 flex items-center justify-center min-h-screen p-4">
    
    <a href="index.php" class="absolute top-6 left-6 text-sm font-semibold text-slate-500 hover:text-blue-600 transition-colors flex items-center bg-white px-4 py-2 rounded-full shadow-sm border border-slate-200">
        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
        </svg>
        Beranda
    </a>

    <div class="bg-white p-8 sm:p-10 rounded-2xl shadow-xl max-w-md w-full border border-slate-100">
        <div class="text-center mb-8">
            <div class="w-20 h-20 bg-blue-600 rounded-2xl flex items-center justify-center text-white font-bold text-3xl mx-auto mb-5 shadow-lg overflow-hidden">
                <?php if (file_exists('assets/logo-hpii.png')) : ?>
                    <img src="assets/logo-hpii.png" alt="Logo HPII Banten" class="w-full h-full object-contain">
                <?php else : ?>
                    H
                <?php endif; ?>
            </div>
            
            <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Portal HPII Banten</h1>
            <p class="text-slate-500 mt-2 text-sm">Silakan masuk menggunakan kredensial Anda</p>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="bg-red-50 text-red-600 p-3 rounded-lg mb-6 text-sm border border-red-200 flex items-start">
                <svg class="w-5 h-5 mr-2 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                <span><?= htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST" class="space-y-6">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
            
            <div>
                <label for="username" class="block text-sm font-semibold text-slate-700 mb-1.5">Username</label>
                <input type="text" id="username" name="username" required autocomplete="username"
                    class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg focus:bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all"
                    placeholder="Masukkan username Anda">
            </div>

            <div>
                <label for="password" class="block text-sm font-semibold text-slate-700 mb-1.5">Password</label>
                <div class="relative">
                    <input type="password" id="password" name="password" required autocomplete="current-password"
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg focus:bg-white focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all pr-12"
                        placeholder="••••••••">
                    
                    <button type="button" id="togglePassword" class="absolute inset-y-0 right-0 px-3 flex items-center text-slate-400 hover:text-blue-600 transition-colors focus:outline-none" aria-label="Tampilkan atau sembunyikan password">
                        <svg id="eyeIcon" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        </svg>
                        <svg id="eyeSlashIcon" class="h-5 w-5 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                        </svg>
                    </button>
                </div>
            </div>

            <button type="submit"
                class="w-full bg-blue-600 text-white font-bold text-sm tracking-wide py-3 rounded-lg hover:bg-blue-700 focus:ring-4 focus:ring-blue-200 transition-all shadow-md mt-4">
                Masuk ke Sistem
            </button>
        </form>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const togglePasswordBtn = document.getElementById('togglePassword');
            const passwordInput = document.getElementById('password');
            const eyeIcon = document.getElementById('eyeIcon');
            const eyeSlashIcon = document.getElementById('eyeSlashIcon');

            if (togglePasswordBtn && passwordInput) {
                togglePasswordBtn.addEventListener('click', function() {
                    const isPassword = passwordInput.getAttribute('type') === 'password';
                    passwordInput.setAttribute('type', isPassword ? 'text' : 'password');
                    
                    if (isPassword) {
                        eyeIcon.classList.add('hidden');
                        eyeSlashIcon.classList.remove('hidden');
                    } else {
                        eyeIcon.classList.remove('hidden');
                        eyeSlashIcon.classList.add('hidden');
                    }
                });
            }
        });
    </script>
</body>
</html>
