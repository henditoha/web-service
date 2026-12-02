<?php

declare(strict_types=1);

final class MembershipLicenseService
{
    public function __construct(private MembershipRepository $repository)
    {
    }

    public function issue(int $memberId, int $appId, string $machineId): string
    {
        $machineId = trim($machineId);
        if (preg_match('/^[A-Za-z0-9._:-]{8,128}$/D', $machineId) !== 1) {
            throw new InvalidArgumentException('Machine ID harus 8-128 karakter (huruf, angka, titik, garis, atau titik dua).');
        }

        $member = $this->repository->findMemberById($memberId);
        $app = $this->repository->findApp($appId);
        if ($member === null || !(bool)$member['is_active'] || $app === null) {
            throw new RuntimeException('Keanggotaan tidak aktif atau aplikasi tidak tersedia.');
        }

        $salt = Env::get('MEMBERSHIP_LICENSE_SALT');
        if ($salt === null) {
            throw new RuntimeException('Generator lisensi belum dikonfigurasi oleh administrator.');
        }

        $expiresOn = (new DateTimeImmutable(
            (string)$member['expires_at'],
            new DateTimeZone('Asia/Jakarta')
        ))->format('Ymd');
        $licenseType = 'PREM';
        $raw = $machineId . '_' . $expiresOn . '_' . $licenseType . '_' . $salt;
        $hash = strtoupper(hash('sha256', $raw));
        $license = $expiresOn . '-' . $licenseType . '-' . $hash;
        $this->repository->saveLicense(
            $memberId,
            $appId,
            hash('sha256', $machineId),
            $license,
            $expiresOn
        );

        return $license;
    }
}
