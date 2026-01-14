<?php
/**
 * Script temporal para crear/resetear usuario admin
 * ELIMINAR DESPUÉS DE USAR
 */

require_once __DIR__ . '/config/database.php';

$db = getDB();

// Datos del admin
$email = 'admin@sirnet.net';
$password = 'admin123'; // Cambia esto después
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

try {
    // Verificar si existe el usuario
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $existing = $stmt->fetch();
    
    if ($existing) {
        // Actualizar contraseña
        $stmt = $db->prepare("UPDATE users SET password = ?, is_active = 1 WHERE email = ?");
        $stmt->execute([$hashedPassword, $email]);
        echo "<h2>✅ Contraseña actualizada</h2>";
    } else {
        // Crear nuevo admin
        $stmt = $db->prepare("INSERT INTO users (email, password, role, is_active, created_at) VALUES (?, ?, 'admin', 1, NOW())");
        $stmt->execute([$email, $hashedPassword]);
        echo "<h2>✅ Usuario admin creado</h2>";
    }
    
    echo "<p><strong>Email:</strong> $email</p>";
    echo "<p><strong>Contraseña:</strong> $password</p>";
    echo "<p style='color:red;'><strong>⚠️ IMPORTANTE:</strong> Elimina este archivo después de usarlo!</p>";
    echo "<p><a href='login.php'>Ir al Login</a></p>";
    
} catch (PDOException $e) {
    echo "<h2>❌ Error</h2>";
    echo "<p>" . $e->getMessage() . "</p>";
}
?>
