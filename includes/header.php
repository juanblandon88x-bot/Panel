<?php
require_once __DIR__ . '/../config/auth.php';
$currentUser = Auth::user();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?? 'SIRNET.NET' ?> - Plataforma IPTV</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --dark-bg: #0f1419;
            --dark-secondary: #15202b;
            --dark-card: #192734;
            --blue-primary: #1d9bf0;
            --blue-electric: #1da1f2;
            --blue-dark: #0a1929;
            --text-primary: #ffffff;
            --text-secondary: #8899a6;
        }
        
        * { box-sizing: border-box; }
        
        body {
            background: var(--dark-bg);
            color: var(--text-primary);
            font-family: 'Segoe UI', system-ui, sans-serif;
            min-height: 100vh;
        }
        
        /* Sidebar */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: 260px;
            height: 100vh;
            background: linear-gradient(180deg, var(--dark-secondary) 0%, var(--dark-bg) 100%);
            border-right: 1px solid rgba(29, 155, 240, 0.15);
            padding: 20px 0;
            z-index: 1000;
        }
        
        .sidebar-brand {
            padding: 20px 25px;
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--blue-electric);
            text-decoration: none;
            display: block;
            border-bottom: 1px solid rgba(255,255,255,0.08);
            margin-bottom: 20px;
        }
        
        .sidebar-nav { list-style: none; padding: 0; margin: 0; }
        
        .sidebar-nav li a {
            display: flex;
            align-items: center;
            padding: 12px 25px;
            color: var(--text-secondary);
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 3px solid transparent;
        }
        
        .sidebar-nav li a:hover,
        .sidebar-nav li a.active {
            background: rgba(29, 155, 240, 0.1);
            color: var(--blue-electric);
            border-left-color: var(--blue-electric);
        }
        
        .sidebar-nav li a i {
            margin-right: 12px;
            font-size: 1.1rem;
        }
        
        /* Main Content */
        .main-content {
            margin-left: 260px;
            padding: 30px;
            min-height: 100vh;
        }
        
        /* Cards */
        .card {
            background: var(--dark-card);
            border: 1px solid rgba(29, 155, 240, 0.15);
            border-radius: 12px;
        }
        
        .card-header {
            background: rgba(29, 155, 240, 0.08);
            border-bottom: 1px solid rgba(29, 155, 240, 0.15);
            font-weight: 600;
            color: #ffffff;
        }
        
        /* Stats Cards */
        .stat-card {
            background: linear-gradient(135deg, var(--dark-card) 0%, var(--blue-dark) 100%);
            border: 1px solid rgba(29, 161, 242, 0.2);
            border-radius: 16px;
            padding: 25px;
            transition: transform 0.3s ease;
        }
        
        .stat-card:hover { transform: translateY(-5px); }
        
        .stat-card .stat-icon {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, var(--blue-primary), var(--blue-electric));
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        
        .stat-card .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--blue-electric);
        }
        
        /* Buttons */
        .btn-primary {
            background: linear-gradient(135deg, var(--blue-primary), var(--blue-electric));
            border: none;
            padding: 10px 24px;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(29, 155, 240, 0.4);
        }
        
        .btn-outline-primary {
            border: 2px solid var(--blue-primary);
            color: var(--blue-electric);
            background: transparent;
        }
        
        .btn-outline-primary:hover {
            background: var(--blue-primary);
            color: white;
        }
        
        /* Tables */
        .table { color: var(--text-primary); }
        .table thead th {
            background: rgba(29, 155, 240, 0.15);
            border-color: rgba(29, 155, 240, 0.2);
            font-weight: 600;
            color: #ffffff;
        }
        .table td, .table th { 
            border-color: rgba(255,255,255,0.08); 
            vertical-align: middle;
            color: #e7e9ea;
        }
        .table tbody tr:hover td {
            color: #ffffff;
            background: rgba(29, 155, 240, 0.08);
        }
        .text-secondary { color: #8899a6 !important; }
        
        /* Forms */
        .form-control, .form-select {
            background: var(--dark-secondary);
            border: 1px solid rgba(29, 155, 240, 0.2);
            color: var(--text-primary);
            border-radius: 8px;
            padding: 12px 16px;
        }
        
        .form-control:focus, .form-select:focus {
            background: var(--dark-secondary);
            border-color: var(--blue-electric);
            color: var(--text-primary);
            box-shadow: 0 0 0 3px rgba(29, 161, 242, 0.2);
        }
        
        .form-label { color: var(--text-secondary); font-weight: 500; }
        
        /* Badges */
        .badge-active { background: linear-gradient(135deg, #00c853, #00e676); }
        .badge-inactive { background: linear-gradient(135deg, #ff1744, #ff5252); }
        .badge-warning { background: linear-gradient(135deg, #ff9100, #ffab40); }
        
        /* Alerts */
        .alert-success {
            background: rgba(0, 186, 124, 0.15);
            border: 1px solid rgba(0, 186, 124, 0.4);
            color: #00ba7c;
        }
        
        .alert-danger {
            background: rgba(244, 33, 46, 0.15);
            border: 1px solid rgba(244, 33, 46, 0.4);
            color: #f4212e;
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .sidebar { width: 70px; }
            .sidebar-brand span, .sidebar-nav li a span { display: none; }
            .sidebar-nav li a { justify-content: center; padding: 15px; }
            .sidebar-nav li a i { margin: 0; font-size: 1.3rem; }
            .main-content { margin-left: 70px; padding: 20px; }
        }
        
        @media (max-width: 768px) {
            .sidebar {
                position: fixed;
                bottom: 0;
                top: auto;
                left: 0;
                right: 0;
                width: 100%;
                height: 60px;
                border-right: none;
                border-top: 1px solid rgba(29, 155, 240, 0.15);
                padding: 0;
                display: flex;
                align-items: center;
                z-index: 1050;
            }
            .sidebar-brand { display: none; }
            .sidebar-nav {
                display: flex;
                width: 100%;
                justify-content: space-around;
                overflow-x: auto;
            }
            .sidebar-nav li { flex: 1; }
            .sidebar-nav li a {
                flex-direction: column;
                padding: 8px 4px;
                font-size: 10px;
                border-left: none;
                border-top: 3px solid transparent;
                text-align: center;
            }
            .sidebar-nav li a:hover,
            .sidebar-nav li a.active {
                border-left: none;
                border-top-color: var(--blue-electric);
            }
            .sidebar-nav li a i { margin: 0 0 4px 0; font-size: 1.2rem; }
            .sidebar-nav li a span { display: block; font-size: 9px; }
            .main-content {
                margin-left: 0;
                margin-bottom: 70px;
                padding: 15px;
            }
            .stat-card { padding: 15px; }
            .stat-card .stat-value { font-size: 1.5rem; }
            .stat-card .stat-icon { width: 40px; height: 40px; font-size: 1.2rem; }
            .card { border-radius: 8px; }
            .table-responsive { font-size: 14px; }
            h2 { font-size: 1.3rem; }
            .btn { padding: 8px 16px; font-size: 14px; }
            .d-flex.justify-content-between { flex-direction: column; gap: 10px; }
            .d-flex.justify-content-between .btn { width: 100%; }
        }
        
        /* Mobile menu toggle */
        .mobile-header {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 56px;
            background: var(--dark-secondary);
            border-bottom: 1px solid rgba(29, 155, 240, 0.15);
            z-index: 1040;
            padding: 0 15px;
            align-items: center;
            justify-content: space-between;
        }
        .mobile-header .brand {
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--blue-electric);
        }
        @media (max-width: 768px) {
            .mobile-header { display: flex; }
            .main-content { margin-top: 56px; }
        }
    </style>
</head>
<body>
