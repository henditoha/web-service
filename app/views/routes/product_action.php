<?php
// product_action.php

require_once APP_ROOT . '/config.php';
Session::start();

// DEFINISI KONSTANTA (Solusi php:S1192)
define('REDIRECT_PRODUCT', 'Location: product_admin.php');

// Proteksi Akses
Session::requireRole(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validasi Keamanan CSRF
    if (!Csrf::validateRequest()) {
        $_SESSION['flash_message'] = "Validasi keamanan gagal. Permintaan ditolak.";
        $_SESSION['flash_type'] = "error";
        header(REDIRECT_PRODUCT);
        exit();
    }

    $products = new ProductRepository(getDbConnection());
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

    try {
        if ($action === 'create' || $action === 'update') {
            $title = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
            $description = is_string($_POST['description'] ?? null) ? trim($_POST['description']) : '';
            $color = is_string($_POST['color_theme'] ?? null) ? $_POST['color_theme'] : '';
            $icon = is_string($_POST['icon_svg'] ?? null) ? trim($_POST['icon_svg']) : '';
            $rawLink = is_string($_POST['product_link'] ?? null) ? $_POST['product_link'] : '#';
            $link = Validator::productLink($rawLink);
            $valid = Validator::requiredText($title, 150)
                && Validator::requiredText($description, 2000)
                && in_array($color, ['blue', 'teal', 'indigo', 'amber', 'red', 'emerald'], true)
                && Validator::requiredText($icon, 1000)
                && $link !== null;

            if (!$valid) {
                $_SESSION['flash_message'] = "Data produk tidak valid atau ada kolom wajib yang kosong.";
                $_SESSION['flash_type'] = "error";
            } elseif ($action === 'create') {
                $products->create([
                    'title' => $title,
                    'description' => $description,
                    'color_theme' => $color,
                    'icon_svg' => $icon,
                    'product_link' => $link,
                ]);
                
                $_SESSION['flash_message'] = "Produk berhasil ditambahkan.";
                $_SESSION['flash_type'] = "success";
            } else {
                $id = Validator::integer($_POST['id'] ?? null, 1);
                if ($id === null) {
                    $_SESSION['flash_message'] = "ID produk tidak valid.";
                    $_SESSION['flash_type'] = "error";
                } else {
                    $products->update($id, [
                        'title' => $title,
                        'description' => $description,
                        'color_theme' => $color,
                        'icon_svg' => $icon,
                        'product_link' => $link,
                    ]);
                    $_SESSION['flash_message'] = "Produk berhasil diperbarui.";
                    $_SESSION['flash_type'] = "success";
                }
            }
        } elseif ($action === 'delete') {
            $id = Validator::integer($_POST['id'] ?? null, 1);
            if ($id === null) {
                $_SESSION['flash_message'] = "ID produk tidak valid.";
                $_SESSION['flash_type'] = "error";
            } else {
                $products->softDelete($id);
                $_SESSION['flash_message'] = "Produk berhasil dihapus (Soft Delete).";
                $_SESSION['flash_type'] = "success";
            }
        } else {
            $_SESSION['flash_message'] = "Aksi produk tidak valid.";
            $_SESSION['flash_type'] = "error";
        }
    } catch (PDOException $e) {
        error_log("Error Manajemen Produk: " . $e->getMessage());
        $_SESSION['flash_message'] = "Gagal menyimpan data ke sistem.";
        $_SESSION['flash_type'] = "error";
    }

    header(REDIRECT_PRODUCT);
    exit();
} else {
    header(REDIRECT_PRODUCT);
    exit();
}
