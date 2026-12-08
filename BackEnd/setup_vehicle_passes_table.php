<?php
require_once __DIR__ . '/config/Database.php';

try {
    $db = (new Database())->connect();
    if (!$db) {
        die("Database connection failed.\n");
    }

    $sql = "CREATE TABLE IF NOT EXISTS vehicle_passes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        pass_code VARCHAR(50) NOT NULL UNIQUE,
        user_id INT NULL,
        requester_name VARCHAR(150) NOT NULL,
        requester_role ENUM('student', 'staff', 'visitor') NOT NULL DEFAULT 'student',
        requester_email VARCHAR(150) NULL,
        requester_phone VARCHAR(50) NULL,
        reg_staff_id VARCHAR(50) NULL,
        vehicle_number VARCHAR(50) NOT NULL,
        vehicle_type VARCHAR(50) NOT NULL,
        purpose VARCHAR(255) NULL,
        pass_type VARCHAR(50) NOT NULL DEFAULT 'standard',
        barcode VARCHAR(100) NOT NULL UNIQUE,
        status ENUM('Pending', 'Approved', 'Rejected', 'Expired') NOT NULL DEFAULT 'Pending',
        review_remarks TEXT NULL,
        reviewed_by VARCHAR(150) NULL,
        reviewed_at DATETIME NULL,
        issued_date DATE NULL,
        expire_date DATE NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_user_id (user_id),
        INDEX idx_vehicle_number (vehicle_number),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

    $db->exec($sql);
    echo "vehicle_passes table created successfully.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
