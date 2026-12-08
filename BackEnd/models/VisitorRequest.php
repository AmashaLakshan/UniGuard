<?php

class VisitorRequest
{
    private $conn;
    private $table = 'visitor_requests';

    public function __construct($db)
    {
        $this->conn = $db;
        $this->sanitizeAssignedOics();
    }

    /**
     * Self-heal any legacy fake OIC names (e.g. C.M. Fernando, Nihal Someda, Rookantha)
     * in visitor_requests table to use real OIC profiles present in the database.
     */
    private function sanitizeAssignedOics()
    {
        try {
            $this->conn->exec("UPDATE `{$this->table}` 
                SET assigned_oic = 'Gunarathna Abaya (Main Gate Complex)' 
                WHERE assigned_oic LIKE '%Someda%' 
                   OR assigned_oic LIKE '%Fernando%' 
                   OR assigned_oic LIKE '%Rookantha%'");
        } catch (Exception $e) {
            // Silently pass if columns are not present
        }
    }

    public function getDb()
    {
        return $this->conn;
    }

    /**
     * Create a new visitor request
     */
    public function create($fullName, $nic, $contactPhone, $email, $purpose, $department, $visitDate, $visitTime, $vehicleNo = null, $notes = null, $userId = null)
    {
        // Generate unique reference number (e.g. VP-2026-0004)
        $year = date('Y');
        $seqSql = "SELECT COUNT(*) FROM `{$this->table}`";
        $seqStmt = $this->conn->query($seqSql);
        $count = (int)$seqStmt->fetchColumn() + 1;
        $refNo = sprintf("VP-%s-%04d", $year, $count);

        $query = "INSERT INTO `{$this->table}` 
                  (`ref_no`, `user_id`, `full_name`, `nic`, `contact_phone`, `email`, `purpose`, `department`, `visit_date`, `visit_time`, `vehicle_no`, `notes`, `status`) 
                  VALUES (:ref_no, :user_id, :full_name, :nic, :contact_phone, :email, :purpose, :department, :visit_date, :visit_time, :vehicle_no, :notes, 'Pending')";

        $stmt = $this->conn->prepare($query);

        $stmt->bindParam(":ref_no", $refNo);
        $stmt->bindParam(":user_id", $userId);
        $stmt->bindParam(":full_name", $fullName);
        $stmt->bindParam(":nic", $nic);
        $stmt->bindParam(":contact_phone", $contactPhone);
        $stmt->bindParam(":email", $email);
        $stmt->bindParam(":purpose", $purpose);
        $stmt->bindParam(":department", $department);
        $stmt->bindParam(":visit_date", $visitDate);
        $stmt->bindParam(":visit_time", $visitTime);
        $stmt->bindParam(":vehicle_no", $vehicleNo);
        $stmt->bindParam(":notes", $notes);

        if ($stmt->execute()) {
            return [
                'id' => $this->conn->lastInsertId(),
                'ref_no' => $refNo
            ];
        }

        return false;
    }

    /**
     * Get all visitor requests (or filtered by user_id, status, role, department, assigned_oic)
     */
    public function getAll($userId = null, $status = null, $role = null, $department = null, $assignedOic = null)
    {
        $sql = "SELECT vr.*, 
                       COALESCE(NULLIF(vr.vehicle_no, ''), v.vehicle_number) AS vehicle_no,
                       v.profile_picture AS profile_picture
                FROM `{$this->table}` vr
                LEFT JOIN `visitors` v ON (vr.user_id = v.id OR (vr.email IS NOT NULL AND vr.email != '' AND vr.email = v.email))
                WHERE 1=1";
        $params = [];

        if (!empty($userId)) {
            $sql .= " AND vr.user_id = :user_id";
            $params[':user_id'] = $userId;
        }

        if (!empty($status) && $status !== 'all') {
            if ($status === 'cso_visible') {
                // CSO sees requests approved by University Management onwards
                $sql .= " AND vr.status IN ('Approved', 'Forwarded to OIC', 'Pass Issued')";
            } elseif ($status === 'oic_visible') {
                // OIC ONLY sees requests after CSO dispatches them to OIC (NOT Approved before CSO dispatches)
                $sql .= " AND vr.status IN ('Forwarded to OIC', 'Pass Issued')";
            } else {
                $sql .= " AND LOWER(vr.status) = LOWER(:status)";
                $params[':status'] = $status;
            }
        }

        if (!empty($department)) {
            $sql .= " AND (LOWER(vr.department) LIKE LOWER(:dept) OR LOWER(vr.assigned_oic) LIKE LOWER(:dept2))";
            $params[':dept'] = "%{$department}%";
            $params[':dept2'] = "%{$department}%";
        }

        if (!empty($assignedOic) && strtolower($assignedOic) !== 'all') {
            $cleanOic = trim($assignedOic);
            $namePart = trim(preg_replace('/\(.*?\)/', '', $cleanOic));
            $sectorPart = '';
            if (preg_match('/\((.*?)\)/', $cleanOic, $matches)) {
                $sectorPart = trim($matches[1]);
            }

            $sql .= " AND (
                LOWER(vr.assigned_oic) LIKE LOWER(:aoic)
                OR LOWER(:aoic_exact) LIKE CONCAT('%', LOWER(vr.assigned_oic), '%')
                OR LOWER(vr.assigned_oic) LIKE LOWER(:aoic_name)
                OR LOWER(vr.department) LIKE LOWER(:aoic_dept)
                OR LOWER(:aoic_dept2) LIKE CONCAT('%', LOWER(vr.department), '%')
            )";
            $sectorFallback = !empty($sectorPart) ? $sectorPart : $cleanOic;
            $params[':aoic'] = "%" . $cleanOic . "%";
            $params[':aoic_exact'] = "%" . $cleanOic . "%";
            $params[':aoic_name'] = "%" . $namePart . "%";
            $params[':aoic_dept'] = "%" . $sectorFallback . "%";
            $params[':aoic_dept2'] = "%" . $sectorFallback . "%";
        }

        $sql .= " ORDER BY vr.id DESC";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);

        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $results;
    }

    /**
     * Get single request by ID
     */
    public function getById($id)
    {
        $query = "SELECT vr.*, 
                         COALESCE(NULLIF(vr.vehicle_no, ''), v.vehicle_number) AS vehicle_no,
                         v.profile_picture AS profile_picture
                  FROM `{$this->table}` vr
                  LEFT JOIN `visitors` v ON (vr.user_id = v.id OR (vr.email IS NOT NULL AND vr.email != '' AND vr.email = v.email))
                  WHERE vr.id = :id LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Get single request by Reference Number (Pass ID)
     */
    public function getByRefNo($refNo)
    {
        $cleanRef = trim($refNo);
        $query = "SELECT vr.*, 
                         COALESCE(NULLIF(vr.vehicle_no, ''), v.vehicle_number) AS vehicle_no,
                         v.profile_picture AS profile_picture
                  FROM `{$this->table}` vr
                  LEFT JOIN `visitors` v ON (vr.user_id = v.id OR (vr.email IS NOT NULL AND vr.email != '' AND vr.email = v.email))
                  WHERE vr.ref_no = :ref 
                     OR REPLACE(vr.ref_no, '-', '') = REPLACE(:ref2, '-', '')
                     OR vr.vehicle_no = :ref3
                     OR vr.nic = :ref4
                  LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([
            ':ref' => $cleanRef,
            ':ref2' => $cleanRef,
            ':ref3' => $cleanRef,
            ':ref4' => $cleanRef
        ]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Update visitor request status (Used by University Management: Approve / Reject)
     * Rule: Once approved by University Management, CSO/OIC/JSO cannot reject or delete it.
     */
    public function updateStatus($id, $status)
    {
        // Check current status before updating
        $current = $this->getById($id);
        if ($current) {
            $currentStatus = strtolower(trim($current['status'] ?? ''));
            // If already approved/forwarded/issued, rejection is not permitted
            if (in_array($currentStatus, ['approved', 'forwarded to oic', 'pass issued']) && strtolower(trim($status)) === 'rejected') {
                return false;
            }
        }

        $query = "UPDATE `{$this->table}` SET status = :status WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":status", $status);
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    /**
     * CSO Forwards Approved Visitor Request to Department OIC
     */
    public function forwardToOic($id, $assignedOic, $csoRemarks = '')
    {
        $current = $this->getById($id);
        if (!$current) {
            return false;
        }

        // Can only forward if approved by UM or already forwarded (to reassign)
        $currentStatus = strtolower(trim($current['status'] ?? ''));
        if (!in_array($currentStatus, ['approved', 'forwarded to oic', 'pass issued'])) {
            return false;
        }

        $newStatus = ($currentStatus === 'pass issued') ? 'Pass Issued' : 'Forwarded to OIC';

        $query = "UPDATE `{$this->table}` 
                  SET status = :status, 
                      assigned_oic = :assigned_oic, 
                      cso_remarks = :cso_remarks, 
                      forwarded_at = NOW() 
                  WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        return $stmt->execute([
            ':status' => $newStatus,
            ':assigned_oic' => $assignedOic,
            ':cso_remarks' => $csoRemarks,
            ':id' => (int)$id
        ]);
    }

    /**
     * OIC Confirms and Issues Digital Visitor Pass
     */
    public function issuePass($id, $issuedBy = null)
    {
        $current = $this->getById($id);
        if (!$current) {
            return false;
        }

        // Only approved or forwarded requests can have passes issued
        $currentStatus = strtolower(trim($current['status'] ?? ''));
        if (!in_array($currentStatus, ['approved', 'forwarded to oic', 'pass issued'])) {
            return false;
        }

        $query = "UPDATE `{$this->table}` 
                  SET status = 'Pass Issued', 
                      issued_by_oic = :issued_by, 
                      pass_issued_at = NOW() 
                  WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        return $stmt->execute([
            ':issued_by' => $issuedBy,
            ':id' => (int)$id
        ]);
    }

    /**
     * Delete a visitor request
     * Rule: Once approved by University Management, it cannot be deleted.
     */
    public function delete($id)
    {
        $current = $this->getById($id);
        if ($current) {
            $currentStatus = strtolower(trim($current['status'] ?? ''));
            if (in_array($currentStatus, ['approved', 'forwarded to oic', 'pass issued'])) {
                // Deletion blocked by policy
                return false;
            }
        }

        $query = "DELETE FROM `{$this->table}` WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $id, PDO::PARAM_INT);
        return $stmt->execute();
    }
}
