<?php
/**
 * SIRNET - Proxy para streams IPTV
 * Soluciona problemas de CORS y permite reproducir streams en navegadores web
 */

// Headers CORS
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS');
header('Access-Control-Allow-Headers: Range, Content-Type, Accept');
header('Access-Control-Expose-Headers: Content-Length, Content-Range, Accept-Ranges');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$url = $_GET['url'] ?? '';

if (empty($url)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'URL requerida']);
    exit;
}

// Decodificar URL
$url = urldecode($url);

// Validar que sea una URL válida
if (!filter_var($url, FILTER_VALIDATE_URL)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'URL inválida']);
    exit;
}

// Detectar tipo de contenido basado en la URL
$contentType = 'application/octet-stream';
$urlLower = strtolower($url);

if (strpos($urlLower, '.m3u8') !== false) {
    $contentType = 'application/vnd.apple.mpegurl';
} elseif (strpos($urlLower, '.ts') !== false) {
    $contentType = 'video/mp2t';
} elseif (strpos($urlLower, '.mp4') !== false) {
    $contentType = 'video/mp4';
} elseif (strpos($urlLower, '.mkv') !== false) {
    $contentType = 'video/x-matroska';
} elseif (strpos($urlLower, '.webm') !== false) {
    $contentType = 'video/webm';
}

// Configurar cURL
$ch = curl_init();

$headers = [
    'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
    'Accept: */*',
    'Accept-Language: es-ES,es;q=0.9,en;q=0.8',
    'Connection: keep-alive',
];

// Manejar Range requests para seeking en videos
$rangeHeader = isset($_SERVER['HTTP_RANGE']) ? $_SERVER['HTTP_RANGE'] : null;
if ($rangeHeader) {
    $headers[] = 'Range: ' . $rangeHeader;
}

curl_setopt_array($ch, [
    CURLOPT_URL => $url,
    CURLOPT_RETURNTRANSFER => false,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS => 10,
    CURLOPT_TIMEOUT => 0, // Sin timeout para streams
    CURLOPT_CONNECTTIMEOUT => 30,
    CURLOPT_HTTPHEADER => $headers,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false,
    CURLOPT_BUFFERSIZE => 8192,
    CURLOPT_HEADERFUNCTION => function($curl, $header) use (&$contentType) {
        $len = strlen($header);
        $header = explode(':', $header, 2);
        
        if (count($header) < 2) return $len;
        
        $name = strtolower(trim($header[0]));
        $value = trim($header[1]);
        
        // Pasar headers importantes al cliente
        switch ($name) {
            case 'content-type':
                $contentType = $value;
                header("Content-Type: $value");
                break;
            case 'content-length':
                header("Content-Length: $value");
                break;
            case 'content-range':
                header("Content-Range: $value");
                http_response_code(206);
                break;
            case 'accept-ranges':
                header("Accept-Ranges: $value");
                break;
        }
        
        return $len;
    },
    CURLOPT_WRITEFUNCTION => function($curl, $data) {
        echo $data;
        flush();
        return strlen($data);
    },
]);

// Si no se estableció Content-Type por el servidor remoto, usar el detectado
header("Content-Type: $contentType");
header("Accept-Ranges: bytes");

// Ejecutar
$result = curl_exec($ch);

if ($result === false) {
    $error = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    // Si ya enviamos datos, no podemos enviar error JSON
    if (headers_sent()) {
        exit;
    }
    
    http_response_code($httpCode ?: 500);
    header('Content-Type: application/json');
    echo json_encode(['error' => $error ?: 'Error al obtener el stream']);
    exit;
}

curl_close($ch);
