<?php
/**
 * Outils : création des pages légales, export / import des réglages, relance des détections.
 */
defined('ABSPATH') || exit;

class CCRGPD_Tools
{
    public const PAGES = [
        'mentions_legales' => ['title' => 'ml_title', 'slug' => 'mentions-legales'],
        'politique_confidentialite' => ['title' => 'pc_title', 'slug' => 'politique-de-confidentialite'],
        'declaration_accessibilite' => ['title' => 'a11y_title', 'slug' => 'declaration-accessibilite'],
    ];

    /** Options jamais reprises par un import « gabarit » (propres au site) */
    private const TEMPLATE_EXCLUDED_PREFIXES = ['client_', 'ccrgpd_a11y_'];
    private const TEMPLATE_EXCLUDED = ['ccrgpd_trackers', 'ccrgpd_trackers_verified', 'ccrgpd_seopress', 'ccrgpd_host_name', 'ccrgpd_host_address', 'ccrgpd_host_tel', 'ccrgpd_host_url'];
    private const TEMPLATE_KEPT = ['ccrgpd_a11y_referentiel'];

    private static $page_cache = [];

    public static function register()
    {
        add_action('admin_post_ccrgpd_create_pages', [__CLASS__, 'handle_create_pages']);
        add_action('admin_post_ccrgpd_export', [__CLASS__, 'handle_export']);
        add_action('admin_post_ccrgpd_import', [__CLASS__, 'handle_import']);
        add_action('admin_post_ccrgpd_rescan', [__CLASS__, 'handle_rescan']);
    }

    // ==================== PAGES ====================

    /** Page publiée qui porte le shortcode (la première trouvée) */
    public static function find_page($shortcode)
    {
        if (array_key_exists($shortcode, self::$page_cache)) {
            return self::$page_cache[$shortcode];
        }
        global $wpdb;
        $id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID ASC LIMIT 1",
            '%' . $wpdb->esc_like('[' . $shortcode) . '%'
        ));
        return self::$page_cache[$shortcode] = $id ?: 0;
    }

    public static function reset_page_cache()
    {
        self::$page_cache = [];
    }

    /** Page de confidentialité déclarée dans WordPress (Réglages > Confidentialité), si publiée */
    public static function wp_privacy_page()
    {
        $id = (int) get_option('wp_page_for_privacy_policy');
        return ($id && get_post_status($id) === 'publish') ? $id : 0;
    }

    /**
     * @return array [shortcode => ['id' => int, 'title' => string, 'url' => string]]
     */
    public static function pages_status()
    {
        $out = [];
        foreach (array_keys(self::PAGES) as $sc) {
            $id = self::find_page($sc);
            $out[$sc] = ['id' => $id, 'title' => $id ? get_the_title($id) : '', 'url' => $id ? get_permalink($id) : ''];
        }
        return $out;
    }

    /**
     * Crée les pages manquantes et déclare la page de confidentialité dans WordPress.
     *
     * @return string[] Messages
     */
    public static function create_pages()
    {
        $msg = [];
        foreach (self::PAGES as $sc => $def) {
            if ($sc === 'declaration_accessibilite' && !get_option('ccrgpd_a11y_status')) {
                continue;
            }
            $id = self::find_page($sc);
            $content = "<!-- wp:shortcode -->\n[" . $sc . " titre=\"0\"]\n<!-- /wp:shortcode -->";

            if (!$id && $sc === 'politique_confidentialite') {
                // Brouillon « Politique de confidentialité » créé par WordPress à l'installation : on le réutilise
                $wp_id = (int) get_option('wp_page_for_privacy_policy');
                $wp_page = $wp_id ? get_post($wp_id) : null;
                if ($wp_page && $wp_page->post_status === 'draft') {
                    wp_update_post(['ID' => $wp_id, 'post_content' => $content, 'post_status' => 'publish']);
                    $id = $wp_id;
                    $msg[] = sprintf('Page « %s » (brouillon WordPress) complétée et publiée.', $wp_page->post_title);
                } elseif ($wp_page && $wp_page->post_status === 'publish') {
                    $msg[] = sprintf('La page de confidentialité WordPress « %s » existe déjà sans le shortcode : non modifiée, à vérifier.', $wp_page->post_title);
                    continue;
                }
            }

            if (!$id) {
                $id = wp_insert_post([
                    'post_type' => 'page',
                    'post_status' => 'publish',
                    'post_title' => CCRGPD_Shortcodes::t($def['title']),
                    'post_name' => $def['slug'],
                    'post_content' => $content,
                ], true);
                if (is_wp_error($id)) {
                    $msg[] = 'Erreur : ' . $id->get_error_message();
                    continue;
                }
                $msg[] = sprintf('Page « %s » créée.', CCRGPD_Shortcodes::t($def['title']));
            }

            if ($sc === 'politique_confidentialite' && !self::wp_privacy_page()) {
                update_option('wp_page_for_privacy_policy', (int) $id);
                $msg[] = 'Page déclarée comme page de confidentialité de WordPress.';
            }
            if ($sc === 'declaration_accessibilite' && !(int) get_option('ccrgpd_a11y_page')) {
                update_option('ccrgpd_a11y_page', (int) $id);
            }
        }
        self::reset_page_cache();
        return $msg ?: ['Rien à créer : les pages légales existent déjà.'];
    }

    public static function handle_create_pages()
    {
        self::guard('ccrgpd_create_pages');
        $msg = self::create_pages();
        set_transient('ccrgpd_notice_' . get_current_user_id(), $msg, 60);
        self::back('tab-outils');
    }

    // ==================== EXPORT / IMPORT ====================

    public static function export_data()
    {
        $options = [];
        foreach (CCRGPD_Settings::all_options() as $opt) {
            $v = get_option($opt, null);
            if ($v !== null && $v !== false) {
                $options[$opt] = $v;
            }
        }
        return [
            'plugin' => 'client-coordonnees-rgpd',
            'version' => CCRGPD_VERSION,
            'site' => home_url(),
            'date' => gmdate('c'),
            'options' => $options,
        ];
    }

    public static function handle_export()
    {
        self::guard('ccrgpd_export');
        $host = preg_replace('/[^a-z0-9.-]/i', '', (string) wp_parse_url(home_url(), PHP_URL_HOST));
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="coordonnees-rgpd-' . $host . '-' . gmdate('Y-m-d') . '.json"');
        echo wp_json_encode(self::export_data(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * @param array  $data Contenu de l'export
     * @param string $mode all | template
     * @return int|WP_Error Nombre d'options écrites
     */
    public static function import(array $data, $mode = 'all')
    {
        if (($data['plugin'] ?? '') !== 'client-coordonnees-rgpd' || !is_array($data['options'] ?? null)) {
            return new WP_Error('ccrgpd_import', 'Fichier non reconnu : export « Coordonnées & RGPD » attendu.');
        }
        $allowed = CCRGPD_Settings::all_options();
        $count = 0;
        foreach ($data['options'] as $opt => $value) {
            if (!in_array($opt, $allowed, true)) continue;
            if ($mode === 'template' && self::template_excluded($opt)) continue;
            if ($opt === 'rgpd_settings' && $mode === 'template') {
                // Les identifiants de formulaires diffèrent d'un site à l'autre : seuls sous-traitants et traitements manuels
                $current = get_option('rgpd_settings', []);
                $current = is_array($current) ? $current : [];
                foreach (['processors', 'manual'] as $k) {
                    if (isset($value[$k])) $current[$k] = $value[$k];
                }
                $value = $current;
            }
            update_option($opt, $value);
            $count++;
        }
        CCRGPD_Trackers::flush_cache();
        return $count;
    }

    private static function template_excluded($opt)
    {
        if (in_array($opt, self::TEMPLATE_KEPT, true)) return false;
        if (in_array($opt, self::TEMPLATE_EXCLUDED, true)) return true;
        foreach (self::TEMPLATE_EXCLUDED_PREFIXES as $p) {
            if (strpos($opt, $p) === 0) return true;
        }
        return false;
    }

    public static function handle_import()
    {
        self::guard('ccrgpd_import');
        $raw = '';
        if (!empty($_FILES['ccrgpd_file']['tmp_name']) && is_uploaded_file($_FILES['ccrgpd_file']['tmp_name'])) {
            $raw = (string) file_get_contents($_FILES['ccrgpd_file']['tmp_name']);
        } elseif (!empty($_POST['ccrgpd_json'])) {
            $raw = wp_unslash((string) $_POST['ccrgpd_json']);
        }
        $data = json_decode($raw, true);
        $mode = ($_POST['ccrgpd_mode'] ?? 'all') === 'template' ? 'template' : 'all';
        $res = is_array($data) ? self::import($data, $mode) : new WP_Error('ccrgpd_import', 'JSON illisible.');
        $msg = is_wp_error($res) ? ['Erreur : ' . $res->get_error_message()] : [sprintf('%d réglage(s) importé(s) (%s).', $res, $mode === 'template' ? 'gabarit, sans les coordonnées ni les formulaires' : 'import complet')];
        set_transient('ccrgpd_notice_' . get_current_user_id(), $msg, 60);
        self::back('tab-outils');
    }

    public static function handle_rescan()
    {
        self::guard('ccrgpd_rescan');
        CCRGPD_Trackers::flush_cache();
        CCRGPD_Form_Usage::flush_cache();
        set_transient('ccrgpd_notice_' . get_current_user_id(), ['Détections relancées (traceurs, intégration des formulaires).'], 60);
        $tab = sanitize_key($_POST['ccrgpd_tab'] ?? 'tab-conformite');
        self::back($tab);
    }

    private static function guard($action)
    {
        if (!current_user_can('manage_options')) {
            wp_die('Permission refusée');
        }
        check_admin_referer($action);
    }

    private static function back($tab)
    {
        wp_safe_redirect(admin_url('admin.php?page=' . CCRGPD_Constants::MENU_SLUG) . '#' . $tab);
        exit;
    }
}
