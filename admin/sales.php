<?php
/**
 * SIRNET.NET - Historial de Ventas
 */

$pageTitle = 'Ventas';
require_once __DIR__ . '/../config/auth.php';

if (!Auth::canManage()) {
    header('Location: ' . BASE_PATH . '/login.php');
    exit;
}

$db = getDB();
$user = Auth::user();
$isAdmin = Auth::hasRole('admin');

// Filtros
$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo = $_GET['date_to'] ?? date('Y-m-d');

$where = "WHERE u.role = 'user' AND DATE(u.created_at) BETWEEN ? AND ?";
$params = [$dateFrom, $dateTo];

if (!$isAdmin) {
    $where .= " AND u.created_by = ?";
    $params[] = $user['id'];
}

// Obtener ventas
$sales = $db->prepare("
    SELECT u.*, p.name as plan_name, p.credits_cost, p.price,
           creator.email as created_by_email
    FROM users u
    LEFT JOIN plans p ON u.plan_id = p.id
    LEFT JOIN users creator ON u.created_by = creator.id
    {$where}
    ORDER BY u.created_at DESC
");
$sales->execute($params);
$sales = $sales->fetchAll();

// Totales
$totalSales = count($sales);
$totalCredits = array_sum(array_column($sales, 'credits_cost'));
$totalRevenue = array_sum(array_column($sales, 'price'));

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Historial de Ventas</h2>
    </div>
    
    <!-- Filtros -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">Desde</label>
                    <input type="date" name="date_from" class="form-control" value="<?= htmlspecialchars($dateFrom) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Hasta</label>
                    <input type="date" name="date_to" class="form-control" value="<?= htmlspecialchars($dateTo) ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-outline-primary w-100">Filtrar</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Resumen -->
    <div class="row g-4 mb-4">
        <div class="col-md-4">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <small class="text-secondary">Total Ventas</small>
                        <div class="stat-value"><?= number_format($totalSales) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-cart-check"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <small class="text-secondary">Créditos Usados</small>
                        <div class="stat-value"><?= number_format($totalCredits) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-coin"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <small class="text-secondary">Valor Total</small>
                        <div class="stat-value">$<?= number_format($totalRevenue, 0, ',', '.') ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-cash-stack"></i></div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Tabla de ventas -->
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Usuario</th>
                            <th>Plan</th>
                            <th>Créditos</th>
                            <th>Valor</th>
                            <th>Vencimiento</th>
                            <?php if ($isAdmin): ?><th>Vendedor</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sales as $sale): ?>
                        <tr>
                            <td><?= date('d/m/Y H:i', strtotime($sale['created_at'])) ?></td>
                            <td><?= htmlspecialchars($sale['email']) ?></td>
                            <td><span class="badge bg-info"><?= htmlspecialchars($sale['plan_name'] ?? '-') ?></span></td>
                            <td><?= $sale['credits_cost'] ?? 0 ?></td>
                            <td>$<?= number_format($sale['price'] ?? 0, 0, ',', '.') ?></td>
                            <td><?= $sale['expires_at'] ?? '-' ?></td>
                            <?php if ($isAdmin): ?>
                            <td><?= htmlspecialchars($sale['created_by_email'] ?? 'Admin') ?></td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
