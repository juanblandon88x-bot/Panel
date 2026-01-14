<?php
/**
 * SIRNET.NET - Reportes y Estadísticas
 */

$pageTitle = 'Reportes';
require_once __DIR__ . '/../config/auth.php';

if (!Auth::canManage()) {
    header('Location: ' . BASE_PATH . '/login.php');
    exit;
}

$db = getDB();
$user = Auth::user();
$isAdmin = Auth::hasRole('admin');

// Rango de fechas
$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo = $_GET['date_to'] ?? date('Y-m-d');

// Filtro de revendedor (solo admin)
$resellerId = $isAdmin ? (int)($_GET['reseller_id'] ?? 0) : $user['id'];

$whereCreator = "";
$params = [$dateFrom, $dateTo];

if (!$isAdmin) {
    $whereCreator = "AND u.created_by = ?";
    $params[] = $user['id'];
} elseif ($resellerId > 0) {
    $whereCreator = "AND u.created_by = ?";
    $params[] = $resellerId;
}

// Estadísticas generales
$stats = [];

// Usuarios creados en el período
$stmt = $db->prepare("SELECT COUNT(*) FROM users u WHERE u.role = 'user' AND DATE(u.created_at) BETWEEN ? AND ? {$whereCreator}");
$stmt->execute($params);
$stats['new_users'] = $stmt->fetchColumn();

// Ingresos por plan
$stmt = $db->prepare("
    SELECT p.name, COUNT(*) as cantidad, SUM(p.price) as total, SUM(p.credits_cost) as creditos
    FROM users u
    JOIN plans p ON u.plan_id = p.id
    WHERE u.role = 'user' AND DATE(u.created_at) BETWEEN ? AND ? {$whereCreator}
    GROUP BY p.id
    ORDER BY cantidad DESC
");
$stmt->execute($params);
$salesByPlan = $stmt->fetchAll();

// Ventas por día
$stmt = $db->prepare("
    SELECT DATE(u.created_at) as fecha, COUNT(*) as cantidad
    FROM users u
    WHERE u.role = 'user' AND DATE(u.created_at) BETWEEN ? AND ? {$whereCreator}
    GROUP BY DATE(u.created_at)
    ORDER BY fecha
");
$stmt->execute($params);
$salesByDay = $stmt->fetchAll();

// Usuarios activos vs inactivos
$stmt = $db->prepare("
    SELECT 
        SUM(CASE WHEN u.is_active = 1 AND (u.expires_at IS NULL OR u.expires_at >= CURDATE()) THEN 1 ELSE 0 END) as activos,
        SUM(CASE WHEN u.is_active = 0 OR u.expires_at < CURDATE() THEN 1 ELSE 0 END) as inactivos
    FROM users u
    WHERE u.role = 'user' {$whereCreator}
");
$stmt->execute($isAdmin && $resellerId == 0 ? [] : ($isAdmin ? [$resellerId] : [$user['id']]));
$userStatus = $stmt->fetch();

// Revendedores (solo admin)
$resellers = [];
if ($isAdmin) {
    $resellers = $db->query("SELECT id, email FROM users WHERE role = 'reseller' ORDER BY email")->fetchAll();
}

// Exportar Excel con formato profesional (HTML que Excel interpreta)
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $totalIngresos = array_sum(array_column($salesByPlan, 'total'));
    
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="Reporte_SIRNET_' . date('Y-m-d') . '.xls"');
    
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8">
    <style>
        body { font-family: Calibri, Arial, sans-serif; }
        .header { background: linear-gradient(135deg, #0063e5, #0080ff); background-color: #0063e5; color: white; font-size: 24px; font-weight: bold; padding: 15px; text-align: center; }
        .subheader { background-color: #1a1f2e; color: white; padding: 10px; text-align: center; font-size: 14px; }
        .section-title { background-color: #0063e5; color: white; font-weight: bold; padding: 10px; font-size: 14px; margin-top: 20px; }
        .stat-box { background-color: #f8f9fa; border: 2px solid #0063e5; padding: 15px; text-align: center; }
        .stat-value { font-size: 28px; font-weight: bold; color: #0063e5; }
        .stat-label { font-size: 12px; color: #666; }
        .table-header { background-color: #0063e5; color: white; font-weight: bold; padding: 10px; text-align: center; }
        .table-row { background-color: #ffffff; border-bottom: 1px solid #e0e0e0; }
        .table-row-alt { background-color: #f8f9fa; border-bottom: 1px solid #e0e0e0; }
        .table-total { background-color: #1a1f2e; color: white; font-weight: bold; }
        .success { color: #28a745; font-weight: bold; }
        .danger { color: #dc3545; font-weight: bold; }
        .money { color: #0063e5; font-weight: bold; }
        td, th { padding: 8px 12px; }
        .center { text-align: center; }
        .right { text-align: right; }
    </style>
    </head><body>';
    
    // Header
    echo '<table width="100%" cellpadding="0" cellspacing="0">';
    echo '<tr><td colspan="4" class="header">📊 REPORTE DE VENTAS - SIRNET.NET</td></tr>';
    echo '<tr><td colspan="4" class="subheader">Período: ' . date('d/m/Y', strtotime($dateFrom)) . ' al ' . date('d/m/Y', strtotime($dateTo)) . ' | Generado: ' . date('d/m/Y H:i:s') . '</td></tr>';
    echo '</table><br>';
    
    // Stats Cards
    echo '<table width="100%" cellpadding="5" cellspacing="10">';
    echo '<tr>';
    echo '<td width="25%" class="stat-box"><div class="stat-value">' . number_format($stats['new_users']) . '</div><div class="stat-label">📈 NUEVAS VENTAS</div></td>';
    echo '<td width="25%" class="stat-box"><div class="stat-value success">' . number_format($userStatus['activos'] ?? 0) . '</div><div class="stat-label">✅ USUARIOS ACTIVOS</div></td>';
    echo '<td width="25%" class="stat-box"><div class="stat-value danger">' . number_format($userStatus['inactivos'] ?? 0) . '</div><div class="stat-label">❌ USUARIOS INACTIVOS</div></td>';
    echo '<td width="25%" class="stat-box"><div class="stat-value money">$' . number_format($totalIngresos, 0, ',', '.') . '</div><div class="stat-label">💰 INGRESOS TOTALES</div></td>';
    echo '</tr></table><br>';
    
    // Ventas por Plan
    echo '<table width="100%" cellpadding="0" cellspacing="0" border="1" style="border-collapse: collapse;">';
    echo '<tr><td colspan="4" class="section-title">📋 VENTAS POR PLAN</td></tr>';
    echo '<tr class="table-header"><th>Plan</th><th class="center">Cantidad</th><th class="center">Créditos</th><th class="right">Total COP</th></tr>';
    
    $totalCantidad = 0; $totalCreditos = 0; $totalPlan = 0; $i = 0;
    foreach ($salesByPlan as $row) {
        $class = $i % 2 == 0 ? 'table-row' : 'table-row-alt';
        echo '<tr class="' . $class . '">';
        echo '<td>' . htmlspecialchars($row['name']) . '</td>';
        echo '<td class="center">' . number_format($row['cantidad']) . '</td>';
        echo '<td class="center">' . number_format($row['creditos']) . '</td>';
        echo '<td class="right money">$' . number_format($row['total'], 0, ',', '.') . '</td>';
        echo '</tr>';
        $totalCantidad += $row['cantidad'];
        $totalCreditos += $row['creditos'];
        $totalPlan += $row['total'];
        $i++;
    }
    echo '<tr class="table-total"><td><strong>TOTAL</strong></td><td class="center"><strong>' . number_format($totalCantidad) . '</strong></td><td class="center"><strong>' . number_format($totalCreditos) . '</strong></td><td class="right"><strong>$' . number_format($totalPlan, 0, ',', '.') . '</strong></td></tr>';
    echo '</table><br>';
    
    // Ventas por Día
    echo '<table width="60%" cellpadding="0" cellspacing="0" border="1" style="border-collapse: collapse;">';
    echo '<tr><td colspan="3" class="section-title">📅 VENTAS POR DÍA</td></tr>';
    echo '<tr class="table-header"><th>Fecha</th><th class="center">Ventas</th><th width="40%">Gráfico</th></tr>';
    
    $maxSales = !empty($salesByDay) ? max(array_column($salesByDay, 'cantidad')) : 1;
    $i = 0;
    foreach ($salesByDay as $row) {
        $class = $i % 2 == 0 ? 'table-row' : 'table-row-alt';
        $percent = ($row['cantidad'] / $maxSales) * 100;
        $barWidth = max(5, $percent);
        echo '<tr class="' . $class . '">';
        echo '<td>' . date('d/m/Y', strtotime($row['fecha'])) . '</td>';
        echo '<td class="center"><strong>' . $row['cantidad'] . '</strong></td>';
        echo '<td><div style="background-color: #0063e5; height: 20px; width: ' . $barWidth . '%;"></div></td>';
        echo '</tr>';
        $i++;
    }
    echo '</table><br>';
    
    // Footer
    echo '<table width="100%"><tr><td style="text-align: center; color: #666; font-size: 11px; padding: 20px;">
    ─────────────────────────────────────────<br>
    Reporte generado automáticamente por SIRNET.NET<br>
    © ' . date('Y') . ' Todos los derechos reservados
    </td></tr></table>';
    
    echo '</body></html>';
    exit;
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Reportes y Estadísticas</h2>
        <a href="?<?= http_build_query($_GET) ?>&export=csv" class="btn btn-outline-success">
            <i class="bi bi-file-earmark-excel me-2"></i>Exportar Excel
        </a>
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
                <?php if ($isAdmin): ?>
                <div class="col-md-3">
                    <label class="form-label">Revendedor</label>
                    <select name="reseller_id" class="form-select">
                        <option value="0">Todos</option>
                        <?php foreach ($resellers as $r): ?>
                        <option value="<?= $r['id'] ?>" <?= $resellerId == $r['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($r['email']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Filtrar</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Resumen -->
    <div class="row g-4 mb-4">
        <div class="col-md-3">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <small class="text-secondary">Nuevos Usuarios</small>
                        <div class="stat-value"><?= number_format($stats['new_users']) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-person-plus"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <small class="text-secondary">Usuarios Activos</small>
                        <div class="stat-value text-success"><?= number_format($userStatus['activos'] ?? 0) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-check-circle"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <small class="text-secondary">Usuarios Inactivos</small>
                        <div class="stat-value text-danger"><?= number_format($userStatus['inactivos'] ?? 0) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-x-circle"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <small class="text-secondary">Total Ingresos</small>
                        <div class="stat-value">$<?= number_format(array_sum(array_column($salesByPlan, 'total')), 0, ',', '.') ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-cash-stack"></i></div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="row g-4">
        <!-- Ventas por Plan -->
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header py-3">
                    <i class="bi bi-pie-chart me-2"></i>Ventas por Plan
                </div>
                <div class="card-body">
                    <?php if (!empty($salesByPlan)): ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Plan</th>
                                    <th>Cantidad</th>
                                    <th>Créditos</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($salesByPlan as $row): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['name']) ?></td>
                                    <td><?= number_format($row['cantidad']) ?></td>
                                    <td><?= number_format($row['creditos']) ?></td>
                                    <td>$<?= number_format($row['total'], 0, ',', '.') ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <p class="text-secondary text-center py-4">Sin datos en este período</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Ventas por Día -->
        <div class="col-md-6">
            <div class="card h-100">
                <div class="card-header py-3">
                    <i class="bi bi-graph-up me-2"></i>Ventas por Día
                </div>
                <div class="card-body">
                    <?php if (!empty($salesByDay)): ?>
                    <div class="table-responsive" style="max-height: 300px; overflow-y: auto;">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Ventas</th>
                                    <th>Gráfico</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $maxSales = max(array_column($salesByDay, 'cantidad'));
                                foreach ($salesByDay as $row): 
                                    $percent = $maxSales > 0 ? ($row['cantidad'] / $maxSales) * 100 : 0;
                                ?>
                                <tr>
                                    <td><?= date('d/m', strtotime($row['fecha'])) ?></td>
                                    <td><?= $row['cantidad'] ?></td>
                                    <td style="width: 50%;">
                                        <div class="progress" style="height: 20px;">
                                            <div class="progress-bar" style="width: <?= $percent ?>%"></div>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <p class="text-secondary text-center py-4">Sin datos en este período</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
