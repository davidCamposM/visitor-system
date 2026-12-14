# Registro de cambios

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/).
Las versiones siguen la numeración del plan: 0.1, 0.2, 0.3 … 1.0 (sistema completo y validado).

## [Sin publicar]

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
