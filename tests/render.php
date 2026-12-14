<?php
/**
 * Rendu public du plugin : tout ce qu'un visiteur peut voir. Sert au test de migration (avant / après).
 * Exécuté par WP-CLI : wp eval-file tests/render.php
 */
$shortcodes = ['mentions_legales', 'politique_confidentialite', 'rgpd_mentions', 'rgpd_droits', 'rgpd_cookies',
    'client_tel', 'client_email', 'client_address', 'client_mediateur', 'mention_accessibilite', 'declaration_accessibilite'];

foreach ($shortcodes as $sc) {
    echo "\n===== [$sc] =====\n";
    $html = do_shortcode('[' . $sc . ']');
    // L'e-mail est encodé au hasard à chaque affichage (antispambot) : on décode les entités numériques
    $html = preg_replace_callback('/&#(x?[0-9a-f]+);/i', function ($m) {
        return mb_chr($m[1][0] === 'x' || $m[1][0] === 'X' ? hexdec(substr($m[1], 1)) : (int) $m[1], 'UTF-8');
    }, $html);
    // Une balise par ligne : un écart se lit directement dans le diff
    echo preg_replace('/>\s*</', ">\n<", $html);
}
// Le rendu ne doit produire aucun avertissement PHP
echo "\n";
