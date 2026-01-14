-- =====================================================
-- SIRNET.NET - Base de Datos IPTV
-- Script SQL Completo
-- =====================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Tabla de Planes
CREATE TABLE IF NOT EXISTS `plans` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL,
    `price` DECIMAL(10,2) NOT NULL,
    `credits_cost` INT NOT NULL,
    `max_connections` INT DEFAULT 1,
    `tv_channels` TINYINT(1) DEFAULT 1,
    `movies_limit` INT DEFAULT NULL,
    `series_limit` INT DEFAULT NULL,
    `description` TEXT,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tabla de Usuarios (Admin, Revendedor, Usuario)
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `email` VARCHAR(255) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `role` ENUM('admin', 'reseller', 'user') NOT NULL DEFAULT 'user',
    `credits` INT DEFAULT 0,
    `created_by` INT DEFAULT NULL,
    `plan_id` INT DEFAULT NULL,
    `expires_at` DATE DEFAULT NULL,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`plan_id`) REFERENCES `plans`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tabla de Perfiles (hasta 5 por cuenta)
CREATE TABLE IF NOT EXISTS `profiles` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(255) NOT NULL,
    `cedula` VARCHAR(20) DEFAULT NULL,
    `phone` VARCHAR(20) DEFAULT NULL,
    `gmail` VARCHAR(255) DEFAULT NULL,
    `token` VARCHAR(64) NOT NULL UNIQUE,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Tabla de Contenido M3U
CREATE TABLE IF NOT EXISTS `content` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `type` ENUM('tv', 'movie', 'series') NOT NULL,
    `name` VARCHAR(255) NOT NULL,
    `url` TEXT NOT NULL,
    `logo` VARCHAR(500) DEFAULT NULL,
    `group_title` VARCHAR(100) DEFAULT NULL,
    `tvg_id` VARCHAR(100) DEFAULT NULL,
    `tvg_name` VARCHAR(255) DEFAULT NULL,
    `is_active` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Contenido asignado por plan
CREATE TABLE IF NOT EXISTS `plan_content` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `plan_id` INT NOT NULL,
    `content_id` INT NOT NULL,
    FOREIGN KEY (`plan_id`) REFERENCES `plans`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`content_id`) REFERENCES `content`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `unique_plan_content` (`plan_id`, `content_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Historial de créditos
CREATE TABLE IF NOT EXISTS `credit_history` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `amount` INT NOT NULL,
    `type` ENUM('add', 'subtract') NOT NULL,
    `description` VARCHAR(255) DEFAULT NULL,
    `created_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Logs de auditoría
CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT DEFAULT NULL,
    `action` VARCHAR(100) NOT NULL,
    `description` TEXT,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Historial de notificaciones
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `profile_id` INT NOT NULL,
    `type` VARCHAR(50) NOT NULL,
    `message` TEXT,
    `sent_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `status` ENUM('sent', 'failed') DEFAULT 'sent',
    FOREIGN KEY (`profile_id`) REFERENCES `profiles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sesiones activas (control de conexiones)
CREATE TABLE IF NOT EXISTS `active_sessions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `profile_id` INT NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `user_agent` VARCHAR(255) DEFAULT NULL,
    `last_activity` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`profile_id`) REFERENCES `profiles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- DATOS INICIALES
-- =====================================================

-- Planes predeterminados
INSERT INTO `plans` (`name`, `price`, `credits_cost`, `max_connections`, `tv_channels`, `movies_limit`, `series_limit`, `description`) VALUES
('Básico', 18000.00, 2, 1, 1, 90, 50, '120 canales + Win Sports + 90 películas + 50 series, 1 conexión'),
('Standard', 29000.00, 3, 2, 1, 200, 120, '240 canales + Win Sports/Win+ + 200 películas + 120 series, 2 conexiones'),
('Premium', 50000.00, 5, 4, 1, NULL, NULL, 'Todo el contenido sin límites, 4 conexiones');

-- Usuario administrador (password: Admin123)
INSERT INTO `users` (`email`, `password`, `role`, `credits`, `is_active`) VALUES
('admin@sirnet.net', '$2y$10$8K1p/a0dL1LXMIgoEDFrwOfMQkLgpLeWn0H25jObwroHtBxIc3.3e', 'admin', 0, 1);

SET FOREIGN_KEY_CHECKS = 1;


-- =====================================================
-- TABLAS ADICIONALES
-- =====================================================

-- Favoritos por perfil
CREATE TABLE IF NOT EXISTS `favorites` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `profile_id` INT NOT NULL,
    `content_id` INT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`profile_id`) REFERENCES `profiles`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`content_id`) REFERENCES `content`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `unique_favorite` (`profile_id`, `content_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Notas internas de usuarios
CREATE TABLE IF NOT EXISTS `user_notes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `note` TEXT NOT NULL,
    `created_by` INT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Historial de visualización
CREATE TABLE IF NOT EXISTS `watch_history` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `profile_id` INT NOT NULL,
    `content_id` INT NOT NULL,
    `watched_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`profile_id`) REFERENCES `profiles`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`content_id`) REFERENCES `content`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Mensajes/Anuncios del sistema
CREATE TABLE IF NOT EXISTS `announcements` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `message` TEXT NOT NULL,
    `type` ENUM('info', 'warning', 'success', 'danger') DEFAULT 'info',
    `target` ENUM('all', 'users', 'resellers') DEFAULT 'all',
    `is_active` TINYINT(1) DEFAULT 1,
    `created_by` INT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `expires_at` DATE DEFAULT NULL,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================
-- TABLAS PARA STREAMING APP
-- =====================================================

-- Configuración del sistema (URL M3U, etc)
CREATE TABLE IF NOT EXISTS `settings` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `key_name` VARCHAR(100) NOT NULL UNIQUE,
    `value` TEXT,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insertar configuración inicial
INSERT INTO `settings` (`key_name`, `value`) VALUES
('m3u_url', ''),
('m3u_last_sync', NULL),
('app_name', 'SIRNET Streaming'),
('app_logo', '/logo.png')
ON DUPLICATE KEY UPDATE `key_name` = `key_name`;

-- Progreso de visualización (para continuar viendo)
CREATE TABLE IF NOT EXISTS `watch_progress` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `profile_id` INT NOT NULL,
    `content_url` VARCHAR(500) NOT NULL,
    `content_name` VARCHAR(255) NOT NULL,
    `content_logo` VARCHAR(500) DEFAULT NULL,
    `content_type` VARCHAR(50) DEFAULT 'movie',
    `progress_seconds` INT DEFAULT 0,
    `duration_seconds` INT DEFAULT 0,
    `completed` TINYINT(1) DEFAULT 0,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`profile_id`) REFERENCES `profiles`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `unique_progress` (`profile_id`, `content_url`(255))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Favoritos por URL (para contenido M3U dinámico)
CREATE TABLE IF NOT EXISTS `profile_favorites` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `profile_id` INT NOT NULL,
    `content_url` VARCHAR(500) NOT NULL,
    `content_name` VARCHAR(255) NOT NULL,
    `content_logo` VARCHAR(500) DEFAULT NULL,
    `content_type` VARCHAR(50) DEFAULT 'live',
    `content_group` VARCHAR(100) DEFAULT 'General',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`profile_id`) REFERENCES `profiles`(`id`) ON DELETE CASCADE,
    UNIQUE KEY `unique_fav` (`profile_id`, `content_url`(255))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Historial de visualización por URL
CREATE TABLE IF NOT EXISTS `profile_history` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `profile_id` INT NOT NULL,
    `content_url` VARCHAR(500) NOT NULL,
    `content_name` VARCHAR(255) NOT NULL,
    `content_logo` VARCHAR(500) DEFAULT NULL,
    `content_type` VARCHAR(50) DEFAULT 'live',
    `watched_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`profile_id`) REFERENCES `profiles`(`id`) ON DELETE CASCADE,
    INDEX `idx_profile_watched` (`profile_id`, `watched_at` DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
