<?php
// user_action.php

require_once APP_ROOT . '/config.php';
Session::start();

// DEFINISI KONSTANTA (Solusi php:S1192 - Menghindari Duplikasi Literal)
define('REDIRECT_USERS', 'Location: users.php');

// Proteksi akses
Session::requireRole(['admin']);

/**
 * Inisialisasi sesi pesan kilat (flash message)
 */
function setFlashMessage(string $message, string $type = 'success'): void {
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postToken = $_POST['csrf_token'] ?? '';
    
    // Validasi CSRF Token (SonarQube Security Requirement)
    if (!Csrf::validate($postToken)) {
        setFlashMessage('Validasi keamanan gagal. Permintaan ditolak.', 'error');
        header(REDIRECT_USERS);
        exit();
    }

    $action = $_POST['action'] ?? '';
    $pdo = getDbConnection();
    $users = new UserRepository($pdo);

    try {
        if ($action === 'create') {
            $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
            $fullName = is_string($_POST['full_name'] ?? null) ? trim($_POST['full_name']) : '';
            $role = is_string($_POST['role'] ?? null) ? $_POST['role'] : 'staff';
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

            if (empty($username) || empty($fullName) || empty($password)) {
                setFlashMessage('Semua kolom wajib diisi untuk membuat pengguna baru.', 'error');
            } elseif (!Validator::strongPassword($password)) {
                setFlashMessage('Password harus minimal 8 karakter dan memuat huruf besar, huruf kecil, serta simbol.', 'error');
            } elseif (!in_array($role, ['admin', 'staff'], true)) {
                setFlashMessage('Peranan pengguna tidak valid.', 'error');
            } else {
                $users->create($username, $fullName, $role, $password);
                setFlashMessage('Pengguna berhasil ditambahkan.');
            }

        } elseif ($action === 'update') {
            $id = Validator::integer($_POST['id'] ?? null, 1);
            $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
            $fullName = is_string($_POST['full_name'] ?? null) ? trim($_POST['full_name']) : '';
            $role = is_string($_POST['role'] ?? null) ? $_POST['role'] : 'staff';
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

            if ($id !== null && !empty($username) && !empty($fullName) && in_array($role, ['admin', 'staff'], true)
                && ($password === '' || Validator::strongPassword($password))
            ) {
                $users->update($id, $username, $fullName, $role, $password);
                setFlashMessage('Data pengguna berhasil diperbarui.');
            } elseif ($password !== '' && !Validator::strongPassword($password)) {
                setFlashMessage('Password harus minimal 8 karakter dan memuat huruf besar, huruf kecil, serta simbol.', 'error');
            } else {
                setFlashMessage('Data tidak valid untuk pembaruan.', 'error');
            }

        } elseif ($action === 'delete') {
            $id = Validator::integer($_POST['id'] ?? null, 1);
            if ($id !== null) {
                $users->softDelete($id);
                setFlashMessage('Pengguna berhasil dihapus secara aman.');
            } else {
                setFlashMessage('ID Pengguna tidak valid.', 'error');
            }
        }
    } catch (PDOException $e) {
        // Log error di sistem (Log level: Error)
        error_log("Database Error CRUD Pengguna: " . $e->getMessage());
        setFlashMessage('Terjadi kesalahan pada sistem database.', 'error');
    }

    header(REDIRECT_USERS);
    exit();
} else {
    header(REDIRECT_USERS);
    exit();
}
