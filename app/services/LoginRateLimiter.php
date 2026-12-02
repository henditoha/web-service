<?php

declare(strict_types=1);

final class LoginRateLimiter
{
    private const WINDOW_SECONDS = 900;
    private const ACCOUNT_LIMIT = 5;
    private const IP_LIMIT = 30;

    public static function isBlocked(string $scope, string $identity): bool
    {
        return self::isBucketBlocked(self::bucketKey($scope, 'account', $identity), self::ACCOUNT_LIMIT)
            || self::isBucketBlocked(self::bucketKey($scope, 'ip', ''), self::IP_LIMIT);
    }

    public static function recordFailure(string $scope, string $identity): void
    {
        self::recordAttempt($scope, $identity);
    }

    public static function recordAttempt(string $scope, string $identity): void
    {
        self::increment(self::bucketKey($scope, 'account', $identity));
        self::increment(self::bucketKey($scope, 'ip', ''));
    }

    public static function clear(string $scope, string $identity): void
    {
        self::writeBucket(self::bucketKey($scope, 'account', $identity), ['started_at' => time(), 'attempts' => 0]);
    }

    private static function bucketKey(string $scope, string $kind, string $identity): string
    {
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        return hash_hmac('sha256', $scope . '|' . $kind . '|' . $ip . '|' . $identity, APP_ENCRYPTION_KEY);
    }

    private static function isBucketBlocked(string $key, int $limit): bool
    {
        $bucket = self::readBucket($key);
        if ($bucket === null || time() - $bucket['started_at'] >= self::WINDOW_SECONDS) {
            return false;
        }

        return $bucket['attempts'] >= $limit;
    }

    private static function increment(string $key): void
    {
        $bucket = self::readBucket($key);
        if ($bucket === null || time() - $bucket['started_at'] >= self::WINDOW_SECONDS) {
            $bucket = ['started_at' => time(), 'attempts' => 0];
        }
        $bucket['attempts']++;
        self::writeBucket($key, $bucket);
    }

    private static function readBucket(string $key): ?array
    {
        return self::withFile($key, static function ($handle): ?array {
            rewind($handle);
            $contents = stream_get_contents($handle);
            $bucket = is_string($contents) ? json_decode($contents, true) : null;
            if (!is_array($bucket) || !isset($bucket['started_at'], $bucket['attempts'])) {
                return null;
            }

            return [
                'started_at' => (int)$bucket['started_at'],
                'attempts' => (int)$bucket['attempts'],
            ];
        });
    }

    private static function writeBucket(string $key, array $bucket): void
    {
        self::withFile($key, static function ($handle) use ($bucket): void {
            rewind($handle);
            if (!ftruncate($handle, 0)
                || fwrite($handle, json_encode($bucket, JSON_THROW_ON_ERROR)) === false
                || !fflush($handle)
            ) {
                throw new RuntimeException('Status pembatasan login gagal disimpan.');
            }
        });
    }

    private static function withFile(string $key, callable $callback)
    {
        $directory = APP_ROOT . '/storage/login-rate-limits';
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Penyimpanan pembatasan login tidak dapat dibuat.');
        }

        $handle = fopen($directory . DIRECTORY_SEPARATOR . $key . '.json', 'c+');
        if ($handle === false) {
            throw new RuntimeException('Penyimpanan pembatasan login tidak dapat dibuka.');
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('Penyimpanan pembatasan login tidak dapat dikunci.');
            }
            return $callback($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
