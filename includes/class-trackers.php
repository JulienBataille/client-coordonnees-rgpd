<?php
/**
 * Traceurs du site : liste publiée (inventaire WPConsent, sinon déclaration de l'onglet Cookies & traceurs),
 * détection légère (extensions actives et leurs réglages) et texte public de la section Cookies.
 *
 * Principe (6.0) : la détection ne décide jamais du texte public, elle produit des alertes. Sans WPConsent, la
 * politique ne dit « aucun traceur » que si la situation a été vérifiée (case « Vérification » de l'onglet).
 * Non vérifiée, elle reste générique : ni liste inventée, ni « aucun traceur ».
 * L'analyse du HTML (scanner, conteneurs GTM, contenus) a été retirée en 6.0 : c'est le rôle de l'audit en navigateur.
 */
defined('ABSPATH') || exit;

class CCRGPD_Trackers
{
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

    // ==================== GESTIONNAIRE DE CONSENTEMENT ====================

    /** WPConsent actif (il liste les cookies réellement déposés et bloque les scripts avant consentement) */
    public static function has_cmp()
    {
        return shortcode_exists('wpconsent_cookie_policy');
    }

    // ==================== DÉTECTION LÉGÈRE ====================

    /**
     * Traceurs déduits des extensions actives et de leurs réglages. Aucune analyse de HTML ni de contenu.
     *
     * @return array [clé => ['sources' => [libellé, ...]]]
     */
    public static function detected()
    {
        static $found = null;
        if ($found !== null) {
            return $found;
        }
        $found = [];
        $add = function ($key, $source) use (&$found) {
            if (!isset(self::CATALOG[$key])) return;
            $found[$key]['sources'][] = $source;
            $found[$key]['sources'] = array_values(array_unique($found[$key]['sources']));
        };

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
        // reCAPTCHA activé dans Forminator (clés renseignées)
        if (get_option('forminator_captcha_key', '') || get_option('forminator_v3_captcha_key', '')) {
            $add('recaptcha', 'Clé reCAPTCHA dans Forminator');
        }

        $found = apply_filters('ccrgpd_detected_trackers', $found);
        return $found;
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
     * Services détectés (extensions) absents de la liste publiée
     *
     * @return array ['missing' => [clé => sources]]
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
        return ['missing' => $missing];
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
     * Situation des traceurs vérifiée ?
     * '1' : vérifiée dans le navigateur ; 'migration' : validée automatiquement au passage en 6.0 (situation publiée
     * alors conservée telle quelle), pas encore relue ; '' : non vérifiée.
     */
    public static function verified()
    {
        $v = (string) get_option('ccrgpd_trackers_verified', '');
        return in_array($v, ['1', 'migration'], true) ? $v : '';
    }

    /**
     * Le site dépose-t-il des traceurs (mesure d'audience comprise) ?
     * Pilote la phrase « mesures d'audience » des Données collectées. Non vérifié : on ne l'exclut pas.
     * Filtre ccrgpd_has_trackers conservé.
     */
    public static function has_trackers()
    {
        $has = self::has_cmp() || (bool) self::published() || self::verified() === '';
        return (bool) apply_filters('ccrgpd_has_trackers', $has);
    }

    /**
     * Situation de la section Cookies
     *
     * @return string cmp | none | exempt_only | unmanaged (déclarés sans bannière) | undeclared (non vérifiée, sans bannière)
     */
    public static function situation()
    {
        if (self::has_cmp()) {
            return 'cmp';
        }
        if (self::consent_required()) {
            return 'unmanaged';
        }
        if (self::verified() === '') {
            // Jamais « aucun traceur » sans vérification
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
