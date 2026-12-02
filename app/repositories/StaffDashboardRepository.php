<?php

declare(strict_types=1);

final class StaffDashboardRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findEvents(): array
    {
        return $this->pdo->query('SELECT id, nama_acara FROM tb_acara ORDER BY tanggal_acara DESC')->fetchAll();
    }

    public function findStatistics(): array
    {
        $row = $this->pdo->query(
            "SELECT
                (SELECT COUNT(id) FROM tb_peserta) AS total_peserta,
                (SELECT COUNT(id) FROM tb_peserta WHERE status_pembayaran = 'sudah') AS total_lunas,
                (SELECT COUNT(id) FROM tb_peserta WHERE status_pembayaran = 'belum') AS total_belum_bayar,
                (SELECT COUNT(id) FROM tb_acara WHERE status_aktif = 'aktif' AND deleted_at IS NULL) AS total_acara,
                (SELECT COUNT(id) FROM tb_affiliators) AS total_afiliator,
                (SELECT SUM(fee_afiliator_final) FROM tb_peserta WHERE status_pembayaran = 'sudah') AS total_komisi"
        )->fetch();

        return is_array($row) ? $row : [];
    }

    public function countParticipants(?int $eventId, string $search): int
    {
        [$where, $parameters] = $this->participantFilters($eventId, $search);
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

    public function findParticipants(?int $eventId, string $search, int $limit, int $offset): array
    {
        [$where, $parameters] = $this->participantFilters($eventId, $search);
        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.nama_peserta, p.email, p.no_whatsapp, p.total, p.status_pembayaran,
                    p.bukti_transfer, p.created_at, a.nama_acara, af.nama_lengkap AS nama_afiliator
             FROM tb_peserta p
             JOIN tb_acara a ON p.id_acara = a.id
             LEFT JOIN tb_affiliators af ON p.id_affiliator = af.id
             WHERE ' . $where . '
             ORDER BY p.created_at DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        foreach ($parameters as $key => $value) {
            $stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function countAffiliatesWithCommission(?int $eventId, string $search): int
    {
        [$where, $parameters] = $this->affiliateFilters($search);
        $eventFilter = $eventId ? ' AND p.id_acara = :event_id' : '';
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(DISTINCT a.id)
             FROM tb_affiliators a
             JOIN tb_peserta p ON p.id_affiliator = a.id
             WHERE $where AND p.status_pembayaran = 'sudah' $eventFilter"
        );
        if ($eventId) {
            $parameters['event_id'] = $eventId;
        }
        $stmt->execute($parameters);

        return (int)$stmt->fetchColumn();
    }

    public function findAffiliateCommissions(?int $eventId, string $search, int $limit, int $offset): array
    {
        [$where, $parameters] = $this->affiliateFilters($search);
        $eventCountFilter = $eventId ? ' AND id_acara = :event_count' : '';
        $eventTotalFilter = $eventId ? ' AND id_acara = :event_total' : '';
        $eventPaidFilter = $eventId ? ' AND id_acara = :event_paid' : '';
        $stmt = $this->pdo->prepare(
            "SELECT a.id, a.nama_lengkap, a.kode_referral, a.no_whatsapp,
                    (SELECT COUNT(id) FROM tb_peserta
                     WHERE id_affiliator = a.id AND status_pembayaran = 'sudah' $eventCountFilter) AS total_referensi,
                    (SELECT SUM(fee_afiliator_final) FROM tb_peserta
                     WHERE id_affiliator = a.id AND status_pembayaran = 'sudah' $eventTotalFilter) AS total_komisi,
                    (SELECT SUM(fee_afiliator_final) FROM tb_peserta
                     WHERE id_affiliator = a.id AND status_pembayaran = 'sudah'
                       AND status_pencairan_afiliator = 'Sudah Cair' $eventPaidFilter) AS total_dibayar
             FROM tb_affiliators a
             WHERE $where
             HAVING total_komisi > 0
             ORDER BY total_komisi DESC
             LIMIT :limit OFFSET :offset"
        );
        if ($eventId) {
            $parameters['event_count'] = $eventId;
            $parameters['event_total'] = $eventId;
            $parameters['event_paid'] = $eventId;
        }
        foreach ($parameters as $key => $value) {
            $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['total_komisi'] = (int)$row['total_komisi'];
            $row['total_dibayar'] = (int)$row['total_dibayar'];
            $row['sisa_saldo'] = $row['total_komisi'] - $row['total_dibayar'];
        }
        unset($row);

        return $rows;
    }

    public function findRecentPayouts(): array
    {
        return $this->pdo->query(
            'SELECT p.*, a.nama_lengkap, a.kode_referral
             FROM tb_pencairan_afiliator p
             JOIN tb_affiliators a ON p.id_affiliator = a.id
             ORDER BY p.tanggal_pencairan DESC
             LIMIT 15'
        )->fetchAll();
    }

    private function participantFilters(?int $eventId, string $search): array
    {
        $conditions = ['1=1'];
        $parameters = [];
        if ($eventId) {
            $conditions[] = 'p.id_acara = :filter_event';
            $parameters['filter_event'] = $eventId;
        }
        if ($search !== '') {
            $conditions[] = '(p.nama_peserta LIKE :search1 OR p.email LIKE :search2
                OR p.no_whatsapp LIKE :search3 OR a.nama_acara LIKE :search4
                OR af.nama_lengkap LIKE :search5)';
            for ($index = 1; $index <= 5; $index++) {
                $parameters['search' . $index] = '%' . $search . '%';
            }
        }

        return [implode(' AND ', $conditions), $parameters];
    }

    private function affiliateFilters(string $search): array
    {
        $conditions = ['1=1'];
        $parameters = [];
        if ($search !== '') {
            $conditions[] = '(a.nama_lengkap LIKE :search_aff1 OR a.kode_referral LIKE :search_aff2
                OR a.no_whatsapp LIKE :search_aff3)';
            for ($index = 1; $index <= 3; $index++) {
                $parameters['search_aff' . $index] = '%' . $search . '%';
            }
        }

        return [implode(' AND ', $conditions), $parameters];
    }
}
