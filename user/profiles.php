<?php
/**
 * SIRNET.NET - Selección de Perfiles (Usuario)
 */

require_once __DIR__ . '/../config/auth.php';

if (!Auth::check() || !Auth::hasRole('user')) {
    header('Location: ' . BASE_PATH . '/login.php');
    exit;
}

$db = getDB();
$user = Auth::user();
$error = '';

// Verificar cuenta activa y no vencida
if (!$user['is_active'] || ($user['expires_at'] && strtotime($user['expires_at']) < time())) {
    session_destroy();
    header('Location: ' . BASE_PATH . '/login.php?error=expired');
    exit;
}

// Login de perfil
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['profile_id'])) {
    $profileId = (int)$_POST['profile_id'];
    $password = $_POST['profile_password'] ?? '';
    
    $result = Auth::loginProfile($profileId, $password);
    
    if (is_array($result) && isset($result['error'])) {
        $error = $result['error'];
    } elseif ($result) {
        header('Location: ' . BASE_PATH . '/user/dashboard.php');
        exit;
    } else {
        $error = 'Contraseña incorrecta';
    }
}

// Obtener perfiles
$profiles = $db->prepare("SELECT * FROM profiles WHERE user_id = ? AND is_active = 1 ORDER BY name");
$profiles->execute([$user['id']]);
$profiles = $profiles->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seleccionar Perfil - SIRNET.NET</title>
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
            background: linear-gradient(135deg, #0a0a0f 0%, #001a33 50%, #0a0a0f 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', system-ui, sans-serif;
            color: #fff;
        }
        
        .profiles-container {
            max-width: 900px;
            margin: 0 auto;
            padding: 50px 20px;
        }
        
        .brand {
            text-align: center;
            margin-bottom: 40px;
        }
        
        .brand i {
            font-size: 3rem;
            color: var(--blue-electric);
        }
        
        .brand h1 {
            color: var(--blue-electric);
            font-weight: 700;
        }
        
        .profile-card {
            background: var(--dark-card);
            border: 2px solid transparent;
            border-radius: 16px;
            padding: 30px 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .profile-card:hover {
            border-color: var(--blue-electric);
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0, 212, 255, 0.2);
        }
        
        .profile-avatar {
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, var(--blue-primary), var(--blue-electric));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 2.5rem;
        }
        
        .profile-name {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 5px;
        }
        
        .modal-content {
            background: var(--dark-card);
            border: 1px solid rgba(0, 102, 255, 0.3);
        }
        
        .form-control {
            background: rgba(10, 10, 15, 0.8);
            border: 1px solid rgba(0, 102, 255, 0.3);
            color: #fff;
            padding: 14px 20px;
            border-radius: 10px;
        }
        
        .form-control:focus {
            background: rgba(10, 10, 15, 0.9);
            border-color: var(--blue-electric);
            color: #fff;
            box-shadow: 0 0 0 3px rgba(0, 212, 255, 0.2);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--blue-primary), var(--blue-electric));
            border: none;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(0, 102, 255, 0.4);
        }
        
        .logout-link {
            position: fixed;
            top: 20px;
            right: 20px;
            color: #666;
            text-decoration: none;
        }
        
        .logout-link:hover { color: var(--blue-electric); }
        
        .alert-danger {
            background: rgba(255, 23, 68, 0.2);
            border: 1px solid rgba(255, 23, 68, 0.5);
            color: #ff5252;
            border-radius: 10px;
        }
    </style>
</head>
<body>
    <a href="<?= BASE_PATH ?>/logout.php" class="logout-link"><i class="bi bi-box-arrow-right me-1"></i>Salir</a>
    
    <div class="profiles-container">
        <div class="brand">
            <i class="bi bi-broadcast"></i>
            <h1>SIRNET.NET</h1>
            <p class="text-secondary">¿Quién está viendo?</p>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger text-center mb-4"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <?php if (empty($profiles)): ?>
            <div class="text-center">
                <i class="bi bi-person-x display-1 text-secondary"></i>
                <p class="text-secondary mt-3">No tienes perfiles activos. Contacta a tu proveedor.</p>
            </div>
        <?php else: ?>
            <div class="row g-4 justify-content-center">
                <?php foreach ($profiles as $profile): ?>
                <div class="col-6 col-md-4 col-lg-3">
                    <div class="profile-card" onclick="selectProfile(<?= $profile['id'] ?>, '<?= htmlspecialchars($profile['name']) ?>')">
                        <div class="profile-avatar">
                            <?= strtoupper(substr($profile['name'], 0, 1)) ?>
                        </div>
                        <div class="profile-name"><?= htmlspecialchars($profile['name']) ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Modal de contraseña -->
    <div class="modal fade" id="passwordModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header border-0">
                    <h5 class="modal-title">Ingresa tu contraseña</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="profile_id" id="selectedProfileId">
                        <p class="text-secondary mb-3">Perfil: <strong id="selectedProfileName"></strong></p>
                        <input type="password" name="profile_password" class="form-control" placeholder="Contraseña del perfil" required autofocus>
                    </div>
                    <div class="modal-footer border-0">
                        <button type="submit" class="btn btn-primary w-100">Continuar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function selectProfile(id, name) {
            document.getElementById('selectedProfileId').value = id;
            document.getElementById('selectedProfileName').textContent = name;
            new bootstrap.Modal(document.getElementById('passwordModal')).show();
        }
    </script>
</body>
</html>
