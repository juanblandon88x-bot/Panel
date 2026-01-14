<?php
/**
 * SIRNET.NET - Gestión de Contenido M3U (Solo Admin)
 */

$pageTitle = 'Contenido M3U';
require_once __DIR__ . '/../config/auth.php';

if (!Auth::hasRole('admin')) {
    header('Location: ' . BASE_PATH . '/admin/index.php');
    exit;
}

set_time_limit(600);
ini_set('memory_limit', '512M');

$db = getDB();
$user = Auth::user();
$message = '';
$error = '';

/**
 * Función para parsear e importar contenido M3U
 * @param string $forceType - 'auto', 'tv', 'movie', 'series'
 */
function importM3UContent($content, $db, $autoAssignPlan = null, $forceType = 'auto') {
    $imported = 0;
    $lines = explode("\n", $content);
    $currentItem = [];
    
    $stmt = $db->prepare("INSERT INTO content (type, name, url, logo, group_title, tvg_id, tvg_name) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $planStmt = $autoAssignPlan ? $db->prepare("INSERT IGNORE INTO plan_content (plan_id, content_id) VALUES (?, ?)") : null;
    
    $db->beginTransaction();
    
    try {
        foreach ($lines as $line) {
            $line = trim($line);
            
            if (strpos($line, '#EXTINF:') === 0) {
                $currentItem = ['name' => '', 'logo' => '', 'group' => '', 'tvg_id' => '', 'tvg_name' => ''];
                
                if (preg_match('/tvg-logo="([^"]*)"/', $line, $matches)) $currentItem['logo'] = $matches[1];
                if (preg_match('/group-title="([^"]*)"/', $line, $matches)) $currentItem['group'] = $matches[1];
                if (preg_match('/tvg-id="([^"]*)"/', $line, $matches)) $currentItem['tvg_id'] = $matches[1];
                if (preg_match('/tvg-name="([^"]*)"/', $line, $matches)) $currentItem['tvg_name'] = $matches[1];
                if (preg_match('/,(.+)$/', $line, $matches)) $currentItem['name'] = trim($matches[1]);
                
            } elseif (!empty($line) && strpos($line, '#') !== 0 && !empty($currentItem['name'])) {
                $url = $line;
                
                // Determinar tipo
                if ($forceType !== 'auto') {
                    $type = $forceType;
                } else {
                    $group = strtolower($currentItem['group']);
                    $urlLower = strtolower($url);
                    $type = 'tv';
                    
                    if (strpos($group, 'pelicul') !== false || strpos($group, 'movie') !== false || 
                        strpos($group, 'vod') !== false || strpos($urlLower, '/movie/') !== false) {
                        $type = 'movie';
                    } elseif (strpos($group, 'serie') !== false || strpos($urlLower, '/series/') !== false) {
                        $type = 'series';
                    }
                }
                
                $stmt->execute([$type, $currentItem['name'], $url, $currentItem['logo'], $currentItem['group'], $currentItem['tvg_id'], $currentItem['tvg_name']]);
                
                if ($planStmt && $autoAssignPlan) {
                    $planStmt->execute([$autoAssignPlan, $db->lastInsertId()]);
                }
                
                $imported++;
                $currentItem = [];
            }
        }
        $db->commit();
    } catch (Exception $e) {
        $db->rollBack();
        throw $e;
    }
    
    return $imported;
}

// Procesar acciones POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    if ($_POST['action'] === 'import_url') {
        $m3uUrl = trim($_POST['m3u_url'] ?? '');
        $autoAssignPlan = !empty($_POST['auto_assign_plan']) ? (int)$_POST['auto_assign_plan'] : null;
        $clearBefore = isset($_POST['clear_before']);
        $forceType = $_POST['force_type'] ?? 'auto';
        
        if (empty($m3uUrl)) {
            $error = 'La URL está vacía';
        } else {
            try {
                $context = stream_context_create(['http' => ['timeout' => 120, 'user_agent' => 'SIRNET-IPTV/1.0']]);
                $m3uContent = @file_get_contents($m3uUrl, false, $context);
                
                if ($m3uContent === false) {
                    $error = 'No se pudo descargar la lista M3U. Verifica la URL.';
                } else {
                    if ($clearBefore) {
                        $db->exec("DELETE FROM plan_content");
                        $db->exec("DELETE FROM content");
                    }
                    $imported = importM3UContent($m3uContent, $db, $autoAssignPlan, $forceType);
                    Auth::log($user['id'], 'import_m3u_url', "Importados {$imported} elementos desde URL");
                    $message = "Se importaron {$imported} elementos exitosamente";
                }
            } catch (Exception $e) {
                $error = 'Error al importar: ' . $e->getMessage();
            }
        }
    }
    
    if ($_POST['action'] === 'import') {
        $m3uContent = $_POST['m3u_content'] ?? '';
        $autoAssignPlan = !empty($_POST['auto_assign_plan']) ? (int)$_POST['auto_assign_plan'] : null;
        $forceType = $_POST['force_type'] ?? 'auto';
        
        if (empty($m3uContent)) {
            $error = 'El contenido M3U está vacío';
        } else {
            try {
                $imported = importM3UContent($m3uContent, $db, $autoAssignPlan, $forceType);
                Auth::log($user['id'], 'import_m3u', "Importados {$imported} elementos M3U");
                $message = "Se importaron {$imported} elementos exitosamente";
            } catch (Exception $e) {
                $error = 'Error al importar: ' . $e->getMessage();
            }
        }
    }
    
    if ($_POST['action'] === 'toggle') {
        $contentId = (int)$_POST['content_id'];
        $db->prepare("UPDATE content SET is_active = NOT is_active WHERE id = ?")->execute([$contentId]);
        $message = 'Estado actualizado';
    }
    
    if ($_POST['action'] === 'delete_all') {
        $db->exec("DELETE FROM plan_content");
        $db->exec("DELETE FROM content");
        Auth::log($user['id'], 'delete_all_content', 'Todo el contenido M3U eliminado');
        $message = 'Todo el contenido ha sido eliminado';
    }
    
    if ($_POST['action'] === 'assign_plan') {
        $contentId = (int)$_POST['content_id'];
        $planId = (int)$_POST['plan_id'];
        
        if ($planId > 0) {
            $db->prepare("INSERT IGNORE INTO plan_content (plan_id, content_id) VALUES (?, ?)")->execute([$planId, $contentId]);
        } else {
            $db->prepare("DELETE FROM plan_content WHERE content_id = ?")->execute([$contentId]);
        }
        $message = 'Asignación actualizada';
    }
    
    // Editar contenido individual
    if ($_POST['action'] === 'edit_content') {
        $contentId = (int)$_POST['content_id'];
        $name = trim($_POST['name'] ?? '');
        $type = $_POST['type'] ?? 'tv';
        $groupTitle = trim($_POST['group_title'] ?? '');
        $logo = trim($_POST['logo'] ?? '');
        $selectedPlans = $_POST['plans'] ?? [];
        
        if ($contentId && $name) {
            // Actualizar contenido
            $db->prepare("UPDATE content SET name = ?, type = ?, group_title = ?, logo = ? WHERE id = ?")
               ->execute([$name, $type, $groupTitle, $logo, $contentId]);
            
            // Actualizar planes asignados
            $db->prepare("DELETE FROM plan_content WHERE content_id = ?")->execute([$contentId]);
            
            if (!empty($selectedPlans)) {
                $planStmt = $db->prepare("INSERT INTO plan_content (plan_id, content_id) VALUES (?, ?)");
                foreach ($selectedPlans as $planId) {
                    $planStmt->execute([(int)$planId, $contentId]);
                }
            }
            
            Auth::log($user['id'], 'edit_content', "Contenido #{$contentId} editado: {$name}");
            $message = 'Contenido actualizado correctamente';
        } else {
            $error = 'Datos incompletos';
        }
    }
    
    // Eliminar contenido individual
    if ($_POST['action'] === 'delete_content') {
        $contentId = (int)$_POST['content_id'];
        if ($contentId) {
            $db->prepare("DELETE FROM plan_content WHERE content_id = ?")->execute([$contentId]);
            $db->prepare("DELETE FROM content WHERE id = ?")->execute([$contentId]);
            Auth::log($user['id'], 'delete_content', "Contenido #{$contentId} eliminado");
            $message = 'Contenido eliminado';
        }
    }
    
    if ($_POST['action'] === 'assign_all_to_plan') {
        $planId = (int)$_POST['plan_id'];
        $typeFilter = $_POST['type_filter'] ?? '';
        
        if ($planId > 0) {
            $query = "INSERT IGNORE INTO plan_content (plan_id, content_id) SELECT ?, id FROM content WHERE is_active = 1";
            $params = [$planId];
            if ($typeFilter) {
                $query .= " AND type = ?";
                $params[] = $typeFilter;
            }
            $stmt = $db->prepare($query);
            $stmt->execute($params);
            $message = "Contenido asignado al plan";
        }
    }
    
    // Auto-organizar planes inteligentemente
    if ($_POST['action'] === 'auto_organize') {
        // Limpiar asignaciones actuales
        $db->exec("DELETE FROM plan_content");
        
        // Obtener IDs de planes
        $planBasico = $db->query("SELECT id FROM plans WHERE name LIKE '%Básico%' OR name LIKE '%Basico%' LIMIT 1")->fetchColumn();
        $planStandard = $db->query("SELECT id FROM plans WHERE name LIKE '%Standard%' OR name LIKE '%Estándar%' OR name LIKE '%Estandar%' LIMIT 1")->fetchColumn();
        $planPremium = $db->query("SELECT id FROM plans WHERE name LIKE '%Premium%' LIMIT 1")->fetchColumn();
        
        if (!$planBasico || !$planStandard || !$planPremium) {
            $error = 'No se encontraron los planes Básico, Standard y Premium';
        } else {
            // PREMIUM: Todo el contenido
            $db->prepare("INSERT IGNORE INTO plan_content (plan_id, content_id) SELECT ?, id FROM content WHERE is_active = 1")->execute([$planPremium]);
            
            // Obtener todos los canales TV
            $allTV = $db->query("SELECT id, name, group_title FROM content WHERE type = 'tv' AND is_active = 1")->fetchAll();
            
            $standardChannels = [];
            $basicChannels = [];
            $winSportsNormalIds = [];
            $winSportsPlusIds = [];
            
            // Canales populares Colombia
            $canalesPopulares = [
                'rcn', 'caracol', 'citytv', 'city tv', 'canal 1', 'canal uno',
                'teleantioquia', 'telepacífico', 'telepacifico', 'telecaribe', 'telecafé', 'telecafe',
                'señal colombia', 'senal colombia', 'canal institucional', 'trece',
                'espn', 'fox sports', 'directv sports', 'directv', 'tdn', 'tudn',
                'cnn', 'bbc', 'ntv24', 'cablenoticias', 'el tiempo',
                'tve', 'antena 3', 'telecinco', 'la sexta', 'cuatro',
                'telemundo', 'univision', 'azteca', 'televisa',
                'cartoon', 'disney', 'nick', 'discovery kids', 'baby tv', 'boomerang',
                'discovery', 'history', 'natgeo', 'animal planet', 'tlc',
                'tl novelas', 'tlnovelas', 'golden', 'de película', 'cine',
                'hbo', 'paramount', 'star', 'cinemax', 'tnt', 'space', 'axn', 'fx', 'amc',
                'sony', 'warner', 'universal', 'studio', 'syfy',
                'mtv', 'vh1', 'e!', 'comedy'
            ];
            
            foreach ($allTV as $ch) {
                $nameGroup = strtolower($ch['name'] . ' ' . ($ch['group_title'] ?? ''));
                
                // Excluir adultos primero
                $isAdult = strpos($nameGroup, 'adult') !== false || 
                           strpos($nameGroup, 'xxx') !== false || 
                           strpos($nameGroup, 'playboy') !== false ||
                           strpos($nameGroup, '18+') !== false;
                
                if ($isAdult) continue;
                
                // Detectar Win Sports - Mejorado
                $hasWin = strpos($nameGroup, 'win') !== false;
                $hasSport = strpos($nameGroup, 'sport') !== false;
                $isWinSports = ($hasWin && $hasSport) || strpos($nameGroup, 'winsport') !== false;
                
                // Detectar Win+ (cualquier variación con +)
                $isWinPlus = false;
                if ($isWinSports) {
                    $isWinPlus = strpos($nameGroup, '+') !== false ||
                                 strpos($nameGroup, 'plus') !== false ||
                                 preg_match('/win\s*sports?\s*\+/i', $nameGroup) ||
                                 preg_match('/win\s*\+/i', $nameGroup);
                }
                
                // Clasificar Win Sports
                if ($isWinSports) {
                    if ($isWinPlus) {
                        // Win+ solo para Standard y Premium
                        $winSportsPlusIds[] = $ch['id'];
                        $standardChannels[] = $ch['id'];
                    } else {
                        // Win Sports normal para Básico, Standard y Premium
                        $winSportsNormalIds[] = $ch['id'];
                        $basicChannels[] = $ch['id'];
                        $standardChannels[] = $ch['id'];
                    }
                    continue;
                }
                
                // Verificar si es canal popular
                $isPopular = false;
                foreach ($canalesPopulares as $keyword) {
                    if (strpos($nameGroup, strtolower($keyword)) !== false) {
                        $isPopular = true;
                        break;
                    }
                }
                
                if ($isPopular) {
                    $standardChannels[] = $ch['id'];
                    $basicChannels[] = $ch['id'];
                }
            }
            
            // Completar Standard hasta 240 canales
            if (count($standardChannels) < 240) {
                $remaining = 240 - count($standardChannels);
                $excludeIds = empty($standardChannels) ? '0' : implode(',', $standardChannels);
                $moreChannels = $db->query("
                    SELECT id FROM content WHERE type = 'tv' AND is_active = 1 
                    AND id NOT IN ({$excludeIds})
                    AND LOWER(CONCAT(name, ' ', COALESCE(group_title, ''))) NOT LIKE '%adult%'
                    AND LOWER(CONCAT(name, ' ', COALESCE(group_title, ''))) NOT LIKE '%xxx%'
                    ORDER BY RAND() LIMIT {$remaining}
                ")->fetchAll(PDO::FETCH_COLUMN);
                $standardChannels = array_merge($standardChannels, $moreChannels);
            }
            $standardChannels = array_unique(array_slice($standardChannels, 0, 240));
            
            // Completar Básico hasta 120 canales
            if (count($basicChannels) < 120) {
                $remaining = 120 - count($basicChannels);
                $excludeIds = empty($basicChannels) ? '0' : implode(',', $basicChannels);
                $moreChannels = $db->query("
                    SELECT id FROM content WHERE type = 'tv' AND is_active = 1 
                    AND id NOT IN ({$excludeIds})
                    AND LOWER(CONCAT(name, ' ', COALESCE(group_title, ''))) NOT LIKE '%adult%'
                    AND LOWER(CONCAT(name, ' ', COALESCE(group_title, ''))) NOT LIKE '%xxx%'
                    AND LOWER(CONCAT(name, ' ', COALESCE(group_title, ''))) NOT LIKE '%hbo%'
                    AND LOWER(CONCAT(name, ' ', COALESCE(group_title, ''))) NOT LIKE '%paramount%'
                    ORDER BY RAND() LIMIT {$remaining}
                ")->fetchAll(PDO::FETCH_COLUMN);
                $basicChannels = array_merge($basicChannels, $moreChannels);
            }
            $basicChannels = array_unique(array_slice($basicChannels, 0, 120));
            
            // Insertar canales Standard
            foreach ($standardChannels as $chId) {
                $db->prepare("INSERT IGNORE INTO plan_content (plan_id, content_id) VALUES (?, ?)")->execute([$planStandard, $chId]);
            }
            
            // Insertar canales Básico
            foreach ($basicChannels as $chId) {
                $db->prepare("INSERT IGNORE INTO plan_content (plan_id, content_id) VALUES (?, ?)")->execute([$planBasico, $chId]);
            }
            
            // STANDARD: 200 películas + 120 series aleatorias
            $db->prepare("INSERT IGNORE INTO plan_content (plan_id, content_id) 
                SELECT ?, id FROM content WHERE type = 'movie' AND is_active = 1 ORDER BY RAND() LIMIT 200")->execute([$planStandard]);
            $db->prepare("INSERT IGNORE INTO plan_content (plan_id, content_id) 
                SELECT ?, id FROM content WHERE type = 'series' AND is_active = 1 ORDER BY RAND() LIMIT 120")->execute([$planStandard]);
            
            // BÁSICO: 90 películas (incluyendo terror) + 50 series aleatorias
            // Primero películas de terror
            $db->prepare("INSERT IGNORE INTO plan_content (plan_id, content_id) 
                SELECT ?, id FROM content WHERE type = 'movie' AND is_active = 1 
                AND (LOWER(group_title) LIKE '%terror%' OR LOWER(group_title) LIKE '%horror%' OR LOWER(name) LIKE '%terror%')
                ORDER BY RAND() LIMIT 20")->execute([$planBasico]);
            // Luego completar con otras películas hasta 90
            $db->prepare("INSERT IGNORE INTO plan_content (plan_id, content_id) 
                SELECT ?, id FROM content WHERE type = 'movie' AND is_active = 1 ORDER BY RAND() LIMIT 90")->execute([$planBasico]);
            // Series
            $db->prepare("INSERT IGNORE INTO plan_content (plan_id, content_id) 
                SELECT ?, id FROM content WHERE type = 'series' AND is_active = 1 ORDER BY RAND() LIMIT 50")->execute([$planBasico]);
            
            // Contar Win Sports encontrados
            $winNormalCount = count($winSportsNormalIds);
            $winPlusCount = count($winSportsPlusIds);
            
            Auth::log($user['id'], 'auto_organize', 'Contenido auto-organizado en planes');
            $message = "✓ Organizado: Básico (120 canales + {$winNormalCount} Win Sports + 90 películas + 50 series), Standard (240 canales + Win Sports/Win+ + 200 películas + 120 series), Premium (todo)";
        }
    }
}

// Filtros
$typeFilter = $_GET['type'] ?? '';
$search = $_GET['search'] ?? '';

$where = "WHERE 1=1";
$params = [];

if ($typeFilter) {
    $where .= " AND c.type = ?";
    $params[] = $typeFilter;
}

if ($search) {
    $where .= " AND (c.name LIKE ? OR c.group_title LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

$totalStmt = $db->prepare("SELECT COUNT(*) FROM content c {$where}");
$totalStmt->execute($params);
$total = $totalStmt->fetchColumn();
$totalPages = ceil($total / $perPage);

$content = $db->prepare("
    SELECT c.*, GROUP_CONCAT(pc.plan_id) as plan_ids
    FROM content c
    LEFT JOIN plan_content pc ON c.id = pc.content_id
    {$where}
    GROUP BY c.id
    ORDER BY c.type, c.group_title, c.name
    LIMIT {$perPage} OFFSET {$offset}
");
$content->execute($params);
$content = $content->fetchAll();

$plans = $db->query("SELECT * FROM plans WHERE is_active = 1")->fetchAll();
$stats = $db->query("SELECT type, COUNT(*) as count FROM content GROUP BY type")->fetchAll(PDO::FETCH_KEY_PAIR);

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="main-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="mb-1">Contenido M3U</h2>
            <p class="text-secondary mb-0"><?= number_format($total) ?> elementos en total</p>
        </div>
        <div>
            <button class="btn btn-outline-danger me-2" data-bs-toggle="modal" data-bs-target="#deleteAllModal">
                <i class="bi bi-trash me-1"></i>Limpiar
            </button>
            <button class="btn btn-outline-warning me-2" data-bs-toggle="modal" data-bs-target="#autoOrganizeModal">
                <i class="bi bi-magic me-1"></i>Auto-Organizar
            </button>
            <button class="btn btn-outline-primary me-2" data-bs-toggle="modal" data-bs-target="#importUrlModal">
                <i class="bi bi-link-45deg me-1"></i>Importar URL
            </button>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#importModal">
                <i class="bi bi-upload me-1"></i>Importar M3U
            </button>
        </div>
    </div>
    
    <?php if ($message): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    
    <!-- Stats Cards -->
    <div class="row g-4 mb-4">
        <div class="col-md-6 col-lg-3">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-secondary mb-1">Total</p>
                        <div class="stat-value"><?= number_format($total) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-collection"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-secondary mb-1">Canales TV</p>
                        <div class="stat-value"><?= number_format($stats['tv'] ?? 0) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-tv"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-secondary mb-1">Películas</p>
                        <div class="stat-value"><?= number_format($stats['movie'] ?? 0) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-film"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-6 col-lg-3">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <p class="text-secondary mb-1">Series</p>
                        <div class="stat-value"><?= number_format($stats['series'] ?? 0) ?></div>
                    </div>
                    <div class="stat-icon"><i class="bi bi-collection-play"></i></div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Filtros -->
    <div class="card mb-4">
        <div class="card-body py-3">
            <form method="GET" class="row g-3 align-items-center">
                <div class="col-md-5">
                    <input type="text" name="search" class="form-control" placeholder="Buscar por nombre o grupo..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-md-3">
                    <select name="type" class="form-select">
                        <option value="">Todos los tipos</option>
                        <option value="tv" <?= $typeFilter === 'tv' ? 'selected' : '' ?>>TV</option>
                        <option value="movie" <?= $typeFilter === 'movie' ? 'selected' : '' ?>>Películas</option>
                        <option value="series" <?= $typeFilter === 'series' ? 'selected' : '' ?>>Series</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-outline-primary w-100">Filtrar</button>
                </div>
                <div class="col-md-2">
                    <a href="?" class="btn btn-outline-secondary w-100">Limpiar</a>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Asignación masiva -->
    <div class="card mb-4">
        <div class="card-body py-3">
            <form method="POST" class="row g-3 align-items-center">
                <input type="hidden" name="action" value="assign_all_to_plan">
                <input type="hidden" name="type_filter" value="<?= htmlspecialchars($typeFilter) ?>">
                <div class="col-auto">
                    <span class="text-secondary">Asignar <?= $typeFilter ? ucfirst($typeFilter) : 'todo' ?> a:</span>
                </div>
                <div class="col-md-4">
                    <select name="plan_id" class="form-select" required>
                        <option value="">Seleccionar plan...</option>
                        <?php foreach ($plans as $p): ?>
                        <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-outline-warning">Asignar Todo</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Tabla -->
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th style="width: 40%">Nombre</th>
                            <th>Tipo</th>
                            <th>Grupo</th>
                            <th>Plan</th>
                            <th>Estado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($content as $c): ?>
                        <tr>
                            <td>
                                <?php if ($c['logo']): ?>
                                <img src="<?= htmlspecialchars($c['logo']) ?>" alt="" style="width: 24px; height: 24px; object-fit: contain; margin-right: 8px; border-radius: 4px;" onerror="this.style.display='none'">
                                <?php endif; ?>
                                <?= htmlspecialchars($c['name']) ?>
                            </td>
                            <td>
                                <span class="badge bg-<?= $c['type'] === 'tv' ? 'info' : ($c['type'] === 'movie' ? 'warning' : 'success') ?>">
                                    <?= $c['type'] === 'tv' ? 'TV' : ($c['type'] === 'movie' ? 'Película' : 'Serie') ?>
                                </span>
                            </td>
                            <td class="text-secondary"><?= htmlspecialchars($c['group_title'] ?? '-') ?></td>
                            <td>
                                <?php 
                                $contentPlans = explode(',', $c['plan_ids'] ?? '');
                                $contentPlans = array_filter($contentPlans);
                                if (empty($contentPlans)): 
                                ?>
                                    <span class="badge bg-secondary">Sin plan</span>
                                <?php else: 
                                    foreach ($plans as $p):
                                        if (in_array($p['id'], $contentPlans)):
                                            $color = 'secondary';
                                            $planNameLower = strtolower($p['name']);
                                            if (strpos($planNameLower, 'premium') !== false) $color = 'warning';
                                            elseif (strpos($planNameLower, 'standard') !== false || strpos($planNameLower, 'estándar') !== false) $color = 'primary';
                                            elseif (strpos($planNameLower, 'básico') !== false || strpos($planNameLower, 'basico') !== false) $color = 'info';
                                ?>
                                    <span class="badge bg-<?= $color ?> me-1"><?= htmlspecialchars($p['name']) ?></span>
                                <?php 
                                        endif;
                                    endforeach;
                                endif; 
                                ?>
                            </td>
                            <td>
                                <span class="badge <?= $c['is_active'] ? 'badge-active' : 'badge-inactive' ?>">
                                    <?= $c['is_active'] ? 'Activo' : 'Inactivo' ?>
                                </span>
                            </td>
                            <td>
                                <button type="button" class="btn btn-sm btn-outline-primary me-1" 
                                    onclick="openEditModal(<?= htmlspecialchars(json_encode([
                                        'id' => $c['id'],
                                        'name' => $c['name'],
                                        'type' => $c['type'],
                                        'group_title' => $c['group_title'] ?? '',
                                        'logo' => $c['logo'] ?? '',
                                        'url' => $c['url'] ?? '',
                                        'plans' => array_filter(explode(',', $c['plan_ids'] ?? ''))
                                    ])) ?>)">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="content_id" value="<?= $c['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary me-1">
                                        <i class="bi bi-<?= $c['is_active'] ? 'eye-slash' : 'eye' ?>"></i>
                                    </button>
                                </form>
                                <form method="POST" class="d-inline" onsubmit="return confirm('¿Eliminar este contenido?')">
                                    <input type="hidden" name="action" value="delete_content">
                                    <input type="hidden" name="content_id" value="<?= $c['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="bi bi-trash"></i>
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
    
    <!-- Paginación -->
    <?php if ($totalPages > 1): ?>
    <nav class="mt-4">
        <ul class="pagination justify-content-center">
            <?php if ($page > 1): ?>
            <li class="page-item">
                <a class="page-link" href="?page=<?= $page - 1 ?>&type=<?= $typeFilter ?>&search=<?= urlencode($search) ?>">
                    <i class="bi bi-chevron-left"></i>
                </a>
            </li>
            <?php endif; ?>
            
            <?php 
            $start = max(1, $page - 3);
            $end = min($totalPages, $page + 3);
            for ($i = $start; $i <= $end; $i++): 
            ?>
            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                <a class="page-link" href="?page=<?= $i ?>&type=<?= $typeFilter ?>&search=<?= urlencode($search) ?>"><?= $i ?></a>
            </li>
            <?php endfor; ?>
            
            <?php if ($page < $totalPages): ?>
            <li class="page-item">
                <a class="page-link" href="?page=<?= $page + 1 ?>&type=<?= $typeFilter ?>&search=<?= urlencode($search) ?>">
                    <i class="bi bi-chevron-right"></i>
                </a>
            </li>
            <?php endif; ?>
        </ul>
    </nav>
    <?php endif; ?>
</main>

<!-- Modal Auto-Organizar -->
<div class="modal fade" id="autoOrganizeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="background: var(--dark-card); border: 1px solid rgba(255,145,0,0.3);">
            <div class="modal-header border-0">
                <h5 class="modal-title"><i class="bi bi-magic me-2 text-warning"></i>Auto-Organizar Planes</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="auto_organize">
                    <p>Organización automática basada en contenido popular de Colombia:</p>
                    <ul class="text-secondary small">
                        <li><strong class="text-info">Básico (120 canales):</strong> Nacionales, regionales, noticias, infantiles + <span class="text-success">Win Sports normal</span> + 90 películas (incluye terror) + 50 series.</li>
                        <li><strong class="text-primary">Standard (240 canales):</strong> Todo lo básico + <span class="text-success">Win Sports + Win+</span>, ESPN, Fox, HBO, cine + 200 películas + 120 series.</li>
                        <li><strong class="text-warning">Premium (Todo):</strong> Todo el contenido sin límites.</li>
                    </ul>
                    <div class="alert alert-warning mt-3 mb-0 small">
                        <i class="bi bi-exclamation-triangle me-2"></i>
                        Esto reemplazará las asignaciones actuales de todos los planes.
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning">
                        <i class="bi bi-magic me-1"></i>Organizar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Importar URL -->
<div class="modal fade" id="importUrlModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="background: var(--dark-card); border: 1px solid rgba(0,102,255,0.3);">
            <div class="modal-header border-0">
                <h5 class="modal-title">Importar desde URL</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="import_url">
                    <div class="mb-3">
                        <label class="form-label">URL de la lista M3U</label>
                        <input type="url" name="m3u_url" class="form-control" placeholder="http://servidor.com/playlist.m3u" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Tipo de contenido</label>
                        <select name="force_type" class="form-select">
                            <option value="auto">Detectar automáticamente</option>
                            <option value="tv">Todo es TV / Canales</option>
                            <option value="movie">Todo es Películas</option>
                            <option value="series">Todo es Series</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Asignar a plan</label>
                        <select name="auto_assign_plan" class="form-select">
                            <option value="">No asignar</option>
                            <?php foreach ($plans as $p): ?>
                            <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-check">
                        <input type="checkbox" name="clear_before" class="form-check-input" id="clearBefore">
                        <label class="form-check-label text-secondary" for="clearBefore">Eliminar contenido existente</label>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Importar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Importar Texto -->
<div class="modal fade" id="importModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background: var(--dark-card); border: 1px solid rgba(0,102,255,0.3);">
            <div class="modal-header border-0">
                <h5 class="modal-title">Importar M3U</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="import">
                    <div class="mb-3">
                        <label class="form-label">Contenido M3U</label>
                        <textarea name="m3u_content" class="form-control" rows="10" placeholder="#EXTM3U..."></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Tipo de contenido</label>
                            <select name="force_type" class="form-select">
                                <option value="auto">Detectar automáticamente</option>
                                <option value="tv">Todo es TV / Canales</option>
                                <option value="movie">Todo es Películas</option>
                                <option value="series">Todo es Series</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Asignar a plan</label>
                            <select name="auto_assign_plan" class="form-select">
                                <option value="">No asignar</option>
                                <?php foreach ($plans as $p): ?>
                                <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Importar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Eliminar -->
<div class="modal fade" id="deleteAllModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="background: var(--dark-card); border: 1px solid rgba(255,23,68,0.3);">
            <div class="modal-header border-0">
                <h5 class="modal-title text-danger">Eliminar Todo</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="delete_all">
                    <p>¿Eliminar todo el contenido M3U?</p>
                    <p class="text-secondary small">Esta acción no se puede deshacer.</p>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-danger">Eliminar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Ya no se necesita la función assignPlan individual
</script>

<!-- Modal Editar Contenido -->
<div class="modal fade" id="editContentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="background: var(--dark-card); border: 1px solid rgba(29,155,240,0.3);">
            <div class="modal-header border-0">
                <h5 class="modal-title"><i class="bi bi-pencil-square me-2 text-primary"></i>Editar Contenido</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="editContentForm">
                <div class="modal-body">
                    <input type="hidden" name="action" value="edit_content">
                    <input type="hidden" name="content_id" id="edit_content_id">
                    
                    <div class="row">
                        <div class="col-md-8 mb-3">
                            <label class="form-label">Nombre</label>
                            <input type="text" name="name" id="edit_name" class="form-control" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Tipo</label>
                            <select name="type" id="edit_type" class="form-select">
                                <option value="tv">TV / Canal</option>
                                <option value="movie">Película</option>
                                <option value="series">Serie</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Grupo</label>
                            <input type="text" name="group_title" id="edit_group" class="form-control" placeholder="Ej: Deportes, Películas HD...">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Logo URL</label>
                            <input type="url" name="logo" id="edit_logo" class="form-control" placeholder="https://...">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">URL del Stream</label>
                        <input type="text" id="edit_url" class="form-control" readonly disabled>
                        <small class="text-secondary">La URL no se puede editar por seguridad</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label d-block">Asignar a Planes</label>
                        <div class="row">
                            <?php foreach ($plans as $p): ?>
                            <div class="col-md-4 mb-2">
                                <div class="form-check">
                                    <input class="form-check-input plan-checkbox" type="checkbox" name="plans[]" value="<?= $p['id'] ?>" id="plan_<?= $p['id'] ?>">
                                    <label class="form-check-label" for="plan_<?= $p['id'] ?>">
                                        <?= htmlspecialchars($p['name']) ?>
                                    </label>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                    <!-- Preview del logo -->
                    <div class="mb-3" id="logoPreviewContainer" style="display: none;">
                        <label class="form-label">Vista previa del logo</label>
                        <div class="p-3 bg-dark rounded text-center">
                            <img id="logoPreview" src="" alt="Logo" style="max-height: 80px; max-width: 200px;" onerror="this.parentElement.parentElement.style.display='none'">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i>Guardar Cambios
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openEditModal(data) {
    document.getElementById('edit_content_id').value = data.id;
    document.getElementById('edit_name').value = data.name;
    document.getElementById('edit_type').value = data.type;
    document.getElementById('edit_group').value = data.group_title || '';
    document.getElementById('edit_logo').value = data.logo || '';
    document.getElementById('edit_url').value = data.url || '';
    
    // Limpiar checkboxes de planes
    document.querySelectorAll('.plan-checkbox').forEach(cb => cb.checked = false);
    
    // Marcar planes asignados
    if (data.plans && data.plans.length > 0) {
        data.plans.forEach(planId => {
            const checkbox = document.getElementById('plan_' + planId);
            if (checkbox) checkbox.checked = true;
        });
    }
    
    // Mostrar preview del logo
    const logoPreview = document.getElementById('logoPreview');
    const logoContainer = document.getElementById('logoPreviewContainer');
    if (data.logo) {
        logoPreview.src = data.logo;
        logoContainer.style.display = 'block';
    } else {
        logoContainer.style.display = 'none';
    }
    
    // Abrir modal
    new bootstrap.Modal(document.getElementById('editContentModal')).show();
}

// Actualizar preview cuando cambia el logo
document.getElementById('edit_logo').addEventListener('input', function() {
    const logoPreview = document.getElementById('logoPreview');
    const logoContainer = document.getElementById('logoPreviewContainer');
    if (this.value) {
        logoPreview.src = this.value;
        logoContainer.style.display = 'block';
    } else {
        logoContainer.style.display = 'none';
    }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
