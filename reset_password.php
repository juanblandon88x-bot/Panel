<?php
/**
 * Script temporal para resetear contraseña
 * ELIMINAR DESPUÉS DE USAR
 */

require_once __DIR__ . '/config/database.php';

$email = 'admin@sirnet.net'; // Cambia esto por tu email
$newPassword = '123456';     // Cambia esto por tu nueva contraseña

try {
    $db = getDB();
    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
    
    $stmt = $db->prepare("UPDATE users SET password = ? WHERE email = ?");
    $result = $stmt->execute([$hashedPassword, $email]);
    
    if ($stmt->rowCount() > 0) {
        echo "✅ Contraseña actualizada correctamente para: $email<br>";
        echo "Nueva contraseña: $newPassword<br>";
        echo "<br><strong>⚠️ IMPORTANTE: Elimina este archivo después de usarlo!</strong>";
    } else {
        echo "❌ No se encontró usuario con email: $email<br>";
        
        // Mostrar usuarios existentes
        $users = $db->query("SELECT id, email, role FROM users")->fetchAll();
        echo "<br>Usuarios en la base de datos:<br>";
        foreach ($users as $u) {
            echo "- {$u['email']} ({$u['role']})<br>";
        }
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
