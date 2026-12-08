<?php

class User
{
    private $conn;

    private $roleTableMap = [
        'oic' => 'oics',
        'officer in charge' => 'oics',
        'cso' => 'csos',
        'chief security officer' => 'csos',
        'jso' => 'jsos',
        'junior security officer' => 'jsos',
        'security officer' => 'jsos',
        'student' => 'students',
        'staff' => 'staff',
        'visitor' => 'visitors',
        'university management' => 'university_management',
        'university admin' => 'university_management',
        'um' => 'university_management',
        'admin' => 'admins',
        'system admin' => 'admins',
        'support agent' => 'support_agent',
        'support' => 'support_agent',
        'support account' => 'support_agent',
        'help centre' => 'support_agent',
        'user' => 'support_agent'
    ];

    private $tableRoleMap = [
        'support_agent' => 'Support Agent',
        'oics' => 'OIC',
        'csos' => 'CSO',
        'jsos' => 'JSO',
        'students' => 'Student',
        'staff' => 'Staff',
        'visitors' => 'Visitor',
        'university_management' => 'University Management',
        'admins' => 'Admin'
    ];

    public function __construct($db)
    {
        $this->conn = $db;
    }

    public function getTableForRole($role)
    {
        $r = strtolower(trim($role));
        return $this->roleTableMap[$r] ?? 'support_agent';
    }

    /**
     * Find user by matching NIC and Email Address (Email is Username across the system).
     * Sanitizes inputs (trims, lowercases email, removes hyphens/spaces from NIC).
     */
    public function findByNicAndEmail($nic, $email)
    {
        $cleanNic = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', trim($nic)));
        $cleanEmail = strtolower(trim($email));

        if (empty($cleanNic) || empty($cleanEmail)) {
            return false;
        }

        foreach ($this->tableRoleMap as $table => $roleDisplay) {
            try {
                // Check if table has nic or nic_passport column
                $colStmt = $this->conn->query("DESCRIBE `{$table}`");
                $cols = $colStmt->fetchAll(PDO::FETCH_COLUMN);
                $nicCol = null;
                if (in_array('nic', $cols)) {
                    $nicCol = 'nic';
                } elseif (in_array('nic_passport', $cols)) {
                    $nicCol = 'nic_passport';
                }

                if (!$nicCol) {
                    continue;
                }

                $query = "SELECT * FROM `{$table}` 
                          WHERE (LOWER(TRIM(email)) = :email OR LOWER(TRIM(username)) = :email)
                          LIMIT 1";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':email', $cleanEmail);
                $stmt->execute();
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user) {
                    $dbNic = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', trim($user[$nicCol] ?? '')));
                    // Also check if index_number or employee_id was used as alternative ID
                    $altId1 = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', trim($user['index_number'] ?? '')));
                    $altId2 = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', trim($user['employee_id'] ?? '')));

                    if (($dbNic !== '' && $dbNic === $cleanNic) || ($altId1 !== '' && $altId1 === $cleanNic) || ($altId2 !== '' && $altId2 === $cleanNic)) {
                        $user['role'] = $roleDisplay;
                        $user['_source_table'] = $table;
                        return $user;
                    }
                }
            } catch (Exception $e) {
                continue;
            }
        }

        return false;
    }

    public function findByNicUsernameEmail($nic, $username, $email)
    {
        $targetEmail = !empty($email) ? $email : $username;
        return $this->findByNicAndEmail($nic, $targetEmail);
    }

    /**
     * Update password for a specific user role and ID
     */
    public function updatePassword($id, $role, $newPassword)
    {
        $table = $this->getTableForRole($role);
        $hashed = password_hash($newPassword, PASSWORD_BCRYPT);
        $query = "UPDATE `{$table}` SET password = :pwd WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        return $stmt->execute([
            ':pwd' => $hashed,
            ':id' => (int)$id
        ]);
    }

    /**
     * Find user across role tables by username or email.
     */
    public function findByUsernameOrEmail($identifier, $role = null)
    {
        $tablesToSearch = $this->tableRoleMap;

        if ($role) {
            $tbl = $this->getTableForRole($role);
            $roleDisplay = $this->tableRoleMap[$tbl] ?? $role;
            $tablesToSearch = [$tbl => $roleDisplay];
        }

        foreach ($tablesToSearch as $table => $roleDisplay) {
            try {
                $query = "SELECT * FROM `{$table}` WHERE username = :identifier OR email = :identifier LIMIT 1";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(":identifier", $identifier);
                $stmt->execute();
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($user) {
                    if (empty($user['role']) || (strtolower(trim($user['role'])) === 'user' && $table === 'support_agent')) {
                        $user['role'] = $roleDisplay;
                    }
                    $user['meta_data'] = [
                        'assigned_sector' => $user['assigned_sector'] ?? null,
                        'badge_id' => $user['badge_id'] ?? null,
                        'phone' => $user['phone'] ?? $user['contact_phone'] ?? $user['office_phone'] ?? null,
                        'shift_schedule' => $user['shift_schedule'] ?? null,
                        'reporting_cso' => $user['reporting_cso'] ?? null,
                        'department' => $user['department'] ?? null,
                        'faculty' => $user['faculty'] ?? null,
                        'index_number' => $user['index_number'] ?? null,
                        'employee_id' => $user['employee_id'] ?? null,
                        'designation' => $user['designation'] ?? null,
                        'profile_picture' => $user['profile_picture'] ?? null
                    ];
                    return $user;
                }
            } catch (Exception $e) {
                continue;
            }
        }

        return false;
    }

    /**
     * Find user by ID across role tables or specific role table.
     */
    public function findById($id, $role = null)
    {
        $tablesToSearch = $this->tableRoleMap;

        if ($role) {
            $tbl = $this->getTableForRole($role);
            $roleDisplay = $this->tableRoleMap[$tbl] ?? $role;
            $tablesToSearch = [$tbl => $roleDisplay];
        }

        foreach ($tablesToSearch as $table => $roleDisplay) {
            $query = "SELECT *, '{$roleDisplay}' AS role FROM `{$table}` WHERE id = :id LIMIT 1";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(":id", $id, PDO::PARAM_INT);
            $stmt->execute();
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($user) {
                $user['meta_data'] = [
                    'assigned_sector' => $user['assigned_sector'] ?? null,
                    'badge_id' => $user['badge_id'] ?? null,
                    'phone' => $user['phone'] ?? $user['contact_phone'] ?? $user['office_phone'] ?? null,
                    'nic' => $user['nic'] ?? $user['nic_passport'] ?? null,
                    'address' => $user['address'] ?? null,
                    'emergency_name' => $user['emergency_name'] ?? null,
                    'emergency_relation' => $user['emergency_relation'] ?? null,
                    'emergency_phone' => $user['emergency_phone'] ?? null,
                    'shift_schedule' => $user['shift_schedule'] ?? null,
                    'reporting_cso' => $user['reporting_cso'] ?? null,
                    'department' => $user['department'] ?? null,
                    'faculty' => $user['faculty'] ?? null,
                    'index_number' => $user['index_number'] ?? null,
                    'employee_id' => $user['employee_id'] ?? null,
                    'designation' => $user['designation'] ?? null,
                    'profile_picture' => $user['profile_picture'] ?? null,
                    'vehicle_number' => $user['vehicle_number'] ?? $user['vehicle_no'] ?? null
                ];
                if (!isset($user['nic']) && isset($user['nic_passport'])) {
                    $user['nic'] = $user['nic_passport'];
                }
                if (!isset($user['phone']) && isset($user['contact_phone'])) {
                    $user['phone'] = $user['contact_phone'];
                }
                if (!isset($user['vehicle_no']) && isset($user['vehicle_number'])) {
                    $user['vehicle_no'] = $user['vehicle_number'];
                }
                return $user;
            }
        }

        return false;
    }

    /**
     * Create a new user in the specific role table.
     */
    public function create($fname, $lname, $email, $username, $hashedPassword, $role, $status = 'Active', $extraData = null)
    {
        $table = $this->getTableForRole($role);

        if (isset($extraData['meta_data']) && is_array($extraData['meta_data'])) {
            $extraData = array_merge($extraData, $extraData['meta_data']);
            unset($extraData['meta_data']);
        }

        $fields = [
            'fname' => $fname,
            'lname' => $lname,
            'email' => $email,
            'username' => !empty($email) ? $email : $username,
            'password' => $hashedPassword,
            'status' => $status
        ];

        if (is_array($extraData)) {
            foreach ($extraData as $k => $v) {
                if (!empty($k) && $k !== 'action' && $k !== 'password' && $k !== 'id') {
                    $fields[$k] = $v;
                }
            }
        }

        $colStmt = $this->conn->query("DESCRIBE `{$table}`");
        $tableCols = $colStmt->fetchAll(PDO::FETCH_COLUMN);

        $insertCols = [];
        $insertVals = [];
        $params = [];

        foreach ($fields as $col => $val) {
            if (in_array($col, $tableCols)) {
                $insertCols[] = "`{$col}`";
                $insertVals[] = ":{$col}";
                $params[":{$col}"] = $val;
            }
        }

        $query = "INSERT INTO `{$table}` (" . implode(', ', $insertCols) . ") VALUES (" . implode(', ', $insertVals) . ")";
        $stmt = $this->conn->prepare($query);

        if ($stmt->execute($params)) {
            return $this->conn->lastInsertId();
        }

        return false;
    }

    /**
     * Get all users across all role tables or filtered by specific role.
     */
    public function getAll($role = null)
    {
        $tablesToSearch = $this->tableRoleMap;

        if ($role) {
            $tbl = $this->getTableForRole($role);
            $roleDisplay = $this->tableRoleMap[$tbl] ?? $role;
            $tablesToSearch = [$tbl => $roleDisplay];
        }

        $allUsers = [];

        foreach ($tablesToSearch as $table => $roleDisplay) {
            $query = "SELECT *, '{$roleDisplay}' AS role FROM `{$table}` ORDER BY id DESC";
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $row['meta_data'] = [
                    'assigned_sector' => $row['assigned_sector'] ?? null,
                    'badge_id' => $row['badge_id'] ?? null,
                    'phone' => $row['phone'] ?? $row['contact_phone'] ?? $row['office_phone'] ?? null,
                    'nic' => $row['nic'] ?? $row['nic_passport'] ?? null,
                    'address' => $row['address'] ?? null,
                    'emergency_name' => $row['emergency_name'] ?? null,
                    'emergency_relation' => $row['emergency_relation'] ?? null,
                    'emergency_phone' => $row['emergency_phone'] ?? null,
                    'shift_schedule' => $row['shift_schedule'] ?? null,
                    'reporting_cso' => $row['reporting_cso'] ?? null,
                    'department' => $row['department'] ?? null,
                    'faculty' => $row['faculty'] ?? null,
                    'index_number' => $row['index_number'] ?? null,
                    'employee_id' => $row['employee_id'] ?? null,
                    'designation' => $row['designation'] ?? null,
                    'profile_picture' => $row['profile_picture'] ?? null,
                    'vehicle_number' => $row['vehicle_number'] ?? $row['vehicle_no'] ?? null
                ];
                if (!isset($row['nic']) && isset($row['nic_passport'])) {
                    $row['nic'] = $row['nic_passport'];
                }
                if (!isset($row['phone']) && isset($row['contact_phone'])) {
                    $row['phone'] = $row['contact_phone'];
                }
                if (!isset($row['vehicle_no']) && isset($row['vehicle_number'])) {
                    $row['vehicle_no'] = $row['vehicle_number'];
                }
                $allUsers[] = $row;
            }
        }

        return $allUsers;
    }

    /**
     * Update an existing user in their role table.
     */
    public function update($id, $fname, $lname, $email, $username, $role, $status = 'Active', $password = null, $extraData = null)
    {
        $table = $this->getTableForRole($role);

        if (isset($extraData['meta_data']) && is_array($extraData['meta_data'])) {
            $extraData = array_merge($extraData, $extraData['meta_data']);
            unset($extraData['meta_data']);
        }

        $fields = [
            'fname' => $fname,
            'lname' => $lname,
            'email' => $email,
            'username' => !empty($email) ? $email : $username,
            'status' => $status
        ];

        if (!empty($password)) {
            $fields['password'] = password_hash($password, PASSWORD_BCRYPT);
        }

        if (is_array($extraData)) {
            foreach ($extraData as $k => $v) {
                if (!empty($k) && $k !== 'action' && $k !== 'id' && $k !== 'role') {
                    $fields[$k] = $v;
                }
            }
        }

        $colStmt = $this->conn->query("DESCRIBE `{$table}`");
        $tableCols = $colStmt->fetchAll(PDO::FETCH_COLUMN);

        $sets = [];
        $params = [':id' => $id];

        foreach ($fields as $col => $val) {
            if (in_array($col, $tableCols)) {
                $sets[] = "`{$col}` = :{$col}";
                $params[":{$col}"] = $val;
            }
        }

        $query = "UPDATE `{$table}` SET " . implode(', ', $sets) . " WHERE id = :id";
        $stmt = $this->conn->prepare($query);

        return $stmt->execute($params);
    }

    /**
     * Update user account status (Active, Deactivated, Suspended).
     * Soft delete pattern: preserves audit trails and historical records.
     */
    public function updateStatus($id, $status, $role = null)
    {
        $validStatuses = ['Active', 'Deactivated', 'Suspended'];
        $cleanStatus = in_array(ucfirst(strtolower($status)), $validStatuses) ? ucfirst(strtolower($status)) : 'Deactivated';

        if ($role) {
            $table = $this->getTableForRole($role);
            $query = "UPDATE `{$table}` SET status = :status WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(":status", $cleanStatus);
            $stmt->bindParam(":id", $id, PDO::PARAM_INT);
            return $stmt->execute();
        }

        foreach ($this->tableRoleMap as $table => $roleDisplay) {
            $query = "UPDATE `{$table}` SET status = :status WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(":status", $cleanStatus);
            $stmt->bindParam(":id", $id, PDO::PARAM_INT);
            $stmt->execute();
            if ($stmt->rowCount() > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Delete a user by ID and optional role.
     */
    public function delete($id, $role = null)
    {
        if ($role) {
            $table = $this->getTableForRole($role);
            $query = "DELETE FROM `{$table}` WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(":id", $id, PDO::PARAM_INT);
            return $stmt->execute();
        }

        foreach ($this->tableRoleMap as $table => $roleDisplay) {
            $query = "DELETE FROM `{$table}` WHERE id = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(":id", $id, PDO::PARAM_INT);
            $stmt->execute();
            if ($stmt->rowCount() > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if username exists across all role tables.
     */
    public function usernameExists($username, $excludeId = null, $role = null)
    {
        $excludeTable = $role ? $this->getTableForRole($role) : null;
        foreach ($this->tableRoleMap as $table => $roleDisplay) {
            $query = "SELECT id FROM `{$table}` WHERE username = :username";
            $shouldExclude = ($excludeId && ($excludeTable ? $table === $excludeTable : true));
            if ($shouldExclude) {
                $query .= " AND id != :excludeId";
            }
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(":username", $username);
            if ($shouldExclude) {
                $stmt->bindParam(":excludeId", $excludeId, PDO::PARAM_INT);
            }
            $stmt->execute();
            if ($stmt->rowCount() > 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if email exists across all role tables.
     */
    public function emailExists($email, $excludeId = null, $role = null)
    {
        $excludeTable = $role ? $this->getTableForRole($role) : null;
        foreach ($this->tableRoleMap as $table => $roleDisplay) {
            $query = "SELECT id FROM `{$table}` WHERE email = :email";
            $shouldExclude = ($excludeId && ($excludeTable ? $table === $excludeTable : true));
            if ($shouldExclude) {
                $query .= " AND id != :excludeId";
            }
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(":email", $email);
            if ($shouldExclude) {
                $stmt->bindParam(":excludeId", $excludeId, PDO::PARAM_INT);
            }
            $stmt->execute();
            if ($stmt->rowCount() > 0) {
                return true;
            }
        }
        return false;
    }
}
