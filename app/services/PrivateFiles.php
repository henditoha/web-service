<?php

declare(strict_types=1);

final class PrivateFiles
{
    private const PRIVATE_CATEGORIES = ['event-proofs', 'payout-proofs'];
    private const LEGACY_CATEGORIES = ['bukti_peserta', 'pencairan'];

    public static function saveProof(array $file, string $category): string
    {
        if (!in_array($category, self::PRIVATE_CATEGORIES, true)) {
            throw new InvalidArgumentException('Kategori file tidak valid.');
        }

        $allowedExtensions = $category === 'event-proofs'
            ? ['jpg', 'jpeg', 'png', 'webp', 'pdf']
            : ['jpg', 'jpeg', 'png', 'pdf'];
        $maxSize = $category === 'event-proofs' ? 3 * 1024 * 1024 : 2 * 1024 * 1024;
        $directory = APP_ROOT . '/storage/private/' . $category;
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Folder bukti transaksi tidak dapat dibuat.');
        }
        $upload = Upload::save(
            $file,
            $directory,
            $allowedExtensions,
            $maxSize
        );
        if (!$upload['ok']) {
            throw new RuntimeException($upload['error']);
        }

        return 'storage/private/' . $category . '/' . basename($upload['path']);
    }

    public static function absolutePath(string $relativePath): ?string
    {
        $privatePrefix = 'storage/private/';
        $legacyPrefix = 'uploads/';
        $isPrivate = false;
        $allowedCategory = null;

        foreach (self::PRIVATE_CATEGORIES as $category) {
            if (str_starts_with($relativePath, $privatePrefix . $category . '/')) {
                $isPrivate = true;
                $allowedCategory = $category;
                break;
            }
        }

        if ($isPrivate) {
            $root = realpath(APP_ROOT . '/storage/private/' . $allowedCategory);
            $path = realpath(APP_ROOT . '/' . $relativePath);
        } else {
            $allowedLegacy = false;
            foreach (self::LEGACY_CATEGORIES as $category) {
                if (str_starts_with($relativePath, $legacyPrefix . $category . '/')) {
                    $allowedLegacy = true;
                    break;
                }
            }
            if (!$allowedLegacy) {
                return null;
            }
            $root = realpath(APP_ROOT . '/uploads');
            $path = realpath(APP_ROOT . '/' . $relativePath);
        }

        if ($root === false || $path === false
            || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)
            || !is_file($path)
        ) {
            return null;
        }

        return $path;
    }

    public static function delete(string $relativePath): bool
    {
        $path = self::absolutePath($relativePath);
        return $path !== null && unlink($path);
    }

    public static function isImage(string $relativePath): bool
    {
        return in_array(
            strtolower(pathinfo($relativePath, PATHINFO_EXTENSION)),
            ['jpg', 'jpeg', 'png', 'gif', 'webp'],
            true
        );
    }
}
