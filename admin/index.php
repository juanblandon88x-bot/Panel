<?php
/**
 * SIRNET.NET - Dashboard Administrativo
 */

$pageTitle = 'Dashboard';
require_once __DIR__ . '/../config/auth.php';

if (!Auth::canManage()) {
    header('Location: ' . BASE_PATH . '/login.php');
    exit;
}

$db = getDB();
$user = Auth::user();
$isAdmin = Auth::hasRole('admin');

// Estadísticas
if ($isAdmin) {
    // Admin ve todo
    $totalUsers = $db->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
    $totalResellers = $db->query("SELECT COUNT(*) FROM users WHERE role = 'reseller'")->fetchColumn();
    $totalProfiles = $db->query("SELECT COUNT(*) FROM profiles")->fetchColumn();
    $activeProfiles = $db->query("SELECT COUNT(*) FROM profiles p JOIN users u ON p.user_id = u.id WHERE p.is_active = 1 AND u.is_active = 1 AND (u.expires_at IS NULL OR u.expires_at >= CURDATE())")->fetchColumn();
    $creditsUsed = $db->query("SELECT COALESCE(SUM(amount), 0) FROM credit_history WHERE type = 'subtract'")->fetchColumn();
    
    // Usuarios por vencer (próximos 3 días)
    $expiringSoon = $db->query("SELECT COUNT(*) FROM users WHERE role = 'user' AND expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY)")->fetchColumn();
    
    // Ventas por revendedor
    $salesByReseller = $db->query("
        SELECT u.email, COUNT(c.id) as total_users, COALESCE(SUM(ch.amount), 0) as credits_used
        FROM users u
        LEFT JOIN users c ON c.created_by = u.id AND c.role = 'user'
        LEFT JOIN credit_history ch ON ch.user_id = u.id AND ch.type = 'subtract'
        WHERE u.role = 'reseller'
        GROUP BY u.id
        ORDER BY total_users DESC
        LIMIT 5
    ")->fetchAll();
} else {
    // Revendedor ve solo lo suyo
    $totalUsers = $db->prepare("SELECT COUNT(*) FROM users WHERE created_by = ? AND role = 'user'");
    $totalUsers->execute([$user['id']]);
    $totalUsers = $totalUsers->fetchColumn();
    
    $activeProfiles = $db->prepare("SELECT COUNT(*) FROM profiles p JOIN users u ON p.user_id = u.id WHERE u.created_by = ? AND p.is_active = 1 AND u.is_active = 1");
    $activeProfiles->execute([$user['id']]);
    $activeProfiles = $activeProfiles->fetchColumn();
    
    $expiringSoon = $db->prepare("SELECT COUNT(*) FROM users WHERE created_by = ? AND role = 'user' AND expires_at BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY)");
    $expiringSoon->execute([$user['id']]);
    $expiringSoon = $expiringSoon->fetchColumn();
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';

// Obtener anuncios activos
$targetRole = $isAdmin ? 'admin' : 'resellers';
$announcements = $db->query("
    SELECT * FROM announcements 
    WHERE is_active = 1 
    AND (target = 'all' OR target = 'resellers')
    AND (expires_at IS NULL OR expires_at >= CURDATE())
    ORDER BY created_at DESC
    LIMIT 3
")->fetchAll();
?>

<main class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="mb-1">Dashboard</h2>
            <p class="text-secondary mb-0">Bienvenido, <?= htmlspecialchars($user['email']) ?></p>
        </div>
        <?php if (!$isAdmin): ?>
        <div class="stat-card" style="padding: 15px 25px;">
            <div class="d-flex align-items-center">
                <i class="bi bi-coin text-warning me-2" style="font-size: 1.5rem;"></i>
                <div>
                    <small class="text-secondary">Créditos</small>
                    <div class="stat-value" style="font-size: 1.5rem;"><?= number_format($user['credits']) ?></div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Stats Cards -->
    <div class="row g-4 mb-4">
        <?php if ($isAdmin): ?>
        <div class="col-md-6 col-lg-3">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-secondary mb-1">Total Usuarios</p>
                        <div class="stat-value"><?= number_format($totalUsers) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-people"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-secondary mb-1">Revendedores</p>
                        <div class="stat-value"><?= number_format($totalResellers) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-person-badge"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-secondary mb-1">Perfiles Activos</p>
                        <div class="stat-value"><?= number_format($activeProfiles) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-person-check"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-secondary mb-1">Créditos Usados</p>
                        <div class="stat-value"><?= number_format($creditsUsed) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-coin"></i></div>
                </div>
            </div>
        </div>
        <?php else: ?>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-secondary mb-1">Mis Usuarios</p>
                        <div class="stat-value"><?= number_format($totalUsers) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-people"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-secondary mb-1">Perfiles Activos</p>
                        <div class="stat-value"><?= number_format($activeProfiles) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-person-check"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-secondary mb-1">Por Vencer</p>
                        <div class="stat-value text-warning"><?= number_format($expiringSoon) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-exclamation-triangle"></i></div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Por Vencer Alert -->
    <?php if ($expiringSoon > 0): ?>
    <div class="alert alert-warning d-flex align-items-center mb-4" style="background: rgba(255, 145, 0, 0.2); border-color: rgba(255, 145, 0, 0.5); color: #ffab40;">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>
        <strong><?= $expiringSoon ?></strong>&nbsp;usuario(s) vencen en los próximos 3 días
        <a href="<?= BASE_PATH ?>/admin/users.php?filter=expiring" class="ms-auto btn btn-sm btn-outline-warning">Ver usuarios</a>
    </div>
    <?php endif; ?>
    
    <!-- Anuncios -->
    <?php foreach ($announcements as $ann): ?>
    <div class="alert alert-<?= $ann['type'] ?> d-flex align-items-center mb-3" style="background: rgba(<?= $ann['type'] === 'info' ? '0,102,255' : ($ann['type'] === 'success' ? '0,200,83' : ($ann['type'] === 'warning' ? '255,145,0' : '255,23,68')) ?>, 0.2); border-color: rgba(<?= $ann['type'] === 'info' ? '0,102,255' : ($ann['type'] === 'success' ? '0,200,83' : ($ann['type'] === 'warning' ? '255,145,0' : '255,23,68')) ?>, 0.5);">
        <i class="bi bi-megaphone me-2"></i>
        <div>
            <strong><?= htmlspecialchars($ann['title']) ?></strong>
            <p class="mb-0 small"><?= htmlspecialchars($ann['message']) ?></p>
        </div>
    </div>
    <?php endforeach; ?>
    
    <?php if ($isAdmin && !empty($salesByReseller)): ?>
    <!-- Ventas por Revendedor -->
    <div class="card">
        <div class="card-header py-3">
            <i class="bi bi-bar-chart me-2"></i>Ventas por Revendedor
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Revendedor</th>
                            <th>Usuarios Creados</th>
                            <th>Créditos Usados</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($salesByReseller as $reseller): ?>
                        <tr>
                            <td><?= htmlspecialchars($reseller['email']) ?></td>
                            <td><?= number_format($reseller['total_users']) ?></td>
                            <td><?= number_format($reseller['credits_used']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
