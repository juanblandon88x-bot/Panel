<?php
/**
 * SIRNET.NET - Login Principal
 */

require_once __DIR__ . '/config/auth.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($email) || empty($password)) {
        $error = 'Por favor ingresa email y contraseña';
    } else {
        $user = Auth::login($email, $password);
        if ($user) {
            if ($user['role'] === 'user') {
                header('Location: user/profiles.php');
            } else {
                header('Location: admin/index.php');
            }
            exit;
        } else {
            $error = 'Credenciales incorrectas o cuenta desactivada';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - SIRNET.NET</title>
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
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', system-ui, sans-serif;
        }
        
        .login-container {
            width: 100%;
            max-width: 420px;
            padding: 20px;
        }
        
        .login-card {
            background: rgba(26, 26, 46, 0.95);
            border: 1px solid rgba(0, 102, 255, 0.3);
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 20px 60px rgba(0, 102, 255, 0.2);
        }
        
        .login-logo {
            text-align: center;
            margin-bottom: 30px;
        }
        
        .login-logo i {
            font-size: 4rem;
            background: linear-gradient(135deg, var(--blue-primary), var(--blue-electric));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .login-logo h1 {
            color: var(--blue-electric);
            font-weight: 700;
            margin-top: 10px;
        }
        
        .form-control {
            background: rgba(10, 10, 15, 0.8);
            border: 1px solid rgba(0, 102, 255, 0.3);
            color: #fff;
            padding: 14px 20px;
            border-radius: 10px;
            font-size: 1rem;
        }
        
        .form-control:focus {
            background: rgba(10, 10, 15, 0.9);
            border-color: var(--blue-electric);
            color: #fff;
            box-shadow: 0 0 0 3px rgba(0, 212, 255, 0.2);
        }
        
        .form-control::placeholder { color: #666; }
        
        .btn-login {
            background: linear-gradient(135deg, var(--blue-primary), var(--blue-electric));
            border: none;
            padding: 14px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 1.1rem;
            width: 100%;
            color: #fff;
            transition: all 0.3s ease;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(0, 102, 255, 0.4);
        }
        
        .alert-danger {
            background: rgba(255, 23, 68, 0.2);
            border: 1px solid rgba(255, 23, 68, 0.5);
            color: #ff5252;
            border-radius: 10px;
        }
        
        .input-group-text {
            background: rgba(0, 102, 255, 0.2);
            border: 1px solid rgba(0, 102, 255, 0.3);
            border-right: none;
            color: var(--blue-electric);
        }
        
        .form-control.with-icon { border-left: none; }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="login-logo">
                <i class="bi bi-broadcast"></i>
                <h1>SIRNET.NET</h1>
                <p class="text-secondary">Plataforma IPTV Premium</p>
            </div>
            
            <?php if ($error): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="mb-3">
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                        <input type="email" name="email" class="form-control with-icon" 
                               placeholder="Email" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                    </div>
                </div>
                
                <div class="mb-4">
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" name="password" class="form-control with-icon" 
                               placeholder="Contraseña" required>
                    </div>
                </div>
                
                <button type="submit" class="btn btn-login">
                    <i class="bi bi-box-arrow-in-right me-2"></i>Iniciar Sesión
                </button>
            </form>
        </div>
    </div>
</body>
</html>
