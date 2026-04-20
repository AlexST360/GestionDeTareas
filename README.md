# TaskFlow — Sistema de Gestión de Tareas y Proyectos

> Sistema web completo para la gestión de tareas, subtareas y equipos de trabajo.  
> Desarrollado en PHP MVC puro, validado en producción con clientes reales durante más de un año.

---

## Tabla de contenidos

- [Descripción general](#descripción-general)
- [Características principales](#características-principales)
- [Tecnologías utilizadas](#tecnologías-utilizadas)
- [Requisitos](#requisitos)
- [Instalación](#instalación)
- [Configuración](#configuración)
- [Estructura del proyecto](#estructura-del-proyecto)
- [Roles y permisos](#roles-y-permisos)
- [Capturas de pantalla](#capturas-de-pantalla)
- [Validación en producción](#validación-en-producción)
- [Créditos](#créditos)

---

## Descripción general

TaskFlow es un sistema de gestión de tareas y proyectos construido desde cero en PHP, sin frameworks externos. Fue diseñado para equipos de trabajo reales que necesitan organizar proyectos, asignar responsables, hacer seguimiento de avance y comunicarse dentro de las mismas tareas.

El sistema fue utilizado y validado con equipos de trabajo reales en un entorno de producción, lo que permitió iterar sobre el diseño, los flujos de trabajo y las funcionalidades hasta lograr un sistema robusto y práctico.

---

## Características principales

### Autenticación y seguridad
- Login con email y contraseña
- Contraseñas hasheadas con bcrypt (`password_hash`)
- Regeneración de sesión al iniciar sesión (prevención de session fixation)
- Rate limiting: máximo 5 intentos fallidos por IP, bloqueo de 15 minutos
- Protección CSRF en todos los formularios
- Política de contraseñas fuerte (mínimo 10 caracteres, mayúscula, número, símbolo)
- Headers de seguridad HTTP (X-Frame-Options, X-Content-Type-Options, XSS-Protection, Referrer-Policy)
- Escape de salida HTML en todas las vistas (`limpiar()`)

### Control de acceso por roles (RBAC)
Tres niveles de acceso con permisos diferenciados:

| Funcionalidad | Admin | Líder | Usuario |
|---|:---:|:---:|:---:|
| Ver todas las tareas | ✓ | ✓ | Solo las propias |
| Crear / editar tareas | ✓ | ✓ | — |
| Cerrar tareas manualmente | ✓ | ✓ | — |
| Gestionar usuarios | ✓ | — | — |
| Gestionar catálogos | ✓ | ✓ | — |
| Ver dashboard global | ✓ | ✓ | Stats personales |

### Gestión de tareas
- Crear tareas con: proyecto, grupo, descripción, fechas, prioridad, estado y responsables
- Cuatro estados: **Asignado → En curso → Listo → Terminado**
- Cuatro niveles de prioridad: Normal, Importante, Alta, Baja
- Semáforo visual por fecha de vencimiento: 🔴 vencida / 🟠 próxima a vencer / 🟢 en tiempo / 🔵 en curso
- Filtrado por proyecto, estado y búsqueda por texto
- Asignación a múltiples participantes/colaboradores
- Cierre manual con registro de quién y cuándo cerró la tarea
- Historial de tareas completadas vs. activas

### Subtareas — sistema jerárquico
Una de las funcionalidades más completas del sistema, desarrollada e iterada directamente con usuarios reales:

- Crear subtareas bajo cualquier tarea principal
- Cada subtarea tiene: título, descripción, fecha de término, estado y responsables asignados
- Estados independientes: **pendiente → en curso → terminada**
- Barra de progreso en la tarea principal calculada automáticamente según avance de subtareas
- Reordenamiento por drag-and-drop
- Asignación a múltiples usuarios con registro de quién asignó
- Registro de fecha de completado

### Comentarios con respuestas anidadas
Sistema de comentarios inspirado en flujos de trabajo reales de equipos:

- Comentarios en tareas y en subtareas (cada una tiene su propio hilo)
- Respuestas a comentarios (estructura padre-hijo, similar a hilos de mensajería)
- Contador de respuestas visible en cada comentario
- Soporte para adjuntar imágenes dentro de los comentarios
- Avatar con iniciales del usuario
- Eliminación de comentarios propios
- Seguimiento de comentarios leídos/no leídos por usuario y tarea (tabla `comentarios_vistos`)
- Badge de comentarios nuevos en la lista de tareas

### Archivos adjuntos
- Subir archivos a tareas y a subtareas por separado
- Tipos permitidos: PDF, PNG, JPG, GIF, XLS/XLSX, CSV, DOC/DOCX, PPT/PPTX, TXT
- Validación de MIME type real (usando `finfo`, no solo la extensión)
- Preservación del nombre original del archivo
- Descarga directa con el nombre original
- Seguimiento de archivos vistos/no vistos por usuario (badge de archivos nuevos)

### Notificaciones internas
- Tipos de notificación: comentario, asignación, cambio de fecha, archivo
- Generadas automáticamente al asignar tareas, responder comentarios o subir archivos
- Panel de notificaciones con contador de no leídas
- Marcar como leída / no leída individualmente o todas a la vez
- Limpiar todas las notificaciones
- Endpoints AJAX para actualización en tiempo real

### Notificaciones por correo electrónico
- Integración con PHPMailer vía SMTP
- Email HTML estilizado enviado al asignar una tarea
- Incluye: proyecto, descripción, estado, prioridad, fechas y enlace directo a la tarea
- El actor no recibe el email de su propia acción
- Configuración por variables de entorno (`.env`)

### Calendario interactivo
- Vista de calendario con FullCalendar v6
- Vistas: mes, semana, día
- Drag-and-drop para cambiar fechas de tareas directamente en el calendario
- Filtros por usuario, grupo, prioridad y año
- Carga de eventos vía AJAX
- Código de color por estado

### Catálogos (Proyectos y Grupos)
- Administración de proyectos y grupos desde una pantalla unificada
- Activar/desactivar proyectos y grupos sin eliminarlos
- Nombres únicos con normalización automática
- Los proyectos se muestran como tarjetas filtrables en la lista de tareas

### Gestión de usuarios (Admin)
- Crear, editar y eliminar usuarios
- Asignar roles al crear o editar
- Cambiar contraseñas con validación de política
- Protección: no se puede eliminar un usuario con tareas asignadas
- Protección: no se puede eliminar el propio usuario activo

### Dashboard con estadísticas
- Tarjetas de resumen: total de tareas, en curso, completadas, próximas a vencer (7 días)
- Grid de proyectos con conteo de tareas por proyecto
- Vista personalizada según rol (admin ve todo, usuario ve solo lo suyo)

---

## Tecnologías utilizadas

| Capa | Tecnología |
|---|---|
| Backend | PHP 8+ (MVC propio, sin framework) |
| Base de datos | MySQL 8 / MariaDB |
| Frontend | HTML5, CSS3 (Grid + Flexbox), JavaScript ES6+ |
| Íconos | Font Awesome 6.4 |
| Tipografía | Google Fonts (Jost, DM Mono) |
| Calendario | FullCalendar 6.1.11 |
| Email | PHPMailer (SMTP/SSL) |
| Servidor | Apache (XAMPP / hosting compartido) |

---

## Requisitos

- PHP >= 8.0 con extensiones: `mysqli`, `fileinfo`, `mbstring`, `openssl`
- MySQL >= 5.7 o MariaDB >= 10.4
- Apache con `mod_rewrite` habilitado
- Servidor SMTP para notificaciones por correo (opcional)

---

## Instalación

### 1. Clonar el repositorio

```bash
git clone https://github.com/tu-usuario/taskflow.git
cd taskflow
```

### 2. Crear la base de datos

En MySQL/phpMyAdmin, crear una base de datos vacía (ejemplo: `taskflow_db`) e importar el schema:

```bash
mysql -u root -p taskflow_db < db/schema.sql
```

O desde phpMyAdmin: seleccionar la BD → pestaña **Importar** → subir `db/schema.sql`.

Esto crea todas las tablas y el usuario administrador de ejemplo:
- **Email:** `admin@ejemplo.com`
- **Contraseña:** `Admin1234`

### 3. Configurar variables de entorno

Copiar el archivo de ejemplo y editarlo:

```bash
cp .env.example .env
```

Editar `.env`:

```env
DB_HOST=localhost
DB_USER=root
DB_PASS=
DB_NAME=taskflow_db

MAIL_HOST=mail.tudominio.com
MAIL_PORT=465
MAIL_USER=notificaciones@tudominio.com
MAIL_PASS=tu_contraseña_smtp
MAIL_FROM=notificaciones@tudominio.com
MAIL_FROM_NAME=TaskFlow

APP_URL=http://localhost/taskflow
```

### 4. Configurar BASE_URL

En `config/config.php`, verificar que `BASE_URL` coincida con la ruta donde está el proyecto:

```php
define('BASE_URL', '/taskflow');
```

### 5. Verificar permisos de la carpeta uploads

```bash
chmod 755 uploads/
```

### 6. Acceder al sistema

```
http://localhost/taskflow/
```

---

## Configuración

### `.env` — Variables disponibles

| Variable | Descripción | Requerida |
|---|---|:---:|
| `DB_HOST` | Host de la base de datos | ✓ |
| `DB_USER` | Usuario de la base de datos | ✓ |
| `DB_PASS` | Contraseña de la base de datos | ✓ |
| `DB_NAME` | Nombre de la base de datos | ✓ |
| `MAIL_HOST` | Servidor SMTP | — |
| `MAIL_PORT` | Puerto SMTP (usualmente 465 o 587) | — |
| `MAIL_USER` | Usuario SMTP | — |
| `MAIL_PASS` | Contraseña SMTP | — |
| `MAIL_FROM` | Dirección remitente | — |
| `MAIL_FROM_NAME` | Nombre del remitente | — |
| `APP_URL` | URL base del sistema (para links en emails) | — |

Las variables de correo son opcionales. Si no se configuran, el sistema funciona igual pero sin envío de emails.

---

## Estructura del proyecto

```
taskflow/
├── app/
│   ├── controllers/         # Lógica de cada módulo
│   │   ├── TareasController.php
│   │   ├── UsuariosController.php
│   │   ├── CatalogosController.php
│   │   ├── ComentariosController.php
│   │   └── LoginController.php
│   ├── core/
│   │   ├── Controller.php   # Clase base de controladores
│   │   └── Router.php       # Enrutador principal
│   ├── helpers/
│   │   ├── auth.php         # Funciones de sesión y autenticación
│   │   ├── acl.php          # Control de acceso por rol
│   │   ├── functions.php    # Utilidades generales y lógica de negocio
│   │   ├── mailer.php       # Envío de correos con PHPMailer
│   │   └── PHPMailer/       # Librería PHPMailer
│   ├── models/              # Acceso a base de datos
│   │   ├── TareasModel.php
│   │   ├── UsuariosModel.php
│   │   └── UserModel.php
│   └── tools/
│       └── backup.php       # Herramienta de respaldo
├── assets/
│   ├── css/                 # Hojas de estilo por módulo
│   └── img/                 # Recursos gráficos
├── config/
│   └── config.php           # Configuración principal (lee .env)
├── db/
│   ├── schema.sql           # Schema completo para instalación limpia
│   └── migrations/          # Migraciones incrementales
├── views/
│   ├── layouts/             # Header y footer compartidos
│   ├── tareas/              # Vistas del módulo de tareas
│   ├── usuarios/            # Vistas de gestión de usuarios
│   ├── catalogos/           # Vistas de catálogos
│   ├── panel.php            # Dashboard principal
│   └── login.php            # Página de login
├── uploads/                 # Archivos subidos por usuarios (no se sube a git)
├── .env                     # Variables de entorno (no se sube a git)
├── .env.example             # Plantilla de configuración
├── .htaccess                # Reglas de Apache (mod_rewrite)
└── index.php                # Punto de entrada único
```

---

## Roles y permisos

El sistema maneja tres roles con accesos diferenciados en cada acción:

**Admin**
- Acceso total al sistema
- Gestión completa de usuarios (crear, editar, eliminar, cambiar contraseña)
- Administración de catálogos (proyectos y grupos)
- Puede ver, crear, editar y cerrar todas las tareas del sistema
- Acceso al dashboard global

**Líder**
- Puede ver todas las tareas del sistema
- Puede crear y editar tareas
- Puede cerrar tareas manualmente
- Puede gestionar catálogos
- No puede administrar usuarios

**Usuario**
- Solo ve las tareas asignadas a él o en las que participa
- Puede cambiar el estado de sus tareas
- Puede comentar, responder y adjuntar archivos
- Dashboard con estadísticas personales

---

## Validación en producción

TaskFlow no es un proyecto de demostración. Fue desarrollado para un equipo de trabajo real y utilizado en producción durante más de un año, lo que permitió:

- **Iterar sobre flujos reales:** Las subtareas, los comentarios anidados y el sistema de participantes fueron diseñados y ajustados en base al uso diario de los integrantes del equipo.
- **Detectar y resolver bugs de uso real:** El rate limiting, el tracking de comentarios/archivos no leídos, y la protección al eliminar usuarios con tareas asignadas surgieron de situaciones reales, no de suposiciones.
- **Validar la experiencia de usuario:** Los semáforos de vencimiento, los badges de notificaciones y la estructura de la vista de detalle fueron refinados directamente con los usuarios finales.
- **Probar el sistema de notificaciones:** Tanto las internas (AJAX) como las de correo electrónico fueron probadas con cuentas SMTP reales en producción.

Este historial de uso real hace que el sistema sea significativamente más maduro que una implementación de primera versión, especialmente en los módulos de tareas, subtareas y comunicación.

---

## Capturas de pantalla

> *(Agregar capturas de la interfaz aquí)*

---

## Créditos

Desarrollado por **Fuentes Bros Dev**  
Sistema construido desde cero, sin frameworks de terceros, pensado para equipos que necesitan una herramienta simple, segura y efectiva.

---

## Licencia

Este proyecto se distribuye bajo la licencia MIT.  
Puedes usarlo, modificarlo y distribuirlo libremente con atribución.
