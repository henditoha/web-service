<?php

declare(strict_types=1);

final class MembershipCatalogRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findActivePlans(): array
    {
        return $this->pdo->query(
            'SELECT id, category, name, price, expiry_mode, duration_days,
                    fixed_expires_on, payment_instructions
             FROM membership_plans
             WHERE is_active = 1 AND price > 0
                 AND ((expiry_mode = "duration" AND duration_days > 0)
                   OR (expiry_mode = "fixed_date" AND fixed_expires_on >= CURDATE()))
             ORDER BY category'
        )->fetchAll();
    }

    public function findPlansForAdmin(): array
    {
        return $this->pdo->query(
            'SELECT id, category, name, price, expiry_mode, duration_days,
                    fixed_expires_on, payment_instructions, is_active
             FROM membership_plans
             ORDER BY category'
        )->fetchAll();
    }

    public function savePlan(
        int $id,
        string $name,
        float $price,
        string $expiryMode,
        int $durationDays,
        ?string $fixedExpiresOn,
        string $paymentInstructions,
        bool $isActive
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE membership_plans
             SET name = :name, price = :price, expiry_mode = :expiry_mode,
                 duration_days = :duration_days, fixed_expires_on = :fixed_expires_on,
                 payment_instructions = :instructions, is_active = :is_active
             WHERE id = :id'
        );
        $stmt->execute([
            'name' => $name,
            'price' => $price,
            'expiry_mode' => $expiryMode,
            'duration_days' => $durationDays,
            'fixed_expires_on' => $fixedExpiresOn,
            'instructions' => $paymentInstructions,
            'is_active' => $isActive ? 1 : 0,
            'id' => $id,
        ]);
    }

    public function saveSetting(string $key, string $value): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO membership_settings (setting_key, setting_value)
             VALUES (:setting_key, :setting_value)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        $stmt->execute(['setting_key' => $key, 'setting_value' => $value]);
    }

    public function getSetting(string $key): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT setting_value FROM membership_settings WHERE setting_key = :setting_key LIMIT 1'
        );
        $stmt->execute(['setting_key' => $key]);
        $value = $stmt->fetchColumn();

        return is_string($value) ? $value : null;
    }
}
