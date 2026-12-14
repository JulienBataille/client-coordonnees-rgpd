<?php
/**
 * Passage en 6.0 : ce qui est publié est désormais validé par une personne, la détection ne fait plus qu'alerter.
 *
 * La migration enregistre comme réglages validés (origine « migration ») ce que la 5.x publiait, pour qu'aucune
 * page publique ne change à la mise à jour :
 * - texte « Données collectées » de chaque formulaire, avec l'empreinte de ses champs ;
 * - finalité, base légale et durée des formulaires jamais configurés ;
 * - sous-traitants publiés (onglet jamais enregistré : ceux qui étaient détectés) ;
 * - situation des traceurs (« aucun traceur » ou Matomo exempté : vérifiée, origine « migration »).
 * Puis elle supprime les données du scanner retiré et compare l'empreinte des pages légales à leur dernière version.
 *
 * L'ancienne détection (contenus, réglages, dernier scan) est recopiée ici telle quelle : elle ne sert qu'à
 * reconstituer la situation publiée en 5.x. Ce fichier pourra être retiré quand tout le parc sera en 6.x.
 */
defined('ABSPATH') || exit;

class CCRGPD_Migration
{
    public const VERSION = 6;
    public const REPORT = 'ccrgpd_migration_v6';
    private const LOCK = 'ccrgpd_migration_lock';

    /** Appelée sur init (priorité tardive) : formulaires, WPConsent et shortcodes sont chargés */
    public static function maybe_run()
    {
        if ((int) get_option('ccrgpd_db_version', 0) >= self::VERSION || get_transient(self::LOCK)) {
            return;
        }
        set_transient(self::LOCK, 1, MINUTE_IN_SECONDS);
        $report = self::migrate_v6();
        update_option('ccrgpd_db_version', self::VERSION);
        delete_transient(self::LOCK);
        // Contrôle par empreinte en fin de requête, avant la vérification des versions (priorité 20)
        add_action('shutdown', function () use ($report) {
            CCRGPD_Migration::compare_fingerprints($report);
        }, 5);
    }

    public static function migrate_v6()
    {
        $report = ['date' => time(), 'trackers' => '', 'forms' => [], 'processors' => null, 'changed' => null];

        // ---------- Traceurs ----------
        $situation = self::legacy_situation();
        $report['trackers'] = $situation;
        $verified = (string) get_option('ccrgpd_trackers_verified', '');
        if (in_array($situation, ['none', 'exempt_only'], true) && $verified === '') {
            update_option('ccrgpd_trackers_verified', 'migration');
        } elseif ($situation === 'undeclared' && $verified !== '') {
            // Case cochée en 5.x alors que la politique restait générique : la 6.0 afficherait « aucun traceur »
            update_option('ccrgpd_trackers_verified_v5', $verified, false);
            update_option('ccrgpd_trackers_verified', '');
        }

        // ---------- Formulaires et sous-traitants ----------
        $rgpd = get_option('rgpd_settings', []);
        $rgpd = is_array($rgpd) ? $rgpd : [];
        $rgpd['forms'] = is_array($rgpd['forms'] ?? null) ? $rgpd['forms'] : [];

        $processors = CCRGPD_Processors::settings();
        if (!$processors['configured']) {
            $processors['configured'] = true;
            $processors['enabled'] = array_keys(CCRGPD_Processors::detected());
            $rgpd['processors'] = $processors;
            $report['processors'] = $processors['enabled'];
        }

        CCRGPD_Shortcodes::reset_forms_cache();
        foreach (CCRGPD_Shortcodes::get_all_forms() as $id => $f) {
            $config = $rgpd['forms'][$id] ?? [];
            if (empty($config)) {
                // Jamais configuré : ce que la 5.x publiait par défaut devient un réglage
                $suggestions = CCRGPD_Form_Analyzer::getSuggestions($f['name']);
                $config = [
                    'enabled' => true,
                    'name_override' => '',
                    'data_override' => '',
                    'purpose' => $suggestions['purpose'],
                    'legal_basis' => $suggestions['legal_basis'],
                    'retention' => CCRGPD_Retention::resolve($f, [])['key'],
                    'recipients' => '',
                    'third_party' => '',
                    'notice' => false,
                ];
            }
            if (trim((string) ($config['data_override'] ?? '')) === '') {
                $config['data_auto'] = CCRGPD_Shortcodes::proposed_data_html($f);
            }
            $config['validation'] = ['by' => 'migration', 'at' => time(), 'fields' => CCRGPD_Shortcodes::form_fingerprint($f)];
            $rgpd['forms'][$id] = $config;
            $report['forms'][] = $id;
        }
        update_option('rgpd_settings', $rgpd);

        // ---------- Scanner retiré ----------
        foreach (['ccrgpd_scan', 'ccrgpd_scan_urls'] as $opt) {
            delete_option($opt);
        }
        foreach (['ccrgpd_trackers_scan', 'ccrgpd_form_usage'] as $t) {
            delete_transient($t);
        }
        wp_clear_scheduled_hook('ccrgpd_weekly_scan');
        wp_clear_scheduled_hook('ccrgpd_wpconsent_sync');

        update_option(self::REPORT, $report, false);
        return $report;
    }

    /**
     * Compare chaque page légale à sa dernière version enregistrée par la 5.x. Un écart est signalé dans l'onglet
     * Conformité (la nouvelle version est archivée par CCRGPD_Versions, l'ancienne reste consultable).
     */
    public static function compare_fingerprints($report)
    {
        $state = CCRGPD_Versions::state();
        $changed = [];
        $reference = [];
        foreach (array_keys(CCRGPD_Versions::DOCS) as $doc) {
            if (empty($state[$doc]['hash'])) continue;
            if (CCRGPD_Versions::fingerprint(CCRGPD_Versions::render($doc)) !== $state[$doc]['hash']) {
                $changed[] = $doc;
                $reference[$doc] = (int) ($state[$doc]['date'] ?? 0);
            }
        }
        $report['changed'] = $changed;
        $report['reference'] = $reference;
        update_option(self::REPORT, $report, false);
    }

    /** « J'ai relu » : l'écart a été comparé dans l'historique, l'alerte est retirée (la trace reste dans le rapport) */
    public static function acknowledge()
    {
        $report = self::report();
        if (!$report || empty($report['changed'])) return;
        $user = wp_get_current_user();
        $report['acknowledged'] = ['docs' => $report['changed'], 'by' => $user && $user->exists() ? $user->user_login : 'mcp', 'at' => time()];
        $report['changed'] = [];
        update_option(self::REPORT, $report, false);
    }

    public static function report()
    {
        $r = get_option(self::REPORT);
        return is_array($r) ? $r : null;
    }

    // ==================== DÉTECTION DE LA 5.x (copie figée) ====================

    private const PATTERNS = [
        'gtm' => ['googletagmanager.com/gtm.js', 'googletagmanager.com/ns.html'],
        'ga4' => ['googletagmanager.com/gtag/js', 'gtag(\'config\'', 'gtag("config"', 'google-analytics.com/analytics.js'],
        'gads' => ['googleadservices.com', 'googlesyndication.com', 'gtag(\'config\', \'aw-', 'gtag("config", "aw-'],
        'meta' => ['connect.facebook.net', 'fbq('],
        'linkedin' => ['snap.licdn.com'],
        'clarity' => ['clarity.ms'],
        'hotjar' => ['static.hotjar.com'],
        'matomo' => ['matomo.js', 'piwik.js', '_paq.push'],
        'youtube' => ['youtube.com/embed', 'youtube-nocookie.com/embed', '"providernameslug":"youtube"'],
        'vimeo' => ['player.vimeo.com', '"providernameslug":"vimeo"'],
        'gmaps' => ['#google\.[a-z.]+/maps/embed|google\.[a-z.]+/maps\?[^\s"\'<>]*output=embed|maps\.googleapis\.com/maps/api/#', 'wp:uagb/google-map', 'wp:spectra/google-map'],
        'calendly' => ['assets.calendly.com', 'calendly-inline-widget'],
        'recaptcha' => ['google.com/recaptcha', 'gstatic.com/recaptcha', 'recaptcha/api.js'],
        'msads' => ['bat.bing.com'],
        'tiktok' => ['analytics.tiktok.com'],
        'meta_embed' => ['facebook.com/plugins/', 'instagram.com/embed', '"providernameslug":"instagram"', '"providernameslug":"facebook"'],
    ];

    private const SQL_NEEDLES = ['googletagmanager', 'gtag(', 'google-analytics', 'googleadservices', 'googlesyndication', 'facebook.net', 'fbq(',
        'licdn', 'clarity.ms', 'hotjar', 'matomo', 'piwik', '_paq', 'youtube', 'vimeo', 'google.com/maps', 'maps.google', 'googleapis', 'google-map',
        'calendly', 'facebook.com/plugins', 'instagram', 'recaptcha', 'bat.bing', 'tiktok'];

    private const SCANNED_OPTIONS = ['astra-settings', 'ihaf_insert_header', 'ihaf_insert_body', 'ihaf_insert_footer',
        'widget_custom_html', 'widget_text', 'widget_block'];

    /** Situation de la section Cookies telle que la 5.x la calculait */
    public static function legacy_situation()
    {
        if (CCRGPD_Trackers::has_cmp()) {
            return 'cmp';
        }
        if (CCRGPD_Trackers::consent_required()) {
            return 'unmanaged';
        }
        $keys = array_filter(self::legacy_detected(), function ($k) {
            return $k !== 'gtm' && !($k === 'matomo' && CCRGPD_Trackers::matomo_mode() === 'exempt');
        });
        if ($keys) {
            return 'undeclared';
        }
        return CCRGPD_Trackers::uses_matomo_exempt() ? 'exempt_only' : 'none';
    }

    /** Clés détectées par la 5.x : extensions, contenus publiés, réglages, dernier scan */
    private static function legacy_detected()
    {
        global $wpdb;
        $found = [];
        $add = function ($key) use (&$found) {
            if (isset(CCRGPD_Trackers::CATALOG[$key])) $found[$key] = ['sources' => ['5.x']];
        };
        if (defined('GTM4WP_VERSION') || function_exists('gtm4wp_the_gtm_tag')) $add('gtm');
        if (defined('PYS_VERSION') || defined('PYS_FREE_VERSION') || class_exists('PixelYourSite\\PYS')) $add('meta');
        if (defined('GOOGLESITEKIT_VERSION') || defined('MONSTERINSIGHTS_VERSION') || defined('EXACTMETRICS_VERSION')) $add('ga4');
        if (defined('MATOMO_ANALYTICS_FILE') || class_exists('WP_Piwik')) $add('matomo');
        if (class_exists('FacebookPixelPlugin\\FacebookForWordpress')) $add('meta');
        if (class_exists('WooCommerce') && get_option('woocommerce_feature_order_attribution_enabled', 'yes') === 'yes') $add('woo_attribution');

        $likes = [];
        $args = [];
        foreach (self::SQL_NEEDLES as $needle) {
            $likes[] = 'post_content LIKE %s';
            $args[] = '%' . $wpdb->esc_like($needle) . '%';
        }
        $excluded = "'revision','nav_menu_item','customize_changeset','oembed_cache','user_request','wp_global_styles','forminator_forms','sureforms_form'";
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT post_content FROM {$wpdb->posts}
            WHERE post_status IN ('publish','private') AND post_type NOT IN ($excluded)
            AND (" . implode(' OR ', $likes) . ') LIMIT 500', $args));
        foreach ($rows as $row) {
            foreach (self::match_text((string) $row->post_content) as $k) $add($k);
        }

        foreach (array_merge(self::SCANNED_OPTIONS, ['theme_mods_' . get_option('stylesheet')]) as $option) {
            $value = get_option($option);
            if (!$value) continue;
            $text = is_string($value) ? $value : wp_json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            foreach (self::match_text((string) $text) as $k) $add($k);
        }

        $scan = get_option('ccrgpd_scan');
        if (is_array($scan) && !empty($scan['date'])) {
            foreach (array_keys((array) ($scan['services'] ?? [])) as $k) $add($k);
        }

        return array_keys((array) apply_filters('ccrgpd_detected_trackers', $found));
    }

    private static function match_text($text)
    {
        $text = strtolower(str_replace(['\\/', '\\"'], ['/', '"'], $text));
        $keys = [];
        foreach (self::PATTERNS as $key => $needles) {
            foreach ($needles as $needle) {
                if ($needle[0] === '#' ? preg_match($needle, $text) : strpos($text, $needle) !== false) {
                    $keys[] = $key;
                    break;
                }
            }
        }
        return $keys;
    }
}
