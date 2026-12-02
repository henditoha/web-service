<?php

declare(strict_types=1);

final class Upload
{
    private const MAX_SIZE = 2097152;

    public static function save(
        array $file,
        string $targetDirectory,
        array $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        int $maxSize = self::MAX_SIZE
    ): array
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if (!is_int($error) || $error !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'File gagal diunggah.'];
        }

        $size = filter_var($file['size'] ?? null, FILTER_VALIDATE_INT);
        if ($maxSize <= 0 || $size === false || $size <= 0 || $size > $maxSize) {
            return ['ok' => false, 'error' => 'Ukuran file tidak valid atau melewati batas unggahan.'];
        }

        if (!is_string($file['name'] ?? null) || !is_string($file['tmp_name'] ?? null)) {
            return ['ok' => false, 'error' => 'Data file unggahan tidak valid.'];
        }

        $originalName = $file['name'];
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($extension, $allowedExtensions, true)) {
            return ['ok' => false, 'error' => 'Format file tidak valid.'];
        }

        $mimeMap = [
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'webp' => ['image/webp'],
            'pdf' => ['application/pdf'],
        ];
        $detectedMime = self::detectMime($file['tmp_name']);
        if (!in_array($detectedMime, $mimeMap[$extension] ?? [], true)) {
            return ['ok' => false, 'error' => 'Isi file tidak sesuai dengan ekstensi.'];
        }

        if (!is_dir($targetDirectory) && !mkdir($targetDirectory, 0755, true) && !is_dir($targetDirectory)) {
            return ['ok' => false, 'error' => 'Folder upload tidak dapat dibuat.'];
        }

        $fileName = 'upload_' . bin2hex(random_bytes(16)) . '_' . time() . '.' . $extension;
        $targetPath = rtrim($targetDirectory, '/\\') . DIRECTORY_SEPARATOR . $fileName;

        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
            return ['ok' => false, 'error' => 'File gagal disimpan.'];
        }

        return ['ok' => true, 'path' => $targetPath];
    }

    public static function deleteStored(string $relativePath, string $uploadsRoot): bool
    {
        if (!str_starts_with($relativePath, 'uploads/')) {
            return false;
        }

        $root = realpath($uploadsRoot);
        $path = realpath(dirname($uploadsRoot) . DIRECTORY_SEPARATOR . $relativePath);
        if ($root === false || $path === false
            || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)
            || !is_file($path)
        ) {
            return false;
        }

        return unlink($path);
    }

    private static function detectMime(string $filePath): ?string
    {
        if ($filePath === '' || !is_file($filePath)) {
            return null;
        }

        $info = finfo_open(FILEINFO_MIME_TYPE);
        if ($info === false) {
            return null;
        }

        $mime = finfo_file($info, $filePath);
        finfo_close($info);

        return is_string($mime) ? $mime : null;
    }
}
