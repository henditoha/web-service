<?php

declare(strict_types=1);

final class CommissionRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function createPayout(int $affiliateId, array $participantIds, string $proofPath): int
    {
        $ids = [];
        foreach ($participantIds as $participantId) {
            $validated = filter_var($participantId, FILTER_VALIDATE_INT);
            if ($validated === false || $validated < 1) {
                throw new InvalidArgumentException('Daftar peserta pencairan tidak valid.');
            }
            $ids[] = (int)$validated;
        }
        if (count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException('Daftar peserta pencairan duplikat.');
        }
        if ($affiliateId < 1 || $ids === []) {
            throw new InvalidArgumentException('Afiliator dan peserta wajib dipilih.');
        }

        $placeholders = [];
        $parameters = ['affiliate_id' => $affiliateId];
        foreach ($ids as $index => $id) {
            $key = 'participant_' . $index;
            $placeholders[] = ':' . $key;
            $parameters[$key] = $id;
        }
        $inClause = implode(', ', $placeholders);

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                "SELECT id, fee_afiliator_final
                 FROM tb_peserta
                 WHERE id IN ($inClause)
                   AND id_affiliator = :affiliate_id
                   AND status_pembayaran = 'sudah'
                   AND status_pencairan_afiliator = 'Belum Cair'
                 FOR UPDATE"
            );
            $stmt->execute($parameters);
            $participants = $stmt->fetchAll();
            if (count($participants) !== count($ids)) {
                throw new DomainException('Sebagian peserta tidak valid atau komisinya sudah dicairkan.');
            }

            $amount = array_sum(array_map(
                static fn(array $participant): int => (int)$participant['fee_afiliator_final'],
                $participants
            ));
            if ($amount <= 0) {
                throw new DomainException('Nominal komisi pencairan tidak valid.');
            }

            $insert = $this->pdo->prepare(
                'INSERT INTO tb_pencairan_afiliator (id_affiliator, nominal, bukti_transfer)
                 VALUES (:affiliate_id, :amount, :proof)'
            );
            $insert->execute([
                'affiliate_id' => $affiliateId,
                'amount' => $amount,
                'proof' => $proofPath,
            ]);

            $update = $this->pdo->prepare(
                "UPDATE tb_peserta
                 SET status_pencairan_afiliator = 'Sudah Cair'
                 WHERE id IN ($inClause)
                   AND id_affiliator = :affiliate_id
                   AND status_pembayaran = 'sudah'
                   AND status_pencairan_afiliator = 'Belum Cair'"
            );
            $update->execute($parameters);
            if ($update->rowCount() !== count($ids)) {
                throw new RuntimeException('Status peserta gagal diperbarui secara lengkap.');
            }

            $this->pdo->commit();

            return $amount;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function findEvents(): array
    {
        return $this->pdo->query('SELECT id, nama_acara FROM tb_acara ORDER BY tanggal_acara DESC')->fetchAll();
    }

    public function findSummary(?int $eventId): array
    {
        $eventCountFilter = $eventId ? ' AND p.id_acara = :event_count' : '';
        $eventTotalFilter = $eventId ? ' AND p.id_acara = :event_total' : '';
        $eventPaidFilter = $eventId ? ' AND p.id_acara = :event_paid' : '';
        $stmt = $this->pdo->prepare(
            "SELECT a.id, a.nama_lengkap, a.kode_referral, a.no_whatsapp,
                    a.nama_bank, a.no_rek, a.nama_pemilik,
                    (SELECT COUNT(p.id) FROM tb_peserta p
                     WHERE p.id_affiliator = a.id AND p.status_pembayaran = 'sudah' $eventCountFilter) AS total_referensi,
                    (SELECT SUM(p.fee_afiliator_final) FROM tb_peserta p
                     WHERE p.id_affiliator = a.id AND p.status_pembayaran = 'sudah' $eventTotalFilter) AS total_komisi,
                    (SELECT SUM(p.fee_afiliator_final) FROM tb_peserta p
                     WHERE p.id_affiliator = a.id AND p.status_pembayaran = 'sudah'
                       AND p.status_pencairan_afiliator = 'Sudah Cair' $eventPaidFilter) AS total_dibayar
             FROM tb_affiliators a
             HAVING total_komisi > 0
             ORDER BY total_komisi DESC"
        );
        if ($eventId) {
            $stmt->execute([
                'event_count' => $eventId,
                'event_total' => $eventId,
                'event_paid' => $eventId,
            ]);
        } else {
            $stmt->execute();
        }

        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['total_referensi'] = (int)$row['total_referensi'];
            $row['total_komisi'] = (int)$row['total_komisi'];
            $row['total_dibayar'] = (int)$row['total_dibayar'];
            $row['sisa_saldo'] = $row['total_komisi'] - $row['total_dibayar'];
        }
        unset($row);

        return $rows;
    }

    public function findPayoutHistory(): array
    {
        return $this->pdo->query(
            'SELECT p.*, a.nama_lengkap, a.kode_referral
             FROM tb_pencairan_afiliator p
             JOIN tb_affiliators a ON p.id_affiliator = a.id
             ORDER BY p.tanggal_pencairan DESC'
        )->fetchAll();
    }

    public function findPayoutProof(int $payoutId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT bukti_transfer, id_affiliator
             FROM tb_pencairan_afiliator
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $payoutId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public function findPendingParticipants(?int $eventId): array
    {
        $sql = "SELECT p.id_affiliator, p.id, p.nama_peserta, p.fee_afiliator_final, a.nama_acara
                FROM tb_peserta p
                JOIN tb_acara a ON p.id_acara = a.id
                WHERE p.status_pembayaran = 'sudah'
                  AND p.status_pencairan_afiliator = 'Belum Cair'";
        if ($eventId) {
            $sql .= ' AND p.id_acara = :event_id';
        }
        $sql .= ' ORDER BY a.nama_acara ASC, p.created_at ASC';
        $stmt = $this->pdo->prepare($sql);
        if ($eventId) {
            $stmt->bindValue(':event_id', $eventId, PDO::PARAM_INT);
        }
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
