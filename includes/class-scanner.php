<?php
/**
 * Scanner du site, entièrement local : aucune page n'est envoyée à un service tiers.
 *
 * 1. Le site se requête lui-même (visiteur anonyme, sans cookie) sur une sélection de pages et analyse le HTML
 *    servi : scripts, iframes, images, feuilles de style, domaines tiers, cookies posés par le serveur.
 * 2. Chaque conteneur Google Tag Manager trouvé est téléchargé et ses balises sont lues (GA4, Google Ads, Meta,
 *    Clarity, modèles de la galerie...). La liste des balises est lue, pas le fichier entier : le moteur de GTM
 *    contient en dur des adresses Google Ads même quand aucune balise Ads n'est configurée.
 * 3. Les résultats du dernier scan de WPConsent (option wpconsent_scanner_data) sont repris quand il est actif.
 *
 * Limite : le JavaScript n'est pas exécuté. Un cookie posé par un script ou un service chargé par un autre script
 * (hors conteneur GTM) n'est vu qu'à la vérification dans un vrai navigateur.
 */
defined('ABSPATH') || exit;

class CCRGPD_Scanner
{
    public const OPTION = 'ccrgpd_scan';
    public const RUN = 'ccrgpd_scan_run_';
    public const CRON = 'ccrgpd_weekly_scan';
    public const MAX_URLS = 15;

    /** Hôte (suffixe) ou hôte + début de chemin => clé (traceur du catalogue ou repère) */
    private const DOMAINS = [
        'googletagmanager.com/gtm.js' => 'gtm',
        'googletagmanager.com/ns.html' => 'gtm',
        'google-analytics.com' => 'ga4',
        'analytics.google.com' => 'ga4',
        'googleadservices.com' => 'gads',
        'googlesyndication.com' => 'gads',
        'doubleclick.net' => 'gads',
        'connect.facebook.net' => 'meta',
        'facebook.com/tr' => 'meta',
        'facebook.com/plugins' => 'meta_embed',
        'instagram.com' => 'meta_embed',
        'cdninstagram.com' => 'meta_embed',
        'clarity.ms' => 'clarity',
        'hotjar.com' => 'hotjar',
        'licdn.com' => 'linkedin',
        'ads.linkedin.com' => 'linkedin',
        'bat.bing.com' => 'msads',
        'analytics.tiktok.com' => 'tiktok',
        'youtube.com' => 'youtube',
        'youtube-nocookie.com' => 'youtube',
        'youtu.be' => 'youtube',
        'ytimg.com' => 'youtube',
        'player.vimeo.com' => 'vimeo',
        'vimeocdn.com' => 'vimeo',
        'maps.googleapis.com' => 'gmaps',
        'maps.gstatic.com' => 'gmaps',
        'google.com/maps' => 'gmaps',
        'maps.google.com' => 'gmaps',
        'calendly.com' => 'calendly',
        'google.com/recaptcha' => 'recaptcha',
        'gstatic.com/recaptcha' => 'recaptcha',
        'recaptcha.net' => 'recaptcha',
        // Repères (pas des traceurs du catalogue)
        'fonts.googleapis.com' => 'gfonts',
        'fonts.gstatic.com' => 'gfonts',
        'challenges.cloudflare.com' => 'turnstile',
        'gravatar.com' => 'gravatar',
        's.w.org' => 'wp_emoji',
        'sibforms.com' => 'brevo_form',
        'sendinblue.com' => 'brevo_form',
        'brevo.com' => 'brevo_form',
        'googletagmanager.com/gtag/js' => 'gtag',
    ];

    /** Hôtes cités dans le code sans être chargés (espaces de noms, vocabulaires) */
    private const IGNORED_HOSTS = ['w3.org', 'schema.org', 'gmpg.org', 'ogp.me', 'purl.org', 'api.w.org', 'json-schema.org', 'xmlns.com', 'example.com'];

    /** Repères affichés et contrôlés, hors catalogue des traceurs */
    public const NOTABLE = [
        'wp_emoji' => 'Émojis WordPress chargés depuis s.w.org',
        'gfonts' => 'Polices Google chargées depuis Google',
        'turnstile' => 'Cloudflare Turnstile',
        'gravatar' => 'Gravatar (avatars des commentaires)',
        'brevo_form' => 'Formulaire ou script Brevo',
    ];

    /** Type de balise GTM => clé de traceur */
    private const GTM_TAG_TYPES = [
        '__gaawe' => 'ga4', '__gaawc' => 'ga4', '__ua' => 'ga4',
        '__awct' => 'gads', '__sp' => 'gads', '__awcc' => 'gads', '__awud' => 'gads', '__flc' => 'gads', '__fls' => 'gads', '__gclidw' => 'gads',
        '__baut' => 'msads', '__bzi' => 'linkedin', '__hjtc' => 'hotjar',
    ];

    public const GTM_TAG_LABELS = [
        '__googtag' => 'balise Google', '__gaawe' => 'événement GA4', '__gaawc' => 'configuration GA4', '__ua' => 'Universal Analytics (obsolète)',
        '__awct' => 'conversion Google Ads', '__sp' => 'remarketing Google Ads', '__awcc' => 'appels Google Ads', '__awud' => 'données fournies par l\'utilisateur (Ads)',
        '__flc' => 'Floodlight', '__fls' => 'Floodlight', '__gclidw' => 'Conversion Linker (cookies _gcl_*)',
        '__baut' => 'Microsoft Advertising (UET)', '__bzi' => 'LinkedIn Insight', '__hjtc' => 'Hotjar', '__html' => 'HTML personnalisé',
    ];

    /** Variables globales des modèles de la galerie GTM (permission access_globals) => traceur */
    private const GTM_GLOBALS = [
        'fbq' => 'meta', '_fbq' => 'meta', 'clarity' => 'clarity', 'ttq' => 'tiktok', '_linkedin_partner_id' => 'linkedin',
        'lintrk' => 'linkedin', 'uetq' => 'msads', 'hj' => 'hotjar', '_hjSettings' => 'hotjar', '_paq' => 'matomo',
    ];

    /** Services du scanner WPConsent => clé du catalogue */
    private const WPCONSENT_SLUGS = [
        'google-analytics' => 'ga4', 'google-tag-manager' => 'gtm', 'google-ads' => 'gads', 'facebook-pixel' => 'meta',
        'youtube' => 'youtube', 'vimeo' => 'vimeo', 'clarity' => 'clarity', 'microsoft-clarity' => 'clarity', 'hotjar' => 'hotjar',
        'linkedin-insight' => 'linkedin', 'tiktok' => 'tiktok', 'tiktok-pixel' => 'tiktok', 'google-maps' => 'gmaps',
        'matomo' => 'matomo', 'calendly' => 'calendly', 'recaptcha' => 'recaptcha', 'google-recaptcha' => 'recaptcha',
    ];

    public static function register()
    {
        add_action(self::CRON, [__CLASS__, 'run_cron']);
        add_action('init', [__CLASS__, 'schedule']);
        add_filter('cron_schedules', [__CLASS__, 'cron_schedules']);
        add_action('wp_ajax_ccrgpd_scan_start', [__CLASS__, 'ajax_start']);
        add_action('wp_ajax_ccrgpd_scan_page', [__CLASS__, 'ajax_page']);
        add_action('wp_ajax_ccrgpd_scan_finish', [__CLASS__, 'ajax_finish']);
    }

    // ==================== PLANIFICATION ====================

    /** « weekly » est natif depuis WordPress 5.4 */
    public static function cron_schedules($schedules)
    {
        if (!isset($schedules['weekly'])) {
            $schedules['weekly'] = ['interval' => WEEK_IN_SECONDS, 'display' => 'Une fois par semaine'];
        }
        return $schedules;
    }

    public static function schedule()
    {
        if (!wp_next_scheduled(self::CRON)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'weekly', self::CRON);
        }
    }

    public static function unschedule()
    {
        wp_clear_scheduled_hook(self::CRON);
    }

    public static function run_cron()
    {
        self::run(50, 'cron');
    }

    // ==================== PAGES À SCANNER ====================

    /**
     * Accueil, pages qui portent un formulaire, pages légales, contenus récents, pages ajoutées à la main.
     *
     * @return string[]
     */
    public static function urls()
    {
        $urls = [];
        $front = (int) get_option('page_on_front');
        $urls[] = (get_option('show_on_front') === 'page' && $front) ? get_permalink($front) : home_url('/');

        foreach (CCRGPD_Form_Usage::map() as $places) {
            foreach ($places as $p) {
                if (!empty($p['id']) && get_post_status($p['id']) === 'publish' && is_post_type_viewable(get_post_type($p['id']))) {
                    $urls[] = get_permalink($p['id']);
                }
            }
        }
        foreach (array_keys(CCRGPD_Tools::PAGES) as $sc) {
            if ($id = CCRGPD_Tools::find_page($sc)) {
                $urls[] = get_permalink($id);
            }
        }
        $recent = get_posts(['post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 5, 'orderby' => 'modified', 'fields' => 'ids']);
        $recent = array_merge($recent, get_posts(['post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 3, 'fields' => 'ids']));
        foreach ($recent as $id) {
            $urls[] = get_permalink($id);
        }

        $host = self::host(home_url());
        foreach (preg_split('/\R/', (string) get_option('ccrgpd_scan_urls', '')) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if (strpos($line, '/') === 0) $line = home_url($line);
            if (self::host($line) === $host) $urls[] = $line;
        }

        $urls = array_values(array_unique(array_filter(array_map('esc_url_raw', $urls))));
        return array_slice(apply_filters('ccrgpd_scan_urls', $urls), 0, self::MAX_URLS);
    }

    // ==================== SCAN ====================

    /**
     * Scan complet dans un budget de temps (cron, MCP). L'écran d'administration passe par AJAX, page par page.
     */
    public static function run($budget = 50, $source = 'manual')
    {
        $start = microtime(true);
        $state = self::empty_state($source);
        foreach (self::urls() as $url) {
            if ($state['pages'] && microtime(true) - $start > $budget - 10) {
                $state['complete'] = false;
                break;
            }
            self::merge_page($state, self::scan_url($url, 10));
        }
        return self::finish($state);
    }

    public static function empty_state($source = 'manual')
    {
        return ['date' => 0, 'source' => $source, 'complete' => true, 'pages' => [], 'services' => [], 'hosts' => [], 'cookies' => [], 'gtm_ids' => [], 'gtm' => [], 'consent_default_html' => false, 'wpconsent' => null];
    }

    /** Requête anonyme vers une page du site */
    public static function fetch($url, $timeout = 10)
    {
        $headers = [];
        // Préprod protégée par mot de passe : l'authentification de l'administrateur est transmise
        if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
            $headers['Authorization'] = sanitize_text_field(wp_unslash($_SERVER['HTTP_AUTHORIZATION']));
        }
        // wpconsent_debug : WPConsent laisse les scripts tels quels (pas de blocage) pour qu'ils soient visibles
        $target = add_query_arg(['ccrgpd_scan' => '1', 'wpconsent_debug' => 'true'], $url);
        return wp_remote_get($target, [
            'timeout' => $timeout,
            'redirection' => 3,
            'sslverify' => false,
            'headers' => $headers,
            'user-agent' => 'Mozilla/5.0 (compatible; CCRGPD-Scanner/' . CCRGPD_VERSION . '; +' . home_url('/') . ')',
        ]);
    }

    /**
     * Analyse d'une page
     *
     * @return array ['url', 'status', 'error', 'services' => [clé => [preuve]], 'hosts' => [hôte => clé], 'cookies' => [], 'gtm_ids' => [], 'consent_default_html' => bool]
     */
    public static function scan_url($url, $timeout = 10)
    {
        $res = self::fetch($url, $timeout);
        $page = ['url' => $url, 'status' => 0, 'error' => '', 'services' => [], 'hosts' => [], 'cookies' => [], 'gtm_ids' => [], 'consent_default_html' => false];
        if (is_wp_error($res)) {
            $page['error'] = $res->get_error_message();
            return $page;
        }
        $page['status'] = (int) wp_remote_retrieve_response_code($res);
        $html = (string) wp_remote_retrieve_body($res);
        if ($page['status'] < 200 || $page['status'] >= 300 || trim($html) === '') {
            $page['error'] = sprintf('HTTP %d', $page['status']);
            return $page;
        }
        foreach ((array) wp_remote_retrieve_cookies($res) as $cookie) {
            if (is_object($cookie) && !empty($cookie->name)) {
                $page['cookies'][] = $cookie->name;
            }
        }
        return array_merge($page, self::analyze_html($html, self::path_label($url)));
    }

    /**
     * Analyse d'un HTML (sans exécution du JavaScript)
     */
    public static function analyze_html($html, $where = '')
    {
        $out = ['services' => [], 'hosts' => [], 'gtm_ids' => [], 'consent_default_html' => false];
        $site = self::host(home_url());
        $add = function ($key, $evidence) use (&$out) {
            if (!in_array($evidence, $out['services'][$key] ?? [], true)) {
                $out['services'][$key][] = $evidence;
            }
        };

        $urls = [];
        // Ressources chargées par la page (attributs src, href des link, data-src des chargements différés)
        if (preg_match_all('#<(script|iframe|img|link|source|embed|video|audio)\b([^>]*)>#i', $html, $tags, PREG_SET_ORDER)) {
            foreach ($tags as $t) {
                $el = strtolower($t[1]);
                if ($el === 'link' && !preg_match('#\brel\s*=\s*["\']?[^"\'>]*(stylesheet|preconnect|dns-prefetch|preload|modulepreload)#i', $t[2])) {
                    continue;
                }
                if (preg_match_all('#\b(?:data-[a-z0-9-]*src|src|href)\s*=\s*(["\'])(.*?)\1#i', $t[2], $attrs)) {
                    foreach ($attrs[2] as $u) {
                        $urls[] = [$u, $el];
                    }
                }
            }
        }
        // Façades à chargement différé (carte ou vidéo chargée au clic, data-src sur un div ou un bouton) :
        // retenues seulement si l'adresse est une intégration, pas un lien vers une fiche ou un profil
        if (preg_match_all('#<([a-z][a-z0-9-]*)\b([^>]*\bdata-[a-z0-9-]*src\s*=\s*(["\'])(https?://[^"\']+)\3[^>]*)>#i', $html, $lazy, PREG_SET_ORDER)) {
            foreach ($lazy as $l) {
                $el = strtolower($l[1]);
                if (in_array($el, ['script', 'iframe', 'img', 'link', 'source', 'embed', 'video', 'audio'], true)) continue;
                $u = html_entity_decode($l[4], ENT_QUOTES);
                $key = self::classify($u);
                if ($key !== '' && CCRGPD_Trackers::is_embed_url($key, $u)) {
                    $urls[] = [$u, 'façade ' . $el];
                }
            }
        }
        // Adresses écrites dans les scripts en ligne (chargeurs, snippets)
        if (preg_match_all('#<script\b([^>]*)>(.*?)</script>#is', $html, $inline, PREG_SET_ORDER)) {
            foreach ($inline as $sc) {
                // Données structurées, modèles, règles de préchargement : pas du code exécuté
                if (preg_match('#\btype\s*=\s*["\']?[^"\'>]*(json|template|speculationrules)#i', $sc[1])) {
                    continue;
                }
                $code = $sc[2];
                $code = str_replace('\\/', '/', $code);
                if (preg_match_all('#(?:https?:)?//[a-z0-9.-]+\.[a-z]{2,}[^\s"\'<>()\\\\]*#i', $code, $m)) {
                    foreach ($m[0] as $u) {
                        $urls[] = [$u, 'script en ligne'];
                    }
                }
                foreach (CCRGPD_Trackers::match_text($code) as $key) {
                    $add($key, sprintf('Script en ligne (%s)', $where));
                }
                if (preg_match('#gtag\(\s*["\']consent["\']\s*,\s*["\']default["\']#', $code)) {
                    $out['consent_default_html'] = true;
                }
            }
        }

        foreach ($urls as list($u, $el)) {
            $u = html_entity_decode(trim($u), ENT_QUOTES);
            if (strpos($u, '//') === 0) $u = 'https:' . $u;
            if (!preg_match('#^https?://#i', $u)) continue;
            $host = self::host($u);
            if ($host === '' || $host === $site || self::ends_with($host, '.' . $site) || self::ignored_host($host)) continue;
            $key = self::classify($u);
            if ($el === 'script en ligne' && $key !== '' && !CCRGPD_Trackers::is_embed_url($key, $u)) {
                // Lien cité dans un script (profil, fiche Google...), pas une ressource chargée : ni traceur ni domaine inconnu
                continue;
            }
            if ($key === 'gtag') {
                // gtag.js : G- (GA4), AW- (Google Ads), GT- (balise Google)
                $id = strtoupper((string) self::query_param($u, 'id'));
                $key = strpos($id, 'AW-') === 0 ? 'gads' : 'ga4';
                $add($key, sprintf('gtag.js %s (%s)', $id, $where));
            } elseif ($key !== '') {
                $add($key, sprintf('%s %s (%s)', $el, $host, $where));
            }
            $out['hosts'][$host] = $key;
        }

        if (preg_match_all('#\bGTM-[A-Z0-9]{4,10}\b#', $html, $g)) {
            $out['gtm_ids'] = array_values(array_unique($g[0]));
            foreach ($out['gtm_ids'] as $id) {
                $add('gtm', sprintf('Conteneur %s (%s)', $id, $where));
            }
        }
        return $out;
    }

    /** Clé d'une URL d'après le catalogue des domaines ('' si inconnue) */
    public static function classify($url)
    {
        $host = self::host($url);
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $hostpath = $host . $path;
        $best = '';
        $len = 0;
        foreach (self::DOMAINS as $needle => $key) {
            $match = strpos($needle, '/') !== false
                ? (strpos($hostpath, $needle) === 0 || strpos($hostpath, 'www.' . $needle) === 0)
                : ($host === $needle || self::ends_with($host, '.' . $needle));
            if ($match && strlen($needle) > $len) {
                $best = $key;
                $len = strlen($needle);
            }
        }
        if ($best === '' && preg_match('#/(matomo|piwik)\.(js|php)#i', $path)) {
            $best = 'matomo';
        }
        return $best;
    }

    // ==================== CONTENEUR GTM ====================

    /**
     * Balises d'un conteneur GTM publié
     *
     * @return array ['id', 'ok', 'error', 'version', 'types' => [type => n], 'ids' => [], 'services' => [clé => [preuve]], 'consent_template' => bool, 'consent_default_denied' => bool]
     */
    public static function analyze_gtm($id)
    {
        $out = ['id' => $id, 'ok' => false, 'error' => '', 'version' => '', 'types' => [], 'ids' => [], 'services' => [], 'consent_template' => false, 'consent_default_denied' => false];
        $res = wp_remote_get('https://www.googletagmanager.com/gtm.js?id=' . rawurlencode($id), ['timeout' => 15]);
        if (is_wp_error($res)) {
            $out['error'] = $res->get_error_message();
            return $out;
        }
        if ((int) wp_remote_retrieve_response_code($res) !== 200) {
            $out['error'] = 'HTTP ' . (int) wp_remote_retrieve_response_code($res);
            return $out;
        }
        return array_merge($out, self::parse_gtm((string) wp_remote_retrieve_body($res), $id));
    }

    /** Lecture du JavaScript d'un conteneur (séparée pour les tests) */
    public static function parse_gtm($js, $id)
    {
        $out = ['ok' => false, 'version' => '', 'types' => [], 'ids' => [], 'services' => [], 'consent_template' => false, 'consent_default_denied' => false];
        $start = strpos($js, '"tags":[');
        if ($start === false) {
            $out['error'] = 'Conteneur illisible (liste des balises introuvable).';
            return $out;
        }
        $out['ok'] = true;
        $out['error'] = '';
        if (preg_match('#"resource"\s*:\s*\{\s*"version"\s*:\s*"(\d+)"#', $js, $v)) {
            $out['version'] = $v[1];
        }
        $end = strpos($js, '"predicates"', $start);
        $tags = substr($js, $start, $end !== false ? $end - $start : 200000);
        $tags_clean = str_replace(['\\/', '\\u003C', '\\u003E', '\\u003c', '\\u003e', '\\"'], ['/', '<', '>', '<', '>', '"'], $tags);

        $add = function ($key, $evidence) use (&$out) {
            if (!in_array($evidence, $out['services'][$key] ?? [], true)) {
                $out['services'][$key][] = $evidence;
            }
        };

        preg_match_all('#"function":"(__[A-Za-z0-9_]+)"#', $tags, $f);
        foreach ($f[1] as $type) {
            $out['types'][$type] = ($out['types'][$type] ?? 0) + 1;
        }

        // Identifiants des balises Google
        if (preg_match_all('#"vtp_(?:tagId|measurementIdOverride|measurementId|conversionId)":"((?:G|AW|DC|GT)-[A-Z0-9]+|\d{6,})"#', $tags, $ids)) {
            $out['ids'] = array_values(array_unique($ids[1]));
        }

        foreach ($out['types'] as $type => $n) {
            $label = self::GTM_TAG_LABELS[$type] ?? $type;
            $evidence = sprintf('Conteneur %s : %s%s', $id, $label, $n > 1 ? ' (x' . $n . ')' : '');
            if ($type === '__googtag') {
                foreach ($out['ids'] as $tid) {
                    if (strpos($tid, 'AW-') === 0) $add('gads', sprintf('Conteneur %s : balise Google %s', $id, $tid));
                    elseif (strpos($tid, 'G-') === 0 || strpos($tid, 'GT-') === 0) $add('ga4', sprintf('Conteneur %s : balise Google %s', $id, $tid));
                }
            } elseif (isset(self::GTM_TAG_TYPES[$type])) {
                $add(self::GTM_TAG_TYPES[$type], $evidence);
            }
        }

        // HTML personnalisé et images : adresses et snippets connus, dans la seule liste des balises
        if (isset($out['types']['__html']) || isset($out['types']['__img'])) {
            foreach (CCRGPD_Trackers::match_text($tags_clean) as $key) {
                $add($key, sprintf('Conteneur %s : balise HTML personnalisé', $id));
            }
            if (preg_match_all('#https?://[a-z0-9.-]+\.[a-z]{2,}[^\s"\'<>()\\\\]*#i', $tags_clean, $m)) {
                foreach ($m[0] as $u) {
                    $key = self::classify($u);
                    if ($key !== '' && !isset(self::NOTABLE[$key]) && $key !== 'gtag') {
                        $add($key, sprintf('Conteneur %s : balise HTML personnalisé (%s)', $id, self::host($u)));
                    }
                }
            }
        }

        // Modèles de la galerie (__cvt_*) : leurs permissions disent ce qu'ils chargent et ce qu'ils touchent
        $p = strpos($js, '"permissions":');
        $perms = $p !== false ? substr($js, $p, (strpos($js, '"sandboxed_scripts"', $p) ?: $p + 100000) - $p) : '';
        foreach (array_keys($out['types']) as $type) {
            if (strpos($type, '__cvt_') !== 0 || $perms === '') continue;
            $block = self::json_block($perms, '"' . $type . '":');
            if ($block === '') continue;
            $block_clean = str_replace('\\/', '/', $block);
            if (strpos($block, 'access_consent') !== false && strpos($block, '"write":true') !== false) {
                $out['consent_template'] = true;
            }
            if (preg_match_all('#https?://[a-z0-9.-]+\.[a-z]{2,}[^\s"\'<>()\\\\]*#i', $block_clean, $m)) {
                foreach ($m[0] as $u) {
                    $key = self::classify($u);
                    if ($key !== '' && !isset(self::NOTABLE[$key]) && $key !== 'gtag') {
                        $add($key, sprintf('Conteneur %s : modèle de la galerie (%s)', $id, self::host($u)));
                    }
                }
            }
            if (preg_match_all('#"key":"([A-Za-z_$][A-Za-z0-9_$]*)#', $block, $g)) {
                foreach ($g[1] as $global) {
                    if (isset(self::GTM_GLOBALS[$global])) {
                        $add(self::GTM_GLOBALS[$global], sprintf('Conteneur %s : modèle de la galerie (%s)', $id, $global));
                    }
                }
            }
        }

        $out['consent_default_denied'] = (bool) preg_match('#"vtp_(?:analytics|ad)_storage":"denied"#', $tags);
        return $out;
    }

    /** Objet JSON qui suit une clé (accolades équilibrées, chaînes ignorées) */
    private static function json_block($text, $key)
    {
        $i = strpos($text, $key);
        if ($i === false) return '';
        $i = strpos($text, '{', $i);
        if ($i === false) return '';
        $depth = 0;
        $in_str = false;
        $len = strlen($text);
        for ($j = $i; $j < $len; $j++) {
            $c = $text[$j];
            if ($in_str) {
                if ($c === '\\') { $j++; continue; }
                if ($c === '"') $in_str = false;
                continue;
            }
            if ($c === '"') { $in_str = true; continue; }
            if ($c === '{') $depth++;
            if ($c === '}' && --$depth === 0) return substr($text, $i, $j - $i + 1);
        }
        return '';
    }

    // ==================== AGRÉGATION ====================

    public static function merge_page(array &$state, array $page)
    {
        $state['pages'][] = ['url' => $page['url'], 'status' => $page['status'], 'error' => $page['error']];
        foreach ($page['services'] as $key => $evidence) {
            $state['services'][$key] = array_slice(array_values(array_unique(array_merge($state['services'][$key] ?? [], $evidence))), 0, 40);
        }
        foreach ($page['hosts'] as $host => $key) {
            $state['hosts'][$host] = $key;
        }
        foreach ($page['cookies'] as $c) {
            $state['cookies'][$c] = $state['cookies'][$c] ?? self::path_label($page['url']);
        }
        $state['gtm_ids'] = array_values(array_unique(array_merge($state['gtm_ids'], $page['gtm_ids'])));
        $state['consent_default_html'] = $state['consent_default_html'] || $page['consent_default_html'];
    }

    /** Conteneurs GTM, reprise de WPConsent, enregistrement */
    public static function finish(array $state)
    {
        foreach (array_slice($state['gtm_ids'], 0, 3) as $id) {
            $g = self::analyze_gtm($id);
            $state['gtm'][$id] = $g;
            foreach ($g['services'] as $key => $evidence) {
                $state['services'][$key] = array_values(array_unique(array_merge($state['services'][$key] ?? [], $evidence)));
            }
        }
        $state['wpconsent'] = self::wpconsent_results();
        if ($state['wpconsent']) {
            foreach ($state['wpconsent']['keys'] as $key => $label) {
                $state['services'][$key][] = sprintf('Scanner WPConsent : %s', $label);
                $state['services'][$key] = array_values(array_unique($state['services'][$key]));
            }
        }
        $state['date'] = time();
        update_option(self::OPTION, $state, false);
        CCRGPD_Trackers::flush_cache();
        // Ce que le conteneur GTM déclenche et que WPConsent ne liste pas : ajouté si son réglage d'ajout automatique est actif
        $state['wpconsent_added'] = CCRGPD_WPConsent::sync_from_scan($state)['added'] ?? [];
        if ($state['wpconsent_added']) {
            update_option(self::OPTION, $state, false);
        }
        CCRGPD_Versions::schedule_check();
        return $state;
    }

    /** Dernier scan de WPConsent : services reconnus et non reconnus */
    public static function wpconsent_results()
    {
        $data = get_option('wpconsent_scanner_data');
        if (!is_array($data) || empty($data['data']['scripts']) || !is_array($data['data']['scripts'])) {
            return null;
        }
        $keys = [];
        $others = [];
        foreach ($data['data']['scripts'] as $scripts) {
            foreach ((array) $scripts as $s) {
                $slug = (string) ($s['name'] ?? '');
                $label = (string) ($s['service'] ?? $slug);
                if (isset(self::WPCONSENT_SLUGS[$slug])) {
                    $keys[self::WPCONSENT_SLUGS[$slug]] = $label;
                } elseif ($label !== '') {
                    $others[] = $label;
                }
            }
        }
        return ['date' => (string) ($data['date'] ?? ''), 'keys' => $keys, 'others' => array_values(array_unique($others))];
    }

    public static function results()
    {
        $r = get_option(self::OPTION);
        return is_array($r) && !empty($r['date']) ? $r : null;
    }

    /** Domaines tiers non identifiés du dernier scan */
    public static function unknown_hosts($results = null)
    {
        $results = $results ?? self::results();
        if (!$results) return [];
        return array_keys(array_filter($results['hosts'], function ($k) { return $k === ''; }));
    }

    // ==================== AJAX (écran d'administration) ====================

    private static function ajax_guard()
    {
        check_ajax_referer('ccrgpd_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission refusée');
        }
    }

    public static function ajax_start()
    {
        self::ajax_guard();
        $urls = self::urls();
        set_transient(self::RUN . get_current_user_id(), ['urls' => $urls, 'state' => self::empty_state('manual')], HOUR_IN_SECONDS);
        wp_send_json_success(['urls' => $urls]);
    }

    public static function ajax_page()
    {
        self::ajax_guard();
        $run = get_transient(self::RUN . get_current_user_id());
        $i = (int) ($_POST['index'] ?? -1);
        if (!is_array($run) || !isset($run['urls'][$i])) {
            wp_send_json_error('Scan introuvable : relancez-le.');
        }
        $page = self::scan_url($run['urls'][$i], 15);
        self::merge_page($run['state'], $page);
        set_transient(self::RUN . get_current_user_id(), $run, HOUR_IN_SECONDS);
        wp_send_json_success([
            'url' => $page['url'],
            'error' => $page['error'],
            'found' => array_values(array_map(function ($k) {
                return CCRGPD_Trackers::CATALOG[$k]['label'] ?? (self::NOTABLE[$k] ?? $k);
            }, array_keys($page['services']))),
        ]);
    }

    public static function ajax_finish()
    {
        self::ajax_guard();
        $run = get_transient(self::RUN . get_current_user_id());
        if (!is_array($run)) {
            wp_send_json_error('Scan introuvable : relancez-le.');
        }
        delete_transient(self::RUN . get_current_user_id());
        $state = self::finish($run['state']);
        wp_send_json_success(['services' => count($state['services']), 'pages' => count($state['pages'])]);
    }

    // ==================== OUTILS ====================

    public static function host($url)
    {
        return strtolower(preg_replace('#^www\.#i', '', (string) wp_parse_url($url, PHP_URL_HOST)));
    }

    private static function ignored_host($host)
    {
        foreach (self::IGNORED_HOSTS as $h) {
            if ($host === $h || self::ends_with($host, '.' . $h)) return true;
        }
        return false;
    }

    private static function ends_with($haystack, $needle)
    {
        return $needle !== '' && substr($haystack, -strlen($needle)) === $needle;
    }

    private static function query_param($url, $name)
    {
        parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $q);
        return $q[$name] ?? '';
    }

    /** « / » pour l'accueil, chemin sinon */
    public static function path_label($url)
    {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $query = (string) wp_parse_url($url, PHP_URL_QUERY);
        return ($path === '' ? '/' : $path) . ($query !== '' ? '?' . $query : '');
    }
}
