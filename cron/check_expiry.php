<?php
/**
 * SIRNET.NET - Cron Job para verificar vencimientos
 * Ejecutar diariamente: 0 8 * * * php /path/to/sirnet/cron/check_expiry.php
 */

require_once __DIR__ . '/../config/database.php';

// Cargar PHPMailer si está disponible
$useMailer = false;
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
    $useMailer = class_exists('PHPMailer\PHPMailer\PHPMailer');
}

$db = getDB();

echo "=== SIRNET.NET - Verificación de Vencimientos ===\n";
echo "Fecha: " . date('Y-m-d H:i:s') . "\n\n";

// 1. Desactivar cuentas vencidas
$expired = $db->query("
    UPDATE users 
    SET is_active = 0 
    WHERE role = 'user' 
    AND expires_at < CURDATE() 
    AND is_active = 1
");
$expiredCount = $expired->rowCount();
echo "Cuentas desactivadas por vencimiento: {$expiredCount}\n";

// 2. Obtener perfiles que vencen en 3 días
$expiringSoon = $db->query("
    SELECT p.id, p.name, p.gmail, p.full_name, u.email as user_email, u.expires_at, pl.name as plan_name
    FROM profiles p
    JOIN users u ON p.user_id = u.id
    LEFT JOIN plans pl ON u.plan_id = pl.id
    WHERE u.expires_at = DATE_ADD(CURDATE(), INTERVAL 3 DAY)
    AND u.is_active = 1
    AND p.is_active = 1
    AND p.gmail IS NOT NULL
    AND p.gmail != ''
");
$expiringSoon = $expiringSoon->fetchAll();

echo "Perfiles por vencer en 3 días: " . count($expiringSoon) . "\n\n";

// 3. Enviar notificaciones
foreach ($expiringSoon as $profile) {
    // Verificar si ya se envió notificación hoy
    $alreadySent = $db->prepare("
        SELECT id FROM notifications 
        WHERE profile_id = ? 
        AND type = 'expiry_warning' 
        AND DATE(sent_at) = CURDATE()
    ");
    $alreadySent->execute([$profile['id']]);
    
    if ($alreadySent->fetch()) {
        echo "- {$profile['gmail']}: Ya notificado hoy\n";
        continue;
    }
    
    $subject = "SIRNET.NET - Tu suscripción vence pronto";
    $message = "
Hola {$profile['full_name']},

Tu suscripción en SIRNET.NET vence el {$profile['expires_at']}.

Detalles:
- Perfil: {$profile['name']}
- Plan: {$profile['plan_name']}
- Fecha de vencimiento: {$profile['expires_at']}

Para renovar tu suscripción, contacta a tu proveedor.

Saludos,
SIRNET.NET
";
    
    $sent = false;
    $status = 'failed';
    
    if ($useMailer) {
        // Usar PHPMailer
        try {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = SMTP_HOST;
            $mail->SMTPAuth = true;
            $mail->Username = SMTP_USER;
            $mail->Password = SMTP_PASS;
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = SMTP_PORT;
            $mail->CharSet = 'UTF-8';
            
            $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
            $mail->addAddress($profile['gmail'], $profile['full_name']);
            $mail->Subject = $subject;
            $mail->Body = $message;
            
            $mail->send();
            $sent = true;
            $status = 'sent';
        } catch (Exception $e) {
            echo "- Error enviando a {$profile['gmail']}: {$e->getMessage()}\n";
        }
    } else {
        // Usar mail() nativo
        $headers = "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM . ">\r\n";
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
        
        $sent = @mail($profile['gmail'], $subject, $message, $headers);
        $status = $sent ? 'sent' : 'failed';
    }
    
    // Registrar notificación
    $db->prepare("INSERT INTO notifications (profile_id, type, message, status) VALUES (?, 'expiry_warning', ?, ?)")
        ->execute([$profile['id'], "Notificación de vencimiento enviada a {$profile['gmail']}", $status]);
    
    echo "- {$profile['gmail']}: " . ($sent ? "Enviado" : "Error") . "\n";
}

echo "\n=== Proceso completado ===\n";
