<?php
/**
 * SIRNET.NET - API de Playlist para la Web de Streaming
 * Genera el M3U según el token del perfil
 */

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../config/database.php';

$token = $_GET['token'] ?? '';

if (empty($token) || strlen($token) !== 64) {
    header('Content-Type: application/json');
    http_response_code(400);
    echo json_encode(['error' => 'Token inválido']);
    exit;
}

$db = getDB();

// Obtener perfil y validar
$stmt = $db->prepare("
    SELECT p.*, u.plan_id, u.expires_at, u.is_active as user_active,
           pl.max_connections, pl.movies_limit, pl.series_limit, pl.name as plan_name
    FROM profiles p
    JOIN users u ON p.user_id = u.id
    LEFT JOIN plans pl ON u.plan_id = pl.id
    WHERE p.token = ?
");
$stmt->execute([$token]);
$profile = $stmt->fetch();

if (!$profile) {
    header('Content-Type: application/json');
    http_response_code(404);
    echo json_encode(['error' => 'Perfil no encontrado']);
    exit;
}

if (!$profile['is_active'] || !$profile['user_active']) {
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode(['error' => 'Cuenta desactivada']);
    exit;
}

if ($profile['expires_at'] && strtotime($profile['expires_at']) < time()) {
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode(['error' => 'Suscripción vencida']);
    exit;
}

if (!$profile['plan_id']) {
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode(['error' => 'Sin plan asignado']);
    exit;
}

// Generar M3U
header('Content-Type: application/x-mpegurl; charset=utf-8');
header('Content-Disposition: inline; filename="playlist.m3u"');

echo "#EXTM3U\n";
echo "# SIRNET.NET - {$profile['name']} ({$profile['plan_name']})\n\n";

// Obtener contenido del plan
$moviesLimit = $profile['movies_limit'];
$seriesLimit = $profile['series_limit'];
$movieCount = 0;
$seriesCount = 0;

$stmt = $db->prepare("
    SELECT c.type, c.name, c.url, c.logo, c.group_title, c.tvg_id, c.tvg_name
    FROM content c
    INNER JOIN plan_content pc ON c.id = pc.content_id
    WHERE pc.plan_id = ? AND c.is_active = 1
    ORDER BY c.type, c.group_title, c.name
");
$stmt->execute([$profile['plan_id']]);

while ($item = $stmt->fetch(PDO::FETCH_ASSOC)) {
    // Aplicar límites
    if ($item['type'] === 'movie' && $moviesLimit !== null) {
        if ($movieCount >= $moviesLimit) continue;
        $movieCount++;
    }
    if ($item['type'] === 'series' && $seriesLimit !== null) {
        if ($seriesCount >= $seriesLimit) continue;
        $seriesCount++;
    }
    
    $extinf = "#EXTINF:-1";
    if (!empty($item['tvg_id'])) $extinf .= ' tvg-id="' . $item['tvg_id'] . '"';
    if (!empty($item['tvg_name'])) $extinf .= ' tvg-name="' . $item['tvg_name'] . '"';
    if (!empty($item['logo'])) $extinf .= ' tvg-logo="' . $item['logo'] . '"';
    if (!empty($item['group_title'])) $extinf .= ' group-title="' . $item['group_title'] . '"';
    $extinf .= ',' . $item['name'];
    
    echo $extinf . "\n" . $item['url'] . "\n";
}
