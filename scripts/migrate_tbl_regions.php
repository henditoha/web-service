<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found.\n");
}

define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/app/Env.php';

Env::load(APP_ROOT . '/.env');

try {
    $pgHost = Env::required('PG_HOST');
    $pgPort = Env::required('PG_PORT');
    $pgDatabase = Env::required('PG_DBNAME');
    $pgUser = Env::required('PG_USER');
    $pgPassword = Env::required('PG_PASSWORD');

    if (!in_array('pgsql', PDO::getAvailableDrivers(), true)) {
        throw new RuntimeException('Driver PDO PostgreSQL (pdo_pgsql) tidak tersedia di PHP CLI.');
    }

    require_once APP_ROOT . '/app/config.php';

    $source = new PDO(
        'pgsql:host=' . $pgHost . ';port=' . $pgPort . ';dbname=' . $pgDatabase,
        $pgUser,
        $pgPassword,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
    $destination = getDbConnection();

    $rows = $source
        ->query('SELECT id, region_code, region_name, parent_code FROM public.tbl_regions ORDER BY id')
        ->fetchAll();

    $destination->exec(
        'CREATE TABLE IF NOT EXISTS tbl_regions (
            id INT NOT NULL AUTO_INCREMENT,
            region_code VARCHAR(15) NOT NULL,
            region_name VARCHAR(80) NOT NULL,
            parent_code VARCHAR(15) NULL,
            PRIMARY KEY (id),
            UNIQUE KEY ix_region_code (region_code)
        ) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $destination->beginTransaction();
    $findExisting = $destination->prepare(
        'SELECT id, region_code, region_name, parent_code
         FROM tbl_regions
         WHERE id = :id OR region_code = :region_code'
    );
    $insert = $destination->prepare(
        'INSERT INTO tbl_regions (id, region_code, region_name, parent_code)
         VALUES (:id, :region_code, :region_name, :parent_code)'
    );

    $inserted = 0;
    $unchanged = 0;

    foreach ($rows as $row) {
        $findExisting->execute([
            ':id' => $row['id'],
            ':region_code' => $row['region_code'],
        ]);
        $existing = $findExisting->fetchAll();

        if ($existing !== []) {
            $matches = count($existing) === 1
                && (int)$existing[0]['id'] === (int)$row['id']
                && $existing[0]['region_code'] === $row['region_code']
                && $existing[0]['region_name'] === $row['region_name']
                && $existing[0]['parent_code'] === $row['parent_code'];

            if (!$matches) {
                throw new RuntimeException(
                    'Benturan data pada id ' . $row['id'] . ' / kode ' . $row['region_code']
                    . '. Tidak ada data yang diubah; periksa isi tabel tujuan.'
                );
            }

            $unchanged++;
            continue;
        }

        $insert->execute([
            ':id' => $row['id'],
            ':region_code' => $row['region_code'],
            ':region_name' => $row['region_name'],
            ':parent_code' => $row['parent_code'],
        ]);
        $inserted++;
    }

    $destination->commit();

    fwrite(
        STDOUT,
        'Migrasi selesai. Sumber: ' . count($rows)
        . '; ditambahkan: ' . $inserted
        . '; sudah sama: ' . $unchanged . ".\n"
    );
} catch (Throwable $exception) {
    if (isset($destination) && $destination instanceof PDO && $destination->inTransaction()) {
        $destination->rollBack();
    }

    fwrite(STDERR, 'Migrasi gagal: ' . $exception->getMessage() . "\n");
    exit(1);
}
