#!/usr/bin/env bash
#
# Arma en este computador el paquete para subir por SFTP al servidor de la Facultad (paso 9.3).
# El servidor no tiene consola: aquí se instalan las dependencias, se compilan los estilos y se
# genera el SQL de las tablas; allá solo se suben carpetas y se importa el SQL en phpMyAdmin.
# Instrucciones completas: docs/DESPLIEGUE.md.
#
# Uso:   deploy/package.sh [versión]
#        deploy/package.sh v0.9.0     la etiqueta de una versión publicada (lo normal)
#        deploy/package.sh            lo último guardado con commit (para probar)
#
# Necesita: git, PHP, Composer, Node y la base de datos local (docker compose up -d).
# Resultado: paquete/<versión>/, con un LEEME.txt que dice qué subir y dónde.

set -euo pipefail

SUBFOLDER=/visitas                   # la dirección del sistema es https://<sitio>/visitas
DB_CONTAINER=visitas-mariadb         # la base de datos local (compose.yaml)
TEMP_DB=visitas_paquete              # base temporal para generar el SQL; se borra al terminar

ROOT=$(cd "$(dirname "$0")/.." && pwd)
REF=${1:-HEAD}
cd "$ROOT"

step() { printf '\n== %s\n' "$1"; }
fail() { printf '\nERROR: %s\n' "$1" >&2; exit 1; }

# Un valor del .env local, sin comillas.
local_env() {
    local value
    value=$(grep -E "^$1=" .env | tail -n 1 | cut -d= -f2-)
    value=${value%\"}; value=${value#\"}
    printf '%s' "$value"
}

# SQL como administrador de la base local (su clave está dentro del contenedor).
db_root() {
    docker exec -i "$DB_CONTAINER" sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD"' "$@"
}

# --- Comprobaciones previas -------------------------------------------------------------------

for command in git php composer npm docker; do
    command -v "$command" >/dev/null || fail "Falta el programa $command."
done
git rev-parse --verify --quiet "$REF^{commit}" >/dev/null || fail "No existe la versión o commit '$REF'."
[ -f .env ] || fail "Falta el .env local (con los datos de la base de datos de desarrollo)."
docker exec "$DB_CONTAINER" true 2>/dev/null \
    || fail "La base de datos local no está corriendo. Iníciala con: docker compose up -d"

COMMIT=$(git rev-parse --short "$REF^{commit}")
VERSION=$(git show "$REF:config/app.php" | sed -n "s/.*'version' => '\([^']*\)'.*/\1/p")
[ -n "$VERSION" ] || fail "No encontré la versión en config/app.php."
git cat-file -e "$REF:deploy/file-list.sh" 2>/dev/null \
    || fail "La versión '$REF' es anterior al paso 9.4 y no se puede empaquetar."

# Datos de la base de datos de desarrollo, para crear la base temporal.
DB_HOST=$(local_env DB_HOST)
DB_PORT=$(local_env DB_PORT)
DB_USER=$(local_env DB_USERNAME)
DB_PASSWORD=$(local_env DB_PASSWORD)

OUT="$ROOT/paquete/$VERSION"
[ -e "$OUT" ] && fail "Ya existe paquete/$VERSION. Bórralo si quieres armarlo de nuevo."

if [ "$REF" = HEAD ] && [ -n "$(git status --porcelain)" ]; then
    echo "Aviso: hay cambios sin commit. El paquete NO los incluye: usa lo guardado en $COMMIT."
fi

WORK=$(mktemp -d)
cleanup() {
    rm -rf "$WORK"
    echo "DROP DATABASE IF EXISTS $TEMP_DB;" | db_root 2>/dev/null || true
}
trap cleanup EXIT

SRC="$WORK/src"
CODE="$OUT/visitas-privado/version-$VERSION"

# --- 1. Código ---------------------------------------------------------------------------------

step "1/6 Código de $REF (commit $COMMIT, versión $VERSION)"
# Solo lo que está en git: nunca el .env, docs/, node_modules ni otros archivos locales.
mkdir "$SRC"
git archive "$REF" | tar -x -C "$SRC"

# --- 2. Dependencias de PHP --------------------------------------------------------------------

step "2/6 Dependencias de PHP, sin las de desarrollo"
(cd "$SRC" && composer install --no-dev --no-interaction --no-progress --prefer-dist \
    --optimize-autoloader --quiet)

# --- 3. CSS, JavaScript y letra ----------------------------------------------------------------

step "3/6 CSS, JavaScript y letra, para $SUBFOLDER"
# La letra se escribe dentro de cada página con su dirección completa: hay que compilarla con la
# subcarpeta (paso 9.2).
(cd "$SRC" && npm ci --no-audit --no-fund --loglevel=error >/dev/null \
    && ASSET_URL="$SUBFOLDER" npm run build >/dev/null)
grep -q "url(\"$SUBFOLDER/build/assets/" "$SRC"/public/build/assets/fonts-*.css \
    || fail "La letra no quedó compilada para $SUBFOLDER."

# --- 4. SQL de las tablas ----------------------------------------------------------------------

step "4/6 SQL de las tablas (MariaDB 10.6, como el servidor)"
db_root <<SQL
DROP DATABASE IF EXISTS $TEMP_DB;
CREATE DATABASE $TEMP_DB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON $TEMP_DB.* TO '$DB_USER'@'%';
SQL
# Las migraciones de esta versión, en una base vacía. Sin escribir un .env en el código.
(cd "$SRC" && env APP_ENV=production DB_CONNECTION=mariadb DB_HOST="$DB_HOST" DB_PORT="$DB_PORT" \
    DB_DATABASE="$TEMP_DB" DB_USERNAME="$DB_USER" DB_PASSWORD="$DB_PASSWORD" \
    php artisan migrate --force --no-interaction >/dev/null) || fail "No se pudieron crear las tablas."

{
    echo "-- Tablas del Sistema de Visitas $VERSION (commit $COMMIT)."
    echo "-- Primer despliegue: en phpMyAdmin, elegir la base del sistema (vacía) -> Importar."
    echo "-- Se importa una sola vez. Si alguna tabla ya existe, la importación se detiene sin"
    echo "-- borrar nada: este archivo no contiene DROP."
    echo
    # Estructura y datos de una base recién migrada: el catálogo de tipos de visita y la lista de
    # migraciones ya aplicadas (para las actualizaciones). Ninguna cuenta ni visita. Sin LOCK
    # TABLES, que el usuario de la base del servidor podría no tener permitido.
    docker exec "$DB_CONTAINER" sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" \
        --skip-add-drop-table --skip-add-locks --skip-comments --skip-dump-date --no-tablespaces \
        --single-transaction --default-character-set=utf8mb4 '"$TEMP_DB" \
        | grep -v 'enable the sandbox mode'
} > "$WORK/tablas.sql"

# --- 5. Carpetas -------------------------------------------------------------------------------

step "5/6 Carpetas del paquete"
mkdir -p "$OUT/visitas" "$CODE" "$OUT/base-de-datos"

# Pública: lo de public/, con la entrada que apunta a la parte privada.
cp -a "$SRC/public/." "$OUT/visitas/"
sed "s/__VERSION__/$VERSION/g" "$SRC/deploy/stubs/index.php" > "$OUT/visitas/index.php"

# Privada: el bloqueo, el storage vacío y el código de la versión, sin lo que solo sirve para
# desarrollar ni lo que ya va en la carpeta pública.
cp "$SRC/deploy/stubs/private.htaccess" "$OUT/visitas-privado/.htaccess"
cp -a "$SRC/storage" "$OUT/visitas-privado/storage"
rsync -a "$SRC/" "$CODE/" \
    --exclude=/public --exclude=/storage --exclude=/tests --exclude=/deploy \
    --exclude=/node_modules --exclude=/resources/css --exclude=/resources/js \
    --exclude=/.env.example --exclude=/.editorconfig --exclude=/.gitattributes \
    --exclude=/.gitignore --exclude=/.npmrc --exclude=/compose.yaml --exclude=/docker \
    --exclude=/package.json --exclude=/package-lock.json --exclude=/phpunit.xml \
    --exclude=/pint.json --exclude=/vite.config.js
# Un .htaccess dentro del código podría anular uno de los bloqueos de la carpeta privada.
find "$CODE" -name .htaccess -delete

cp "$WORK/tablas.sql" "$OUT/base-de-datos/tablas-$VERSION.sql"

# La página que revisa el servidor y la lista con que compara cada archivo. Va al final, con todo
# lo que se sube ya en su lugar.
cp "$SRC/deploy/server-check.php" "$OUT/server-check.php"
bash "$SRC/deploy/file-list.sh" "$OUT"

cat > "$OUT/LEEME.txt" <<TXT
Sistema de Visitas $VERSION (commit $COMMIT), armado el $(date '+%d-%m-%Y %H:%M').
Instrucciones completas: docs/DESPLIEGUE.md. En FileZilla, activar Server -> Force showing
hidden files para ver los archivos que empiezan con punto.

PRIMER DESPLIEGUE (la carpeta www del servidor aún no tiene el sistema)
  1. Subir visitas-privado/.htaccess a www/visitas-privado/, ANTES que todo lo demás.
  2. Subir el .env de producción a www/visitas-privado/ (no viene en el paquete). Permiso 644.
  3. Subir visitas-privado/storage y visitas-privado/version-$VERSION a www/visitas-privado/.
  4. Permiso 777 a www/visitas-privado/storage (Recurse into subdirectories, Apply to
     directories only).
  5. phpMyAdmin: elegir la base del sistema -> Importar -> base-de-datos/tablas-$VERSION.sql.
  6. Administrador: en el computador, php artisan users:create-admin --sql=paquete/administrador.sql;
     importarlo igual que las tablas y borrar el archivo.
  7. Revisar ANTES de abrir el sistema: crear www/visitas, subir ahí solo server-check.php y
     abrir https://<sitio>/visitas/server-check.php. Compara cada archivo y la base con lo
     esperado. Corregir lo que diga FALLA.
  8. Subir el contenido de la carpeta visitas a www/visitas, volver a abrir la revisión y, cuando
     no haya fallas, borrar server-check.php del servidor.
  9. Comprobar (docs/DESPLIEGUE.md, sección 10).

ACTUALIZACIÓN (ya hay una versión funcionando)
  0. Respaldar la base en phpMyAdmin (Exportar).
  1. Subir visitas-privado/version-$VERSION a www/visitas-privado/.
  2. Subir la carpeta visitas a www/ con el nombre visitas-nueva.
  3. Si la versión cambia las tablas, importar su SQL de actualización (docs/DESPLIEGUE.md,
     sección 8).
  4. Revisar ANTES de cambiar: subir server-check.php a www/visitas-nueva/ y abrir
     https://<sitio>/visitas-nueva/server-check.php. Corregir lo que diga FALLA y borrarlo.
  5. Renombrar www/visitas -> visitas-anterior y luego visitas-nueva -> visitas. Esperar
     unos segundos: PHP tarda en notar el cambio.
  6. Comprobar (docs/DESPLIEGUE.md, sección 10).
TXT

# --- 6. Revisión -------------------------------------------------------------------------------

step "6/6 Revisión del paquete"
check() { if eval "$2"; then echo "  OK  $1"; else fail "$1"; fi; }
check "sin archivos .env" '[ -z "$(find "$OUT" -name ".env*" -print -quit)" ]'
check "sin .htaccess dentro del código" '[ -z "$(find "$CODE" -name .htaccess -print -quit)" ]'
check "sin dependencias de desarrollo" '[ ! -d "$CODE/vendor/phpunit" ] && [ ! -d "$CODE/vendor/fakerphp" ]'
check "sin la carpeta hot de Vite" '[ ! -e "$OUT/visitas/hot" ]'
check "la entrada apunta a version-$VERSION" 'grep -q "/version-$VERSION'"'"';" "$OUT/visitas/index.php"'
check "estilos compilados" '[ -f "$OUT/visitas/build/manifest.json" ]'
check "PHP solo exige su versión, no extensiones" '! grep -q "extension_loaded" "$CODE/vendor/composer/platform_check.php"'
check "el SQL no borra tablas" '! grep -qi "DROP TABLE" "$OUT/base-de-datos/tablas-$VERSION.sql"'
check "el SQL trae las migraciones aplicadas" 'grep -q "INSERT INTO \`migrations\`" "$OUT/base-de-datos/tablas-$VERSION.sql"'
check "la lista de archivos calza con el paquete" '(cd "$OUT" && sha256sum --check --strict --quiet "visitas-privado/version-$VERSION/archivos.sha256")'

printf '\nListo: paquete/%s\n' "$VERSION"
printf '  visitas/                          %s archivos\n' "$(find "$OUT/visitas" -type f | wc -l)"
printf '  visitas-privado/version-%s/   %s archivos\n' "$VERSION" "$(find "$CODE" -type f | wc -l)"
printf '  base-de-datos/tablas-%s.sql   %s tablas\n' "$VERSION" "$(grep -c '^CREATE TABLE' "$OUT/base-de-datos/tablas-$VERSION.sql")"
echo "Qué subir y dónde: paquete/$VERSION/LEEME.txt"
