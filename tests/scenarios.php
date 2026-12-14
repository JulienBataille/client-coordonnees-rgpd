<?php
/**
 * Profils de sites types. Chaque profil n'utilise que des API présentes dans la 5.1.3 et dans la 6.x
 * (options, Forminator, contenus), pour servir au test de migration comme aux tests fonctionnels.
 * Exécuté par WP-CLI : wp eval-file tests/scenarios.php <profil>
 */

function ccrgpd_test_form($name, array $fields)
{
    $wrappers = [];
    foreach ($fields as $i => $f) {
        $wrappers[] = ['wrapper_id' => 'wrapper-' . ($i + 1), 'fields' => [array_merge(['element_id' => $f['type'] . '-' . ($i + 1), 'cols' => 12], $f)]];
    }
    return Forminator_API::add_form($name, $wrappers, ['formName' => $name], 'publish');
}

function ccrgpd_test_options(array $options)
{
    foreach ($options as $k => $v) {
        update_option($k, $v);
    }
}

function ccrgpd_test_base()
{
    ccrgpd_test_options([
        'blogname' => 'Client Test',
        'client_email' => 'contact@client-test.fr',
        'client_tel' => '05 58 00 00 00',
        'client_address' => "1 rue de la Paix\n40000 Mont-de-Marsan",
        'client_responsable' => 'Camille Martin',
    ]);
}

function ccrgpd_test_scenarios()
{
    return [
        // Société sur l'infrastructure MATRYS, formulaire de contact, aucun traceur
        'societe' => function () {
            ccrgpd_test_base();
            ccrgpd_test_options([
                'client_profile' => 'societe', 'client_forme_juridique' => 'SAS', 'client_raison_sociale' => 'Client Test SAS',
                'client_capital' => '10 000 €', 'client_siret' => '12345678900012', 'client_siren' => '123456789',
                'client_rcs' => 'RCS Mont-de-Marsan 123 456 789', 'client_tva' => 'FR12123456789',
            ]);
            ccrgpd_test_form('Contact', [
                ['type' => 'name', 'field_label' => 'Nom'],
                ['type' => 'email', 'field_label' => 'Adresse professionnelle'],
                ['type' => 'phone', 'field_label' => 'Téléphone'],
                ['type' => 'textarea', 'field_label' => 'Votre message'],
            ]);
        },
        // Artisan en EI, hébergeur hors MATRYS détecté par le DNS, demande de devis, vidéo YouTube intégrée sans WPConsent
        'artisan' => function () {
            ccrgpd_test_base();
            ccrgpd_test_options([
                'client_profile' => 'artisan', 'client_forme_juridique' => 'EI', 'client_raison_sociale' => 'Menuiserie Test',
                'client_siret' => '98765432100015', 'client_siren' => '987654321', 'client_b2c' => '1',
                'client_mediateur_name' => 'CM2C', 'client_mediateur_url' => 'https://www.cm2c.net',
                'ccrgpd_host_detect' => ['status' => 'external', 'domain' => 'client-test.fr', 'ips' => ['137.74.114.55'], 'checked' => time(), 'last' => 'external', 'reason' => '', 'pending' => ''],
            ]);
            ccrgpd_test_form('Demande de devis', [
                ['type' => 'name', 'field_label' => 'Nom'],
                ['type' => 'email', 'field_label' => 'E-mail'],
                ['type' => 'text', 'field_label' => 'Nombre et type de bagages'],
                ['type' => 'date', 'field_label' => 'Date souhaitée'],
                ['type' => 'textarea', 'field_label' => 'Précisions'],
            ]);
            wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Réalisations',
                'post_content' => '<iframe src="https://www.youtube.com/embed/abc123"></iframe>']);
        },
        // Association, hébergeur OVH, traceur déclaré sans gestionnaire de consentement, Brevo en relais SMTP
        'association' => function () {
            ccrgpd_test_base();
            ccrgpd_test_options([
                'client_profile' => 'association', 'client_forme_juridique' => 'Association', 'client_raison_sociale' => 'Les Amis du Test',
                'client_rna' => 'W401000000', 'ccrgpd_host_mode' => 'ovh', 'ccrgpd_trackers' => ['ga4'],
                'wp_mail_smtp' => ['mail' => ['mailer' => 'sendinblue']],
            ]);
            ccrgpd_test_form('Adhésion', [
                ['type' => 'name', 'field_label' => 'Nom et prénom'],
                ['type' => 'email', 'field_label' => 'Email'],
                ['type' => 'address', 'field_label' => 'Adresse', 'street_address' => 'true', 'address_city' => 'true', 'address_zip' => 'true'],
                ['type' => 'consent', 'field_label' => 'Consentement'],
            ]);
        },
        // Collectivité : DPO, accessibilité, Matomo exempté, candidature avec fichier, traitement hors formulaire
        'collectivite' => function () {
            ccrgpd_test_base();
            ccrgpd_test_options([
                'client_profile' => 'collectivite', 'client_raison_sociale' => 'Commune de Test',
                'client_dpo_name' => 'Centre de gestion des Landes', 'client_dpo_email' => 'dpo@cdg40.fr',
                'ccrgpd_a11y_status' => 'partiel', 'ccrgpd_a11y_rate' => '62.5', 'ccrgpd_a11y_audit_date' => '2026-10-01',
                'ccrgpd_matomo_mode' => 'exempt', 'ccrgpd_matomo_url' => 'https://stats.test.fr/',
                'rgpd_settings' => ['forms' => [], 'manual' => [[
                    'enabled' => true, 'name' => 'Lettre d\'information', 'data' => 'Adresse e-mail',
                    'purpose' => 'Envoi de la lettre d\'information municipale', 'legal_basis' => 'consent', 'retention' => '3_years',
                    'recipients' => '', 'third_party' => 'Brevo',
                ]]],
            ]);
            ccrgpd_test_form('Candidature', [
                ['type' => 'name', 'field_label' => 'Nom'],
                ['type' => 'email', 'field_label' => 'Courriel'],
                ['type' => 'upload', 'field_label' => 'CV'],
            ]);
        },
        // Société avec WPConsent actif et formulaire déjà configuré à la main (finalité, données saisies)
        'wpconsent' => function () {
            ccrgpd_test_base();
            ccrgpd_test_options(['client_profile' => 'societe', 'client_forme_juridique' => 'SARL', 'client_raison_sociale' => 'Test SARL']);
            activate_plugin('wpconsent-cookies-banner-privacy-suite/wpconsent.php');
            $id = ccrgpd_test_form('Réservation', [
                ['type' => 'name', 'field_label' => 'Nom'],
                ['type' => 'email', 'field_label' => 'Email'],
                ['type' => 'number', 'field_label' => 'Nombre de personnes'],
            ]);
            update_option('rgpd_settings', ['forms' => ['forminator_' . $id => [
                'enabled' => true, 'name_override' => '', 'data_override' => "Nom, e-mail\nNombre de personnes",
                'purpose' => 'Gérer votre réservation', 'legal_basis' => 'contract', 'retention' => '1_year',
                'recipients' => '', 'third_party' => '', 'notice' => false,
            ]]]);
        },
        // Site sans formulaire ni traceur, jamais configuré
        'vitrine' => function () {
            ccrgpd_test_base();
        },
    ];
}

if (defined('WP_CLI') && WP_CLI && !empty($args[0])) {
    $scenarios = ccrgpd_test_scenarios();
    if (!isset($scenarios[$args[0]])) {
        WP_CLI::error('Profil inconnu : ' . $args[0]);
    }
    $scenarios[$args[0]]();
    // Pages légales, comme sur tout site du parc (permet l'archivage des versions et le contrôle par empreinte)
    foreach (['Mentions légales' => '[mentions_legales titre="0"]', 'Politique de confidentialité' => '[politique_confidentialite titre="0"]'] as $title => $content) {
        wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $content]);
    }
    // L'archivage est lancé à part par migration.sh : ici, une extension activée dans la même requête
    // (WPConsent) n'est pas encore initialisée et son shortcode échouerait
    // (retirée juste avant son passage : le vidage de cache, sur shutdown aussi, la reprogramme)
    add_action('shutdown', function () { remove_action('shutdown', ['CCRGPD_Versions', 'check'], 20); }, 19);
    WP_CLI::success('Profil ' . $args[0] . ' installé');
}
