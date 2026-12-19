# Registro de cambios

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/).
Las versiones siguen la numeración del plan: 0.1, 0.2, 0.3 … 1.0 (sistema completo y validado).

## [Sin publicar]

## [0.7.0] - 2026-12-19

### Módulo 7 — Exportación a Excel

#### Agregado
- Cargo de la persona visitante en su institución de origen (pedido el 17-12-2026, RF-05):
  Profesor/a, Investigador/a, Postdoctorante, Estudiante de postgrado, Profesional,
  Empresario/a u Otro. Es obligatorio al registrar y al editar. Con "Otro" aparece "Especifica
  el cargo", un texto obligatorio de hasta 100 caracteres. Las visitas registradas antes dicen
  "Sin informar" en el detalle y piden elegir el cargo al editarlas.
- "Descargar Excel" en "Mis visitas", para docentes y autoridades (RF-10). Sin filtros baja
  todas las visitas del listado. Con filtros activos ofrece "Solo las filtradas" o "Todas mis
  visitas". Si el listado no tiene visitas, no se ofrece.
- Las autoridades también descargan "Visitas de docentes" (pedido el 19-12-2026), con los
  mismos botones: "Solo las filtradas" o "Todas las visitas de docentes".
- El archivo tiene las mismas visitas que el listado, en el mismo orden. Su hoja "Visitas" tiene
  15 columnas en el orden del detalle, desde la persona visitante hasta la fecha de registro,
  con el cargo o "Sin informar". Las fechas son fechas de Excel (dd-mm-aaaa), y los
  encabezados quedan fijos y con filtros.
- El nombre del archivo dice qué contiene: `mis-visitas-2026-12-01-al-2026-12-31.xlsx` (o
  `-desde-…`, `-hasta-…`), o el día de la descarga si son todas. El de "Visitas de docentes"
  empieza con `visitas-de-docentes-`.

#### Seguridad
- Quién descarga se decide en el servidor, con permisos propios (`VisitPolicy@export` y
  `@exportTeachers`):
  - docentes y autoridades descargan "Mis visitas";
  - solo las autoridades descargan "Visitas de docentes";
  - el administrador no descarga en esta versión (403). Sigue recuperando las visitas
    eliminadas en "Visitas eliminadas".
- Ningún archivo incluye visitas eliminadas ni visitas de fuera del alcance de la cuenta. El
  de "Visitas de docentes" no incluye las de las autoridades, e incluye las de docentes con la
  cuenta desactivada, igual que el listado.
- Un texto que empieza con "=" se guarda como texto, nunca como fórmula.
- El archivo se arma en la carpeta temporal y se borra al enviarlo, también si algo falla. La
  respuesta pide no guardarlo en caché.
- La matriz de permisos cubre las dos rutas nuevas.

#### Rendimiento
- Librería OpenSpout, elegida frente a Laravel Excel: con 20.000 filas usa 2 MB y 1 s, frente a
  242 MB y 3,2 s.
- Las visitas se leen por bloques de 500, cada uno a partir de la última leída, así que la
  memoria no crece con el número de visitas.
- Medido con el volumen de prueba de 20.000 visitas (RNF-05):
  - el Excel de "Mis visitas" de quien tiene más visitas (3.049) tarda 0,84 s, dentro de la
    meta de 2 s;
  - el de "Visitas de docentes" (16.882) tarda 5,3 s. Su límite es de 8 s, aceptado el
    19-12-2026. Con el volumen esperado serían unos 1,3 s.

#### Requisitos del servidor
- La descarga necesita la extensión `zip` de PHP y una carpeta temporal con permiso de
  escritura.
- Dos columnas nuevas para el cargo (`php artisan migrate`). Las visitas existentes quedan sin
  cargo.

## [0.6.0] - 2026-12-17

### Módulo 6 — Funciones de administrador

#### Agregado
- Reasignar el responsable de una visita, solo para el administrador: el detalle ofrece
  "Reasignar responsable", que muestra la visita y su responsable actual (y si su cuenta está
  desactivada) y permite elegir a otra cuenta activa de docente o autoridad. La visita pasa a
  los listados del nuevo responsable y sale de los del anterior; quién la registró no cambia.
  Elegir a nadie, a la misma persona, a un administrador o a una cuenta desactivada no cambia
  nada y muestra el error junto al campo.
- "Visitas eliminadas", en el menú del administrador: las visitas eliminadas, la eliminada más
  recientemente primero, con su responsable y quién la eliminó y cuándo. Cada una se restaura
  con un botón y vuelve a estar a cargo de su responsable, en los mismos listados que antes de
  eliminarla. Al restaurarla deja de figurar quién la eliminó.
- La matriz de permisos cubre las cuatro rutas nuevas: docentes y autoridades reciben 403.

## [0.5.0] - 2026-12-15

### Módulo 5 — Filtros por fecha

#### Agregado
- Filtros Desde y Hasta en "Mis visitas", "Visitas de docentes" y "Todas las visitas" (RF-09).
  Muestran las visitas que coinciden con el período, aunque sea en parte: la visita del 28 de
  noviembre al 3 de diciembre aparece al filtrar diciembre. Se puede usar solo Desde o solo
  Hasta.
- El resumen nombra el período ("3 visitas a tu cargo entre el 1 dic. 2026 y el 31 dic.
  2026."), y un período sin visitas lo dice y sugiere otro o limpiar los filtros.
- Los filtros van en la dirección de la página: se conservan al cambiar de página y se pueden
  guardar como favorito. "Limpiar filtros" los quita.
- Si Hasta es anterior a Desde, o una fecha no sirve, el error aparece junto al campo y el
  listado se muestra sin filtrar.

#### Cambiado
- Los totales de los listados se leen con separador de miles ("19.619 visitas").

#### Rendimiento
- Medido con el volumen acordado, 20.000 visitas de 10 años (RNF-05): cada listado responde
  en menos de 80 ms, con y sin filtros, también en la última página. La meta es 2 s.
- Volumen de prueba (`VolumeSeeder`) para la base de pruebas: siempre los mismos datos, se
  carga de nuevo sin duplicarse y se quita sin tocar nada más. Nunca se carga en producción.
- Índice nuevo para "Mis visitas", que se lee ya ordenada sin recorrer todas las visitas de la
  persona.
- Las pruebas miden los listados con 20.000 visitas en cada ejecución y fallan si una página
  carga las relaciones fila por fila (consultas N+1). En producción, una página que tarda más
  de 2 s, o que carga así sus relaciones, queda anotada en el registro.

## [0.4.0] - 2026-12-15

### Módulo 4 — Listado y gestión por rol

#### Agregado
- "Mis visitas": las visitas del propio entorno, 20 por página, la más reciente primero, con
  el botón "Registrar visita".
- "Visitas de docentes", para autoridades: las visitas de todos los docentes, también las de
  cuentas desactivadas, con su responsable.
- "Todas las visitas", para el administrador (adelantada del módulo 6, decidido el 15-12-2026).
- La pantalla principal lleva a cada rol a su listado, y tras registrar una visita se vuelve al
  listado donde aparece.
- Detalle de cada visita, con todos sus datos y quién la registró; los nombres de los listados
  llevan a él.
- Edición de visitas con los mismos campos y validaciones del registro; el responsable no
  cambia (RF-06).
- Eliminación recuperable: una página pide confirmarla y la visita sale de los listados, pero
  queda guardada con quién la eliminó y cuándo (RF-06). "Todas las visitas" aclara que su
  total no cuenta las eliminadas.

#### Cambiado
- Logo oficial de la Facultad en lugar del árbol: escudo y nombre de la Universidad de
  Concepción con el puma. Su azul, `#1C3459`, pasa a ser el color del sistema (antes
  `#223C6A`); el encabezado y el ícono de la pestaña muestran el escudo.
- Pantalla de entrada en dos mitades: el panel azul con el logo, siempre a la izquierda
  (también en el teléfono y la tablet), y el formulario a la derecha.
- El menú pasa a su propia fila, bajo el nombre del sistema, para que quepan las pantallas de
  cada rol.

#### Seguridad
- Cada rol ve y gestiona solo su alcance, comprobado en el servidor (`Visit::visibleTo`,
  `VisitPolicy`; RF-03, RF-06, RNF-01):
  - el docente, sus propias visitas;
  - cada autoridad, las suyas y las de todos los docentes, nunca las de la otra autoridad;
  - el administrador, todas.
- Fuera del alcance, 403 aunque se escriba la dirección a mano; una visita eliminada o
  inexistente, 404.
- Pruebas de la matriz de permisos completa (cada rol × cada acción) y de todas las rutas: una
  ruta nueva sin inicio de sesión o sin permiso declarado hace fallar las pruebas (RNF-01).

## [0.3.0] - 2026-12-15

### Módulo 3 — Registro de visitas

#### Agregado
- Botón "Registrar visita" en la pantalla principal y formulario para registrar la visita de
  una persona (RF-04, RF-05): nombre, sexo, correo electrónico, fechas Desde y Hasta, tipo,
  institución de origen, objetivo, país, lugar en la Facultad y responsable.
- Sexo de la persona visitante, Hombre o Mujer (pedido el 14-12-2026).
- Tipos de visita Pregrado, Postgrado, Seminario y Otros: se marcan uno o dos. Con Postgrado se
  elige el programa (Magíster, Doctorado o ambos), que cuenta como un solo tipo (RF-08).
- Estado de la visita calculado con las fechas: Próxima, En curso o Finalizada (RF-07). El
  formulario lo muestra mientras se eligen las fechas.
- Validación en el servidor con mensajes en español junto a cada campo y un resumen de errores
  al inicio del formulario; lo escrito no se pierde (RF-05, RNF-03).
- Al registrar, la pantalla principal confirma "Visita registrada: nombre (estado)".
- Tablas de visitas y del catálogo de tipos; el catálogo se carga con las migraciones. Las
  visitas admiten eliminación recuperable, que usará el módulo 4.

#### Cambiado
- RF-07: el estado ya no se elige a mano; se calcula con las fechas, así nunca queda
  desactualizado (decidido el 14-12-2026).

#### Seguridad
- Quién puede ser responsable de una visita se decide en el servidor (`VisitPolicy`, RF-03):
  - el docente registra solo a su nombre;
  - cada autoridad, a su nombre o al de un docente, nunca al de la otra autoridad;
  - el administrador, a cualquier docente o autoridad, nunca a su propio nombre;
  - una cuenta desactivada no puede ser responsable.
- La visita y sus tipos se guardan juntos en una transacción; quien registra queda como
  creador, aunque se intente enviar otro.
- Los archivos `.env` de cualquier entorno quedan fuera del repositorio; solo se publica
  `.env.example`.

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
