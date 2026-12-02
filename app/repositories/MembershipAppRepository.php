<?php

declare(strict_types=1);

final class MembershipAppRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findActiveApps(): array
    {
        return $this->pdo->query(
            'SELECT id, name, description, app_url, original_name
             FROM membership_apps WHERE is_active = 1 ORDER BY name'
        )->fetchAll();
    }

    public function findAppsForAdmin(): array
    {
        return $this->pdo->query(
            'SELECT id, name, description, app_url, original_name, is_active
             FROM membership_apps ORDER BY id DESC'
        )->fetchAll();
    }

    public function findApp(int $appId, bool $activeOnly = true): ?array
    {
        $sql = 'SELECT id, name, description, app_url, file_path, original_name, is_active
                FROM membership_apps WHERE id = :id';
        if ($activeOnly) {
            $sql .= ' AND is_active = 1';
        }
        $stmt = $this->pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute(['id' => $appId]);
        $app = $stmt->fetch();

        return is_array($app) ? $app : null;
    }

    public function createApp(string $name, string $description, string $appUrl): void
    {
        $this->withAppUrlLock($appUrl, function () use ($name, $description, $appUrl): void {
            if ($this->appUrlExists($appUrl)) {
                throw new RuntimeException('Tautan aplikasi tersebut sudah terdaftar.');
            }

            $stmt = $this->pdo->prepare(
                'INSERT INTO membership_apps (name, description, app_url, file_path, original_name)
                 VALUES (:name, :description, :app_url, "", "")'
            );
            $stmt->execute([
                'name' => $name,
                'description' => $description,
                'app_url' => $appUrl,
            ]);
        });
    }

    public function updateAppFile(int $appId, string $filePath, string $originalName): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE membership_apps SET file_path = :file_path, original_name = :original_name
             WHERE id = :id'
        );
        $stmt->execute(['file_path' => $filePath, 'original_name' => $originalName, 'id' => $appId]);
    }

    public function updateAppDetails(int $appId, string $name, string $description, string $appUrl): void
    {
        $this->withAppUrlLock($appUrl, function () use ($appId, $name, $description, $appUrl): void {
            if ($this->appUrlExists($appUrl, $appId)) {
                throw new RuntimeException('Tautan aplikasi tersebut sudah digunakan oleh aplikasi lain.');
            }

            $stmt = $this->pdo->prepare(
                'UPDATE membership_apps
                 SET name = :name, description = :description, app_url = :app_url
                 WHERE id = :id'
            );
            $stmt->execute([
                'name' => $name,
                'description' => $description,
                'app_url' => $appUrl,
                'id' => $appId,
            ]);
        });
    }

    public function setAppActive(int $appId, bool $active): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE membership_apps SET is_active = :is_active WHERE id = :id'
        );
        $stmt->execute(['is_active' => $active ? 1 : 0, 'id' => $appId]);
    }

    private function appUrlExists(string $appUrl, ?int $excludeAppId = null): bool
    {
        $sql = 'SELECT 1 FROM membership_apps WHERE app_url = :app_url';
        $parameters = ['app_url' => $appUrl];
        if ($excludeAppId !== null) {
            $sql .= ' AND id <> :exclude_app_id';
            $parameters['exclude_app_id'] = $excludeAppId;
        }
        $stmt = $this->pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute($parameters);

        return $stmt->fetchColumn() !== false;
    }

    private function withAppUrlLock(string $appUrl, callable $operation): void
    {
        $lockName = 'membership_app_url_' . substr(hash('sha256', strtolower($appUrl)), 0, 44);
        $lock = $this->pdo->prepare('SELECT GET_LOCK(:lock_name, 5)');
        $lock->execute(['lock_name' => $lockName]);
        if ((int)$lock->fetchColumn() !== 1) {
            throw new RuntimeException('Aplikasi sedang diproses. Silakan coba kembali.');
        }

        try {
            $operation();
        } finally {
            $release = $this->pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
            $release->execute(['lock_name' => $lockName]);
            if ((int)$release->fetchColumn() !== 1) {
                throw new RuntimeException('Pengunci tautan aplikasi gagal dilepas.');
            }
        }
    }
}
