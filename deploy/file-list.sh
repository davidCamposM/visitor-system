#!/usr/bin/env bash
#
# Escribe la lista de los archivos de un paquete, con la huella (SHA-256) de cada uno, en
# visitas-privado/version-X/archivos.sha256. Se sube con el código, y en el servidor
# deploy/server-check.php la usa para comprobar que no falte ningún archivo y que ninguno haya
# cambiado al subirlo. También anota las tablas y las carpetas de storage que deben existir.
#
# Uso: deploy/file-list.sh paquete/0.9.0     (deploy/package.sh ya lo hace solo)

set -euo pipefail

cd "$1"
CODE=$(printf '%s\n' visitas-privado/version-* | head -n 1)
[ -d "$CODE" ] || { echo "ERROR: $1 no es un paquete: falta visitas-privado/version-X." >&2; exit 1; }

# Se arma aparte para que la lista no se incluya a sí misma.
LIST=$(mktemp)
trap 'rm -f "$LIST"' EXIT
{
    echo "# tablas: $(sed -n 's/^CREATE TABLE `\([^`]*\)`.*/\1/p' base-de-datos/tablas-*.sql | sort | xargs)"
    echo "# storage: $(find visitas-privado/storage -type d | sort | xargs)"
    find visitas visitas-privado/.htaccess "$CODE" -type f ! -path "$CODE/archivos.sha256" -print0 \
        | sort -z | xargs -0 sha256sum
} > "$LIST"
install -m 644 "$LIST" "$CODE/archivos.sha256"
