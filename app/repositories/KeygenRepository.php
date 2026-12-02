<?php

declare(strict_types=1);

final class KeygenRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findPaidParticipant(string $identifier, string $eventCode): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.*, a.nama_acara, a.kode_acara
             FROM tb_peserta p
             LEFT JOIN tb_acara a ON p.id_acara = a.id
             WHERE (p.no_whatsapp = :identifier OR p.email = :identifier_email)
               AND a.kode_acara = :event_code
               AND p.status_pembayaran = 'sudah'
             LIMIT 1"
        );
        $stmt->execute([
            'identifier' => $identifier,
            'identifier_email' => $identifier,
            'event_code' => $eventCode,
        ]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public function findEventConfiguration(int $eventId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM tb_keygen WHERE id_acara = :event_id LIMIT 1');
        $stmt->execute(['event_id' => $eventId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public function logGeneratedLicense(array $license): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tb_keygen_peserta
                (id_acara, kode_acara, no_whatsapp, email, id_mesin, lisensi_key, durasi)
             VALUES
                (:event_id, :event_code, :phone, :email, :machine_id, :license_key, :duration)'
        );
        $stmt->execute([
            'event_id' => $license['event_id'],
            'event_code' => $license['event_code'],
            'phone' => $license['phone'],
            'email' => $license['email'],
            'machine_id' => $license['machine_id'],
            'license_key' => $license['license_key'],
            'duration' => $license['duration'],
        ]);
    }
}
