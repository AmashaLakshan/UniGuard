<?php

class NotificationController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Retrieve aggregated real-time notifications for CSO:
     * 1. Critical Incidents
     * 2. Visitor Requests
     * 3. Events
     * 4. New Reports
     */
    public function getCsoNotifications()
    {
        $notifications = [];

        // 1. Critical Incidents (Only those escalated to CSO by OICs)
        try {
            $stmt = $this->db->query("SELECT id, code, type, sector, location, severity, status, description, created_at 
                                     FROM incidents 
                                     WHERE escalated_to_cso = 1 AND (severity IN ('Critical', 'High') OR status = 'Pending Action')
                                     ORDER BY created_at DESC 
                                     LIMIT 8");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $notifications[] = [
                    'id' => 'inc_' . $row['id'],
                    'category' => 'incident',
                    'category_label' => 'Critical Incident',
                    'code' => $row['code'],
                    'title' => 'Critical Incident: ' . $row['type'],
                    'message' => $row['location'] . ' (' . ($row['sector'] ?? 'General') . ') — ' . substr($row['description'] ?? '', 0, 95) . (strlen($row['description'] ?? '') > 95 ? '...' : ''),
                    'timestamp' => $row['created_at'],
                    'url' => '../incidents/incidents.html',
                    'icon' => 'fa-solid fa-triangle-exclamation',
                    'color' => '#dc2626',
                    'bg_color' => '#fef2f2',
                    'badge_class' => 'badge-danger',
                    'is_critical' => true
                ];
            }
        } catch (Exception $e) {
            // Table might be empty or missing
        }

        // 2. Visitor Requests
        try {
            $stmt = $this->db->query("SELECT id, ref_no, full_name, purpose, department, visit_date, visit_time, status, created_at 
                                     FROM visitor_requests 
                                     ORDER BY created_at DESC 
                                     LIMIT 8");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $isPending = strtolower($row['status']) === 'pending';
                $notifications[] = [
                    'id' => 'vis_' . $row['id'],
                    'category' => 'visitor',
                    'category_label' => 'Visitor Request',
                    'code' => $row['ref_no'] ?? ('VIS-' . $row['id']),
                    'title' => 'Visitor Request: ' . $row['full_name'],
                    'message' => 'Purpose: ' . $row['purpose'] . ' | Host Dept: ' . $row['department'] . ' | Date: ' . $row['visit_date'] . ' (' . $row['status'] . ')',
                    'timestamp' => $row['created_at'],
                    'url' => '../visitorPass/visitorPass.html',
                    'icon' => 'fa-solid fa-id-card',
                    'color' => '#7c3aed',
                    'bg_color' => '#f5f3ff',
                    'badge_class' => 'badge-purple',
                    'is_critical' => $isPending
                ];
            }
        } catch (Exception $e) {
            // Table might be empty or missing
        }

        // 3. Events
        try {
            $stmt = $this->db->query("SELECT id, ref_no, event_name, organizer, event_date, start_time, venue, status, created_at 
                                     FROM events 
                                     ORDER BY created_at DESC 
                                     LIMIT 8");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $notifications[] = [
                    'id' => 'evt_' . $row['id'],
                    'category' => 'event',
                    'category_label' => 'Campus Event',
                    'code' => $row['ref_no'] ?? ('EVT-' . $row['id']),
                    'title' => 'Event: ' . $row['event_name'],
                    'message' => 'Venue: ' . $row['venue'] . ' | Date: ' . $row['event_date'] . ' at ' . substr($row['start_time'] ?? '', 0, 5) . ' | Org: ' . $row['organizer'],
                    'timestamp' => $row['created_at'],
                    'url' => '../events/events.html',
                    'icon' => 'fa-solid fa-calendar-check',
                    'color' => '#059669',
                    'bg_color' => '#ecfdf5',
                    'badge_class' => 'badge-success',
                    'is_critical' => false
                ];
            }
        } catch (Exception $e) {
            // Table might be empty or missing
        }

        // 4. New Reports
        try {
            $stmt = $this->db->query("SELECT id, code, title, dept, oic_name, report_date, status, summary, created_at 
                                     FROM reports 
                                     ORDER BY created_at DESC 
                                     LIMIT 8");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $notifications[] = [
                    'id' => 'rep_' . $row['id'],
                    'category' => 'report',
                    'category_label' => 'New Report',
                    'code' => $row['code'],
                    'title' => 'Report: ' . $row['title'],
                    'message' => 'Submitted by ' . $row['oic_name'] . ' (' . ($row['dept'] ?? 'General') . ') — Status: ' . $row['status'],
                    'timestamp' => $row['created_at'],
                    'url' => '../reports/reports.html',
                    'icon' => 'fa-solid fa-file-invoice',
                    'color' => '#0284c7',
                    'bg_color' => '#f0f9ff',
                    'badge_class' => 'badge-info',
                    'is_critical' => false
                ];
            }
        } catch (Exception $e) {
            // Table might be empty or missing
        }

        // Sort all notifications by timestamp DESC
        usort($notifications, function ($a, $b) {
            $tA = strtotime($a['timestamp'] ?? 'now');
            $tB = strtotime($b['timestamp'] ?? 'now');
            return $tB - $tA;
        });

        // Add human-friendly relative time
        $now = time();
        foreach ($notifications as &$n) {
            $timeDiff = $now - strtotime($n['timestamp'] ?? 'now');
            if ($timeDiff < 60) {
                $n['time_ago'] = 'Just now';
            } elseif ($timeDiff < 3600) {
                $mins = floor($timeDiff / 60);
                $n['time_ago'] = $mins . ($mins == 1 ? ' min ago' : ' mins ago');
            } elseif ($timeDiff < 86400) {
                $hours = floor($timeDiff / 3600);
                $n['time_ago'] = $hours . ($hours == 1 ? ' hour ago' : ' hours ago');
            } elseif ($timeDiff < 604800) {
                $days = floor($timeDiff / 86400);
                $n['time_ago'] = $days . ($days == 1 ? ' day ago' : ' days ago');
            } else {
                $n['time_ago'] = date('M d, Y', strtotime($n['timestamp']));
            }
        }
        unset($n);

        // Compute category counts
        $counts = [
            'total' => count($notifications),
            'incident' => 0,
            'visitor' => 0,
            'event' => 0,
            'report' => 0
        ];
        foreach ($notifications as $item) {
            if (isset($counts[$item['category']])) {
                $counts[$item['category']]++;
            }
        }

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'count' => count($notifications),
            'counts' => $counts,
            'data' => $notifications,
            'server_time' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * Retrieve real-time notifications for the Visitor module:
     * - Request Status Transitions: Approved, Forwarded to OIC, Pass Issued, Rejected
     * - Campus Events and Security Notices
     */
    public function getVisitorNotifications()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : (isset($_SESSION['user']['id']) ? intval($_SESSION['user']['id']) : 0);
        $userEmail = isset($_GET['email']) ? strtolower(trim($_GET['email'])) : (isset($_SESSION['user']['email']) ? strtolower(trim($_SESSION['user']['email'])) : '');

        // If no user specified, look up active visitor as default
        if (!$userId && empty($userEmail)) {
            try {
                $visStmt = $this->db->query("SELECT id, email, fname, lname FROM visitors WHERE status = 'Active' ORDER BY id ASC LIMIT 1");
                if ($visStmt && $visRow = $visStmt->fetch(PDO::FETCH_ASSOC)) {
                    $userId = intval($visRow['id']);
                    $userEmail = strtolower(trim($visRow['email']));
                }
            } catch (Exception $e) {}
        }

        $notifications = [];

        // 1. Visitor Requests Lifecycle Notifications
        try {
            $sql = "SELECT id, ref_no, full_name, email, purpose, department, visit_date, visit_time, 
                           status, assigned_oic, cso_remarks, pass_issued_at, forwarded_at, created_at
                    FROM visitor_requests ";

            $conditions = [];
            $params = [];

            if ($userId > 0) {
                $conditions[] = "user_id = :uid";
                $params[':uid'] = $userId;
            }
            if (!empty($userEmail)) {
                $conditions[] = "LOWER(email) = :email";
                $params[':email'] = $userEmail;
            }

            if (!empty($conditions)) {
                $sql .= " WHERE (" . implode(' OR ', $conditions) . ") ";
            }

            $sql .= " ORDER BY id DESC LIMIT 20";

            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($requests as $r) {
                $ref = !empty($r['ref_no']) ? $r['ref_no'] : ('VP-' . $r['id']);
                $dept = !empty($r['department']) ? $r['department'] : 'Campus';
                $status = trim($r['status'] ?? 'Pending');
                $normStatus = strtolower($status);

                if ($normStatus === 'pass issued') {
                    $notifications[] = [
                        'id' => 'notif_pass_' . $r['id'],
                        'request_id' => $r['id'],
                        'ref_no' => $ref,
                        'category' => 'approval',
                        'category_label' => 'Pass Issued',
                        'title' => "Your Digital Gate Pass is Ready",
                        'message' => "Your security gate pass for {$dept} has been issued! You can now view and present your barcode pass.",
                        'timestamp' => $r['pass_issued_at'] ?? $r['forwarded_at'] ?? $r['created_at'],
                        'status' => 'Pass Issued',
                        'url' => '../visitorPass/visitorPass.html',
                        'badge_class' => 'badge-success',
                        'icon' => 'fa-regular fa-id-card',
                        'bg_color' => '#ede9fe',
                        'color' => '#7c3aed',
                        'dot_color' => '#0088ff'
                    ];
                } elseif ($normStatus === 'forwarded to oic') {
                    $oic = !empty($r['assigned_oic']) ? $r['assigned_oic'] : 'Department OIC';
                    $notifications[] = [
                        'id' => 'notif_fwd_' . $r['id'],
                        'request_id' => $r['id'],
                        'ref_no' => $ref,
                        'category' => 'approval',
                        'category_label' => 'Forwarded to OIC',
                        'title' => "Your request has been Forwarded to OIC",
                        'message' => "Your request ({$ref}) has been forwarded to {$oic}. The Officer in Charge is issuing your pass.",
                        'timestamp' => $r['forwarded_at'] ?? $r['created_at'],
                        'status' => 'Forwarded to OIC',
                        'url' => '../approvalStatus/approvalStatus.html',
                        'badge_class' => 'badge-info',
                        'icon' => 'fa-regular fa-id-card',
                        'bg_color' => '#ede9fe',
                        'color' => '#7c3aed',
                        'dot_color' => '#0088ff'
                    ];
                } elseif ($normStatus === 'approved') {
                    $notifications[] = [
                        'id' => 'notif_app_' . $r['id'],
                        'request_id' => $r['id'],
                        'ref_no' => $ref,
                        'category' => 'approval',
                        'category_label' => 'Approved',
                        'title' => "Your request has been Approved",
                        'message' => "Your visitor request for {$dept} on {$r['visit_date']} has been approved by University Management!",
                        'timestamp' => $r['forwarded_at'] ?? $r['created_at'],
                        'status' => 'Approved',
                        'url' => '../approvalStatus/approvalStatus.html',
                        'badge_class' => 'badge-success',
                        'icon' => 'fa-regular fa-id-card',
                        'bg_color' => '#ede9fe',
                        'color' => '#7c3aed',
                        'dot_color' => '#0088ff'
                    ];
                } elseif ($normStatus === 'rejected') {
                    $notifications[] = [
                        'id' => 'notif_rej_' . $r['id'],
                        'request_id' => $r['id'],
                        'ref_no' => $ref,
                        'category' => 'approval',
                        'category_label' => 'Declined',
                        'title' => "Your request has been Declined",
                        'message' => "Your visitor request for {$dept} was declined by University Management.",
                        'timestamp' => $r['created_at'],
                        'status' => 'Rejected',
                        'url' => '../approvalStatus/approvalStatus.html',
                        'badge_class' => 'badge-danger',
                        'icon' => 'fa-regular fa-id-card',
                        'bg_color' => '#fee2e2',
                        'color' => '#ef4444',
                        'dot_color' => '#ef4444'
                    ];
                } else {
                    // Pending
                    $notifications[] = [
                        'id' => 'notif_pend_' . $r['id'],
                        'request_id' => $r['id'],
                        'ref_no' => $ref,
                        'category' => 'approval',
                        'category_label' => 'Pending Review',
                        'title' => "Visitor Request Submitted",
                        'message' => "Your request for {$dept} on {$r['visit_date']} was submitted and is awaiting clearance.",
                        'timestamp' => $r['created_at'],
                        'status' => 'Pending',
                        'url' => '../approvalStatus/approvalStatus.html',
                        'badge_class' => 'badge-warning',
                        'icon' => 'fa-regular fa-id-card',
                        'bg_color' => '#ede9fe',
                        'color' => '#7c3aed',
                        'dot_color' => '#0088ff'
                    ];
                }
            }
        } catch (Exception $e) {}

        // 2. Published Campus Events
        try {
            $evtStmt = $this->db->query("SELECT id, ref_no, event_name, venue, event_date, start_time, organizer, created_at 
                                         FROM events 
                                         ORDER BY created_at DESC LIMIT 3");
            while ($ev = $evtStmt->fetch(PDO::FETCH_ASSOC)) {
                $notifications[] = [
                    'id' => 'notif_evt_' . $ev['id'],
                    'category' => 'event',
                    'category_label' => 'Campus Event',
                    'title' => "New Campus Event: " . $ev['event_name'],
                    'message' => "Campus event '{$ev['event_name']}' scheduled on {$ev['event_date']} at {$ev['venue']}.",
                    'timestamp' => $ev['created_at'],
                    'status' => 'Event',
                    'url' => '../dashboard/dashboard.html',
                    'badge_class' => 'badge-info',
                    'icon' => 'fa-regular fa-calendar-check',
                    'bg_color' => '#e0f2fe',
                    'color' => '#0284c7',
                    'dot_color' => '#0088ff'
                ];
            }
        } catch (Exception $e) {}

        // 3. Security Guidelines
        $notifications[] = [
            'id' => 'notif_sys_guideline',
            'category' => 'system',
            'category_label' => 'Security Notice',
            'title' => "Campus Gate Verification Rule",
            'message' => "All visitors must present valid photo identification (NIC / Passport) and approved gate pass barcode at security gates.",
            'timestamp' => date('Y-m-d 08:00:00'),
            'status' => 'Notice',
            'url' => '../dashboard/dashboard.html',
            'badge_class' => 'badge-info',
            'icon' => 'fa-solid fa-shield-halved',
            'bg_color' => '#ede9fe',
            'color' => '#7c3aed',
            'dot_color' => '#0088ff'
        ];

        // Sort by timestamp DESC
        usort($notifications, function ($a, $b) {
            $tA = strtotime($a['timestamp'] ?? 'now');
            $tB = strtotime($b['timestamp'] ?? 'now');
            return $tB - $tA;
        });

        // Add human-friendly relative time
        $now = time();
        foreach ($notifications as &$n) {
            $timeDiff = $now - strtotime($n['timestamp'] ?? 'now');
            if ($timeDiff < 60) {
                $n['time_ago'] = 'Just now';
            } elseif ($timeDiff < 3600) {
                $mins = floor($timeDiff / 60);
                $n['time_ago'] = $mins . ($mins == 1 ? ' min ago' : ' mins ago');
            } elseif ($timeDiff < 86400) {
                $hours = floor($timeDiff / 3600);
                $n['time_ago'] = $hours . ($hours == 1 ? ' hour ago' : ' hours ago');
            } elseif ($timeDiff < 604800) {
                $days = floor($timeDiff / 86400);
                $n['time_ago'] = $days . ($days == 1 ? ' day ago' : ' days ago');
            } else {
                $n['time_ago'] = date('M d, Y', strtotime($n['timestamp']));
            }
        }
        unset($n);

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'count' => count($notifications),
            'data' => $notifications,
            'server_time' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * Helper endpoint to add a quick incident (e.g. for testing real-time notifications)
     */
    public function createIncident()
    {
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

        $type = trim($input['type'] ?? 'Security Incident');
        $sector = trim($input['sector'] ?? 'Main Campus');
        $location = trim($input['location'] ?? 'Checkpoint');
        $severity = trim($input['severity'] ?? 'Critical');
        $status = trim($input['status'] ?? 'Pending Action');
        $assignedOic = trim($input['assigned_oic'] ?? 'Unassigned');
        $description = trim($input['description'] ?? 'Automated Incident Alert.');
        $directives = trim($input['directives'] ?? '');
        $code = 'INC-' . date('Y') . '-' . str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);

        try {
            $stmt = $this->db->prepare("INSERT INTO incidents (code, type, sector, location, severity, status, assigned_oic, description, directives, created_at) VALUES (:code, :type, :sector, :location, :severity, :status, :assigned_oic, :description, :directives, NOW())");
            $stmt->execute([
                ':code' => $code,
                ':type' => $type,
                ':sector' => $sector,
                ':location' => $location,
                ':severity' => $severity,
                ':status' => $status,
                ':assigned_oic' => $assignedOic,
                ':description' => $description,
                ':directives' => $directives
            ]);

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Incident created successfully.',
                'incident_id' => $this->db->lastInsertId(),
                'code' => $code
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to create incident: ' . $e->getMessage()]);
        }
    }

    /**
     * Helper endpoint to add a quick report (e.g. from OIC to CSO)
     */
    public function createReport()
    {
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

        $title = trim($input['title'] ?? 'Security Report');
        $dept = trim($input['dept'] ?? 'UCSC Sector');
        $oicName = trim($input['oic_name'] ?? 'Officer');
        $summary = trim($input['summary'] ?? 'Report submitted for review.');
        $fileName = trim($input['file_name'] ?? 'Report.pdf');
        $status = trim($input['status'] ?? 'Received');
        $code = 'REP-' . date('Y') . '-' . str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);

        try {
            $stmt = $this->db->prepare("INSERT INTO reports (code, title, dept, oic_name, report_date, status, summary, file_name, created_at) VALUES (:code, :title, :dept, :oic_name, CURDATE(), :status, :summary, :file_name, NOW())");
            $stmt->execute([
                ':code' => $code,
                ':title' => $title,
                ':dept' => $dept,
                ':oic_name' => $oicName,
                ':status' => $status,
                ':summary' => $summary,
                ':file_name' => $fileName
            ]);

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Report created successfully.',
                'report_id' => $this->db->lastInsertId(),
                'code' => $code
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to create report: ' . $e->getMessage()]);
        }
    }

    /**
     * Retrieve simple, short real-time notifications for University Management
     */
    public function getUmNotifications()
    {
        $notifications = [];

        // 1. Pending & Recent Visitor Requests
        try {
            $stmt = $this->db->query("SELECT id, ref_no, full_name, status, department, created_at 
                                      FROM visitor_requests 
                                      ORDER BY id DESC 
                                      LIMIT 10");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $status = trim($row['status'] ?? 'Pending');
                $isPending = strtolower($status) === 'pending';
                $name = htmlspecialchars(trim($row['full_name'] ?? 'Visitor'));
                
                $title = $isPending ? 'Visitor Request' : 'Visitor Pass ' . $status;
                $msg = $isPending 
                    ? "{$name} awaiting approval" 
                    : "Pass for {$name} is {$status}";

                $notifications[] = [
                    'id' => 'um_vis_' . $row['id'],
                    'category' => 'approval',
                    'title' => $title,
                    'message' => $msg,
                    'status' => $status,
                    'timestamp' => $row['created_at'],
                    'url' => '../visitorApprovals/visitorApprovals.html',
                    'icon' => 'fa-solid fa-id-card',
                    'color' => $isPending ? '#f59e0b' : '#10b981',
                    'is_critical' => $isPending
                ];
            }
        } catch (Exception $e) {}

        // 2. Pending & Approved Vehicle Passes
        try {
            $stmt = $this->db->query("SELECT id, pass_code, requester_name, vehicle_number, status, pass_type, created_at 
                                      FROM vehicle_passes 
                                      ORDER BY id DESC 
                                      LIMIT 8");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $status = trim($row['status'] ?? 'Pending');
                $isPending = strtolower($status) === 'pending';
                $vNo = htmlspecialchars(trim($row['vehicle_number'] ?? ''));
                $rName = htmlspecialchars(trim($row['requester_name'] ?? 'Applicant'));

                $title = $isPending ? 'Vehicle Pass Request' : 'Vehicle Pass ' . $status;
                $msg = $isPending 
                    ? "{$vNo} ({$rName}) awaiting review" 
                    : "Pass for {$vNo} is {$status}";

                $notifications[] = [
                    'id' => 'um_veh_' . $row['id'],
                    'category' => 'vehicle',
                    'title' => $title,
                    'message' => $msg,
                    'status' => $status,
                    'timestamp' => $row['created_at'],
                    'url' => '../vehiclePasses/vehiclePasses.html',
                    'icon' => 'fa-solid fa-car',
                    'color' => $isPending ? '#3b82f6' : '#10b981',
                    'is_critical' => $isPending
                ];
            }
        } catch (Exception $e) {}

        // 3. Upcoming Campus Events
        try {
            $stmt = $this->db->query("SELECT id, ref_no, event_name, event_date, venue, status, created_at 
                                      FROM events 
                                      ORDER BY id DESC 
                                      LIMIT 5");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $eName = htmlspecialchars(trim($row['event_name'] ?? 'Event'));
                $venue = htmlspecialchars(trim($row['venue'] ?? 'Campus'));
                $notifications[] = [
                    'id' => 'um_evt_' . $row['id'],
                    'category' => 'event',
                    'title' => 'Campus Event',
                    'message' => "{$eName} at {$venue}",
                    'status' => $row['status'] ?? 'Scheduled',
                    'timestamp' => $row['created_at'],
                    'url' => '../manageEvents/manageEvents.html',
                    'icon' => 'fa-solid fa-calendar-check',
                    'color' => '#10b981',
                    'is_critical' => false
                ];
            }
        } catch (Exception $e) {}

        // 4. Critical & High Incidents
        try {
            $stmt = $this->db->query("SELECT id, code, type, severity, location, status, created_at 
                                      FROM incidents 
                                      WHERE severity IN ('Critical', 'High') OR status != 'Resolved' 
                                      ORDER BY id DESC 
                                      LIMIT 5");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $type = htmlspecialchars(trim($row['type'] ?? 'Incident'));
                $loc = htmlspecialchars(trim($row['location'] ?? 'Campus'));
                $sev = htmlspecialchars(trim($row['severity'] ?? 'Normal'));
                $isCrit = in_array(strtolower($sev), ['critical', 'high']);
                $notifications[] = [
                    'id' => 'um_inc_' . $row['id'],
                    'category' => 'incident',
                    'title' => 'Security Incident (' . $sev . ')',
                    'message' => "{$type} at {$loc}",
                    'status' => $row['status'] ?? 'Open',
                    'timestamp' => $row['created_at'],
                    'url' => '../incidentStatistics/incidentStatistics.html',
                    'icon' => 'fa-solid fa-triangle-exclamation',
                    'color' => '#ef4444',
                    'is_critical' => $isCrit
                ];
            }
        } catch (Exception $e) {}

        // 5. CSO Security Reports
        try {
            $stmt = $this->db->query("SELECT id, code, title, report_date, created_at 
                                      FROM reports 
                                      ORDER BY id DESC 
                                      LIMIT 4");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $title = htmlspecialchars(trim($row['title'] ?? 'Security Report'));
                $notifications[] = [
                    'id' => 'um_rep_' . $row['id'],
                    'category' => 'report',
                    'title' => 'CSO Security Report',
                    'message' => "{$title} received",
                    'status' => 'Submitted',
                    'timestamp' => $row['created_at'],
                    'url' => '../reports/reports.html',
                    'icon' => 'fa-solid fa-file-invoice',
                    'color' => '#8b5cf6',
                    'is_critical' => false
                ];
            }
        } catch (Exception $e) {}

        // Sort descending by timestamp
        usort($notifications, function ($a, $b) {
            return strtotime($b['timestamp'] ?? 'now') - strtotime($a['timestamp'] ?? 'now');
        });

        // Compute relative time string
        $now = time();
        $unreadCount = 0;
        foreach ($notifications as &$n) {
            if (!empty($n['is_critical'])) {
                $unreadCount++;
            }
            $diff = $now - strtotime($n['timestamp'] ?? 'now');
            if ($diff < 60) {
                $n['time_ago'] = 'Just now';
            } elseif ($diff < 3600) {
                $mins = floor($diff / 60);
                $n['time_ago'] = $mins . ($mins == 1 ? ' min ago' : ' mins ago');
            } elseif ($diff < 86400) {
                $hours = floor($diff / 3600);
                $n['time_ago'] = $hours . ($hours == 1 ? ' hour ago' : ' hours ago');
            } else {
                $days = floor($diff / 86400);
                $n['time_ago'] = $days == 1 ? 'Yesterday' : ($days . ' days ago');
            }
        }

        if ($unreadCount === 0 && count($notifications) > 0) {
            $unreadCount = min(3, count($notifications));
        }

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'unread_count' => $unreadCount,
            'total_count' => count($notifications),
            'data' => $notifications
        ]);
    }

    /**
     * Retrieve simple, short real-time notifications for Student Portal
     */
    public function getStudentNotifications()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : (isset($_SESSION['user']['id']) ? intval($_SESSION['user']['id']) : 0);
        $email = trim($_GET['email'] ?? ($_SESSION['user']['email'] ?? ''));

        $notifications = [];

        // 1. Vehicle Pass Updates for this student (or general student passes)
        try {
            $sql = "SELECT id, pass_code, vehicle_number, status, pass_type, review_remarks, created_at, updated_at 
                    FROM vehicle_passes";
            $params = [];
            if ($userId || !empty($email)) {
                $sql .= " WHERE user_id = :uid OR requester_email = :email";
                $params[':uid'] = $userId;
                $params[':email'] = $email;
            }
            $sql .= " ORDER BY id DESC LIMIT 5";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $status = trim($row['status'] ?? 'Pending');
                $code = htmlspecialchars($row['pass_code'] ?? 'Pass');
                $vNo = htmlspecialchars($row['vehicle_number'] ?? '');
                
                $type = 'info';
                $title = 'Vehicle Pass ' . $status;
                if ($status === 'Approved') {
                    $type = 'success';
                    $msg = "Pass {$code} for {$vNo} is approved and active.";
                } elseif ($status === 'Rejected') {
                    $type = 'alert';
                    $msg = "Pass request for {$vNo} was rejected." . (!empty($row['review_remarks']) ? " Reason: {$row['review_remarks']}" : "");
                } else {
                    $type = 'info';
                    $msg = "Pass request for {$vNo} is awaiting review.";
                }

                $notifications[] = [
                    'id' => 'stu_vp_' . $row['id'],
                    'type' => $type,
                    'title' => $title,
                    'message' => $msg,
                    'timestamp' => $row['updated_at'] ?? $row['created_at'],
                    'read' => false
                ];
            }
        } catch (Exception $e) {}

        // 2. Campus Security Alerts & Notices (short and simple)
        try {
            $stmt = $this->db->query("SELECT id, code, type, location, severity, created_at 
                                      FROM incidents 
                                      WHERE severity IN ('Critical', 'High') OR status != 'Resolved' 
                                      ORDER BY id DESC LIMIT 2");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $type = htmlspecialchars($row['type'] ?? 'Incident');
                $loc = htmlspecialchars($row['location'] ?? 'Campus');
                $notifications[] = [
                    'id' => 'stu_inc_' . $row['id'],
                    'type' => 'alert',
                    'title' => 'Security Alert',
                    'message' => "{$type} reported near {$loc}. Stay vigilant.",
                    'timestamp' => $row['created_at'],
                    'read' => false
                ];
            }
        } catch (Exception $e) {}

        // 3. Campus Event Notice
        try {
            $stmt = $this->db->query("SELECT id, event_name, venue, event_date, created_at 
                                      FROM events 
                                      WHERE event_date >= CURDATE() 
                                      ORDER BY event_date ASC LIMIT 2");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $eName = htmlspecialchars($row['event_name'] ?? 'Campus Event');
                $venue = htmlspecialchars($row['venue'] ?? 'Campus');
                $notifications[] = [
                    'id' => 'stu_evt_' . $row['id'],
                    'type' => 'info',
                    'title' => 'Upcoming Event',
                    'message' => "{$eName} scheduled at {$venue}.",
                    'timestamp' => $row['created_at'],
                    'read' => true
                ];
            }
        } catch (Exception $e) {}

        // 4. Lost & Found Claim / JSO Lost Report Messages
        try {
            $lfSql = "SELECT c.id, c.status, c.created_at, i.item_name 
                      FROM lost_found_claims c 
                      JOIN lost_found_items i ON c.item_id = i.id 
                      WHERE (c.claimant_identifier = :ident OR c.claimant_id = :uid) 
                      ORDER BY c.id DESC LIMIT 2";
            $lfStmt = $this->db->prepare($lfSql);
            $lfStmt->execute([':ident' => $email, ':uid' => $userId]);
            while ($lfRow = $lfStmt->fetch(PDO::FETCH_ASSOC)) {
                $status = $lfRow['status'];
                $item = htmlspecialchars($lfRow['item_name']);
                if ($status === 'Approved') {
                    $notifications[] = [
                        'id' => 'lf_clm_' . $lfRow['id'],
                        'type' => 'success',
                        'title' => 'Claim Approved',
                        'message' => "\"{$item}\" approved. Collect at the Marshal Office.",
                        'timestamp' => $lfRow['created_at'],
                        'read' => false
                    ];
                } elseif ($status === 'Rejected') {
                    $notifications[] = [
                        'id' => 'lf_clm_' . $lfRow['id'],
                        'type' => 'alert',
                        'title' => 'Claim Not Verified',
                        'message' => "Claim for \"{$item}\" did not match. Visit Marshal Office.",
                        'timestamp' => $lfRow['created_at'],
                        'read' => false
                    ];
                }
            }
        } catch (Exception $e) {}

        // 5. Messages from JSO / Marshal Office on Student's Lost Item Reports
        try {
            $lrSql = "SELECT id, item_name, status, jso_message, jso_responded_at, updated_at
                      FROM lost_found_items
                      WHERE type = 'Lost'
                        AND jso_message IS NOT NULL
                        AND jso_message != ''
                        AND (reported_by_id = :uid OR reported_by_contact = :email)
                      ORDER BY updated_at DESC LIMIT 3";
            $lrStmt = $this->db->prepare($lrSql);
            $lrStmt->execute([':uid' => $userId, ':email' => $email]);
            while ($lrRow = $lrStmt->fetch(PDO::FETCH_ASSOC)) {
                $item = htmlspecialchars($lrRow['item_name']);
                $rawMsg = trim($lrRow['jso_message']);
                $shortMsg = htmlspecialchars(strlen($rawMsg) > 85 ? substr($rawMsg, 0, 82) . '...' : $rawMsg);
                $isReturned = strtolower($lrRow['status'] ?? '') === 'returned';

                $notifications[] = [
                    'id' => 'stu_lf_msg_' . $lrRow['id'] . '_' . strtotime($lrRow['jso_responded_at'] ?? $lrRow['updated_at'] ?? 'now'),
                    'type' => 'success',
                    'title' => $isReturned ? 'Lost Item Returned' : 'Lost Item Found!',
                    'message' => "\"{$item}\": {$shortMsg}",
                    'timestamp' => $lrRow['jso_responded_at'] ?? $lrRow['updated_at'],
                    'read' => false
                ];
            }
        } catch (Exception $e) {}

        // Sort descending by timestamp
        usort($notifications, function ($a, $b) {
            return strtotime($b['timestamp'] ?? 'now') - strtotime($a['timestamp'] ?? 'now');
        });

        // Compute relative time string (short & simple, e.g. "2h ago", "1d ago")
        $now = time();
        foreach ($notifications as &$n) {
            $diff = $now - strtotime($n['timestamp'] ?? 'now');
            if ($diff < 60) {
                $n['time'] = 'Just now';
            } elseif ($diff < 3600) {
                $mins = floor($diff / 60);
                $n['time'] = $mins . 'm ago';
            } elseif ($diff < 86400) {
                $hours = floor($diff / 3600);
                $n['time'] = $hours . 'h ago';
            } else {
                $days = floor($diff / 86400);
                $n['time'] = $days == 1 ? '1d ago' : ($days . 'd ago');
            }
        }

        $unreadCount = count(array_filter($notifications, function ($n) { return empty($n['read']); }));

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'unread_count' => $unreadCount,
            'total_count' => count($notifications),
            'data' => $notifications
        ]);
    }

    /**
     * Retrieve simple, short real-time notifications for Staff Portal
     */
    public function getStaffNotifications()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : (isset($_SESSION['user']['id']) ? intval($_SESSION['user']['id']) : 0);
        $email = trim($_GET['email'] ?? ($_SESSION['user']['email'] ?? ''));

        $notifications = [];

        // 1. Vehicle Pass Updates for this staff member
        try {
            $sql = "SELECT id, pass_code, vehicle_number, status, pass_type, review_remarks, created_at, updated_at 
                    FROM vehicle_passes";
            $params = [];
            if ($userId || !empty($email)) {
                $sql .= " WHERE user_id = :uid OR requester_email = :email";
                $params[':uid'] = $userId;
                $params[':email'] = $email;
            }
            $sql .= " ORDER BY id DESC LIMIT 5";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $status = trim($row['status'] ?? 'Pending');
                $code = htmlspecialchars($row['pass_code'] ?? 'Pass');
                $vNo = htmlspecialchars($row['vehicle_number'] ?? '');
                
                $type = 'info';
                $title = 'Vehicle Pass ' . $status;
                if ($status === 'Approved') {
                    $type = 'success';
                    $msg = "Pass {$code} for {$vNo} is approved and active.";
                } elseif ($status === 'Rejected') {
                    $type = 'alert';
                    $msg = "Pass request for {$vNo} was rejected." . (!empty($row['review_remarks']) ? " Reason: {$row['review_remarks']}" : "");
                } else {
                    $type = 'info';
                    $msg = "Pass request for {$vNo} is awaiting review.";
                }

                $notifications[] = [
                    'id' => 'stf_vp_' . $row['id'],
                    'type' => $type,
                    'title' => $title,
                    'message' => $msg,
                    'timestamp' => $row['updated_at'] ?? $row['created_at'],
                    'read' => false
                ];
            }
        } catch (Exception $e) {}

        // 2. Campus Security Alerts & Notices (short and simple)
        try {
            $stmt = $this->db->query("SELECT id, code, type, location, severity, created_at 
                                      FROM incidents 
                                      WHERE severity IN ('Critical', 'High') OR status != 'Resolved' 
                                      ORDER BY id DESC LIMIT 2");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $type = htmlspecialchars($row['type'] ?? 'Incident');
                $loc = htmlspecialchars($row['location'] ?? 'Campus');
                $notifications[] = [
                    'id' => 'stf_inc_' . $row['id'],
                    'type' => 'alert',
                    'title' => 'Security Alert',
                    'message' => "{$type} reported near {$loc}. Stay vigilant.",
                    'timestamp' => $row['created_at'],
                    'read' => false
                ];
            }
        } catch (Exception $e) {}

        // 3. Campus Event Notice
        try {
            $stmt = $this->db->query("SELECT id, event_name, venue, event_date, created_at 
                                      FROM events 
                                      WHERE event_date >= CURDATE() 
                                      ORDER BY event_date ASC LIMIT 2");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $eName = htmlspecialchars($row['event_name'] ?? 'Campus Event');
                $venue = htmlspecialchars($row['venue'] ?? 'Campus');
                $notifications[] = [
                    'id' => 'stf_evt_' . $row['id'],
                    'type' => 'info',
                    'title' => 'Upcoming Event',
                    'message' => "{$eName} scheduled at {$venue}.",
                    'timestamp' => $row['created_at'],
                    'read' => true
                ];
            }
        } catch (Exception $e) {}

        // 4. Lost & Found Claim / JSO Lost Report Messages
        try {
            $lfSql = "SELECT c.id, c.status, c.created_at, i.item_name 
                      FROM lost_found_claims c 
                      JOIN lost_found_items i ON c.item_id = i.id 
                      WHERE (c.claimant_identifier = :ident OR c.claimant_id = :uid) 
                      ORDER BY c.id DESC LIMIT 2";
            $lfStmt = $this->db->prepare($lfSql);
            $lfStmt->execute([':ident' => $email, ':uid' => $userId]);
            while ($lfRow = $lfStmt->fetch(PDO::FETCH_ASSOC)) {
                $status = $lfRow['status'];
                $item = htmlspecialchars($lfRow['item_name']);
                if ($status === 'Approved') {
                    $notifications[] = [
                        'id' => 'lf_clm_' . $lfRow['id'],
                        'type' => 'success',
                        'title' => 'Claim Approved',
                        'message' => "\"{$item}\" approved. Collect at the Marshal Office.",
                        'timestamp' => $lfRow['created_at'],
                        'read' => false
                    ];
                } elseif ($status === 'Rejected') {
                    $notifications[] = [
                        'id' => 'lf_clm_' . $lfRow['id'],
                        'type' => 'alert',
                        'title' => 'Claim Not Verified',
                        'message' => "Claim for \"{$item}\" did not match. Visit Marshal Office.",
                        'timestamp' => $lfRow['created_at'],
                        'read' => false
                    ];
                }
            }
        } catch (Exception $e) {}

        // 5. Messages from JSO / Marshal Office on Student's Lost Item Reports
        try {
            $lrSql = "SELECT id, item_name, status, jso_message, jso_responded_at, updated_at
                      FROM lost_found_items
                      WHERE type = 'Lost'
                        AND jso_message IS NOT NULL
                        AND jso_message != ''
                        AND (reported_by_id = :uid OR reported_by_contact = :email)
                      ORDER BY updated_at DESC LIMIT 3";
            $lrStmt = $this->db->prepare($lrSql);
            $lrStmt->execute([':uid' => $userId, ':email' => $email]);
            while ($lrRow = $lrStmt->fetch(PDO::FETCH_ASSOC)) {
                $item = htmlspecialchars($lrRow['item_name']);
                $rawMsg = trim($lrRow['jso_message']);
                $shortMsg = htmlspecialchars(strlen($rawMsg) > 85 ? substr($rawMsg, 0, 82) . '...' : $rawMsg);
                $isReturned = strtolower($lrRow['status'] ?? '') === 'returned';

                $notifications[] = [
                    'id' => 'stu_lf_msg_' . $lrRow['id'] . '_' . strtotime($lrRow['jso_responded_at'] ?? $lrRow['updated_at'] ?? 'now'),
                    'type' => 'success',
                    'title' => $isReturned ? 'Lost Item Returned' : 'Lost Item Found!',
                    'message' => "\"{$item}\": {$shortMsg}",
                    'timestamp' => $lrRow['jso_responded_at'] ?? $lrRow['updated_at'],
                    'read' => false
                ];
            }
        } catch (Exception $e) {}

        // Sort descending by timestamp
        usort($notifications, function ($a, $b) {
            return strtotime($b['timestamp'] ?? 'now') - strtotime($a['timestamp'] ?? 'now');
        });

        // Compute relative time string (short & simple, e.g. "2h ago", "1d ago")
        $now = time();
        foreach ($notifications as &$n) {
            $diff = $now - strtotime($n['timestamp'] ?? 'now');
            if ($diff < 60) {
                $n['time'] = 'Just now';
            } elseif ($diff < 3600) {
                $mins = floor($diff / 60);
                $n['time'] = $mins . 'm ago';
            } elseif ($diff < 86400) {
                $hours = floor($diff / 3600);
                $n['time'] = $hours . 'h ago';
            } else {
                $days = floor($diff / 86400);
                $n['time'] = $days == 1 ? '1d ago' : ($days . 'd ago');
            }
        }

        $unreadCount = count(array_filter($notifications, function ($n) { return empty($n['read']); }));

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'unread_count' => $unreadCount,
            'total_count' => count($notifications),
            'data' => $notifications
        ]);
    }

    /**
     * Retrieve simple, short real-time notifications for Junior Security Officers (JSO)
     * Gates, Visitor Entry, Vehicle Checks, Lost & Found, Shift Tasks, and Incidents
     */
    public function getJsoNotifications()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $jsoId = isset($_GET['jso_id']) ? intval($_GET['jso_id']) : ($_SESSION['user']['id'] ?? 0);
        $notifications = [];

        // 1. Critical and Active Incidents
        try {
            $stmt = $this->db->query("SELECT id, code, type, location, severity, status, created_at 
                                      FROM incidents 
                                      ORDER BY id DESC 
                                      LIMIT 4");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $type = htmlspecialchars(trim($row['type'] ?? 'Incident'));
                $loc = htmlspecialchars(trim($row['location'] ?? 'Campus'));
                $sev = htmlspecialchars(trim($row['severity'] ?? 'Normal'));
                $isCritical = in_array(strtolower($sev), ['critical', 'high']);

                $notifications[] = [
                    'id' => 'jso_inc_' . $row['id'],
                    'category' => 'incident',
                    'type' => $isCritical ? 'danger' : 'warning',
                    'title' => ($isCritical ? 'Critical Incident' : 'Incident Alert'),
                    'desc' => "{$type} at {$loc} ({$sev})",
                    'message' => "{$type} at {$loc} ({$sev})",
                    'timestamp' => $row['created_at'],
                    'url' => '/Uniguard/FrontEnd/Member1/jso/myTasks/myTasks.html',
                    'icon' => 'fa-solid fa-triangle-exclamation'
                ];
            }
        } catch (Exception $e) {}

        // 2. Shift Tasks / Duties
        try {
            $stmt = $this->db->query("SELECT id, title, sector, priority, status, created_at 
                                      FROM tasks 
                                      ORDER BY id DESC 
                                      LIMIT 5");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $title = htmlspecialchars(trim($row['title'] ?? 'Shift Task'));
                $sector = htmlspecialchars(trim($row['sector'] ?? 'Assigned Post'));
                $prio = htmlspecialchars(trim($row['priority'] ?? 'Normal'));
                $status = htmlspecialchars(trim($row['status'] ?? 'Pending'));

                $notifications[] = [
                    'id' => 'jso_tsk_' . $row['id'],
                    'category' => 'task',
                    'type' => strtolower($prio) === 'high' ? 'warning' : 'info',
                    'title' => 'Duty Assignment',
                    'desc' => "{$title} ({$sector})",
                    'message' => "{$title} ({$sector})",
                    'timestamp' => $row['created_at'],
                    'url' => '/Uniguard/FrontEnd/Member1/jso/myTasks/myTasks.html',
                    'icon' => 'fa-solid fa-list-check'
                ];
            }
        } catch (Exception $e) {}

        // 3. Visitor Requests & Clearances
        try {
            $stmt = $this->db->query("SELECT id, ref_no, full_name, department, status, created_at 
                                      FROM visitor_requests 
                                      ORDER BY id DESC 
                                      LIMIT 5");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $name = htmlspecialchars(trim($row['full_name'] ?? 'Visitor'));
                $ref = htmlspecialchars(trim($row['ref_no'] ?? ('VR-' . $row['id'])));
                $dept = htmlspecialchars(trim($row['department'] ?? 'Campus'));
                $status = htmlspecialchars(trim($row['status'] ?? 'Pass Issued'));
                $isPassIssued = in_array(strtolower($status), ['pass issued', 'approved']);

                $notifications[] = [
                    'id' => 'jso_vis_' . $row['id'],
                    'category' => 'visitor',
                    'type' => $isPassIssued ? 'info' : 'warning',
                    'title' => 'Visitor Clearance',
                    'desc' => "{$name} ({$ref}) — {$status}",
                    'message' => "{$name} ({$ref}) — {$status}",
                    'timestamp' => $row['created_at'],
                    'url' => '/Uniguard/FrontEnd/Member1/jso/visitorEntry/visitorEntry.html',
                    'icon' => 'fa-solid fa-id-card'
                ];
            }
        } catch (Exception $e) {}

        // 4. Lost & Found Pending Claims
        try {
            $stmt = $this->db->query("SELECT c.id, c.claimant_name, c.status, c.created_at, i.item_name 
                                      FROM lost_found_claims c 
                                      JOIN lost_found_items i ON c.item_id = i.id 
                                      WHERE c.status = 'Pending' 
                                      ORDER BY c.id DESC 
                                      LIMIT 4");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $item = htmlspecialchars(trim($row['item_name'] ?? 'Item'));
                $claimant = htmlspecialchars(trim($row['claimant_name'] ?? 'Campus Member'));

                $notifications[] = [
                    'id' => 'jso_lf_clm_' . $row['id'],
                    'category' => 'lostfound',
                    'type' => 'warning',
                    'title' => 'Lost & Found Claim',
                    'desc' => "Claim by {$claimant} for \"{$item}\"",
                    'message' => "Claim by {$claimant} for \"{$item}\"",
                    'timestamp' => $row['created_at'],
                    'url' => '/Uniguard/FrontEnd/Member1/jso/lostFound/lostFound.html',
                    'icon' => 'fa-solid fa-hand'
                ];
            }
        } catch (Exception $e) {}

        // 5. Student & Staff Lost Item Reports Awaiting JSO Review
        try {
            $stmt = $this->db->query("SELECT id, item_name, reported_by_name, reported_by_role, location, created_at 
                                      FROM lost_found_items 
                                      WHERE type = 'Lost' AND status IN ('Pending', 'Active')
                                      ORDER BY id DESC 
                                      LIMIT 4");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $item = htmlspecialchars(trim($row['item_name'] ?? 'Item'));
                $reporter = htmlspecialchars(trim($row['reported_by_name'] ?? 'Campus User'));
                $loc = htmlspecialchars(trim($row['location'] ?? 'Campus'));

                $notifications[] = [
                    'id' => 'jso_lf_lost_' . $row['id'],
                    'category' => 'lostfound',
                    'type' => 'warning',
                    'title' => 'Lost Item Report',
                    'desc' => "\"{$item}\" reported lost by {$reporter} ({$loc})",
                    'message' => "\"{$item}\" reported lost by {$reporter} ({$loc})",
                    'timestamp' => $row['created_at'],
                    'url' => '/Uniguard/FrontEnd/Member1/jso/lostFound/lostFound.html',
                    'icon' => 'fa-solid fa-magnifying-glass'
                ];
            }
        } catch (Exception $e) {}

        // 6. Night Vehicle Passes
        try {
            $stmt = $this->db->query("SELECT id, pass_code, vehicle_number, status, created_at 
                                      FROM vehicle_passes 
                                      WHERE pass_type = 'night' OR status = 'Approved' 
                                      ORDER BY id DESC 
                                      LIMIT 3");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $vNo = htmlspecialchars(trim($row['vehicle_number'] ?? ''));
                $code = htmlspecialchars(trim($row['pass_code'] ?? ''));

                $notifications[] = [
                    'id' => 'jso_veh_' . $row['id'],
                    'category' => 'vehicle',
                    'type' => 'info',
                    'title' => 'Vehicle Gate Pass',
                    'desc' => "Pass {$code} active for {$vNo}",
                    'message' => "Pass {$code} active for {$vNo}",
                    'timestamp' => $row['created_at'],
                    'url' => '/Uniguard/FrontEnd/Member1/jso/nightVehicle/nightVehicle.html',
                    'icon' => 'fa-solid fa-moon'
                ];
            }
        } catch (Exception $e) {}

        // Sort descending by timestamp
        usort($notifications, function ($a, $b) {
            return strtotime($b['timestamp'] ?? 'now') - strtotime($a['timestamp'] ?? 'now');
        });

        // Limit to 15 notifications
        $notifications = array_slice($notifications, 0, 15);

        // Compute relative time string (short & simple)
        $now = time();
        foreach ($notifications as &$n) {
            $diff = $now - strtotime($n['timestamp'] ?? 'now');
            if ($diff < 60) {
                $n['time'] = 'Just now';
            } elseif ($diff < 3600) {
                $mins = floor($diff / 60);
                $n['time'] = $mins . 'm ago';
            } elseif ($diff < 86400) {
                $hours = floor($diff / 3600);
                $n['time'] = $hours . 'h ago';
            } else {
                $days = floor($diff / 86400);
                $n['time'] = $days == 1 ? '1d ago' : ($days . 'd ago');
            }
        }

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'count' => count($notifications),
            'data' => $notifications
        ]);
    }
}
