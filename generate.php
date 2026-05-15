<?php
/**
 * API: Generate auto values for participant code, tag number, match number.
 * Returns JSON. Requires auth.
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_auth();

$pdo = $GLOBALS['pdo'] ?? null;
if (!$pdo) {
    require_once __DIR__ . '/../config/db.php';
}
ensure_event_participation_tables($pdo);
auto_complete_overdue_events($pdo);

$type = $_GET['type'] ?? '';
$participantId = isset($_GET['participant_id']) ? (int) $_GET['participant_id'] : null;
$eventId = isset($_GET['event_id']) ? (int) $_GET['event_id'] : 0;

$value = '';
$ok = false;

switch ($type) {
    case 'participant_code':
        $value = generate_next_participant_code($pdo);
        $ok = true;
        break;
    case 'tag_number':
        $value = generate_next_tag_number($pdo, $participantId ?: null);
        $ok = true;
        break;
    case 'match_number':
        if ($eventId > 0) {
            $value = generate_next_match_number($pdo, $eventId);
            $ok = true;
        }
        break;
    case 'event_match_slots':
        if ($eventId > 0) {
            try {
                $stmt = $pdo->prepare("
                    SELECT ems.match_number, ems.scheduled_time
                    FROM event_match_schedules ems
                    LEFT JOIN matches m
                        ON m.event_id = ems.event_id
                        AND m.match_number = ems.match_number
                    WHERE ems.event_id = ?
                      AND m.id IS NULL
                    ORDER BY ems.match_number
                ");
                $stmt->execute([$eventId]);
                $slots = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                echo json_encode(['slots' => $slots]);
                exit;
            } catch (Throwable $ex) {
                echo json_encode(['slots' => []]);
                exit;
            }
        }
        break;
    case 'event_gamefowl':
        if ($eventId > 0) {
            try {
                $stmt = $pdo->prepare("
                    SELECT g.id, g.tag_number, g.weight_kg
                    FROM gamefowl g
                    INNER JOIN event_participants ep
                        ON ep.participant_id = g.participant_id
                       AND ep.event_id = ?
                       AND ep.status = 'approved'
                    WHERE g.status = 'active'
                    ORDER BY g.tag_number
                ");
                $stmt->execute([$eventId]);
                $gamefowl = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                echo json_encode(['gamefowl' => $gamefowl]);
                exit;
            } catch (Throwable $ex) {
                echo json_encode(['gamefowl' => []]);
                exit;
            }
        }
        break;
}

if (!$ok) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid or missing parameters']);
    exit;
}

echo json_encode(['value' => $value]);
