# SIRNET.NET - Plataforma IPTV

Sistema de gestión IPTV completo en PHP 8 + MySQL, listo para hosting compartido (cPanel).

## 🚀 Instalación

### 1. Subir archivos
Sube toda la carpeta `sirnet` a tu hosting (public_html o el directorio raíz).

### 2. Crear base de datos
1. En cPanel, crea una base de datos MySQL
2. Crea un usuario y asígnalo a la base de datos
3. Importa el archivo `database/schema.sql`

### 3. Configurar conexión
Edita `config/database.php`:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'tu_base_de_datos');
define('DB_USER', 'tu_usuario');
define('DB_PASS', 'tu_contraseña');

// Configuración SMTP (Gmail)
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'tu_email@gmail.com');
define('SMTP_PASS', 'tu_app_password'); // Contraseña de aplicación de Google
define('SMTP_FROM', 'noreply@sirnet.net');

// URL del sitio
define('SITE_URL', 'https://tudominio.com');
```

### 4. Configurar Cron Job
En cPanel > Cron Jobs, agrega:
```
0 8 * * * php /home/usuario/public_html/cron/check_expiry.php
```
Esto verificará vencimientos y enviará notificaciones diariamente a las 8 AM.

## 🔐 Acceso Inicial

- **URL:** https://tudominio.com/login.php
- **Email:** admin@sirnet.net
- **Contraseña:** Admin123

⚠️ **Cambia la contraseña inmediatamente después del primer acceso.**

## 📋 Estructura del Sistema

### Roles
- **Administrador:** Acceso total, gestión de revendedores, créditos, contenido M3U
- **Revendedor:** Crear usuarios, asignar planes, usar créditos
- **Usuario:** Acceso a perfiles y contenido

### Sistema de Créditos
| Plan | Precio COP | Créditos |
|------|-----------|----------|
| Básico | $18.000 | 2 |
| Standard | $29.000 | 3 |
| Premium | $50.000 | 5 |

### Perfiles
- Cada cuenta puede tener hasta 5 perfiles
- Cada perfil tiene su propia contraseña
- URL M3U única por perfil

## 📡 Importar Lista M3U

1. Ve a **Admin > Contenido M3U**
2. Click en **Importar M3U**
3. Pega el contenido de tu archivo M3U
4. El sistema clasificará automáticamente:
   - TV (canales)
   - Películas (group-title contiene "pelicul" o "movie")
   - Series (group-title contiene "serie")

## 🔗 URL de Playlist

Cada perfil tiene una URL única:
```
https://tudominio.com/m3u/{token_del_perfil}
```

Esta URL valida:
- Perfil activo
- Cuenta activa
- Plan vigente
- Conexiones permitidas

## 📁 Estructura de Carpetas

```
sirnet/
├── admin/           # Panel administrativo
├── config/          # Configuración
├── cron/            # Tareas programadas
├── database/        # Script SQL
├── includes/        # Componentes compartidos
├── user/            # Panel de usuario
├── .htaccess        # Configuración Apache
├── index.php        # Redirección principal
├── login.php        # Login
├── logout.php       # Cerrar sesión
└── m3u.php          # Generador de playlist
```

## 🛡️ Seguridad

- Contraseñas hasheadas con bcrypt
- Protección CSRF en formularios
- Validación de sesiones
- Control de conexiones simultáneas
- Logs de auditoría

## 📧 Notificaciones

El sistema envía correos automáticos 3 días antes del vencimiento al Gmail registrado en cada perfil.

Para usar Gmail SMTP:
1. Activa verificación en 2 pasos en tu cuenta Google
2. Genera una "Contraseña de aplicación"
3. Usa esa contraseña en `SMTP_PASS`

## 🎨 Personalización

Los colores y estilos están en `includes/header.php`. Variables CSS principales:
```css
--dark-bg: #0a0a0f;
--dark-card: #1a1a2e;
--blue-primary: #0066ff;
--blue-electric: #00d4ff;
```

---

**SIRNET.NET** - Plataforma IPTV Premium
