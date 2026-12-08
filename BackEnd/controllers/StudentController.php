<?php

class StudentController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Get total count of students in DB
     */
    public function getCount()
    {
        try {
            $stmt = $this->db->query("SELECT COUNT(*) FROM students");
            $count = (int)$stmt->fetchColumn();

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'count' => $count
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Get all students (with optional search)
     */
    public function getStudents()
    {
        try {
            $search = trim($_GET['search'] ?? $_GET['q'] ?? '');
            $query = "SELECT id, fname, lname, email, nic, index_number, faculty, department, programme, academic_year, phone, status, dob, gender, city, district, created_at 
                      FROM students WHERE 1=1";
            $params = [];

            if (!empty($search)) {
                $query .= " AND (index_number LIKE :s OR nic LIKE :s OR fname LIKE :s OR lname LIKE :s OR email LIKE :s OR faculty LIKE :s OR department LIKE :s)";
                $params[':s'] = "%{$search}%";
            }

            $query .= " ORDER BY id DESC";

            $limit = isset($_GET['limit']) ? max(1, min(500, (int)$_GET['limit'])) : 100;
            $query .= " LIMIT {$limit}";

            $stmt = $this->db->prepare($query);
            $stmt->execute($params);
            $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $totalCount = (int)$this->db->query("SELECT COUNT(*) FROM students")->fetchColumn();

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'count' => count($students),
                'total_count' => $totalCount,
                'data' => $students
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Search student by NIC, Student ID (index_number), or Email
     */
    public function searchStudent()
    {
        try {
            $queryStr = trim($_GET['query'] ?? $_GET['nic'] ?? $_GET['student_id'] ?? $_POST['query'] ?? '');

            if (empty($queryStr)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Search query is required.']);
                return;
            }

            $stmt = $this->db->prepare("SELECT * FROM students 
                                        WHERE nic = :q 
                                           OR index_number = :q 
                                           OR email = :q 
                                           OR username = :q 
                                           OR REPLACE(nic, '-', '') = REPLACE(:q2, '-', '')
                                           OR REPLACE(index_number, '/', '') = REPLACE(:q3, '/', '')
                                        LIMIT 1");
            $stmt->execute([
                ':q' => $queryStr,
                ':q2' => $queryStr,
                ':q3' => $queryStr
            ]);
            $student = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$student) {
                http_response_code(404);
                echo json_encode([
                    'status' => 'not_found',
                    'message' => "No registered student found matching \"{$queryStr}\"."
                ]);
                return;
            }

            // Exclude password from response
            unset($student['password']);

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'data' => $student
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Add single student
     */
    public function addStudent()
    {
        try {
            $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;

            $studentId = trim($input['studentId'] ?? $input['student_id'] ?? $input['index_number'] ?? '');
            $nic = strtoupper(trim($input['nic'] ?? ''));
            $fname = trim($input['firstName'] ?? $input['fname'] ?? '');
            $lname = trim($input['lastName'] ?? $input['lname'] ?? '');
            $email = strtolower(trim($input['email'] ?? ''));
            $phone = trim($input['phone'] ?? '');
            $dob = !empty($input['dob']) ? trim($input['dob']) : null;
            $gender = trim($input['gender'] ?? '');
            $faculty = trim($input['faculty'] ?? '');
            $department = trim($input['department'] ?? '');
            $programme = trim($input['programme'] ?? '');
            $academicYear = trim($input['academicYear'] ?? $input['academic_year'] ?? '');
            $address = trim($input['address'] ?? '');
            $city = trim($input['city'] ?? '');
            $district = trim($input['district'] ?? '');
            $emergencyName = trim($input['emergencyName'] ?? $input['emergency_name'] ?? '');
            $relationship = trim($input['relationship'] ?? $input['emergency_relation'] ?? '');
            $emergencyPhone = trim($input['emergencyPhone'] ?? $input['emergency_phone'] ?? '');
            $password = trim($input['password'] ?? '1234uniguard');

            // Validation
            if (empty($fname) || empty($email) || empty($studentId)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'First Name, Student ID, and Email are required.']);
                return;
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Invalid email address format.']);
                return;
            }

            // 1. Duplicate check: Email
            $checkEmail = $this->db->prepare("SELECT id FROM students WHERE LOWER(TRIM(email)) = :em LIMIT 1");
            $checkEmail->execute([':em' => $email]);
            if ($checkEmail->fetch()) {
                http_response_code(409);
                echo json_encode(['status' => 'error', 'message' => "Duplicate Email: A student with email '{$email}' is already registered."]);
                return;
            }

            // 2. Duplicate check: Student ID (index_number)
            if (!empty($studentId)) {
                $checkId = $this->db->prepare("SELECT id, fname, lname FROM students 
                                               WHERE LOWER(REPLACE(REPLACE(index_number, ' ', ''), '/', '')) = LOWER(REPLACE(REPLACE(:id, ' ', ''), '/', '')) 
                                               LIMIT 1");
                $checkId->execute([':id' => $studentId]);
                if ($ex = $checkId->fetch(PDO::FETCH_ASSOC)) {
                    http_response_code(409);
                    echo json_encode(['status' => 'error', 'message' => "Duplicate Student ID: Student ID '{$studentId}' is already registered to {$ex['fname']} {$ex['lname']}."]);
                    return;
                }
            }

            // 3. Duplicate check: NIC (cannot be duplicate across students, staff, or any university account)
            if (!empty($nic)) {
                $cleanNic = strtolower(str_replace([' ', '-'], '', $nic));

                // Check students
                $checkNic1 = $this->db->prepare("SELECT id, fname, lname, index_number FROM students WHERE LOWER(REPLACE(REPLACE(nic, ' ', ''), '-', '')) = :nic LIMIT 1");
                $checkNic1->execute([':nic' => $cleanNic]);
                if ($ex1 = $checkNic1->fetch(PDO::FETCH_ASSOC)) {
                    http_response_code(409);
                    echo json_encode(['status' => 'error', 'message' => "Duplicate NIC: NIC '{$nic}' is already registered to student {$ex1['fname']} {$ex1['lname']} (ID: {$ex1['index_number']})."]);
                    return;
                }

                // Check staff
                $checkNic2 = $this->db->prepare("SELECT id, fname, lname, employee_id FROM staff WHERE LOWER(REPLACE(REPLACE(nic, ' ', ''), '-', '')) = :nic LIMIT 1");
                $checkNic2->execute([':nic' => $cleanNic]);
                if ($ex2 = $checkNic2->fetch(PDO::FETCH_ASSOC)) {
                    http_response_code(409);
                    echo json_encode(['status' => 'error', 'message' => "Duplicate NIC: NIC '{$nic}' is already registered to staff member {$ex2['fname']} {$ex2['lname']} (Staff ID: {$ex2['employee_id']})."]);
                    return;
                }

                // Check other user roles (OIC, CSO, JSO, Admin, UM, Visitors)
                $otherTables = [
                    'university_management' => 'University Management',
                    'admins' => 'Admin',
                    'oics' => 'OIC',
                    'csos' => 'CSO',
                    'jsos' => 'JSO',
                    'visitors' => 'Visitor'
                ];
                foreach ($otherTables as $tbl => $roleTitle) {
                    try {
                        $checkOther = $this->db->prepare("SELECT id, fname, lname FROM `{$tbl}` WHERE LOWER(REPLACE(REPLACE(nic, ' ', ''), '-', '')) = :nic LIMIT 1");
                        $checkOther->execute([':nic' => $cleanNic]);
                        if ($exOth = $checkOther->fetch(PDO::FETCH_ASSOC)) {
                            http_response_code(409);
                            echo json_encode(['status' => 'error', 'message' => "Duplicate NIC: NIC '{$nic}' is already registered to an existing {$roleTitle} account ({$exOth['fname']} {$exOth['lname']})."]);
                            return;
                        }
                    } catch (Exception $e) {}
                }
            }

            $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
            $username = $email;

            $sql = "INSERT INTO students (
                        fname, lname, email, nic, username, password, index_number, faculty, department, 
                        programme, academic_year, phone, dob, gender, address, city, district, 
                        emergency_name, emergency_relation, emergency_phone, status, created_at
                    ) VALUES (
                        :fname, :lname, :email, :nic, :username, :pwd, :index_number, :faculty, :department,
                        :programme, :academic_year, :phone, :dob, :gender, :address, :city, :district,
                        :emergency_name, :emergency_relation, :emergency_phone, 'Active', NOW()
                    )";

            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':fname' => $fname,
                ':lname' => $lname,
                ':email' => $email,
                ':nic' => $nic,
                ':username' => $username,
                ':pwd' => $hashedPassword,
                ':index_number' => $studentId,
                ':faculty' => $faculty,
                ':department' => $department,
                ':programme' => $programme,
                ':academic_year' => $academicYear,
                ':phone' => $phone,
                ':dob' => $dob,
                ':gender' => $gender,
                ':address' => $address,
                ':city' => $city,
                ':district' => $district,
                ':emergency_name' => $emergencyName,
                ':emergency_relation' => $relationship,
                ':emergency_phone' => $emergencyPhone
            ]);

            $newId = $this->db->lastInsertId();
            $totalCount = (int)$this->db->query("SELECT COUNT(*) FROM students")->fetchColumn();

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => "Student {$fname} {$lname} ({$studentId}) registered successfully.",
                'student_id' => $newId,
                'total_count' => $totalCount
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Bulk import students from JSON payload (parsed CSV)
     */
    public function bulkImport()
    {
        try {
            $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
            $students = $input['students'] ?? [];

            if (!is_array($students) || empty($students)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'No student records provided for import.']);
                return;
            }

            $importedCount = 0;
            $duplicateCount = 0;
            $invalidCount = 0;
            $duplicateRows = [];
            $invalidRows = [];

            // Fetch all existing emails, index_numbers, and nics for fast O(1) deduplication
            $existingEmails = [];
            $existingIds = [];
            $existingNics = [];

            $rows = $this->db->query("SELECT LOWER(TRIM(email)) as em, LOWER(REPLACE(REPLACE(index_number, ' ', ''), '/', '')) as idx, LOWER(REPLACE(REPLACE(nic, ' ', ''), '-', '')) as nc FROM students")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                if (!empty($r['em'])) $existingEmails[$r['em']] = true;
                if (!empty($r['idx'])) $existingIds[$r['idx']] = true;
                if (!empty($r['nc'])) $existingNics[$r['nc']] = true;
            }

            // Also load NICs from staff and other account tables to prevent system-wide NIC duplicates
            foreach (['staff', 'university_management', 'admins', 'oics', 'csos', 'jsos', 'visitors'] as $tbl) {
                try {
                    $otherNics = $this->db->query("SELECT LOWER(REPLACE(REPLACE(nic, ' ', ''), '-', '')) as nc FROM `{$tbl}` WHERE nic IS NOT NULL AND nic != ''")->fetchAll(PDO::FETCH_COLUMN);
                    foreach ($otherNics as $on) {
                        if (!empty($on)) $existingNics[$on] = true;
                    }
                } catch (Exception $e) {}
            }

            $defaultPassword = password_hash('1234uniguard', PASSWORD_BCRYPT);

            $this->db->beginTransaction();

            $sql = "INSERT INTO students (
                        fname, lname, email, nic, username, password, index_number, faculty, department, 
                        programme, academic_year, phone, dob, gender, address, city, district, 
                        emergency_name, emergency_relation, emergency_phone, status, created_at
                    ) VALUES (
                        :fname, :lname, :email, :nic, :username, :pwd, :index_number, :faculty, :department,
                        :programme, :academic_year, :phone, :dob, :gender, :address, :city, :district,
                        :emergency_name, :emergency_relation, :emergency_phone, 'Active', NOW()
                    )";
            $stmt = $this->db->prepare($sql);

            foreach ($students as $index => $s) {
                $rowNum = $index + 2; // Accounting for 1-based index and header row

                $studentId = trim($s['studentId'] ?? $s['student_id'] ?? $s['index_number'] ?? '');
                $nic = strtoupper(trim($s['nic'] ?? ''));
                $fname = trim($s['firstName'] ?? $s['fname'] ?? '');
                $lname = trim($s['lastName'] ?? $s['lname'] ?? '');
                $email = strtolower(trim($s['email'] ?? ''));
                $phone = trim($s['phone'] ?? '');
                $dob = !empty($s['dob']) ? trim($s['dob']) : null;
                $gender = trim($s['gender'] ?? '');
                $faculty = trim($s['faculty'] ?? '');
                $department = trim($s['department'] ?? '');
                $programme = trim($s['programme'] ?? '');
                $academicYear = trim($s['academicYear'] ?? $s['academic_year'] ?? '');
                $address = trim($s['address'] ?? '');
                $city = trim($s['city'] ?? '');
                $district = trim($s['district'] ?? '');
                $emergencyName = trim($s['emergencyName'] ?? $s['emergency_name'] ?? '');
                $relationship = trim($s['relationship'] ?? $s['emergency_relation'] ?? '');
                $emergencyPhone = trim($s['emergencyPhone'] ?? $s['emergency_phone'] ?? '');

                // Validation
                if (empty($fname) || empty($email) || empty($studentId) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $invalidCount++;
                    $invalidRows[] = "Row {$rowNum} ({$studentId}): Missing required fields or invalid email";
                    continue;
                }

                // Check duplicates against DB and current batch
                $cleanNic = strtolower(str_replace([' ', '-'], '', $nic));
                $cleanId = strtolower(str_replace([' ', '/'], '', $studentId));

                if (isset($existingEmails[$email])) {
                    $duplicateCount++;
                    $duplicateRows[] = "Row {$rowNum} ({$studentId}): Email {$email} already exists";
                    continue;
                }
                if (isset($existingIds[$cleanId])) {
                    $duplicateCount++;
                    $duplicateRows[] = "Row {$rowNum} ({$studentId}): Student ID {$studentId} already exists";
                    continue;
                }
                if (!empty($cleanNic) && isset($existingNics[$cleanNic])) {
                    $duplicateCount++;
                    $duplicateRows[] = "Row {$rowNum} ({$studentId}): NIC {$nic} already exists";
                    continue;
                }

                // Register duplicate keys for subsequent batch rows
                $existingEmails[$email] = true;
                $existingIds[$cleanId] = true;
                if (!empty($cleanNic)) {
                    $existingNics[$cleanNic] = true;
                }

                $stmt->execute([
                    ':fname' => $fname,
                    ':lname' => $lname,
                    ':email' => $email,
                    ':nic' => $nic,
                    ':username' => $email,
                    ':pwd' => $defaultPassword,
                    ':index_number' => $studentId,
                    ':faculty' => $faculty,
                    ':department' => $department,
                    ':programme' => $programme,
                    ':academic_year' => $academicYear,
                    ':phone' => $phone,
                    ':dob' => $dob,
                    ':gender' => $gender,
                    ':address' => $address,
                    ':city' => $city,
                    ':district' => $district,
                    ':emergency_name' => $emergencyName,
                    ':emergency_relation' => $relationship,
                    ':emergency_phone' => $emergencyPhone
                ]);

                $importedCount++;
            }

            $this->db->commit();

            $totalCount = (int)$this->db->query("SELECT COUNT(*) FROM students")->fetchColumn();

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => "Bulk import completed. Successfully imported: {$importedCount}.",
                'imported_count' => $importedCount,
                'duplicate_count' => $duplicateCount,
                'invalid_count' => $invalidCount,
                'duplicates' => $duplicateRows,
                'invalid_rows' => $invalidRows,
                'total_count' => $totalCount
            ]);
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }
}
