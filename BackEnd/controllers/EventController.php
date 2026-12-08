<?php

require_once __DIR__ . '/../models/Event.php';

class EventController
{
    private $eventModel;

    public function __construct($db)
    {
        $this->eventModel = new Event($db);
    }

    /**
     * Get list of events with role and OIC assignment awareness
     */
    public function getEvents()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $status = $_GET['status'] ?? $_POST['status'] ?? 'all';
        $role = strtolower(trim($_GET['role'] ?? ($_SESSION['user']['role'] ?? '')));
        $assignedOic = trim($_GET['assigned_oic'] ?? ($_GET['oic'] ?? ''));

        $rawInput = file_get_contents('php://input');
        if (!empty($rawInput)) {
            $json = json_decode($rawInput, true);
            if (is_array($json)) {
                if (isset($json['status'])) $status = $json['status'];
                if (isset($json['role'])) $role = strtolower(trim($json['role']));
                if (isset($json['assigned_oic'])) $assignedOic = trim($json['assigned_oic']);
            }
        }

        // Automatic OIC detection from session if role is OIC
        if (($role === 'oic' || $role === 'officer in charge') && empty($assignedOic)) {
            if (isset($_SESSION['user'])) {
                $sessUser = $_SESSION['user'];
                $oicName = trim(($sessUser['fname'] ?? '') . ' ' . ($sessUser['lname'] ?? ''));
                $oicSector = trim($sessUser['assigned_sector'] ?? ($sessUser['meta_data']['assigned_sector'] ?? ''));
                if (!empty($oicName)) {
                    $assignedOic = $oicName;
                } elseif (!empty($oicSector)) {
                    $assignedOic = $oicSector;
                }
            }
        }

        $events = $this->eventModel->getAll($status, $role, $assignedOic);

        http_response_code(200);
        echo json_encode([
            'status' => 'success',
            'data' => $events
        ]);
    }

    /**
     * Create a new event (Registered by University Management)
     */
    public function createEvent()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $eventName = trim($input['eventName'] ?? $input['event_name'] ?? '');
        $organizer = trim($input['organizer'] ?? $input['eventOrganizer'] ?? '');
        $eventDate = trim($input['eventDate'] ?? $input['event_date'] ?? '');
        $startTime = trim($input['startTime'] ?? $input['start_time'] ?? '');
        $endTime = trim($input['endTime'] ?? $input['end_time'] ?? '');
        $venue = trim($input['venue'] ?? $input['eventVenue'] ?? '');
        $expectedAttendees = intval($input['expectedAttendees'] ?? $input['expected_attendees'] ?? 0);
        $contactNumber = trim($input['contactNumber'] ?? $input['eventContact'] ?? '');
        $description = trim($input['description'] ?? $input['eventDescription'] ?? '');
        $status = trim($input['status'] ?? 'Registered');

        if (empty($eventName) || empty($organizer) || empty($eventDate) || empty($venue)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Event Name, Organizer, Date, and Venue are required.'
            ]);
            return;
        }

        $eventId = $this->eventModel->create(
            $eventName,
            $organizer,
            $eventDate,
            $startTime,
            $endTime,
            $venue,
            $expectedAttendees,
            $contactNumber,
            $description,
            $status
        );

        if ($eventId) {
            http_response_code(201);
            echo json_encode([
                'status' => 'success',
                'message' => 'Event registered successfully.',
                'event_id' => $eventId
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to register event.'
            ]);
        }
    }

    /**
     * Update an existing event
     */
    public function updateEvent()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $id = intval($input['id'] ?? 0);
        $eventName = trim($input['eventName'] ?? $input['event_name'] ?? '');
        $organizer = trim($input['organizer'] ?? $input['eventOrganizer'] ?? '');
        $eventDate = trim($input['eventDate'] ?? $input['event_date'] ?? '');
        $startTime = trim($input['startTime'] ?? $input['start_time'] ?? '');
        $endTime = trim($input['endTime'] ?? $input['end_time'] ?? '');
        $venue = trim($input['venue'] ?? $input['eventVenue'] ?? '');
        $expectedAttendees = intval($input['expectedAttendees'] ?? $input['expected_attendees'] ?? 0);
        $contactNumber = trim($input['contactNumber'] ?? $input['eventContact'] ?? '');
        $description = trim($input['description'] ?? $input['eventDescription'] ?? '');
        $status = isset($input['status']) ? trim($input['status']) : null;

        if (!$id || empty($eventName) || empty($organizer) || empty($eventDate) || empty($venue)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Event ID, Name, Organizer, Date, and Venue are required.'
            ]);
            return;
        }

        $success = $this->eventModel->update(
            $id,
            $eventName,
            $organizer,
            $eventDate,
            $startTime,
            $endTime,
            $venue,
            $expectedAttendees,
            $contactNumber,
            $description,
            $status
        );

        if ($success) {
            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => 'Event updated successfully.'
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to update event.'
            ]);
        }
    }

    /**
     * CSO Forwards Event to Department OIC
     */
    public function csoForwardEvent()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $id = intval($input['id'] ?? $input['event_id'] ?? 0);
        $assignedOic = trim($input['assigned_oic'] ?? $input['assignedOic'] ?? '');
        $csoRemarks = trim($input['remarks'] ?? $input['cso_remarks'] ?? '');

        if (!$id || empty($assignedOic)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Event ID and Assigned Department OIC are required.'
            ]);
            return;
        }

        $success = $this->eventModel->forwardToOic($id, $assignedOic, $csoRemarks);

        if ($success) {
            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => "Event successfully forwarded to {$assignedOic}."
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to forward event to OIC.'
            ]);
        }
    }

    /**
     * OIC Assigns JSOs to Event (in the same OIC's department only)
     */
    public function oicAssignJsos()
    {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_POST;
        }

        $id = intval($input['id'] ?? $input['event_id'] ?? 0);
        $jsos = $input['assigned_jsos'] ?? $input['jsos'] ?? [];
        if (is_string($jsos)) {
            $decoded = json_decode($jsos, true);
            $jsos = is_array($decoded) ? $decoded : array_map('trim', explode(',', $jsos));
        }

        $instructions = trim($input['instructions'] ?? $input['oic_instructions'] ?? '');
        $oicName = trim($input['oic_name'] ?? '');
        $oicSector = trim($input['oic_sector'] ?? '');

        if (!$id || empty($jsos)) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Event ID and at least one Junior Security Officer (JSO) must be selected.'
            ]);
            return;
        }

        $success = $this->eventModel->assignJsos($id, $jsos, $instructions, $oicName, $oicSector);

        if ($success) {
            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => 'JSOs deployed to event successfully and security tasks generated.'
            ]);
        } else {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to assign JSOs. Please ensure selected officers belong to your department.'
            ]);
        }
    }

    /**
     * Delete an event (University Management only; CSO cannot delete)
     */
    public function deleteEvent()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            $input = $_REQUEST;
        }

        $id = intval($input['id'] ?? 0);
        $role = strtolower(trim($_SESSION['user']['role'] ?? ($input['role'] ?? '')));

        if ($role === 'cso' || $role === 'chief security officer') {
            http_response_code(403);
            echo json_encode([
                'status' => 'error',
                'message' => 'Access Denied: Chief Security Officer (CSO) is not permitted to delete University Management events.'
            ]);
            return;
        }

        if (!$id) {
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => 'Valid Event ID is required.'
            ]);
            return;
        }

        $success = $this->eventModel->delete($id, $role);

        if ($success) {
            http_response_code(200);
            echo json_encode([
                'status' => 'success',
                'message' => 'Event permanently deleted from system.'
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to delete event.'
            ]);
        }
    }
}
