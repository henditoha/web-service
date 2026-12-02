<?php
// content_action.php

require_once APP_ROOT . '/config.php';
Session::start();

// Definisi Konstanta untuk Redirect (Sesuai aturan php:S1192)
define('REDIRECT_CONTENTS', 'Location: contents.php');

// Proteksi akses
Session::requireRole(['admin']);

function setFlashMessage(string $message, string $type = 'success'): void {
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;
}

/**
 * Fungsi Keamanan untuk Mengelola Upload Gambar (SonarQube Compliant)
 * Menggunakan InvalidArgumentException untuk memenuhi php:S112
 */
function handleImageUpload(array $file): ?string {
    if (!isset($file['error']) || is_array($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        throw new RuntimeException('File gagal diunggah.');
    }

    $result = Upload::save($file, APP_ROOT . '/uploads', ['jpg', 'jpeg', 'png', 'webp']);
    if (!$result['ok']) {
        throw new RuntimeException($result['error']);
    }

    return 'uploads/' . basename($result['path']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_token = $_POST['csrf_token'] ?? '';
    
    // Validasi CSRF Token
    if (!Csrf::validate($post_token)) {
        setFlashMessage('Validasi keamanan gagal. Permintaan ditolak.', 'error');
        header(REDIRECT_CONTENTS);
        exit();
    }

    $action = $_POST['action'] ?? '';
    $pdo = getDbConnection();
    $contentsRepository = new ContentRepository($pdo);
    $uploadedImageAbsolutePath = null;

    try {
        if ($action === 'create') {
            $title = trim($_POST['title'] ?? '');
            $body = trim($_POST['body'] ?? '');
            
            $link_download = trim($_POST['link_download'] ?? '');
            if ($link_download !== '' && Validator::productLink($link_download) === null) {
                setFlashMessage('Tautan unduhan harus berupa URL HTTP/HTTPS atau tautan internal yang valid.', 'error');
                header("Location: contents.php?view=form");
                exit();
            }
            
            if (empty($title) || empty($body)) {
                setFlashMessage('Judul dan isi konten wajib diisi.', 'error');
            } else {
                $imagePath = null;
                try {
                    if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
                        $imagePath = handleImageUpload($_FILES['image']);
                        $uploadedImageAbsolutePath = $imagePath !== null ? APP_ROOT . '/' . $imagePath : null;
                    }
                } catch (Exception $e) {
                    setFlashMessage($e->getMessage(), 'error');
                    header("Location: contents.php?view=form");
                    exit();
                }

                $contentsRepository->create(
                    $title,
                    $body,
                    $imagePath,
                    $link_download,
                    isset($_POST['is_premium'])
                );
                setFlashMessage('Konten berhasil dipublikasikan.');
            }

        } elseif ($action === 'update') {
            $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
            $title = trim($_POST['title'] ?? '');
            $body = trim($_POST['body'] ?? '');
            
            $link_download = trim($_POST['link_download'] ?? '');
            if ($link_download !== '' && Validator::productLink($link_download) === null) {
                setFlashMessage('Tautan unduhan harus berupa URL HTTP/HTTPS atau tautan internal yang valid.', 'error');
                header("Location: contents.php?view=form&id=" . (int)$id);
                exit();
            }

            if ($id && !empty($title) && !empty($body)) {
                $oldData = $contentsRepository->findActiveById((int)$id);
                if ($oldData === null) {
                    setFlashMessage('Konten tidak ditemukan.', 'error');
                    header(REDIRECT_CONTENTS);
                    exit();
                }

                $imagePath = $oldData['image_path'];

                try {
                    if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
                        $newImagePath = handleImageUpload($_FILES['image']);
                        if ($newImagePath) {
                            $uploadedImageAbsolutePath = APP_ROOT . '/' . $newImagePath;
                            $imagePath = $newImagePath;
                        }
                    }
                } catch (Exception $e) {
                    setFlashMessage($e->getMessage(), 'error');
                    header("Location: contents.php?view=form&id=" . $id);
                    exit();
                }

                $contentsRepository->update(
                    (int)$id,
                    $title,
                    $body,
                    $imagePath,
                    $link_download,
                    isset($_POST['is_premium'])
                );

                if ($uploadedImageAbsolutePath !== null && !empty($oldData['image_path'])) {
                    Upload::deleteStored($oldData['image_path'], APP_ROOT . '/uploads');
                }
                
                setFlashMessage('Data konten berhasil diperbarui.');
            } else {
                setFlashMessage('Data tidak valid untuk pembaruan.', 'error');
            }

        } elseif ($action === 'delete') {
            $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
            if ($id) {
                $contentsRepository->softDelete((int)$id);
                setFlashMessage('Konten berhasil dihapus secara aman.');
            } else {
                setFlashMessage('ID Konten tidak valid.', 'error');
            }
        }
    } catch (PDOException $e) {
        if (isset($uploadedImageAbsolutePath) && $uploadedImageAbsolutePath !== null && is_file($uploadedImageAbsolutePath)) {
            unlink($uploadedImageAbsolutePath);
        }
        error_log("Kesalahan Database: " . $e->getMessage());
        setFlashMessage('Terjadi kesalahan pada sistem database.', 'error');
    }

    header(REDIRECT_CONTENTS);
    exit();
} else {
    header(REDIRECT_CONTENTS);
    exit();
}
