<?php

class Event
{
    private $conn;
    private $table = 'events';

    public function __construct($db)
    {
        $this->conn = $db;
        $this->ensureSchema();
    }

    /**
     * Ensure database columns exist
     */
    private function ensureSchema()
    {
        try {
            $cols = $this->conn->query("DESCRIBE `{$this->table}`")->fetchAll(PDO::FETCH_COLUMN);
            $missing = [
                'assigned_oic' => "VARCHAR(150) DEFAULT NULL",
                'cso_remarks' => "TEXT DEFAULT NULL",
                'cso_forwarded_at' => "DATETIME DEFAULT NULL",
                'assigned_jsos' => "TEXT DEFAULT NULL",
                'oic_instructions' => "TEXT DEFAULT NULL",
                'jso_assigned_at' => "DATETIME DEFAULT NULL"
            ];
            foreach ($missing as $col => $def) {
                if (!in_array($col, $cols)) {
                    $this->conn->exec("ALTER TABLE `{$this->table}` ADD COLUMN `{$col}` {$def}");
                }
            }
        } catch (Exception $e) {
            // Silently continue
        }
    }

    /**
     * Get all events with optional status, role, and assigned_oic filters
     */
    public function getAll($statusFilter = null, $role = null, $assignedOic = null)
    {
        $query = "SELECT * FROM `{$this->table}` WHERE 1=1";
        $params = [];

        // Role-based visibility
        if ($role === 'oic' || $statusFilter === 'oic_visible') {
            // OIC only sees events after CSO has forwarded them
            $query .= " AND status IN ('Forwarded to OIC', 'Dispatched to OIC', 'Assigned to JSO', 'Officers Deployed', 'Completed')";

            if (!empty($assignedOic) && strtolower($assignedOic) !== 'all') {
                $cleanOic = trim($assignedOic);
                $namePart = trim(preg_replace('/\(.*?\)/', '', $cleanOic));
                $sectorPart = '';
                if (preg_match('/\((.*?)\)/', $cleanOic, $matches)) {
                    $sectorPart = trim($matches[1]);
                }
                $sectorFallback = !empty($sectorPart) ? $sectorPart : $cleanOic;

                $query .= " AND (
                    LOWER(assigned_oic) LIKE LOWER(:aoic)
                    OR LOWER(:aoic_exact) LIKE CONCAT('%', LOWER(assigned_oic), '%')
                    OR LOWER(assigned_oic) LIKE LOWER(:aoic_name)
                    OR LOWER(venue) LIKE LOWER(:aoic_venue)
                    OR LOWER(organizer) LIKE LOWER(:aoic_org)
                )";
                $params[':aoic'] = "%" . $cleanOic . "%";
                $params[':aoic_exact'] = "%" . $cleanOic . "%";
                $params[':aoic_name'] = "%" . $namePart . "%";
                $params[':aoic_venue'] = "%" . $sectorFallback . "%";
                $params[':aoic_org'] = "%" . $sectorFallback . "%";
            }
        } elseif (!empty($statusFilter) && $statusFilter !== 'all' && $statusFilter !== 'cso_visible') {
            $query .= " AND LOWER(`status`) = LOWER(:statusFilter)";
            $params[':statusFilter'] = $statusFilter;
        }

        $query .= " ORDER BY `event_date` ASC, `id` DESC";

        $stmt = $this->conn->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get single event by ID
     */
    public function getById($id)
    {
        $query = "SELECT * FROM `{$this->table}` WHERE id = :id LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Create a new event record (Registered by University Management)
     */
    public function create($eventName, $organizer, $eventDate, $startTime, $endTime, $venue, $expectedAttendees, $contactNumber, $description, $status = 'Registered')
    {
        // Auto-generate reference number
        $lastIdStmt = $this->conn->query("SELECT MAX(id) FROM `{$this->table}`");
        $nextId = (int)$lastIdStmt->fetchColumn() + 1 + 800;
        $refNo = "EVT-" . $nextId;

        $query = "INSERT INTO `{$this->table}` 
            (`ref_no`, `event_name`, `organizer`, `event_date`, `start_time`, `end_time`, `venue`, `expected_attendees`, `contact_number`, `description`, `status`)
            VALUES
            (:ref_no, :event_name, :organizer, :event_date, :start_time, :end_time, :venue, :expected_attendees, :contact_number, :description, :status)";

        $stmt = $this->conn->prepare($query);

        $params = [
            ':ref_no' => $refNo,
            ':event_name' => $eventName,
            ':organizer' => $organizer,
            ':event_date' => $eventDate,
            ':start_time' => $startTime,
            ':end_time' => $endTime,
            ':venue' => $venue,
            ':expected_attendees' => (int)$expectedAttendees,
            ':contact_number' => $contactNumber,
            ':description' => $description,
            ':status' => $status ?: 'Registered'
        ];

        if ($stmt->execute($params)) {
            return $this->conn->lastInsertId();
        }

        return false;
    }

    /**
     * Update an existing event record
     */
    public function update($id, $eventName, $organizer, $eventDate, $startTime, $endTime, $venue, $expectedAttendees, $contactNumber, $description, $status = null)
    {
        $current = $this->getById($id);
        if (!$current) return false;

        $finalStatus = $status ?: ($current['status'] ?: 'Registered');

        $query = "UPDATE `{$this->table}` SET
            `event_name` = :event_name,
            `organizer` = :organizer,
            `event_date` = :event_date,
            `start_time` = :start_time,
            `end_time` = :end_time,
            `venue` = :venue,
            `expected_attendees` = :expected_attendees,
            `contact_number` = :contact_number,
            `description` = :description,
            `status` = :status
            WHERE id = :id";

        $stmt = $this->conn->prepare($query);

        $params = [
            ':id' => (int)$id,
            ':event_name' => $eventName,
            ':organizer' => $organizer,
            ':event_date' => $eventDate,
            ':start_time' => $startTime,
            ':end_time' => $endTime,
            ':venue' => $venue,
            ':expected_attendees' => (int)$expectedAttendees,
            ':contact_number' => $contactNumber,
            ':description' => $description,
            ':status' => $finalStatus
        ];

        return $stmt->execute($params);
    }

    /**
     * CSO Forwards Event to Department OIC
     */
    public function forwardToOic($id, $assignedOic, $csoRemarks = '')
    {
        $event = $this->getById($id);
        if (!$event) return false;

        $query = "UPDATE `{$this->table}` SET
            `status` = 'Forwarded to OIC',
            `assigned_oic` = :assigned_oic,
            `cso_remarks` = :cso_remarks,
            `cso_forwarded_at` = NOW()
            WHERE id = :id";

        $stmt = $this->conn->prepare($query);
        return $stmt->execute([
            ':assigned_oic' => $assignedOic,
            ':cso_remarks' => $csoRemarks,
            ':id' => (int)$id
        ]);
    }

    /**
     * OIC Assigns JSOs for the event (Must be in the same OIC's department only)
     * Creates real tasks in `tasks` table so JSOs see the event in their tasks list!
     */
    public function assignJsos($id, array $jsoIdentifiers, $oicInstructions = '', $oicName = '', $oicSector = '')
    {
        $event = $this->getById($id);
        if (!$event) return false;

        $assignedList = [];

        foreach ($jsoIdentifiers as $identifier) {
            $identifier = trim($identifier);
            if (empty($identifier)) continue;

            // Fetch JSO from database
            $stmt = $this->conn->prepare("SELECT id, fname, lname, badge_id, assigned_sector FROM jsos WHERE id = :id OR badge_id = :badge OR username = :uname LIMIT 1");
            $stmt->execute([':id' => $identifier, ':badge' => $identifier, ':uname' => $identifier]);
            $jso = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($jso) {
                $jsoSector = trim($jso['assigned_sector'] ?? '');

                // Verify sector restriction: must be in same OIC department
                if (!empty($oicSector) && !empty($jsoSector)) {
                    $pos1 = stripos($oicSector, $jsoSector);
                    $pos2 = stripos($jsoSector, $oicSector);
                    if ($pos1 === false && $pos2 === false) {
                        // Skip JSO not belonging to this sector
                        continue;
                    }
                }

                $jsoFullName = trim(($jso['fname'] ?? '') . ' ' . ($jso['lname'] ?? ''));
                if (empty($jsoFullName)) $jsoFullName = 'Officer ' . $jso['badge_id'];

                $assignedList[] = [
                    'id' => $jso['id'],
                    'badge_id' => $jso['badge_id'],
                    'name' => $jsoFullName,
                    'sector' => $jsoSector
                ];

                // Create task record in `tasks` table
                $taskCode = 'TSK-EVT-' . rand(1000, 9999);
                $taskTitle = "Event Security: " . $event['event_name'];
                $taskSector = !empty($event['venue']) ? $event['venue'] : ($oicSector ?: 'Main Gate Complex');
                $taskDeadline = $event['event_date'] . ' ' . ($event['start_time'] ?: '09:00:00');

                $taskInstructions = "EVENT SECURITY DUTY DIRECTIVE\n";
                $taskInstructions .= "Event: " . $event['event_name'] . " (" . ($event['ref_no'] ?? ('EVT-' . $event['id'])) . ")\n";
                $taskInstructions .= "Venue / Location: " . $event['venue'] . "\n";
                $taskInstructions .= "Schedule: " . $event['event_date'] . " from " . ($event['start_time'] ?: '--') . " to " . ($event['end_time'] ?: '--') . "\n";
                $taskInstructions .= "Expected Attendance: " . ($event['expected_attendees'] ?: 'General') . "\n";
                $taskInstructions .= "Organizing Dept: " . $event['organizer'] . "\n";
                if (!empty($event['contact_number'])) {
                    $taskInstructions .= "Emergency Contact: " . $event['contact_number'] . "\n";
                }
                if (!empty($event['description'])) {
                    $taskInstructions .= "Admin Notes: " . $event['description'] . "\n";
                }
                if (!empty($oicInstructions)) {
                    $taskInstructions .= "\nOIC SPECIAL DIRECTIVES:\n" . $oicInstructions;
                }

                try {
                    $taskStmt = $this->conn->prepare("INSERT INTO tasks (task_code, jso_id, jso_badge, jso_name, oic_name, title, sector, priority, deadline, instructions, status)
                        VALUES (:tc, :jid, :jbadge, :jname, :oic, :title, :sector, 'High', :dl, :inst, 'Pending')");
                    $taskStmt->execute([
                        ':tc' => $taskCode,
                        ':jid' => $jso['id'],
                        ':jbadge' => $jso['badge_id'],
                        ':jname' => $jsoFullName,
                        ':oic' => $oicName ?: 'Sector OIC',
                        ':title' => $taskTitle,
                        ':sector' => $taskSector,
                        ':dl' => $taskDeadline,
                        ':inst' => $taskInstructions
                    ]);
                } catch (Exception $te) {
                    // Ignore duplicate task or logging error
                }
            }
        }

        if (empty($assignedList)) {
            return false;
        }

        // Update event record
        $query = "UPDATE `{$this->table}` SET
            `status` = 'Officers Deployed',
            `assigned_jsos` = :jsos,
            `oic_instructions` = :instructions,
            `jso_assigned_at` = NOW()
            WHERE id = :id";

        $stmt = $this->conn->prepare($query);
        return $stmt->execute([
            ':jsos' => json_encode($assignedList),
            ':instructions' => $oicInstructions,
            ':id' => (int)$id
        ]);
    }

    /**
     * Delete an event by ID (CSO cannot delete)
     */
    public function delete($id, $requesterRole = null)
    {
        if ($requesterRole === 'cso' || $requesterRole === 'chief security officer') {
            return false; // Security Policy: CSO cannot delete events
        }

        $query = "DELETE FROM `{$this->table}` WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        return $stmt->execute();
    }
}
