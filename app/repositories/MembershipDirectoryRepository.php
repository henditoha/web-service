<?php

declare(strict_types=1);

final class MembershipDirectoryRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findRegionOptions(string $parentCode): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT region_code, region_name
             FROM tbl_regions
             WHERE parent_code = :parent_code AND region_code <> "0"
             ORDER BY region_name'
        );
        $stmt->execute(['parent_code' => $parentCode]);

        return array_map(
            static fn(array $region): array => [
                'region_code' => (string)$region['region_code'],
                'region_name' => (string)$region['region_name'],
            ],
            $stmt->fetchAll()
        );
    }

    public function findRegionPath(string $regionCode): array
    {
        $path = [];
        $code = $regionCode;
        for ($depth = 0; $depth < 8 && $code !== '' && $code !== '0'; $depth++) {
            $stmt = $this->pdo->prepare(
                'SELECT region_code, region_name, parent_code
                 FROM tbl_regions WHERE region_code = :region_code LIMIT 1'
            );
            $stmt->execute(['region_code' => $code]);
            $region = $stmt->fetch();
            if (!is_array($region)) {
                return [];
            }
            $path[] = [
                'region_code' => (string)$region['region_code'],
                'region_name' => (string)$region['region_name'],
            ];
            $code = (string)($region['parent_code'] ?? '');
        }

        if ($code !== '' && $code !== '0') {
            return [];
        }

        return array_reverse($path);
    }

    public function findRegionPaths(array $regionCodes): array
    {
        $requestedCodes = array_values(array_unique(array_filter(
            array_map(static fn($code): string => (string)$code, $regionCodes),
            static fn(string $code): bool => $code !== '' && $code !== '0'
        )));
        $pendingCodes = $requestedCodes;
        $regions = [];

        for ($depth = 0; $depth < 8 && $pendingCodes !== []; $depth++) {
            $placeholders = implode(',', array_fill(0, count($pendingCodes), '?'));
            $stmt = $this->pdo->prepare(
                'SELECT region_code, region_name, parent_code
                 FROM tbl_regions WHERE region_code IN (' . $placeholders . ')'
            );
            $stmt->execute($pendingCodes);
            $nextCodes = [];
            foreach ($stmt->fetchAll() as $region) {
                $code = (string)$region['region_code'];
                $parentCode = (string)($region['parent_code'] ?? '');
                $regions[$code] = [
                    'name' => (string)$region['region_name'],
                    'parent_code' => $parentCode,
                ];
                if ($parentCode !== '' && $parentCode !== '0' && !isset($regions[$parentCode])) {
                    $nextCodes[$parentCode] = $parentCode;
                }
            }
            $pendingCodes = array_values($nextCodes);
        }

        $paths = [];
        foreach ($requestedCodes as $requestedCode) {
            $path = [];
            $code = $requestedCode;
            $visited = [];
            $validPath = true;
            while ($code !== '' && $code !== '0') {
                if (isset($visited[$code]) || !isset($regions[$code])) {
                    $validPath = false;
                    break;
                }
                $visited[$code] = true;
                $path[] = $regions[$code]['name'];
                $code = $regions[$code]['parent_code'];
            }
            $paths[$requestedCode] = $validPath ? array_reverse($path) : [];
        }

        return $paths;
    }

    public function isLeafRegion(string $regionCode): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM tbl_regions WHERE region_code = :region_code LIMIT 1'
        );
        $stmt->execute(['region_code' => $regionCode]);
        if ($stmt->fetchColumn() === false) {
            return false;
        }

        $children = $this->pdo->prepare(
            'SELECT 1 FROM tbl_regions WHERE parent_code = :parent_code LIMIT 1'
        );
        $children->execute(['parent_code' => $regionCode]);

        return $children->fetchColumn() === false;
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
        [$where, $parameters] = $this->memberFilters(
            $search,
            $membershipType,
            $status,
            $provinceCode,
            $cityCode
        );
        $stmt = $this->pdo->prepare(
            'SELECT m.id, m.category, m.full_name, m.institution_name, m.email, m.phone,
                    m.status, m.expires_at, m.address_line, m.region_code, m.postal_code,
                    CASE WHEN m.status = "active" AND m.expires_at > NOW()
                         THEN CONCAT("premium_", m.category)
                         ELSE "free" END AS membership_type
             FROM membership_members m' . $where . '
             ORDER BY m.id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $name => $value) {
            $stmt->bindValue(':' . $name, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function countMembersForAdmin(
        string $search,
        string $membershipType,
        string $status,
        string $provinceCode,
        string $cityCode
    ): int {
        [$where, $parameters] = $this->memberFilters(
            $search,
            $membershipType,
            $status,
            $provinceCode,
            $cityCode
        );
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM membership_members m' . $where);
        $stmt->execute($parameters);

        return (int)$stmt->fetchColumn();
    }

    public function getMembershipSummary(): array
    {
        $row = $this->pdo->query(
            'SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status <> "active" OR expires_at IS NULL OR expires_at <= NOW()
                             THEN 1 ELSE 0 END) AS free,
                    SUM(CASE WHEN category = "personal" AND status = "active" AND expires_at > NOW()
                             THEN 1 ELSE 0 END) AS premium_personal,
                    SUM(CASE WHEN category = "institution" AND status = "active" AND expires_at > NOW()
                             THEN 1 ELSE 0 END) AS premium_institution
             FROM membership_members'
        )->fetch();

        return [
            'total' => (int)($row['total'] ?? 0),
            'free' => (int)($row['free'] ?? 0),
            'premium_personal' => (int)($row['premium_personal'] ?? 0),
            'premium_institution' => (int)($row['premium_institution'] ?? 0),
        ];
    }

    public function getMemberCountsByProvince(): array
    {
        $joins = [];
        for ($level = 1; $level < 8; $level++) {
            $previousLevel = $level - 1;
            $joins[] = 'LEFT JOIN tbl_regions region' . $level
                . ' ON region' . $level . '.region_code = region' . $previousLevel . '.parent_code';
        }

        $provinceCode = 'COALESCE(' . implode(', ', array_map(
            static fn(int $level): string => 'CASE WHEN region' . $level
                . '.parent_code = "0" AND region' . $level . '.region_code <> "0"'
                . ' THEN region' . $level . '.region_code END',
            range(7, 0)
        )) . ')';
        $provinceName = 'COALESCE(' . implode(', ', array_map(
            static fn(int $level): string => 'CASE WHEN region' . $level
                . '.parent_code = "0" AND region' . $level . '.region_code <> "0"'
                . ' THEN region' . $level . '.region_name END',
            range(7, 0)
        )) . ', "Belum mengisi provinsi")';

        $stmt = $this->pdo->query(
            'SELECT ' . $provinceCode . ' AS province_code,
                    ' . $provinceName . ' AS province_name,
                    COUNT(m.id) AS member_count
             FROM membership_members m
             LEFT JOIN tbl_regions region0 ON region0.region_code = m.region_code
             ' . implode(' ', $joins) . '
             GROUP BY province_code, province_name
             ORDER BY member_count DESC, province_name ASC'
        );

        return array_map(
            static fn(array $row): array => [
                'province_code' => $row['province_code'] !== null ? (string)$row['province_code'] : '',
                'province_name' => (string)$row['province_name'],
                'member_count' => (int)$row['member_count'],
            ],
            $stmt->fetchAll()
        );
    }

    private function memberFilters(
        string $search,
        string $membershipType,
        string $status,
        string $provinceCode,
        string $cityCode
    ): array {
        $conditions = [];
        $parameters = [];
        if ($search !== '') {
            $conditions[] = '(m.full_name LIKE :name_search OR m.email LIKE :email_search
                OR m.phone LIKE :phone_search OR m.institution_name LIKE :institution_search)';
            $term = '%' . $search . '%';
            $parameters['name_search'] = $term;
            $parameters['email_search'] = $term;
            $parameters['phone_search'] = $term;
            $parameters['institution_search'] = $term;
        }
        if ($membershipType === 'free') {
            $conditions[] = '(m.status <> "active" OR m.expires_at IS NULL OR m.expires_at <= NOW())';
        } elseif ($membershipType === 'premium_personal') {
            $conditions[] = 'm.category = "personal" AND m.status = "active" AND m.expires_at > NOW()';
        } elseif ($membershipType === 'premium_institution') {
            $conditions[] = 'm.category = "institution" AND m.status = "active" AND m.expires_at > NOW()';
        }
        if ($status !== '') {
            if ($status === 'active') {
                $conditions[] = 'm.status = "active" AND m.expires_at > NOW()';
            } elseif ($status === 'expired') {
                $conditions[] = 'm.status = "active" AND (m.expires_at IS NULL OR m.expires_at <= NOW())';
            } else {
                $conditions[] = 'm.status = :status';
                $parameters['status'] = $status;
            }
        }
        if ($provinceCode !== '') {
            $conditions[] = $this->regionAncestorCondition($provinceCode, 'province', $parameters);
        }
        if ($cityCode !== '') {
            $conditions[] = $this->regionAncestorCondition($cityCode, 'city', $parameters);
        }

        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), $parameters];
    }

    private function regionAncestorCondition(
        string $regionCode,
        string $parameterPrefix,
        array &$parameters
    ): string {
        $joins = [];
        $matches = [];
        for ($level = 0; $level < 8; $level++) {
            if ($level > 0) {
                $previousLevel = $level - 1;
                $joins[] = 'LEFT JOIN tbl_regions region' . $level
                    . ' ON region' . $level . '.region_code = region' . $previousLevel . '.parent_code';
            }
            $parameterName = $parameterPrefix . '_region_' . $level;
            $matches[] = 'region' . $level . '.region_code = :' . $parameterName;
            $parameters[$parameterName] = $regionCode;
        }

        return 'EXISTS (SELECT 1 FROM tbl_regions region0 '
            . implode(' ', $joins)
            . ' WHERE region0.region_code = m.region_code AND (' . implode(' OR ', $matches) . '))';
    }
}
