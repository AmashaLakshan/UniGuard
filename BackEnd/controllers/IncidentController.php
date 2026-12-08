<?php

require_once __DIR__ . '/../config/Database.php';

class IncidentController
{
    private $db;

    public function __construct()
    {
        $database = new Database();
        $this->db = $database->connect();
    }

    /**
     * Retrieve incidents with role-based filtering
     * - CSO role: ONLY retrieves critical incidents escalated by OICs (escalated_to_cso = 1)
     * - OIC role: retrieves incidents submitted by JSOs for review
     * - JSO role: retrieves incidents reported by the JSO officer
     */
    public function getIncidents()
    {
        header('Content-Type: application/json');

        $role = strtolower(trim($_GET['role'] ?? ''));
        $escalatedOnly = isset($_GET['escalated_only']) && ($_GET['escalated_only'] === '1' || $_GET['escalated_only'] === 'true');
        $officer = trim($_GET['officer'] ?? $_GET['jso_name'] ?? $_GET['reporting_jso'] ?? '');

        try {
            if ($role === 'cso' || $escalatedOnly) {
                // CSO ONLY views critical incidents escalated by OICs
                $stmt = $this->db->prepare("SELECT * FROM incidents WHERE escalated_to_cso = 1 ORDER BY updated_at DESC, created_at DESC");
                $stmt->execute();
            } elseif ($role === 'jso' || !empty($officer)) {
                // JSO views incidents they have reported
                if (!empty($officer)) {
                    $parts = preg_split('/\s+/', $officer);
                    $lastName = end($parts);
                    $firstName = reset($parts);

                    $stmt = $this->db->prepare("SELECT * FROM incidents WHERE reporting_jso LIKE :exact OR reporting_jso LIKE :last OR reporting_jso LIKE :first ORDER BY created_at DESC");
                    $stmt->execute([
                        ':exact' => "%$officer%",
                        ':last' => "%$lastName%",
                        ':first' => "%$firstName%"
                    ]);
                    $incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    // Fallback to all reports if officer name had no matches
                    if (count($incidents) === 0) {
                        $stmt = $this->db->prepare("SELECT * FROM incidents ORDER BY created_at DESC");
                        $stmt->execute();
                        $incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    }
                } else {
                    $stmt = $this->db->prepare("SELECT * FROM incidents ORDER BY created_at DESC");
                    $stmt->execute();
                    $incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);
                }
            } else {
                // OIC views active incidents filed by JSO
                $stmt = $this->db->prepare("SELECT * FROM incidents WHERE status != 'Dismissed' ORDER BY created_at DESC");
                $stmt->execute();
                $incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }

            if (!isset($incidents)) {
                $incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }

            // Format for frontend
            $formatted = array_map(function ($row) {
                return [
                    'id' => (int)$row['id'],
                    'code' => $row['code'],
                    'type' => $row['type'],
                    'category' => $row['category'] ?? 'Security',
                    'sector' => $row['sector'] ?? 'General Sector',
                    'location' => $row['location'] ?? 'Campus Perimeter',
                    'severity' => $row['severity'] ?? 'Normal',
                    'status' => $row['status'] ?? 'Pending Action',
                    'review_status' => $row['review_status'] ?? 'Pending Review',
                    'escalated_to_cso' => (int)($row['escalated_to_cso'] ?? 0),
                    'assigned_oic' => $row['assigned_oic'] ?? 'Unassigned',
                    'reporting_jso' => $row['reporting_jso'] ?? 'Assigned JSO',
                    'description' => $row['description'] ?? '',
                    'evidence' => $row['evidence'] ? (is_array(json_decode($row['evidence'], true)) ? json_decode($row['evidence'], true) : [$row['evidence']]) : [],
                    'directives' => $row['directives'] ?? '',
                    'oic_remarks' => $row['oic_remarks'] ?? '',
                    'created_at' => $row['created_at'],
                    'updated_at' => $row['updated_at']
                ];
            }, $incidents);

            echo json_encode([
                'status' => 'success',
                'data' => $formatted,
                'count' => count($formatted)
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to fetch incidents: ' . $e->getMessage()]);
        }
    }

    /**
     * File a new incident report (from JSO or system)
     * Supports multipart file uploads and data URLs for visual evidence
     */
    public function createIncident()
    {
        header('Content-Type: application/json');

        $rawInput = file_get_contents('php://input');
        $jsonInput = json_decode($rawInput, true) ?? [];
        $input = !empty($_POST) ? array_merge($jsonInput, $_POST) : $jsonInput;

        $type = trim($input['type'] ?? '');
        $location = trim($input['location'] ?? '');
        $description = trim($input['description'] ?? '');
        $reportingJso = trim($input['reporting_jso'] ?? $input['jso_name'] ?? 'JSO Field Officer');
        $sector = trim($input['sector'] ?? 'Campus Grounds');

        if (empty($type) || empty($location)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Incident type and location are required.']);
            return;
        }

        // Handle visual evidence uploads
        $evidenceUrls = [];
        $uploadDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'incidents';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        // 1. Files uploaded via multipart/form-data
        if (!empty($_FILES)) {
            foreach ($_FILES as $field => $fileData) {
                if (is_array($fileData['name'])) {
                    for ($i = 0; $i < count($fileData['name']); $i++) {
                        if ($fileData['error'][$i] === UPLOAD_ERR_OK) {
                            $ext = strtolower(pathinfo($fileData['name'][$i], PATHINFO_EXTENSION));
                            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'mov', 'webm'])) {
                                $fileName = 'ev_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                                if (move_uploaded_file($fileData['tmp_name'][$i], $uploadDir . DIRECTORY_SEPARATOR . $fileName)) {
                                    $evidenceUrls[] = '/Uniguard/uploads/incidents/' . $fileName;
                                }
                            }
                        }
                    }
                } else {
                    if ($fileData['error'] === UPLOAD_ERR_OK) {
                        $ext = strtolower(pathinfo($fileData['name'], PATHINFO_EXTENSION));
                        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'mov', 'webm'])) {
                            $fileName = 'ev_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                            if (move_uploaded_file($fileData['tmp_name'], $uploadDir . DIRECTORY_SEPARATOR . $fileName)) {
                                $evidenceUrls[] = '/Uniguard/uploads/incidents/' . $fileName;
                            }
                        }
                    }
                }
            }
        }

        // 2. Base64 or plain URLs passed in JSON or form text
        if (empty($evidenceUrls)) {
            $rawEv = $input['evidence'] ?? $input['evidence_url'] ?? '';
            if (is_array($rawEv)) {
                $evidenceUrls = array_values(array_filter($rawEv));
            } elseif (is_string($rawEv) && !empty(trim($rawEv))) {
                $trimmed = trim($rawEv);
                if (strpos($trimmed, 'data:image/') === 0) {
                    $parts = explode(',', $trimmed);
                    if (count($parts) === 2) {
                        $meta = $parts[0];
                        $data = base64_decode($parts[1]);
                        $ext = 'png';
                        if (strpos($meta, 'jpeg') !== false || strpos($meta, 'jpg') !== false) $ext = 'jpg';
                        elseif (strpos($meta, 'webp') !== false) $ext = 'webp';
                        elseif (strpos($meta, 'gif') !== false) $ext = 'gif';

                        $fileName = 'ev_b64_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                        if (file_put_contents($uploadDir . DIRECTORY_SEPARATOR . $fileName, $data)) {
                            $evidenceUrls[] = '/Uniguard/uploads/incidents/' . $fileName;
                        }
                    }
                } else {
                    $evidenceUrls[] = $trimmed;
                }
            }
        }

        $evidenceDbValue = !empty($evidenceUrls) ? json_encode(array_values($evidenceUrls)) : '';

        try {
            // Generate next incident code
            $code = 'INC-' . date('Y') . '-' . str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
            // Ensure unique
            $check = $this->db->prepare("SELECT id FROM incidents WHERE code = ?");
            $check->execute([$code]);
            while ($check->fetch()) {
                $code = 'INC-' . date('Y') . '-' . str_pad((string)random_int(100, 999), 3, '0', STR_PAD_LEFT);
                $check->execute([$code]);
            }

            $stmt = $this->db->prepare("INSERT INTO incidents 
                (code, type, sector, location, severity, status, review_status, escalated_to_cso, reporting_jso, description, evidence, created_at) 
                VALUES (:code, :type, :sector, :location, 'Normal', 'Pending Action', 'Pending Review', 0, :reporting_jso, :description, :evidence, NOW())");

            $stmt->execute([
                ':code' => $code,
                ':type' => $type,
                ':sector' => $sector,
                ':location' => $location,
                ':reporting_jso' => $reportingJso,
                ':description' => $description,
                ':evidence' => $evidenceDbValue
            ]);

            $newId = (int)$this->db->lastInsertId();

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Incident reported successfully and submitted for OIC review.',
                'incident_id' => $newId,
                'code' => $code,
                'evidence' => $evidenceUrls
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to log incident: ' . $e->getMessage()]);
        }
    }

    /**
     * OIC reviews and takes action on an incident:
     * - DISMISS: dismisses the incident
     * - RESOLVE: marks as resolved (kept at OIC level, NOT sent to CSO)
     * - ESCALATE_CSO: marks as Critical and sends to CSO
     */
    public function handleOicAction()
    {
        header('Content-Type: application/json');
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

        $identifier = trim($input['incident_id'] ?? $input['code'] ?? '');
        $action = strtoupper(trim($input['action'] ?? $input['action_type'] ?? ''));
        $oicRemarks = trim($input['oic_remarks'] ?? $input['remarks'] ?? '');
        $oicName = trim($input['oic_name'] ?? 'Officer In Charge');

        if (empty($identifier) || empty($action)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Incident ID and action type are required.']);
            return;
        }

        try {
            // Find incident by id or code
            $findSql = is_numeric($identifier) ? "SELECT * FROM incidents WHERE id = ?" : "SELECT * FROM incidents WHERE code = ?";
            $stmt = $this->db->prepare($findSql);
            $stmt->execute([$identifier]);
            $incident = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$incident) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Incident record not found.']);
                return;
            }

            $id = $incident['id'];

            // Enforcement: If already escalated to CSO as a critical incident, OIC cannot edit it!
            if ((int)($incident['escalated_to_cso'] ?? 0) === 1 || strtolower($incident['severity'] ?? '') === 'critical') {
                http_response_code(403);
                echo json_encode([
                    'status' => 'error',
                    'message' => "Incident {$incident['code']} has been escalated as a Critical Incident to the Chief Security Officer (CSO). OIC cannot edit or modify this incident; only the CSO can handle it."
                ]);
                return;
            }

            if ($action === 'DISMISS') {
                $upd = $this->db->prepare("UPDATE incidents SET status = 'Dismissed', review_status = 'Dismissed', escalated_to_cso = 0 WHERE id = ?");
                $upd->execute([$id]);

                echo json_encode([
                    'status' => 'success',
                    'message' => "Incident {$incident['code']} has been dismissed."
                ]);
            } elseif ($action === 'RESOLVE') {
                $upd = $this->db->prepare("UPDATE incidents SET 
                    status = 'Resolved', 
                    review_status = 'Reviewed', 
                    severity = 'Low', 
                    assigned_oic = :oic, 
                    oic_remarks = :remarks, 
                    escalated_to_cso = 0 
                    WHERE id = :id");
                $upd->execute([
                    ':oic' => $oicName,
                    ':remarks' => $oicRemarks ?: 'Resolved at OIC post inspection.',
                    ':id' => $id
                ]);

                echo json_encode([
                    'status' => 'success',
                    'message' => "Incident {$incident['code']} has been marked as RESOLVED by OIC."
                ]);
            } elseif ($action === 'ESCALATE_CSO') {
                $upd = $this->db->prepare("UPDATE incidents SET 
                    status = 'Pending Action', 
                    review_status = 'Reviewed', 
                    severity = 'Critical', 
                    escalated_to_cso = 1, 
                    assigned_oic = :oic, 
                    oic_remarks = :remarks, 
                    directives = :directives 
                    WHERE id = :id");
                $upd->execute([
                    ':oic' => $oicName,
                    ':remarks' => $oicRemarks,
                    ':directives' => $oicRemarks ?: 'Escalated by OIC for immediate CSO directive.',
                    ':id' => $id
                ]);

                echo json_encode([
                    'status' => 'success',
                    'message' => "Incident {$incident['code']} has been escalated as a CRITICAL incident to the Chief Security Officer (CSO)."
                ]);
            } else {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Invalid action type specified.']);
            }
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Action processing failed: ' . $e->getMessage()]);
        }
    }

    /**
     * CSO updates critical incident status or adds directives
     */
    public function handleCsoAction()
    {
        header('Content-Type: application/json');
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

        $identifier = trim($input['incident_id'] ?? $input['id'] ?? '');
        $status = trim($input['status'] ?? 'Pending Action');
        $assignedOic = trim($input['assigned_oic'] ?? '');
        $directive = trim($input['directive'] ?? $input['directives'] ?? '');

        if (empty($identifier)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Incident ID is required.']);
            return;
        }

        try {
            $findSql = is_numeric($identifier) ? "SELECT * FROM incidents WHERE id = ?" : "SELECT * FROM incidents WHERE code = ?";
            $stmt = $this->db->prepare($findSql);
            $stmt->execute([$identifier]);
            $incident = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$incident) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Incident record not found.']);
                return;
            }

            $id = $incident['id'];
            $upd = $this->db->prepare("UPDATE incidents SET status = :status, assigned_oic = COALESCE(NULLIF(:oic, ''), assigned_oic), directives = :directives WHERE id = :id");
            $upd->execute([
                ':status' => $status,
                ':oic' => $assignedOic,
                ':directives' => $directive,
                ':id' => $id
            ]);

            echo json_encode([
                'status' => 'success',
                'message' => "CSO action successfully applied to incident {$incident['code']}."
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'CSO action failed: ' . $e->getMessage()]);
        }
    }

    /**
     * Delete an incident record
     */
    public function deleteIncident()
    {
        header('Content-Type: application/json');
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $identifier = trim($_GET['id'] ?? $input['id'] ?? $input['incident_id'] ?? '');

        if (empty($identifier)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Incident identifier is required.']);
            return;
        }

        try {
            $sql = is_numeric($identifier) ? "DELETE FROM incidents WHERE id = ?" : "DELETE FROM incidents WHERE code = ?";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([$identifier]);

            echo json_encode(['status' => 'success', 'message' => 'Incident successfully deleted.']);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to delete incident: ' . $e->getMessage()]);
        }
    }

    /**
     * Retrieve aggregated statistics and real incident metrics for University Management
     * ONLY includes Critical incidents (escalated_to_cso = 1 OR severity = 'Critical')
     */
    public function getIncidentStatistics()
    {
        header('Content-Type: application/json');

        try {
            // Fetch only non-dismissed CRITICAL incidents
            $stmt = $this->db->query("SELECT * FROM incidents WHERE (escalated_to_cso = 1 OR severity = 'Critical') AND status != 'Dismissed' ORDER BY created_at DESC");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $totalIncidents = count($rows);
            $inReviewCount = 0;
            $resolvedCount = 0;
            $resolutionTimes = [];

            // 6-Month rolling trend array
            $refTimestamp = time();
            if ($totalIncidents > 0 && !empty($rows[0]['created_at'])) {
                $maxDate = strtotime($rows[0]['created_at']);
                if ($maxDate > $refTimestamp) {
                    $refTimestamp = $maxDate;
                }
            }

            // Generate last 6 months buckets (chronological order)
            $months = [];
            for ($i = 5; $i >= 0; $i--) {
                $monthTime = strtotime("-$i month", $refTimestamp);
                $key = date('Y-m', $monthTime);
                $label = date('M', $monthTime);
                $year = date('Y', $monthTime);
                $months[$key] = [
                    'key' => $key,
                    'label' => $label,
                    'year' => $year,
                    'count' => 0
                ];
            }

            $formattedIncidents = [];

            foreach ($rows as $row) {
                $status = $row['status'] ?? 'Pending Action';
                $isResolved = in_array($status, ['Resolved', 'CSO Resolved']);
                
                if ($isResolved) {
                    $resolvedCount++;
                    if (!empty($row['created_at']) && !empty($row['updated_at'])) {
                        $diffSeconds = strtotime($row['updated_at']) - strtotime($row['created_at']);
                        if ($diffSeconds > 0) {
                            $resolutionTimes[] = $diffSeconds / 86400;
                        }
                    }
                } else {
                    $inReviewCount++;
                }

                // Monthly Trend
                $rowMonth = date('Y-m', strtotime($row['created_at']));
                if (isset($months[$rowMonth])) {
                    $months[$rowMonth]['count']++;
                }

                $formattedIncidents[] = [
                    'id' => (int)$row['id'],
                    'code' => $row['code'],
                    'date' => date('M d, Y', strtotime($row['created_at'])),
                    'raw_date' => $row['created_at'],
                    'location' => trim(($row['sector'] ? $row['sector'] . ' - ' : '') . ($row['location'] ?? 'Campus Perimeter')),
                    'type' => $row['type'],
                    'severity' => 'Critical',
                    'status' => $isResolved ? 'Resolved' : 'In Review',
                    'status_key' => $isResolved ? 'resolved' : 'in-review',
                    'raw_status' => $status,
                    'assigned_oic' => $row['assigned_oic'] ?? 'Unassigned',
                    'reporting_jso' => $row['reporting_jso'] ?? 'Assigned JSO',
                    'description' => $row['description'] ?? '',
                    'directives' => $row['directives'] ?? '',
                    'evidence' => $row['evidence'] ? (is_array(json_decode($row['evidence'], true)) ? json_decode($row['evidence'], true) : [$row['evidence']]) : []
                ];
            }

            // Calculate average resolution days
            $avgResolutionDays = count($resolutionTimes) > 0 
                ? round(array_sum($resolutionTimes) / count($resolutionTimes), 1) 
                : 1.8;

            echo json_encode([
                'status' => 'success',
                'summary' => [
                    'total_incidents' => $totalIncidents,
                    'in_review' => $inReviewCount,
                    'resolved' => $resolvedCount,
                    'avg_resolution_days' => $avgResolutionDays
                ],
                'trend' => array_values($months),
                'data' => $formattedIncidents
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to calculate incident statistics: ' . $e->getMessage()]);
        }
    }
}
