<?php
/**
 * Admin System Controller — Real-Time DB System Settings & Database Backup/Restore
 */
class AdminSystemController
{
    private $db;
    private $backupDir;

    private $defaultSettings = [
        'systemName' => 'UniGuard Security Management System',
        'supportEmail' => 'admin@uniguard.lk',
        'timezone' => 'Asia/Colombo',
        'maintenanceMode' => false,
        'sessionTimeout' => '30',
        'passwordLength' => 8,
        'require2fa' => true,
        'lockoutAttempts' => '5',
        'emailIncidents' => true,
        'smsLogins' => false,
        'dailySummary' => true
    ];

    public function __construct($db)
    {
        $this->db = $db;
        $this->backupDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'backups';
        if (!is_dir($this->backupDir)) {
            @mkdir($this->backupDir, 0777, true);
        }
        $this->ensureSettingsTable();
    }

    private function ensureSettingsTable()
    {
        try {
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS `system_settings` (
                    `setting_key` VARCHAR(100) PRIMARY KEY,
                    `setting_value` TEXT NULL,
                    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");
        } catch (Exception $e) {}
    }

    /* ==========================================
       1. SYSTEM SETTINGS (MySQL `system_settings`)
       ========================================== */
    public function getSystemSettings()
    {
        $settings = $this->defaultSettings;
        try {
            $stmt = $this->db->query("SELECT setting_key, setting_value FROM `system_settings`");
            if ($stmt) {
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $k = $row['setting_key'];
                    if (array_key_exists($k, $settings)) {
                        $decoded = json_decode($row['setting_value'], true);
                        $settings[$k] = (json_last_error() === JSON_ERROR_NONE) ? $decoded : $row['setting_value'];
                    }
                }
            }
        } catch (Exception $e) {}

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'data' => $settings
        ]);
    }

    public function saveSystemSettings()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) $input = $_POST;

        $systemName = trim($input['systemName'] ?? '');
        $supportEmail = trim($input['supportEmail'] ?? '');

        if (empty($systemName)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'System name cannot be empty.']);
            return;
        }
        if (empty($supportEmail) || !filter_var($supportEmail, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Enter a valid support contact email.']);
            return;
        }

        $toSave = [
            'systemName' => $systemName,
            'supportEmail' => $supportEmail,
            'timezone' => trim($input['timezone'] ?? 'Asia/Colombo'),
            'maintenanceMode' => (bool)($input['maintenanceMode'] ?? false),
            'sessionTimeout' => strval($input['sessionTimeout'] ?? '30'),
            'passwordLength' => max(6, min(32, intval($input['passwordLength'] ?? 8))),
            'require2fa' => (bool)($input['require2fa'] ?? false),
            'lockoutAttempts' => strval($input['lockoutAttempts'] ?? '5'),
            'emailIncidents' => (bool)($input['emailIncidents'] ?? false),
            'smsLogins' => (bool)($input['smsLogins'] ?? false),
            'dailySummary' => (bool)($input['dailySummary'] ?? false)
        ];

        try {
            $stmt = $this->db->prepare("
                INSERT INTO `system_settings` (`setting_key`, `setting_value`)
                VALUES (:k, :v)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_at` = CURRENT_TIMESTAMP
            ");
            foreach ($toSave as $k => $v) {
                $stmt->execute([':k' => $k, ':v' => json_encode($v)]);
            }

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => 'Settings saved to database successfully.',
                'data' => $toSave
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to save settings: ' . $e->getMessage()]);
        }
    }

    public function resetSystemSettings()
    {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO `system_settings` (`setting_key`, `setting_value`)
                VALUES (:k, :v)
                ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`), `updated_at` = CURRENT_TIMESTAMP
            ");
            foreach ($this->defaultSettings as $k => $v) {
                $stmt->execute([':k' => $k, ':v' => json_encode($v)]);
            }

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => 'Default settings restored.',
                'data' => $this->defaultSettings
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to reset settings: ' . $e->getMessage()]);
        }
    }

    /* ==========================================
       2. DATABASE BACKUP & RESTORE (Real SQL files)
       ========================================== */
    public function listBackups()
    {
        $files = glob($this->backupDir . DIRECTORY_SEPARATOR . '*.sql') ?: [];
        usort($files, function ($a, $b) {
            return filemtime($b) - filemtime($a);
        });

        $list = [];
        foreach ($files as $idx => $path) {
            $name = basename($path);
            $bytes = filesize($path) ?: 0;
            $mtime = filemtime($path) ?: time();
            $list[] = [
                'id' => $idx + 1,
                'filename' => $name,
                'created' => date('d M Y, h:i A', $mtime),
                'timestamp' => $mtime,
                'type' => (stripos($name, 'auto') !== false) ? 'Automatic' : 'Manual',
                'sizeBytes' => $bytes,
                'sizeKb' => round($bytes / 1024, 1),
                'sizeMb' => round($bytes / (1024 * 1024), 2)
            ];
        }

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'count' => count($list),
            'data' => $list
        ]);
    }

    public function createBackup()
    {
        try {
            $stamp = date('Y-m-d_His');
            $filename = "uniguard_backup_{$stamp}.sql";
            $filePath = $this->backupDir . DIRECTORY_SEPARATOR . $filename;

            $sql = "-- UniGuard MySQL Database Backup\n";
            $sql .= "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
            $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

            $tables = $this->db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tables as $table) {
                $createRow = $this->db->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_ASSOC);
                $createSql = $createRow['Create Table'] ?? '';
                $sql .= "DROP TABLE IF EXISTS `{$table}`;\n";
                $sql .= $createSql . ";\n\n";

                $rows = $this->db->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
                if (!empty($rows)) {
                    $cols = array_keys($rows[0]);
                    $colList = '`' . implode('`, `', $cols) . '`';
                    foreach ($rows as $row) {
                        $vals = [];
                        foreach ($cols as $c) {
                            $v = $row[$c];
                            if ($v === null) {
                                $vals[] = 'NULL';
                            } else {
                                $vals[] = $this->db->quote($v);
                            }
                        }
                        $sql .= "INSERT INTO `{$table}` ({$colList}) VALUES (" . implode(', ', $vals) . ");\n";
                    }
                    $sql .= "\n";
                }
            }

            $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

            if (file_put_contents($filePath, $sql) === false) {
                throw new Exception('Could not write SQL backup file to disk.');
            }

            $bytes = filesize($filePath) ?: strlen($sql);

            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Database backup created successfully.',
                'data' => [
                    'filename' => $filename,
                    'created' => date('d M Y, h:i A'),
                    'type' => 'Manual',
                    'sizeBytes' => $bytes,
                    'sizeKb' => round($bytes / 1024, 1),
                    'sizeMb' => round($bytes / (1024 * 1024), 2)
                ]
            ]);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Backup failed: ' . $e->getMessage()]);
        }
    }

    public function downloadBackup()
    {
        $filename = basename(trim($_GET['filename'] ?? ''));
        if (empty($filename) || !preg_match('/^[a-zA-Z0-9._-]+\.sql$/', $filename)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Invalid backup filename.']);
            return;
        }

        $filePath = $this->backupDir . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($filePath)) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Backup file not found.']);
            return;
        }

        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($filePath));
        readfile($filePath);
        exit();
    }

    public function deleteBackup()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) $input = $_POST;

        $filename = basename(trim($input['filename'] ?? ($_GET['filename'] ?? '')));
        if (empty($filename) || !preg_match('/^[a-zA-Z0-9._-]+\.sql$/', $filename)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Invalid backup filename.']);
            return;
        }

        $filePath = $this->backupDir . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($filePath)) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Backup file not found.']);
            return;
        }

        if (@unlink($filePath)) {
            http_response_code(200);
            echo json_encode(['status' => 'success', 'message' => 'Backup removed successfully.']);
        } else {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to delete backup file.']);
        }
    }

    public function restoreBackup()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) $input = $_POST;

        $filename = basename(trim($input['filename'] ?? ''));
        if (empty($filename) || !preg_match('/^[a-zA-Z0-9._-]+\.sql$/', $filename)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Invalid backup filename.']);
            return;
        }

        $filePath = $this->backupDir . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($filePath)) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'Backup file not found.']);
            return;
        }

        try {
            $sql = file_get_contents($filePath);
            if ($sql === false || trim($sql) === '') {
                throw new Exception('Backup file is empty.');
            }

            $this->db->exec("SET FOREIGN_KEY_CHECKS=0;");
            // Execute statement-by-statement cleanly
            $lines = explode("\n", $sql);
            $buffer = '';
            foreach ($lines as $line) {
                $trimmed = trim($line);
                if ($trimmed === '' || strpos($trimmed, '--') === 0) continue;
                $buffer .= $line . "\n";
                if (substr(rtrim($trimmed), -1) === ';') {
                    $this->db->exec($buffer);
                    $buffer = '';
                }
            }
            if (trim($buffer) !== '') {
                $this->db->exec($buffer);
            }
            $this->db->exec("SET FOREIGN_KEY_CHECKS=1;");

            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => "Database successfully restored from \"{$filename}\"."
            ]);
        } catch (Exception $e) {
            try { $this->db->exec("SET FOREIGN_KEY_CHECKS=1;"); } catch (Exception $ex) {}
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Restore failed: ' . $e->getMessage()]);
        }
    }
}
