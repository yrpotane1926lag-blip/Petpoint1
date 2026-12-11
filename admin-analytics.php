<?php

function adminAnalyticsMonths(DateTimeImmutable $currentMonth, array $submissionRows, array $completionRows): array
{
    $submitted = array_column($submissionRows, 'total', 'month_key');
    $completed = array_column($completionRows, 'total', 'month_key');
    $months = [];
    for ($offset = 5; $offset >= 0; $offset--) {
        $month = $currentMonth->modify("-{$offset} months");
        $key = $month->format('Y-m');
        $months[] = [
            'label' => $month->format('M Y'),
            'submitted' => (int) ($submitted[$key] ?? 0),
            'completed' => (int) ($completed[$key] ?? 0),
        ];
    }
    return $months;
}

function adminAnalyticsSummary(array $counts): array
{
    $completed = (int) ($counts['Completed'] ?? 0);
    $closed = $completed + ($counts['Rejected'] ?? 0) + ($counts['Withdrawn'] ?? 0);
    return [
        'total' => array_sum($counts),
        'open' => ($counts['Pending'] ?? 0) + ($counts['Under Review'] ?? 0) + ($counts['Approved'] ?? 0),
        'completed' => $completed,
        'closed' => $closed,
        'completion_share' => $closed > 0 ? number_format(100 * $completed / $closed, 1) . '%' : 'N/A',
    ];
}

function adminAnalyticsData(mysqli $conn, array $counts, array $outcomeLabels): array
{
    $read = static function (string $sql, array $params = []) use ($conn): array {
        if (!$params) {
            return $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
        }
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    };
    $firstDay = $conn->query("SELECT DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')")->fetch_column();
    $currentMonth = new DateTimeImmutable($firstDay);
    $start = $currentMonth->modify('-5 months')->format('Y-m-d');
    $months = adminAnalyticsMonths($currentMonth,
        $read("SELECT DATE_FORMAT(created_at, '%Y-%m') AS month_key, COUNT(*) AS total
            FROM adoption_applications WHERE created_at >= ? AND created_at <= CURRENT_TIMESTAMP
            GROUP BY month_key", [$start]),
        $read("SELECT DATE_FORMAT(completed_at, '%Y-%m') AS month_key, COUNT(*) AS total FROM (
                SELECT MIN(h.created_at) AS completed_at FROM application_status_history h
                JOIN adoption_applications aa ON aa.id = h.application_id AND aa.status = 'Completed'
                WHERE h.status = 'Completed' AND h.created_at >= aa.created_at
                GROUP BY h.application_id
            ) completions WHERE completed_at >= ? AND completed_at <= CURRENT_TIMESTAMP GROUP BY month_key", [$start])
    );
    $availability = $read("SELECT status AS label, COUNT(*) AS total FROM pets GROUP BY status ORDER BY total DESC, label");
    $gender = $read("SELECT gender AS label, COUNT(*) AS total FROM pets GROUP BY gender ORDER BY total DESC, label");
    $types = $read("SELECT type AS label, COUNT(*) AS total FROM pets GROUP BY type ORDER BY total DESC, label");
    $demand = $read("SELECT p.type AS label, COUNT(*) AS applications, SUM(aa.status = 'Completed') AS completed
        FROM adoption_applications aa JOIN pets p ON p.id = aa.pet_id
        GROUP BY p.type ORDER BY applications DESC, label");
    $queues = $read("SELECT p.name, p.type, p.status, COUNT(*) AS queued, MIN(aa.created_at) AS oldest
        FROM adoption_applications aa JOIN pets p ON p.id = aa.pet_id
        WHERE aa.status IN ('Pending', 'Under Review') AND p.status <> 'Adopted'
        GROUP BY p.id, p.name, p.type, p.status ORDER BY queued DESC, oldest, p.id LIMIT 5");
    $queueTotals = $conn->query("SELECT COUNT(*) AS applicants, COUNT(DISTINCT aa.pet_id) AS pets
        FROM adoption_applications aa JOIN pets p ON p.id = aa.pet_id
        WHERE aa.status IN ('Pending', 'Under Review') AND p.status <> 'Adopted'")->fetch_assoc();

    return [
        'summary' => adminAnalyticsSummary($counts),
        'months' => $months,
        'availability' => $availability,
        'gender' => $gender,
        'types' => $types,
        'demand' => $demand,
        'queues' => $queues,
        'queue_totals' => $queueTotals,
        'outcomes' => array_combine($outcomeLabels, array_map(static fn ($status) => $counts[$status] ?? 0, $outcomeLabels)),
    ];
}
