# Registro de cambios

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/).
Las versiones siguen la numeración del plan: 0.1, 0.2, 0.3 … 1.0 (sistema completo y validado).

## [Sin publicar]

### Módulo 9 — Despliegue

#### Agregado
- En el servidor (cuando la dirección del sistema, `APP_URL`, empieza con `https`), entrar por
  `http` lleva a la misma página con `https`, antes de abrir la sesión o procesar un formulario.
  El servidor de la Facultad no lo hace por su cuenta. La dirección de destino sale de `APP_URL`,
  no de lo que envía el navegador. En el computador de desarrollo y en la base de pruebas no
  cambia nada.
- `deploy/package.sh`: arma en el computador el paquete para subir por SFTP al servidor, que no
  tiene consola. Deja en `paquete/<versión>/`:
  - la carpeta pública `visitas`, con la entrada que apunta a la parte privada y el CSS y la
    letra compilados para `/visitas`;
  - la carpeta privada `visitas-privado`, con su doble bloqueo para internet, las carpetas de
    `storage` y el código de la versión sin lo de desarrollo ni ningún `.htaccess`;
  - el SQL de las tablas para importar en phpMyAdmin, sin `DROP` ni `LOCK TABLES`;
  - un `LEEME.txt` con qué subir y dónde.

  Antes de terminar, revisa el paquete (sin `.env`, sin dependencias de desarrollo, entre
  otras cosas). Cada versión va en su propia carpeta: se actualiza subiendo la nueva al lado y
  renombrando la carpeta pública, y se vuelve atrás de la misma forma.
- `php artisan users:create-admin --sql=<archivo>`: en vez de crear la cuenta en la base de este
  computador, escribe el SQL para importarla en phpMyAdmin, porque el servidor no tiene consola.
  Pide los mismos datos y exige la misma contraseña. En el archivo, la contraseña va cifrada, y
  el nombre y el correo van de forma que ningún carácter (una tilde, un apóstrofo) cambie el
  SQL. Nunca sobrescribe un archivo existente, y si el correo ya existe en el servidor, la
  importación se detiene sin cambiar nada.
- `deploy/server-check.php`: página de revisión del servidor, que se sube, se abre y se borra.
  Compara lo que llegó con el paquete y lo dice en palabras simples, sin mostrar ninguna clave:
  - cada archivo, con su huella: nombra los que faltan, los distintos, los que PHP no puede leer y
    los que sobran;
  - el `.env` de producción, incluido que los intentos de ingreso se cuenten en la base de datos;
  - la base de datos: tablas, migraciones y una cuenta de administrador activa;
  - lo que se necesita del servidor: escribir en `storage` y en la carpeta temporal, HTTPS,
    extensiones de PHP y que OPcache note los archivos nuevos.

  Se puede usar antes de abrir el sistema y, al actualizar, antes de cambiar de versión.
- `deploy/file-list.sh`: anota la huella (SHA-256) de cada archivo del paquete. Lo usa
  `deploy/package.sh`, y la lista se sube junto con el código.

- Una visita la edita una persona a la vez (RF-06). Al abrir "Editar" se toma el turno. Las demás personas
  siguen viendo la visita, con el aviso "Ana Pérez está editando esta visita desde las 10:32", y no la
  pueden editar, eliminar ni reasignar hasta que termine.
  - El turno termina al guardar, al cancelar, al salir de la página o tras 10 minutos sin escribir.
  - Si la visita cambió mientras el formulario estaba abierto, no se guarda encima: el formulario dice
    quién la cambió y qué es distinto, y conserva lo escrito.
  - Si al guardar falla la conexión, se cerró la sesión o la visita ya no está en los listados de la
    persona, el formulario lo dice y conserva lo escrito.

  Trae dos migraciones: la tabla `edit_turns` y, en `visits`, las columnas `version`, `edited_by` y
  `edited_at`. No cambian las visitas ya registradas.
- Una visita no se registra dos veces (RF-04).
  - Al enviar un formulario, su botón dice "Guardando…" y no lo envía de nuevo. Vale para todos los
    formularios del sistema.
  - Un formulario registra a lo más una visita, aunque llegue dos veces (un doble clic, una conexión lenta).
  - Si ya hay una visita idéntica, no se registra otra: se muestra la que ya está.
  - Si solo se parece (mismo correo y fechas que se cruzan), pregunta antes, con "Ver la visita" y
    "Registrar de todas formas". Solo compara con visitas que la persona puede ver.

  Trae una migración: en `visits`, la columna `form_key`, sin repetidos por cuenta, y un índice para el
  correo.
- Cada visita dice si está amparada por un proyecto de colaboración con la UdeC (RF-05). El formulario pide
  "Sí" o "No", sin ninguna marcada de antemano. Con "Sí" pregunta si el convenio es con la institución de
  origen de la persona o con otra, y en ese caso, cuál.
  - Si la respuesta cambia, lo que ya no corresponde no se guarda: nunca queda un "No" con una institución.
  - Aparece en la ficha de la visita, y en el Excel (RF-10) en dos columnas: "Convenio con la UdeC" e
    "Institución del convenio".
  - Las visitas registradas antes dicen "Sin informar", y al editarlas hay que responder.

  Trae una migración: en `visits`, las columnas `agreement` y `agreement_institution`.
- Observación adicional (RF-05): un texto opcional, después de la pregunta del convenio, con o sin convenio.
  Aparece en la ficha, si se escribió, y en el Excel (RF-10).

  Trae una migración: en `visits`, la columna `additional_note`.

#### Cambiado
- El límite de 5 intentos de ingreso es por cuenta, vengan de donde vengan (RNF-01). Antes se contaba por
  cuenta y dirección de internet a la vez, y se podía esquivar cambiando de dirección o enviando muchos
  intentos en el mismo instante.
  - Tras 5 intentos fallidos se espera 1 minuto; tras 15 en una hora, hasta que se complete la hora; tras 50 en
    un día, hasta el día siguiente. Nunca es para siempre.
  - La página avisa cuando quedan 2 intentos, y dice cuánto hay que esperar.
  - El navegador donde una persona ya entró lleva su propia cuenta de intentos, durante 180 días: nadie la deja
    fuera fallando a propósito en otro lugar. Usa una cookie cifrada, `known_browser`, que no sirve para entrar.
  - Desde una misma dirección se aceptan 30 fallas en 10 minutos, sumando todas las cuentas. Los navegadores
    conocidos siguen entrando.
  - Una contraseña nueva puesta por la administración termina la espera.
  - Cada espera queda anotada en el registro del sistema, sin el correo escrito ni la contraseña.
- La cookie de la sesión y la de los formularios se ajustan solas a la dirección del sistema: con
  `https`, solo viajan cifradas, y con el sistema en una subcarpeta (`/visitas`), solo se envían a
  esa subcarpeta y no a los demás sitios del mismo dominio. El `.env` ya no necesita
  `SESSION_PATH` ni `SESSION_SECURE_COOKIE`, aunque si los dice, mandan ellos.
- El programa de Postgrado (Magíster, Doctorado o Ambos programas) es opcional. La elección parte en
  "Sin especificar", que también sirve para quitar un programa elegido por error. Sin programa, la
  ficha, los listados y el Excel dicen solo "Postgrado".
- El código se reorganizó por dentro, sin cambiar pantallas, direcciones, permisos ni tablas. Las reglas
  de las visitas y de las cuentas se cuidan en un solo lugar, también si falla un formulario; cada
  controlador, formulario y servicio hace una sola cosa, y el Excel se puede escribir con otra librería
  sin tocar el resto. `tests/Unit/ArchitectureTest.php` vigila doce reglas para que siga así.
- El Excel ya no necesita la extensión `zip` de PHP ni una librería: lo escribe el propio sistema
  (`XlsxWriter` y `ZipFile`), con las mismas columnas, colores, anchos y filtros. Solo pide `zlib`. La página de
  revisión del servidor lo comprueba y arma un Excel de prueba. OpenSpout queda para las pruebas.

#### Eliminado
- El tipo de visita "Otros": quedan Pregrado, Postgrado y Seminario. Trae una migración, que se detiene
  sin cambiar nada si alguna visita usa ese tipo.
- Lo que traía Laravel y el sistema no usa: el comando de ejemplo `inspire` y los avisos y textos para
  recuperar la contraseña por correo.

#### Corregido
- En el servidor de la Facultad, que no tiene la extensión `zip`, "Descargar Excel" terminaba en "Algo falló
  en el sistema".
- En el Excel, las fechas de los días en que cambia la hora (por ejemplo, el 6 de septiembre de 2026) llevaban
  una hora que no se veía, y los espacios de las puntas de un texto se perdían al abrirlo.
- Siempre queda al menos un administrador activo. Si dos se desactivaban entre sí en el mismo momento,
  el sistema podía quedar sin ninguno, y nadie habría podido volver a administrarlo.
- Si dos personas editaban la misma visita, la última en guardar borraba sin aviso los cambios de la otra.
- Un doble clic en "Registrar visita" creaba dos visitas iguales, y en "Sí, eliminar la visita" terminaba en
  "No encontramos esta página", aunque la eliminaba bien.
- Datos que el sistema no puede leer ya no terminan en "Algo falló en el sistema":
  - Un texto pegado, por ejemplo desde un PDF, puede traer un carácter nulo, que no se ve. Impedía crear o
    cambiar una contraseña, y en los datos de una visita quedaba guardado. Ahora se quita.
  - Si se altera un formulario y llega una lista donde va un texto, el error sale junto al campo y se conserva
    lo demás que se escribió.
  - Un texto que no está en UTF-8, que ningún navegador envía, se rechaza con una página nueva (400): "No se
    pudo leer lo que se envió".

#### Seguridad
- El Excel se arma en un archivo temporal que solo lee la cuenta del sistema, y que se borra siempre.
  Antes, si el archivo no se podía armar (por ejemplo, sin la extensión `zip`), quedaba una
  copia de los datos de las visitas, que otras cuentas del mismo servidor podían leer.
- `league/commonmark` 2.11.1 corrige un aviso publicado el 22-12-2026: un texto en formato Markdown
  podía agotar la memoria. Es una librería que trae Laravel; el sistema no procesa Markdown, así que no
  estaba expuesto.

## [0.8.0] - 2026-12-21

### Módulo 8 — Calidad y endurecimiento

La conservación de los datos (paso 8.6, RNF-02) queda para una versión siguiente: espera la
respuesta de la Facultad sobre por cuánto tiempo se guardan las visitas.

#### Agregado
- Páginas de error en español, con el diseño del sistema. Antes eran las de Laravel, en inglés y
  sin enlaces. Hay páginas para 403, 404, 419, 429, 500 y 503, y una general para los demás
  errores (por ejemplo, 405). Cada una:
  - dice qué pasó en palabras simples;
  - ofrece "Ir a la página principal", salvo en mantenimiento;
  - muestra el código del error;
  - nunca muestra detalles técnicos: la falla queda solo en el registro del servidor.

  El 403 conserva el motivo propio de la acción, por ejemplo "No puedes desactivar tu propia
  cuenta.", pero no el texto en inglés de Laravel.
- Aviso antes de que venza la sesión (WCAG 2.2.1). Cinco minutos antes de cumplir 2 horas sin
  usar el sistema, aparece "Tu sesión está por cerrarse" con el botón "Seguir conectado". El
  botón (o la tecla Esc) renueva la sesión sin salir de la página ni perder lo escrito.
  - Si nadie responde, la sesión se cierra igual (computadores compartidos) y el aviso pasa a
    "Tu sesión se cerró", para que la persona copie lo que escribió.
  - Las pestañas del sistema comparten la última actividad: usar una aleja el aviso en las
    demás.
- Sesión vencida al enviar un formulario. Antes, quien enviaba un formulario después de más de
  2 horas sin usar el sistema llegaba a la entrada sin explicación, y lo escrito se perdía.
  Ahora la entrada dice "Tu sesión se cerró por inactividad y lo que enviaste no se guardó…" y,
  al volver a ingresar, la persona llega de nuevo a ese formulario. Si lo enviado era "Cerrar
  sesión", dice que la sesión ya se había cerrado.
- Manual de uso en PDF, con un capítulo por tipo de cuenta. Se entrega aparte y no está en el
  repositorio.

#### Cambiado
- Teléfono y computador (RNF-04): se revisaron 24 pantallas en 6 anchos, de 320 a 1280 px.
  - Un correo largo ya no se sale del detalle de la visita.
  - En "Cuentas", el estado va bajo el nombre en el teléfono.
  - "Editar" y "Restaurar" caben en 320 px.
  - Una palabra más larga que la pantalla se corta en vez de ensanchar la página.
- Accesibilidad (RNF-03, WCAG 2.2 AA): se revisaron 30 pantallas con axe-core, con el teclado y
  con el texto más espaciado.
  - El borde de los campos y la etiqueta "Estado: En curso" ahora tienen el contraste
    suficiente.
  - Todos los formularios con errores abren con un resumen que lee el lector de pantalla, con
    un enlace a cada campo por corregir.

#### Corregido
- Una cuenta de docente o autoridad podía pasar a administrador, y sus visitas quedaban a cargo
  de un administrador. El administrador es otro perfil (decidido el 21-12-2026):
  - docente y autoridad se siguen intercambiando;
  - ninguna cuenta pasa a ser de administrador;
  - una cuenta de administrador no cambia de rol.

  El formulario solo ofrece los roles posibles, y el servidor rechaza los demás.
- En un computador compartido, "Atrás" después de cerrar sesión mostraba la página de quien
  salió. Ahora el navegador no guarda ninguna página del sistema.

#### Seguridad
- Dependencias: `composer audit` encontró 26 avisos (8 graves) en Symfony y Guzzle. Se
  actualizaron dentro de lo que ya permitía `composer.json`: Laravel 13.48, Symfony 8.2 y
  Guzzle 8.8.1. La integración continua ahora ejecuta `composer audit --locked`, así que un
  aviso nuevo hace fallar el pull request.
- Cabeceras en cada respuesta, también en errores y descargas (`AddSecurityHeaders`):
  - política de contenido con una marca distinta en cada respuesta: solo se ejecutan los
    scripts y estilos del propio sistema;
  - `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy: same-origin`, COOP, CORP y
    `Permissions-Policy`;
  - `Cache-Control: no-store, private`;
  - sin `X-Powered-By`, que anunciaba la versión de PHP.
- Menos superficie: se quitaron la página `/up` de Laravel (cargaba un script externo) y la
  ruta `storage/{path}`, que no se usaban.
- Revisión de permisos y del código: sin problemas, salvo el cambio de rol (ver Corregido). Hay
  pruebas nuevas para datos agregados a mano en los formularios de cuentas.
- "Seguir conectado" usa una ruta nueva, `POST /sesion/extender`. Solo renueva la propia
  sesión, y la matriz de permisos la cubre.

#### Requisitos del servidor
- Nada nuevo: no hay migraciones ni extensiones de PHP nuevas.
- Para el despliegue (módulo 9) quedan HSTS y las cookies `secure`, que dependen del dominio
  y de HTTPS.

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
