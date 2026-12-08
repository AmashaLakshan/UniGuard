<?php

class VehiclePass
{
    private $conn;
    private $table = 'vehicle_passes';

    public function __construct($db)
    {
        $this->conn = $db;
    }

    /**
     * Check if a vehicle already has an active or pending pass
     */
    public function getActiveOrPendingByVehicle($vehicleNumber, $passType = null, $excludeId = null)
    {
        $cleanVno = strtolower(str_replace([' ', '-'], '', trim($vehicleNumber)));
        $query = "SELECT * FROM {$this->table} 
                  WHERE LOWER(REPLACE(REPLACE(vehicle_number, ' ', ''), '-', '')) = :vno 
                  AND (
                      status = 'Pending' 
                      OR (status = 'Approved' AND (expire_date IS NULL OR expire_date >= CURDATE()))
                  )";

        if ($passType) {
            $query .= " AND pass_type = :pass_type";
            if ($passType === 'night') {
                $query .= " AND (status = 'Pending' OR (status = 'Approved' AND (night_end_time IS NULL OR night_end_time >= NOW())))";
            }
        }

        if ($excludeId) {
            $query .= " AND id != :exclude_id";
        }
        $query .= " ORDER BY id DESC LIMIT 1";

        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(':vno', $cleanVno);
        if ($passType) {
            $stmt->bindParam(':pass_type', $passType);
        }
        if ($excludeId) {
            $stmt->bindParam(':exclude_id', $excludeId, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Create new Vehicle Pass Request
     */
    public function create($data)
    {
        $query = "INSERT INTO {$this->table} (
                    pass_code, user_id, requester_name, requester_role, 
                    requester_email, requester_phone, reg_staff_id, 
                    vehicle_number, vehicle_type, purpose, pass_type, 
                    sector, night_start_time, night_end_time,
                    issued_date, expire_date,
                    barcode, status, review_remarks
                  ) VALUES (
                    :pass_code, :user_id, :requester_name, :requester_role, 
                    :requester_email, :requester_phone, :reg_staff_id, 
                    :vehicle_number, :vehicle_type, :purpose, :pass_type, 
                    :sector, :night_start_time, :night_end_time,
                    :issued_date, :expire_date,
                    :barcode, 'Pending', :review_remarks
                  )";

        $stmt = $this->conn->prepare($query);
        $stmt->execute([
            ':pass_code' => $data['pass_code'],
            ':user_id' => !empty($data['user_id']) ? $data['user_id'] : null,
            ':requester_name' => $data['requester_name'],
            ':requester_role' => $data['requester_role'] ?? 'student',
            ':requester_email' => $data['requester_email'] ?? null,
            ':requester_phone' => $data['requester_phone'] ?? null,
            ':reg_staff_id' => $data['reg_staff_id'] ?? null,
            ':vehicle_number' => $data['vehicle_number'],
            ':vehicle_type' => $data['vehicle_type'],
            ':purpose' => $data['purpose'] ?? null,
            ':pass_type' => $data['pass_type'] ?? 'standard',
            ':sector' => $data['sector'] ?? null,
            ':night_start_time' => $data['night_start_time'] ?? null,
            ':night_end_time' => $data['night_end_time'] ?? null,
            ':issued_date' => $data['issued_date'] ?? null,
            ':expire_date' => $data['expire_date'] ?? null,
            ':barcode' => $data['barcode'],
            ':review_remarks' => $data['review_remarks'] ?? null
        ]);

        return $this->conn->lastInsertId();
    }

    /**
     * Mark a pass as expired
     */
    public function markExpired($id, $expireDate)
    {
        $stmt = $this->conn->prepare("UPDATE {$this->table} SET status = 'Expired', expire_date = :exp WHERE id = :id");
        return $stmt->execute([':exp' => $expireDate, ':id' => $id]);
    }

    /**
     * Get pass by ID
     */
    public function getById($id)
    {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Get pass by pass code
     */
    public function getByPassCode($code)
    {
        $stmt = $this->conn->prepare("SELECT * FROM {$this->table} WHERE pass_code = :code LIMIT 1");
        $stmt->execute([':code' => $code]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Find pass by vehicle number, barcode, or pass code
     */
    public function findByVehicleOrCode($query)
    {
        $cleanVno = strtolower(str_replace([' ', '-'], '', trim($query)));
        $raw = strtolower(trim($query));

        $sql = "SELECT * FROM {$this->table} 
                WHERE LOWER(REPLACE(REPLACE(vehicle_number, ' ', ''), '-', '')) = :clean_vno
                   OR LOWER(pass_code) = :raw_code
                   OR LOWER(barcode) = :raw_barcode
                ORDER BY 
                    CASE 
                        WHEN pass_type = 'night' AND status = 'Approved' AND (night_end_time IS NULL OR night_end_time >= NOW()) THEN 1
                        WHEN status = 'Approved' THEN 2 
                        WHEN status = 'Pending' THEN 3 
                        ELSE 4 
                    END, id DESC
                LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        $stmt->bindParam(':clean_vno', $cleanVno);
        $stmt->bindParam(':raw_code', $raw);
        $stmt->bindParam(':raw_barcode', $raw);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Find all passes for a vehicle or barcode (both standard and night passes)
     */
    public function findAllByVehicleOrCode($query)
    {
        $cleanVno = strtolower(str_replace([' ', '-'], '', trim($query)));
        $raw = strtolower(trim($query));

        $sql = "SELECT * FROM {$this->table} 
                WHERE LOWER(REPLACE(REPLACE(vehicle_number, ' ', ''), '-', '')) = :clean_vno
                   OR LOWER(pass_code) = :raw_code
                   OR LOWER(barcode) = :raw_barcode
                ORDER BY 
                    CASE 
                        WHEN pass_type = 'night' AND status = 'Approved' THEN 1
                        WHEN status = 'Approved' THEN 2 
                        WHEN status = 'Pending' THEN 3 
                        ELSE 4 
                    END, id DESC";

        $stmt = $this->conn->prepare($sql);
        $stmt->bindParam(':clean_vno', $cleanVno);
        $stmt->bindParam(':raw_code', $raw);
        $stmt->bindParam(':raw_barcode', $raw);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get list of passes with filters
     */
    public function getAll($filters = [])
    {
        $query = "SELECT * FROM {$this->table} WHERE 1=1";
        $params = [];

        if (!empty($filters['user_id'])) {
            $query .= " AND user_id = :uid";
            $params[':uid'] = $filters['user_id'];
        }

        if (!empty($filters['requester_email'])) {
            $query .= " AND requester_email = :remail";
            $params[':remail'] = $filters['requester_email'];
        }

        if (!empty($filters['pass_type']) && strtolower($filters['pass_type']) !== 'all') {
            $query .= " AND LOWER(pass_type) = LOWER(:ptype)";
            $params[':ptype'] = $filters['pass_type'];
        }

        if (!empty($filters['sector']) && strtolower($filters['sector']) !== 'all') {
            $query .= " AND LOWER(sector) = LOWER(:psector)";
            $params[':psector'] = $filters['sector'];
        }

        if (!empty($filters['role']) && strtolower($filters['role']) !== 'all') {
            $query .= " AND LOWER(requester_role) = LOWER(:rrole)";
            $params[':rrole'] = $filters['role'];
        }

        if (!empty($filters['status']) && strtolower($filters['status']) !== 'all') {
            $query .= " AND LOWER(status) = LOWER(:rstatus)";
            $params[':rstatus'] = $filters['status'];
        }

        if (!empty($filters['search'])) {
            $search = '%' . $filters['search'] . '%';
            $query .= " AND (pass_code LIKE :s1 OR requester_name LIKE :s2 OR vehicle_number LIKE :s3 OR reg_staff_id LIKE :s4 OR sector LIKE :s5)";
            $params[':s1'] = $search;
            $params[':s2'] = $search;
            $params[':s3'] = $search;
            $params[':s4'] = $search;
            $params[':s5'] = $search;
        }

        $query .= " ORDER BY created_at DESC";

        $stmt = $this->conn->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Update pass review (Approve or Reject)
     */
    public function updateReview($id, $status, $reviewedBy, $remarks = '', $expireDate = null)
    {
        $query = "UPDATE {$this->table} SET 
                    status = :status,
                    reviewed_by = :reviewed_by,
                    reviewed_at = NOW(),
                    review_remarks = :remarks";
        
        $params = [
            ':id' => $id,
            ':status' => $status,
            ':reviewed_by' => $reviewedBy,
            ':remarks' => $remarks
        ];

        if ($status === 'Approved') {
            $query .= ", issued_date = CURDATE(), expire_date = :expire_date";
            $params[':expire_date'] = $expireDate ? $expireDate : date('Y-m-d', strtotime('+1 year'));
        }

        $query .= " WHERE id = :id";

        $stmt = $this->conn->prepare($query);
        return $stmt->execute($params);
    }

    /**
     * Get statistics for management
     */
    public function getStats()
    {
        $stats = [
            'total' => 0,
            'active' => 0,
            'pending' => 0,
            'approved_today' => 0,
            'rejected' => 0
        ];

        $stmt = $this->conn->query("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'Approved' AND DATE(reviewed_at) = CURDATE() THEN 1 ELSE 0 END) as approved_today,
                SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected
            FROM {$this->table}
        ");

        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $stats['total'] = (int)($row['total'] ?? 0);
            $stats['active'] = (int)($row['active'] ?? 0);
            $stats['pending'] = (int)($row['pending'] ?? 0);
            $stats['approved_today'] = (int)($row['approved_today'] ?? 0);
            $stats['rejected'] = (int)($row['rejected'] ?? 0);
        }

        return $stats;
    }

    /**
     * Get statistics for OIC Night Vehicle Entry
     */
    public function getNightStats($sector = null)
    {
        $stats = [
            'total' => 0,
            'active' => 0,
            'pending' => 0,
            'rejected' => 0
        ];

        $query = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending,
                    SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as active,
                    SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected
                  FROM {$this->table}
                  WHERE pass_type = 'night'";
        $params = [];

        if (!empty($sector) && strtolower($sector) !== 'all') {
            $query .= " AND LOWER(sector) = LOWER(:sector)";
            $params[':sector'] = $sector;
        }

        $stmt = $this->conn->prepare($query);
        $stmt->execute($params);

        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $stats['total'] = (int)($row['total'] ?? 0);
            $stats['pending'] = (int)($row['pending'] ?? 0);
            $stats['active'] = (int)($row['active'] ?? 0);
            $stats['rejected'] = (int)($row['rejected'] ?? 0);
        }

        return $stats;
    }
}
