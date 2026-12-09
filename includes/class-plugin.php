<?php
defined('ABSPATH') || exit;

class CCRGPD_Plugin
{
    /** Options modifiées sans effet sur les pages publiques */
    private const NOT_DISPLAYED = ['ccrgpd_trackers_verified', 'ccrgpd_scan_urls'];

    /** Options dont la modification invalide les détections (traceurs, intégration des formulaires) */
    private const SCANNED_OPTIONS = ['astra-settings', 'ihaf_insert_header', 'ihaf_insert_body', 'ihaf_insert_footer',
        'widget_custom_html', 'widget_text', 'widget_block', 'ccrgpd_trackers', 'ccrgpd_matomo_mode'];

    private static $flush_scheduled = false;

    public static function init()
    {
        self::maybe_upgrade();

        CCRGPD_Settings::register_sanitizers();
        CCRGPD_Shortcodes::register();
        CCRGPD_Form_Notice::register();
        CCRGPD_Admin::register();
        CCRGPD_SEOPress::register();
        CCRGPD_Tools::register();
        CCRGPD_Abilities::register();
        CCRGPD_Scanner::register();
        CCRGPD_WPConsent::register();
        CCRGPD_Versions::register();
        CCRGPD_Hosting::register();

        foreach (self::displayed_options() as $option) {
            add_action('update_option_' . $option, [__CLASS__, 'schedule_page_cache_flush'], 10, 0);
            add_action('add_option_' . $option, [__CLASS__, 'schedule_page_cache_flush'], 10, 0);
        }

        // Détections en cache 12 h : invalidées quand un contenu, un widget ou une extension change
        add_action('save_post', [__CLASS__, 'flush_scans_on_save'], 10, 2);
        add_action('deleted_post', [__CLASS__, 'flush_scans']);
        add_action('trashed_post', [__CLASS__, 'flush_scans']);
        add_action('activated_plugin', [__CLASS__, 'flush_scans']);
        add_action('deactivated_plugin', [__CLASS__, 'flush_scans']);
        add_action('updated_option', [__CLASS__, 'flush_scans_on_option']);

        // MCP (MATRYS MCP Bridge, ability matrys/option) : client_*, matrys_* et ccrgpd_* sont déjà
        // sur la liste blanche du bridge ; on y ajoute les réglages de l'onglet RGPD.
        add_filter('matrys_bridge_option_whitelist', [__CLASS__, 'bridge_whitelist']);
    }

    public static function displayed_options()
    {
        return array_merge(array_diff(array_keys(CCRGPD_Settings::MAIN), self::NOT_DISPLAYED), ['rgpd_settings']);
    }

    /**
     * Migrations du schéma des réglages
     * v5 : coordonnées de l'agence lues dans les constantes (la base ne garde qu'une surcharge),
     *      date de mise à jour des pages légales, profil de structure déduit de la forme juridique.
     */
    public static function maybe_upgrade()
    {
        $version = (int) get_option('ccrgpd_db_version', 0);
        if ($version >= CCRGPD_Constants::DB_VERSION) {
            return;
        }

        if ($version < 5) {
            foreach (CCRGPD_Constants::DEFAULT_OPTIONS as $key => $default) {
                $current = get_option($key, null);
                if ($current !== null && ($current === '' || $current === false || CCRGPD_Settings::same($current, $default))) {
                    delete_option($key);
                }
            }
            if (!get_option('ccrgpd_policy_updated')) {
                update_option('ccrgpd_policy_updated', time(), false);
            }
            if (!get_option('client_profile')) {
                $forme = (string) get_option('client_forme_juridique', '');
                $profile = $forme === 'Association' ? 'association'
                    : (in_array($forme, ['EURL', 'SARL', 'SAS', 'SASU', 'SA', 'SNC', 'SCOP', 'SCI'], true) ? 'societe' : '');
                if ($profile !== '') {
                    update_option('client_profile', $profile);
                }
            }
        }

        update_option('ccrgpd_db_version', CCRGPD_Constants::DB_VERSION);
    }

    /** Options du plugin rendues lisibles et modifiables par le bridge MCP MATRYS */
    public static function bridge_whitelist($list)
    {
        $list = (array) $list;
        if (!in_array('rgpd_settings', $list, true)) {
            $list[] = 'rgpd_settings';
        }
        return $list;
    }

    /** Une seule purge en fin de requête, même si plusieurs options changent */
    public static function schedule_page_cache_flush()
    {
        if (self::$flush_scheduled) return;
        self::$flush_scheduled = true;
        add_action('shutdown', [__CLASS__, 'flush_page_cache']);
    }

    /**
     * Les coordonnées sont affichées sur toutes les pages (pied de page, pages légales) :
     * purge du cache de page uniquement (pas d'OPcache, pas de cache objet).
     * La date « Dernière mise à jour » des pages légales ne bouge que si leur texte change (CCRGPD_Versions).
     */
    public static function flush_page_cache()
    {
        CCRGPD_Versions::schedule_check();
        if (function_exists('w3tc_flush_posts')) {
            w3tc_flush_posts();
        } elseif (function_exists('w3tc_pgcache_flush')) {
            w3tc_pgcache_flush();
        }
        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }
    }

    public static function flush_scans()
    {
        CCRGPD_Trackers::flush_cache();
        CCRGPD_Form_Usage::flush_cache();
    }

    public static function flush_scans_on_save($post_id, $post = null)
    {
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
        self::flush_scans();
    }

    public static function flush_scans_on_option($option)
    {
        if (in_array($option, self::SCANNED_OPTIONS, true) || strpos((string) $option, 'theme_mods_') === 0) {
            self::flush_scans();
        }
    }

    public static function deactivate()
    {
        CCRGPD_Scanner::unschedule();
        CCRGPD_Versions::unschedule();
        CCRGPD_Hosting::unschedule();
        wp_clear_scheduled_hook(CCRGPD_WPConsent::SYNC_EVENT);
    }

    public static function activate()
    {
        // Les coordonnées de l'agence ne sont plus écrites en base : elles sont lues dans les constantes
        delete_transient('matrys_ghupd_' . md5('JulienBataille/client-coordonnees-rgpd'));
        delete_site_transient('update_plugins');
    }
}
