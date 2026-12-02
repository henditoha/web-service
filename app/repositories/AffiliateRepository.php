<?php

declare(strict_types=1);

final class AffiliateRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id FROM tb_affiliators WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public function incrementReferralClicks(string $referralCode): bool
    {
        $check = $this->pdo->prepare('SELECT id FROM tb_affiliators WHERE kode_referral = :code LIMIT 1');
        $check->execute(['code' => $referralCode]);
        if ($check->fetchColumn() === false) {
            return false;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE tb_affiliators SET total_klik = total_klik + 1 WHERE kode_referral = :code'
        );
        $stmt->execute(['code' => $referralCode]);

        return true;
    }

    public function register(string $name, string $email, string $phone, string $referralCode, string $pinHash): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tb_affiliators (nama_lengkap, email, no_whatsapp, kode_referral, pin_rahasia)
             VALUES (:name, :email, :phone, :code, :pin)'
        );
        $stmt->execute([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'code' => $referralCode,
            'pin' => $pinHash,
        ]);
    }

    public function findForLogin(string $identifier, string $normalizedPhone): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, nama_lengkap, pin_rahasia
             FROM tb_affiliators
             WHERE email = :email OR no_whatsapp = :phone OR no_whatsapp = :normalized
             LIMIT 1'
        );
        $stmt->execute([
            'email' => $identifier,
            'phone' => $identifier,
            'normalized' => $normalizedPhone,
        ]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public function findAll(): array
    {
        return $this->pdo->query(
            'SELECT id, nama_lengkap, email, no_whatsapp, kode_referral, nama_bank, no_rek,
                    nama_pemilik, total_klik, created_at
             FROM tb_affiliators
             ORDER BY created_at DESC'
        )->fetchAll();
    }

    public function resetPin(int $id, string $passwordHash): void
    {
        $stmt = $this->pdo->prepare('UPDATE tb_affiliators SET pin_rahasia = :pin WHERE id = :id');
        $stmt->execute(['pin' => $passwordHash, 'id' => $id]);
    }

    public function updatePinHash(int $id, string $passwordHash): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tb_affiliators SET pin_rahasia = :pin WHERE id = :id'
        );
        $stmt->execute(['pin' => $passwordHash, 'id' => $id]);
    }

    public function updateBankDetails(int $id, string $bank, string $account, string $owner): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tb_affiliators
             SET nama_bank = :bank, no_rek = :account, nama_pemilik = :owner
             WHERE id = :id'
        );
        $stmt->execute(['bank' => $bank, 'account' => $account, 'owner' => $owner, 'id' => $id]);
    }

    public function findDashboardStats(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.nama_lengkap, a.kode_referral, a.nama_bank, a.no_rek, a.nama_pemilik,
                    COALESCE(a.total_klik, 0) AS total_klik,
                    (SELECT COUNT(id) FROM tb_peserta WHERE id_affiliator = a.id) AS total_pendaftar,
                    (SELECT COUNT(id) FROM tb_peserta WHERE id_affiliator = a.id AND status_pembayaran = \'sudah\') AS pendaftar_lunas,
                    (SELECT SUM(fee_afiliator_final) FROM tb_peserta WHERE id_affiliator = a.id AND status_pembayaran = \'sudah\') AS total_komisi,
                    (SELECT SUM(nominal) FROM tb_pencairan_afiliator WHERE id_affiliator = a.id) AS total_dibayar
             FROM tb_affiliators a
             WHERE a.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public function findParticipants(int $id, string $search, string $status, int $limit, int $offset): array
    {
        [$where, $params] = $this->participantFilters($id, $search, $status);
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $stmt = $this->pdo->prepare(
            'SELECT p.nama_peserta, p.created_at, p.status_pembayaran,
                    p.status_pencairan_afiliator, p.fee_afiliator_final, a.nama_acara
             FROM tb_peserta p
             JOIN tb_acara a ON p.id_acara = a.id
             WHERE ' . $where . '
             ORDER BY p.created_at DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $name => $value) {
            $stmt->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function countParticipants(int $id, string $search, string $status): int
    {
        [$where, $params] = $this->participantFilters($id, $search, $status);
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM tb_peserta p
             JOIN tb_acara a ON p.id_acara = a.id
             WHERE ' . $where
        );
        $stmt->execute($params);

        return (int)$stmt->fetchColumn();
    }

    public function findPayouts(int $id, string $search, string $proofFilter, int $limit, int $offset): array
    {
        [$where, $params] = $this->payoutFilters($id, $search, $proofFilter);
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.tanggal_pencairan, r.nominal, r.bukti_transfer
             FROM tb_pencairan_afiliator r
             WHERE ' . $where . '
             ORDER BY r.tanggal_pencairan DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $name => $value) {
            $stmt->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function countPayouts(int $id, string $search, string $proofFilter): int
    {
        [$where, $params] = $this->payoutFilters($id, $search, $proofFilter);
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM tb_pencairan_afiliator r
             WHERE ' . $where
        );
        $stmt->execute($params);

        return (int)$stmt->fetchColumn();
    }

    public function findActiveEvents(): array
    {
        return $this->pdo->query(
            "SELECT kode_acara, nama_acara, harga
             FROM tb_acara
             WHERE status_aktif = 'aktif' AND deleted_at IS NULL
             ORDER BY tanggal_acara ASC"
        )->fetchAll();
    }

    private function participantFilters(int $id, string $search, string $status): array
    {
        $where = ['p.id_affiliator = :id'];
        $params = ['id' => $id];

        if ($search !== '') {
            $where[] = '(p.nama_peserta LIKE :participant_name OR a.nama_acara LIKE :event_name)';
            $params['participant_name'] = '%' . $search . '%';
            $params['event_name'] = '%' . $search . '%';
        }

        if ($status === 'paid') {
            $where[] = 'p.status_pembayaran = :paid_status';
            $params['paid_status'] = 'sudah';
        } elseif ($status === 'pending') {
            $where[] = '(p.status_pembayaran <> :pending_status OR p.status_pembayaran IS NULL)';
            $params['pending_status'] = 'sudah';
        }

        return [implode(' AND ', $where), $params];
    }

    private function payoutFilters(int $id, string $search, string $proofFilter): array
    {
        $where = ['r.id_affiliator = :id'];
        $params = ['id' => $id];

        if ($search !== '') {
            $where[] = '(CAST(r.tanggal_pencairan AS CHAR) LIKE :payout_date
                OR CAST(r.nominal AS CHAR) LIKE :payout_amount
                OR COALESCE(r.bukti_transfer, \'\') LIKE :payout_proof)';
            $searchPattern = '%' . $search . '%';
            $params['payout_date'] = $searchPattern;
            $params['payout_amount'] = $searchPattern;
            $params['payout_proof'] = $searchPattern;
        }

        if ($proofFilter === 'available') {
            $where[] = 'r.bukti_transfer IS NOT NULL AND r.bukti_transfer <> \'\'';
        } elseif ($proofFilter === 'missing') {
            $where[] = '(r.bukti_transfer IS NULL OR r.bukti_transfer = \'\')';
        }

        return [implode(' AND ', $where), $params];
    }
}
