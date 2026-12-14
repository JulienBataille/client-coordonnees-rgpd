<?php
/**
 * Contrôles de conformité du site : onglet « Conformité », compteur du menu, ability ccrgpd/status.
 * Messages en texte brut (pas de HTML) pour être relus tels quels par MCP ou REST.
 */
defined('ABSPATH') || exit;

class CCRGPD_Checks
{
    private static $cache = null;

    /**
     * @return array [['level' => error|warning|info, 'tab' => 'juridique', 'code' => string, 'message' => string], ...]
     */
    public static function all($refresh = false)
    {
        if (self::$cache !== null && !$refresh) {
            return self::$cache;
        }
        $c = [];
        $add = function ($level, $tab, $code, $message) use (&$c) {
            $c[] = compact('level', 'tab', 'code', 'message');
        };

        $profile = (string) get_option('client_profile', '');
        $forme = (string) get_option('client_forme_juridique', '');
        $b2c = (bool) get_option('client_b2c');

        // ---------- Coordonnées et identité ----------
        if (!get_option('client_email')) $add('error', 'coordonnees', 'email', 'E-mail de contact non renseigné.');
        if (!get_option('client_address') && !get_option('client_address_siege')) $add('error', 'coordonnees', 'address', 'Aucune adresse renseignée.');
        $tel = (string) get_option('client_tel');
        if ($tel === '') {
            $add('warning', 'coordonnees', 'tel', 'Téléphone non renseigné : la LCEN impose un numéro de téléphone dans les mentions légales.');
        } elseif (!CCRGPD_Phone::is_valid($tel, CCRGPD_Settings::get('client_country'))) {
            $add('warning', 'coordonnees', 'tel_format', sprintf('Téléphone « %s » peu plausible : vérifiez le lien tel: généré.', $tel));
        }
        if (!get_option('client_raison_sociale')) $add('error', 'juridique', 'raison_sociale', 'Raison sociale non renseignée (le nom du site est utilisé à la place).');
        if (!get_option('client_responsable')) $add('error', 'juridique', 'responsable', 'Directeur de la publication non renseigné.');
        if ($profile === '') $add('warning', 'juridique', 'profile', 'Profil de structure non choisi : les mentions propres au profil (RNE, DPO, médiation) ne peuvent pas être contrôlées.');

        // ---------- Profil ----------
        if ($profile === 'societe') {
            if (!get_option('client_rcs')) $add('warning', 'juridique', 'rcs', 'Société commerciale sans numéro RCS.');
            if (in_array($forme, CCRGPD_Constants::FORMES_CAPITAL, true) && !get_option('client_capital')) {
                $add('warning', 'juridique', 'capital', sprintf('Capital social non renseigné pour une %s.', $forme));
            }
        }
        if ($profile === 'artisan' && $forme === 'EI' && get_option('client_rcs')) {
            $add('warning', 'juridique', 'rcs_ei', 'Artisan en entreprise individuelle avec un RCS : un artisan est immatriculé au RNE ; le RCS n\'existe que s\'il exerce aussi une activité commerciale. À vérifier.');
        }
        if ($profile === 'artisan' && strlen(preg_replace('/\D/', '', (string) (get_option('client_siren') ?: get_option('client_siret')))) < 9) {
            $add('warning', 'juridique', 'siren', 'SIREN absent : la mention d\'immatriculation au RNE ne peut pas être affichée.');
        }
        if ($profile === 'liberal' && !get_option('client_profession_title')) {
            $add('info', 'juridique', 'profession', 'Profession libérale : si elle est réglementée, renseignez le titre, l\'ordre et les règles professionnelles.');
        }
        if ($profile === 'association' && get_option('client_tva')) {
            $add('warning', 'juridique', 'tva_asso', 'N° de TVA renseigné pour une association : la plupart ne sont pas assujetties. Il est publié dans les mentions légales.');
        }
        if ($profile === 'collectivite') {
            if (!get_option('client_dpo_name') && !get_option('client_dpo_email')) {
                $add('error', 'juridique', 'dpo', 'Collectivité sans délégué à la protection des données : sa désignation est obligatoire et ses coordonnées doivent figurer dans la politique.');
            }
            if (!get_option('ccrgpd_a11y_status')) {
                $add('error', 'accessibilite', 'a11y', 'Collectivité : la mention « Accessibilité : ... » et la déclaration d\'accessibilité sont obligatoires.');
            }
        }

        // ---------- Médiation ----------
        if ($b2c && !get_option('client_mediateur_name')) {
            $add('error', 'juridique', 'mediateur', 'Clientèle de particuliers sans médiateur de la consommation : ses coordonnées doivent figurer sur le site.');
        } elseif ($b2c && !get_option('client_mediateur_url')) {
            $add('warning', 'juridique', 'mediateur_url', 'Médiateur sans adresse de site internet.');
        }
        if (!$b2c && in_array($profile, ['societe', 'artisan', 'liberal'], true)) {
            $add('info', 'juridique', 'b2c', 'Clientèle de particuliers non cochée : si le client vend à des particuliers, le médiateur de la consommation est obligatoire.');
        }

        // ---------- Hébergeur ----------
        $host = CCRGPD_Shortcodes::host();
        if ($host['mode'] === 'custom' && (!$host['name'] || !$host['address'] || !$host['tel'])) {
            $add('error', 'agence', 'host', 'Hébergeur saisi à la main incomplet : nom, adresse et téléphone sont obligatoires (LCEN).');
        }
        $dns = CCRGPD_Hosting::state();
        if (!empty($host['missing'])) {
            $add('error', 'agence', 'host_external', sprintf('Le domaine %s pointe sur %s, hors de l\'infrastructure Matrys-Tech : les mentions légales affichent « Hébergeur à renseigner ». Choisissez l\'hébergeur réel dans l\'onglet Agence & hébergeur (LCEN).', $dns['domain'], implode(', ', $dns['ips']) ?: 'une autre adresse'));
        } elseif ($host['mode'] === 'matrys' && $dns['pending'] === 'external') {
            $add('warning', 'agence', 'host_pending', sprintf('Le domaine %s semble ne plus pointer sur Matrys-Tech (%s). MATRYS reste publié jusqu\'à un second contrôle concordant (retenté toutes les heures) ou un contrôle manuel.', $dns['domain'], implode(', ', $dns['ips'])));
        } elseif ($host['mode'] === 'matrys' && $dns['checked'] && $dns['last'] === 'unknown') {
            $add('info', 'agence', 'host_unknown', 'Hébergement non vérifiable par le DNS : ' . $dns['reason'] . ' MATRYS reste affiché comme hébergeur.');
        } elseif ($host['mode'] !== 'matrys' && $dns['status'] === 'matrys') {
            $add('warning', 'agence', 'host_is_matrys', sprintf('Le domaine %s pointe sur l\'infrastructure Matrys-Tech, mais l\'hébergeur déclaré est « %s ». À vérifier.', $dns['domain'], $host['name'] ?: 'non renseigné'));
        }

        // ---------- Accessibilité ----------
        $ecommerce = class_exists('WooCommerce') || defined('SURECART_PLUGIN_FILE') || class_exists('SureCart');
        if ($ecommerce && !get_option('ccrgpd_a11y_status')) {
            $add('warning', 'accessibilite', 'a11y_ecommerce', 'Vente en ligne détectée : depuis le 28 juin 2025, les informations d\'accessibilité sont obligatoires sauf pour les micro-entreprises.');
        }
        if (get_option('ccrgpd_a11y_status') && !CCRGPD_Shortcodes::a11y_url()) {
            $add('warning', 'outils', 'a11y_page', 'Statut d\'accessibilité renseigné mais aucune page publiée ne porte [declaration_accessibilite].');
        }

        // ---------- Pages ----------
        if (!CCRGPD_Tools::find_page('mentions_legales')) $add('error', 'outils', 'page_ml', 'Aucune page publiée ne contient [mentions_legales].');
        if (!CCRGPD_Tools::find_page('politique_confidentialite')) $add('error', 'outils', 'page_pc', 'Aucune page publiée ne contient [politique_confidentialite].');
        if (!CCRGPD_Tools::wp_privacy_page()) {
            $add('warning', 'outils', 'wp_privacy', 'Page de confidentialité non déclarée dans Réglages > Confidentialité : le lien standard de WordPress (formulaire de commentaires, pied de page de certains thèmes) est absent.');
        } elseif (CCRGPD_Tools::find_page('politique_confidentialite') && CCRGPD_Tools::wp_privacy_page() !== CCRGPD_Tools::find_page('politique_confidentialite')) {
            $add('info', 'outils', 'wp_privacy_other', 'La page de confidentialité déclarée dans WordPress n\'est pas celle qui porte [politique_confidentialite].');
        }

        foreach (['mentions_legales', 'politique_confidentialite', 'declaration_accessibilite'] as $sc) {
            $pid = CCRGPD_Tools::find_page($sc);
            if ($pid && !preg_match('/\[' . $sc . '[^\]]*\b(titre|title)\s*=\s*["\']?(0|false|non|no)/i', (string) get_post_field('post_content', $pid))) {
                $add('info', 'outils', 'h1_' . $sc, sprintf('Page « %s » : [%s] imprime son propre H1. Si le thème affiche déjà le titre de la page, ajoutez titre="0" au shortcode.', get_the_title($pid), $sc));
            }
        }

        // ---------- Traceurs ----------
        // Publié = inventaire WPConsent (ou déclaration sans WPConsent). La détection ne produit que des écarts.
        $situation = CCRGPD_Trackers::situation();
        $pub = CCRGPD_Trackers::published();
        $detected = CCRGPD_Trackers::detected();
        $label = function ($k) { return CCRGPD_Trackers::CATALOG[$k]['label'] ?? $k; };
        $gaps = CCRGPD_Trackers::gaps();
        $wpc = CCRGPD_Trackers::source() === 'wpconsent';

        if ($situation === 'unmanaged') {
            $names = implode(', ', array_map(function ($t) { return $t['label']; }, CCRGPD_Trackers::consent_required()));
            $add('error', 'cookies', 'unmanaged', sprintf('Traceurs déclarés sans gestionnaire de consentement (%s) : site non conforme. Règle MATRYS : un traceur, c\'est WPConsent.', $names));
        }
        if ($situation === 'undeclared') {
            $keys = CCRGPD_Trackers::detected_consent_keys();
            if ($keys) {
                $add('error', 'cookies', 'undeclared', sprintf('Traceurs détectés sans gestionnaire de consentement ni déclaration (%s) : la politique ne peut pas les lister. Installez WPConsent (règle MATRYS : un traceur, c\'est WPConsent) ou retirez-les.', implode(', ', array_map($label, $keys))));
            } else {
                $add('warning', 'cookies', 'unverified', 'Situation des cookies non vérifiée : la politique publie une mention prudente. Vérifiez dans le navigateur (cookies, stockage, appels vers d\'autres domaines) puis indiquez « Vérifié » dans l\'onglet Cookies & traceurs, ou déclarez les services.');
            }
        }
        if ($wpc) {
            foreach ($gaps['missing'] as $k => $sources) {
                if (empty(CCRGPD_WPConsent::SLUGS[$k])) {
                    $how = 'à ajouter à la main dans WPConsent (absent de sa bibliothèque)';
                } else {
                    $how = 'bouton « Ajouter à WPConsent » dans l\'onglet Cookies & traceurs';
                }
                $where = $sources ? ' (' . implode(' ; ', array_slice((array) $sources, 0, 2)) . ')' : '';
                $add('error', 'cookies', 'wpc_missing_' . $k, sprintf('%s détecté%s mais absent de WPConsent : la bannière ne le gère pas et la politique ne le liste pas. %s.', $label($k), $where, ucfirst($how)));
            }
            foreach (CCRGPD_WPConsent::added_log() as $k => $entry) {
                if (time() - (int) ($entry['time'] ?? 0) < 30 * DAY_IN_SECONDS) {
                    $add('info', 'cookies', 'wpc_added_' . $k, sprintf('%s ajouté à WPConsent le %s (%s) : vérifiez sa catégorie et ses cookies.', $label($k), wp_date('d/m/Y', (int) $entry['time']), ($entry['source'] ?? '') === 'gtm' ? 'balise du conteneur GTM, ajout automatique (version antérieure à 6.0)' : 'ajout manuel'));
                }
            }
            $unknown = array_values(array_unique(array_map(function ($s) { return $s['name']; }, array_filter(CCRGPD_WPConsent::inventory(), function ($s) { return $s['key'] === ''; }))));
            if ($unknown) {
                $add('info', 'rgpd', 'wpc_unknown', sprintf('Services WPConsent hors catalogue (%s) : listés par la bannière et la politique, mais leur éditeur n\'est pas ajouté d\'office aux sous-traitants. Ajoutez-le dans l\'onglet Registre RGPD s\'il reçoit des données.', implode(', ', $unknown)));
            }
            if (!CCRGPD_WPConsent::inventory()) {
                $add('warning', 'cookies', 'wpc_empty', 'WPConsent ne liste encore aucun service : lancez son scan (WPConsent > Scanner).');
            }
        } elseif (CCRGPD_Trackers::has_cmp() && $gaps['missing']) {
            $add('warning', 'cookies', 'declared_missing', sprintf('Détectés mais non déclarés : %s.', implode(', ', array_map($label, array_keys($gaps['missing'])))));
        } elseif ($situation === 'unmanaged' && $gaps['missing']) {
            $add('warning', 'cookies', 'declared_missing', sprintf('Détectés en plus des services déclarés : %s.', implode(', ', array_map($label, array_keys($gaps['missing'])))));
        }

        if ((isset($pub['matomo']) || isset($detected['matomo'])) && CCRGPD_Trackers::matomo_mode() === '') {
            $add('warning', 'cookies', 'matomo_mode', 'Matomo détecté ou déclaré : précisez s\'il est configuré en mode exempté ou soumis au consentement.');
        }
        if (CCRGPD_Trackers::uses_matomo_exempt() && !CCRGPD_Trackers::has_matomo_optout()) {
            $add('error', 'cookies', 'matomo_optout', 'Matomo exempté sans moyen d\'opposition : renseignez l\'URL de l\'instance Matomo (condition de l\'exemption CNIL).');
        }
        if ($situation === 'cmp') {
            $embeds = array_intersect(array_keys($pub), ['youtube', 'vimeo', 'gmaps', 'meta_embed', 'calendly']);
            if ($embeds) {
                $add('info', 'cookies', 'embeds', 'Contenus intégrés : ' . implode(', ', array_map($label, $embeds)) . '. Vérifiez qu\'ils sont bloqués avant consentement dans WPConsent.');
            }
        }

        if (isset($detected['recaptcha'])) {
            $add('warning', 'cookies', 'recaptcha', 'Google reCAPTCHA configuré dans Forminator : soumis au consentement, à remplacer par Cloudflare Turnstile.');
        }
        // ---------- Formulaires ----------
        $rgpd = get_option('rgpd_settings', []);
        foreach (CCRGPD_Shortcodes::get_all_forms() as $id => $f) {
            if (!CCRGPD_Shortcodes::is_form_enabled($rgpd, $id)) continue;
            $config = $rgpd['forms'][$id] ?? [];
            $label = '« ' . (($config['name_override'] ?? '') ?: $f['name']) . ' »';
            foreach (CCRGPD_Retention::resolve($f, $config)['alerts'] as $a) {
                if ($a['level'] !== 'info') $add($a['level'], 'rgpd', 'retention_' . $id, $label . ' : ' . $a['message']);
            }
            $basis = $config['legal_basis'] ?? CCRGPD_Form_Analyzer::getSuggestions($f['name'])['legal_basis'];
            if ($basis === 'consent' && empty($f['has_consent'])) {
                $add('warning', 'rgpd', 'consent_' . $id, $label . ' : base légale « consentement » sans case de consentement dans le formulaire.');
            }
            $v = CCRGPD_Shortcodes::form_validation($f, $config);
            if ($v['state'] === 'none') {
                $add('warning', 'rgpd', 'validation_' . $id, $label . ' : données collectées non validées, la politique publie la phrase générique. Relisez le texte proposé et validez-le dans l\'onglet RGPD.');
            } elseif ($v['state'] === 'stale') {
                $add('warning', 'rgpd', 'stale_' . $id, $label . ' : les champs ont changé depuis la validation du ' . wp_date('d/m/Y', $v['at']) . ', le texte publié peut ne plus correspondre. Relisez et validez à nouveau.');
            }
            if ($v['state'] === 'none' && !empty($f['analysis']['unrecognized']) && trim((string) ($config['data_override'] ?? '')) === '') {
                $add('info', 'rgpd', 'fields_' . $id, $label . ' : champs sans catégorie publiés sous « Informations sur votre demande », à relire.');
            }
            $purpose = trim((string) ($config['purpose'] ?? '')) ?: CCRGPD_Form_Analyzer::getSuggestions($f['name'])['purpose'];
            if ($purpose === CCRGPD_Form_Analyzer::GENERIC_PURPOSE) {
                $add('warning', 'rgpd', 'purpose_' . $id, $label . ' : finalité générique « ' . CCRGPD_Form_Analyzer::GENERIC_PURPOSE . ' », à préciser dans l\'onglet RGPD.');
            }
        }
        foreach (CCRGPD_Shortcodes::manual_treatments() as $m) {
            if (trim((string) $m['purpose']) === '') {
                $add('error', 'rgpd', 'manual_purpose', sprintf('Traitement « %s » : finalité non renseignée (publiée « - »).', $m['name']));
            }
            if ($m['retention'] === 'custom' && !CCRGPD_Retention::custom($m)) {
                $add('error', 'rgpd', 'manual_retention', sprintf('Traitement « %s » : durée personnalisée incomplète.', $m['name']));
            }
        }

        // ---------- Sous-traitants ----------
        $p = CCRGPD_Processors::settings();
        if (!$p['configured'] && CCRGPD_Processors::detected()) {
            $add('warning', 'rgpd', 'processors_unset', 'Sous-traitants jamais enregistrés : les sous-traitants détectés (' . implode(', ', array_map(function ($k) { return CCRGPD_Processors::CATALOG[$k]['name'] ?? $k; }, array_keys(CCRGPD_Processors::detected()))) . ') ne sont pas publiés tant que la liste de l\'onglet RGPD n\'est pas enregistrée.');
        }
        if ($p['configured']) {
            foreach (CCRGPD_Processors::detected() as $key => $why) {
                if (!in_array($key, (array) $p['enabled'], true)) {
                    $add('warning', 'rgpd', 'processor_' . $key, sprintf('Sous-traitant détecté mais non déclaré : %s (%s).', CCRGPD_Processors::CATALOG[$key]['name'] ?? $key, $why));
                }
            }
        }

        // ---------- Passage en 6.0 ----------
        $report = CCRGPD_Migration::report();
        if (!empty($report['changed'])) {
            $labels = ['mentions' => 'mentions légales', 'politique' => 'politique de confidentialité', 'accessibilite' => 'déclaration d\'accessibilité'];
            $parts = [];
            foreach ((array) $report['changed'] as $doc) {
                $ref = (int) ($report['reference'][$doc] ?? 0);
                $parts[] = ($labels[$doc] ?? $doc) . ($ref ? ' (comparée à la version archivée du ' . wp_date('d/m/Y', $ref) . ')' : '');
            }
            $add('warning', 'outils', 'migration_changed', 'Depuis le passage en 6.0, le texte publié diffère de la dernière version archivée : ' . implode(', ', $parts) . '. Si cette version date d\'avant la 5.1.3, l\'écart vient en principe des corrections de la 5.1.3 (rôles de Google et de Brevo, champs sans catégorie) et non de la migration. Comparez les deux versions dans l\'historique (onglet Outils), puis cliquez « J\'ai relu, retirer l\'alerte ».');
        }

        // ---------- SEO ----------
        foreach (CCRGPD_SEOPress::checks() as $s) {
            if ($s['level'] === 'info') continue;
            if (strpos($s['message'], 'association') !== false && $profile === 'association') continue; // déjà signalé
            $add($s['level'], 'seo', 'seo', $s['message']);
        }

        return self::$cache = apply_filters('ccrgpd_checks', $c);
    }

    public static function counts($checks = null)
    {
        $checks = $checks ?? self::all();
        $n = ['error' => 0, 'warning' => 0, 'info' => 0];
        foreach ($checks as $c) {
            $n[$c['level']] = ($n[$c['level']] ?? 0) + 1;
        }
        return $n;
    }

    /** Résumé complet (ability ccrgpd/status, route REST) */
    public static function status()
    {
        $checks = self::all();
        $rgpd = get_option('rgpd_settings', []);
        $forms = [];
        foreach (CCRGPD_Shortcodes::get_all_forms() as $id => $f) {
            $config = $rgpd['forms'][$id] ?? [];
            $forms[] = [
                'id' => $id,
                'name' => $f['name'],
                'enabled' => CCRGPD_Shortcodes::is_form_enabled($rgpd, $id),
                'legal_basis' => $config['legal_basis'] ?? CCRGPD_Form_Analyzer::getSuggestions($f['name'])['legal_basis'],
                'retention' => CCRGPD_Retention::resolve($f, $config)['label'],
                'turnstile' => !empty($f['turnstile']),
                'has_consent_field' => !empty($f['has_consent']),
                'validation' => CCRGPD_Shortcodes::form_validation($f, $config),
            ];
        }
        $trackers = [];
        foreach (CCRGPD_Trackers::published() as $k => $t) {
            $trackers[] = ['key' => $k, 'label' => $t['label'], 'detected_in' => $t['sources'], 'exempt' => $t['exempt']];
        }
        $gaps = CCRGPD_Trackers::gaps();
        $versions = [];
        foreach (array_keys(CCRGPD_Versions::DOCS) as $doc) {
            $ts = CCRGPD_Versions::date($doc);
            $versions[$doc] = $ts ? gmdate('c', $ts) : null;
        }
        $pages = [];
        foreach (CCRGPD_Tools::pages_status() as $sc => $p) {
            $pages[$sc] = $p['url'] ?: null;
        }
        return [
            'plugin_version' => CCRGPD_VERSION,
            'site' => home_url(),
            'editor' => CCRGPD_Shortcodes::editor_name(),
            'profile' => (string) get_option('client_profile', ''),
            'b2c' => (bool) get_option('client_b2c'),
            'counts' => self::counts($checks),
            'checks' => $checks,
            'pages' => $pages,
            'hosting' => array_merge(['mode' => CCRGPD_Settings::get('ccrgpd_host_mode'), 'published' => CCRGPD_Processors::host_entry()['name']], CCRGPD_Hosting::status()),
            'consent_manager' => CCRGPD_Trackers::has_cmp() ? 'wpconsent' : null,
            'cookies_situation' => CCRGPD_Trackers::situation(),
            'trackers_source' => CCRGPD_Trackers::source(),
            'trackers' => $trackers,
            'wpconsent' => CCRGPD_WPConsent::active() ? [
                'services' => array_map(function ($s) { return ['name' => $s['name'], 'category' => $s['category'], 'key' => $s['key'] ?: null]; }, CCRGPD_WPConsent::inventory()),
                'added_by_plugin' => CCRGPD_WPConsent::added_log(),
            ] : null,
            'cookies_verified' => CCRGPD_Trackers::verified(),
            'gaps' => ['missing_in_published' => array_keys($gaps['missing'])],
            'forms' => $forms,
            'processors' => array_values(array_map(function ($e) { return $e['name']; }, CCRGPD_Processors::public_list())),
            'policy_updated' => $versions['politique'],
            'documents_updated' => $versions,
            'migration_v6' => CCRGPD_Migration::report() ?: null,
        ];
    }
}
