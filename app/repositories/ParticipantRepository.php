<?php

declare(strict_types=1);

final class ParticipantRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function updatePaymentStatus(int $id, string $action): bool
    {
        $states = [
            'verify' => ['sudah', 'Belum Cair'],
            'unverify' => ['belum', 'NA'],
            'cancel' => ['batal', 'NA'],
        ];
        if (!isset($states[$action])) {
            return false;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE tb_peserta
             SET status_pembayaran = :payment, status_pencairan_afiliator = :payout, is_sync = 0
             WHERE id = :id'
        );
        $stmt->execute(['payment' => $states[$action][0], 'payout' => $states[$action][1], 'id' => $id]);

        return $stmt->rowCount() > 0;
    }

    public function findEvents(): array
    {
        return $this->pdo->query('SELECT id, nama_acara FROM tb_acara ORDER BY tanggal_acara DESC')->fetchAll();
    }

    public function countForVerification(array $filters): int
    {
        [$where, $parameters] = $this->verificationWhere($filters);
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(p.id)
             FROM tb_peserta p
             JOIN tb_acara a ON p.id_acara = a.id
             LEFT JOIN tb_affiliators af ON p.id_affiliator = af.id
             WHERE ' . $where
        );
        $stmt->execute($parameters);

        return (int)$stmt->fetchColumn();
    }

    public function findForVerification(array $filters, int $limit, int $offset): array
    {
        [$where, $parameters] = $this->verificationWhere($filters);
        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.nama_peserta, p.email, p.no_whatsapp, p.harga_final,
                    p.fee_afiliator_final, p.total, p.status_pembayaran,
                    p.status_pencairan_afiliator, p.bukti_transfer, p.created_at,
                    a.nama_acara, a.tanggal_acara, a.jam_mulai, a.jam_selesai,
                    af.nama_lengkap AS nama_afiliator
             FROM tb_peserta p
             JOIN tb_acara a ON p.id_acara = a.id
             LEFT JOIN tb_affiliators af ON p.id_affiliator = af.id
             WHERE ' . $where . '
             ORDER BY p.created_at DESC
             LIMIT :limit OFFSET :offset'
        );
        $this->bindFilters($stmt, $parameters);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function findForExport(array $filters): array
    {
        [$where, $parameters] = $this->verificationWhere($filters);
        $stmt = $this->pdo->prepare(
            'SELECT p.nama_peserta, p.nik, p.email, p.no_whatsapp
             FROM tb_peserta p
             JOIN tb_acara a ON p.id_acara = a.id
             LEFT JOIN tb_affiliators af ON p.id_affiliator = af.id
             WHERE ' . $where . '
             ORDER BY p.created_at DESC'
        );
        $this->bindFilters($stmt, $parameters);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function hasDuplicateRegistration(int $eventId, string $nik, string $email, string $phone): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT id FROM tb_peserta
             WHERE id_acara = :event_id AND (nik = :nik OR email = :email OR no_whatsapp = :phone)
             LIMIT 1'
        );
        $stmt->execute(['event_id' => $eventId, 'nik' => $nik, 'email' => $email, 'phone' => $phone]);

        return $stmt->fetchColumn() !== false;
    }

    public function findAffiliateIdByCode(string $code): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM tb_affiliators WHERE kode_referral = :code LIMIT 1');
        $stmt->execute(['code' => $code]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int)$id;
    }

    public function register(array $participant): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO tb_peserta (
                id_acara, nik, nama_peserta, email, no_whatsapp, institusi, tujuan,
                id_affiliator, harga_final, fee_afiliator_final, total,
                status_pembayaran, status_pencairan_afiliator, bukti_transfer
             ) VALUES (
                :event_id, :nik, :name, :email, :phone, :institution, :purpose,
                :affiliate_id, :price, :fee, :total, 'belum', 'NA', :proof
             )"
        );
        $stmt->execute([
            'event_id' => $participant['event_id'],
            'nik' => $participant['nik'],
            'name' => $participant['name'],
            'email' => $participant['email'],
            'phone' => $participant['phone'],
            'institution' => $participant['institution'],
            'purpose' => $participant['purpose'],
            'affiliate_id' => $participant['affiliate_id'],
            'price' => $participant['price'],
            'fee' => $participant['fee'],
            'total' => $participant['total'],
            'proof' => $participant['proof'],
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    public function findExpiredProofs(): array
    {
        return $this->pdo->query(
            "SELECT p.id, p.bukti_transfer
             FROM tb_peserta p
             JOIN tb_acara a ON p.id_acara = a.id
             WHERE p.bukti_transfer IS NOT NULL
               AND p.bukti_transfer != ''
               AND DATEDIFF(CURRENT_DATE(), a.tanggal_acara) > 14"
        )->fetchAll();
    }

    public function clearProof(int $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE tb_peserta SET bukti_transfer = NULL WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    public function findStatusById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.nama_peserta, p.email, p.total, p.status_pembayaran, p.bukti_transfer,
                    a.nama_acara, a.tanggal_acara, a.jam_mulai, a.jam_selesai
             FROM tb_peserta p
             JOIN tb_acara a ON p.id_acara = a.id
             WHERE p.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public function findProofPath(int $participantId): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT bukti_transfer FROM tb_peserta WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $participantId]);
        $path = $stmt->fetchColumn();

        return is_string($path) && $path !== '' ? $path : null;
    }

    public function updateProof(int $id, string $proofPath): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE tb_peserta
             SET bukti_transfer = :proof, updated_at = NOW()
             WHERE id = :id AND status_pembayaran = 'belum'"
        );
        $stmt->execute(['proof' => $proofPath, 'id' => $id]);

        return $stmt->rowCount() > 0;
    }

    public function findForNikVerification(int $id, string $email): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.id, p.nama_peserta, p.nik, p.email, a.kode_acara, a.nama_acara, a.tanggal_acara
             FROM tb_peserta p
             JOIN tb_acara a ON p.id_acara = a.id
             WHERE p.id = :id AND p.email = :email AND p.status_pembayaran = 'sudah'
             LIMIT 1"
        );
        $stmt->execute(['id' => $id, 'email' => $email]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public function findForNikByPhone(int $eventId, string $phone, string $alternatePhone): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT p.id, p.nama_peserta, p.nik, p.email, a.kode_acara, a.nama_acara, a.tanggal_acara
             FROM tb_peserta p
             JOIN tb_acara a ON p.id_acara = a.id
             WHERE p.id_acara = :event_id
               AND (p.no_whatsapp = :phone OR p.no_whatsapp = :alternate_phone)
               AND p.status_pembayaran = 'sudah'
             ORDER BY p.id DESC
             LIMIT 1"
        );
        $stmt->execute([
            'event_id' => $eventId,
            'phone' => $phone,
            'alternate_phone' => $alternatePhone,
        ]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public function updateNik(int $id, string $email, string $nik): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE tb_peserta
             SET nik = :nik, is_sync = 0, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id AND email = :email AND status_pembayaran = 'sudah'"
        );
        $stmt->execute(['nik' => $nik, 'id' => $id, 'email' => $email]);

        return $stmt->rowCount() > 0;
    }

    public function findPendingApiSync(): array
    {
        return $this->pdo->query(
            "SELECT p.id, a.kode_acara, p.no_whatsapp AS no_hp, p.nama_peserta AS nama,
                    a.nama_acara, a.tanggal_acara, a.jam_mulai, a.jam_selesai,
                    p.status_pembayaran
             FROM tb_peserta p
             JOIN tb_acara a ON p.id_acara = a.id
             WHERE p.is_sync = 0
               AND p.status_pembayaran IN ('sudah', 'belum')
               AND a.status_aktif = 'aktif'
             ORDER BY p.created_at ASC
             LIMIT 50"
        )->fetchAll();
    }

    public function markApiSyncComplete(int $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE tb_peserta SET is_sync = 1 WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    private function verificationWhere(array $filters): array
    {
        $conditions = ['1=1'];
        $parameters = [];
        if (!empty($filters['event_id'])) {
            $conditions[] = 'p.id_acara = :filter_event';
            $parameters['filter_event'] = (int)$filters['event_id'];
        }
        if (!empty($filters['search'])) {
            $conditions[] = '(p.nama_peserta LIKE :search1 OR p.email LIKE :search2
                OR p.no_whatsapp LIKE :search3 OR a.nama_acara LIKE :search4
                OR af.nama_lengkap LIKE :search5 OR CAST(p.id AS CHAR) LIKE :search6)';
            $term = '%' . $filters['search'] . '%';
            for ($index = 1; $index <= 6; $index++) {
                $parameters['search' . $index] = $term;
            }
        }
        if (!empty($filters['statuses'])) {
            $placeholders = [];
            foreach (array_values($filters['statuses']) as $index => $status) {
                $key = 'status' . $index;
                $placeholders[] = ':' . $key;
                $parameters[$key] = $status;
            }
            $conditions[] = 'p.status_pembayaran IN (' . implode(', ', $placeholders) . ')';
        }

        return [implode(' AND ', $conditions), $parameters];
    }

    private function bindFilters(PDOStatement $stmt, array $parameters): void
    {
        foreach ($parameters as $key => $value) {
            $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
    }
}
