<?php
/**
 * SIRNET.NET - Mi Cuenta (Admin/Revendedor)
 */

$pageTitle = 'Mi Cuenta';
require_once __DIR__ . '/../config/auth.php';

if (!Auth::canManage()) {
    header('Location: ' . BASE_PATH . '/login.php');
    exit;
}

$db = getDB();
$user = Auth::user();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_email') {
        $newEmail = trim($_POST['new_email'] ?? '');
        $password = $_POST['current_password'] ?? '';
        
        if (empty($newEmail) || empty($password)) {
            $error = 'Todos los campos son obligatorios';
        } elseif (!password_verify($password, $user['password'])) {
            $error = 'Contraseña actual incorrecta';
        } else {
            // Verificar email único
            $check = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $check->execute([$newEmail, $user['id']]);
            if ($check->fetch()) {
                $error = 'El email ya está en uso';
            } else {
                $db->prepare("UPDATE users SET email = ? WHERE id = ?")->execute([$newEmail, $user['id']]);
                $_SESSION['user_email'] = $newEmail;
                Auth::log($user['id'], 'update_email', "Email cambiado a {$newEmail}");
                $message = 'Email actualizado exitosamente';
                $user['email'] = $newEmail;
            }
        }
    }
    
    if ($action === 'update_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        
        if (empty($currentPassword) || empty($newPassword)) {
            $error = 'Todos los campos son obligatorios';
        } elseif (!password_verify($currentPassword, $user['password'])) {
            $error = 'Contraseña actual incorrecta';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'Las contraseñas no coinciden';
        } elseif (strlen($newPassword) < 6) {
            $error = 'La contraseña debe tener al menos 6 caracteres';
        } else {
            $db->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([Auth::hashPassword($newPassword), $user['id']]);
            Auth::log($user['id'], 'update_password', 'Contraseña actualizada');
            $message = 'Contraseña actualizada exitosamente';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <h2 class="mb-4">Mi Cuenta</h2>
    
    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <div class="row g-4">
        <!-- Información actual -->
        <div class="col-md-4">
            <div class="card h-100">
                <div class="card-header py-3">
                    <i class="bi bi-person-circle me-2"></i>Información
                </div>
                <div class="card-body">
                    <p><strong>Email:</strong><br><?= htmlspecialchars($user['email']) ?></p>
                    <p><strong>Rol:</strong><br>
                        <span class="badge bg-<?= $user['role'] === 'admin' ? 'danger' : 'warning' ?>">
                            <?= ucfirst($user['role']) ?>
                        </span>
                    </p>
                    <?php if ($user['role'] === 'reseller'): ?>
                    <p><strong>Créditos:</strong><br>
                        <span class="h4 text-info"><?= number_format($user['credits']) ?></span>
                    </p>
                    <?php endif; ?>
                    <p><strong>Miembro desde:</strong><br><?= date('d/m/Y', strtotime($user['created_at'])) ?></p>
                </div>
            </div>
        </div>
        
        <!-- Cambiar email -->
        <div class="col-md-4">
            <div class="card h-100">
                <div class="card-header py-3">
                    <i class="bi bi-envelope me-2"></i>Cambiar Email
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="update_email">
                        <div class="mb-3">
                            <label class="form-label">Nuevo Email</label>
                            <input type="email" name="new_email" class="form-control" required value="<?= htmlspecialchars($user['email']) ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Contraseña Actual</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Actualizar Email</button>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- Cambiar contraseña -->
        <div class="col-md-4">
            <div class="card h-100">
                <div class="card-header py-3">
                    <i class="bi bi-key me-2"></i>Cambiar Contraseña
                </div>
                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="action" value="update_password">
                        <div class="mb-3">
                            <label class="form-label">Contraseña Actual</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Nueva Contraseña</label>
                            <input type="password" name="new_password" class="form-control" required minlength="6">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Confirmar Contraseña</label>
                            <input type="password" name="confirm_password" class="form-control" required>
                        </div>
                        <button type="submit" class="btn btn-primary">Cambiar Contraseña</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
