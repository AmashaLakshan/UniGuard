<?php
/**
 * Report Model - Handles Departmental and Summary Security Reports
 */
require_once __DIR__ . '/../config/Database.php';

class Report
{
    private $conn;
    private $table = 'reports';

    public function __construct()
    {
        $database = new Database();
        $this->conn = $database->connect();
        $this->ensureSchema();
    }

    private function ensureSchema()
    {
        try {
            $colsStmt = $this->conn->query("SHOW COLUMNS FROM `{$this->table}`");
            $existing = $colsStmt->fetchAll(PDO::FETCH_COLUMN);

            $required = [
                'report_scope' => "VARCHAR(50) DEFAULT 'department'",
                'frequency' => "VARCHAR(30) DEFAULT 'Monthly'",
                'period' => "VARCHAR(100) DEFAULT NULL",
                'submitted_by_role' => "VARCHAR(50) DEFAULT 'oic'",
                'submitted_by_name' => "VARCHAR(150) DEFAULT NULL",
                'recipient' => "VARCHAR(150) DEFAULT 'Chief Security Officer'",
                'generated_type' => "VARCHAR(50) DEFAULT 'uploaded_pdf'",
                'file_url' => "VARCHAR(255) DEFAULT NULL",
                'stats_data' => "LONGTEXT DEFAULT NULL"
            ];

            foreach ($required as $col => $def) {
                if (!in_array($col, $existing)) {
                    $this->conn->exec("ALTER TABLE `{$this->table}` ADD COLUMN `{$col}` {$def}");
                }
            }
        } catch (Exception $e) {
            // Ignore if schema check fails during concurrent requests
        }
    }

    /**
     * Aggregate Live Security Stats for Reports
     *
     * @param string $scope 'department' (OIC) or 'summary' (CSO University-wide)
     * @param string|null $dept Sector or department name
     * @param string $frequency 'Daily', 'Monthly', 'Annually'
     * @param string|null $startDate YYYY-MM-DD
     * @param string|null $endDate YYYY-MM-DD
     * @return array
     */
    public function getSecurityStats($scope = 'department', $dept = null, $frequency = 'Monthly', $startDate = null, $endDate = null)
    {
        // 1. Date Range Handling
        if (!$startDate || !$endDate) {
            $now = new DateTime();
            if (strcasecmp($frequency, 'Daily') === 0) {
                $startDate = $now->format('Y-m-d 00:00:00');
                $endDate = $now->format('Y-m-d 23:59:59');
            } elseif (strcasecmp($frequency, 'Annually') === 0) {
                $startDate = $now->format('Y-01-01 00:00:00');
                $endDate = $now->format('Y-12-31 23:59:59');
            } else {
                // Monthly default
                $startDate = $now->format('Y-m-01 00:00:00');
                $endDate = $now->format('Y-m-t 23:59:59');
            }
        } else {
            if (strlen($startDate) <= 10) $startDate .= ' 00:00:00';
            if (strlen($endDate) <= 10) $endDate .= ' 23:59:59';
        }

        $stats = [
            'scope' => $scope,
            'department' => $dept ?: 'All University Sectors',
            'frequency' => ucfirst($frequency),
            'start_date' => substr($startDate, 0, 10),
            'end_date' => substr($endDate, 0, 10),
            'generated_at' => date('Y-m-d H:i:s'),
            'incidents' => [
                'total' => 0,
                'critical' => 0,
                'normal' => 0,
                'low' => 0,
                'resolved' => 0,
                'under_investigation' => 0,
                'pending' => 0,
                'by_category' => []
            ],
            'events' => [
                'total' => 0,
                'active' => 0,
                'completed' => 0,
                'attendees' => 0
            ],
            'visitors' => [
                'total' => 0,
                'pass_issued' => 0,
                'approved' => 0,
                'pending' => 0,
                'rejected' => 0
            ],
            'tasks' => [
                'total' => 0,
                'completed' => 0,
                'in_progress' => 0
            ]
        ];

        // --- A. INCIDENTS AGGREGATION ---
        try {
            $incParams = [];
            $incSql = "SELECT severity, status, category, COUNT(*) as cnt FROM incidents WHERE 1=1";
            
            // If department scope, filter by sector
            if ($scope === 'department' && !empty($dept)) {
                $incSql .= " AND (sector LIKE ? OR location LIKE ?)";
                $incParams[] = "%{$dept}%";
                $incParams[] = "%{$dept}%";
            }

            $incSql .= " GROUP BY severity, status, category";
            $incStmt = $this->conn->prepare($incSql);
            $incStmt->execute($incParams);
            $incRows = $incStmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($incRows as $row) {
                $c = (int)$row['cnt'];
                $stats['incidents']['total'] += $c;

                $sev = strtolower($row['severity'] ?? '');
                if ($sev === 'critical') {
                    $stats['incidents']['critical'] += $c;
                } elseif ($sev === 'low') {
                    $stats['incidents']['low'] += $c;
                } else {
                    $stats['incidents']['normal'] += $c;
                }

                $st = strtolower($row['status'] ?? '');
                if (strpos($st, 'resolve') !== false || strpos($st, 'close') !== false) {
                    $stats['incidents']['resolved'] += $c;
                } elseif (strpos($st, 'investigat') !== false || strpos($st, 'progress') !== false) {
                    $stats['incidents']['under_investigation'] += $c;
                } else {
                    $stats['incidents']['pending'] += $c;
                }

                $cat = $row['category'] ?: 'Security Routine';
                $stats['incidents']['by_category'][$cat] = ($stats['incidents']['by_category'][$cat] ?? 0) + $c;
            }
        } catch (Exception $e) {}

        // --- B. EVENTS AGGREGATION ---
        try {
            $evtParams = [];
            $evtSql = "SELECT status, expected_attendees FROM events WHERE 1=1";
            if ($scope === 'department' && !empty($dept)) {
                $evtSql .= " AND (venue LIKE ? OR assigned_oic LIKE ?)";
                $evtParams[] = "%{$dept}%";
                $evtParams[] = "%{$dept}%";
            }
            $evtStmt = $this->conn->prepare($evtSql);
            $evtStmt->execute($evtParams);
            $evtRows = $evtStmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($evtRows as $row) {
                $stats['events']['total']++;
                $st = strtolower($row['status'] ?? '');
                if ($st === 'completed') {
                    $stats['events']['completed']++;
                } else {
                    $stats['events']['active']++;
                }
                $stats['events']['attendees'] += (int)($row['expected_attendees'] ?? 0);
            }
        } catch (Exception $e) {}

        // --- C. VISITORS AGGREGATION ---
        try {
            $visParams = [];
            $visSql = "SELECT status, COUNT(*) as cnt FROM visitor_requests WHERE 1=1";
            if ($scope === 'department' && !empty($dept)) {
                $visSql .= " AND (department LIKE ? OR assigned_oic LIKE ?)";
                $visParams[] = "%{$dept}%";
                $visParams[] = "%{$dept}%";
            }
            $visSql .= " GROUP BY status";
            $visStmt = $this->conn->prepare($visSql);
            $visStmt->execute($visParams);
            $visRows = $visStmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($visRows as $row) {
                $c = (int)$row['cnt'];
                $stats['visitors']['total'] += $c;
                $st = strtolower($row['status'] ?? '');
                if ($st === 'pass issued') {
                    $stats['visitors']['pass_issued'] += $c;
                } elseif (strpos($st, 'approv') !== false || strpos($st, 'forward') !== false) {
                    $stats['visitors']['approved'] += $c;
                } elseif ($st === 'rejected') {
                    $stats['visitors']['rejected'] += $c;
                } else {
                    $stats['visitors']['pending'] += $c;
                }
            }
        } catch (Exception $e) {}

        // --- D. TASKS AGGREGATION ---
        try {
            $tskParams = [];
            $tskSql = "SELECT status, COUNT(*) as cnt FROM tasks WHERE 1=1";
            if ($scope === 'department' && !empty($dept)) {
                $tskSql .= " AND sector LIKE ?";
                $tskParams[] = "%{$dept}%";
            }
            $tskSql .= " GROUP BY status";
            $tskStmt = $this->conn->prepare($tskSql);
            $tskStmt->execute($tskParams);
            $tskRows = $tskStmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($tskRows as $row) {
                $c = (int)$row['cnt'];
                $stats['tasks']['total'] += $c;
                $st = strtolower($row['status'] ?? '');
                if ($st === 'completed') {
                    $stats['tasks']['completed'] += $c;
                } else {
                    $stats['tasks']['in_progress'] += $c;
                }
            }
        } catch (Exception $e) {}

        return $stats;
    }

    /**
     * Create / Store a New Report Record
     */
    public function create($data)
    {
        $code = $data['code'] ?? null;
        if (!$code) {
            $prefix = ($data['report_scope'] === 'summary') ? 'REP-SUM' : 'REP-OIC';
            $code = $prefix . '-' . date('Y') . '-' . str_pad(mt_rand(1, 9999), 4, '0', STR_PAD_LEFT);
        }

        $sql = "INSERT INTO `{$this->table}` (
            `code`, `title`, `report_scope`, `frequency`, `period`, `dept`, `oic_name`,
            `submitted_by_role`, `submitted_by_name`, `recipient`, `report_date`,
            `status`, `summary`, `generated_type`, `file_name`, `file_url`, `stats_data`
        ) VALUES (
            :code, :title, :report_scope, :frequency, :period, :dept, :oic_name,
            :submitted_by_role, :submitted_by_name, :recipient, :report_date,
            :status, :summary, :generated_type, :file_name, :file_url, :stats_data
        )";

        $stmt = $this->conn->prepare($sql);

        $params = [
            ':code' => $code,
            ':title' => $data['title'],
            ':report_scope' => $data['report_scope'] ?? 'department',
            ':frequency' => ucfirst($data['frequency'] ?? 'Monthly'),
            ':period' => $data['period'] ?? date('Y-m-d'),
            ':dept' => $data['dept'] ?? 'All University Sectors',
            ':oic_name' => $data['oic_name'] ?? 'Officer In Charge',
            ':submitted_by_role' => $data['submitted_by_role'] ?? 'oic',
            ':submitted_by_name' => $data['submitted_by_name'] ?? ($data['oic_name'] ?? 'Security Officer'),
            ':recipient' => $data['recipient'] ?? ($data['report_scope'] === 'summary' ? 'University Management' : 'Chief Security Officer'),
            ':report_date' => $data['report_date'] ?? date('Y-m-d'),
            ':status' => $data['status'] ?? ($data['report_scope'] === 'summary' ? 'Sent to University Management' : 'Submitted to CSO'),
            ':summary' => $data['summary'] ?? '',
            ':generated_type' => $data['generated_type'] ?? 'uploaded_pdf',
            ':file_name' => $data['file_name'] ?? 'Report.pdf',
            ':file_url' => $data['file_url'] ?? '',
            ':stats_data' => is_array($data['stats_data'] ?? null) ? json_encode($data['stats_data']) : ($data['stats_data'] ?? null)
        ];

        if ($stmt->execute($params)) {
            $newId = (int)$this->conn->lastInsertId();
            return [
                'id' => $newId,
                'code' => $code,
                'title' => $params[':title'],
                'file_name' => $params[':file_name'],
                'file_url' => $params[':file_url']
            ];
        }

        return false;
    }

    /**
     * Retrieve Filtered Reports
     */
    public function getAll($filters = [])
    {
        $sql = "SELECT * FROM `{$this->table}` WHERE 1=1";
        $params = [];

        // Scope filter: 'department' or 'summary'
        if (!empty($filters['report_scope'])) {
            $sql .= " AND report_scope = ?";
            $params[] = $filters['report_scope'];
        }

        // Frequency filter: 'Daily', 'Monthly', 'Annually'
        if (!empty($filters['frequency']) && strcasecmp($filters['frequency'], 'all') !== 0) {
            $sql .= " AND LOWER(frequency) = LOWER(?)";
            $params[] = $filters['frequency'];
        }

        // Department filter
        if (!empty($filters['dept'])) {
            $sql .= " AND dept LIKE ?";
            $params[] = "%{$filters['dept']}%";
        }

        // OIC filter
        if (!empty($filters['oic_name'])) {
            $sql .= " AND (oic_name LIKE ? OR submitted_by_name LIKE ?)";
            $params[] = "%{$filters['oic_name']}%";
            $params[] = "%{$filters['oic_name']}%";
        }

        // Recipient filter
        if (!empty($filters['recipient'])) {
            $sql .= " AND recipient LIKE ?";
            $params[] = "%{$filters['recipient']}%";
        }

        // Search query
        if (!empty($filters['search'])) {
            $sql .= " AND (title LIKE ? OR code LIKE ? OR summary LIKE ? OR dept LIKE ?)";
            $q = "%{$filters['search']}%";
            $params[] = $q;
            $params[] = $q;
            $params[] = $q;
            $params[] = $q;
        }

        $sql .= " ORDER BY id DESC";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Decode stats_data if present
        foreach ($reports as &$r) {
            if (!empty($r['stats_data'])) {
                $decoded = json_decode($r['stats_data'], true);
                if ($decoded) {
                    $r['stats'] = $decoded;
                }
            }
        }

        return $reports;
    }

    /**
     * Update Report Status (e.g. CSO reviews OIC report)
     */
    public function updateStatus($id, $status, $reviewerName = null, $csoRemarks = null)
    {
        $sql = "UPDATE `{$this->table}` SET `status` = :status";
        $params = [
            ':id' => $id,
            ':status' => $status
        ];

        if ($csoRemarks) {
            $sql .= ", `summary` = CONCAT(IFNULL(`summary`, ''), '\n\n[CSO Review - " . date('Y-m-d H:i') . "]: ', :remarks)";
            $params[':remarks'] = $csoRemarks;
        }

        $sql .= " WHERE `id` = :id";
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Delete Report
     */
    public function delete($id)
    {
        $stmt = $this->conn->prepare("DELETE FROM `{$this->table}` WHERE id = ?");
        return $stmt->execute([(int)$id]);
    }
}
