<?php
/**
 * Traceurs réellement présents sur le site : détection (extensions, contenus, réglages), déclaration
 * manuelle (onglet Cookies & traceurs) et décision sur le texte public de la section Cookies.
 *
 * Principe : la politique ne dit « aucun traceur » que si rien n'est détecté ni déclaré. Un site qui
 * dépose des traceurs sans gestionnaire de consentement ne reçoit jamais ce texte.
 */
defined('ABSPATH') || exit;

class CCRGPD_Trackers
{
    public const TRANSIENT = 'ccrgpd_trackers_scan';

    /**
     * Services connus.
     * provider : société responsable ; country : EU ou US ; processor : clé du registre des sous-traitants.
     */
    public const CATALOG = [
        'gtm' => ['label' => 'Google Tag Manager', 'provider' => 'Google Ireland Ltd / Google LLC', 'country' => 'US', 'processor' => 'google', 'google' => true,
            'purpose' => 'Chargement des balises de mesure et de publicité', 'purpose_en' => 'Loading of measurement and advertising tags', 'url' => 'https://policies.google.com/privacy'],
        'ga4' => ['label' => 'Google Analytics', 'provider' => 'Google Ireland Ltd / Google LLC', 'country' => 'US', 'processor' => 'google', 'google' => true,
            'purpose' => 'Mesure d\'audience', 'purpose_en' => 'Audience measurement', 'url' => 'https://policies.google.com/privacy'],
        'gads' => ['label' => 'Google Ads', 'provider' => 'Google Ireland Ltd / Google LLC', 'country' => 'US', 'processor' => 'google', 'google' => true,
            'purpose' => 'Mesure des conversions et publicité ciblée', 'purpose_en' => 'Conversion tracking and targeted advertising', 'url' => 'https://policies.google.com/privacy'],
        'meta' => ['label' => 'Pixel Meta (Facebook, Instagram)', 'provider' => 'Meta Platforms Ireland Ltd / Meta Platforms, Inc.', 'country' => 'US', 'processor' => 'meta',
            'purpose' => 'Mesure des conversions et publicité ciblée', 'purpose_en' => 'Conversion tracking and targeted advertising', 'url' => 'https://www.facebook.com/privacy/policy/'],
        'linkedin' => ['label' => 'LinkedIn Insight Tag', 'provider' => 'LinkedIn Ireland Unlimited Company', 'country' => 'US', 'processor' => 'linkedin',
            'purpose' => 'Mesure des conversions et publicité ciblée', 'purpose_en' => 'Conversion tracking and targeted advertising', 'url' => 'https://www.linkedin.com/legal/privacy-policy'],
        'clarity' => ['label' => 'Microsoft Clarity', 'provider' => 'Microsoft Corporation', 'country' => 'US', 'processor' => 'microsoft',
            'purpose' => 'Analyse du comportement des visiteurs', 'purpose_en' => 'Visitor behaviour analysis', 'url' => 'https://privacy.microsoft.com/fr-fr/privacystatement'],
        'hotjar' => ['label' => 'Hotjar', 'provider' => 'Hotjar Ltd (Malte)', 'country' => 'EU', 'processor' => 'hotjar',
            'purpose' => 'Analyse du comportement des visiteurs', 'purpose_en' => 'Visitor behaviour analysis', 'url' => 'https://www.hotjar.com/legal/policies/privacy/'],
        'matomo' => ['label' => 'Matomo', 'provider' => 'Instance Matomo de l\'éditeur', 'country' => 'EU', 'processor' => '',
            'purpose' => 'Mesure d\'audience', 'purpose_en' => 'Audience measurement', 'url' => 'https://matomo.org/privacy-policy/'],
        'youtube' => ['label' => 'YouTube (vidéos intégrées)', 'provider' => 'Google Ireland Ltd / Google LLC', 'country' => 'US', 'processor' => 'google', 'google' => true,
            'purpose' => 'Lecture des vidéos intégrées', 'purpose_en' => 'Playback of embedded videos', 'url' => 'https://policies.google.com/privacy'],
        'vimeo' => ['label' => 'Vimeo (vidéos intégrées)', 'provider' => 'Vimeo.com, Inc.', 'country' => 'US', 'processor' => 'vimeo',
            'purpose' => 'Lecture des vidéos intégrées', 'purpose_en' => 'Playback of embedded videos', 'url' => 'https://vimeo.com/privacy'],
        'gmaps' => ['label' => 'Google Maps (cartes intégrées)', 'provider' => 'Google Ireland Ltd / Google LLC', 'country' => 'US', 'processor' => 'google', 'google' => true,
            'purpose' => 'Affichage de cartes interactives', 'purpose_en' => 'Display of interactive maps', 'url' => 'https://policies.google.com/privacy'],
        'calendly' => ['label' => 'Calendly', 'provider' => 'Calendly LLC', 'country' => 'US', 'processor' => 'calendly',
            'purpose' => 'Prise de rendez-vous en ligne', 'purpose_en' => 'Online appointment booking', 'url' => 'https://calendly.com/privacy'],
        'meta_embed' => ['label' => 'Contenus Facebook et Instagram intégrés', 'provider' => 'Meta Platforms Ireland Ltd / Meta Platforms, Inc.', 'country' => 'US', 'processor' => 'meta',
            'purpose' => 'Affichage de publications de réseaux sociaux', 'purpose_en' => 'Display of social media posts', 'url' => 'https://www.facebook.com/privacy/policy/'],
        'recaptcha' => ['label' => 'Google reCAPTCHA', 'provider' => 'Google Ireland Ltd / Google LLC', 'country' => 'US', 'processor' => 'google', 'google' => true,
            'purpose' => 'Protection des formulaires contre les robots', 'purpose_en' => 'Bot protection of forms', 'url' => 'https://policies.google.com/privacy'],
        'msads' => ['label' => 'Microsoft Advertising (UET)', 'provider' => 'Microsoft Corporation', 'country' => 'US', 'processor' => 'microsoft',
            'purpose' => 'Mesure des conversions et publicité ciblée', 'purpose_en' => 'Conversion tracking and targeted advertising', 'url' => 'https://privacy.microsoft.com/fr-fr/privacystatement'],
        'tiktok' => ['label' => 'Pixel TikTok', 'provider' => 'TikTok Technology Limited', 'country' => 'OTHER', 'processor' => '',
            'purpose' => 'Mesure des conversions et publicité ciblée', 'purpose_en' => 'Conversion tracking and targeted advertising', 'url' => 'https://www.tiktok.com/legal/privacy-policy-eea'],
        'woo_attribution' => ['label' => 'WooCommerce, attribution des commandes', 'provider' => 'Éditeur du site', 'country' => 'EU', 'processor' => '',
            'purpose' => 'Mesure de la provenance des commandes', 'purpose_en' => 'Order source attribution', 'url' => ''],
    ];

    /** Motifs recherchés dans les contenus et réglages (clé de traceur => sous-chaînes, insensibles à la casse) */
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
        // Cartes : intégrations seulement (iframe d'intégration, API JavaScript, bloc carte). Un lien vers Google Maps
        // ou vers la fiche Google (maps.google.com/?cid=, maps.app.goo.gl) ne charge rien chez le visiteur.
        'gmaps' => [self::MAPS_EMBED_RE, 'wp:uagb/google-map', 'wp:spectra/google-map'],
        'calendly' => ['assets.calendly.com', 'calendly-inline-widget'],
        'recaptcha' => ['google.com/recaptcha', 'gstatic.com/recaptcha', 'recaptcha/api.js'],
        'msads' => ['bat.bing.com'],
        'tiktok' => ['analytics.tiktok.com'],
        'meta_embed' => ['facebook.com/plugins/', 'instagram.com/embed','"providernameslug":"instagram"', '"providernameslug":"facebook"'],
    ];

    /**
     * Adresse d'intégration Google Maps : /maps/embed, ancien format ?output=embed (bloc carte Spectra,
     * maps.google.com ou www.google.com), API Maps
     */
    public const MAPS_EMBED_RE = '#google\.[a-z.]+/maps/embed|google\.[a-z.]+/maps\?[^\s"\'<>]*output=embed|maps\.googleapis\.com/maps/api/#';

    /** Fragments utilisés dans la requête SQL de présélection */
    private const SQL_NEEDLES = ['googletagmanager', 'gtag(', 'google-analytics', 'googleadservices', 'googlesyndication', 'facebook.net', 'fbq(',
        'licdn', 'clarity.ms', 'hotjar', 'matomo', 'piwik', '_paq', 'youtube', 'vimeo', 'google.com/maps', 'maps.google', 'googleapis', 'google-map',
        'calendly', 'facebook.com/plugins', 'instagram', 'recaptcha', 'bat.bing', 'tiktok'];

    /** Options scannées (code injecté dans l'en-tête, widgets, réglages du thème) */
    private const SCANNED_OPTIONS = ['astra-settings', 'ihaf_insert_header', 'ihaf_insert_body', 'ihaf_insert_footer',
        'widget_custom_html', 'widget_text', 'widget_block'];

    // ==================== GESTIONNAIRE DE CONSENTEMENT ====================

    /** WPConsent actif (il liste les cookies réellement déposés et bloque les scripts avant consentement) */
    public static function has_cmp()
    {
        return shortcode_exists('wpconsent_cookie_policy');
    }

    // ==================== DÉTECTION ====================

    /**
     * @return array [clé => ['sources' => [libellé, ...]]]
     */
    public static function detected($refresh = false)
    {
        $cached = $refresh ? false : get_transient(self::TRANSIENT);
        if (is_array($cached)) {
            return $cached;
        }
        $found = [];
        $add = function ($key, $source) use (&$found) {
            if (!isset(self::CATALOG[$key])) return;
            $found[$key]['sources'][] = $source;
            $found[$key]['sources'] = array_values(array_unique($found[$key]['sources']));
        };

        // Extensions
        if (defined('GTM4WP_VERSION') || function_exists('gtm4wp_the_gtm_tag')) {
            $add('gtm', 'Extension GTM4WP');
        }
        if (defined('PYS_VERSION') || defined('PYS_FREE_VERSION') || class_exists('PixelYourSite\\PYS')) {
            $add('meta', 'Extension PixelYourSite');
        }
        if (defined('GOOGLESITEKIT_VERSION')) {
            $add('ga4', 'Extension Site Kit by Google');
        }
        if (defined('MONSTERINSIGHTS_VERSION')) {
            $add('ga4', 'Extension MonsterInsights');
        }
        if (defined('EXACTMETRICS_VERSION')) {
            $add('ga4', 'Extension ExactMetrics');
        }
        if (defined('MATOMO_ANALYTICS_FILE') || class_exists('WP_Piwik')) {
            $add('matomo', 'Extension Matomo');
        }
        if (class_exists('FacebookPixelPlugin\\FacebookForWordpress')) {
            $add('meta', 'Extension Meta Pixel for WordPress');
        }
        // Attribution des commandes WooCommerce (cookies sbjs_*), active par défaut depuis WooCommerce 8.5
        if (class_exists('WooCommerce') && get_option('woocommerce_feature_order_attribution_enabled', 'yes') === 'yes') {
            $add('woo_attribution', 'WooCommerce (attribution des commandes)');
        }

        // Contenus publiés
        foreach (self::scan_posts() as $row) {
            foreach (self::match_text((string) $row->post_content) as $key) {
                $add($key, sprintf('%s « %s » (#%d)', self::post_type_label($row->post_type), $row->post_title ?: '(sans titre)', $row->ID));
            }
        }

        // Réglages
        $theme_mods = 'theme_mods_' . get_option('stylesheet');
        foreach (array_merge(self::SCANNED_OPTIONS, [$theme_mods]) as $option) {
            $value = get_option($option);
            if (!$value) continue;
            $text = is_string($value) ? $value : wp_json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            foreach (self::match_text((string) $text) as $key) {
                $add($key, sprintf('Réglage « %s »', $option));
            }
        }

        // Dernier scan (pages servies, conteneurs GTM, scanner WPConsent)
        $scan = CCRGPD_Scanner::results();
        if ($scan) {
            foreach ((array) $scan['services'] as $key => $evidence) {
                foreach (array_slice((array) $evidence, 0, 4) as $e) {
                    $add($key, 'Scan : ' . $e);
                }
            }
        }

        $found = apply_filters('ccrgpd_detected_trackers', $found);
        set_transient(self::TRANSIENT, $found, 12 * HOUR_IN_SECONDS);
        return $found;
    }

    public static function flush_cache()
    {
        delete_transient(self::TRANSIENT);
    }

    /** Clés de traceurs reconnues dans un texte (motif commençant par # : expression régulière) */
    public static function match_text($text)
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

    /**
     * Une adresse citée dans du code (pas chargée par une balise) relève-t-elle d'une intégration ?
     * Un lien vers un profil ou une fiche (youtube.com/@..., google.com/maps/place/..., calendly.com/...) ne l'est pas.
     */
    public static function is_embed_url($key, $url)
    {
        $u = strtolower((string) $url);
        switch ($key) {
            case 'gmaps':
                return (bool) preg_match(self::MAPS_EMBED_RE, $u) || strpos($u, 'maps.gstatic.com') !== false;
            case 'youtube':
                return (bool) preg_match('#/embed|iframe_api|ytimg\.com|youtube-nocookie\.com#', $u);
            case 'calendly':
                return (bool) preg_match('#assets\.calendly\.com|/assets/external/widget#', $u);
            case 'meta_embed':
                return (bool) preg_match('#facebook\.com/plugins/|instagram\.com/embed|/embed\.js|cdninstagram\.com#', $u);
        }
        return true;
    }

    private static function scan_posts()
    {
        global $wpdb;
        $likes = [];
        $args = [];
        foreach (self::SQL_NEEDLES as $needle) {
            $likes[] = 'post_content LIKE %s';
            $args[] = '%' . $wpdb->esc_like($needle) . '%';
        }
        $excluded = "'revision','nav_menu_item','customize_changeset','oembed_cache','user_request','wp_global_styles','forminator_forms','sureforms_form'";
        $sql = "SELECT ID, post_type, post_title, post_content FROM {$wpdb->posts}
                WHERE post_status IN ('publish','private') AND post_type NOT IN ($excluded)
                AND (" . implode(' OR ', $likes) . ') LIMIT 500';
        return (array) $wpdb->get_results($wpdb->prepare($sql, $args));
    }

    private static function post_type_label($type)
    {
        $labels = [
            'page' => 'Page', 'post' => 'Article', 'astra-advanced-hook' => 'Mise en page Astra',
            'wp_block' => 'Composition', 'wp_template' => 'Modèle', 'wp_template_part' => 'Partie de modèle', 'wpcode' => 'Extrait WPCode',
        ];
        if (isset($labels[$type])) return $labels[$type];
        $obj = get_post_type_object($type);
        return $obj ? $obj->labels->singular_name : $type;
    }

    // ==================== SOURCE PUBLIÉE ET ÉCARTS ====================

    /** Services déclarés dans l'onglet Cookies & traceurs (source publiée sans WPConsent) */
    public static function declared()
    {
        $d = get_option('ccrgpd_trackers', []);
        return is_array($d) ? array_values(array_intersect(array_keys(self::CATALOG), $d)) : [];
    }

    /** Source de la liste publiée : wpconsent (inventaire de la bannière) ou declared (onglet Cookies & traceurs) */
    public static function source()
    {
        return self::has_cmp() && CCRGPD_WPConsent::active() ? 'wpconsent' : 'declared';
    }

    /**
     * Services publiés (section Cookies, sous-traitants, Consent Mode). Jamais la détection : elle ne sert qu'au contrôle.
     *
     * @return array [clé => ['label', 'provider', 'purpose', 'url', 'sources' => [], 'exempt' => bool]]
     */
    public static function published()
    {
        $keys = self::source() === 'wpconsent' ? CCRGPD_WPConsent::keys() : self::declared();
        // Matomo : son mode est une déclaration (exempté ou soumis au consentement)
        if (self::matomo_mode() !== '' && !in_array('matomo', $keys, true)) {
            $keys[] = 'matomo';
        }
        $detected = self::detected();
        $out = [];
        foreach ($keys as $key) {
            if (!isset(self::CATALOG[$key])) continue;
            $item = self::CATALOG[$key];
            $item['sources'] = $detected[$key]['sources'] ?? [];
            $item['exempt'] = $key === 'matomo' && self::matomo_mode() === 'exempt';
            $out[$key] = $item;
        }
        return apply_filters('ccrgpd_published_trackers', $out);
    }

    /**
     * Services publiés rattachés à un sous-traitant (clé du registre), chargeur GTM écarté quand d'autres
     * services le suivent : c'est ce que GTM charge qui traite les données
     *
     * @return array [clé => entrée du catalogue]
     */
    public static function published_for_processor($processor)
    {
        $out = [];
        foreach (self::published() as $key => $t) {
            if (($t['processor'] ?? '') === $processor) $out[$key] = $t;
        }
        if (count($out) > 1) unset($out['gtm']);
        return $out;
    }

    /** Finalités des services Google publiés, en minuscule initiale (« mesure d'audience ») */
    public static function google_purposes($en = false)
    {
        $out = [];
        foreach (self::published_for_processor('google') as $t) {
            $p = $en ? ($t['purpose_en'] ?? $t['purpose']) : $t['purpose'];
            $p = $en ? lcfirst($p) : mb_strtolower(mb_substr($p, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($p, 1, null, 'UTF-8');
            if (!in_array($p, $out, true)) $out[] = $p;
        }
        return $out;
    }

    /** Ancien nom (filtres et code tiers) */
    public static function effective()
    {
        return apply_filters('ccrgpd_effective_trackers', self::published());
    }

    /** Traceurs détectés soumis au consentement (GTM est un chargeur : ce sont ses balises qui comptent) */
    public static function detected_consent_keys()
    {
        return array_values(array_filter(array_keys(self::detected()), function ($k) {
            if ($k === 'gtm') return false;
            if ($k === 'matomo' && self::matomo_mode() === 'exempt') return false;
            return true;
        }));
    }

    /**
     * Écarts entre ce qui est détecté et ce qui est publié
     *
     * @return array ['missing' => [clé => sources], 'unseen' => [clé], 'reliable' => bool]
     */
    public static function gaps()
    {
        $published = array_keys(self::published());
        $detected = self::detected();
        $missing = [];
        foreach (self::detected_consent_keys() as $k) {
            if (!in_array($k, $published, true)) {
                $missing[$k] = $detected[$k]['sources'] ?? [];
            }
        }
        // « Publié mais jamais vu » : seulement sur un scan récent, complet, sans page en erreur, conteneurs GTM lus.
        // Sinon un conteneur non lu ferait passer GA4 pour absent, et quelqu'un le retirerait de WPConsent.
        $reliable = self::scan_reliable();
        $unseen = [];
        if ($reliable) {
            foreach ($published as $k) {
                if ($k !== 'gtm' && !isset($detected[$k])) $unseen[] = $k;
            }
        }
        return ['missing' => $missing, 'unseen' => $unseen, 'reliable' => $reliable];
    }

    /** Dernier scan exploitable pour conclure à une absence */
    public static function scan_reliable()
    {
        $scan = CCRGPD_Scanner::results();
        if (!$scan || empty($scan['pages']) || empty($scan['complete']) || time() - (int) $scan['date'] > 35 * DAY_IN_SECONDS) {
            return false;
        }
        foreach ($scan['pages'] as $p) {
            if ($p['error'] !== '') return false;
        }
        $gtm = (array) ($scan['gtm'] ?? []);
        if (count((array) ($scan['gtm_ids'] ?? [])) > count($gtm)) {
            return false;
        }
        foreach ($gtm as $g) {
            if (empty($g['ok'])) return false;
        }
        return true;
    }

    /** Services publiés qui exigent le consentement (tout sauf Matomo exempté) */
    public static function consent_required()
    {
        return array_filter(self::published(), function ($t) { return empty($t['exempt']); });
    }

    public static function matomo_mode()
    {
        return (string) get_option('ccrgpd_matomo_mode', '');
    }

    public static function uses_matomo_exempt()
    {
        return self::matomo_mode() === 'exempt';
    }

    public static function uses_google()
    {
        foreach (self::published() as $t) {
            if (!empty($t['google'])) return true;
        }
        return false;
    }

    /**
     * Le site dépose-t-il des traceurs (mesure d'audience comprise) ?
     * Pilote la phrase « mesures d'audience » des Données collectées. Filtre ccrgpd_has_trackers conservé.
     */
    public static function has_trackers()
    {
        $has = self::has_cmp() || (bool) self::published() || (bool) self::detected_consent_keys();
        return (bool) apply_filters('ccrgpd_has_trackers', $has);
    }

    /**
     * Situation de la section Cookies
     *
     * @return string cmp | none | exempt_only | unmanaged (déclarés sans bannière) | undeclared (détectés, non déclarés, sans bannière)
     */
    public static function situation()
    {
        if (self::has_cmp()) {
            return 'cmp';
        }
        if (self::consent_required()) {
            return 'unmanaged';
        }
        if (self::detected_consent_keys()) {
            // Jamais « aucun traceur » quand la détection en voit
            return 'undeclared';
        }
        return self::uses_matomo_exempt() ? 'exempt_only' : 'none';
    }

    /** Code d'opposition Matomo : shortcode de l'extension Matomo, sinon script optOutJS de l'instance */
    public static function matomo_optout_html()
    {
        if (shortcode_exists('matomo_opt_out')) {
            return do_shortcode('[matomo_opt_out]');
        }
        $url = trim((string) get_option('ccrgpd_matomo_url', ''));
        if ($url === '') {
            return '';
        }
        $src = add_query_arg([
            'module' => 'CoreAdminHome',
            'action' => 'optOutJS',
            'divId' => 'matomo-opt-out',
            'language' => 'auto',
            'showIntro' => '1',
        ], trailingslashit($url) . 'index.php');
        return '<div id="matomo-opt-out"></div><script src="' . esc_url($src) . '"></script>';
    }

    public static function has_matomo_optout()
    {
        return shortcode_exists('matomo_opt_out') || trim((string) get_option('ccrgpd_matomo_url', '')) !== '';
    }
}
