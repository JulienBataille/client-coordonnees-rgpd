<?php
/**
 * Versions des pages légales : la date « Dernière mise à jour » suit le contenu réellement publié, et chaque
 * version est archivée (preuve de ce qui était en ligne à une date donnée, principe de responsabilité du RGPD).
 *
 * Le contenu dépend de réglages, des formulaires, de l'inventaire WPConsent : une empreinte du texte rendu est
 * comparée à la dernière version après chaque modification, chaque scan, chaque changement dans WPConsent,
 * et une fois par jour. Quand elle change, la version est archivée, la date mise à jour et la page purgée du cache.
 */
defined('ABSPATH') || exit;

class CCRGPD_Versions
{
    public const POST_TYPE = 'ccrgpd_version';
    public const OPTION = 'ccrgpd_versions';
    public const CRON = 'ccrgpd_daily_versions';
    public const RETRY = 'ccrgpd_versions_retry';
    public const KEEP = 30;
    private const LOCK = 'ccrgpd_versions_lock';

    /** Document => [shortcode, clé de titre] */
    public const DOCS = [
        'politique' => ['politique_confidentialite', 'pc_title'],
        'mentions' => ['mentions_legales', 'ml_title'],
        'accessibilite' => ['declaration_accessibilite', 'a11y_title'],
    ];

    private static $scheduled = false;
    private static $rendering = false;

    public static function register()
    {
        add_action('init', [__CLASS__, 'register_post_type']);
        add_action('init', [__CLASS__, 'schedule_cron']);
        // Nouvelle version du plugin : archive le texte qu'elle publie, pour qu'une migration ultérieure
        // compare au dernier texte réellement en ligne (et non à celui d'une version plus ancienne)
        add_action('init', [__CLASS__, 'on_plugin_version'], 100);
        add_action(self::CRON, [__CLASS__, 'check']);
        add_action(self::RETRY, [__CLASS__, 'check']);
        // Changements dans WPConsent (services, cookies, scans) : le tableau des cookies de la politique change
        add_action('wpconsent_scan_data_saved', [__CLASS__, 'schedule_check']);
        add_action('created_term', [__CLASS__, 'on_term'], 10, 3);
        add_action('edited_term', [__CLASS__, 'on_term'], 10, 3);
        add_action('delete_term', [__CLASS__, 'on_term'], 10, 3);
        add_action('save_post_wpconsent_cookie', [__CLASS__, 'schedule_check']);
        add_action('admin_post_ccrgpd_version_view', [__CLASS__, 'handle_view']);
    }

    public static function register_post_type()
    {
        register_post_type(self::POST_TYPE, [
            'public' => false,
            'show_ui' => false,
            'show_in_rest' => false,
            'rewrite' => false,
            'query_var' => false,
            'supports' => ['title', 'editor'],
            'label' => 'Versions des pages légales',
        ]);
    }

    public static function schedule_cron()
    {
        if (!wp_next_scheduled(self::CRON)) {
            wp_schedule_event(time() + 2 * HOUR_IN_SECONDS, 'daily', self::CRON);
        }
    }

    public static function unschedule()
    {
        wp_clear_scheduled_hook(self::CRON);
        wp_clear_scheduled_hook(self::RETRY);
    }

    public static function on_term($term_id, $tt_id = 0, $taxonomy = '')
    {
        if ($taxonomy === 'wpconsent_category') {
            self::schedule_check();
        }
    }

    public static function on_plugin_version()
    {
        if (get_option('ccrgpd_versions_plugin') === CCRGPD_VERSION) return;
        update_option('ccrgpd_versions_plugin', CCRGPD_VERSION, false);
        self::schedule_check();
    }

    /** Une vérification en fin de requête, même si plusieurs choses changent */
    public static function schedule_check()
    {
        if (self::$scheduled) return;
        self::$scheduled = true;
        add_action('shutdown', [__CLASS__, 'check'], 20);
    }

    /** Pendant le rendu servant à l'empreinte : pas de ligne « Dernière mise à jour » */
    public static function rendering()
    {
        return self::$rendering;
    }

    /**
     * HTML d'un document tel que publié (sans titre ni date). Rendu dans le contexte de sa page et dans la langue
     * du site, quel que soit l'appelant (admin, cron, MCP) : [wpconsent_cookie_policy] dépend de la page courante
     * et de la langue, une différence de contexte créerait une fausse nouvelle version.
     */
    public static function render($doc)
    {
        global $post;
        $sc = self::DOCS[$doc][0];
        $page = CCRGPD_Tools::find_page($sc);
        $saved_post = $post ?? null;
        $post = $page ? get_post($page) : null;
        $switched = function_exists('switch_to_locale') ? switch_to_locale(get_locale()) : false;
        CCRGPD_Shortcodes::reset_forms_cache();
        self::$rendering = true;
        try {
            $html = do_shortcode('[' . $sc . ' titre="0"]');
        } finally {
            self::$rendering = false;
            $post = $saved_post;
            if ($switched) {
                restore_previous_locale();
            }
        }
        return (string) $html;
    }

    /**
     * Empreinte du texte : balises, attributs et ordre des blocs ignorés, seul le contenu lisible compte
     * (l'ordre des cookies renvoyés par WPConsent n'est pas garanti d'une requête à l'autre).
     */
    public static function fingerprint($html)
    {
        $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', (string) $html);
        $text = html_entity_decode(preg_replace('/<[^>]+>/', "\n", $html), ENT_QUOTES, 'UTF-8');
        $parts = array_filter(array_map(function ($l) {
            return trim(preg_replace('/\s+/u', ' ', $l));
        }, explode("\n", $text)), 'strlen');
        sort($parts, SORT_STRING);
        return md5(implode("\n", $parts));
    }

    public static function state()
    {
        $s = get_option(self::OPTION, []);
        return is_array($s) ? $s : [];
    }

    /** Date de la dernière modification réelle d'un document (timestamp, 0 si inconnue) */
    public static function date($doc)
    {
        $s = self::state();
        if (!empty($s[$doc]['date'])) return (int) $s[$doc]['date'];
        return (int) get_option('ccrgpd_policy_updated', 0);
    }

    /**
     * Compare chaque document publié à sa dernière version ; archive et date ce qui a changé.
     *
     * @return string[] Documents modifiés
     */
    public static function check()
    {
        // Deux requêtes simultanées archiveraient la même version : un seul contrôle à la fois
        if (!self::lock()) {
            // L'autre contrôle a pu rendre le texte avant le changement de cette requête : on le refait dans une minute
            if (!wp_next_scheduled(self::RETRY)) {
                wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::RETRY);
            }
            return [];
        }
        try {
            return self::do_check();
        } finally {
            self::unlock();
        }
    }

    /**
     * Verrou en base, sans l'API des options : add_option() fait un INSERT ... ON DUPLICATE KEY UPDATE et répond
     * « vrai » à la seconde requête. INSERT IGNORE n'insère qu'une fois ; un verrou de plus de 60 s (requête
     * interrompue) n'est repris que par la requête dont la mise à jour aboutit.
     */
    private static function lock()
    {
        global $wpdb;
        $now = time();
        if ((int) $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK, (string) $now)) === 1) {
            return true;
        }
        return (int) $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value + 0 < %d", (string) $now, self::LOCK, $now - MINUTE_IN_SECONDS)) === 1;
    }

    private static function unlock()
    {
        global $wpdb;
        $wpdb->delete($wpdb->options, ['option_name' => self::LOCK]);
        wp_cache_delete(self::LOCK, 'options');
    }

    /** Empreinte de la dernière version archivée d'un document, lue en base (pas de cache objet) */
    private static function last_archived_hash($doc)
    {
        global $wpdb;
        return (string) $wpdb->get_var($wpdb->prepare(
            "SELECT h.meta_value FROM {$wpdb->posts} p
             JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = '_ccrgpd_doc' AND d.meta_value = %s
             JOIN {$wpdb->postmeta} h ON h.post_id = p.ID AND h.meta_key = '_ccrgpd_hash'
             WHERE p.post_type = %s ORDER BY p.ID DESC LIMIT 1",
            $doc, self::POST_TYPE
        ));
    }

    private static function do_check()
    {
        wp_cache_delete(self::OPTION, 'options');
        $state = self::state();
        $changed = [];
        foreach (self::DOCS as $doc => $def) {
            if ($doc === 'accessibilite' && !get_option('ccrgpd_a11y_status')) continue;
            $page = CCRGPD_Tools::find_page($def[0]);
            if ($doc !== 'accessibilite' && !$page && empty($state[$doc])) {
                // Page pas encore créée : la version de référence sera posée à sa publication
                continue;
            }
            $html = self::render($doc);
            $hash = self::fingerprint($html);
            if (($state[$doc]['hash'] ?? '') === $hash) continue;
            if (self::last_archived_hash($doc) === $hash && !empty($state[$doc])) {
                // Déjà archivée par une autre requête : l'état lu était périmé, on ne double pas l'archive
                $state[$doc]['hash'] = $hash;
                $stale = true;
                continue;
            }

            $now = time();
            $id = wp_insert_post([
                'post_type' => self::POST_TYPE,
                'post_status' => 'private',
                'post_title' => sprintf('%s, %s', CCRGPD_Shortcodes::t($def[1]), wp_date('d/m/Y H:i', $now)),
                'post_content' => $html,
                'meta_input' => ['_ccrgpd_doc' => $doc, '_ccrgpd_hash' => $hash, '_ccrgpd_plugin' => CCRGPD_VERSION],
            ], true);
            $state[$doc] = ['hash' => $hash, 'date' => $now, 'post' => is_wp_error($id) ? 0 : (int) $id];
            $changed[] = $doc;
            self::prune($doc);
            if ($page) {
                self::purge_page($page);
            }
        }
        if ($changed || !empty($stale)) {
            update_option(self::OPTION, $state, false);
        }
        return $changed;
    }

    private static function prune($doc)
    {
        $old = get_posts([
            'post_type' => self::POST_TYPE,
            'post_status' => 'private',
            'meta_key' => '_ccrgpd_doc',
            'meta_value' => $doc,
            'orderby' => 'date',
            'order' => 'DESC',
            'fields' => 'ids',
            'offset' => self::KEEP,
            'numberposts' => 50,
        ]);
        foreach ($old as $id) {
            wp_delete_post($id, true);
        }
    }

    /** La page sert un contenu calculé : sans purge, le cache garderait l'ancienne version */
    private static function purge_page($page_id)
    {
        if (function_exists('w3tc_flush_post')) {
            w3tc_flush_post($page_id);
        }
        if (function_exists('rocket_clean_post')) {
            rocket_clean_post($page_id);
        }
        clean_post_cache($page_id);
    }

    /**
     * @return array [['id', 'title', 'date'], ...] du plus récent au plus ancien
     */
    public static function history($doc, $limit = 10)
    {
        $posts = get_posts([
            'post_type' => self::POST_TYPE,
            'post_status' => 'private',
            'meta_key' => '_ccrgpd_doc',
            'meta_value' => $doc,
            'orderby' => 'date',
            'order' => 'DESC',
            'numberposts' => $limit,
        ]);
        return array_map(function ($p) {
            return ['id' => $p->ID, 'title' => $p->post_title, 'date' => strtotime($p->post_date_gmt . ' UTC')];
        }, $posts);
    }

    /** Affichage d'une version archivée */
    public static function handle_view()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Permission refusée');
        }
        check_admin_referer('ccrgpd_version_view');
        $post = get_post((int) ($_GET['id'] ?? 0));
        if (!$post || $post->post_type !== self::POST_TYPE) {
            wp_die('Version introuvable');
        }
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><title>' . esc_html($post->post_title) . '</title>'
            . '<style>body{font:15px/1.6 system-ui,sans-serif;max-width:860px;margin:40px auto;padding:0 20px;color:#1d2327}.ccrgpd-archive{background:#fcf9e8;border-left:4px solid #dba617;padding:10px 14px;margin-bottom:30px}</style></head><body>'
            . '<p class="ccrgpd-archive">Version archivée : <strong>' . esc_html($post->post_title) . '</strong>. Empreinte ' . esc_html((string) get_post_meta($post->ID, '_ccrgpd_hash', true)) . '.</p>'
            . wp_kses_post($post->post_content)
            . '</body></html>';
        exit;
    }
}
