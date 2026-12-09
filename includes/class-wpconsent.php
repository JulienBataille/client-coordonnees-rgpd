<?php
/**
 * WPConsent, source unique des traceurs publiés.
 *
 * - Lecture de son inventaire (services configurés, ce que la bannière gère et ce que liste [wpconsent_cookie_policy]).
 * - Ajout des services que son scanner ne voit pas (balises déclenchées par le conteneur GTM), par sa propre méthode
 *   auto_configure_services() et avec ses propres définitions de cookies. Ajout seulement : rien n'est jamais retiré.
 *   Automatique si son réglage « Auto-Update Services » est actif, sinon bouton dans l'onglet Cookies & traceurs.
 * - Pages utiles ajoutées à son scan (filtre wpconsent_get_option_manual_scan_pages) : par défaut il ne scanne que l'accueil.
 */
defined('ABSPATH') || exit;

class CCRGPD_WPConsent
{
    public const ADDED_OPTION = 'ccrgpd_wpconsent_added';
    public const SYNC_EVENT = 'ccrgpd_wpconsent_sync';
    public const MAX_SCAN_PAGES = 15;

    /** Clé du catalogue => slug de la bibliothèque WPConsent */
    public const SLUGS = [
        'ga4' => 'google-analytics',
        'gtm' => 'google-tag-manager',
        'gads' => 'google-ads',
        'meta' => 'facebook-pixel',
        'clarity' => 'clarity',
        'linkedin' => 'linkedin-insight',
        'tiktok' => 'tiktok-pixel',
        'hotjar' => 'hotjar',
        'youtube' => 'youtube',
        'vimeo' => 'vimeo',
        'gmaps' => 'google-maps',
        'recaptcha' => 'recaptcha',
        'calendly' => 'calendly',
        'matomo' => 'matomo',
    ];

    /**
     * Traceurs que WPConsent ne peut pas voir quand ils passent par GTM : seuls ceux-là sont ajoutés automatiquement.
     * Les contenus intégrés (YouTube, cartes...) sont dans le HTML : son propre scan les trouve.
     */
    public const GTM_KEYS = ['ga4', 'gads', 'meta', 'clarity', 'linkedin', 'tiktok', 'hotjar', 'msads'];

    /** Reconnaissance des services saisis à la main dans WPConsent (libellé libre) */
    private const LABEL_PATTERNS = [
        'gtm' => '/tag\s*manager|\bgtm\b/i',
        'ga4' => '/google\s*analytics|\bga4\b|\bgtag\b/i',
        'gads' => '/google\s*ads|adwords|conversion\s*linker|doubleclick/i',
        'meta' => '/facebook|meta\s*pixel|\bmeta\b/i',
        'clarity' => '/clarity/i',
        'hotjar' => '/hotjar/i',
        'linkedin' => '/linkedin/i',
        'tiktok' => '/tiktok/i',
        'msads' => '/bing|microsoft\s*ad/i',
        'youtube' => '/youtube/i',
        'vimeo' => '/vimeo/i',
        'gmaps' => '/google\s*maps|\bmaps\b/i',
        'recaptcha' => '/recaptcha/i',
        'calendly' => '/calendly/i',
        'matomo' => '/matomo|piwik/i',
    ];

    private static $inventory = null;

    public static function register()
    {
        add_filter('wpconsent_get_option_manual_scan_pages', [__CLASS__, 'scan_pages']);
        add_action(self::SYNC_EVENT, [__CLASS__, 'sync_from_last_scan']);
        add_action('admin_post_ccrgpd_wpconsent_add', [__CLASS__, 'handle_add']);
    }

    // ==================== ÉTAT ====================

    public static function active()
    {
        return function_exists('wpconsent') && is_object(wpconsent()) && isset(wpconsent()->cookies)
            && method_exists(wpconsent()->cookies, 'get_categories') && method_exists(wpconsent()->cookies, 'get_services_by_category');
    }

    /** L'écriture passe par le scanner et la bibliothèque de WPConsent, chargés en admin, AJAX et cron */
    public static function can_write()
    {
        return self::active() && isset(wpconsent()->scanner, wpconsent()->services)
            && method_exists(wpconsent()->scanner, 'auto_configure_services') && method_exists(wpconsent()->services, 'get_services');
    }

    /** Réglage « Auto-Update Services » de WPConsent */
    public static function auto_update()
    {
        return self::active() && isset(wpconsent()->settings) && (bool) wpconsent()->settings->get_option('scanner_auto_update', 0);
    }

    // ==================== INVENTAIRE ====================

    /**
     * Services configurés dans WPConsent
     *
     * @return array [['id', 'name', 'slug', 'category', 'category_name', 'key', 'auto_added'], ...]
     */
    public static function inventory($refresh = false)
    {
        if (self::$inventory !== null && !$refresh) {
            return self::$inventory;
        }
        $out = [];
        if (self::active()) {
            try {
                foreach ((array) wpconsent()->cookies->get_categories() as $cat_slug => $cat) {
                    if (empty($cat['id'])) continue;
                    foreach ((array) wpconsent()->cookies->get_services_by_category($cat['id']) as $s) {
                        $term = get_term((int) $s['id']);
                        $source = (string) get_term_meta((int) $s['id'], '_wpconsent_source_slug', true);
                        $slug = $source !== '' ? $source : ($term && !is_wp_error($term) ? $term->slug : '');
                        $out[] = [
                            'id' => (int) $s['id'],
                            'name' => (string) $s['name'],
                            'slug' => $slug,
                            'category' => (string) $cat_slug,
                            'category_name' => (string) ($cat['name'] ?? $cat_slug),
                            'key' => self::key_for($slug, (string) $s['name']),
                            'auto_added' => (bool) get_term_meta((int) $s['id'], '_wpconsent_auto_added', true),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                $out = [];
            }
        }
        return self::$inventory = $out;
    }

    /** Clé du catalogue d'un service WPConsent ('' si inconnu) */
    public static function key_for($slug, $name)
    {
        $by_slug = array_flip(self::SLUGS);
        if (isset($by_slug[$slug])) return $by_slug[$slug];
        $scanner_slugs = ['microsoft-clarity' => 'clarity', 'tiktok' => 'tiktok', 'google-recaptcha' => 'recaptcha'];
        if (isset($scanner_slugs[$slug])) return $scanner_slugs[$slug];
        foreach (self::LABEL_PATTERNS as $key => $re) {
            if (preg_match($re, $name) || preg_match($re, str_replace('-', ' ', $slug))) return $key;
        }
        return '';
    }

    /** Clés du catalogue présentes dans WPConsent */
    public static function keys()
    {
        return array_values(array_unique(array_filter(array_column(self::inventory(), 'key'))));
    }

    // ==================== AJOUT ====================

    /**
     * Ajoute des services à WPConsent avec ses définitions. Jamais de suppression.
     *
     * @param string[] $keys   Clés du catalogue
     * @param string   $source gtm | manual
     * @return array ['added' => [clé], 'failed' => [clé => raison]]
     */
    public static function add(array $keys, $source = 'manual')
    {
        $res = ['added' => [], 'failed' => []];
        if (!self::can_write()) {
            foreach ($keys as $k) $res['failed'][$k] = 'WPConsent indisponible dans ce contexte';
            return $res;
        }
        $present = self::keys();
        $slugs = [];
        foreach ($keys as $k) {
            if (in_array($k, $present, true)) continue;
            if (empty(self::SLUGS[$k])) {
                $res['failed'][$k] = 'service absent de la bibliothèque WPConsent : à ajouter à la main';
                continue;
            }
            $slugs[$k] = self::SLUGS[$k];
        }
        if (!$slugs) return $res;

        try {
            // Charge les définitions demandées dans la bibliothèque (cache fichier de WPConsent, sinon son API).
            // Si elle a déjà été chargée dans la requête sans ces services, sa liste en mémoire est vidée pour la recharger.
            $needed = array_values($slugs);
            $lib = (array) wpconsent()->services->get_services($needed);
            if (array_diff($needed, array_keys($lib))) {
                try {
                    $prop = new \ReflectionProperty(get_class(wpconsent()->services), 'services');
                    $prop->setAccessible(true);
                    $prop->setValue(wpconsent()->services, []);
                    wpconsent()->services->get_services($needed);
                } catch (\Throwable $e) {
                    // Bibliothèque inchangée : les services absents sont signalés en échec plus bas
                }
            }
            wpconsent()->scanner->auto_configure_services($needed);
            if (method_exists(wpconsent()->cookies, 'clear_cookies_cache')) {
                wpconsent()->cookies->clear_cookies_cache();
            }
        } catch (\Throwable $e) {
            foreach (array_keys($slugs) as $k) $res['failed'][$k] = $e->getMessage();
            return $res;
        }

        $now = self::keys_after_refresh();
        $log = get_option(self::ADDED_OPTION, []);
        $log = is_array($log) ? $log : [];
        foreach (array_keys($slugs) as $k) {
            if (in_array($k, $now, true)) {
                $res['added'][] = $k;
                $log[$k] = ['time' => time(), 'source' => $source, 'user' => get_current_user_id()];
            } else {
                $res['failed'][$k] = 'définition introuvable dans la bibliothèque WPConsent (réseau ou service inconnu)';
            }
        }
        update_option(self::ADDED_OPTION, $log, false);
        if ($res['added']) {
            CCRGPD_Trackers::flush_cache();
            CCRGPD_Versions::schedule_check();
        }
        return $res;
    }

    private static function keys_after_refresh()
    {
        self::inventory(true);
        return self::keys();
    }

    /**
     * Après un scan : ajoute ce que le conteneur GTM déclenche et que WPConsent ne liste pas,
     * si son réglage d'ajout automatique est actif. Hors admin, AJAX et cron (MCP), l'ajout est confié au cron.
     */
    public static function sync_from_scan(array $state)
    {
        if (!self::active() || !self::auto_update()) {
            return [];
        }
        $missing = self::gtm_missing($state);
        if (!$missing) {
            return [];
        }
        if (!self::can_write()) {
            if (!wp_next_scheduled(self::SYNC_EVENT)) {
                wp_schedule_single_event(time() + 30, self::SYNC_EVENT);
            }
            return [];
        }
        return self::add($missing, 'gtm');
    }

    public static function sync_from_last_scan()
    {
        $scan = CCRGPD_Scanner::results();
        if ($scan) {
            self::sync_from_scan($scan);
        }
    }

    /** Clés que le conteneur GTM déclenche et que WPConsent ne liste pas */
    public static function gtm_missing(array $state)
    {
        $present = self::keys();
        $missing = [];
        foreach ((array) ($state['services'] ?? []) as $key => $evidence) {
            if (!in_array($key, self::GTM_KEYS, true) || in_array($key, $present, true)) continue;
            foreach ((array) $evidence as $e) {
                if (strpos($e, 'Conteneur GTM-') === 0) {
                    $missing[] = $key;
                    break;
                }
            }
        }
        return $missing;
    }

    /** Bouton « Ajouter à WPConsent » de l'onglet Cookies & traceurs */
    public static function handle_add()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Permission refusée');
        }
        check_admin_referer('ccrgpd_wpconsent_add');
        $key = sanitize_key($_POST['key'] ?? '');
        $res = self::add([$key], 'manual');
        $label = CCRGPD_Trackers::CATALOG[$key]['label'] ?? $key;
        $msg = $res['added'] ? [sprintf('%s ajouté à WPConsent, avec ses cookies.', $label)] : [sprintf('%s non ajouté : %s.', $label, $res['failed'][$key] ?? 'déjà présent')];
        set_transient('ccrgpd_notice_' . get_current_user_id(), $msg, 60);
        wp_safe_redirect(admin_url('admin.php?page=' . CCRGPD_Constants::MENU_SLUG) . '#tab-cookies');
        exit;
    }

    /** Services ajoutés par le plugin (journal) */
    public static function added_log()
    {
        $log = get_option(self::ADDED_OPTION, []);
        return is_array($log) ? $log : [];
    }

    // ==================== PAGES DU SCAN WPCONSENT ====================

    /**
     * Ajoute à la liste de pages du scan WPConsent : pages qui portent un formulaire, pages légales,
     * pages où un contenu intégré ou un script tiers est détecté. Sa propre sélection est conservée en tête.
     */
    public static function scan_pages($ids)
    {
        static $ours = null;
        $ids = array_values(array_filter(array_map('absint', (array) $ids)));
        if ($ours === null) {
            $ours = [];
            foreach (CCRGPD_Form_Usage::map() as $places) {
                foreach ($places as $p) {
                    if (!empty($p['id'])) $ours[] = (int) $p['id'];
                }
            }
            foreach (array_keys(CCRGPD_Tools::PAGES) as $sc) {
                if ($id = CCRGPD_Tools::find_page($sc)) $ours[] = (int) $id;
            }
            foreach (CCRGPD_Trackers::detected() as $d) {
                foreach ((array) $d['sources'] as $src) {
                    if (preg_match('/\(#(\d+)\)$/', $src, $m)) $ours[] = (int) $m[1];
                }
            }
            $ours = array_values(array_filter(array_unique($ours), function ($id) {
                return get_post_status($id) === 'publish' && is_post_type_viewable(get_post_type($id));
            }));
        }
        return array_slice(array_values(array_unique(array_merge($ids, $ours))), 0, max(self::MAX_SCAN_PAGES, count($ids)));
    }
}
