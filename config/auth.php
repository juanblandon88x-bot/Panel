<?php
/**
 * SIRNET.NET - Sistema de Autenticación
 */

session_start();
require_once __DIR__ . '/database.php';

class Auth {
    
    /**
     * Login de usuario principal
     */
    public static function login($email, $password) {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ? AND is_active = 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role'] = $user['role'];
            
            self::log($user['id'], 'login', 'Inicio de sesión exitoso');
            return $user;
        }
        return false;
    }
    
    /**
     * Login de perfil
     */
    public static function loginProfile($profileId, $password) {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT p.*, u.expires_at, u.is_active as user_active, u.plan_id 
            FROM profiles p 
            JOIN users u ON p.user_id = u.id 
            WHERE p.id = ? AND p.is_active = 1
        ");
        $stmt->execute([$profileId]);
        $profile = $stmt->fetch();
        
        if ($profile && password_verify($password, $profile['password'])) {
            // Verificar que la cuenta no esté vencida
            if ($profile['expires_at'] && strtotime($profile['expires_at']) < time()) {
                return ['error' => 'La cuenta ha expirado'];
            }
            if (!$profile['user_active']) {
                return ['error' => 'La cuenta está desactivada'];
            }
            
            $_SESSION['profile_id'] = $profile['id'];
            $_SESSION['profile_name'] = $profile['name'];
            $_SESSION['profile_token'] = $profile['token'];
            
            return $profile;
        }
        return false;
    }
    
    /**
     * Cerrar sesión
     */
    public static function logout() {
        session_destroy();
        header('Location: ' . BASE_PATH . '/login.php');
        exit;
    }
    
    /**
     * Verificar si está autenticado
     */
    public static function check() {
        return isset($_SESSION['user_id']);
    }
    
    /**
     * Verificar rol
     */
    public static function hasRole($role) {
        return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
    }
    
    /**
     * Verificar si es admin o revendedor
     */
    public static function canManage() {
        return self::hasRole('admin') || self::hasRole('reseller');
    }
    
    /**
     * Obtener usuario actual
     */
    public static function user() {
        if (!self::check()) return null;
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch();
    }
    
    /**
     * Registrar log de auditoría
     */
    public static function log($userId, $action, $description = '') {
        $db = getDB();
        $stmt = $db->prepare("INSERT INTO audit_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)");
        $stmt->execute([$userId, $action, $description, $_SERVER['REMOTE_ADDR'] ?? 'CLI']);
    }
    
    /**
     * Generar token único para perfil
     */
    public static function generateToken() {
        return bin2hex(random_bytes(32));
    }
    
    /**
     * Hash de contraseña
     */
    public static function hashPassword($password) {
        return password_hash($password, PASSWORD_DEFAULT);
    }
}
