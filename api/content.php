<?php
/**
 * SIRNET.NET - API de Contenido para el Panel de Streaming
 * Devuelve contenido en formato JSON para la app React
 */

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../config/database.php';

$db = getDB();
$token = $_GET['token'] ?? '';

// Validar token
if (empty($token) || strlen($token) !== 64) {
    http_response_code(400);
    echo json_encode(['error' => 'Token inválido']);
    exit;
}

$stmt = $db->prepare("
    SELECT p.*, u.plan_id, u.expires_at, u.is_active as user_active,
           pl.movies_limit, pl.series_limit, pl.name as plan_name
    FROM profiles p
    JOIN users u ON p.user_id = u.id
    LEFT JOIN plans pl ON u.plan_id = pl.id
    WHERE p.token = ?
");
$stmt->execute([$token]);
$profile = $stmt->fetch();

if (!$profile) {
    http_response_code(404);
    echo json_encode(['error' => 'Perfil no encontrado']);
    exit;
}

if (!$profile['is_active'] || !$profile['user_active']) {
    http_response_code(403);
    echo json_encode(['error' => 'Cuenta desactivada']);
    exit;
}

if ($profile['expires_at'] && strtotime($profile['expires_at']) < time()) {
    http_response_code(403);
    echo json_encode(['error' => 'Suscripción vencida']);
    exit;
}

if (!$profile['plan_id']) {
    http_response_code(403);
    echo json_encode(['error' => 'Sin plan asignado']);
    exit;
}

// Filtros opcionales
$type = $_GET['type'] ?? ''; // tv, movie, series
$search = $_GET['search'] ?? '';
$group = $_GET['group'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = min(100, max(10, (int)($_GET['limit'] ?? 50)));
$offset = ($page - 1) * $limit;

// Construir query
$where = "WHERE pc.plan_id = ? AND c.is_active = 1";
$params = [$profile['plan_id']];

if ($type) {
    $where .= " AND c.type = ?";
    $params[] = $type;
}

if ($search) {
    $where .= " AND (c.name LIKE ? OR c.group_title LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

if ($group) {
    $where .= " AND c.group_title = ?";
    $params[] = $group;
}

// Contar total
$countStmt = $db->prepare("SELECT COUNT(*) FROM content c INNER JOIN plan_content pc ON c.id = pc.content_id {$where}");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();

// Obtener contenido
$stmt = $db->prepare("
    SELECT c.id, c.type, c.name, c.url, c.logo, c.group_title, c.tvg_id, c.tvg_name
    FROM content c
    INNER JOIN plan_content pc ON c.id = pc.content_id
    {$where}
    ORDER BY c.type, c.group_title, c.name
    LIMIT {$limit} OFFSET {$offset}
");
$stmt->execute($params);
$content = $stmt->fetchAll();

// Obtener grupos disponibles
$groupsStmt = $db->prepare("
    SELECT DISTINCT c.group_title, c.type, COUNT(*) as count
    FROM content c
    INNER JOIN plan_content pc ON c.id = pc.content_id
    WHERE pc.plan_id = ? AND c.is_active = 1 AND c.group_title IS NOT NULL
    GROUP BY c.group_title, c.type
    ORDER BY c.type, c.group_title
");
$groupsStmt->execute([$profile['plan_id']]);
$groups = $groupsStmt->fetchAll();

// Estadísticas
$statsStmt = $db->prepare("
    SELECT c.type, COUNT(*) as count
    FROM content c
    INNER JOIN plan_content pc ON c.id = pc.content_id
    WHERE pc.plan_id = ? AND c.is_active = 1
    GROUP BY c.type
");
$statsStmt->execute([$profile['plan_id']]);
$stats = $statsStmt->fetchAll(PDO::FETCH_KEY_PAIR);

echo json_encode([
    'success' => true,
    'profile' => [
        'name' => $profile['name'],
        'plan' => $profile['plan_name'],
        'expires_at' => $profile['expires_at']
    ],
    'stats' => [
        'tv' => (int)($stats['tv'] ?? 0),
        'movies' => (int)($stats['movie'] ?? 0),
        'series' => (int)($stats['series'] ?? 0),
        'total' => array_sum($stats)
    ],
    'groups' => $groups,
    'content' => $content,
    'pagination' => [
        'page' => $page,
        'limit' => $limit,
        'total' => (int)$total,
        'pages' => ceil($total / $limit)
    ]
]);
