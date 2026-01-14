<?php
/**
 * SIRNET.NET - Detalle de Usuario con Notas
 */

$pageTitle = 'Detalle Usuario';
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

$userId = (int)($_GET['id'] ?? 0);

// Obtener usuario
$targetUser = $db->prepare("
    SELECT u.*, p.name as plan_name, p.price as plan_price, creator.email as created_by_email
    FROM users u
    LEFT JOIN plans p ON u.plan_id = p.id
    LEFT JOIN users creator ON u.created_by = creator.id
    WHERE u.id = ? AND u.role = 'user'
");
$targetUser->execute([$userId]);
$targetUser = $targetUser->fetch();

if (!$targetUser || (!$isAdmin && $targetUser['created_by'] != $currentUser['id'])) {
    header('Location: ' . BASE_PATH . '/admin/users.php');
    exit;
}

// Agregar nota
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add_note') {
        $note = trim($_POST['note'] ?? '');
        if (!empty($note)) {
            $db->prepare("INSERT INTO user_notes (user_id, note, created_by) VALUES (?, ?, ?)")
                ->execute([$userId, $note, $currentUser['id']]);
            Auth::log($currentUser['id'], 'add_note', "Nota agregada a usuario ID {$userId}");
            $message = 'Nota agregada';
        }
    }
    
    if ($_POST['action'] === 'delete_note') {
        $noteId = (int)$_POST['note_id'];
        $db->prepare("DELETE FROM user_notes WHERE id = ? AND user_id = ?")->execute([$noteId, $userId]);
        $message = 'Nota eliminada';
    }
}

// Obtener perfiles
$profiles = $db->prepare("SELECT * FROM profiles WHERE user_id = ?");
$profiles->execute([$userId]);
$profiles = $profiles->fetchAll();

// Obtener notas
$notes = $db->prepare("
    SELECT n.*, u.email as created_by_email 
    FROM user_notes n 
    JOIN users u ON n.created_by = u.id 
    WHERE n.user_id = ? 
    ORDER BY n.created_at DESC
");
$notes->execute([$userId]);
$notes = $notes->fetchAll();

// Historial de actividad
$activity = $db->prepare("
    SELECT * FROM audit_logs 
    WHERE description LIKE ? 
    ORDER BY created_at DESC 
    LIMIT 10
");
$activity->execute(["%{$targetUser['email']}%"]);
$activity = $activity->fetchAll();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <div class="mb-4">
        <a href="<?= BASE_PATH ?>/admin/users.php" class="text-secondary text-decoration-none">
            <i class="bi bi-arrow-left me-2"></i>Volver a usuarios
        </a>
    </div>
    
    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    
    <div class="row g-4">
        <!-- Info del usuario -->
        <div class="col-md-4">
            <div class="card">
                <div class="card-header py-3">
                    <i class="bi bi-person me-2"></i>Información
                </div>
                <div class="card-body">
                    <h5><?= htmlspecialchars($targetUser['email']) ?></h5>
                    
                    <div class="mb-3">
                        <span class="badge <?= $targetUser['is_active'] ? 'badge-active' : 'badge-inactive' ?>">
                            <?= $targetUser['is_active'] ? 'Activo' : 'Inactivo' ?>
                        </span>
                        <?php if ($targetUser['expires_at'] && strtotime($targetUser['expires_at']) < time()): ?>
                        <span class="badge badge-inactive">Vencido</span>
                        <?php endif; ?>
                    </div>
                    
                    <table class="table table-sm">
                        <tr>
                            <td class="text-secondary">Plan:</td>
                            <td><?= htmlspecialchars($targetUser['plan_name'] ?? 'Sin plan') ?></td>
                        </tr>
                        <tr>
                            <td class="text-secondary">Precio:</td>
                            <td>$<?= number_format($targetUser['plan_price'] ?? 0, 0, ',', '.') ?></td>
                        </tr>
                        <tr>
                            <td class="text-secondary">Vencimiento:</td>
                            <td><?= $targetUser['expires_at'] ?? 'Sin límite' ?></td>
                        </tr>
                        <tr>
                            <td class="text-secondary">Creado:</td>
                            <td><?= date('d/m/Y', strtotime($targetUser['created_at'])) ?></td>
                        </tr>
                        <tr>
                            <td class="text-secondary">Creado por:</td>
                            <td><?= htmlspecialchars($targetUser['created_by_email'] ?? 'Admin') ?></td>
                        </tr>
                    </table>
                    
                    <div class="d-grid gap-2 mt-3">
                        <a href="<?= BASE_PATH ?>/admin/profiles.php?user_id=<?= $userId ?>" class="btn btn-outline-primary">
                            <i class="bi bi-people me-2"></i>Ver Perfiles (<?= count($profiles) ?>)
                        </a>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Notas -->
        <div class="col-md-8">
            <div class="card mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <span><i class="bi bi-sticky me-2"></i>Notas Internas</span>
                    <span class="badge bg-secondary"><?= count($notes) ?></span>
                </div>
                <div class="card-body">
                    <form method="POST" class="mb-4">
                        <input type="hidden" name="action" value="add_note">
                        <div class="input-group">
                            <input type="text" name="note" class="form-control" placeholder="Agregar nota..." required>
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        </div>
                    </form>
                    
                    <?php if (!empty($notes)): ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($notes as $note): ?>
                        <div class="list-group-item bg-transparent border-bottom border-secondary d-flex justify-content-between align-items-start">
                            <div>
                                <p class="mb-1"><?= htmlspecialchars($note['note']) ?></p>
                                <small class="text-secondary">
                                    <?= htmlspecialchars($note['created_by_email']) ?> - 
                                    <?= date('d/m/Y H:i', strtotime($note['created_at'])) ?>
                                </small>
                            </div>
                            <form method="POST">
                                <input type="hidden" name="action" value="delete_note">
                                <input type="hidden" name="note_id" value="<?= $note['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    <i class="bi bi-x"></i>
                                </button>
                            </form>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <p class="text-secondary text-center">Sin notas</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Perfiles resumen -->
            <div class="card">
                <div class="card-header py-3">
                    <i class="bi bi-people me-2"></i>Perfiles
                </div>
                <div class="card-body">
                    <?php if (!empty($profiles)): ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Nombre</th>
                                    <th>Cliente</th>
                                    <th>Teléfono</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($profiles as $p): ?>
                                <tr>
                                    <td><?= htmlspecialchars($p['name']) ?></td>
                                    <td><?= htmlspecialchars($p['full_name']) ?></td>
                                    <td><?= htmlspecialchars($p['phone'] ?? '-') ?></td>
                                    <td>
                                        <span class="badge <?= $p['is_active'] ? 'badge-active' : 'badge-inactive' ?>">
                                            <?= $p['is_active'] ? 'Activo' : 'Inactivo' ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <p class="text-secondary text-center">Sin perfiles</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
