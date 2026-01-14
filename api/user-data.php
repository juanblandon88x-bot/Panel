<?php
/**
 * SIRNET - API de datos de usuario (favoritos, historial, progreso)
 */

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../config/database.php';

$db = getDB();
$action = $_GET['action'] ?? '';
$token = $_GET['token'] ?? $_POST['token'] ?? '';

// Verificar token
if (empty($token)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Token requerido']);
    exit;
}

$stmt = $db->prepare("SELECT id FROM profiles WHERE token = ? AND is_active = 1");
$stmt->execute([$token]);
$profile = $stmt->fetch();

if (!$profile) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Token inválido']);
    exit;
}

$profileId = $profile['id'];

switch ($action) {
    
    // ==================== FAVORITOS ====================
    
    case 'get_favorites':
        $stmt = $db->prepare("
            SELECT content_url, content_name, content_logo, content_type, content_group, created_at
            FROM profile_favorites 
            WHERE profile_id = ?
            ORDER BY created_at DESC
        ");
        $stmt->execute([$profileId]);
        echo json_encode(['success' => true, 'favorites' => $stmt->fetchAll()]);
        break;
    
    case 'add_favorite':
        $input = json_decode(file_get_contents('php://input'), true);
        $url = $input['url'] ?? '';
        $name = $input['name'] ?? '';
        $logo = $input['logo'] ?? null;
        $type = $input['type'] ?? 'live';
        $group = $input['group'] ?? 'General';
        
        if (empty($url) || empty($name)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'URL y nombre requeridos']);
            exit;
        }
        
        $stmt = $db->prepare("
            INSERT INTO profile_favorites (profile_id, content_url, content_name, content_logo, content_type, content_group)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE content_name = VALUES(content_name), content_logo = VALUES(content_logo)
        ");
        $stmt->execute([$profileId, $url, $name, $logo, $type, $group]);
        
        echo json_encode(['success' => true]);
        break;
    
    case 'remove_favorite':
        $input = json_decode(file_get_contents('php://input'), true);
        $url = $input['url'] ?? '';
        
        if (empty($url)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'URL requerida']);
            exit;
        }
        
        $stmt = $db->prepare("DELETE FROM profile_favorites WHERE profile_id = ? AND content_url = ?");
        $stmt->execute([$profileId, $url]);
        
        echo json_encode(['success' => true]);
        break;

    
    // ==================== HISTORIAL ====================
    
    case 'get_history':
        $limit = intval($_GET['limit'] ?? 50);
        $stmt = $db->prepare("
            SELECT content_url, content_name, content_logo, content_type, watched_at
            FROM profile_history 
            WHERE profile_id = ?
            ORDER BY watched_at DESC
            LIMIT ?
        ");
        $stmt->execute([$profileId, $limit]);
        echo json_encode(['success' => true, 'history' => $stmt->fetchAll()]);
        break;
    
    case 'add_history':
        $input = json_decode(file_get_contents('php://input'), true);
        $url = $input['url'] ?? '';
        $name = $input['name'] ?? '';
        $logo = $input['logo'] ?? null;
        $type = $input['type'] ?? 'live';
        
        if (empty($url) || empty($name)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'URL y nombre requeridos']);
            exit;
        }
        
        // Eliminar entrada anterior del mismo contenido para evitar duplicados
        $stmt = $db->prepare("DELETE FROM profile_history WHERE profile_id = ? AND content_url = ?");
        $stmt->execute([$profileId, $url]);
        
        // Insertar nueva entrada
        $stmt = $db->prepare("
            INSERT INTO profile_history (profile_id, content_url, content_name, content_logo, content_type)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$profileId, $url, $name, $logo, $type]);
        
        // Mantener solo los últimos 100 items
        $stmt = $db->prepare("
            DELETE FROM profile_history 
            WHERE profile_id = ? AND id NOT IN (
                SELECT id FROM (
                    SELECT id FROM profile_history WHERE profile_id = ? ORDER BY watched_at DESC LIMIT 100
                ) tmp
            )
        ");
        $stmt->execute([$profileId, $profileId]);
        
        echo json_encode(['success' => true]);
        break;
    
    case 'clear_history':
        $stmt = $db->prepare("DELETE FROM profile_history WHERE profile_id = ?");
        $stmt->execute([$profileId]);
        echo json_encode(['success' => true]);
        break;
    
    // ==================== PROGRESO ====================
    
    case 'get_progress':
        $url = $_GET['url'] ?? '';
        
        if (!empty($url)) {
            // Obtener progreso de un contenido específico
            $stmt = $db->prepare("
                SELECT progress_seconds, duration_seconds, completed
                FROM watch_progress 
                WHERE profile_id = ? AND content_url = ?
            ");
            $stmt->execute([$profileId, $url]);
            $progress = $stmt->fetch();
            echo json_encode(['success' => true, 'progress' => $progress ?: null]);
        } else {
            // Obtener todos los contenidos en progreso (continuar viendo)
            $stmt = $db->prepare("
                SELECT content_url, content_name, content_logo, content_type, progress_seconds, duration_seconds, completed, updated_at
                FROM watch_progress 
                WHERE profile_id = ? AND completed = 0 AND progress_seconds > 30
                ORDER BY updated_at DESC
                LIMIT 20
            ");
            $stmt->execute([$profileId]);
            echo json_encode(['success' => true, 'continue_watching' => $stmt->fetchAll()]);
        }
        break;
    
    case 'save_progress':
        $input = json_decode(file_get_contents('php://input'), true);
        $url = $input['url'] ?? '';
        $name = $input['name'] ?? '';
        $logo = $input['logo'] ?? null;
        $type = $input['type'] ?? 'movie';
        $progress = intval($input['progress'] ?? 0);
        $duration = intval($input['duration'] ?? 0);
        
        if (empty($url)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'URL requerida']);
            exit;
        }
        
        // Marcar como completado si está al 90% o más
        $completed = ($duration > 0 && $progress >= $duration * 0.9) ? 1 : 0;
        
        $stmt = $db->prepare("
            INSERT INTO watch_progress (profile_id, content_url, content_name, content_logo, content_type, progress_seconds, duration_seconds, completed)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
                progress_seconds = VALUES(progress_seconds),
                duration_seconds = VALUES(duration_seconds),
                completed = VALUES(completed),
                updated_at = CURRENT_TIMESTAMP
        ");
        $stmt->execute([$profileId, $url, $name, $logo, $type, $progress, $duration, $completed]);
        
        echo json_encode(['success' => true, 'completed' => $completed]);
        break;
    
    case 'reset_progress':
        $input = json_decode(file_get_contents('php://input'), true);
        $url = $input['url'] ?? '';
        
        if (empty($url)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'URL requerida']);
            exit;
        }
        
        $stmt = $db->prepare("
            UPDATE watch_progress 
            SET progress_seconds = 0, completed = 0 
            WHERE profile_id = ? AND content_url = ?
        ");
        $stmt->execute([$profileId, $url]);
        
        echo json_encode(['success' => true]);
        break;
    
    default:
        http_response_code(400);
        echo json_encode(['error' => 'Acción no válida']);
}
