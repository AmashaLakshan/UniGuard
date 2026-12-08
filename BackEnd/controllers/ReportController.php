<?php
/**
 * Report Controller - Coordinates Report APIs
 */
require_once __DIR__ . '/../models/Report.php';

class ReportController
{
    private $reportModel;

    public function __construct()
    {
        $this->reportModel = new Report();
    }

    /**
     * GET: Fetch Aggregated Live Security Statistics
     */
    public function getReportStats()
    {
        header('Content-Type: application/json');

        $scope = $_GET['scope'] ?? 'department'; // 'department' or 'summary'
        $dept = $_GET['dept'] ?? null;
        $frequency = $_GET['frequency'] ?? 'Monthly'; // 'Daily', 'Monthly', 'Annually'
        $startDate = $_GET['start_date'] ?? null;
        $endDate = $_GET['end_date'] ?? null;

        $stats = $this->reportModel->getSecurityStats($scope, $dept, $frequency, $startDate, $endDate);

        echo json_encode([
            'status' => 'success',
            'data' => $stats
        ]);
        exit;
    }

    /**
     * POST: Submit / Dispatch Report (Supports File Upload & System Generated PDFs)
     */
    public function submitReport()
    {
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
            exit;
        }

        // Handle JSON or Form-Data
        $contentType = $_SERVER["CONTENT_TYPE"] ?? '';
        $data = [];

        if (strpos($contentType, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true) ?: [];
        } else {
            $data = $_POST;
        }

        $title = trim($data['title'] ?? '');
        if (empty($title)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Report title is required.']);
            exit;
        }

        $reportScope = $data['report_scope'] ?? 'department';
        $frequency = ucfirst($data['frequency'] ?? 'Monthly');
        $period = $data['period'] ?? date('Y-m-d');
        $dept = $data['dept'] ?? ($reportScope === 'summary' ? 'All University Sectors' : 'Main Gate Complex');
        $oicName = $data['oic_name'] ?? 'Officer In Charge';
        $submittedByRole = $data['submitted_by_role'] ?? ($reportScope === 'summary' ? 'cso' : 'oic');
        $submittedByName = $data['submitted_by_name'] ?? ($reportScope === 'summary' ? 'CSO Chief Security Officer' : $oicName);
        $recipient = $data['recipient'] ?? ($reportScope === 'summary' ? 'University Management' : 'Chief Security Officer');
        $summary = $data['summary'] ?? '';
        $generatedType = $data['generated_type'] ?? 'uploaded_pdf';
        $statsData = $data['stats_data'] ?? null;

        $fileName = 'Report.pdf';
        $fileUrl = '';

        // 1. File Upload Processing
        $uploadDir = __DIR__ . '/../../uploads/reports/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        if (isset($_FILES['report_file']) && $_FILES['report_file']['error'] === UPLOAD_ERR_OK) {
            $origName = basename($_FILES['report_file']['name']);
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $safeName = 'REP_' . date('Ymd_His') . '_' . mt_rand(100, 999) . '.' . ($ext ?: 'pdf');
            $targetPath = $uploadDir . $safeName;

            if (move_uploaded_file($_FILES['report_file']['tmp_name'], $targetPath)) {
                $fileName = $origName;
                $fileUrl = '/Uniguard/uploads/reports/' . $safeName;
                $generatedType = 'uploaded_pdf';
            }
        } elseif (!empty($data['pdf_base64'])) {
            // Base64 system generated PDF upload
            $base64Data = $data['pdf_base64'];
            if (strpos($base64Data, ',') !== false) {
                $base64Data = substr($base64Data, strpos($base64Data, ',') + 1);
            }
            $base64Data = str_replace(' ', '+', $base64Data);
            $pdfBytes = base64_decode($base64Data);
            if ($pdfBytes) {
                $cleanTitle = preg_replace('/[^a-zA-Z0-9_-]/', '_', $title);
                $safeName = 'SYS_REP_' . $cleanTitle . '_' . date('Ymd_His') . '.pdf';
                file_put_contents($uploadDir . $safeName, $pdfBytes);
                $fileName = ($data['file_name'] ?? ($title . '.pdf'));
                $fileUrl = '/Uniguard/uploads/reports/' . $safeName;
                $generatedType = 'system_generated';
            }
        } elseif (!empty($data['file_name'])) {
            $fileName = $data['file_name'];
            $fileUrl = $data['file_url'] ?? '';
        }

        $reportRecord = [
            'title' => $title,
            'report_scope' => $reportScope,
            'frequency' => $frequency,
            'period' => $period,
            'dept' => $dept,
            'oic_name' => $oicName,
            'submitted_by_role' => $submittedByRole,
            'submitted_by_name' => $submittedByName,
            'recipient' => $recipient,
            'report_date' => date('Y-m-d'),
            'status' => ($reportScope === 'summary' ? 'Sent to University Management' : 'Submitted to CSO'),
            'summary' => $summary,
            'generated_type' => $generatedType,
            'file_name' => $fileName,
            'file_url' => $fileUrl,
            'stats_data' => $statsData
        ];

        $res = $this->reportModel->create($reportRecord);

        if ($res) {
            echo json_encode([
                'status' => 'success',
                'message' => 'Report successfully submitted and dispatched.',
                'data' => $res
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to save report to database.'
            ]);
        }
        exit;
    }

    /**
     * GET: Fetch Reports
     */
    public function getReports()
    {
        header('Content-Type: application/json');

        $filters = [
            'report_scope' => $_GET['scope'] ?? null, // 'department' or 'summary'
            'frequency' => $_GET['frequency'] ?? null, // 'Daily', 'Monthly', 'Annually'
            'dept' => $_GET['dept'] ?? null,
            'oic_name' => $_GET['oic_name'] ?? null,
            'recipient' => $_GET['recipient'] ?? null,
            'search' => $_GET['search'] ?? null
        ];

        $reports = $this->reportModel->getAll($filters);

        echo json_encode([
            'status' => 'success',
            'data' => $reports
        ]);
        exit;
    }

    /**
     * POST: Update Report Status (e.g. CSO Reviews OIC report)
     */
    public function updateReportStatus()
    {
        header('Content-Type: application/json');

        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $id = $input['id'] ?? null;
        $status = $input['status'] ?? 'Reviewed by CSO';
        $csoRemarks = $input['remarks'] ?? null;

        if (!$id) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Report ID is required.']);
            exit;
        }

        $ok = $this->reportModel->updateStatus($id, $status, null, $csoRemarks);

        if ($ok) {
            echo json_encode([
                'status' => 'success',
                'message' => "Report status successfully updated to '{$status}'."
            ]);
        } else {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to update report status.']);
        }
        exit;
    }

    /**
     * POST / DELETE: Delete Report
     */
    public function deleteReport()
    {
        header('Content-Type: application/json');
        $id = $_GET['id'] ?? ($_POST['id'] ?? null);

        if (!$id) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Report ID required.']);
            exit;
        }

        $ok = $this->reportModel->delete($id);
        if ($ok) {
            echo json_encode(['status' => 'success', 'message' => 'Report permanently deleted.']);
        } else {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to delete report.']);
        }
        exit;
    }
}
