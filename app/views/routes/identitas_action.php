<?php
// identitas_action.php

require_once APP_ROOT . '/config.php';
Session::start();

// DEFINISI KONSTANTA UNTUK REDIRECT (Solusi php:S1192)
define('REDIRECT_IDENTITAS', 'Location: identitas_admin.php');

// Proteksi Akses
Session::requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validasi CSRF Token
    if (!Csrf::validateRequest()) {
        $_SESSION['flash_message'] = "Validasi keamanan gagal. Permintaan ditolak.";
        $_SESSION['flash_type'] = "error";
        header(REDIRECT_IDENTITAS);
        exit();
    }

    $pdo = getDbConnection();
    
    // Sanitasi Input
    $title = trim($_POST['title'] ?? '');
    $paragraph_1 = trim($_POST['paragraph_1'] ?? '');
    $paragraph_2 = trim($_POST['paragraph_2'] ?? '');
    $identityRepository = new PublicSiteRepository($pdo);
    $existingIdentity = $identityRepository->findIdentity();
    $previousImagePath = is_array($existingIdentity) && is_string($existingIdentity['image_path'] ?? null)
        ? $existingIdentity['image_path']
        : null;
    $imagePath = $previousImagePath;
    $newImageAbsolutePath = null;

    if (empty($title) || empty($paragraph_1)) {
        $_SESSION['flash_message'] = "Judul dan Paragraf 1 wajib diisi.";
        $_SESSION['flash_type'] = "error";
        header(REDIRECT_IDENTITAS);
        exit();
    }

    // Penanganan Upload Gambar
    if (isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $upload = Upload::save($_FILES['image'], APP_ROOT . '/uploads', ['jpg', 'jpeg', 'png', 'webp']);
        if (!$upload['ok']) {
            $_SESSION['flash_message'] = $upload['error'];
            $_SESSION['flash_type'] = "error";
            header(REDIRECT_IDENTITAS);
            exit();
        }

        $imagePath = 'uploads/' . basename($upload['path']);
        $newImageAbsolutePath = $upload['path'];
    }

    // Update atau Insert ke database
    try {
        $identityRepository->saveIdentity($title, $paragraph_1, $paragraph_2, $imagePath);
        if ($newImageAbsolutePath !== null && $previousImagePath) {
            Upload::deleteStored($previousImagePath, APP_ROOT . '/uploads');
        }
        $_SESSION['flash_message'] = "Data Profil 'Tentang Kami' berhasil diperbarui.";
        $_SESSION['flash_type'] = "success";
    } catch (PDOException $e) {
        if ($newImageAbsolutePath !== null && is_file($newImageAbsolutePath)) {
            unlink($newImageAbsolutePath);
        }
        error_log("Error Update Identitas: " . $e->getMessage());
        $_SESSION['flash_message'] = "Terjadi kesalahan pada sistem database.";
        $_SESSION['flash_type'] = "error";
    }

    header(REDIRECT_IDENTITAS);
    exit();
}
