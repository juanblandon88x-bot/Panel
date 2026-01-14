<?php
/**
 * SIRNET.NET - Anuncios del Sistema (Solo Admin)
 */

$pageTitle = 'Anuncios';
require_once __DIR__ . '/../config/auth.php';

if (!Auth::hasRole('admin')) {
    header('Location: ' . BASE_PATH . '/admin/index.php');
    exit;
}

$db = getDB();
$user = Auth::user();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'create') {
        $title = trim($_POST['title'] ?? '');
        $msg = trim($_POST['message'] ?? '');
        $type = $_POST['type'] ?? 'info';
        $target = $_POST['target'] ?? 'all';
        $expiresAt = $_POST['expires_at'] ?: null;
        
        if (empty($title) || empty($msg)) {
            $error = 'Título y mensaje son obligatorios';
        } else {
            $stmt = $db->prepare("INSERT INTO announcements (title, message, type, target, expires_at, created_by) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$title, $msg, $type, $target, $expiresAt, $user['id']]);
            Auth::log($user['id'], 'create_announcement', "Anuncio creado: {$title}");
            $message = 'Anuncio creado exitosamente';
        }
    }
    
    if ($action === 'toggle') {
        $id = (int)$_POST['announcement_id'];
        $db->prepare("UPDATE announcements SET is_active = NOT is_active WHERE id = ?")->execute([$id]);
        $message = 'Estado actualizado';
    }
    
    if ($action === 'delete') {
        $id = (int)$_POST['announcement_id'];
        $db->prepare("DELETE FROM announcements WHERE id = ?")->execute([$id]);
        $message = 'Anuncio eliminado';
    }
}

$announcements = $db->query("SELECT a.*, u.email as created_by_email FROM announcements a JOIN users u ON a.created_by = u.id ORDER BY a.created_at DESC")->fetchAll();

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Anuncios del Sistema</h2>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createModal">
            <i class="bi bi-plus-lg me-2"></i>Nuevo Anuncio
        </button>
    </div>
    
    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <div class="row g-4">
        <?php foreach ($announcements as $a): ?>
        <div class="col-md-6">
            <div class="card <?= !$a['is_active'] ? 'opacity-50' : '' ?>">
                <div class="card-header d-flex justify-content-between align-items-center py-3">
                    <span>
                        <span class="badge bg-<?= $a['type'] ?> me-2"><?= ucfirst($a['type']) ?></span>
                        <?= htmlspecialchars($a['title']) ?>
                    </span>
                    <span class="badge bg-secondary"><?= ucfirst($a['target']) ?></span>
                </div>
                <div class="card-body">
                    <p><?= nl2br(htmlspecialchars($a['message'])) ?></p>
                    <small class="text-secondary">
                        Por: <?= htmlspecialchars($a['created_by_email']) ?> | 
                        <?= date('d/m/Y', strtotime($a['created_at'])) ?>
                        <?php if ($a['expires_at']): ?> | Expira: <?= $a['expires_at'] ?><?php endif; ?>
                    </small>
                </div>
                <div class="card-footer border-0 d-flex gap-2">
                    <form method="POST">
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="announcement_id" value="<?= $a['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-<?= $a['is_active'] ? 'warning' : 'success' ?>">
                            <?= $a['is_active'] ? 'Desactivar' : 'Activar' ?>
                        </button>
                    </form>
                    <form method="POST">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="announcement_id" value="<?= $a['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="¿Eliminar este anuncio?">
                            <i class="bi bi-trash"></i>
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        
        <?php if (empty($announcements)): ?>
        <div class="col-12">
            <div class="card">
                <div class="card-body text-center py-5">
                    <i class="bi bi-megaphone display-4 text-secondary"></i>
                    <p class="text-secondary mt-3">No hay anuncios</p>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</main>

<!-- Modal Crear Anuncio -->
<div class="modal fade" id="createModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="background: var(--dark-card); border: 1px solid rgba(0,102,255,0.3);">
            <div class="modal-header border-0">
                <h5 class="modal-title">Nuevo Anuncio</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="create">
                    <div class="mb-3">
                        <label class="form-label">Título</label>
                        <input type="text" name="title" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Mensaje</label>
                        <textarea name="message" class="form-control" rows="4" required></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Tipo</label>
                            <select name="type" class="form-select">
                                <option value="info">Info (Azul)</option>
                                <option value="success">Éxito (Verde)</option>
                                <option value="warning">Advertencia (Amarillo)</option>
                                <option value="danger">Importante (Rojo)</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Mostrar a</label>
                            <select name="target" class="form-select">
                                <option value="all">Todos</option>
                                <option value="users">Solo Usuarios</option>
                                <option value="resellers">Solo Revendedores</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Fecha de expiración (opcional)</label>
                        <input type="date" name="expires_at" class="form-control">
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Crear Anuncio</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
