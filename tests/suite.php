<?php
/**
 * Tests fonctionnels de la 6.x, sur un site neuf (aucune version antérieure installée).
 * Exécuté par WP-CLI : wp eval-file tests/suite.php
 * Sortie : une ligne par contrôle (ok / ÉCHEC), code de retour 1 au premier échec constaté en fin de suite.
 */
require_once __DIR__ . '/scenarios.php';

$GLOBALS['ccrgpd_fail'] = 0;
$GLOBALS['ccrgpd_php_errors'] = [];
set_error_handler(function ($no, $msg, $file, $line) {
    if (strpos(str_replace('\\', '/', $file), 'client-coordonnees-rgpd') !== false) {
        $GLOBALS['ccrgpd_php_errors'][] = "$msg ($file:$line)";
    }
    return false;
});

function ccrgpd_assert($label, $cond, $detail = '')
{
    if ($cond) {
        echo "ok    $label\n";
    } else {
        echo "ÉCHEC $label" . ($detail !== '' ? " : $detail" : '') . "\n";
        $GLOBALS['ccrgpd_fail'] = 1;
    }
}

function ccrgpd_refresh()
{
    CCRGPD_Shortcodes::reset_forms_cache();
    CCRGPD_Checks::all(true);
}

function ccrgpd_codes()
{
    return array_column(CCRGPD_Checks::all(true), 'level', 'code');
}

function ccrgpd_policy()
{
    CCRGPD_Shortcodes::reset_forms_cache();
    return html_entity_decode(do_shortcode('[politique_confidentialite titre="0"]'), ENT_QUOTES, 'UTF-8');
}

wp_set_current_user(1);
$generic = CCRGPD_Shortcodes::t('pc_form_data_generic');

// ---------- Installation neuve ----------
ccrgpd_assert('installation neuve : schéma 6 posé sans migration', (int) get_option('ccrgpd_db_version') === CCRGPD_Migration::VERSION && CCRGPD_Migration::report() === null,
    'db_version=' . get_option('ccrgpd_db_version') . ', rapport=' . wp_json_encode(CCRGPD_Migration::report()));

ccrgpd_test_base();
update_option('client_raison_sociale', 'Test SARL');
update_option('client_profile', 'societe');

// ---------- Formulaire créé après coup : phrase générique ----------
$fid = ccrgpd_test_form('Contact', [
    ['type' => 'name', 'field_label' => 'Nom'],
    ['type' => 'email', 'field_label' => 'Email'],
    ['type' => 'textarea', 'field_label' => 'Message'],
]);
$id = 'forminator_' . $fid;
ccrgpd_refresh();
$form = CCRGPD_Shortcodes::get_all_forms()[$id] ?? null;
ccrgpd_assert('formulaire Forminator lu', $form !== null);
$proposed = trim(wp_strip_all_tags(CCRGPD_Shortcodes::proposed_data_html($form)));
$policy = ccrgpd_policy();
ccrgpd_assert('nouveau formulaire : phrase générique publiée', strpos($policy, $generic) !== false);
ccrgpd_assert('nouveau formulaire : texte proposé non publié', strpos($policy, 'adresse e-mail') === false, $proposed);
ccrgpd_assert('nouveau formulaire : état « none »', CCRGPD_Shortcodes::form_validation($form, [])['state'] === 'none');
ccrgpd_assert('nouveau formulaire : alerte validation', (ccrgpd_codes()['validation_' . $id] ?? '') === 'warning');

// ---------- Validation « maintenant » ----------
$base = ['enabled' => '1', 'purpose' => 'Répondre à vos demandes', 'legal_basis' => 'legitimate_interest', 'retention' => '3_years', 'processors_present' => '1'];
update_option('rgpd_settings', ['forms' => [$id => $base + ['validation' => 'now']]]);
$config = get_option('rgpd_settings')['forms'][$id];
ccrgpd_assert('validation : enregistrée par l\'utilisateur', ($config['validation']['by'] ?? '') === wp_get_current_user()->user_login, wp_json_encode($config['validation'] ?? null));
ccrgpd_assert('validation : texte figé', ($config['data_auto'] ?? '') === CCRGPD_Shortcodes::proposed_data_html($form));
$policy = ccrgpd_policy();
ccrgpd_assert('validation : texte proposé publié', strpos($policy, 'adresse e-mail') !== false && strpos($policy, $generic) === false);
ccrgpd_assert('validation : plus d\'alerte', !isset(ccrgpd_codes()['validation_' . $id]));

// Un enregistrement ordinaire (« keep ») conserve la validation
$at = $config['validation']['at'];
update_option('rgpd_settings', ['forms' => [$id => $base + ['validation' => 'keep', 'purpose' => 'Répondre à vos messages']]]);
$config = get_option('rgpd_settings')['forms'][$id];
ccrgpd_assert('enregistrement « keep » : validation conservée', ($config['validation']['at'] ?? 0) === $at && !empty($config['data_auto']));

// ---------- Champs modifiés : état « stale », texte validé conservé ----------
Forminator_API::add_form_field($fid, 'phone', ['field_label' => 'Téléphone']);
ccrgpd_refresh();
$form = CCRGPD_Shortcodes::get_all_forms()[$id];
ccrgpd_assert('champ ajouté : état « stale »', CCRGPD_Shortcodes::form_validation($form, $config)['state'] === 'stale');
ccrgpd_assert('champ ajouté : alerte', (ccrgpd_codes()['stale_' . $id] ?? '') === 'warning');
$policy = ccrgpd_policy();
ccrgpd_assert('champ ajouté : le texte publié reste celui validé', strpos($policy, 'téléphone') === false && strpos($policy, 'adresse e-mail') !== false);

// ---------- Retour à « non validé » ----------
update_option('rgpd_settings', ['forms' => [$id => $base + ['validation' => 'none']]]);
ccrgpd_assert('« none » : phrase générique de nouveau', strpos(ccrgpd_policy(), $generic) !== false);

// ---------- Texte saisi à la main : publié et vaut validation ----------
update_option('rgpd_settings', ['forms' => [$id => $base + ['data_override' => "Nom, e-mail, téléphone\nMessage libre"]]]);
$config = get_option('rgpd_settings')['forms'][$id];
$policy = ccrgpd_policy();
ccrgpd_assert('texte saisi : publié tel quel', strpos($policy, 'Nom, e-mail, téléphone') !== false);
ccrgpd_assert('texte saisi : état « valid »', CCRGPD_Shortcodes::form_validation($form, $config)['state'] === 'valid');

// ---------- Analyse des champs : CV et commune (texte proposé seulement) ----------
$cid = ccrgpd_test_form('Candidature spontanée', [
    ['type' => 'name', 'field_label' => 'Nom'],
    ['type' => 'text', 'field_label' => 'Commune'],
    ['type' => 'upload', 'field_label' => 'CV'],
]);
ccrgpd_refresh();
$cform = CCRGPD_Shortcodes::get_all_forms()['forminator_' . $cid];
$cproposed = wp_strip_all_tags(CCRGPD_Shortcodes::proposed_data_html($cform));
ccrgpd_assert('« CV » en données professionnelles, sigle en capitales', (bool) preg_match('/Données professionnelles : [^\n]*\bCV\b/u', $cproposed), $cproposed);
ccrgpd_assert('commune seule : « commune », pas « adresse postale »', (bool) preg_match('/Identité et coordonnées : [^\n]*commune/u', $cproposed) && strpos($cproposed, 'adresse postale') === false && stripos($cproposed, 'Informations sur votre demande') === false, $cproposed);
$aid = ccrgpd_test_form('Livraison', [
    ['type' => 'text', 'field_label' => 'Adresse'],
    ['type' => 'text', 'field_label' => 'Commune'],
    ['type' => 'text', 'field_label' => 'Code postal'],
]);
ccrgpd_refresh();
$aproposed = wp_strip_all_tags(CCRGPD_Shortcodes::proposed_data_html(CCRGPD_Shortcodes::get_all_forms()['forminator_' . $aid]));
ccrgpd_assert('rue ou adresse demandée : « adresse postale » une seule fois', substr_count($aproposed, 'adresse postale') === 1 && strpos($aproposed, 'commune') === false, $aproposed);
ccrgpd_assert('formulaire déjà validé : texte figé malgré la nouvelle analyse', strpos(ccrgpd_policy(), 'Nom, e-mail, téléphone') !== false);

// ---------- Médiation : délai d'un an ----------
update_option('client_b2c', '1');
update_option('client_mediateur_name', 'CM2C');
$ml = html_entity_decode(do_shortcode('[mentions_legales titre="0"]'), ENT_QUOTES, 'UTF-8');
ccrgpd_assert('médiation : délai d\'un an publié', strpos($ml, 'délai d\'un an') !== false && strpos($ml, 'L.612-2') !== false);
delete_option('client_b2c');
ccrgpd_assert('sans clientèle de particuliers : pas de médiation', strpos(html_entity_decode(do_shortcode('[mentions_legales titre="0"]'), ENT_QUOTES, 'UTF-8'), 'délai d\'un an') === false);

// ---------- Situation des cookies ----------
delete_option('ccrgpd_trackers_verified');
ccrgpd_refresh();
ccrgpd_assert('cookies non vérifiés : situation « undeclared »', CCRGPD_Trackers::situation() === 'undeclared');
ccrgpd_assert('cookies non vérifiés : avertissement (pas d\'erreur)', (ccrgpd_codes()['unverified'] ?? '') === 'warning');
update_option('ccrgpd_trackers_verified', '1');
ccrgpd_assert('cookies vérifiés : situation « none »', CCRGPD_Trackers::situation() === 'none' && !isset(ccrgpd_codes()['unverified']));
update_option('ccrgpd_trackers_verified', 'migration');
ccrgpd_assert('origine « migration » acceptée', CCRGPD_Trackers::verified() === 'migration' && CCRGPD_Trackers::situation() === 'none');
update_option('ccrgpd_trackers_verified', 'n\'importe quoi');
ccrgpd_assert('valeur inconnue refusée par la validation des réglages', CCRGPD_Trackers::verified() !== 'n\'importe quoi', var_export(get_option('ccrgpd_trackers_verified'), true));

// ---------- Sous-traitants : la détection ne publie rien ----------
update_option('wp_mail_smtp', ['mail' => ['mailer' => 'sendinblue']]);
ccrgpd_refresh();
$names = function () { return array_column(CCRGPD_Processors::public_list(), 'name'); };
ccrgpd_assert('Brevo détecté', isset(CCRGPD_Processors::detected()['brevo']));
ccrgpd_assert('jamais enregistré : Brevo non publié', !preg_grep('/Brevo/i', $names()), implode(', ', $names()));
ccrgpd_assert('jamais enregistré : alerte', (ccrgpd_codes()['processors_unset'] ?? '') === 'warning');
$s = get_option('rgpd_settings');
$s['processors'] = ['configured' => '1', 'enabled' => ['brevo']];
update_option('rgpd_settings', $s);
ccrgpd_refresh();
ccrgpd_assert('enregistré : Brevo publié', (bool) preg_grep('/Brevo/i', $names()), implode(', ', $names()));
ccrgpd_assert('enregistré : plus d\'alerte', !isset(ccrgpd_codes()['processors_unset']));
ccrgpd_assert('réglage du formulaire conservé par l\'écriture partielle', !empty(get_option('rgpd_settings')['forms'][$id]['enabled']));

// ---------- Hébergeur hors Matrys-Tech ----------
update_option('ccrgpd_host_detect', ['status' => 'external', 'domain' => 'client-test.fr', 'ips' => ['137.74.114.55'], 'checked' => time(), 'last' => 'external', 'reason' => '', 'pending' => '']);
ccrgpd_refresh();
$ml = html_entity_decode(do_shortcode('[mentions_legales titre="0"]'), ENT_QUOTES, 'UTF-8');
ccrgpd_assert('DNS externe : « Hébergeur à renseigner »', stripos($ml, 'renseigner') !== false);
ccrgpd_assert('DNS externe : erreur host_external', (ccrgpd_codes()['host_external'] ?? '') === 'error');

// ---------- Référence archivée périmée (cas konclav : 5.1.3 jamais archivée) ----------
wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Politique', 'post_content' => '[politique_confidentialite titre="0"]']);
CCRGPD_Tools::reset_page_cache();
$state = CCRGPD_Versions::state();
$state['politique'] = ['hash' => 'texte-5.1.2', 'date' => strtotime('2026-12-09 16:41'), 'post' => 0];
update_option(CCRGPD_Versions::OPTION, $state, false);
CCRGPD_Migration::compare_fingerprints(['date' => time(), 'trackers' => 'none', 'forms' => [], 'processors' => null, 'changed' => null]);
$codes = ccrgpd_codes();
ccrgpd_assert('écart à la migration : avertissement, pas erreur', ($codes['migration_changed'] ?? '') === 'warning', var_export($codes['migration_changed'] ?? null, true));
$msg = implode(' ', array_column(array_filter(CCRGPD_Checks::all(true), function ($c) { return $c['code'] === 'migration_changed'; }), 'message'));
ccrgpd_assert('écart à la migration : date de la référence et piste 5.1.3', strpos($msg, '09/12/2026') !== false && strpos($msg, '5.1.3') !== false, $msg);
ob_start();
CCRGPD_Admin::render_page();
ccrgpd_assert('écart à la migration : bouton « J\'ai relu »', strpos(ob_get_clean(), 'ccrgpd_migration_ack') !== false);
CCRGPD_Migration::acknowledge();
$report = CCRGPD_Migration::report();
ccrgpd_assert('« J\'ai relu » : alerte retirée, trace conservée', !isset(ccrgpd_codes()['migration_changed']) && ($report['acknowledged']['docs'] ?? []) === ['politique'] && $report['acknowledged']['by'] === wp_get_current_user()->user_login);

// ---------- Archivage à chaque changement de version du plugin ----------
update_option('ccrgpd_versions_plugin', '5.1.3', false);
CCRGPD_Versions::on_plugin_version();
CCRGPD_Versions::check();
$state = CCRGPD_Versions::state();
ccrgpd_assert('nouvelle version : texte archivé', ($state['politique']['hash'] ?? '') === CCRGPD_Versions::fingerprint(CCRGPD_Versions::render('politique')) && get_option('ccrgpd_versions_plugin') === CCRGPD_VERSION);
$count = function () { return count(get_posts(['post_type' => CCRGPD_Versions::POST_TYPE, 'post_status' => 'private', 'meta_key' => '_ccrgpd_doc', 'meta_value' => 'politique', 'numberposts' => -1, 'fields' => 'ids'])); };
$before = $count();
$good = CCRGPD_Versions::state()['politique']['hash'];
$st = CCRGPD_Versions::state(); $st['politique']['hash'] = 'lu-perime'; update_option(CCRGPD_Versions::OPTION, $st, false);
CCRGPD_Versions::check();
ccrgpd_assert('état périmé (requête simultanée) : pas de doublon d\'archive', $count() === $before && CCRGPD_Versions::state()['politique']['hash'] === $good, $before . ' -> ' . $count());
global $wpdb;
$set_lock = function ($ts) use ($wpdb) {
    $wpdb->delete($wpdb->options, ['option_name' => 'ccrgpd_versions_lock']);
    $wpdb->insert($wpdb->options, ['option_name' => 'ccrgpd_versions_lock', 'option_value' => (string) $ts, 'autoload' => 'no']);
};
$lock_row = function () use ($wpdb) { return $wpdb->get_var("SELECT option_value FROM {$wpdb->options} WHERE option_name = 'ccrgpd_versions_lock'"); };
wp_clear_scheduled_hook(CCRGPD_Versions::RETRY);
$set_lock(time());
$st = CCRGPD_Versions::state(); $st['politique']['hash'] = 'autre'; update_option(CCRGPD_Versions::OPTION, $st, false);
ccrgpd_assert('verrou tenu par une autre requête : contrôle ignoré', CCRGPD_Versions::check() === [] && CCRGPD_Versions::state()['politique']['hash'] === 'autre' && $lock_row() !== null);
ccrgpd_assert('contrôle ignoré : replanifié dans une minute', (int) wp_next_scheduled(CCRGPD_Versions::RETRY) > time() && (int) wp_next_scheduled(CCRGPD_Versions::RETRY) <= time() + 61);
$set_lock(time() - 120);
CCRGPD_Versions::check();
ccrgpd_assert('verrou périmé (requête interrompue) : repris, contrôle fait, verrou levé', CCRGPD_Versions::state()['politique']['hash'] === $good && $count() === $before && $lock_row() === null);
CCRGPD_Versions::check();
ccrgpd_assert('verrou libre : contrôle fait, verrou levé', $lock_row() === null && $count() === $before);
ccrgpd_assert('archive : version du plugin notée', get_post_meta((int) $state['politique']['post'], '_ccrgpd_plugin', true) === CCRGPD_VERSION);

// ---------- Plus aucune trace du scanner ----------
ccrgpd_assert('classes retirées', !class_exists('CCRGPD_Scanner', false) && !class_exists('CCRGPD_Form_Usage', false));
ccrgpd_assert('aucune tâche planifiée du scanner', !wp_next_scheduled('ccrgpd_weekly_scan') && !wp_next_scheduled('ccrgpd_wpconsent_sync'));
$status = CCRGPD_Checks::status();
ccrgpd_assert('status : clés 6.0', array_key_exists('cookies_verified', $status) && !array_key_exists('scan', $status) && isset($status['forms'][0]['validation']['state']));

// ---------- Écran d'administration rendu sans erreur ----------
ob_start();
CCRGPD_Admin::render_page();
$admin = ob_get_clean();
ccrgpd_assert('écran d\'administration rendu', strpos($admin, '[validation]') !== false && strpos($admin, 'ccrgpd-rescan') === false);

ccrgpd_assert('aucune erreur PHP du plugin', !$GLOBALS['ccrgpd_php_errors'], implode(' | ', array_slice($GLOBALS['ccrgpd_php_errors'], 0, 3)));

if ($GLOBALS['ccrgpd_fail']) {
    WP_CLI::halt(1);
}
WP_CLI::success('Suite 6.0 : tous les contrôles passent');
