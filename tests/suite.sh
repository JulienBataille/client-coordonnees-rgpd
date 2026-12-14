#!/usr/bin/env bash
# Tests fonctionnels de la copie de travail sur un site neuf.
# Usage : tests/suite.sh <dossier WordPress de test>
set -uo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
W="$(bash "$REPO/tests/install-wp.sh" "${1:?dossier WordPress de test}")" && [ -n "$W" ] || { echo "Installation du WordPress de test impossible" >&2; exit 1; }
WP="php $W/cache/wp-cli.phar --path=$W/site --quiet"
PLUGINS="$W/site/wp-content/plugins"

rm -rf "$W/db"; mkdir -p "$W/db"
$WP core install --url=https://client-test.fr --title="Client Test" --admin_user=admin --admin_password=admin --admin_email=admin@client-test.fr --skip-email
rm -rf "$PLUGINS/client-coordonnees-rgpd"; mkdir -p "$PLUGINS/client-coordonnees-rgpd"
(cd "$REPO" && tar -c --exclude=.git --exclude=tests --exclude=docs --exclude=.github . ) | tar -x -C "$PLUGINS/client-coordonnees-rgpd"
$WP plugin activate forminator client-coordonnees-rgpd
# Une requête pour poser le schéma (comme la première visite après activation)
$WP eval 'echo "";'
php "$W/cache/wp-cli.phar" --path="$W/site" eval-file "$REPO/tests/suite.php"
