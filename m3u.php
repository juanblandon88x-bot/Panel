<?php
/**
 * SIRNET.NET - Generador de Playlist M3U por Perfil
 * URL: https://sirnet.net/m3u/{profile_token}
 * Optimizado para listas grandes (+100k líneas)
 */

// Aumentar límites para listas grandes
set_time_limit(300);
ini_set('memory_limit', '256M');

require_once __DIR__ . '/config/database.php';

// Obtener token de la URL
$requestUri = $_SERVER['REQUEST_URI'];
$token = '';

if (preg_match('/\/m3u\/([a-f0-9]{64})/', $requestUri, $matches)) {
    $token = $matches[1];
} elseif (isset($_GET['token'])) {
    $token = $_GET['token'];
}

if (empty($token) || strlen($token) !== 64) {
    http_response_code(400);
    die('Token inválido');
}

$db = getDB();

// Obtener perfil y validar
$stmt = $db->prepare("
    SELECT p.*, u.plan_id, u.expires_at, u.is_active as user_active,
           pl.max_connections, pl.movies_limit, pl.series_limit
    FROM profiles p
    JOIN users u ON p.user_id = u.id
    LEFT JOIN plans pl ON u.plan_id = pl.id
    WHERE p.token = ?
");
$stmt->execute([$token]);
$profile = $stmt->fetch();

// Validaciones
if (!$profile) {
    http_response_code(404);
    die('Perfil no encontrado');
}

if (!$profile['is_active']) {
    http_response_code(403);
    die('Perfil desactivado');
}

if (!$profile['user_active']) {
    http_response_code(403);
    die('Cuenta desactivada');
}

if ($profile['expires_at'] && strtotime($profile['expires_at']) < time()) {
    http_response_code(403);
    die('Suscripción vencida');
}

if (!$profile['plan_id']) {
    http_response_code(403);
    die('Sin plan asignado');
}

// Verificar conexiones activas
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';

$db->prepare("DELETE FROM active_sessions WHERE profile_id = ? AND last_activity < DATE_SUB(NOW(), INTERVAL 5 MINUTE)")->execute([$profile['id']]);

$activeConnections = $db->prepare("SELECT COUNT(DISTINCT ip_address) FROM active_sessions WHERE profile_id = ?");
$activeConnections->execute([$profile['id']]);
$currentConnections = $activeConnections->fetchColumn();

$existingSession = $db->prepare("SELECT id FROM active_sessions WHERE profile_id = ? AND ip_address = ?");
$existingSession->execute([$profile['id'], $ip]);

if (!$existingSession->fetch()) {
    if ($currentConnections >= $profile['max_connections']) {
        http_response_code(403);
        die("Límite de conexiones alcanzado ({$profile['max_connections']})");
    }
    $db->prepare("INSERT INTO active_sessions (profile_id, ip_address, user_agent) VALUES (?, ?, ?)")
        ->execute([$profile['id'], $ip, $userAgent]);
} else {
    $db->prepare("UPDATE active_sessions SET last_activity = NOW() WHERE profile_id = ? AND ip_address = ?")
        ->execute([$profile['id'], $ip]);
}

// Headers para streaming
header('Content-Type: application/x-mpegurl; charset=utf-8');
header('Content-Disposition: inline; filename="playlist.m3u"');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('X-Accel-Buffering: no');

// Desactivar buffering para streaming
if (ob_get_level()) ob_end_clean();

echo "#EXTM3U\n";
echo "# SIRNET.NET - {$profile['name']}\n";
echo "# " . date('Y-m-d H:i:s') . "\n\n";

// Flush inicial
flush();

// Usar cursor para no cargar todo en memoria
$moviesLimit = $profile['movies_limit'];
$seriesLimit = $profile['series_limit'];
$movieCount = 0;
$seriesCount = 0;

// Query con cursor - procesar fila por fila
$stmt = $db->prepare("
    SELECT c.type, c.name, c.url, c.logo, c.group_title, c.tvg_id, c.tvg_name
    FROM content c
    INNER JOIN plan_content pc ON c.id = pc.content_id
    WHERE pc.plan_id = ? AND c.is_active = 1
    ORDER BY c.type, c.group_title, c.name
", [PDO::ATTR_CURSOR => PDO::CURSOR_FWDONLY]);
$stmt->execute([$profile['plan_id']]);

$counter = 0;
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
    
    // Construir línea EXTINF
    $extinf = "#EXTINF:-1";
    
    if (!empty($item['tvg_id'])) {
        $extinf .= ' tvg-id="' . $item['tvg_id'] . '"';
    }
    if (!empty($item['tvg_name'])) {
        $extinf .= ' tvg-name="' . $item['tvg_name'] . '"';
    }
    if (!empty($item['logo'])) {
        $extinf .= ' tvg-logo="' . $item['logo'] . '"';
    }
    if (!empty($item['group_title'])) {
        $extinf .= ' group-title="' . $item['group_title'] . '"';
    }
    
    $extinf .= ',' . $item['name'];
    
    echo $extinf . "\n" . $item['url'] . "\n";
    
    // Flush cada 500 items para no acumular en buffer
    $counter++;
    if ($counter % 500 === 0) {
        flush();
    }
}

$stmt->closeCursor();
