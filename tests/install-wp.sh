#!/usr/bin/env bash
# Installe un WordPress de test (SQLite, sans serveur de base de données) avec WP-CLI, Forminator et WPConsent.
# Usage : tests/install-wp.sh <dossier>
# Les archives sont gardées dans <dossier>/cache : une seconde installation ne retélécharge rien.
set -euo pipefail

W="${1:?dossier WordPress de test}"
mkdir -p "$W/cache"
# Chemin lisible par PHP (sous Windows, Git Bash donne /c/... ou /tmp/... : pwd -W donne C:/...)
W="$(cd "$W" && (pwd -W 2>/dev/null || pwd))"
C="$W/cache"

fetch() { [ -s "$C/$2" ] || curl -sSLf -o "$C/$2" "$1"; }
fetch https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar wp-cli.phar
fetch https://fr.wordpress.org/latest-fr_FR.zip wordpress.zip
fetch https://downloads.wordpress.org/plugin/sqlite-database-integration.zip sqlite.zip
fetch https://downloads.wordpress.org/plugin/forminator.latest-stable.zip forminator.zip
fetch https://downloads.wordpress.org/plugin/wpconsent-cookies-banner-privacy-suite.latest-stable.zip wpconsent.zip

if [ ! -f "$W/site/wp-load.php" ]; then
    rm -rf "$W/site" "$W/wordpress"
    (cd "$W" && unzip -q "$C/wordpress.zip" && mv wordpress site)
    for z in sqlite forminator wpconsent; do unzip -q -o "$C/$z.zip" -d "$W/site/wp-content/plugins/"; done
    P="$W/site/wp-content/plugins/sqlite-database-integration"
    sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$P#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" "$P/db.copy" > "$W/site/wp-content/db.php"
    cat > "$W/site/wp-config.php" <<EOF
<?php
define('DB_NAME', 'wp'); define('DB_USER', 'x'); define('DB_PASSWORD', 'x'); define('DB_HOST', 'localhost');
define('DB_CHARSET', 'utf8mb4'); define('DB_COLLATE', '');
define('DB_DIR', '$W/db/');
define('WP_DEBUG', true); define('WP_DEBUG_DISPLAY', true); define('DISABLE_WP_CRON', true);
\$table_prefix = 'wp_';
if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
require_once ABSPATH . 'wp-settings.php';
EOF
fi
echo "$W"
