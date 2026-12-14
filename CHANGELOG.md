# Registro de cambios

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/).
Las versiones siguen la numeración del plan: 0.1, 0.2, 0.3 … 1.0 (sistema completo y validado).

## [Sin publicar]

## [0.2.0] - 2026-12-14

### Módulo 2 — Administración de cuentas

#### Agregado
- Logo de la Facultad en la pantalla de entrada, el encabezado y el ícono de la pestaña;
  azul marino `#223C6A` como color del sistema y el verde del logo como acento.
- Administración de cuentas, solo para el administrador (RF-02):
  - listado de todas las cuentas con su rol y su estado;
  - crear cuentas con nombre, correo, rol y contraseña inicial;
  - editar el nombre, el correo y el rol;
  - desactivar y volver a activar cuentas, sin borrar sus datos;
  - poner una contraseña nueva a quien olvidó la suya.
- "Mi contraseña": cada persona cambia la suya escribiendo la actual.
- Enlaces "Cuentas" (solo administrador) y "Mi contraseña" en el encabezado.

#### Seguridad
- Los permisos de la administración de cuentas se comprueban en el servidor (`UserPolicy`):
  docentes y autoridades reciben 403 aunque escriban la dirección a mano (RF-02, RNF-01).
- Un administrador no puede cambiar su propio rol, desactivarse ni restablecer su propia
  contraseña sin la actual: el sistema siempre conserva al menos un administrador.
- Al cambiar o restablecer una contraseña, las sesiones abiertas en otros equipos se cierran.
- "Mi contraseña" admite 6 intentos por minuto.

#### Cambiado
- Mensaje para un correo repetido: "Ya existe una cuenta con este correo electrónico."
  (también en `php artisan users:create-admin`).

## [0.1.0] - 2026-12-14

### Módulo 1 — Autenticación

#### Agregado
- Roles de cuenta (Administrador, Autoridad, Docente) y estado activo o desactivado.
- Traducciones al español de validación, inicio de sesión, contraseñas y paginación.
- Diseño base: encabezado, pie con la versión del sistema (RF-11), tipografía alojada en el
  propio sistema y componentes de formulario accesibles.
- Inicio de sesión con correo y contraseña (RF-01).
- Cierre de sesión; todas las páginas exigen haber iniciado sesión (RF-01).
- Página de inicio provisional con el nombre y el rol de quien inició sesión.
- Comando `php artisan users:create-admin` para crear el administrador inicial.

#### Seguridad
- Bloqueo de un minuto tras 5 intentos fallidos de inicio de sesión (RNF-01).
- Las cuentas desactivadas no pueden entrar y pierden su sesión abierta (RNF-01).
- Política de contraseñas: al menos 10 caracteres, con letras y números.
- Al cerrar sesión se invalida la sesión y se renueva su token.

#### Eliminado
- Página de bienvenida de Laravel y cuenta de ejemplo con contraseña fija en los datos iniciales.

## [0.0.0] - 2026-12-14

### Módulo 0 — Base del proyecto
- Proyecto Laravel 13 creado.
- Base de datos MariaDB para desarrollo con Docker (`compose.yaml`), con una base
  separada `visitas_test` para las pruebas.
- Configuración inicial: nombre de la aplicación, idioma español, zona horaria configurable
  (`APP_TIMEZONE`) y versión del sistema en `config/app.php` (RF-11).
- Documento de arquitectura y hoja de ruta por módulos (`docs/ARQUITECTURA.md`).
- Plan de desarrollo paso a paso, estrategia de Git y versionado (`docs/PLAN_DE_DESARROLLO.md`).
- Integración continua con GitHub Actions (PHP 8.5, MariaDB 10.6, Pint y compilación de CSS/JS)
  y plantillas de pull request e issues.
- Entorno de desarrollo igualado al servidor de la Facultad, según el diagnóstico del
  14-12-2026: MariaDB 10.6, zona horaria `America/Santiago` y Composer resolviendo las
  dependencias para PHP 8.5.12 (`config.platform`).
