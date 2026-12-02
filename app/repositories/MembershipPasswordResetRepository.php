<?php

declare(strict_types=1);

final class MembershipPasswordResetRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findMemberByResetEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, full_name, email FROM membership_members
             WHERE email = :email LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $member = $stmt->fetch();

        return is_array($member) ? $member : null;
    }

    public function createPasswordResetToken(int $memberId, string $tokenHash): bool
    {
        $this->pdo->beginTransaction();
        try {
            $lockMember = $this->pdo->prepare(
                'SELECT id FROM membership_members WHERE id = :member_id FOR UPDATE'
            );
            $lockMember->execute(['member_id' => $memberId]);
            if ($lockMember->fetchColumn() === false) {
                $this->pdo->commit();
                return false;
            }

            $rateLimit = $this->pdo->prepare(
                'SELECT COUNT(*) FROM membership_password_resets
                 WHERE member_id = :member_id
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)'
            );
            $rateLimit->execute(['member_id' => $memberId]);
            if ((int)$rateLimit->fetchColumn() > 0) {
                $this->pdo->commit();
                return false;
            }

            $invalidate = $this->pdo->prepare(
                'UPDATE membership_password_resets
                 SET used_at = COALESCE(used_at, NOW())
                 WHERE member_id = :member_id AND used_at IS NULL'
            );
            $invalidate->execute(['member_id' => $memberId]);

            $insert = $this->pdo->prepare(
                'INSERT INTO membership_password_resets
                    (member_id, token_hash, expires_at)
                 VALUES (:member_id, :token_hash, DATE_ADD(NOW(), INTERVAL 30 MINUTE))'
            );
            $insert->execute(['member_id' => $memberId, 'token_hash' => $tokenHash]);
            $this->pdo->commit();

            return true;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function isPasswordResetTokenValid(string $tokenHash): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM membership_password_resets
             WHERE token_hash = :token_hash AND used_at IS NULL
               AND expires_at > NOW() LIMIT 1'
        );
        $stmt->execute(['token_hash' => $tokenHash]);

        return $stmt->fetchColumn() !== false;
    }

    public function resetMemberPassword(string $tokenHash, string $passwordHash): void
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT id, member_id FROM membership_password_resets
                 WHERE token_hash = :token_hash AND used_at IS NULL
                   AND expires_at > NOW() FOR UPDATE'
            );
            $stmt->execute(['token_hash' => $tokenHash]);
            $reset = $stmt->fetch();
            if (!is_array($reset)) {
                throw new RuntimeException('Tautan reset tidak valid atau sudah kedaluwarsa.');
            }

            $updatePassword = $this->pdo->prepare(
                'UPDATE membership_members SET password_hash = :password_hash WHERE id = :member_id'
            );
            $updatePassword->execute([
                'password_hash' => $passwordHash,
                'member_id' => (int)$reset['member_id'],
            ]);
            $invalidate = $this->pdo->prepare(
                'UPDATE membership_password_resets
                 SET used_at = COALESCE(used_at, NOW())
                 WHERE member_id = :member_id AND used_at IS NULL'
            );
            $invalidate->execute(['member_id' => (int)$reset['member_id']]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
