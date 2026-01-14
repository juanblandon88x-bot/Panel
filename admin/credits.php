<?php
/**
 * SIRNET.NET - Gestión de Créditos (Solo Admin)
 */

$pageTitle = 'Créditos';
require_once __DIR__ . '/../config/auth.php';

if (!Auth::hasRole('admin')) {
    header('Location: ' . BASE_PATH . '/admin/index.php');
    exit;
}

$db = getDB();
$user = Auth::user();
$message = '';
$error = '';

$resellerId = (int)($_GET['reseller_id'] ?? 0);

// Agregar créditos
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add_credits') {
        $targetId = (int)$_POST['reseller_id'];
        $amount = (int)$_POST['amount'];
        $description = trim($_POST['description'] ?? 'Recarga de créditos');
        
        if ($amount <= 0) {
            $error = 'La cantidad debe ser mayor a 0';
        } else {
            $db->prepare("UPDATE users SET credits = credits + ? WHERE id = ? AND role = 'reseller'")->execute([$amount, $targetId]);
            $db->prepare("INSERT INTO credit_history (user_id, amount, type, description, created_by) VALUES (?, ?, 'add', ?, ?)")
                ->execute([$targetId, $amount, $description, $user['id']]);
            
            Auth::log($user['id'], 'add_credits', "Agregados {$amount} créditos a revendedor ID {$targetId}");
            $message = "Se agregaron {$amount} créditos exitosamente";
        }
    }
}

// Obtener revendedores
$resellers = $db->query("SELECT id, email, credits FROM users WHERE role = 'reseller' ORDER BY email")->fetchAll();

// Historial de créditos
$historyQuery = "SELECT ch.*, u.email as user_email, c.email as created_by_email 
                 FROM credit_history ch 
                 JOIN users u ON ch.user_id = u.id 
                 LEFT JOIN users c ON ch.created_by = c.id";
$params = [];

if ($resellerId) {
    $historyQuery .= " WHERE ch.user_id = ?";
    $params[] = $resellerId;
}

$historyQuery .= " ORDER BY ch.created_at DESC LIMIT 100";
$history = $db->prepare($historyQuery);
$history->execute($params);
$history = $history->fetchAll();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Gestión de Créditos</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCreditsModal">
            <i class="bi bi-plus-lg me-2"></i>Agregar Créditos
        </button>
    </div>
    
    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <!-- Resumen de créditos por revendedor -->
    <div class="row g-4 mb-4">
        <?php foreach ($resellers as $r): ?>
        <div class="col-md-4 col-lg-3">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <small class="text-secondary d-block"><?= htmlspecialchars($r['email']) ?></small>
                        <div class="stat-value" style="font-size: 1.5rem;"><?= number_format($r['credits']) ?></div>
                    </div>
                    <a href="?reseller_id=<?= $r['id'] ?>" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-eye"></i>
                    </a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    
    <!-- Historial -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span><i class="bi bi-clock-history me-2"></i>Historial de Créditos</span>
            <?php if ($resellerId): ?>
            <a href="<?= BASE_PATH ?>/admin/credits.php" class="btn btn-sm btn-outline-secondary">Ver todos</a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Revendedor</th>
                            <th>Tipo</th>
                            <th>Cantidad</th>
                            <th>Descripción</th>
                            <th>Por</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $h): ?>
                        <tr>
                            <td><?= date('d/m/Y H:i', strtotime($h['created_at'])) ?></td>
                            <td><?= htmlspecialchars($h['user_email']) ?></td>
                            <td>
                                <span class="badge <?= $h['type'] === 'add' ? 'bg-success' : 'bg-danger' ?>">
                                    <?= $h['type'] === 'add' ? 'Recarga' : 'Uso' ?>
                                </span>
                            </td>
                            <td class="<?= $h['type'] === 'add' ? 'text-success' : 'text-danger' ?>">
                                <?= $h['type'] === 'add' ? '+' : '-' ?><?= number_format($h['amount']) ?>
                            </td>
                            <td><?= htmlspecialchars($h['description'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($h['created_by_email'] ?? 'Sistema') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<!-- Modal Agregar Créditos -->
<div class="modal fade" id="addCreditsModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="background: var(--dark-card); border: 1px solid rgba(0,102,255,0.3);">
            <div class="modal-header border-0">
                <h5 class="modal-title">Agregar Créditos</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_credits">
                    <div class="mb-3">
                        <label class="form-label">Revendedor</label>
                        <select name="reseller_id" class="form-select" required>
                            <option value="">Seleccionar...</option>
                            <?php foreach ($resellers as $r): ?>
                            <option value="<?= $r['id'] ?>" <?= $resellerId == $r['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($r['email']) ?> (<?= $r['credits'] ?> créditos)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Cantidad</label>
                        <input type="number" name="amount" class="form-control" required min="1">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Descripción (opcional)</label>
                        <input type="text" name="description" class="form-control" placeholder="Recarga de créditos">
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Agregar Créditos</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
