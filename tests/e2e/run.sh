#!/bin/bash
# Browsertest mod en frisk udviklingsdatabase med fiktive testdata.
# Kræver, at udviklingsserveren kører på $BASE (standard http://localhost:8890).
set -e
DIR="$(cd "$(dirname "$0")" && pwd)"
WP_DIR="${WP_DIR:-/home/claude/wpdev/wordpress}"
rm -f "$WP_DIR/wp-content/database/fotoindeks.sqlite"
rm -rf "$WP_DIR/wp-content/uploads/fotoindeks"
php /home/claude/wpdev/install.php >/dev/null
WP_LOAD="$WP_DIR/wp-load.php" php "$DIR/../seed.php"
python3 -I "$DIR/ui_test.py"
python3 -I "$DIR/tools_test.py"
python3 -I "$DIR/mobile_test.py"
