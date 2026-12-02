<?php

declare(strict_types=1);

final class MembershipFiles
{
    public static function saveProof(array $file): string
    {
        return self::save($file, ['jpg', 'jpeg', 'png', 'pdf'], 10 * 1024 * 1024, [
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'pdf' => ['application/pdf'],
        ], APP_ROOT . '/storage/membership/proofs', 'proof');
    }

    public static function saveApplication(array $file): array
    {
        $allowed = [
            'apk' => ['application/vnd.android.package-archive', 'application/zip', 'application/java-archive'],
            'zip' => ['application/zip', 'application/x-zip', 'application/x-zip-compressed'],
            'exe' => ['application/vnd.microsoft.portable-executable', 'application/x-msdownload'],
            'msi' => ['application/x-ole-storage', 'application/x-msi'],
        ];
        $extension = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!isset($allowed[$extension])) {
            throw new RuntimeException('Format aplikasi harus APK, ZIP, EXE, atau MSI.');
        }

        $path = self::save(
            $file,
            array_keys($allowed),
            35 * 1024 * 1024,
            $allowed,
            APP_ROOT . '/storage/membership/app',
            'application'
        );

        return ['path' => $path, 'name' => basename((string)$file['name'])];
    }

    public static function absolutePath(string $relativePath): ?string
    {
        if (!str_starts_with($relativePath, 'storage/membership/')) {
            return null;
        }

        $root = realpath(APP_ROOT . '/storage/membership');
        $path = realpath(APP_ROOT . '/' . $relativePath);
        if ($root === false || $path === false
            || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)
            || !is_file($path)
        ) {
            return null;
        }

        return $path;
    }

    private static function save(
        array $file,
        array $extensions,
        int $maxSize,
        array $mimeMap,
        string $directory,
        string $prefix
    ): string {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        $size = filter_var($file['size'] ?? null, FILTER_VALIDATE_INT);
        $tmpName = $file['tmp_name'] ?? null;
        $originalName = $file['name'] ?? null;
        if ($error !== UPLOAD_ERR_OK || $size === false || $size <= 0 || $size > $maxSize
            || !is_string($tmpName) || !is_string($originalName) || !is_uploaded_file($tmpName)
        ) {
            throw new RuntimeException('File gagal diunggah atau ukurannya melewati batas.');
        }

        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($extension, $extensions, true)) {
            throw new RuntimeException('Format file tidak didukung.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpName);
        if (!is_string($mime) || !in_array($mime, $mimeMap[$extension] ?? [], true)) {
            throw new RuntimeException('Tipe isi file tidak sesuai dengan formatnya.');
        }

        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Folder penyimpanan file tidak dapat dibuat.');
        }

        $filename = $prefix . '_' . bin2hex(random_bytes(20)) . '.' . $extension;
        $target = $directory . DIRECTORY_SEPARATOR . $filename;
        if (!move_uploaded_file($tmpName, $target)) {
            throw new RuntimeException('File gagal disimpan.');
        }

        return 'storage/membership/' . ($prefix === 'proof' ? 'proofs/' : 'app/') . $filename;
    }
}
