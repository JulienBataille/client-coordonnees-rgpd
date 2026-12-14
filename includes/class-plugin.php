<?php
defined('ABSPATH') || exit;

class CCRGPD_Plugin
{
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
        CCRGPD_WPConsent::register();
        CCRGPD_Versions::register();
        CCRGPD_Hosting::register();

        // Passage en 6.0 : après le chargement des formulaires, de WPConsent et des shortcodes
        add_action('init', ['CCRGPD_Migration', 'maybe_run'], 99);

        // Toutes les options du plugin ont un effet public (la case « Vérification » pilote la section Cookies)
        foreach (self::displayed_options() as $option) {
            add_action('update_option_' . $option, [__CLASS__, 'schedule_page_cache_flush'], 10, 0);
            add_action('add_option_' . $option, [__CLASS__, 'schedule_page_cache_flush'], 10, 0);
        }

        // MCP (MATRYS MCP Bridge, ability matrys/option) : client_*, matrys_* et ccrgpd_* sont déjà
        // sur la liste blanche du bridge ; on y ajoute les réglages de l'onglet RGPD.
        add_filter('matrys_bridge_option_whitelist', [__CLASS__, 'bridge_whitelist']);
    }

    public static function displayed_options()
    {
        return array_merge(array_keys(CCRGPD_Settings::MAIN), ['rgpd_settings']);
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

        // Installation neuve : rien n'a jamais été publié, donc rien à reprendre ni à valider d'office
        // (sans ce test, la migration 6.0 validerait les formulaires d'un site existant qui découvre le plugin)
        if ($version === 0 && !get_option('rgpd_settings') && !get_option('client_raison_sociale') && !get_option('client_email')) {
            update_option('ccrgpd_db_version', CCRGPD_Migration::VERSION);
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

    public static function deactivate()
    {
        CCRGPD_Versions::unschedule();
        CCRGPD_Hosting::unschedule();
    }

    public static function activate()
    {
        // Les coordonnées de l'agence ne sont plus écrites en base : elles sont lues dans les constantes
        delete_transient('matrys_ghupd_' . md5('JulienBataille/client-coordonnees-rgpd'));
        delete_site_transient('update_plugins');
    }
}
