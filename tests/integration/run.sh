#!/bin/bash
# Kører integrationstestene mod en frisk lokal WordPress (udviklingsmiljø med SQLite-oversætter eller MySQL).
# Brug: WP_DIR=/sti/til/wordpress tests/integration/run.sh
set -e
WP_DIR="${WP_DIR:-/home/claude/wpdev/wordpress}"
rm -f "$WP_DIR/wp-content/database/fotoindeks.sqlite"
php "$(dirname "$0")/../../../wpdev/install.php" >/dev/null 2>&1 || php /home/claude/wpdev/install.php >/dev/null
WP_LOAD="$WP_DIR/wp-load.php" php "$(dirname "$0")/run.php"
