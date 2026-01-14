<?php
$currentPage = basename($_SERVER['PHP_SELF'], '.php');
$base = BASE_PATH;
?>
<!-- Mobile Header -->
<div class="mobile-header">
    <span class="brand"><i class="bi bi-broadcast"></i> SIRNET</span>
    <span class="text-secondary"><?= htmlspecialchars(Auth::user()['email'] ?? '') ?></span>
</div>

<aside class="sidebar">
    <a href="<?= $base ?>/admin/" class="sidebar-brand">
        <i class="bi bi-broadcast"></i> <span>SIRNET.NET</span>
    </a>
    
    <ul class="sidebar-nav">
        <li>
            <a href="<?= $base ?>/admin/index.php" class="<?= $currentPage === 'index' ? 'active' : '' ?>" title="Dashboard">
                <i class="bi bi-speedometer2"></i> <span>Dashboard</span>
            </a>
        </li>
        
        <?php if (Auth::canManage()): ?>
        <li>
            <a href="<?= $base ?>/admin/users.php" class="<?= $currentPage === 'users' ? 'active' : '' ?>" title="Usuarios">
                <i class="bi bi-person-badge"></i> <span>Usuarios</span>
            </a>
        </li>
        <li>
            <a href="<?= $base ?>/admin/sales.php" class="<?= $currentPage === 'sales' ? 'active' : '' ?>" title="Ventas">
                <i class="bi bi-cart3"></i> <span>Ventas</span>
            </a>
        </li>
        <li>
            <a href="<?= $base ?>/admin/reports.php" class="<?= $currentPage === 'reports' ? 'active' : '' ?>" title="Reportes">
                <i class="bi bi-bar-chart-line"></i> <span>Reportes</span>
            </a>
        </li>
        <?php endif; ?>
        
        <?php if (Auth::hasRole('admin')): ?>
        <li class="d-none d-md-block">
            <a href="<?= $base ?>/admin/resellers.php" class="<?= $currentPage === 'resellers' ? 'active' : '' ?>">
                <i class="bi bi-people"></i> <span>Revendedores</span>
            </a>
        </li>
        <li class="d-none d-md-block">
            <a href="<?= $base ?>/admin/credits.php" class="<?= $currentPage === 'credits' ? 'active' : '' ?>">
                <i class="bi bi-coin"></i> <span>Créditos</span>
            </a>
        </li>
        <li class="d-none d-md-block">
            <a href="<?= $base ?>/admin/content.php" class="<?= $currentPage === 'content' ? 'active' : '' ?>">
                <i class="bi bi-collection-play"></i> <span>Contenido</span>
            </a>
        </li>
        <li class="d-none d-md-block">
            <a href="<?= $base ?>/admin/plans.php" class="<?= $currentPage === 'plans' ? 'active' : '' ?>">
                <i class="bi bi-box"></i> <span>Planes</span>
            </a>
        </li>
        <?php endif; ?>
        
        <li>
            <a href="<?= $base ?>/admin/profile.php" class="<?= $currentPage === 'profile' ? 'active' : '' ?>" title="Cuenta">
                <i class="bi bi-gear"></i> <span>Cuenta</span>
            </a>
        </li>
        <li>
            <a href="<?= $base ?>/logout.php" title="Salir">
                <i class="bi bi-box-arrow-right"></i> <span>Salir</span>
            </a>
        </li>
    </ul>
</aside>
