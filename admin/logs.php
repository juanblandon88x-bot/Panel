<?php
/**
 * SIRNET.NET - Logs de Auditoría (Solo Admin)
 */

$pageTitle = 'Auditoría';
require_once __DIR__ . '/../config/auth.php';

if (!Auth::hasRole('admin')) {
    header('Location: ' . BASE_PATH . '/admin/index.php');
    exit;
}

$db = getDB();

// Filtros
$actionFilter = $_GET['action_filter'] ?? '';
$userFilter = $_GET['user_filter'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

$where = "WHERE 1=1";
$params = [];

if ($actionFilter) {
    $where .= " AND al.action LIKE ?";
    $params[] = "%{$actionFilter}%";
}

if ($userFilter) {
    $where .= " AND u.email LIKE ?";
    $params[] = "%{$userFilter}%";
}

if ($dateFrom) {
    $where .= " AND DATE(al.created_at) >= ?";
    $params[] = $dateFrom;
}

if ($dateTo) {
    $where .= " AND DATE(al.created_at) <= ?";
    $params[] = $dateTo;
}

// Paginación
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

$totalStmt = $db->prepare("SELECT COUNT(*) FROM audit_logs al LEFT JOIN users u ON al.user_id = u.id {$where}");
$totalStmt->execute($params);
$total = $totalStmt->fetchColumn();
$totalPages = ceil($total / $perPage);

$logs = $db->prepare("
    SELECT al.*, u.email as user_email, u.role as user_role
    FROM audit_logs al
    LEFT JOIN users u ON al.user_id = u.id
    {$where}
    ORDER BY al.created_at DESC
    LIMIT {$perPage} OFFSET {$offset}
");
$logs->execute($params);
$logs = $logs->fetchAll();

// Acciones únicas para filtro
$actions = $db->query("SELECT DISTINCT action FROM audit_logs ORDER BY action")->fetchAll(PDO::FETCH_COLUMN);

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Logs de Auditoría</h2>
        <span class="badge bg-info"><?= number_format($total) ?> registros</span>
    </div>
    
    <!-- Filtros -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <select name="action_filter" class="form-select">
                        <option value="">Todas las acciones</option>
                        <?php foreach ($actions as $a): ?>
                        <option value="<?= htmlspecialchars($a) ?>" <?= $actionFilter === $a ? 'selected' : '' ?>>
                            <?= htmlspecialchars($a) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <input type="text" name="user_filter" class="form-control" placeholder="Buscar usuario..." value="<?= htmlspecialchars($userFilter) ?>">
                </div>
                <div class="col-md-2">
                    <input type="date" name="date_from" class="form-control" value="<?= htmlspecialchars($dateFrom) ?>">
                </div>
                <div class="col-md-2">
                    <input type="date" name="date_to" class="form-control" value="<?= htmlspecialchars($dateTo) ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-outline-primary w-100">Filtrar</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Tabla de logs -->
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Fecha/Hora</th>
                            <th>Usuario</th>
                            <th>Rol</th>
                            <th>Acción</th>
                            <th>Descripción</th>
                            <th>IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                        <tr>
                            <td><?= date('d/m/Y H:i:s', strtotime($log['created_at'])) ?></td>
                            <td><?= htmlspecialchars($log['user_email'] ?? 'Sistema') ?></td>
                            <td>
                                <?php if ($log['user_role']): ?>
                                <span class="badge bg-<?= $log['user_role'] === 'admin' ? 'danger' : ($log['user_role'] === 'reseller' ? 'warning' : 'info') ?>">
                                    <?= ucfirst($log['user_role']) ?>
                                </span>
                                <?php endif; ?>
                            </td>
                            <td><code><?= htmlspecialchars($log['action']) ?></code></td>
                            <td><?= htmlspecialchars($log['description'] ?? '-') ?></td>
                            <td><small class="text-secondary"><?= htmlspecialchars($log['ip_address'] ?? '-') ?></small></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Paginación -->
            <?php if ($totalPages > 1): ?>
            <nav class="mt-4">
                <ul class="pagination justify-content-center">
                    <?php 
                    $queryParams = http_build_query(array_filter([
                        'action_filter' => $actionFilter,
                        'user_filter' => $userFilter,
                        'date_from' => $dateFrom,
                        'date_to' => $dateTo
                    ]));
                    ?>
                    <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                        <a class="page-link" href="?page=<?= $i ?>&<?= $queryParams ?>"><?= $i ?></a>
                    </li>
                    <?php endfor; ?>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
