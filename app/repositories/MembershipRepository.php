<?php

declare(strict_types=1);

final class MembershipRepository
{
    private MembershipAppRepository $apps;
    private MembershipCatalogRepository $catalog;
    private MembershipLicenseRepository $licenses;
    private MembershipPasswordResetRepository $passwordResets;
    private MembershipPaymentRepository $payments;
    private MembershipDirectoryRepository $directory;
    private MembershipAccountRepository $accounts;

    public function __construct(PDO $pdo)
    {
        $this->apps = new MembershipAppRepository($pdo);
        $this->catalog = new MembershipCatalogRepository($pdo);
        $this->licenses = new MembershipLicenseRepository($pdo);
        $this->passwordResets = new MembershipPasswordResetRepository($pdo);
        $this->payments = new MembershipPaymentRepository($pdo);
        $this->directory = new MembershipDirectoryRepository($pdo);
        $this->accounts = new MembershipAccountRepository($pdo);
    }

    public function findActivePlans(): array
    {
        return $this->catalog->findActivePlans();
    }

    public function findPlansForAdmin(): array
    {
        return $this->catalog->findPlansForAdmin();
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
        $this->catalog->savePlan(
            $id,
            $name,
            $price,
            $expiryMode,
            $durationDays,
            $fixedExpiresOn,
            $paymentInstructions,
            $isActive
        );
    }

    public function findMemberByEmail(string $email): ?array
    {
        return $this->accounts->findMemberByEmail($email);
    }

    public function findMemberById(int $id): ?array
    {
        return $this->accounts->findMemberById($id);
    }

    public function createMemberAccount(string $fullName, string $email, string $password): int
    {
        return $this->accounts->createMemberAccount($fullName, $email, $password);
    }

    public function updateMemberProfile(
        int $memberId,
        string $category,
        string $fullName,
        ?string $institutionName,
        string $phone,
        ?string $gender,
        ?string $occupation,
        ?string $institutionType,
        ?string $contactPosition,
        string $addressLine,
        string $regionCode,
        ?string $postalCode
    ): void {
        $this->accounts->updateMemberProfile(
            $memberId,
            $category,
            $fullName,
            $institutionName,
            $phone,
            $gender,
            $occupation,
            $institutionType,
            $contactPosition,
            $addressLine,
            $regionCode,
            $postalCode
        );
    }

    public function findRegionOptions(string $parentCode): array
    {
        return $this->directory->findRegionOptions($parentCode);
    }

    public function findRegionPath(string $regionCode): array
    {
        return $this->directory->findRegionPath($regionCode);
    }

    public function findRegionPaths(array $regionCodes): array
    {
        return $this->directory->findRegionPaths($regionCodes);
    }

    public function isLeafRegion(string $regionCode): bool
    {
        return $this->directory->isLeafRegion($regionCode);
    }

    public function searchMembersForAdmin(
        string $search,
        string $membershipType,
        string $status,
        string $provinceCode,
        string $cityCode,
        int $limit,
        int $offset
    ): array {
        return $this->directory->searchMembersForAdmin(
            $search,
            $membershipType,
            $status,
            $provinceCode,
            $cityCode,
            $limit,
            $offset
        );
    }

    public function countMembersForAdmin(
        string $search,
        string $membershipType,
        string $status,
        string $provinceCode,
        string $cityCode
    ): int {
        return $this->directory->countMembersForAdmin(
            $search,
            $membershipType,
            $status,
            $provinceCode,
            $cityCode
        );
    }

    public function getMembershipSummary(): array
    {
        return $this->directory->getMembershipSummary();
    }

    public function getMemberCountsByProvince(): array
    {
        return $this->directory->getMemberCountsByProvince();
    }

    public function findMemberByResetEmail(string $email): ?array
    {
        return $this->passwordResets->findMemberByResetEmail($email);
    }

    public function createPasswordResetToken(int $memberId, string $tokenHash): bool
    {
        return $this->passwordResets->createPasswordResetToken($memberId, $tokenHash);
    }

    public function isPasswordResetTokenValid(string $tokenHash): bool
    {
        return $this->passwordResets->isPasswordResetTokenValid($tokenHash);
    }

    public function resetMemberPassword(string $tokenHash, string $passwordHash): void
    {
        $this->passwordResets->resetMemberPassword($tokenHash, $passwordHash);
    }

    public function isMemberActive(int $id): bool
    {
        return $this->accounts->isMemberActive($id);
    }

    public function createPayment(int $memberId, int $planId, string $proofPath): void
    {
        $this->payments->createPayment($memberId, $planId, $proofPath);
    }

    public function findPaymentsForMember(int $memberId): array
    {
        return $this->payments->findPaymentsForMember($memberId);
    }

    public function findPaymentsForAdmin(): array
    {
        return $this->payments->findPaymentsForAdmin();
    }

    public function findProofPath(int $paymentId): ?string
    {
        return $this->payments->findProofPath($paymentId);
    }

    public function reviewPayment(int $paymentId, int $adminId, bool $approve, string $note): void
    {
        $this->payments->reviewPayment($paymentId, $adminId, $approve, $note);
    }

    public function saveSetting(string $key, string $value): void
    {
        $this->catalog->saveSetting($key, $value);
    }

    public function getSetting(string $key): ?string
    {
        return $this->catalog->getSetting($key);
    }

    public function findActiveApps(): array
    {
        return $this->apps->findActiveApps();
    }

    public function findAppsForAdmin(): array
    {
        return $this->apps->findAppsForAdmin();
    }

    public function findApp(int $appId, bool $activeOnly = true): ?array
    {
        return $this->apps->findApp($appId, $activeOnly);
    }

    public function createApp(string $name, string $description, string $appUrl): void
    {
        $this->apps->createApp($name, $description, $appUrl);
    }

    public function updateAppFile(int $appId, string $filePath, string $originalName): void
    {
        $this->apps->updateAppFile($appId, $filePath, $originalName);
    }

    public function updateAppDetails(int $appId, string $name, string $description, string $appUrl): void
    {
        $this->apps->updateAppDetails($appId, $name, $description, $appUrl);
    }

    public function setAppActive(int $appId, bool $active): void
    {
        $this->apps->setAppActive($appId, $active);
    }

    public function saveLicense(
        int $memberId,
        int $appId,
        string $hardwareIdHash,
        string $licenseKey,
        string $expiresOn
    ): void {
        $this->licenses->saveLicense($memberId, $appId, $hardwareIdHash, $licenseKey, $expiresOn);
    }

}
