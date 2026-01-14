<?php
/**
 * SIRNET.NET - Gestión de Perfiles
 */

$pageTitle = 'Perfiles';
require_once __DIR__ . '/../config/auth.php';

if (!Auth::canManage()) {
    header('Location: ' . BASE_PATH . '/login.php');
    exit;
}

$db = getDB();
$currentUser = Auth::user();
$isAdmin = Auth::hasRole('admin');
$message = '';
$error = '';

$userId = (int)($_GET['user_id'] ?? 0);

// Verificar acceso al usuario
$targetUser = $db->prepare("SELECT * FROM users WHERE id = ? AND role = 'user'");
$targetUser->execute([$userId]);
$targetUser = $targetUser->fetch();

if (!$targetUser || (!$isAdmin && $targetUser['created_by'] != $currentUser['id'])) {
    header('Location: ' . BASE_PATH . '/admin/users.php');
    exit;
}

// Crear perfil
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'create') {
        // Verificar límite de 5 perfiles
        $count = $db->prepare("SELECT COUNT(*) FROM profiles WHERE user_id = ?");
        $count->execute([$userId]);
        if ($count->fetchColumn() >= 5) {
            $error = 'Límite de 5 perfiles alcanzado';
        } else {
            $name = trim($_POST['name'] ?? '');
            $password = $_POST['password'] ?? '';
            $fullName = trim($_POST['full_name'] ?? '');
            $cedula = trim($_POST['cedula'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $gmail = trim($_POST['gmail'] ?? '');
            
            if (empty($name) || empty($password) || empty($fullName)) {
                $error = 'Nombre, contraseña y nombre completo son obligatorios';
            } else {
                $token = Auth::generateToken();
                $stmt = $db->prepare("INSERT INTO profiles (user_id, name, password, full_name, cedula, phone, gmail, token) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $userId,
                    $name,
                    Auth::hashPassword($password),
                    $fullName,
                    $cedula,
                    $phone,
                    $gmail,
                    $token
                ]);
                
                Auth::log($currentUser['id'], 'create_profile', "Perfil '{$name}' creado para usuario ID {$userId}");
                $message = 'Perfil creado exitosamente';
            }
        }
    }
    
    if ($_POST['action'] === 'toggle') {
        $profileId = (int)$_POST['profile_id'];
        $db->prepare("UPDATE profiles SET is_active = NOT is_active WHERE id = ? AND user_id = ?")->execute([$profileId, $userId]);
        $message = 'Estado actualizado';
    }
    
    if ($_POST['action'] === 'delete') {
        $profileId = (int)$_POST['profile_id'];
        $db->prepare("DELETE FROM profiles WHERE id = ? AND user_id = ?")->execute([$profileId, $userId]);
        Auth::log($currentUser['id'], 'delete_profile', "Perfil ID {$profileId} eliminado");
        $message = 'Perfil eliminado';
    }
    
    if ($_POST['action'] === 'regenerate_token') {
        $profileId = (int)$_POST['profile_id'];
        $newToken = Auth::generateToken();
        $db->prepare("UPDATE profiles SET token = ? WHERE id = ? AND user_id = ?")->execute([$newToken, $profileId, $userId]);
        $message = 'Token regenerado';
    }
}

// Obtener perfiles
$profiles = $db->prepare("SELECT * FROM profiles WHERE user_id = ? ORDER BY created_at");
$profiles->execute([$userId]);
$profiles = $profiles->fetchAll();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <a href="<?= BASE_PATH ?>/admin/users.php" class="text-secondary text-decoration-none">
                <i class="bi bi-arrow-left me-2"></i>Volver a usuarios
            </a>
            <h2 class="mt-2">Perfiles de <?= htmlspecialchars($targetUser['email']) ?></h2>
        </div>
        <?php if (count($profiles) < 5): ?>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal">
            <i class="bi bi-plus-lg me-2"></i>Nuevo Perfil
        </button>
        <?php endif; ?>
    </div>
    
    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <div class="row g-4">
        <?php foreach ($profiles as $profile): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                        <div>
                            <h5 class="mb-1"><?= htmlspecialchars($profile['name']) ?></h5>
                            <small class="text-secondary"><?= htmlspecialchars($profile['full_name']) ?></small>
                        </div>
                        <span class="badge <?= $profile['is_active'] ? 'badge-active' : 'badge-inactive' ?>">
                            <?= $profile['is_active'] ? 'Activo' : 'Inactivo' ?>
                        </span>
                    </div>
                    
                    <div class="mb-3">
                        <small class="text-secondary d-block"><i class="bi bi-person-vcard me-1"></i> <?= htmlspecialchars($profile['cedula'] ?: 'Sin cédula') ?></small>
                        <small class="text-secondary d-block"><i class="bi bi-telephone me-1"></i> <?= htmlspecialchars($profile['phone'] ?: 'Sin teléfono') ?></small>
                        <small class="text-secondary d-block"><i class="bi bi-envelope me-1"></i> <?= htmlspecialchars($profile['gmail'] ?: 'Sin Gmail') ?></small>
                    </div>
                    
                    <div class="mb-3 p-2 rounded" style="background: rgba(0,102,255,0.1);">
                        <small class="text-secondary d-block mb-1">URL M3U:</small>
                        <code class="text-info small" style="word-break: break-all;"><?= SITE_URL ?>/m3u/<?= $profile['token'] ?></code>
                    </div>
                    
                    <div class="d-flex gap-2">
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="profile_id" value="<?= $profile['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-<?= $profile['is_active'] ? 'warning' : 'success' ?>">
                                <?= $profile['is_active'] ? 'Desactivar' : 'Activar' ?>
                            </button>
                        </form>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="action" value="regenerate_token">
                            <input type="hidden" name="profile_id" value="<?= $profile['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-info" title="Regenerar token">
                                <i class="bi bi-arrow-repeat"></i>
                            </button>
                        </form>
                        <form method="POST" class="d-inline">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="profile_id" value="<?= $profile['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="¿Eliminar este perfil?">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        
        <?php if (empty($profiles)): ?>
        <div class="col-12">
            <div class="card">
                <div class="card-body text-center py-5">
                    <i class="bi bi-people display-4 text-secondary"></i>
                    <p class="text-secondary mt-3">No hay perfiles creados</p>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</main>

<!-- Modal Crear Perfil -->
<div class="modal fade" id="createModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="background: var(--dark-card); border: 1px solid rgba(0,102,255,0.3);">
            <div class="modal-header border-0">
                <h5 class="modal-title">Nuevo Perfil</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="create">
                    <div class="mb-3">
                        <label class="form-label">Nombre del Perfil *</label>
                        <input type="text" name="name" class="form-control" required maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Contraseña del Perfil *</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nombre Completo *</label>
                        <input type="text" name="full_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Cédula</label>
                        <input type="text" name="cedula" class="form-control" maxlength="20">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Teléfono</label>
                        <input type="text" name="phone" class="form-control" maxlength="20">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Gmail (para notificaciones)</label>
                        <input type="email" name="gmail" class="form-control">
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Crear Perfil</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
