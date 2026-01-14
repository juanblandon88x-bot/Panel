<?php
/**
 * SIRNET.NET - Gestión de Revendedores (Solo Admin)
 */

$pageTitle = 'Revendedores';
require_once __DIR__ . '/../config/auth.php';

if (!Auth::hasRole('admin')) {
    header('Location: ' . BASE_PATH . '/admin/index.php');
    exit;
}

$db = getDB();
$user = Auth::user();
$message = '';
$error = '';

// Crear revendedor
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'create') {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $credits = (int)($_POST['credits'] ?? 0);
        
        if (empty($email) || empty($password)) {
            $error = 'Email y contraseña son obligatorios';
        } else {
            $check = $db->prepare("SELECT id FROM users WHERE email = ?");
            $check->execute([$email]);
            if ($check->fetch()) {
                $error = 'El email ya está registrado';
            } else {
                $stmt = $db->prepare("INSERT INTO users (email, password, role, credits, created_by) VALUES (?, ?, 'reseller', ?, ?)");
                $stmt->execute([$email, Auth::hashPassword($password), $credits, $user['id']]);
                
                if ($credits > 0) {
                    $newId = $db->lastInsertId();
                    $db->prepare("INSERT INTO credit_history (user_id, amount, type, description, created_by) VALUES (?, ?, 'add', 'Créditos iniciales', ?)")
                        ->execute([$newId, $credits, $user['id']]);
                }
                
                Auth::log($user['id'], 'create_reseller', "Revendedor creado: {$email}");
                $message = 'Revendedor creado exitosamente';
            }
        }
    }
    
    if ($_POST['action'] === 'toggle') {
        $resellerId = (int)$_POST['reseller_id'];
        $db->prepare("UPDATE users SET is_active = NOT is_active WHERE id = ? AND role = 'reseller'")->execute([$resellerId]);
        $message = 'Estado actualizado';
    }
}

// Obtener revendedores
$resellers = $db->query("
    SELECT u.*, 
           (SELECT COUNT(*) FROM users WHERE created_by = u.id AND role = 'user') as total_users,
           (SELECT COALESCE(SUM(amount), 0) FROM credit_history WHERE user_id = u.id AND type = 'subtract') as credits_used
    FROM users u 
    WHERE u.role = 'reseller' 
    ORDER BY u.created_at DESC
")->fetchAll();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Gestión de Revendedores</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal">
            <i class="bi bi-plus-lg me-2"></i>Nuevo Revendedor
        </button>
    </div>
    
    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Email</th>
                            <th>Créditos</th>
                            <th>Usuarios Creados</th>
                            <th>Créditos Usados</th>
                            <th>Estado</th>
                            <th>Creado</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($resellers as $r): ?>
                        <tr>
                            <td><?= htmlspecialchars($r['email']) ?></td>
                            <td><span class="badge bg-warning text-dark"><?= number_format($r['credits']) ?></span></td>
                            <td><?= number_format($r['total_users']) ?></td>
                            <td><?= number_format($r['credits_used']) ?></td>
                            <td>
                                <span class="badge <?= $r['is_active'] ? 'badge-active' : 'badge-inactive' ?>">
                                    <?= $r['is_active'] ? 'Activo' : 'Inactivo' ?>
                                </span>
                            </td>
                            <td><?= date('d/m/Y', strtotime($r['created_at'])) ?></td>
                            <td>
                                <a href="<?= BASE_PATH ?>/admin/credits.php?reseller_id=<?= $r['id'] ?>" class="btn btn-sm btn-outline-warning" title="Gestionar créditos">
                                    <i class="bi bi-coin"></i>
                                </a>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="reseller_id" value="<?= $r['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-<?= $r['is_active'] ? 'danger' : 'success' ?>">
                                        <i class="bi bi-<?= $r['is_active'] ? 'x-circle' : 'check-circle' ?>"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<!-- Modal Crear Revendedor -->
<div class="modal fade" id="createModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="background: var(--dark-card); border: 1px solid rgba(0,102,255,0.3);">
            <div class="modal-header border-0">
                <h5 class="modal-title">Nuevo Revendedor</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="create">
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Contraseña</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Créditos Iniciales</label>
                        <input type="number" name="credits" class="form-control" value="0" min="0">
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Crear Revendedor</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
