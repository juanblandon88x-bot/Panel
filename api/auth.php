<?php
/**
 * SIRNET.NET - API de Autenticación para el Panel de Streaming
 */

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../config/database.php';

$db = getDB();
$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    
    // Verificar token de perfil
    case 'verify':
        $token = $_GET['token'] ?? $_POST['token'] ?? '';
        
        if (empty($token) || strlen($token) !== 64) {
            echo json_encode(['valid' => false, 'error' => 'Token inválido']);
            exit;
        }
        
        $stmt = $db->prepare("
            SELECT p.id, p.name, p.token, u.expires_at, u.is_active as user_active, 
                   pl.name as plan_name, pl.max_connections
            FROM profiles p
            JOIN users u ON p.user_id = u.id
            LEFT JOIN plans pl ON u.plan_id = pl.id
            WHERE p.token = ? AND p.is_active = 1
        ");
        $stmt->execute([$token]);
        $profile = $stmt->fetch();
        
        if (!$profile) {
            echo json_encode(['valid' => false, 'error' => 'Perfil no encontrado']);
            exit;
        }
        
        if (!$profile['user_active']) {
            echo json_encode(['valid' => false, 'error' => 'Cuenta desactivada']);
            exit;
        }
        
        if ($profile['expires_at'] && strtotime($profile['expires_at']) < time()) {
            echo json_encode(['valid' => false, 'error' => 'Suscripción vencida', 'expired' => true]);
            exit;
        }
        
        echo json_encode([
            'valid' => true,
            'profile' => [
                'id' => $profile['id'],
                'name' => $profile['name'],
                'plan' => $profile['plan_name'],
                'expires_at' => $profile['expires_at'],
                'max_connections' => $profile['max_connections']
            ]
        ]);
        break;
    
    // Login de perfil con contraseña
    case 'login':
        $input = json_decode(file_get_contents('php://input'), true);
        $profileId = $input['profile_id'] ?? $_POST['profile_id'] ?? 0;
        $password = $input['password'] ?? $_POST['password'] ?? '';
        
        if (empty($profileId) || empty($password)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Datos incompletos']);
            exit;
        }
        
        $stmt = $db->prepare("
            SELECT p.*, u.expires_at, u.is_active as user_active, pl.name as plan_name
            FROM profiles p
            JOIN users u ON p.user_id = u.id
            LEFT JOIN plans pl ON u.plan_id = pl.id
            WHERE p.id = ? AND p.is_active = 1
        ");
        $stmt->execute([$profileId]);
        $profile = $stmt->fetch();
        
        if (!$profile || !password_verify($password, $profile['password'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Contraseña incorrecta']);
            exit;
        }
        
        if (!$profile['user_active']) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Cuenta desactivada']);
            exit;
        }
        
        if ($profile['expires_at'] && strtotime($profile['expires_at']) < time()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Suscripción vencida']);
            exit;
        }
        
        echo json_encode([
            'success' => true,
            'token' => $profile['token'],
            'profile' => [
                'id' => $profile['id'],
                'name' => $profile['name'],
                'plan' => $profile['plan_name'],
                'expires_at' => $profile['expires_at']
            ]
        ]);
        break;
    
    // Obtener perfiles de un usuario por email y contraseña
    case 'profiles':
        $input = json_decode(file_get_contents('php://input'), true);
        $email = $input['email'] ?? $_GET['email'] ?? '';
        $password = $input['password'] ?? $_GET['password'] ?? '';
        
        if (empty($email) || empty($password)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Email y contraseña requeridos']);
            exit;
        }
        
        $stmt = $db->prepare("
            SELECT u.id, u.password, u.expires_at, u.is_active, pl.name as plan_name
            FROM users u
            LEFT JOIN plans pl ON u.plan_id = pl.id
            WHERE u.email = ? AND u.role = 'user'
        ");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if (!$user) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Usuario no encontrado']);
            exit;
        }
        
        if (!password_verify($password, $user['password'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Contraseña incorrecta']);
            exit;
        }
        
        if (!$user['is_active']) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Cuenta desactivada']);
            exit;
        }
        
        $profiles = $db->prepare("SELECT id, name FROM profiles WHERE user_id = ? AND is_active = 1");
        $profiles->execute([$user['id']]);
        
        echo json_encode([
            'success' => true,
            'plan' => $user['plan_name'],
            'expires_at' => $user['expires_at'],
            'profiles' => $profiles->fetchAll()
        ]);
        break;
    
    default:
        http_response_code(400);
        echo json_encode(['error' => 'Acción no válida']);
}
