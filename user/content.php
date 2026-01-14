<?php
/**
 * SIRNET.NET - Catálogo de Contenido (Usuario)
 */

require_once __DIR__ . '/../config/auth.php';

if (!Auth::check() || !isset($_SESSION['profile_id'])) {
    header('Location: ' . BASE_PATH . '/user/profiles.php');
    exit;
}

$db = getDB();
$user = Auth::user();
$profileId = $_SESSION['profile_id'];

// Verificar cuenta activa
if (!$user['is_active'] || ($user['expires_at'] && strtotime($user['expires_at']) < time())) {
    header('Location: ' . BASE_PATH . '/user/profiles.php');
    exit;
}

// Obtener perfil
$profile = $db->prepare("SELECT * FROM profiles WHERE id = ?");
$profile->execute([$profileId]);
$profile = $profile->fetch();

// Obtener plan
$plan = $db->prepare("SELECT * FROM plans WHERE id = ?");
$plan->execute([$user['plan_id']]);
$plan = $plan->fetch();

// Agregar/quitar favorito
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_favorite'])) {
    $contentId = (int)$_POST['content_id'];
    
    $exists = $db->prepare("SELECT id FROM favorites WHERE profile_id = ? AND content_id = ?");
    $exists->execute([$profileId, $contentId]);
    
    if ($exists->fetch()) {
        $db->prepare("DELETE FROM favorites WHERE profile_id = ? AND content_id = ?")->execute([$profileId, $contentId]);
    } else {
        $db->prepare("INSERT INTO favorites (profile_id, content_id) VALUES (?, ?)")->execute([$profileId, $contentId]);
    }
    
    header("Location: " . $_SERVER['REQUEST_URI']);
    exit;
}

// Filtros
$type = $_GET['type'] ?? '';
$search = $_GET['search'] ?? '';
$showFavorites = isset($_GET['favorites']);

// Obtener contenido según plan
$where = "WHERE pc.plan_id = ? AND c.is_active = 1";
$params = [$user['plan_id']];

if ($type) {
    $where .= " AND c.type = ?";
    $params[] = $type;
}

if ($search) {
    $where .= " AND (c.name LIKE ? OR c.group_title LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

if ($showFavorites) {
    $where .= " AND f.id IS NOT NULL";
}

$content = $db->prepare("
    SELECT c.*, 
           CASE WHEN f.id IS NOT NULL THEN 1 ELSE 0 END as is_favorite
    FROM content c
    INNER JOIN plan_content pc ON c.id = pc.content_id
    LEFT JOIN favorites f ON c.id = f.content_id AND f.profile_id = ?
    {$where}
    ORDER BY is_favorite DESC, c.type, c.group_title, c.name
    LIMIT 200
");
$content->execute(array_merge([$profileId], $params));
$content = $content->fetchAll();

// Contar por tipo
$counts = $db->prepare("
    SELECT c.type, COUNT(*) as total
    FROM content c
    INNER JOIN plan_content pc ON c.id = pc.content_id
    WHERE pc.plan_id = ? AND c.is_active = 1
    GROUP BY c.type
");
$counts->execute([$user['plan_id']]);
$counts = $counts->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catálogo - SIRNET.NET</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --dark-bg: #0a0a0f;
            --dark-card: #1a1a2e;
            --blue-primary: #0066ff;
            --blue-electric: #00d4ff;
        }
        
        body {
            background: var(--dark-bg);
            min-height: 100vh;
            font-family: 'Segoe UI', system-ui, sans-serif;
            color: #fff;
        }
        
        .navbar {
            background: rgba(26, 26, 46, 0.95) !important;
            border-bottom: 1px solid rgba(0, 102, 255, 0.2);
        }
        
        .navbar-brand { color: var(--blue-electric) !important; font-weight: 700; }
        
        .nav-pills .nav-link {
            color: #a0a0a0;
            border-radius: 20px;
            padding: 8px 20px;
        }
        
        .nav-pills .nav-link.active {
            background: linear-gradient(135deg, var(--blue-primary), var(--blue-electric));
        }
        
        .content-card {
            background: var(--dark-card);
            border: 1px solid rgba(0, 102, 255, 0.2);
            border-radius: 12px;
            overflow: hidden;
            transition: all 0.3s ease;
            height: 100%;
        }
        
        .content-card:hover {
            transform: translateY(-5px);
            border-color: var(--blue-electric);
            box-shadow: 0 10px 30px rgba(0, 212, 255, 0.2);
        }
        
        .content-img {
            width: 100%;
            height: 120px;
            object-fit: contain;
            background: rgba(0,0,0,0.3);
            padding: 10px;
        }
        
        .content-img-placeholder {
            width: 100%;
            height: 120px;
            background: linear-gradient(135deg, var(--blue-primary), var(--blue-electric));
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
        }
        
        .content-body { padding: 15px; }
        
        .content-title {
            font-size: 0.9rem;
            font-weight: 600;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .content-group {
            font-size: 0.75rem;
            color: #a0a0a0;
        }
        
        .favorite-btn {
            position: absolute;
            top: 10px;
            right: 10px;
            background: rgba(0,0,0,0.7);
            border: none;
            border-radius: 50%;
            width: 35px;
            height: 35px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .favorite-btn:hover { background: rgba(0,102,255,0.5); }
        .favorite-btn.active { color: #ff4757; }
        
        .form-control, .form-select {
            background: var(--dark-card);
            border: 1px solid rgba(0, 102, 255, 0.3);
            color: #fff;
            border-radius: 20px;
        }
        
        .form-control:focus, .form-select:focus {
            background: var(--dark-card);
            border-color: var(--blue-electric);
            color: #fff;
            box-shadow: none;
        }
        
        .badge-type {
            font-size: 0.7rem;
            padding: 3px 8px;
            border-radius: 10px;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-dark sticky-top">
        <div class="container-fluid">
            <a class="navbar-brand" href="<?= BASE_PATH ?>/user/dashboard.php"><i class="bi bi-broadcast me-2"></i>SIRNET.NET</a>
            <div class="d-flex align-items-center">
                <a href="<?= BASE_PATH ?>/user/dashboard.php" class="btn btn-sm btn-outline-secondary me-2">Mi Cuenta</a>
                <a href="<?= BASE_PATH ?>/user/profiles.php" class="btn btn-sm btn-outline-secondary me-2">Cambiar perfil</a>
                <a href="<?= BASE_PATH ?>/logout.php" class="btn btn-sm btn-outline-danger">Salir</a>
            </div>
        </div>
    </nav>
    
    <div class="container-fluid py-4">
        <!-- Filtros -->
        <div class="row mb-4">
            <div class="col-md-8">
                <ul class="nav nav-pills">
                    <li class="nav-item">
                        <a class="nav-link <?= !$type && !$showFavorites ? 'active' : '' ?>" href="?">
                            Todo (<?= array_sum($counts) ?>)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $type === 'tv' ? 'active' : '' ?>" href="?type=tv">
                            <i class="bi bi-tv me-1"></i>TV (<?= $counts['tv'] ?? 0 ?>)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $type === 'movie' ? 'active' : '' ?>" href="?type=movie">
                            <i class="bi bi-film me-1"></i>Películas (<?= $counts['movie'] ?? 0 ?>)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $type === 'series' ? 'active' : '' ?>" href="?type=series">
                            <i class="bi bi-collection-play me-1"></i>Series (<?= $counts['series'] ?? 0 ?>)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $showFavorites ? 'active' : '' ?>" href="?favorites">
                            <i class="bi bi-heart-fill me-1 text-danger"></i>Favoritos
                        </a>
                    </li>
                </ul>
            </div>
            <div class="col-md-4">
                <form method="GET" class="d-flex">
                    <?php if ($type): ?><input type="hidden" name="type" value="<?= $type ?>"><?php endif; ?>
                    <input type="text" name="search" class="form-control" placeholder="Buscar..." value="<?= htmlspecialchars($search) ?>">
                    <button type="submit" class="btn btn-primary ms-2"><i class="bi bi-search"></i></button>
                </form>
            </div>
        </div>
        
        <!-- Contenido -->
        <div class="row g-3">
            <?php foreach ($content as $item): ?>
            <div class="col-6 col-md-4 col-lg-3 col-xl-2">
                <div class="content-card position-relative">
                    <form method="POST" class="favorite-form">
                        <input type="hidden" name="toggle_favorite" value="1">
                        <input type="hidden" name="content_id" value="<?= $item['id'] ?>">
                        <button type="submit" class="favorite-btn <?= $item['is_favorite'] ? 'active' : '' ?>">
                            <i class="bi bi-heart<?= $item['is_favorite'] ? '-fill' : '' ?>"></i>
                        </button>
                    </form>
                    
                    <?php if ($item['logo']): ?>
                        <img src="<?= htmlspecialchars($item['logo']) ?>" alt="" class="content-img" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                        <div class="content-img-placeholder" style="display:none;">
                            <i class="bi bi-<?= $item['type'] === 'tv' ? 'tv' : ($item['type'] === 'movie' ? 'film' : 'collection-play') ?>"></i>
                        </div>
                    <?php else: ?>
                        <div class="content-img-placeholder">
                            <i class="bi bi-<?= $item['type'] === 'tv' ? 'tv' : ($item['type'] === 'movie' ? 'film' : 'collection-play') ?>"></i>
                        </div>
                    <?php endif; ?>
                    
                    <div class="content-body">
                        <span class="badge badge-type bg-<?= $item['type'] === 'tv' ? 'info' : ($item['type'] === 'movie' ? 'warning' : 'success') ?> mb-2">
                            <?= ucfirst($item['type']) ?>
                        </span>
                        <div class="content-title" title="<?= htmlspecialchars($item['name']) ?>">
                            <?= htmlspecialchars($item['name']) ?>
                        </div>
                        <div class="content-group"><?= htmlspecialchars($item['group_title'] ?? '') ?></div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            
            <?php if (empty($content)): ?>
            <div class="col-12 text-center py-5">
                <i class="bi bi-inbox display-1 text-secondary"></i>
                <p class="text-secondary mt-3">No se encontró contenido</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
