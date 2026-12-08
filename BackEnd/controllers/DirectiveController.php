<?php

class DirectiveController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Create a new CSO Directive to an OIC
     */
    public function createDirective()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $oicId = intval($input['oic_id'] ?? 0);
        $oicName = trim($input['oic_name'] ?? '');
        $title = trim($input['title'] ?? '');
        $details = trim($input['details'] ?? ($input['content'] ?? ''));
        $priority = trim($input['priority'] ?? 'Routine');

        if (empty($title) || empty($details)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Directive Title and Instructions/Details are required.'
            ]);
            return;
        }

        // Get OIC details from database if oic_id is provided
        $oicEmail = trim($input['oic_email'] ?? '');
        $oicSector = trim($input['oic_sector'] ?? '');

        if ($oicId > 0 && (empty($oicEmail) || empty($oicSector) || empty($oicName))) {
            $stmtOic = $this->db->prepare("SELECT id, fname, lname, email, assigned_sector FROM `oics` WHERE id = :id LIMIT 1");
            $stmtOic->execute([':id' => $oicId]);
            $oicRow = $stmtOic->fetch(PDO::FETCH_ASSOC);
            if ($oicRow) {
                if (empty($oicName)) {
                    $oicName = trim("{$oicRow['fname']} {$oicRow['lname']}");
                }
                if (empty($oicEmail)) {
                    $oicEmail = $oicRow['email'];
                }
                if (empty($oicSector)) {
                    $oicSector = $oicRow['assigned_sector'];
                }
            }
        }

        if (empty($oicName)) {
            $oicName = "OIC Officer";
        }

        // Get CSO Sender details
        $csoId = null;
        $csoName = "Chief Security Officer";
        if (isset($_SESSION['user'])) {
            $csoId = $_SESSION['user']['id'] ?? null;
            $fname = $_SESSION['user']['fname'] ?? '';
            $lname = $_SESSION['user']['lname'] ?? '';
            $name = trim("$fname $lname");
            if (!empty($name)) {
                $csoName = "$name (CSO)";
            }
        } else {
            // Check active CSO in database
            $csoRow = $this->db->query("SELECT id, fname, lname FROM `csos` WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($csoRow) {
                $csoId = $csoRow['id'];
                $csoName = trim("{$csoRow['fname']} {$csoRow['lname']}") . " (CSO)";
            }
        }

        // Generate unique Directive Code
        $year = date('Y');
        $code = '';
        for ($i = 0; $i < 10; $i++) {
            $num = mt_rand(10, 999);
            $candidate = sprintf("DIR-%s-%03d", $year, $num);
            $checkStmt = $this->db->prepare("SELECT id FROM `cso_directives` WHERE directive_code = :code LIMIT 1");
            $checkStmt->execute([':code' => $candidate]);
            if (!$checkStmt->fetch()) {
                $code = $candidate;
                break;
            }
        }
        if (empty($code)) {
            $code = "DIR-" . $year . "-" . substr(time(), -4);
        }

        $query = "INSERT INTO `cso_directives` 
            (`directive_code`, `cso_id`, `cso_name`, `oic_id`, `oic_name`, `oic_email`, `oic_sector`, `title`, `priority`, `details`, `status`) 
            VALUES (:code, :cso_id, :cso_name, :oic_id, :oic_name, :oic_email, :oic_sector, :title, :priority, :details, 'Active')";

        $stmt = $this->db->prepare($query);
        $res = $stmt->execute([
            ':code' => $code,
            ':cso_id' => $csoId,
            ':cso_name' => $csoName,
            ':oic_id' => $oicId > 0 ? $oicId : null,
            ':oic_name' => $oicName,
            ':oic_email' => !empty($oicEmail) ? $oicEmail : null,
            ':oic_sector' => !empty($oicSector) ? $oicSector : null,
            ':title' => $title,
            ':priority' => $priority,
            ':details' => $details
        ]);

        if ($res) {
            $newId = $this->db->lastInsertId();
            $fetchStmt = $this->db->prepare("SELECT * FROM `cso_directives` WHERE id = :id");
            $fetchStmt->execute([':id' => $newId]);
            $newDirective = $fetchStmt->fetch(PDO::FETCH_ASSOC);

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => "Directive {$code} dispatched successfully to {$oicName}.",
                'data' => $newDirective
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to save directive in database.'
            ]);
        }
    }

    /**
     * Get Directives (Filtered for logged-in OIC or specific OIC)
     */
    public function getDirectives()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $oicId = isset($_GET['oic_id']) ? intval($_GET['oic_id']) : 0;
        $oicEmail = trim($_GET['oic_email'] ?? '');
        $status = trim($_GET['status'] ?? '');

        // If not explicitly provided in GET query, check active session user
        if (!$oicId && empty($oicEmail) && isset($_SESSION['user'])) {
            $userRole = strtolower(trim($_SESSION['user']['role'] ?? ''));
            if ($userRole === 'oic' || strpos($userRole, 'officer in charge') !== false) {
                $oicId = intval($_SESSION['user']['id'] ?? 0);
                $oicEmail = trim($_SESSION['user']['email'] ?? '');
            }
        }

        $where = [];
        $params = [];

        // If OIC specified, filter by their ID or email OR show all-sector / broadcast directives
        if ($oicId > 0 || !empty($oicEmail)) {
            $oicConditions = [];
            if ($oicId > 0) {
                $oicConditions[] = "oic_id = :oic_id";
                $params[':oic_id'] = $oicId;
            }
            if (!empty($oicEmail)) {
                $oicConditions[] = "LOWER(oic_email) = :oic_email";
                $params[':oic_email'] = strtolower($oicEmail);
            }
            // Also include directives where oic_id is NULL or 0 (broadcasts to all OICs)
            $oicConditions[] = "oic_id IS NULL";
            $oicConditions[] = "oic_id = 0";

            $where[] = "(" . implode(' OR ', $oicConditions) . ")";
        }

        if (!empty($status)) {
            $where[] = "status = :status";
            $params[':status'] = $status;
        }

        $sql = "SELECT * FROM `cso_directives`";
        if (!empty($where)) {
            $sql .= " WHERE " . implode(' AND ', $where);
        }
        $sql .= " ORDER BY id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $directives = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Count metrics
        $activeCount = 0;
        foreach ($directives as $d) {
            if (strtolower($d['status']) === 'active') {
                $activeCount++;
            }
        }

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'data' => $directives,
            'total_count' => count($directives),
            'active_count' => $activeCount
        ]);
    }

    /**
     * Update directive status (Active / Acknowledged / Completed)
     */
    public function updateStatus()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $id = intval($input['id'] ?? 0);
        $status = trim($input['status'] ?? 'Acknowledged');

        if (!$id) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Directive ID is required.'
            ]);
            return;
        }

        $stmt = $this->db->prepare("UPDATE `cso_directives` SET status = :status WHERE id = :id");
        $success = $stmt->execute([
            ':status' => $status,
            ':id' => $id
        ]);

        if ($success) {
            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => "Directive marked as {$status}."
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to update directive status.'
            ]);
        }
    }
}
