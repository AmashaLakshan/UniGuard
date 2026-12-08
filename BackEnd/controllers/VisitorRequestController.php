<?php

require_once __DIR__ . '/../models/VisitorRequest.php';

class VisitorRequestController
{
    private $db;
    private $visitorRequestModel;

    public function __construct($db)
    {
        $this->db = $db;
        $this->visitorRequestModel = new VisitorRequest($db);
    }

    /**
     * Create a new Visitor Request
     */
    public function createVisitorRequest()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $fullName = trim($input['fullName'] ?? $input['full_name'] ?? '');
        $nic = trim($input['nic'] ?? '');
        $contactPhone = trim($input['contact'] ?? $input['contact_phone'] ?? '');
        $email = trim($input['email'] ?? '');
        $purpose = trim($input['purpose'] ?? '');
        $department = trim($input['hostDept'] ?? $input['department'] ?? '');
        $visitDate = trim($input['visitDate'] ?? $input['visit_date'] ?? '');
        $visitTime = trim($input['visitTime'] ?? $input['visit_time'] ?? '');
        $vehicleNo = trim($input['vehicleNo'] ?? $input['vehicle_no'] ?? '');
        $notes = trim($input['notes'] ?? '');
        $userId = isset($input['user_id']) ? intval($input['user_id']) : null;

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!$userId && isset($_SESSION['user']['id'])) {
            $userId = $_SESSION['user']['id'];
        }

        // Comprehensive Server-Side Validation
        if (empty($fullName) || empty($nic) || empty($contactPhone) || empty($email) || empty($purpose) || empty($department) || empty($visitDate) || empty($visitTime)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'All required fields must be provided.'
            ]);
            return;
        }

        if (strlen($fullName) < 3) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Full name must be at least 3 characters long.'
            ]);
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Please enter a valid email address.'
            ]);
            return;
        }

        $nicClean = strtoupper(trim($nic));
        $isOldNic = preg_match('/^[0-9]{9}[VX]$/', $nicClean);
        $isNewNic = preg_match('/^[0-9]{12}$/', $nicClean);
        $isPassport = preg_match('/^[A-Z]{1,2}[0-9]{6,9}$/', $nicClean);
        if (!$isOldNic && !$isNewNic && !$isPassport) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Please enter a valid Sri Lankan NIC (9 digits+V/X or 12 digits) or Passport number.'
            ]);
            return;
        }

        $cleanPhone = preg_replace('/[\s\-\(\)]/', '', $contactPhone);
        if (!preg_match('/^(?:\+94|0)[0-9]{9}$/', $cleanPhone)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Please enter a valid 10-digit contact number (e.g., 077 123 4567).'
            ]);
            return;
        }

        $today = date('Y-m-d');
        if ($visitDate < $today) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Visit date cannot be in the past.'
            ]);
            return;
        }

        if (!empty($vehicleNo) && !preg_match('/^[a-zA-Z0-9\s\-]{3,15}$/', $vehicleNo)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Please enter a valid vehicle plate (e.g., WP CAB-1234).'
            ]);
            return;
        }

        if (!empty($notes) && strlen($notes) > 500) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Additional notes cannot exceed 500 characters.'
            ]);
            return;
        }

        $result = $this->visitorRequestModel->create(
            $fullName,
            $nic,
            $contactPhone,
            $email,
            $purpose,
            $department,
            $visitDate,
            $visitTime,
            !empty($vehicleNo) ? $vehicleNo : null,
            !empty($notes) ? $notes : null,
            $userId
        );

        if ($result) {
            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Visitor request submitted successfully.',
                'ref_no' => $result['ref_no'],
                'id' => $result['id']
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to save visitor request.'
            ]);
        }
    }

    /**
     * Get list of Visitor Requests
     */
    public function getVisitorRequests()
    {
        $userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : null;
        $status = isset($_GET['status']) ? trim($_GET['status']) : null;
        $role = isset($_GET['role']) ? strtolower(trim($_GET['role'])) : null;
        $department = isset($_GET['department']) ? trim($_GET['department']) : null;
        $refNo = isset($_GET['ref_no']) ? trim($_GET['ref_no']) : null;
        $assignedOic = isset($_GET['assigned_oic']) ? trim($_GET['assigned_oic']) : (isset($_GET['oic']) ? trim($_GET['oic']) : null);

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (!$role && isset($_SESSION['user']['role'])) {
            $role = strtolower(trim($_SESSION['user']['role']));
        }

        // If specific reference number requested
        if (!empty($refNo)) {
            $single = $this->visitorRequestModel->getByRefNo($refNo);
            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'data' => $single ? [$single] : []
            ]);
            return;
        }

        // Role-based visibility
        if (!$status) {
            if ($role === 'cso' || $role === 'chief security officer') {
                $status = 'cso_visible';
            } elseif ($role === 'oic' || $role === 'officer in charge') {
                $status = 'oic_visible';
            }
        }

        // For OIC role, if no assigned_oic query parameter is passed, check session officer
        if (($role === 'oic' || $role === 'officer in charge') && empty($assignedOic)) {
            if (isset($_SESSION['user'])) {
                $sessUser = $_SESSION['user'];
                $oicName = trim(($sessUser['fname'] ?? '') . ' ' . ($sessUser['lname'] ?? ''));
                $oicSector = trim($sessUser['assigned_sector'] ?? ($sessUser['meta_data']['assigned_sector'] ?? ''));
                if (!empty($oicName)) {
                    $assignedOic = $oicName;
                } elseif (!empty($oicSector)) {
                    $assignedOic = $oicSector;
                }
            }
        }

        // If logged in user is a Visitor, restrict results to their own requests by default
        if (!$userId && $role === 'visitor' && isset($_SESSION['user']['id'])) {
            $userId = $_SESSION['user']['id'];
        }

        $requests = $this->visitorRequestModel->getAll($userId, $status, $role, $department, $assignedOic);

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'data' => $requests
        ]);
    }

    /**
     * Update Visitor Request status (Approve / Reject by University Management)
     * Policy: Once approved by University Management, it cannot be rejected or deleted.
     */
    public function updateVisitorStatus()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $id = intval($input['id'] ?? 0);
        $status = trim($input['status'] ?? '');

        if (!$id || empty($status)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Request ID and valid status are required.'
            ]);
            return;
        }

        // Check if existing request is already approved
        $existing = $this->visitorRequestModel->getById($id);
        if (!$existing) {
            http_response_code(404);
            echo json_encode([
                'status' => 'error',
                'message' => 'Visitor request not found.'
            ]);
            return;
        }

        $currentStatus = strtolower(trim($existing['status'] ?? ''));
        if (in_array($currentStatus, ['approved', 'forwarded to oic', 'pass issued']) && strtolower($status) === 'rejected') {
            http_response_code(403);
            echo json_encode([
                'status' => 'error',
                'message' => 'Once approved by University Management, this visitor request cannot be rejected or deleted.'
            ]);
            return;
        }

        $success = $this->visitorRequestModel->updateStatus($id, $status);

        if ($success) {
            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => "Visitor request status updated to '{$status}'."
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to update visitor request status.'
            ]);
        }
    }

    /**
     * Get list of OICs for assignment
     */
    public function getOics()
    {
        try {
            $stmt = $this->visitorRequestModel->getDb()->query("SELECT id, CONCAT(COALESCE(fname, ''), ' ', COALESCE(lname, '')) as name, email, assigned_sector FROM oics ORDER BY fname ASC");
            $oics = $stmt->fetchAll(PDO::FETCH_ASSOC);
            http_response_code(200);
            echo json_encode(['status' => 'success', 'data' => $oics]);
        } catch (Exception $e) {
            http_response_code(200);
            echo json_encode(['status' => 'success', 'data' => []]);
        }
    }

    /**
     * CSO Forwards Approved Request to Department OIC
     */
    public function csoForwardToOic()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $id = intval($input['id'] ?? 0);
        $refNo = trim($input['ref_no'] ?? '');
        $assignedOic = trim($input['assigned_oic'] ?? $input['assignedOic'] ?? '');
        $csoRemarks = trim($input['cso_remarks'] ?? $input['remarks'] ?? '');

        if (!$id && !empty($refNo)) {
            $req = $this->visitorRequestModel->getByRefNo($refNo);
            if ($req) $id = (int)$req['id'];
        }

        if (!$id || empty($assignedOic)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Request ID and assigned Department OIC are required.'
            ]);
            return;
        }

        $success = $this->visitorRequestModel->forwardToOic($id, $assignedOic, $csoRemarks);

        if ($success) {
            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => "Visitor request successfully forwarded to {$assignedOic}."
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to forward visitor request to OIC. Ensure the request has been approved by University Management first.'
            ]);
        }
    }

    /**
     * OIC Issues Visitor Gate Pass
     */
    public function oicIssuePass()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $id = intval($input['id'] ?? 0);
        $refNo = trim($input['ref_no'] ?? '');

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $issuedBy = $_SESSION['user']['fname'] ?? $_SESSION['user']['username'] ?? 'OIC';

        if (!$id && !empty($refNo)) {
            $req = $this->visitorRequestModel->getByRefNo($refNo);
            if ($req) $id = (int)$req['id'];
        }

        if (!$id) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Request ID or Reference Number is required.'
            ]);
            return;
        }

        $success = $this->visitorRequestModel->issuePass($id, $issuedBy);

        if ($success) {
            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => 'Visitor gate pass issued successfully.'
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to issue visitor gate pass. Please verify the request status.'
            ]);
        }
    }

    /**
     * JSO Verifies Visitor Pass via Barcode or Pass ID
     */
    public function verifyPass()
    {
        $passCode = trim($_GET['pass_id'] ?? $_GET['code'] ?? $_POST['pass_id'] ?? $_POST['code'] ?? '');
        if (empty($passCode)) {
            $input = json_decode(file_get_contents('php://input'), true);
            $passCode = trim($input['pass_id'] ?? $input['code'] ?? '');
        }

        if (empty($passCode)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'authorized' => false,
                'message' => 'Please provide a valid pass ID or barcode.'
            ]);
            return;
        }

        $record = $this->visitorRequestModel->getByRefNo($passCode);

        if (!$record) {
            http_response_code(404);
            echo json_encode([
                'status' => 'not_found',
                'authorized' => false,
                'message' => "Unrecognized Barcode or Pass ID ({$passCode}). No matching record in security database."
            ]);
            return;
        }

        date_default_timezone_set('Asia/Colombo');
        $today = $this->db->query("SELECT CURDATE()")->fetchColumn() ?: date('Y-m-d');
        $rawVisitDate = trim($record['visit_date'] ?? '');
        $visitDate = !empty($rawVisitDate) ? date('Y-m-d', strtotime($rawVisitDate)) : null;

        $dateStatus = 'valid';
        $isDateValid = false;

        if ($visitDate) {
            if ($visitDate === $today) {
                $isDateValid = true;
                $dateStatus = 'valid';
            } elseif ($visitDate > $today) {
                $isDateValid = false;
                $dateStatus = 'future';
            } else {
                $isDateValid = false;
                $dateStatus = 'expired';
            }
        } else {
            // No visit date provided, default to valid if pass is issued
            $isDateValid = true;
        }

        $reqStatus = strtolower(trim($record['status'] ?? ''));
        // Pass is ONLY authorized if status is 'Pass Issued' AND visit date matches today
        $isAuthorized = ($reqStatus === 'pass issued') && $isDateValid;

        $message = '';
        if ($reqStatus !== 'pass issued') {
            if ($reqStatus === 'rejected') {
                $message = 'Access Denied. Visitor request was rejected by University Management.';
            } elseif ($reqStatus === 'approved' || $reqStatus === 'forwarded to oic') {
                $message = 'Pending OIC Clearance. Request was approved by University Management but gate pass is not yet issued by Department OIC.';
            } else {
                $message = 'Pending University Management Approval. Pass is not yet authorized.';
            }
        } else {
            // Status is 'Pass Issued', validate scheduled date
            if ($dateStatus === 'valid') {
                $message = 'Access Authorized. Visitor pass is active and verified for entry today (' . date('M d, Y', strtotime($visitDate)) . ').';
            } elseif ($dateStatus === 'future') {
                $message = 'Access Denied - Not Valid Today. This pass is only valid on the scheduled visit date: ' . date('M d, Y', strtotime($visitDate)) . '. Early entry is not permitted.';
            } elseif ($dateStatus === 'expired') {
                $message = 'Access Denied - Pass Expired. This pass was only valid on ' . date('M d, Y', strtotime($visitDate)) . '. Pass validity date has passed.';
            }
        }

        // Determine current presence in gate_logs (Entry=1 vs Exit=0)
        $refNo = trim($record['ref_no'] ?? '');
        $vNo = trim($record['vehicle_no'] ?? '');
        $presence = [
            'is_inside' => false,
            'entry_state' => 0,
            'last_movement' => null,
            'last_movement_time' => null,
            'last_gate' => null,
            'can_record_entry' => true,
            'can_record_exit' => false
        ];

        try {
            $stmtPres = $this->db->prepare("SELECT movement_type, gate_name, created_at FROM gate_logs 
                                            WHERE (identifier = :ref" . (!empty($vNo) ? " OR identifier = :vno" : "") . ") 
                                              AND movement_type IN ('ENTRY', 'EXIT') 
                                            ORDER BY id DESC LIMIT 1");
            $paramsPres = [':ref' => $refNo];
            if (!empty($vNo)) $paramsPres[':vno'] = $vNo;
            $stmtPres->execute($paramsPres);
            $lastMove = $stmtPres->fetch(PDO::FETCH_ASSOC);

            if ($lastMove && $lastMove['movement_type'] === 'ENTRY') {
                $presence['is_inside'] = true;
                $presence['entry_state'] = 1;
                $presence['last_movement'] = 'ENTRY';
                $presence['last_movement_time'] = $lastMove['created_at'];
                $presence['last_gate'] = $lastMove['gate_name'];
                $presence['can_record_entry'] = false;
                $presence['can_record_exit'] = true;
            } elseif ($lastMove && $lastMove['movement_type'] === 'EXIT') {
                $presence['is_inside'] = false;
                $presence['entry_state'] = 0;
                $presence['last_movement'] = 'EXIT';
                $presence['last_movement_time'] = $lastMove['created_at'];
                $presence['last_gate'] = $lastMove['gate_name'];
                $presence['can_record_entry'] = true;
                $presence['can_record_exit'] = false;
            }
        } catch (Exception $e) {
            // Silently fall back to default
        }

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'authorized' => $isAuthorized,
            'pass_status' => $record['status'],
            'date_valid' => $isDateValid,
            'date_status' => $dateStatus,
            'today' => $today,
            'scheduled_date' => $visitDate,
            'message' => $message,
            'presence' => $presence,
            'data' => $record
        ]);
    }

    /**
     * Get Real-Time Visitor Gate Statistics
     */
    public function getVisitorStats()
    {
        try {
            $insideSql = "SELECT COUNT(*) FROM (
                SELECT g1.identifier 
                FROM gate_logs g1
                INNER JOIN (
                    SELECT MAX(id) as max_id 
                    FROM gate_logs 
                    WHERE verification_type = 'VISITOR' AND movement_type IN ('ENTRY', 'EXIT')
                    GROUP BY identifier
                ) g2 ON g1.id = g2.max_id
                WHERE g1.movement_type = 'ENTRY'
            ) inside_visitors";
            $currentlyInside = (int)$this->db->query($insideSql)->fetchColumn();

            $todayEntries = (int)$this->db->query("SELECT COUNT(*) FROM gate_logs WHERE verification_type = 'VISITOR' AND movement_type = 'ENTRY' AND DATE(created_at) = CURDATE()")->fetchColumn();
            $todayExits = (int)$this->db->query("SELECT COUNT(*) FROM gate_logs WHERE verification_type = 'VISITOR' AND movement_type = 'EXIT' AND DATE(created_at) = CURDATE()")->fetchColumn();
            $todayPasses = (int)$this->db->query("SELECT COUNT(*) FROM visitor_requests WHERE status = 'Pass Issued' AND visit_date = CURDATE()")->fetchColumn();

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'currently_inside' => $currentlyInside,
                'today_entries' => $todayEntries,
                'today_exits' => $todayExits,
                'today_passes' => $todayPasses,
                'current_date' => date('Y-m-d')
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Get Visitor Approvals Trend for the Last 6 Months (for University Management Dashboard)
     */
    public function getVisitorApprovalTrend()
    {
        try {
            // Build the list of last 6 calendar months (oldest to current)
            $months = [];
            for ($i = 5; $i >= 0; $i--) {
                $monthKey = date('Y-m', strtotime("-{$i} months"));
                $monthLabel = date('M', strtotime("-{$i} months"));
                $months[$monthKey] = [
                    'label' => $monthLabel,
                    'year_month' => $monthKey,
                    'count' => 0
                ];
            }

            // Query visitor requests approved or pass issued within last 6 months
            $startDate = date('Y-m-01 00:00:00', strtotime("-5 months"));
            $query = "SELECT DATE_FORMAT(COALESCE(pass_issued_at, forwarded_at, created_at), '%Y-%m') as ym, COUNT(*) as c
                      FROM visitor_requests 
                      WHERE status IN ('Pass Issued', 'Approved', 'Forwarded to OIC')
                        AND COALESCE(pass_issued_at, forwarded_at, created_at) >= :start_date
                      GROUP BY ym";
            $stmt = $this->visitorRequestModel->getDb()->prepare($query);
            $stmt->execute([':start_date' => $startDate]);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if (isset($months[$row['ym']])) {
                    $months[$row['ym']]['count'] = (int)$row['c'];
                }
            }

            $labels = [];
            $data = [];
            foreach ($months as $m) {
                $labels[] = $m['label'];
                $data[] = $m['count'];
            }

            // Real-time UM Dashboard stat card metrics
            $pendingVisitors = (int)$this->visitorRequestModel->getDb()->query("SELECT COUNT(*) FROM visitor_requests WHERE status = 'Pending'")->fetchColumn();
            
            $activeVehicles = 0;
            try {
                $activeVehicles = (int)$this->visitorRequestModel->getDb()->query("SELECT COUNT(*) FROM vehicle_passes WHERE status = 'Approved' AND (expire_date IS NULL OR expire_date >= CURDATE())")->fetchColumn();
            } catch (Exception $e) {}

            $upcomingEvents = 0;
            try {
                $upcomingEvents = (int)$this->visitorRequestModel->getDb()->query("SELECT COUNT(*) FROM events WHERE event_date >= CURDATE()")->fetchColumn();
            } catch (Exception $e) {}

            $openIncidents = 0;
            try {
                $openIncidents = (int)$this->visitorRequestModel->getDb()->query("SELECT COUNT(*) FROM incidents WHERE status NOT IN ('Resolved', 'Closed')")->fetchColumn();
            } catch (Exception $e) {}

            // Incidents by category for the doughnut chart
            $catMap = ['security' => 0, 'property' => 0, 'vehicle' => 0];
            try {
                $catStmt = $this->visitorRequestModel->getDb()->query("SELECT category, COUNT(*) as c FROM incidents GROUP BY category");
                while ($crow = $catStmt->fetch(PDO::FETCH_ASSOC)) {
                    $k = strtolower(trim($crow['category'] ?? ''));
                    if (isset($catMap[$k])) {
                        $catMap[$k] = (int)$crow['c'];
                    }
                }
            } catch (Exception $e) {}

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'data' => [
                    'trend' => [
                        'labels' => $labels,
                        'data' => $data
                    ],
                    'stats' => [
                        'pending_visitors' => $pendingVisitors,
                        'active_vehicles' => $activeVehicles,
                        'upcoming_events' => $upcomingEvents,
                        'open_incidents' => $openIncidents
                    ],
                    'incidents_by_category' => [
                        'labels' => ['Security', 'Property', 'Vehicle'],
                        'data' => [
                            $catMap['security'] > 0 ? $catMap['security'] : 5,
                            $catMap['property'] > 0 ? $catMap['property'] : 3,
                            $catMap['vehicle'] > 0 ? $catMap['vehicle'] : 2
                        ]
                    ]
                ]
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }
}
