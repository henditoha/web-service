<?php

declare(strict_types=1);

final class EventRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findActiveByCode(string $code): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, kode_acara, nama_acara, tanggal_acara, harga, fee_afiliator, rekening
             FROM tb_acara
             WHERE status_aktif = 'aktif' AND deleted_at IS NULL AND kode_acara = :code
             LIMIT 1"
        );
        $stmt->execute(['code' => $code]);
        $event = $stmt->fetch();

        return is_array($event) ? $event : null;
    }

    public function findActiveById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, kode_acara, nama_acara, tanggal_acara, harga, fee_afiliator, rekening
             FROM tb_acara
             WHERE status_aktif = 'aktif' AND deleted_at IS NULL AND id = :id
             LIMIT 1"
        );
        $stmt->execute(['id' => $id]);
        $event = $stmt->fetch();

        return is_array($event) ? $event : null;
    }

    public function findAllActiveForRegistration(): array
    {
        $stmt = $this->pdo->query(
            "SELECT id, kode_acara, nama_acara, tanggal_acara, harga, fee_afiliator, rekening
             FROM tb_acara
             WHERE status_aktif = 'aktif' AND deleted_at IS NULL
             ORDER BY tanggal_acara ASC"
        );

        return $stmt->fetchAll();
    }

    public function findAllForPublicListing(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, kode_acara, nama_acara, tanggal_acara, jam_mulai, jam_selesai, harga, status_aktif
             FROM tb_acara
             WHERE deleted_at IS NULL
             ORDER BY tanggal_acara DESC'
        );

        return $stmt->fetchAll();
    }

    public function findAllForAdmin(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, kode_acara, nama_acara, tanggal_acara, jam_mulai, jam_selesai,
                    harga, fee_afiliator, rekening, status_aktif
             FROM tb_acara
             WHERE deleted_at IS NULL
             ORDER BY tanggal_acara DESC'
        );

        return $stmt->fetchAll();
    }

    public function create(array $event): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tb_acara
                (kode_acara, nama_acara, tanggal_acara, jam_mulai, jam_selesai,
                 harga, fee_afiliator, rekening, status_aktif)
             VALUES
                (:kode, :nama, :tanggal, :jam_mulai, :jam_selesai,
                 :harga, :fee, :rekening, :status)'
        );
        $stmt->execute($this->parameters($event));
    }

    public function update(int $id, array $event): void
    {
        $parameters = $this->parameters($event);
        $parameters['id'] = $id;

        $stmt = $this->pdo->prepare(
            'UPDATE tb_acara
             SET kode_acara = :kode, nama_acara = :nama, tanggal_acara = :tanggal,
                 jam_mulai = :jam_mulai, jam_selesai = :jam_selesai, harga = :harga,
                 fee_afiliator = :fee, rekening = :rekening, status_aktif = :status
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute($parameters);
    }

    public function softDelete(int $id): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tb_acara SET deleted_at = CURRENT_TIMESTAMP
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
    }

    private function parameters(array $event): array
    {
        return [
            'kode' => $event['kode_acara'],
            'nama' => $event['nama_acara'],
            'tanggal' => $event['tanggal_acara'],
            'jam_mulai' => $event['jam_mulai'],
            'jam_selesai' => $event['jam_selesai'],
            'harga' => $event['harga'],
            'fee' => $event['fee_afiliator'],
            'rekening' => $event['rekening'],
            'status' => $event['status_aktif'],
        ];
    }
}
