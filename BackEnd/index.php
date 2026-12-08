<?php

// Set JSON headers and CORS headers
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS, PUT, DELETE");
header("Access-Control-Max-Age: 3600");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(200);
    exit();
}

date_default_timezone_set('Asia/Colombo');

require_once __DIR__ . '/config/Database.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/UserController.php';
require_once __DIR__ . '/controllers/SupportController.php';
require_once __DIR__ . '/controllers/TaskController.php';
require_once __DIR__ . '/controllers/EventController.php';
require_once __DIR__ . '/controllers/VisitorRequestController.php';
require_once __DIR__ . '/controllers/NotificationController.php';
require_once __DIR__ . '/controllers/DirectiveController.php';
require_once __DIR__ . '/controllers/IncidentController.php';
require_once __DIR__ . '/controllers/ReportController.php';
require_once __DIR__ . '/controllers/VehiclePassController.php';
require_once __DIR__ . '/controllers/StudentController.php';
require_once __DIR__ . '/controllers/StaffController.php';
require_once __DIR__ . '/controllers/LostFoundController.php';
require_once __DIR__ . '/controllers/AdminSystemController.php';

// Initialize Database connection
$database = new Database();
$db = $database->connect();

if (!$db) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => 'Database connection failed.'
    ]);
    exit();
}

// Instantiate Controllers
$authController = new AuthController($db);
$userController = new UserController($db);
$supportController = new SupportController($db);
$taskController = new TaskController($db);
$eventController = new EventController($db);
$visitorRequestController = new VisitorRequestController($db);
$notificationController = new NotificationController($db);
$directiveController = new DirectiveController($db);
$incidentController = new IncidentController();
$reportController = new ReportController();
$vehiclePassController = new VehiclePassController($db);
$studentController = new StudentController($db);
$staffController = new StaffController($db);
$lostFoundController = new LostFoundController($db);
$adminSystemController = new AdminSystemController($db);

// Determine route action
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Check JSON body for action parameter if not in $_GET or $_POST
if (empty($action)) {
    $rawInput = file_get_contents('php://input');
    if (!empty($rawInput)) {
        $jsonInput = json_decode($rawInput, true);
        if (is_array($jsonInput) && isset($jsonInput['action'])) {
            $action = $jsonInput['action'];
        }
    }
}

// Router dispatch
switch ($action) {
    // Auth Routes
    case 'login':
        $authController->login();
        break;

    case 'register':
    case 'register_visitor':
        $authController->registerVisitor();
        break;

    case 'logout':
        $authController->logout();
        break;

    case 'check_auth':
        $authController->checkAuth();
        break;

    case 'forgot_password':
        $authController->forgotPassword();
        break;

    case 'verify_otp':
        $authController->verifyOtp();
        break;

    case 'resend_otp':
        $authController->resendOtp();
        break;

    case 'verify_reset_token':
        $authController->verifyResetToken();
        break;

    case 'reset_password':
        $authController->resetPassword();
        break;

    // User Management Routes
    case 'add_user':
        $userController->addUser();
        break;

    case 'get_users':
        $userController->getUsers();
        break;

    case 'update_user':
        $userController->updateUser();
        break;

    case 'toggle_user_status':
    case 'deactivate_user':
        $userController->toggleUserStatus();
        break;

    case 'delete_user':
        $userController->deleteUser();
        break;

    // Profile Management Routes
    case 'get_profile':
        $userController->getProfile();
        break;

    case 'update_profile':
        $userController->updateProfile();
        break;

    case 'get_emergency_contacts':
        $userController->getEmergencyContacts();
        break;

    // Support System Routes
    case 'get_support_stats':
        $supportController->getStats();
        break;

    case 'get_tickets':
        $supportController->getTickets();
        break;

    case 'create_ticket':
        $supportController->createTicket();
        break;

    case 'update_ticket':
        $supportController->updateTicket();
        break;

    case 'delete_ticket':
        $supportController->deleteTicket();
        break;

    case 'get_faqs':
        $supportController->getFaqs();
        break;

    case 'create_faq':
        $supportController->createFaq();
        break;

    case 'update_faq':
        $supportController->updateFaq();
        break;

    case 'delete_faq':
        $supportController->deleteFaq();
        break;

    case 'get_faq_categories':
        $supportController->getCategories();
        break;

    case 'create_faq_category':
        $supportController->createCategory();
        break;

    case 'update_faq_category':
        $supportController->updateCategory();
        break;

    case 'delete_faq_category':
        $supportController->deleteCategory();
        break;

    // Task Directives Routes (OIC & JSO Task Subsystem)
    case 'get_tasks':
        $taskController->getTasks();
        break;

    case 'get_jsos':
        $taskController->getJsos();
        break;

    case 'create_task':
        $taskController->createTask();
        break;

    case 'update_task_status':
        $taskController->updateTaskStatus();
        break;

    case 'delete_task':
        $taskController->deleteTask();
        break;

    case 'get_jso_dashboard_data':
        $taskController->getJsoDashboardData();
        break;

    case 'get_oic_dashboard_data':
        $taskController->getOicDashboardData();
        break;

    case 'get_cso_dashboard_data':
        $taskController->getCsoDashboardData();
        break;

    case 'log_gate_movement':
        $taskController->logGateMovement();
        break;

    case 'get_gate_logs':
        $taskController->getGateLogs();
        break;

    case 'get_movement_status':
        $taskController->getMovementStatus();
        break;

    // Manage Events Routes (University Management Subsystem)
    case 'get_events':
        $eventController->getEvents();
        break;

    case 'create_event':
        $eventController->createEvent();
        break;

    case 'update_event':
        $eventController->updateEvent();
        break;

    case 'delete_event':
        $eventController->deleteEvent();
        break;

    case 'cso_forward_event':
    case 'forward_event':
        $eventController->csoForwardEvent();
        break;

    case 'oic_assign_event_jsos':
    case 'assign_event_jsos':
        $eventController->oicAssignJsos();
        break;

    // Visitor Requests Routes (Visitor & Security Management Subsystem)
    case 'get_visitor_approval_trend':
    case 'get_um_dashboard_stats':
        $visitorRequestController->getVisitorApprovalTrend();
        break;

    case 'get_visitor_requests':
        $visitorRequestController->getVisitorRequests();
        break;

    case 'get_oics':
        $visitorRequestController->getOics();
        break;

    case 'create_visitor_request':
        $visitorRequestController->createVisitorRequest();
        break;

    case 'update_visitor_status':
        $visitorRequestController->updateVisitorStatus();
        break;

    case 'cso_forward_visitor':
    case 'forward_visitor_request':
        $visitorRequestController->csoForwardToOic();
        break;

    case 'oic_issue_pass':
    case 'issue_visitor_pass':
        $visitorRequestController->oicIssuePass();
        break;

    case 'verify_visitor_pass':
    case 'verify_pass':
        $visitorRequestController->verifyPass();
        break;

    case 'get_visitor_stats':
        $visitorRequestController->getVisitorStats();
        break;

    // CSO, UM & Visitor Real-Time Notifications
    case 'get_um_notifications':
        $notificationController->getUmNotifications();
        break;

    case 'get_cso_notifications':
        $notificationController->getCsoNotifications();
        break;

    case 'get_visitor_notifications':
        $notificationController->getVisitorNotifications();
        break;

    case 'get_student_notifications':
        $notificationController->getStudentNotifications();
        break;

    case 'get_staff_notifications':
        $notificationController->getStaffNotifications();
        break;

    case 'get_jso_notifications':
        $notificationController->getJsoNotifications();
        break;

    // Incident Operations (JSO, OIC Review & CSO Escalation)
    case 'get_incidents':
        $incidentController->getIncidents();
        break;

    case 'get_incident_statistics':
        $incidentController->getIncidentStatistics();
        break;

    case 'create_incident':
        $incidentController->createIncident();
        break;

    case 'oic_incident_action':
        $incidentController->handleOicAction();
        break;

    case 'cso_incident_action':
        $incidentController->handleCsoAction();
        break;

    case 'delete_incident':
        $incidentController->deleteIncident();
        break;

    case 'create_report':
        $notificationController->createReport();
        break;

    // CSO Directives Routes (CSO to OIC Real-Time Pipeline)
    case 'create_directive':
        $directiveController->createDirective();
        break;

    case 'get_directives':
        $directiveController->getDirectives();
        break;

    case 'update_directive_status':
        $directiveController->updateStatus();
        break;

    // Reports Module Routes (OIC, CSO & University Management)
    case 'get_report_stats':
        $reportController->getReportStats();
        break;

    case 'submit_report':
        $reportController->submitReport();
        break;

    case 'get_reports':
        $reportController->getReports();
        break;

    case 'update_report_status':
        $reportController->updateReportStatus();
        break;

    case 'delete_report':
        $reportController->deleteReport();
        break;

    // Vehicle Pass Module Routes (Student, Staff, University Management)
    case 'request_vehicle_pass':
        $vehiclePassController->requestPass();
        break;

    case 'get_vehicle_passes':
        $vehiclePassController->getPasses();
        break;

    case 'get_vehicle_pass_stats':
        $vehiclePassController->getStats();
        break;

    case 'get_night_vehicle_stats':
        $vehiclePassController->getNightStats();
        break;

    case 'review_vehicle_pass':
        $vehiclePassController->reviewPass();
        break;

    case 'get_vehicle_pass':
        $vehiclePassController->getPass();
        break;

    case 'verify_vehicle_pass':
        $vehiclePassController->verifyVehiclePass();
        break;

    case 'verify_personnel':
    case 'verify_staff_student':
        $userController->verifyPersonnel();
        break;

    // Student Management Routes (University Management Subsystem)
    case 'get_students':
        $studentController->getStudents();
        break;

    case 'get_student_count':
        $studentController->getCount();
        break;

    case 'search_student':
        $studentController->searchStudent();
        break;

    case 'register_student':
    case 'add_student':
        $studentController->addStudent();
        break;

    case 'bulk_import_students':
        $studentController->bulkImport();
        break;

    // Staff Management Routes (University Management Subsystem)
    case 'get_staff':
        $staffController->getStaff();
        break;

    case 'get_staff_count':
        $staffController->getCount();
        break;

    case 'search_staff':
        $staffController->searchStaff();
        break;

    case 'register_staff':
    case 'add_staff':
        $staffController->addStaff();
        break;

    case 'bulk_import_staff':
        $staffController->bulkImport();
        break;

    // Lost & Found Operations (JSO, Student & Staff Real-time DB)
    case 'get_lost_found_feed':
        $lostFoundController->getPublicFeed();
        break;

    case 'get_my_lost_found_reports':
        $lostFoundController->getMyReports();
        break;

    case 'create_lost_found_report':
        $lostFoundController->createReport();
        break;

    case 'withdraw_lost_found_report':
        $lostFoundController->withdrawReport();
        break;

    case 'delete_lost_found_item':
        $lostFoundController->deleteItem();
        break;

    case 'submit_lost_found_claim':
        $lostFoundController->submitClaim();
        break;

    case 'get_lost_found_claims':
        $lostFoundController->getClaims();
        break;

    case 'review_lost_found_claim':
        $lostFoundController->reviewClaim();
        break;

    case 'get_lost_found_stats':
        $lostFoundController->getStats();
        break;

    case 'get_lost_reports_for_jso':
        $lostFoundController->getLostReportsForJso();
        break;

    case 'notify_lost_report_owner':
        $lostFoundController->notifyLostReportOwner();
        break;

    // Admin System Settings & Database Backup/Restore Routes
    case 'get_system_settings':
        $adminSystemController->getSystemSettings();
        break;

    case 'save_system_settings':
        $adminSystemController->saveSystemSettings();
        break;

    case 'reset_system_settings':
        $adminSystemController->resetSystemSettings();
        break;

    case 'list_backups':
        $adminSystemController->listBackups();
        break;

    case 'create_backup':
        $adminSystemController->createBackup();
        break;

    case 'download_backup':
        $adminSystemController->downloadBackup();
        break;

    case 'delete_backup':
        $adminSystemController->deleteBackup();
        break;

    case 'restore_backup':
        $adminSystemController->restoreBackup();
        break;

    default:
        http_response_code(404);
        echo json_encode([
            'status' => 'error',
            'message' => 'API Endpoint action not found.'
        ]);
        break;
}
