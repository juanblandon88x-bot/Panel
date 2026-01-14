<?php
/**
 * SIRNET.NET - Dashboard de Usuario
 */

require_once __DIR__ . '/../config/auth.php';

if (!Auth::check() || !isset($_SESSION['profile_id'])) {
    header('Location: ' . BASE_PATH . '/user/profiles.php');
    exit;
}

$db = getDB();
$user = Auth::user();

// Obtener perfil actual
$profile = $db->prepare("SELECT * FROM profiles WHERE id = ?");
$profile->execute([$_SESSION['profile_id']]);
$profile = $profile->fetch();

if (!$profile) {
    unset($_SESSION['profile_id']);
    header('Location: ' . BASE_PATH . '/user/profiles.php');
    exit;
}

// Obtener plan
$plan = $db->prepare("SELECT * FROM plans WHERE id = ?");
$plan->execute([$user['plan_id']]);
$plan = $plan->fetch();

// Días restantes
$daysLeft = null;
if ($user['expires_at']) {
    $daysLeft = max(0, ceil((strtotime($user['expires_at']) - time()) / 86400));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Cuenta - SIRNET.NET</title>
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
        
        .navbar-brand {
            color: var(--blue-electric) !important;
            font-weight: 700;
        }
        
        .container { max-width: 1000px; }
        
        .card {
            background: var(--dark-card);
            border: 1px solid rgba(0, 102, 255, 0.2);
            border-radius: 16px;
        }
        
        .card-header {
            background: rgba(0, 102, 255, 0.1);
            border-bottom: 1px solid rgba(0, 102, 255, 0.2);
        }
        
        .stat-box {
            background: linear-gradient(135deg, var(--dark-card) 0%, #001a33 100%);
            border: 1px solid rgba(0, 212, 255, 0.3);
            border-radius: 12px;
            padding: 20px;
            text-align: center;
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--blue-electric);
        }
        
        .m3u-url {
            background: rgba(0, 102, 255, 0.1);
            border: 1px solid rgba(0, 102, 255, 0.3);
            border-radius: 10px;
            padding: 15px;
            word-break: break-all;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--blue-primary), var(--blue-electric));
            border: none;
        }
        
        .btn-outline-primary {
            border-color: var(--blue-primary);
            color: var(--blue-electric);
        }
        
        .btn-outline-primary:hover {
            background: var(--blue-primary);
            color: #fff;
        }
        
        .progress {
            background: rgba(255,255,255,0.1);
            height: 8px;
            border-radius: 4px;
        }
        
        .progress-bar {
            background: linear-gradient(90deg, var(--blue-primary), var(--blue-electric));
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-dark">
        <div class="container">
            <a class="navbar-brand" href="#"><i class="bi bi-broadcast me-2"></i>SIRNET.NET</a>
            <div class="d-flex align-items-center">
                <span class="text-secondary me-3"><?= htmlspecialchars($profile['name']) ?></span>
                <a href="<?= BASE_PATH ?>/user/dashboard.php" class="btn btn-sm btn-outline-secondary me-2">Mi Cuenta</a>
                <a href="<?= BASE_PATH ?>/user/content.php" class="btn btn-sm btn-outline-info me-2">Catálogo</a>
                <a href="<?= BASE_PATH ?>/user/profiles.php" class="btn btn-sm btn-outline-secondary me-2">Cambiar perfil</a>
                <a href="<?= BASE_PATH ?>/logout.php" class="btn btn-sm btn-outline-danger">Salir</a>
            </div>
        </div>
    </nav>
    
    <div class="container py-5">
        <h2 class="mb-4">Hola, <?= htmlspecialchars($profile['full_name']) ?></h2>
        
        <!-- Estado de suscripción -->
        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="stat-box">
                    <i class="bi bi-box text-info" style="font-size: 2rem;"></i>
                    <div class="stat-value mt-2"><?= htmlspecialchars($plan['name'] ?? 'Sin plan') ?></div>
                    <small class="text-secondary">Tu plan actual</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-box">
                    <i class="bi bi-calendar-check text-success" style="font-size: 2rem;"></i>
                    <div class="stat-value mt-2"><?= $daysLeft !== null ? $daysLeft : '∞' ?></div>
                    <small class="text-secondary">Días restantes</small>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-box">
                    <i class="bi bi-display text-warning" style="font-size: 2rem;"></i>
                    <div class="stat-value mt-2"><?= $plan['max_connections'] ?? 1 ?></div>
                    <small class="text-secondary">Conexiones permitidas</small>
                </div>
            </div>
        </div>
        
        <?php if ($daysLeft !== null && $daysLeft <= 7): ?>
        <div class="alert" style="background: rgba(255, 145, 0, 0.2); border: 1px solid rgba(255, 145, 0, 0.5); color: #ffab40;">
            <i class="bi bi-exclamation-triangle me-2"></i>
            Tu suscripción vence el <?= $user['expires_at'] ?>. Contacta a tu proveedor para renovar.
        </div>
        <?php endif; ?>
        
        <!-- URL M3U -->
        <div class="card mb-4">
            <div class="card-header py-3">
                <i class="bi bi-link-45deg me-2"></i>Tu URL de Playlist M3U
            </div>
            <div class="card-body">
                <p class="text-secondary mb-3">Usa esta URL en tu reproductor IPTV favorito (VLC, IPTV Smarters, etc.)</p>
                <div class="m3u-url mb-3">
                    <code id="m3uUrl"><?= SITE_URL ?>/m3u/<?= $profile['token'] ?></code>
                </div>
                <button class="btn btn-primary" onclick="copyUrl()">
                    <i class="bi bi-clipboard me-2"></i>Copiar URL
                </button>
            </div>
        </div>
        
        <!-- Información del plan -->
        <?php if ($plan): ?>
        <div class="card">
            <div class="card-header py-3">
                <i class="bi bi-info-circle me-2"></i>Detalles de tu Plan
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <ul class="list-unstyled">
                            <li class="mb-3">
                                <i class="bi bi-tv text-info me-2"></i>
                                Canales de TV incluidos
                            </li>
                            <li class="mb-3">
                                <i class="bi bi-film text-warning me-2"></i>
                                <?= $plan['movies_limit'] ? number_format($plan['movies_limit']) . ' películas' : 'Películas ilimitadas' ?>
                            </li>
                            <li class="mb-3">
                                <i class="bi bi-collection-play text-success me-2"></i>
                                <?= $plan['series_limit'] ? number_format($plan['series_limit']) . ' series' : 'Series ilimitadas' ?>
                            </li>
                        </ul>
                    </div>
                    <div class="col-md-6">
                        <p class="text-secondary"><?= htmlspecialchars($plan['description'] ?? '') ?></p>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <script>
        function copyUrl() {
            const url = document.getElementById('m3uUrl').textContent;
            navigator.clipboard.writeText(url).then(() => {
                alert('URL copiada al portapapeles');
            });
        }
    </script>
</body>
</html>
