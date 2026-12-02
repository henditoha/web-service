<?php

declare(strict_types=1);

final class MembershipAccountRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findMemberByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, category, full_name, institution_name, email, phone, password_hash, status, expires_at
             FROM membership_members WHERE email = :email LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $member = $stmt->fetch();

        return is_array($member) ? $member : null;
    }

    public function findMemberById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, category, full_name, institution_name, email, phone, status, expires_at,
                    gender, occupation, institution_type, contact_position,
                    address_line, region_code, postal_code,
                    (status = "active" AND expires_at > NOW()) AS is_active
             FROM membership_members WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $member = $stmt->fetch();

        return is_array($member) ? $member : null;
    }

    public function createMemberAccount(string $fullName, string $email, string $password): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO membership_members
                (category, full_name, email, phone, password_hash)
             VALUES (:category, :full_name, :email, "", :password_hash)'
        );
        $stmt->execute([
            'category' => 'personal',
            'full_name' => $fullName,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);

        return (int)$this->pdo->lastInsertId();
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
        $stmt = $this->pdo->prepare(
            'UPDATE membership_members
             SET category = :category, full_name = :full_name,
                 institution_name = :institution_name, phone = :phone,
                 gender = :gender, occupation = :occupation,
                 institution_type = :institution_type, contact_position = :contact_position,
                 address_line = :address_line, region_code = :region_code,
                 postal_code = :postal_code
             WHERE id = :id'
        );
        $stmt->execute([
            'category' => $category,
            'full_name' => $fullName,
            'institution_name' => $institutionName,
            'phone' => $phone,
            'gender' => $gender,
            'occupation' => $occupation,
            'institution_type' => $institutionType,
            'contact_position' => $contactPosition,
            'address_line' => $addressLine,
            'region_code' => $regionCode,
            'postal_code' => $postalCode,
            'id' => $memberId,
        ]);
    }

    public function isMemberActive(int $id): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM membership_members
             WHERE id = :id AND status = "active" AND expires_at > NOW() LIMIT 1'
        );
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }
}
