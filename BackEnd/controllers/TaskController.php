<?php

class TaskController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Get Tasks List (READ)
     */
    public function getTasks()
    {
        try {
            if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
                session_start();
            }

            $status = trim($_GET['status'] ?? 'all');
            $search = trim($_GET['search'] ?? '');
            $sector = trim($_GET['sector'] ?? '');
            $jso_id = (int)($_GET['jso_id'] ?? 0);
            $badge_id = trim($_GET['badge_id'] ?? $_GET['jso_badge'] ?? '');
            $sessionRole = strtolower(trim($_SESSION['user']['role'] ?? ''));

            // If OIC is logged in and sector not provided, auto-filter by OIC's assigned sector
            if (empty($sector) && in_array($sessionRole, ['oic', 'officer in charge'])) {
                $sector = trim($_SESSION['user']['assigned_sector'] ?? ($_SESSION['user']['department'] ?? ''));
                if (empty($sector) && !empty($_SESSION['user']['id'])) {
                    $stmtOic = $this->db->prepare("SELECT assigned_sector FROM oics WHERE id = :id LIMIT 1");
                    $stmtOic->execute([':id' => $_SESSION['user']['id']]);
                    $sector = trim($stmtOic->fetchColumn() ?: '');
                }
            }

            // If JSO is logged in, restrict strictly to this JSO's tasks only
            $jso_name = '';
            if (in_array($sessionRole, ['jso', 'junior security officer', 'security officer'])) {
                if ($jso_id <= 0 && !empty($_SESSION['user']['id'])) {
                    $jso_id = (int)$_SESSION['user']['id'];
                }
                if (empty($badge_id) && !empty($_SESSION['user']['badge_id'])) {
                    $badge_id = trim($_SESSION['user']['badge_id']);
                }
                $jso_name = trim(($_SESSION['user']['fname'] ?? '') . ' ' . ($_SESSION['user']['lname'] ?? ''));
            }

            $query = "SELECT * FROM tasks WHERE 1=1";
            $params = [];

            if (!empty($status) && strtolower($status) !== 'all') {
                $query .= " AND LOWER(status) = LOWER(:st)";
                $params[':st'] = $status;
            }

            if (!empty($sector) && strtolower($sector) !== 'all') {
                $query .= " AND (sector LIKE :sec OR :sec_raw LIKE CONCAT('%', sector, '%') OR sector LIKE CONCAT('%', :sec_raw, '%'))";
                $params[':sec'] = "%$sector%";
                $params[':sec_raw'] = $sector;
            }

            if (!empty($search)) {
                $query .= " AND (task_code LIKE :s OR jso_name LIKE :s OR title LIKE :s OR sector LIKE :s)";
                $params[':s'] = "%$search%";
            }

            if ($jso_id > 0 && !empty($badge_id)) {
                if (!empty($jso_name)) {
                    $query .= " AND (jso_id = :jso_id OR jso_badge = :jbadge OR jso_name = :jname)";
                    $params[':jname'] = $jso_name;
                } else {
                    $query .= " AND (jso_id = :jso_id OR jso_badge = :jbadge)";
                }
                $params[':jso_id'] = $jso_id;
                $params[':jbadge'] = $badge_id;
            } elseif ($jso_id > 0) {
                if (!empty($jso_name)) {
                    $query .= " AND (jso_id = :jso_id OR jso_name = :jname)";
                    $params[':jname'] = $jso_name;
                } else {
                    $query .= " AND jso_id = :jso_id";
                }
                $params[':jso_id'] = $jso_id;
            } elseif (!empty($badge_id)) {
                if (!empty($jso_name)) {
                    $query .= " AND (jso_badge = :jbadge OR jso_name = :jname)";
                    $params[':jname'] = $jso_name;
                } else {
                    $query .= " AND jso_badge = :jbadge";
                }
                $params[':jbadge'] = $badge_id;
            }

            $query .= " ORDER BY created_at DESC";

            $stmt = $this->db->prepare($query);
            $stmt->execute($params);
            $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

            http_response_code(200);
            echo json_encode(['status' => 'success', 'data' => $tasks]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Get Available JSOs with duty status summary, filtered by Sector
     */
    public function getJsos()
    {
        try {
            if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
                session_start();
            }

            $sector = trim($_GET['sector'] ?? '');
            $sessionRole = strtolower(trim($_SESSION['user']['role'] ?? ''));

            // If OIC is logged in and sector not explicitly passed in GET, default to OIC's assigned sector
            if (empty($sector) && in_array($sessionRole, ['oic', 'officer in charge'])) {
                $sector = trim($_SESSION['user']['assigned_sector'] ?? ($_SESSION['user']['department'] ?? ''));
                if (empty($sector) && !empty($_SESSION['user']['id'])) {
                    $stmtOic = $this->db->prepare("SELECT assigned_sector FROM oics WHERE id = :id LIMIT 1");
                    $stmtOic->execute([':id' => $_SESSION['user']['id']]);
                    $sector = trim($stmtOic->fetchColumn() ?: '');
                }
            }

            $query = "SELECT j.id, CONCAT(COALESCE(j.fname, ''), ' ', COALESCE(j.lname, '')) as name, j.badge_id, j.assigned_sector, j.phone, j.status as account_status,
                      (SELECT COUNT(*) FROM tasks t WHERE (t.jso_id = j.id OR t.jso_badge = j.badge_id) AND t.status IN ('Pending', 'In Progress')) as active_tasks_count
                      FROM jsos j WHERE j.status = 'Active'";
            $params = [];

            if (!empty($sector) && strtolower($sector) !== 'all') {
                $query .= " AND (LOWER(TRIM(j.assigned_sector)) = LOWER(TRIM(:sec_exact)) OR j.assigned_sector LIKE :sec OR :sec_raw LIKE CONCAT('%', j.assigned_sector, '%') OR j.assigned_sector LIKE CONCAT('%', :sec_raw, '%'))";
                $params[':sec_exact'] = $sector;
                $params[':sec'] = "%$sector%";
                $params[':sec_raw'] = $sector;
            }

            $query .= " ORDER BY j.fname ASC";

            $stmt = $this->db->prepare($query);
            $stmt->execute($params);
            $jsos = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($jsos as &$j) {
                $j['name'] = trim($j['name']);
                if (empty($j['name'])) {
                    $j['name'] = 'JSO Officer ' . ($j['badge_id'] ?? '');
                }
                $j['duty_status'] = ($j['active_tasks_count'] > 0) ? 'On Duty' : 'Available';
            }

            http_response_code(200);
            echo json_encode(['status' => 'success', 'data' => $jsos]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Create New Task Assignment (CREATE)
     */
    public function createTask()
    {
        try {
            if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
                session_start();
            }

            $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

            $jso_identifier = trim($input['jso_select'] ?? $input['jso_id'] ?? $input['jso'] ?? '');
            $title = trim($input['title'] ?? $input['taskTitle'] ?? '');
            $sector = trim($input['sector'] ?? $input['sectorSelect'] ?? 'Main Gate Complex');
            $priority = trim($input['priority'] ?? $input['prioritySelect'] ?? 'Normal');
            $deadline = trim($input['deadline'] ?? $input['deadlineTime'] ?? '');
            $instructions = trim($input['instructions'] ?? $input['taskInstructions'] ?? '');
            $oic_name = trim($input['oic_name'] ?? '');
            $oic_sector = trim($input['oic_sector'] ?? '');

            // Auto-populate OIC sector and name from session if missing
            if (empty($oic_sector) && isset($_SESSION['user']['id'])) {
                $oic_sector = trim($_SESSION['user']['assigned_sector'] ?? '');
                if (empty($oic_sector)) {
                    $stmtOic = $this->db->prepare("SELECT assigned_sector, CONCAT(COALESCE(fname, ''), ' ', COALESCE(lname, '')) as full_name FROM oics WHERE id = :id LIMIT 1");
                    $stmtOic->execute([':id' => $_SESSION['user']['id']]);
                    $oicRow = $stmtOic->fetch(PDO::FETCH_ASSOC);
                    if ($oicRow) {
                        $oic_sector = trim($oicRow['assigned_sector'] ?? '');
                        if (empty($oic_name) || $oic_name === 'OIC Somendra') {
                            $oic_name = trim($oicRow['full_name'] ?? '');
                        }
                    }
                }
            }

            if (empty($oic_name) || $oic_name === 'OIC Somendra') {
                $oic_name = trim(($_SESSION['user']['fname'] ?? '') . ' ' . ($_SESSION['user']['lname'] ?? ''));
                if (empty($oic_name)) $oic_name = 'Officer in Charge';
            }

            if (empty($jso_identifier) || empty($title) || empty($deadline)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'JSO Officer, Task Title, and Deadline are required fields.']);
                return;
            }

            // Lookup JSO details from DB
            $jso_id = null;
            $jso_badge = null;
            $jso_name = $jso_identifier;
            $jso_sector = '';

            $stmtJso = $this->db->prepare("SELECT id, fname, lname, badge_id, assigned_sector FROM jsos WHERE badge_id = :id OR id = :id OR username = :id LIMIT 1");
            $stmtJso->execute([':id' => $jso_identifier]);
            $jsoRow = $stmtJso->fetch(PDO::FETCH_ASSOC);

            if (!$jsoRow) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Selected JSO officer was not found in the database.']);
                return;
            }

            $jso_id = $jsoRow['id'];
            $jso_badge = $jsoRow['badge_id'];
            $jso_name = trim(($jsoRow['fname'] ?? '') . ' ' . ($jsoRow['lname'] ?? ''));
            if (empty($jso_name)) $jso_name = 'Officer ' . $jso_badge;
            $jso_sector = trim($jsoRow['assigned_sector'] ?? '');

            // Verify OIC Sector authorization (OIC can ONLY assign tasks to JSOs in the same department/sector)
            if (!empty($oic_sector) && !empty($jso_sector)) {
                $pos1 = stripos($oic_sector, $jso_sector);
                $pos2 = stripos($jso_sector, $oic_sector);
                if ($pos1 === false && $pos2 === false && strcasecmp(trim($oic_sector), trim($jso_sector)) !== 0) {
                    http_response_code(403);
                    echo json_encode([
                        'status' => 'error',
                        'message' => "Access Denied: You are assigned to '{$oic_sector}' and can only assign tasks to JSOs in your department. Selected JSO belongs to '{$jso_sector}'."
                    ]);
                    return;
                }
            }

            // Generate unique task code
            $task_code = 'TSK-' . rand(1000, 9999);

            $query = "INSERT INTO tasks (task_code, jso_id, jso_badge, jso_name, oic_name, title, sector, priority, deadline, instructions, status)
                      VALUES (:tc, :jid, :jbadge, :jname, :oic, :title, :sector, :prio, :dl, :inst, 'Pending')";
            $stmt = $this->db->prepare($query);
            $stmt->execute([
                ':tc' => $task_code,
                ':jid' => $jso_id,
                ':jbadge' => $jso_badge,
                ':jname' => $jso_name,
                ':oic' => $oic_name,
                ':title' => $title,
                ':sector' => $sector,
                ':prio' => $priority,
                ':dl' => $deadline,
                ':inst' => $instructions
            ]);

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Task assigned successfully.',
                'task_code' => $task_code
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Update Task Status (UPDATE)
     */
    public function updateTaskStatus()
    {
        try {
            $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
            $id = (int)($input['id'] ?? 0);
            $task_code = trim($input['task_code'] ?? '');
            $status = trim($input['status'] ?? 'Pending');

            if ($id <= 0 && empty($task_code)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Task ID or Task Code is required.']);
                return;
            }

            if ($id > 0) {
                $stmt = $this->db->prepare("UPDATE tasks SET status = :st WHERE id = :id");
                $stmt->execute([':st' => $status, ':id' => $id]);
            } else {
                $stmt = $this->db->prepare("UPDATE tasks SET status = :st WHERE task_code = :tc");
                $stmt->execute([':st' => $status, ':tc' => $task_code]);
            }

            http_response_code(200);
            echo json_encode(['status' => 'success', 'message' => 'Task status updated successfully.']);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Delete Task (DELETE)
     */
    public function deleteTask()
    {
        try {
            $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
            $id = (int)($input['id'] ?? $_GET['id'] ?? 0);

            if ($id <= 0) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Invalid Task ID.']);
                return;
            }

            $stmt = $this->db->prepare("DELETE FROM tasks WHERE id = :id");
            $stmt->execute([':id' => $id]);

            http_response_code(200);
            echo json_encode(['status' => 'success', 'message' => 'Task deleted successfully.']);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Get JSO Dashboard Real-Time Data (Tasks, Distribution, Gate Activity Trend, Stats)
     */
    public function getJsoDashboardData()
    {
        try {
            if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
                session_start();
            }

            date_default_timezone_set('Asia/Colombo');
            $today = date('Y-m-d');

            $jso_id = (int)($_GET['jso_id'] ?? ($_SESSION['user']['id'] ?? 0));
            $badge_id = trim($_GET['badge_id'] ?? ($_SESSION['user']['badge_id'] ?? ''));
            $jso_name = trim(($_SESSION['user']['fname'] ?? '') . ' ' . ($_SESSION['user']['lname'] ?? ''));

            // If not found in session/params, fetch default active JSO from jsos table
            $jsoUser = null;
            if ($jso_id > 0) {
                $stmt = $this->db->prepare("SELECT * FROM jsos WHERE id = :id LIMIT 1");
                $stmt->execute([':id' => $jso_id]);
                $jsoUser = $stmt->fetch(PDO::FETCH_ASSOC);
            } elseif (!empty($badge_id)) {
                $stmt = $this->db->prepare("SELECT * FROM jsos WHERE badge_id = :b LIMIT 1");
                $stmt->execute([':b' => $badge_id]);
                $jsoUser = $stmt->fetch(PDO::FETCH_ASSOC);
            }

            if (!$jsoUser) {
                $stmt = $this->db->query("SELECT * FROM jsos WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                $jsoUser = $stmt->fetch(PDO::FETCH_ASSOC);
            }

            if ($jsoUser) {
                $jso_id = (int)$jsoUser['id'];
                $badge_id = $jsoUser['badge_id'];
                $jso_name = trim(($jsoUser['fname'] ?? '') . ' ' . ($jsoUser['lname'] ?? ''));
            }

            // 1. Fetch Today's Shift Tasks for this JSO
            $taskQuery = "SELECT * FROM tasks WHERE 1=1";
            $params = [];

            if ($jso_id > 0 && !empty($badge_id)) {
                if (!empty($jso_name)) {
                    $taskQuery .= " AND (jso_id = :jid OR jso_badge = :jbadge OR jso_name = :jname)";
                    $params[':jname'] = $jso_name;
                } else {
                    $taskQuery .= " AND (jso_id = :jid OR jso_badge = :jbadge)";
                }
                $params[':jid'] = $jso_id;
                $params[':jbadge'] = $badge_id;
            } elseif ($jso_id > 0) {
                $taskQuery .= " AND jso_id = :jid";
                $params[':jid'] = $jso_id;
            }

            $taskQuery .= " ORDER BY 
                CASE 
                    WHEN status = 'In Progress' THEN 1 
                    WHEN status = 'Pending' THEN 2 
                    ELSE 3 
                END, created_at DESC";

            $stmtTasks = $this->db->prepare($taskQuery);
            $stmtTasks->execute($params);
            $allTasks = $stmtTasks->fetchAll(PDO::FETCH_ASSOC);

            // Task stats
            $pendingCount = 0;
            $inProgressCount = 0;
            $completedCount = 0;

            // Categories for Donut Chart
            $patrolCount = 0;
            $gateDutyCount = 0;
            $eventSecurityCount = 0;
            $otherDutyCount = 0;

            foreach ($allTasks as $t) {
                $st = strtolower(trim($t['status'] ?? ''));
                if ($st === 'pending') $pendingCount++;
                elseif ($st === 'in progress') $inProgressCount++;
                elseif ($st === 'completed') $completedCount++;

                $titleLower = strtolower($t['title'] . ' ' . ($t['instructions'] ?? ''));
                if (strpos($titleLower, 'patrol') !== false || strpos($titleLower, 'inspection') !== false || strpos($titleLower, 'perimeter') !== false || strpos($titleLower, 'boundary') !== false) {
                    $patrolCount++;
                } elseif (strpos($titleLower, 'gate') !== false || strpos($titleLower, 'barcode') !== false || strpos($titleLower, 'checkpoint') !== false || strpos($titleLower, 'vehicle') !== false || strpos($titleLower, 'entry') !== false) {
                    $gateDutyCount++;
                } elseif (strpos($titleLower, 'event') !== false || strpos($titleLower, 'cultural') !== false || strpos($titleLower, 'ceremony') !== false) {
                    $eventSecurityCount++;
                } else {
                    $otherDutyCount++;
                }
            }

            // Build task breakdown donut chart data
            $donutLabels = [];
            $donutData = [];
            $donutColors = [];

            if ($patrolCount > 0) {
                $donutLabels[] = "Patrol";
                $donutData[] = $patrolCount;
                $donutColors[] = "#0088ff";
            }
            if ($gateDutyCount > 0) {
                $donutLabels[] = "Gate Duty";
                $donutData[] = $gateDutyCount;
                $donutColors[] = "#10b981";
            }
            if ($eventSecurityCount > 0) {
                $donutLabels[] = "Event Security";
                $donutData[] = $eventSecurityCount;
                $donutColors[] = "#8b5cf6";
            }
            if ($otherDutyCount > 0) {
                $donutLabels[] = "Incident Response";
                $donutData[] = $otherDutyCount;
                $donutColors[] = "#ef4444";
            }

            if (empty($donutData)) {
                // If this officer has no specific tasks yet, calculate breakdown from all active tasks in DB
                $stmtAll = $this->db->query("SELECT title, instructions FROM tasks");
                $allDeptTasks = $stmtAll->fetchAll(PDO::FETCH_ASSOC);
                $pC = 0; $gC = 0; $eC = 0; $oC = 0;
                foreach ($allDeptTasks as $dt) {
                    $tL = strtolower($dt['title'] . ' ' . ($dt['instructions'] ?? ''));
                    if (strpos($tL, 'patrol') !== false || strpos($tL, 'inspection') !== false || strpos($tL, 'perimeter') !== false || strpos($tL, 'boundary') !== false) {
                        $pC++;
                    } elseif (strpos($tL, 'gate') !== false || strpos($tL, 'barcode') !== false || strpos($tL, 'checkpoint') !== false || strpos($tL, 'vehicle') !== false || strpos($tL, 'entry') !== false) {
                        $gC++;
                    } elseif (strpos($tL, 'event') !== false || strpos($tL, 'cultural') !== false || strpos($tL, 'ceremony') !== false) {
                        $eC++;
                    } else {
                        $oC++;
                    }
                }
                if ($pC > 0) { $donutLabels[] = "Patrol"; $donutData[] = $pC; $donutColors[] = "#0088ff"; }
                if ($gC > 0) { $donutLabels[] = "Gate Duty"; $donutData[] = $gC; $donutColors[] = "#10b981"; }
                if ($eC > 0) { $donutLabels[] = "Event Security"; $donutData[] = $eC; $donutColors[] = "#8b5cf6"; }
                if ($oC > 0) { $donutLabels[] = "Incident Response"; $donutData[] = $oC; $donutColors[] = "#ef4444"; }
            }

            if (empty($donutData)) {
                $donutLabels = ["Patrol", "Gate Duty"];
                $donutData = [1, 1];
                $donutColors = ["#0088ff", "#10b981"];
            }

            // 2. Fetch Duty Activity Trend (Gate Verifications for today)
            // Intervals: 06:00, 09:00, 12:00, 15:00, 18:00, 21:00
            $intervals = [
                ['label' => '06:00', 'start' => '06:00:00', 'end' => '08:59:59'],
                ['label' => '09:00', 'start' => '09:00:00', 'end' => '11:59:59'],
                ['label' => '12:00', 'start' => '12:00:00', 'end' => '14:59:59'],
                ['label' => '15:00', 'start' => '15:00:00', 'end' => '17:59:59'],
                ['label' => '18:00', 'start' => '18:00:00', 'end' => '20:59:59'],
                ['label' => '21:00', 'start' => '21:00:00', 'end' => '23:59:59']
            ];

            $trendLabels = [];
            $trendData = [];
            $totalVerificationsToday = 0;

            foreach ($intervals as $inv) {
                $trendLabels[] = $inv['label'];
                $startTs = "{$today} {$inv['start']}";
                $endTs = "{$today} {$inv['end']}";

                $stmtCount = $this->db->prepare("SELECT COUNT(*) FROM gate_logs WHERE created_at >= :start AND created_at <= :end");
                $stmtCount->execute([':start' => $startTs, ':end' => $endTs]);
                $c = (int)$stmtCount->fetchColumn();
                $trendData[] = $c;
                $totalVerificationsToday += $c;
            }

            $maxVal = max($trendData);
            $chartMax = $maxVal > 0 ? ceil(($maxVal + 2) / 2) * 2 : 10;
            $chartStep = max(2, ceil($chartMax / 5));

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'user' => [
                    'id' => $jsoUser['id'] ?? null,
                    'fname' => $jsoUser['fname'] ?? '',
                    'lname' => $jsoUser['lname'] ?? '',
                    'badge_id' => $jsoUser['badge_id'] ?? '',
                    'assigned_sector' => $jsoUser['assigned_sector'] ?? 'Main Gate Complex',
                    'username' => $jsoUser['username'] ?? '',
                    'phone' => $jsoUser['phone'] ?? '',
                    'shift_schedule' => $jsoUser['shift_schedule'] ?? 'Day Shift (06:00 AM - 06:00 PM)'
                ],
                'stats' => [
                    'pending_tasks' => $pendingCount,
                    'in_progress_tasks' => $inProgressCount,
                    'completed_tasks' => $completedCount,
                    'total_tasks' => count($allTasks),
                    'verifications_today' => $totalVerificationsToday
                ],
                'tasks' => $allTasks,
                'distribution' => [
                    'labels' => $donutLabels,
                    'data' => $donutData,
                    'colors' => $donutColors
                ],
                'trend' => [
                    'labels' => $trendLabels,
                    'data' => $trendData,
                    'max' => $chartMax,
                    'step' => $chartStep,
                    'color' => '#0088ff'
                ]
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Log Gate Verification / Movement into database in real-time
     */
    public function logGateMovement()
    {
        try {
            if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
                session_start();
            }

            $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

            $gate_name = trim($input['gate_name'] ?? 'Gate 01 - Main Entrance');
            $verification_type = strtoupper(trim($input['verification_type'] ?? 'VEHICLE'));
            $identifier = trim($input['identifier'] ?? $input['code'] ?? '');
            $altIdentifier = trim($input['alt_identifier'] ?? $input['pass_code'] ?? $input['vehicle_number'] ?? '');
            $person_name = trim($input['person_name'] ?? $input['name'] ?? '');
            $movement_type = strtoupper(trim($input['movement_type'] ?? 'ENTRY'));
            $status = trim($input['status'] ?? 'Authorized');
            $forceOverride = !empty($input['force']) || !empty($input['override']);

            if (empty($identifier)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Identifier / Barcode is required.']);
                return;
            }

            // Presence Validation: Entry can ONLY be recorded if Exit=0 (outside). Exit can ONLY be recorded if Entry=1 (inside).
            if (!$forceOverride) {
                $checkQuery = "SELECT movement_type, gate_name, created_at FROM gate_logs 
                               WHERE (identifier = :id1" . (!empty($altIdentifier) ? " OR identifier = :id2" : "") . ") 
                                 AND movement_type IN ('ENTRY', 'EXIT') 
                               ORDER BY id DESC LIMIT 1";
                $checkStmt = $this->db->prepare($checkQuery);
                $paramsCheck = [':id1' => $identifier];
                if (!empty($altIdentifier)) {
                    $paramsCheck[':id2'] = $altIdentifier;
                }
                $checkStmt->execute($paramsCheck);
                $lastMove = $checkStmt->fetch(PDO::FETCH_ASSOC);

                $isInside = ($lastMove && $lastMove['movement_type'] === 'ENTRY');

                if ($movement_type === 'ENTRY' && $isInside) {
                    $enteredAt = !empty($lastMove['created_at']) ? date('h:i A, d M', strtotime($lastMove['created_at'])) : 'earlier';
                    $gateAt = !empty($lastMove['gate_name']) ? " at {$lastMove['gate_name']}" : "";
                    http_response_code(400);
                    echo json_encode([
                        'status' => 'error',
                        'message' => "Cannot record ENTRY: Vehicle / Person is already inside campus (Entry=1). Recorded entry was{$gateAt} at {$enteredAt}. You can only record EXIT.",
                        'current_state' => 'INSIDE',
                        'entry_state' => 1,
                        'can_record_entry' => false,
                        'can_record_exit' => true
                    ]);
                    return;
                }

                if ($movement_type === 'EXIT' && !$isInside) {
                    http_response_code(400);
                    echo json_encode([
                        'status' => 'error',
                        'message' => "Cannot record EXIT: Vehicle / Person is currently outside campus (Exit=0 / No active entry logged). You can only record ENTRY.",
                        'current_state' => 'OUTSIDE',
                        'entry_state' => 0,
                        'can_record_entry' => true,
                        'can_record_exit' => false
                    ]);
                    return;
                }
            }

            $jso_id = $_SESSION['user']['id'] ?? ($input['jso_id'] ?? null);
            $jso_badge = $_SESSION['user']['badge_id'] ?? ($input['jso_badge'] ?? null);
            $jso_name = trim(($_SESSION['user']['fname'] ?? '') . ' ' . ($_SESSION['user']['lname'] ?? ''));
            if (empty($jso_name)) {
                $jso_name = $input['jso_name'] ?? 'Security Officer';
            }

            $query = "INSERT INTO gate_logs (gate_name, verification_type, identifier, person_name, movement_type, status, jso_id, jso_badge, jso_name, created_at)
                      VALUES (:gname, :vtype, :idval, :pname, :mtype, :stat, :jid, :jbadge, :jname, NOW())";
            $stmt = $this->db->prepare($query);
            $stmt->execute([
                ':gname' => $gate_name,
                ':vtype' => $verification_type,
                ':idval' => $identifier,
                ':pname' => $person_name,
                ':mtype' => $movement_type,
                ':stat' => $status,
                ':jid' => $jso_id,
                ':jbadge' => $jso_badge,
                ':jname' => $jso_name
            ]);

            $newLogId = $this->db->lastInsertId();
            $newEntryState = ($movement_type === 'ENTRY') ? 1 : 0;

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => "Gate {$movement_type} recorded successfully in real-time.",
                'log_id' => $newLogId,
                'movement_type' => $movement_type,
                'entry_state' => $newEntryState,
                'is_inside' => ($newEntryState === 1),
                'can_record_entry' => ($newEntryState === 0),
                'can_record_exit' => ($newEntryState === 1)
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Get Current Presence / Movement status of an identifier (Entry=1 vs Exit=0)
     */
    public function getMovementStatus()
    {
        try {
            $identifier = trim($_GET['identifier'] ?? $_GET['code'] ?? $_POST['identifier'] ?? $_POST['code'] ?? '');
            $altIdentifier = trim($_GET['alt_identifier'] ?? $_GET['alt_code'] ?? $_POST['alt_identifier'] ?? $_POST['alt_code'] ?? '');

            if (empty($identifier)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Identifier is required.']);
                return;
            }

            $query = "SELECT movement_type, gate_name, created_at FROM gate_logs 
                      WHERE (identifier = :id1" . (!empty($altIdentifier) ? " OR identifier = :id2" : "") . ") 
                        AND movement_type IN ('ENTRY', 'EXIT') 
                      ORDER BY id DESC LIMIT 1";
            $stmt = $this->db->prepare($query);
            $params = [':id1' => $identifier];
            if (!empty($altIdentifier)) {
                $params[':id2'] = $altIdentifier;
            }
            $stmt->execute($params);
            $lastMove = $stmt->fetch(PDO::FETCH_ASSOC);

            $isInside = ($lastMove && $lastMove['movement_type'] === 'ENTRY');

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'identifier' => $identifier,
                'is_inside' => $isInside,
                'entry_state' => $isInside ? 1 : 0, // 1 = inside, 0 = outside
                'last_movement' => $lastMove ? $lastMove['movement_type'] : null,
                'last_movement_time' => $lastMove ? $lastMove['created_at'] : null,
                'last_gate' => $lastMove ? $lastMove['gate_name'] : null,
                'can_record_entry' => !$isInside,
                'can_record_exit' => $isInside,
                'message' => $isInside 
                    ? "Currently INSIDE campus (Entry=1). Only EXIT can be recorded." 
                    : "Currently OUTSIDE campus (Exit=0). Only ENTRY can be recorded."
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Get recent gate movement logs (default: last 15 records for TODAY, or searched across all history by date, id, name)
     */
    public function getGateLogs()
    {
        try {
            $search = trim($_GET['search'] ?? $_GET['q'] ?? '');
            $date = trim($_GET['date'] ?? '');
            $hasSearch = !empty($search) || !empty($date);
            $allHistory = !empty($_GET['all_history']);

            $vType = strtoupper(trim($_GET['verification_type'] ?? $_GET['category'] ?? ''));

            $query = "SELECT * FROM gate_logs WHERE 1=1";
            $params = [];

            if ($vType === 'ALL_VEHICLES') {
                $query .= " AND (UPPER(verification_type) LIKE '%VEHICLE%' OR UPPER(verification_type) LIKE '%PASS%')";
            } elseif (!empty($vType)) {
                $query .= " AND verification_type = :vtype";
                $params[':vtype'] = $vType;
            }

            if (!empty($date)) {
                $query .= " AND DATE(created_at) = :dt";
                $params[':dt'] = $date;
            } elseif (!$hasSearch && !$allHistory) {
                // Default: Filter for TODAY's movements only (automatically refreshes and resets on each new day)
                $query .= " AND DATE(created_at) = CURDATE()";
            }

            if (!empty($search)) {
                $query .= " AND (identifier LIKE :s 
                             OR person_name LIKE :s 
                             OR gate_name LIKE :s 
                             OR verification_type LIKE :s 
                             OR DATE_FORMAT(created_at, '%Y-%m-%d') LIKE :s 
                             OR DATE_FORMAT(created_at, '%d %b %Y') LIKE :s 
                             OR DATE_FORMAT(created_at, '%M %d, %Y') LIKE :s 
                             OR id = :exact_id)";
                $params[':s'] = "%{$search}%";
                $params[':exact_id'] = is_numeric($search) ? (int)$search : 0;
            }

            $query .= " ORDER BY created_at DESC";

            if (!$hasSearch) {
                $limit = isset($_GET['limit']) ? max(1, min(100, (int)$_GET['limit'])) : 15;
                $query .= " LIMIT :lim";
            } else {
                $query .= " LIMIT 100";
            }

            $stmt = $this->db->prepare($query);
            foreach ($params as $key => $val) {
                if ($key === ':exact_id') {
                    $stmt->bindValue($key, $val, PDO::PARAM_INT);
                } else {
                    $stmt->bindValue($key, $val, PDO::PARAM_STR);
                }
            }
            if (!$hasSearch) {
                $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
            }

            $stmt->execute();
            $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Today's total count & all-time total count
            $todaySql = "SELECT COUNT(*) FROM gate_logs WHERE DATE(created_at) = CURDATE()";
            $totalSql = "SELECT COUNT(*) FROM gate_logs WHERE 1=1";
            if ($vType === 'ALL_VEHICLES') {
                $todaySql .= " AND (UPPER(verification_type) LIKE '%VEHICLE%' OR UPPER(verification_type) LIKE '%PASS%')";
                $totalSql .= " AND (UPPER(verification_type) LIKE '%VEHICLE%' OR UPPER(verification_type) LIKE '%PASS%')";
            } elseif (!empty($vType)) {
                $todaySql .= " AND verification_type = " . $this->db->quote($vType);
                $totalSql .= " AND verification_type = " . $this->db->quote($vType);
            }
            $todayCount = (int)$this->db->query($todaySql)->fetchColumn();
            $totalCount = (int)$this->db->query($totalSql)->fetchColumn();

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'count' => count($logs),
                'today_count' => $todayCount,
                'total_records' => $totalCount,
                'is_searched' => $hasSearch,
                'current_date' => date('Y-m-d'),
                'data' => $logs
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Real-time OIC Dashboard metrics & Chart.js data directly from DB
     */
    public function getOicDashboardData()
    {
        try {
            $activeJsos = 0;
            $pendingTasks = 0;
            $pendingVisitors = 0;
            $nightPermits = 0;

            try { $activeJsos = (int)$this->db->query("SELECT COUNT(*) FROM `jsos` WHERE status = 'Active'")->fetchColumn(); } catch (Exception $e) {}
            try { $pendingTasks = (int)$this->db->query("SELECT COUNT(*) FROM `tasks` WHERE LOWER(status) IN ('pending', 'in progress')")->fetchColumn(); } catch (Exception $e) {}
            try { $pendingVisitors = (int)$this->db->query("SELECT COUNT(*) FROM `visitor_requests` WHERE LOWER(status) = 'pending'")->fetchColumn(); } catch (Exception $e) {}
            try { $nightPermits = (int)$this->db->query("SELECT COUNT(*) FROM `vehicle_passes` WHERE LOWER(pass_type) = 'night' AND LOWER(status) IN ('pending', 'approved', 'active')")->fetchColumn(); } catch (Exception $e) {}

            // Last 6 months combined gate activity + incidents trend
            $monthLabels = [];
            $monthKeys = [];
            for ($i = 5; $i >= 0; $i--) {
                $ts = strtotime("-{$i} months");
                $monthLabels[] = date('M Y', $ts);
                $monthKeys[] = date('Y-m', $ts);
            }
            $trendCounts = array_fill_keys($monthKeys, 0);

            try {
                $stmt = $this->db->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS cnt FROM `gate_logs` WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) GROUP BY ym");
                while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    if (isset($trendCounts[$r['ym']])) $trendCounts[$r['ym']] += (int)$r['cnt'];
                }
            } catch (Exception $e) {}
            try {
                $stmt = $this->db->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS cnt FROM `incidents` WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) GROUP BY ym");
                while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    if (isset($trendCounts[$r['ym']])) $trendCounts[$r['ym']] += (int)$r['cnt'];
                }
            } catch (Exception $e) {}

            // JSO sector distribution from `jsos` table
            $distLabels = [];
            $distData = [];
            try {
                $stmt = $this->db->query("SELECT COALESCE(NULLIF(TRIM(assigned_sector), ''), 'General Campus') AS sector, COUNT(*) AS cnt FROM `jsos` WHERE status = 'Active' GROUP BY sector ORDER BY cnt DESC");
                while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $distLabels[] = $r['sector'];
                    $distData[] = (int)$r['cnt'];
                }
            } catch (Exception $e) {}

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'stats' => [
                    'active_jsos' => $activeJsos,
                    'pending_tasks' => $pendingTasks,
                    'pending_visitors' => $pendingVisitors,
                    'night_permits' => $nightPermits
                ],
                'trend' => [
                    'labels' => $monthLabels,
                    'data' => array_values($trendCounts)
                ],
                'distribution' => [
                    'labels' => $distLabels,
                    'data' => $distData
                ]
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Real-time CSO Dashboard metrics & Chart.js data directly from DB
     */
    public function getCsoDashboardData()
    {
        try {
            $activeOics = 0;
            $activeJsos = 0;
            $reportsCount = 0;
            $criticalIncidents = 0;

            try { $activeOics = (int)$this->db->query("SELECT COUNT(*) FROM `oics` WHERE status = 'Active'")->fetchColumn(); } catch (Exception $e) {}
            try { $activeJsos = (int)$this->db->query("SELECT COUNT(*) FROM `jsos` WHERE status = 'Active'")->fetchColumn(); } catch (Exception $e) {}
            try { $reportsCount = (int)$this->db->query("SELECT COUNT(*) FROM `reports`")->fetchColumn(); } catch (Exception $e) {}
            try { $criticalIncidents = (int)$this->db->query("SELECT COUNT(*) FROM `incidents` WHERE escalated_to_cso = 1 OR LOWER(severity) IN ('critical', 'high')")->fetchColumn(); } catch (Exception $e) {}

            // Last 6 months incidents trend from `incidents` table
            $monthLabels = [];
            $monthKeys = [];
            for ($i = 5; $i >= 0; $i--) {
                $ts = strtotime("-{$i} months");
                $monthLabels[] = date('M Y', $ts);
                $monthKeys[] = date('Y-m', $ts);
            }
            $trendCounts = array_fill_keys($monthKeys, 0);

            try {
                $stmt = $this->db->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS cnt FROM `incidents` WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH) GROUP BY ym");
                while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    if (isset($trendCounts[$r['ym']])) $trendCounts[$r['ym']] = (int)$r['cnt'];
                }
            } catch (Exception $e) {}

            // Incident distribution by sector from `incidents` table
            $distLabels = [];
            $distData = [];
            try {
                $stmt = $this->db->query("SELECT COALESCE(NULLIF(TRIM(sector), ''), 'General Campus') AS sec, COUNT(*) AS cnt FROM `incidents` GROUP BY sec ORDER BY cnt DESC LIMIT 6");
                while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $distLabels[] = $r['sec'];
                    $distData[] = (int)$r['cnt'];
                }
            } catch (Exception $e) {}

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'stats' => [
                    'active_oics' => $activeOics,
                    'active_jsos' => $activeJsos,
                    'reports_count' => $reportsCount,
                    'critical_incidents' => $criticalIncidents
                ],
                'trend' => [
                    'labels' => $monthLabels,
                    'data' => array_values($trendCounts)
                ],
                'distribution' => [
                    'labels' => $distLabels,
                    'data' => $distData
                ]
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }
}
