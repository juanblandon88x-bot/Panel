<?php
/**
 * SIRNET.NET - Página Principal
 * Redirige al login o al panel según el estado de sesión
 */

require_once __DIR__ . '/config/auth.php';

if (Auth::check()) {
    if (Auth::hasRole('user')) {
        header('Location: ' . BASE_PATH . '/user/profiles.php');
    } else {
        header('Location: ' . BASE_PATH . '/admin/index.php');
    }
} else {
    header('Location: ' . BASE_PATH . '/login.php');
}
exit;
