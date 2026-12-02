<?php

declare(strict_types=1);

final class MembershipPaymentRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function createPayment(int $memberId, int $planId, string $proofPath): void
    {
        $this->pdo->beginTransaction();
        try {
            $memberQuery = $this->pdo->prepare(
                'SELECT id, category, institution_name, phone
                 FROM membership_members WHERE id = :id FOR UPDATE'
            );
            $memberQuery->execute(['id' => $memberId]);
            $member = $memberQuery->fetch();
            if (!is_array($member)) {
                throw new RuntimeException('Akun anggota tidak ditemukan.');
            }
            if (trim((string)$member['phone']) === ''
                || ($member['category'] === 'institution'
                    && trim((string)($member['institution_name'] ?? '')) === '')
            ) {
                throw new RuntimeException('Lengkapi data profil sebelum mengajukan upgrade premium.');
            }

            $pending = $this->pdo->prepare(
                'SELECT 1 FROM membership_payments
                 WHERE member_id = :member_id AND status = "submitted"
                 LIMIT 1'
            );
            $pending->execute(['member_id' => $memberId]);
            if ($pending->fetchColumn() !== false) {
                throw new RuntimeException('Pengajuan pembayaran Anda masih menunggu verifikasi admin.');
            }

            $plan = $this->findPlanForPayment($planId, (string)$member['category']);
            if ($plan === null) {
                throw new RuntimeException('Paket keanggotaan tidak tersedia.');
            }

            $this->insertPayment($memberId, $plan, $proofPath);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function findPaymentsForMember(int $memberId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, plan_name, amount, expiry_mode, duration_days, fixed_expires_on,
                    proof_path, status, review_note, submitted_at, reviewed_at
             FROM membership_payments WHERE member_id = :member_id
             ORDER BY id DESC'
        );
        $stmt->execute(['member_id' => $memberId]);

        return $stmt->fetchAll();
    }

    public function findPaymentsForAdmin(): array
    {
        return $this->pdo->query(
            'SELECT p.id, p.member_id, p.plan_name, p.amount, p.expiry_mode,
                    p.duration_days, p.fixed_expires_on, p.proof_path, p.status,
                    p.review_note, p.submitted_at, m.full_name, m.institution_name,
                    m.email, m.phone, m.category
             FROM membership_payments p
             JOIN membership_members m ON m.id = p.member_id
             ORDER BY FIELD(p.status, "submitted", "rejected", "approved"), p.id DESC'
        )->fetchAll();
    }

    public function findProofPath(int $paymentId): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT proof_path FROM membership_payments WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $paymentId]);
        $path = $stmt->fetchColumn();

        return is_string($path) ? $path : null;
    }

    public function reviewPayment(int $paymentId, int $adminId, bool $approve, string $note): void
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT p.member_id, p.status, p.expiry_mode, p.duration_days, p.fixed_expires_on,
                        m.expires_at, m.status AS member_status
                 FROM membership_payments p
                 JOIN membership_members m ON m.id = p.member_id
                 WHERE p.id = :id FOR UPDATE'
            );
            $stmt->execute(['id' => $paymentId]);
            $payment = $stmt->fetch();
            if (!is_array($payment) || $payment['status'] !== 'submitted') {
                throw new RuntimeException('Pembayaran tidak ditemukan atau sudah ditinjau.');
            }
            if ($approve && $payment['expiry_mode'] === 'fixed_date') {
                $fixedExpiry = new DateTimeImmutable(
                    (string)$payment['fixed_expires_on'] . ' 23:59:59',
                    new DateTimeZone('Asia/Jakarta')
                );
                if ($fixedExpiry < new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'))) {
                    throw new RuntimeException('Tanggal kedaluwarsa paket sudah lewat. Perbarui paket sebelum menyetujui pembayaran.');
                }
            }

            $review = $this->pdo->prepare(
                'UPDATE membership_payments
                 SET status = :status, review_note = :note, reviewed_by = :admin_id,
                     reviewed_at = CURRENT_TIMESTAMP
                 WHERE id = :id'
            );
            $review->execute([
                'status' => $approve ? 'approved' : 'rejected',
                'note' => $note !== '' ? $note : null,
                'admin_id' => $adminId,
                'id' => $paymentId,
            ]);

            if ($approve) {
                $timezone = new DateTimeZone('Asia/Jakarta');
                if ($payment['expiry_mode'] === 'fixed_date') {
                    $fixedExpiry = new DateTimeImmutable(
                        (string)$payment['fixed_expires_on'] . ' 23:59:59',
                        $timezone
                    );
                    if ($payment['member_status'] === 'active' && $payment['expires_at'] !== null) {
                        $currentExpiry = new DateTimeImmutable((string)$payment['expires_at'], $timezone);
                        if ($currentExpiry > $fixedExpiry) {
                            $fixedExpiry = $currentExpiry;
                        }
                    }
                    $expiresAt = $fixedExpiry->format('Y-m-d H:i:s');
                } else {
                    $currentExpiration = $payment['member_status'] === 'active'
                        && $payment['expires_at'] !== null
                        && strtotime((string)$payment['expires_at']) > time()
                        ? new DateTimeImmutable((string)$payment['expires_at'], $timezone)
                        : new DateTimeImmutable('now', $timezone);
                    $expiresAt = $currentExpiration
                        ->modify('+' . (int)$payment['duration_days'] . ' days')
                        ->format('Y-m-d H:i:s');
                }
                $activation = $this->pdo->prepare(
                    'UPDATE membership_members
                     SET status = "active", expires_at = :expires_at WHERE id = :member_id'
                );
                $activation->execute([
                    'expires_at' => $expiresAt,
                    'member_id' => (int)$payment['member_id'],
                ]);
            } elseif ($payment['member_status'] !== 'active') {
                $this->pdo->prepare(
                    'UPDATE membership_members SET status = "pending" WHERE id = :id'
                )->execute(['id' => (int)$payment['member_id']]);
            }

            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function findPlanForPayment(int $planId, string $category): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, price, expiry_mode, duration_days, fixed_expires_on
             FROM membership_plans
             WHERE id = :id AND category = :category AND is_active = 1
                 AND price > 0
                 AND ((expiry_mode = "duration" AND duration_days > 0)
                   OR (expiry_mode = "fixed_date" AND fixed_expires_on >= CURDATE()))
             LIMIT 1'
        );
        $stmt->execute(['id' => $planId, 'category' => $category]);
        $plan = $stmt->fetch();

        return is_array($plan) ? $plan : null;
    }

    private function insertPayment(int $memberId, array $plan, string $proofPath): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO membership_payments
                (member_id, plan_id, plan_name, amount, expiry_mode, duration_days,
                 fixed_expires_on, proof_path, status)
             VALUES (:member_id, :plan_id, :plan_name, :amount, :expiry_mode,
                     :duration_days, :fixed_expires_on, :proof_path, "submitted")'
        );
        $stmt->execute([
            'member_id' => $memberId,
            'plan_id' => $plan['id'],
            'plan_name' => $plan['name'],
            'amount' => $plan['price'],
            'expiry_mode' => $plan['expiry_mode'],
            'duration_days' => $plan['duration_days'],
            'fixed_expires_on' => $plan['expiry_mode'] === 'fixed_date' ? $plan['fixed_expires_on'] : null,
            'proof_path' => $proofPath,
        ]);
    }
}
