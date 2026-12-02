<?php

declare(strict_types=1);

final class MembershipLicenseRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function saveLicense(
        int $memberId,
        int $appId,
        string $hardwareIdHash,
        string $licenseKey,
        string $expiresOn
    ): void {
        $stmt = $this->pdo->prepare(
            'INSERT INTO membership_licenses
                (member_id, app_id, hardware_id_hash, license_key, expires_on)
             VALUES (:member_id, :app_id, :hardware_hash, :license_key, :expires_on)
             ON DUPLICATE KEY UPDATE
                license_key = VALUES(license_key),
                expires_on = VALUES(expires_on),
                generated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([
            'member_id' => $memberId,
            'app_id' => $appId,
            'hardware_hash' => $hardwareIdHash,
            'license_key' => $licenseKey,
            'expires_on' => $expiresOn,
        ]);
    }
}
