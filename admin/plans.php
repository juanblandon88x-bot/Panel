<?php
/**
 * SIRNET.NET - Gestión de Planes (Solo Admin)
 */

$pageTitle = 'Planes';
require_once __DIR__ . '/../config/auth.php';

if (!Auth::hasRole('admin')) {
    header('Location: ' . BASE_PATH . '/admin/index.php');
    exit;
}

$db = getDB();
$user = Auth::user();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'create' || $_POST['action'] === 'update') {
        $name = trim($_POST['name'] ?? '');
        $price = (float)($_POST['price'] ?? 0);
        $creditsCost = (int)($_POST['credits_cost'] ?? 0);
        $maxConnections = (int)($_POST['max_connections'] ?? 1);
        $moviesLimit = $_POST['movies_limit'] !== '' ? (int)$_POST['movies_limit'] : null;
        $seriesLimit = $_POST['series_limit'] !== '' ? (int)$_POST['series_limit'] : null;
        $description = trim($_POST['description'] ?? '');
        
        if (empty($name) || $creditsCost <= 0) {
            $error = 'Nombre y costo en créditos son obligatorios';
        } else {
            if ($_POST['action'] === 'create') {
                $stmt = $db->prepare("INSERT INTO plans (name, price, credits_cost, max_connections, movies_limit, series_limit, description) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$name, $price, $creditsCost, $maxConnections, $moviesLimit, $seriesLimit, $description]);
                Auth::log($user['id'], 'create_plan', "Plan creado: {$name}");
                $message = 'Plan creado exitosamente';
            } else {
                $planId = (int)$_POST['plan_id'];
                $stmt = $db->prepare("UPDATE plans SET name = ?, price = ?, credits_cost = ?, max_connections = ?, movies_limit = ?, series_limit = ?, description = ? WHERE id = ?");
                $stmt->execute([$name, $price, $creditsCost, $maxConnections, $moviesLimit, $seriesLimit, $description, $planId]);
                Auth::log($user['id'], 'update_plan', "Plan actualizado: {$name}");
                $message = 'Plan actualizado exitosamente';
            }
        }
    }
    
    if ($_POST['action'] === 'toggle') {
        $planId = (int)$_POST['plan_id'];
        $db->prepare("UPDATE plans SET is_active = NOT is_active WHERE id = ?")->execute([$planId]);
        $message = 'Estado actualizado';
    }
}

$plans = $db->query("SELECT p.*, (SELECT COUNT(*) FROM users WHERE plan_id = p.id) as users_count FROM plans p ORDER BY p.credits_cost")->fetchAll();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Gestión de Planes</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal">
            <i class="bi bi-plus-lg me-2"></i>Nuevo Plan
        </button>
    </div>
    
    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <div class="row g-4">
        <?php foreach ($plans as $p): ?>
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 <?= !$p['is_active'] ? 'opacity-50' : '' ?>">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><?= htmlspecialchars($p['name']) ?></h5>
                    <span class="badge <?= $p['is_active'] ? 'badge-active' : 'badge-inactive' ?>">
                        <?= $p['is_active'] ? 'Activo' : 'Inactivo' ?>
                    </span>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="h3 mb-0 text-info">$<?= number_format($p['price'], 0, ',', '.') ?></span>
                        <span class="badge bg-warning text-dark"><?= $p['credits_cost'] ?> créditos</span>
                    </div>
                    
                    <ul class="list-unstyled mb-3">
                        <li class="mb-2"><i class="bi bi-tv text-info me-2"></i>Canales de TV</li>
                        <li class="mb-2">
                            <i class="bi bi-film text-warning me-2"></i>
                            <?= $p['movies_limit'] ? number_format($p['movies_limit']) . ' películas' : 'Películas ilimitadas' ?>
                        </li>
                        <li class="mb-2">
                            <i class="bi bi-collection-play text-success me-2"></i>
                            <?= $p['series_limit'] ? number_format($p['series_limit']) . ' series' : 'Series ilimitadas' ?>
                        </li>
                        <li class="mb-2">
                            <i class="bi bi-display text-primary me-2"></i>
                            <?= $p['max_connections'] ?> conexión(es)
                        </li>
                    </ul>
                    
                    <small class="text-secondary"><?= htmlspecialchars($p['description'] ?? '') ?></small>
                    
                    <hr class="my-3" style="border-color: rgba(255,255,255,0.1);">
                    
                    <div class="d-flex justify-content-between align-items-center">
                        <small class="text-secondary"><?= $p['users_count'] ?> usuarios</small>
                        <div>
                            <button class="btn btn-sm btn-outline-primary" onclick="editPlan(<?= htmlspecialchars(json_encode($p)) ?>)">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="plan_id" value="<?= $p['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-<?= $p['is_active'] ? 'warning' : 'success' ?>">
                                    <i class="bi bi-<?= $p['is_active'] ? 'eye-slash' : 'eye' ?>"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</main>

<!-- Modal Crear/Editar Plan -->
<div class="modal fade" id="createModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="background: var(--dark-card); border: 1px solid rgba(0,102,255,0.3);">
            <div class="modal-header border-0">
                <h5 class="modal-title" id="modalTitle">Nuevo Plan</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" id="formAction" value="create">
                    <input type="hidden" name="plan_id" id="planId">
                    
                    <div class="mb-3">
                        <label class="form-label">Nombre del Plan *</label>
                        <input type="text" name="name" id="planName" class="form-control" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Precio (COP)</label>
                            <input type="number" name="price" id="planPrice" class="form-control" min="0" step="1000">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Costo en Créditos *</label>
                            <input type="number" name="credits_cost" id="planCredits" class="form-control" required min="1">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Conexiones</label>
                            <input type="number" name="max_connections" id="planConnections" class="form-control" min="1" value="1">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Límite Películas</label>
                            <input type="number" name="movies_limit" id="planMovies" class="form-control" min="0" placeholder="Vacío = ilimitado">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Límite Series</label>
                            <input type="number" name="series_limit" id="planSeries" class="form-control" min="0" placeholder="Vacío = ilimitado">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Descripción</label>
                        <textarea name="description" id="planDescription" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="submitBtn">Crear Plan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editPlan(plan) {
    document.getElementById('modalTitle').textContent = 'Editar Plan';
    document.getElementById('formAction').value = 'update';
    document.getElementById('planId').value = plan.id;
    document.getElementById('planName').value = plan.name;
    document.getElementById('planPrice').value = plan.price;
    document.getElementById('planCredits').value = plan.credits_cost;
    document.getElementById('planConnections').value = plan.max_connections;
    document.getElementById('planMovies').value = plan.movies_limit || '';
    document.getElementById('planSeries').value = plan.series_limit || '';
    document.getElementById('planDescription').value = plan.description || '';
    document.getElementById('submitBtn').textContent = 'Guardar Cambios';
    new bootstrap.Modal(document.getElementById('createModal')).show();
}

document.getElementById('createModal').addEventListener('hidden.bs.modal', function() {
    document.getElementById('modalTitle').textContent = 'Nuevo Plan';
    document.getElementById('formAction').value = 'create';
    document.getElementById('planId').value = '';
    document.getElementById('submitBtn').textContent = 'Crear Plan';
    this.querySelector('form').reset();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
