<?php
/**
 * SIRNET.NET - Gestión de Usuarios
 */

$pageTitle = 'Usuarios';
require_once __DIR__ . '/../config/auth.php';

if (!Auth::canManage()) {
    header('Location: ' . BASE_PATH . '/login.php');
    exit;
}

$db = getDB();
$user = Auth::user();
$isAdmin = Auth::hasRole('admin');
$message = '';
$error = '';

// Obtener planes
$plans = $db->query("SELECT * FROM plans WHERE is_active = 1")->fetchAll();

// Obtener revendedores (solo para admin)
$resellers = [];
if ($isAdmin) {
    $resellers = $db->query("SELECT id, email, credits FROM users WHERE role = 'reseller' AND is_active = 1 ORDER BY email")->fetchAll();
}

// Crear usuario
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'create') {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $planId = (int)($_POST['plan_id'] ?? 0);
        $duration = (int)($_POST['duration'] ?? 1);
        $assignToReseller = $isAdmin ? (int)($_POST['assign_to_reseller'] ?? 0) : 0;
        
        if (empty($email) || empty($password) || !$planId) {
            $error = 'Todos los campos son obligatorios';
        } else {
            // Verificar email único
            $check = $db->prepare("SELECT id FROM users WHERE email = ?");
            $check->execute([$email]);
            if ($check->fetch()) {
                $error = 'El email ya está registrado';
            } else {
                // Obtener plan y verificar créditos
                $plan = $db->prepare("SELECT * FROM plans WHERE id = ?");
                $plan->execute([$planId]);
                $plan = $plan->fetch();
                
                // Determinar quién es el "creador" y si se descuentan créditos
                $creatorId = $user['id'];
                $chargeCredits = false;
                
                if ($isAdmin && $assignToReseller > 0) {
                    // Admin asigna a un revendedor - verificar créditos del revendedor
                    $reseller = $db->prepare("SELECT * FROM users WHERE id = ? AND role = 'reseller'");
                    $reseller->execute([$assignToReseller]);
                    $reseller = $reseller->fetch();
                    
                    if (!$reseller) {
                        $error = 'Revendedor no válido';
                    } elseif ($reseller['credits'] < $plan['credits_cost']) {
                        $error = "El revendedor no tiene créditos suficientes (tiene {$reseller['credits']}, necesita {$plan['credits_cost']})";
                    } else {
                        $creatorId = $assignToReseller;
                        $chargeCredits = true;
                    }
                } elseif (!$isAdmin) {
                    // Revendedor creando - verificar sus créditos
                    if ($user['credits'] < $plan['credits_cost']) {
                        $error = 'Créditos insuficientes. Necesitas ' . $plan['credits_cost'] . ' créditos';
                    } else {
                        $chargeCredits = true;
                    }
                }
                // Si es admin sin asignar a revendedor, no se cobran créditos
                
                if (empty($error)) {
                    // Calcular fecha de vencimiento
                    $expiresAt = date('Y-m-d', strtotime("+{$duration} months"));
                    
                    // Crear usuario
                    $stmt = $db->prepare("INSERT INTO users (email, password, role, plan_id, expires_at, created_by, is_active) VALUES (?, ?, 'user', ?, ?, ?, 1)");
                    $stmt->execute([
                        $email,
                        Auth::hashPassword($password),
                        $planId,
                        $expiresAt,
                        $creatorId
                    ]);
                    
                    $newUserId = $db->lastInsertId();
                    
                    // Descontar créditos si corresponde
                    if ($chargeCredits) {
                        $db->prepare("UPDATE users SET credits = credits - ? WHERE id = ?")->execute([$plan['credits_cost'], $creatorId]);
                        $db->prepare("INSERT INTO credit_history (user_id, amount, type, description, created_by) VALUES (?, ?, 'subtract', ?, ?)")
                            ->execute([$creatorId, $plan['credits_cost'], "Venta plan {$plan['name']} a {$email}", $user['id']]);
                    }
                    
                    $logMsg = "Usuario creado: {$email}, Plan: {$plan['name']}, Duración: {$duration} meses";
                    if ($isAdmin && $assignToReseller > 0) {
                        $logMsg .= " (asignado a revendedor ID {$assignToReseller})";
                    }
                    Auth::log($user['id'], 'create_user', $logMsg);
                    $message = 'Usuario creado exitosamente';
                }
            }
        }
    }
    
    if ($_POST['action'] === 'toggle') {
        $userId = (int)$_POST['user_id'];
        $stmt = $db->prepare("UPDATE users SET is_active = NOT is_active WHERE id = ? AND (created_by = ? OR ? = 1)");
        $stmt->execute([$userId, $user['id'], $isAdmin ? 1 : 0]);
        Auth::log($user['id'], 'toggle_user', "Estado de usuario ID {$userId} cambiado");
        $message = 'Estado actualizado';
    }
    
    if ($_POST['action'] === 'renew') {
        $userId = (int)$_POST['user_id'];
        $duration = (int)$_POST['duration'];
        
        // Obtener usuario y plan
        $targetUser = $db->prepare("SELECT u.*, p.credits_cost, p.name as plan_name FROM users u JOIN plans p ON u.plan_id = p.id WHERE u.id = ?");
        $targetUser->execute([$userId]);
        $targetUser = $targetUser->fetch();
        
        if ($targetUser) {
            if (!$isAdmin && $user['credits'] < $targetUser['credits_cost']) {
                $error = 'Créditos insuficientes';
            } else {
                // Renovar desde la fecha actual o desde vencimiento si aún está activo
                $baseDate = ($targetUser['expires_at'] && strtotime($targetUser['expires_at']) > time()) 
                    ? $targetUser['expires_at'] 
                    : date('Y-m-d');
                $newExpiry = date('Y-m-d', strtotime("{$baseDate} +{$duration} months"));
                
                $db->prepare("UPDATE users SET expires_at = ?, is_active = 1 WHERE id = ?")->execute([$newExpiry, $userId]);
                
                if (!$isAdmin) {
                    $db->prepare("UPDATE users SET credits = credits - ? WHERE id = ?")->execute([$targetUser['credits_cost'], $user['id']]);
                    $db->prepare("INSERT INTO credit_history (user_id, amount, type, description, created_by) VALUES (?, ?, 'subtract', ?, ?)")
                        ->execute([$user['id'], $targetUser['credits_cost'], "Renovación {$targetUser['email']}", $user['id']]);
                }
                
                Auth::log($user['id'], 'renew_user', "Renovación: {$targetUser['email']}, {$duration} meses");
                $message = 'Usuario renovado hasta ' . $newExpiry;
            }
        }
    }
}

// Filtros
$filter = $_GET['filter'] ?? '';
$search = $_GET['search'] ?? '';

$where = "WHERE u.role = 'user'";
$params = [];

if (!$isAdmin) {
    $where .= " AND u.created_by = ?";
    $params[] = $user['id'];
}

if ($filter === 'expiring') {
    $where .= " AND u.expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY)";
} elseif ($filter === 'expired') {
    $where .= " AND u.expires_at < CURDATE()";
} elseif ($filter === 'active') {
    $where .= " AND u.is_active = 1 AND (u.expires_at IS NULL OR u.expires_at >= CURDATE())";
}

if ($search) {
    $where .= " AND u.email LIKE ?";
    $params[] = "%{$search}%";
}

$users = $db->prepare("
    SELECT u.*, p.name as plan_name, creator.email as created_by_email,
           (SELECT COUNT(*) FROM profiles WHERE user_id = u.id) as profile_count
    FROM users u
    LEFT JOIN plans p ON u.plan_id = p.id
    LEFT JOIN users creator ON u.created_by = creator.id
    {$where}
    ORDER BY u.created_at DESC
");
$users->execute($params);
$users = $users->fetchAll();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Gestión de Usuarios</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal">
            <i class="bi bi-plus-lg me-2"></i>Nuevo Usuario
        </button>
    </div>
    
    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <!-- Filtros -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <input type="text" name="search" class="form-control" placeholder="Buscar por email..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-md-3">
                    <select name="filter" class="form-select">
                        <option value="">Todos</option>
                        <option value="active" <?= $filter === 'active' ? 'selected' : '' ?>>Activos</option>
                        <option value="expiring" <?= $filter === 'expiring' ? 'selected' : '' ?>>Por vencer</option>
                        <option value="expired" <?= $filter === 'expired' ? 'selected' : '' ?>>Vencidos</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-outline-primary w-100">Filtrar</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Tabla de usuarios -->
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Email</th>
                            <th>Plan</th>
                            <th>Perfiles</th>
                            <th>Vencimiento</th>
                            <th>Estado</th>
                            <?php if ($isAdmin): ?><th>Creado por</th><?php endif; ?>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                        <?php
                            $isExpired = $u['expires_at'] && strtotime($u['expires_at']) < time();
                            $isExpiring = $u['expires_at'] && strtotime($u['expires_at']) <= strtotime('+3 days') && !$isExpired;
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($u['email']) ?></td>
                            <td><span class="badge bg-info"><?= htmlspecialchars($u['plan_name'] ?? 'Sin plan') ?></span></td>
                            <td><?= $u['profile_count'] ?>/5</td>
                            <td>
                                <?php if ($isExpired): ?>
                                    <span class="badge badge-inactive"><?= $u['expires_at'] ?> (Vencido)</span>
                                <?php elseif ($isExpiring): ?>
                                    <span class="badge badge-warning"><?= $u['expires_at'] ?></span>
                                <?php else: ?>
                                    <?= $u['expires_at'] ?? 'Sin límite' ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($u['is_active'] && !$isExpired): ?>
                                    <span class="badge badge-active">Activo</span>
                                <?php else: ?>
                                    <span class="badge badge-inactive">Inactivo</span>
                                <?php endif; ?>
                            </td>
                            <?php if ($isAdmin): ?>
                            <td><?= htmlspecialchars($u['created_by_email'] ?? 'Admin') ?></td>
                            <?php endif; ?>
                            <td>
                                <a href="<?= BASE_PATH ?>/admin/user-detail.php?id=<?= $u['id'] ?>" class="btn btn-sm btn-outline-info" title="Ver detalle">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <a href="<?= BASE_PATH ?>/admin/profiles.php?user_id=<?= $u['id'] ?>" class="btn btn-sm btn-outline-primary" title="Ver perfiles">
                                    <i class="bi bi-people"></i>
                                </a>
                                <button class="btn btn-sm btn-outline-warning" onclick="openRenewModal(<?= $u['id'] ?>, '<?= htmlspecialchars($u['email']) ?>')" title="Renovar">
                                    <i class="bi bi-arrow-clockwise"></i>
                                </button>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-<?= $u['is_active'] ? 'danger' : 'success' ?>" title="<?= $u['is_active'] ? 'Desactivar' : 'Activar' ?>">
                                        <i class="bi bi-<?= $u['is_active'] ? 'x-circle' : 'check-circle' ?>"></i>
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

<!-- Modal Crear Usuario -->
<div class="modal fade" id="createModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="background: var(--dark-card); border: 1px solid rgba(0,102,255,0.3);">
            <div class="modal-header border-0">
                <h5 class="modal-title">Nuevo Usuario</h5>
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
                        <label class="form-label">Plan</label>
                        <select name="plan_id" class="form-select" required>
                            <?php foreach ($plans as $p): ?>
                            <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?> - <?= $p['credits_cost'] ?> créditos</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Duración</label>
                        <select name="duration" class="form-select">
                            <option value="1">1 mes</option>
                            <option value="3">3 meses</option>
                            <option value="6">6 meses</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Crear Usuario</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Renovar -->
<div class="modal fade" id="renewModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="background: var(--dark-card); border: 1px solid rgba(0,102,255,0.3);">
            <div class="modal-header border-0">
                <h5 class="modal-title">Renovar Usuario</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="renew">
                    <input type="hidden" name="user_id" id="renewUserId">
                    <p>Renovar: <strong id="renewUserEmail"></strong></p>
                    <div class="mb-3">
                        <label class="form-label">Duración</label>
                        <select name="duration" class="form-select">
                            <option value="1">1 mes</option>
                            <option value="3">3 meses</option>
                            <option value="6">6 meses</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Renovar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openRenewModal(userId, email) {
    document.getElementById('renewUserId').value = userId;
    document.getElementById('renewUserEmail').textContent = email;
    new bootstrap.Modal(document.getElementById('renewModal')).show();
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
