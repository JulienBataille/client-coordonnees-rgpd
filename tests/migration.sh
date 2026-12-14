#!/usr/bin/env bash
# Test de migration : pour chaque profil de site, installe la version de référence (tag Git), installe le profil,
# capture le rendu public, remplace le plugin par la copie de travail, puis compare.
# Aucun écart n'est admis : la mise à jour ne doit modifier aucune page publique, sauf les lignes listées dans
# tests/expected-changes/<référence>.txt (changements de texte voulus depuis cette référence : « +ligne » ajoutée,
# « -ligne » retirée). Sans fichier pour la référence, aucun écart n'est admis.
#
# Usage : tests/migration.sh <dossier WordPress de test> [référence, par défaut le dernier tag v5.*] [profils séparés par des espaces]
set -uo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
W="$(bash "$REPO/tests/install-wp.sh" "${1:?dossier WordPress de test}")" && [ -n "$W" ] || { echo "Installation du WordPress de test impossible" >&2; exit 1; }
REF="${2:-$(git -C "$REPO" tag --list 'v5.*' --sort=-v:refname | head -1)}"
WP="php $W/cache/wp-cli.phar --path=$W/site --quiet"
PLUGINS="$W/site/wp-content/plugins"
OUT="$W/migration"
rm -rf "$OUT"; mkdir -p "$OUT/before" "$OUT/after"

install_ref() {
    rm -rf "$PLUGINS/client-coordonnees-rgpd"; mkdir -p "$PLUGINS/client-coordonnees-rgpd"
    git -C "$REPO" archive "$REF" | tar -x -C "$PLUGINS/client-coordonnees-rgpd"
}
install_work() {
    rm -rf "$PLUGINS/client-coordonnees-rgpd"; mkdir -p "$PLUGINS/client-coordonnees-rgpd"
    (cd "$REPO" && tar -c --exclude=.git --exclude=tests --exclude=docs --exclude=.github . ) | tar -x -C "$PLUGINS/client-coordonnees-rgpd"
}
EXPECTED="$REPO/tests/expected-changes/$REF.txt"
# Écarts non listés dans expected-changes.txt (vide = rien d'inattendu)
unexpected_diff() {
    diff "$1" "$2" | sed -n 's/^< /-/p; s/^> /+/p' | tr -d '\r' | { if [ -s "$EXPECTED" ]; then grep -vxFf <(grep -v '^#' "$EXPECTED" | tr -d '\r'); else cat; fi; }
}
has_php_error() { grep -E -q '(Warning|Notice|Deprecated|Fatal error|Parse error)( |:)' "$1"; }

SCENARIOS=${3:-}
[ -n "$SCENARIOS" ] || SCENARIOS=$(php -r 'function add_action(){} define("WP_CLI",false); require $argv[1]; echo implode(" ", array_keys(ccrgpd_test_scenarios()));' "$REPO/tests/scenarios.php")
FAIL=0
echo "Référence : $REF"
for s in $SCENARIOS; do
    rm -rf "$W/db"; mkdir -p "$W/db"
    $WP core install --url=https://client-test.fr --title="Client Test" --admin_user=admin --admin_password=admin --admin_email=admin@client-test.fr --skip-email
    install_ref
    $WP plugin activate forminator client-coordonnees-rgpd
    $WP eval-file "$REPO/tests/scenarios.php" "$s"
    # Archive l'état publié par la référence (fait d'ordinaire par le cron quotidien), comme sur un site en service
    $WP eval 'CCRGPD_Versions::check();'
    $WP eval-file "$REPO/tests/render.php" > "$OUT/before/$s.html" 2>&1
    install_work
    $WP eval-file "$REPO/tests/render.php" > "$OUT/after/$s.html" 2>&1
    $WP eval-file "$REPO/tests/render.php" > "$OUT/after/$s.2.html" 2>&1
    # Contrôle par empreinte de la migration : aucune page légale ne doit avoir changé
    MIG=$($WP eval '$r = class_exists("CCRGPD_Migration") ? CCRGPD_Migration::report() : null; echo $r === null ? "absent" : ($r["changed"] === null ? "non-fait" : (implode(",", $r["changed"]) ?: "rien"));' 2>&1)

    if has_php_error "$OUT/before/$s.html" || has_php_error "$OUT/after/$s.html"; then
        echo "ÉCHEC $s : erreur PHP dans le rendu"; grep -E -m3 '(Warning|Notice|Deprecated|Fatal error)' "$OUT/after/$s.html" "$OUT/before/$s.html"; FAIL=1
    elif [ -n "$(unexpected_diff "$OUT/before/$s.html" "$OUT/after/$s.html")" ]; then
        echo "ÉCHEC $s : le rendu public change à la mise à jour"; unexpected_diff "$OUT/before/$s.html" "$OUT/after/$s.html" | head -40; FAIL=1
    elif [ "$MIG" != "rien" ] && [ "$MIG" != "absent" ] && ! [ -s "$EXPECTED" ]; then
        echo "ÉCHEC $s : contrôle d'empreinte de la migration = $MIG"; FAIL=1
    elif ! diff -q "$OUT/after/$s.html" "$OUT/after/$s.2.html" >/dev/null; then
        echo "ÉCHEC $s : le rendu change entre deux visites après la mise à jour"; diff -u "$OUT/after/$s.html" "$OUT/after/$s.2.html" | head -20; FAIL=1
    else
        echo "ok $s ($(wc -c < "$OUT/after/$s.html") octets, empreinte : $MIG$(diff -q "$OUT/before/$s.html" "$OUT/after/$s.html" >/dev/null || echo ', écarts attendus seulement'))"
    fi
done
exit $FAIL
