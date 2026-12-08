# Sistema Web de Gestión de Gimnasio (GYM & Fitness Center)

Aplicación web para la administración operativa de un gimnasio y portal de autoservicio para sus socios, desarrollada para la materia **Desarrollo e Implementación de Sistemas** en el **Tecnológico Superior de Jalisco (TSJ)**.

- **Autor:** Ulises Martin Ramirez
- **Fecha de entrega:** 05-12-2026
- **Repositorio:** `https://github.com/Ulises-Mt/Control-de-Gimnasio.git`

---

## Funcionalidades principales

### Panel de Administración (`pages/admin/`)
- **Inicio (`index.html`):** métricas en tiempo real (socios activos, membresías próximas a vencer, check-ins del día e ingresos del mes), alertas y gestión completa de avisos para socios (`config/avisos.php`).
- **Clientes (`gestionsocial.html`):** alta, edición, búsqueda, filtrado por estado, baja/reactivación de socios, datos físicos opcionales, contacto de emergencia y fotografía de perfil privada.
- **Membresías y pagos (`membresias.html`):** catálogo de planes (costo, duración y beneficios), asignación de membresías con cálculo automático de vencimiento y registro de pagos en MXN.
- **Control de accesos (`accesos.html`):** registro de entradas de socios activos y bitácora buscable de asistencias.
- **Reportes (`reportes.html`):** contadores globales de membresías e historiales de asistencias y pagos filtrables por fechas y socio.
- **Usuarios (`usuarios.html`):** administración de cuentas y roles (`Administrador` y `Normal`).
- **Respaldo BD (`respaldo.html`):** generación y restauración de copias `.sql` mediante `mysqldump` y `mysql`.

### Portal del Socio (`pages/usuario/`)
- **Inicio (`index.html`):** resumen de vigencia con días restantes, avisos publicados por el gimnasio y código QR dinámico de acceso.
- **Mi Perfil (`perfil.html`):** consulta de matrícula y foto, actualización de teléfono, fotografía, contacto de emergencia, correo de recuperación y contraseña.
- **Mi Membresía y Pagos (`membresia.html`):** detalles y beneficios del plan actual, catálogo para renovar en línea con encadenamiento de vigencia o solicitar cambio de plan, e historial de pagos.
- **Historial de Accesos (`asistencias.html`):** estadísticas mensuales, calendario interactivo de asistencias y bitácora de entradas.
- **Comprobante de Pago (`comprobante.html`):** recibo electrónico individual por folio con impresión optimizada y descarga directa de PDF 1.4 generado en memoria.

### Seguridad y diseño
- Autenticación basada en sesiones (`HttpOnly`, `SameSite=Lax`, regeneración de ID) y verificación de contraseñas con `password_hash` / `password_verify` (migración transparente desde SHA-256).
- Protección CSRF (`X-CSRF-Token`) en peticiones `POST` y helpers centralizados en `config/auth.php`.
- Consultas preparadas con PDO (`config/conexion.php`) y entrega privada de fotografías mediante `config/foto_socio.php`.
- Generación local de códigos QR en SVG (`assets/js/qr.js`, estándar ISO/IEC 18004 nivel M) con token diario HMAC-SHA256.
- Diseño responsive con menú hamburguesa desplegable por debajo de `1229 px` y listados compactos de 8 registros con expansión bajo demanda.

---

## Stack tecnológico

- **Frontend:** HTML5, CSS3, JavaScript (ES6+)
- **Backend:** PHP 8.2 (PDO MySQL)
- **Base de datos:** MariaDB / MySQL (`mydb`)
- **Servidor local:** XAMPP (Apache HTTP Server + MariaDB)

---

## Estructura del proyecto

```text
gimnasio/
├── assets/
│   ├── css/                # Hojas de estilo (style.css, dashboard.css)
│   ├── img/                # Logotipo SVG e imágenes de fondo
│   └── js/                 # Lógica cliente (script.js, dashboard.js, qr.js)
├── backups/                # Copias de seguridad SQL
├── config/                 # Endpoints PHP, autenticación y conexión PDO
├── database/               # Esquema base (BDgimnasio.sql) y migraciones SQL
├── entregables/            # Guía de uso y documentación técnica en PDF
├── pages/
│   ├── admin/              # Vistas del panel de administración
│   └── usuario/            # Vistas del portal del socio
├── uploads/socios/         # Almacenamiento privado de fotografías (.htaccess)
├── .gitignore
├── index.html              # Pantalla de inicio de sesión
└── README.md
```

---

## Instalación en entorno local (XAMPP)

1. Copia la carpeta `gimnasio` dentro de `C:\xampp\htdocs\`.
2. Inicia **Apache** y **MySQL** desde el Panel de Control de XAMPP.
3. Crea la base de datos `mydb` e importa en orden los scripts de la carpeta `database/`:
   1. `database/BDgimnasio.sql`
   2. `database/migracion_gestion_socios.sql`
   3. `database/actualizar_pagos_socio.sql`
   4. `database/migracion_portal_usuario.sql`
   5. `database/migracion_modulos_completos.sql`
4. Si necesitas ajustar credenciales de conexión, configura las variables `DB_HOST`, `DB_NAME`, `DB_USER` y `DB_PASSWORD` usadas en `config/conexion.php` (por defecto `localhost`, `mydb`, `root` sin contraseña).
5. Abre `http://localhost/gimnasio/index.html` en tu navegador.
