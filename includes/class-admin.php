<?php
defined('ABSPATH') || exit;

class CCRGPD_Admin
{
    /** Onglets : id => [libellé, formulaire principal ?] */
    private const TABS = [
        'conformite' => ['✅ Conformité', false],
        'coordonnees' => ['👤 Coordonnées', true],
        'juridique' => ['⚖️ Juridique', true],
        'agence' => ['🏢 Agence & hébergeur', true],
        'cookies' => ['🍪 Cookies & traceurs', true],
        'accessibilite' => ['♿ Accessibilité', true],
        'rgpd' => ['🛡️ RGPD', false],
        'seo' => ['🔎 SEO', false],
        'outils' => ['🧰 Outils', false],
        'shortcodes' => ['🔧 Shortcodes', false],
    ];

    public static function register()
    {
        add_action('admin_menu', [__CLASS__, 'add_menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_action('wp_ajax_ccrgpd_search_siret', [__CLASS__, 'ajax_search_siret']);
        add_action('wp_ajax_ccrgpd_get_current', [__CLASS__, 'ajax_get_current']);
    }

    public static function add_menu()
    {
        $count = (int) get_transient('ccrgpd_error_count');
        $badge = $count ? ' <span class="awaiting-mod count-' . $count . '"><span class="pending-count">' . $count . '</span></span>' : '';
        add_menu_page(
            'Coordonnées & RGPD',
            'Coordonnées & RGPD' . $badge,
            'manage_options',
            CCRGPD_Constants::MENU_SLUG,
            [__CLASS__, 'render_page'],
            'dashicons-id',
            20
        );
    }

    public static function register_settings()
    {
        foreach (array_keys(CCRGPD_Settings::MAIN) as $option) {
            register_setting(CCRGPD_Constants::OPTION_GROUP, $option);
        }
        register_setting(CCRGPD_Constants::OPTION_GROUP_RGPD, 'rgpd_settings');
    }

    // ==================== NETTOYAGE DE L'ONGLET RGPD ====================

    /**
     * rgpd_settings : forms (par formulaire), processors (registre), manual (traitements hors formulaire).
     * Une écriture partielle (MCP) sans « processors » ou « manual » conserve les valeurs existantes.
     */
    public static function sanitize_rgpd($input)
    {
        $input = is_array($input) ? $input : [];
        $current = get_option('rgpd_settings', []);
        $current = is_array($current) ? $current : [];
        $sanitized = ['forms' => []];

        if (!empty($input['forms']) && is_array($input['forms'])) {
            foreach ($input['forms'] as $id => $config) {
                if (!is_array($config) || !preg_match('/^(forminator|sureforms)_\d+$/', (string) $id)) continue;
                $sanitized['forms'][$id] = array_merge([
                    'enabled' => !empty($config['enabled']),
                    'name_override' => sanitize_text_field($config['name_override'] ?? ''),
                    'data_override' => sanitize_textarea_field($config['data_override'] ?? ''),
                    'purpose' => sanitize_text_field($config['purpose'] ?? ''),
                    'legal_basis' => isset(CCRGPD_Constants::LEGAL_BASIS[$config['legal_basis'] ?? '']) ? $config['legal_basis'] : 'consent',
                    'retention' => self::sanitize_retention_key($config['retention'] ?? '3_years', true),
                    'recipients' => sanitize_text_field($config['recipients'] ?? ''),
                    'third_party' => sanitize_text_field($config['third_party'] ?? ''),
                    'notice' => !empty($config['notice']),
                ], self::sanitize_custom_retention($config));
                if (isset($config['processors']) || !empty($config['processors_present'])) {
                    $sanitized['forms'][$id]['processors'] = self::sanitize_processor_keys($config['processors'] ?? []);
                } elseif (isset($current['forms'][$id]['processors'])) {
                    $sanitized['forms'][$id]['processors'] = $current['forms'][$id]['processors'];
                }
            }
        }

        if (array_key_exists('processors', $input)) {
            $sanitized['processors'] = CCRGPD_Processors::sanitize($input['processors']);
        } elseif (isset($current['processors'])) {
            $sanitized['processors'] = $current['processors'];
        }

        if (array_key_exists('manual', $input) || !empty($input['manual_present'])) {
            $sanitized['manual'] = [];
            foreach ((array) ($input['manual'] ?? []) as $m) {
                if (!is_array($m) || trim((string) ($m['name'] ?? '')) === '') continue;
                $sanitized['manual'][] = array_merge([
                    'enabled' => !empty($m['enabled']),
                    'name' => sanitize_text_field($m['name']),
                    'data' => sanitize_textarea_field($m['data'] ?? ''),
                    'purpose' => sanitize_text_field($m['purpose'] ?? ''),
                    'legal_basis' => isset(CCRGPD_Constants::LEGAL_BASIS[$m['legal_basis'] ?? '']) ? $m['legal_basis'] : 'consent',
                    'retention' => self::sanitize_retention_key($m['retention'] ?? '3_years', false),
                    'recipients' => sanitize_text_field($m['recipients'] ?? ''),
                    'third_party' => sanitize_text_field($m['third_party'] ?? ''),
                ], self::sanitize_custom_retention($m));
            }
        } elseif (isset($current['manual'])) {
            $sanitized['manual'] = $current['manual'];
        }

        return $sanitized;
    }

    private static function sanitize_retention_key($key, $allow_forminator)
    {
        $key = (string) $key;
        if ($allow_forminator && $key === 'forminator') return 'forminator';
        return isset(CCRGPD_Constants::RETENTION[$key]) ? $key : '3_years';
    }

    private static function sanitize_custom_retention($c)
    {
        $out = [];
        if (($c['retention'] ?? '') === 'custom' || !empty($c['retention_number'])) {
            $out['retention_number'] = max(0, (int) ($c['retention_number'] ?? 0));
            $out['retention_unit'] = isset(CCRGPD_Constants::RETENTION_UNITS[$c['retention_unit'] ?? '']) ? $c['retention_unit'] : 'months';
        }
        return $out;
    }

    private static function sanitize_processor_keys($keys)
    {
        $out = [];
        foreach ((array) $keys as $k) {
            $k = (string) $k;
            if ($k === 'host' || isset(CCRGPD_Processors::CATALOG[$k]) || preg_match('/^custom_\d+$/', $k)) {
                $out[] = $k;
            }
        }
        return array_values(array_unique($out));
    }

    // ==================== ASSETS ET AJAX ====================

    public static function enqueue_assets($hook)
    {
        if ($hook !== 'toplevel_page_' . CCRGPD_Constants::MENU_SLUG) return;

        // Version + date du fichier : le cache navigateur (W3TC, un an sur les statiques) ne sert jamais un ancien fichier
        $ver = function ($file) {
            $path = CCRGPD_PATH . $file;
            return CCRGPD_VERSION . (is_readable($path) ? '.' . filemtime($path) : '');
        };
        wp_enqueue_style('ccrgpd-admin', CCRGPD_URL . 'assets/css/admin.css', [], $ver('assets/css/admin.css'));
        wp_enqueue_script('ccrgpd-admin', CCRGPD_URL . 'assets/js/admin.js', ['jquery'], $ver('assets/js/admin.js'), true);
        wp_localize_script('ccrgpd-admin', 'ccrgpd', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ccrgpd_nonce'),
            'profiles' => CCRGPD_Constants::PROFILES,
        ]);
    }

    public static function ajax_search_siret()
    {
        check_ajax_referer('ccrgpd_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Permission refusée');

        $result = CCRGPD_API_Entreprises::search(sanitize_text_field($_POST['siret'] ?? ''));
        is_wp_error($result) ? wp_send_json_error($result->get_error_message()) : wp_send_json_success($result);
    }

    public static function ajax_get_current()
    {
        check_ajax_referer('ccrgpd_nonce', 'nonce');
        if (!current_user_can('manage_options')) wp_send_json_error('Permission refusée');

        $out = [];
        foreach (['client_raison_sociale', 'client_address_siege', 'client_siret', 'client_siren', 'client_tva', 'client_rcs', 'client_responsable', 'client_capital', 'client_forme_juridique', 'client_profile'] as $k) {
            $out[$k] = (string) get_option($k, '');
        }
        wp_send_json_success($out);
    }

    // ==================== PAGE ====================

    public static function render_page()
    {
        $checks = CCRGPD_Checks::all(true);
        $counts = CCRGPD_Checks::counts($checks);
        set_transient('ccrgpd_error_count', $counts['error'], DAY_IN_SECONDS);
        $by_tab = [];
        foreach ($checks as $c) {
            if ($c['level'] !== 'info') $by_tab[$c['tab']] = ($by_tab[$c['tab']] ?? 0) + 1;
        }
        ?>
        <div class="wrap ccrgpd-wrap">
            <h1><span class="dashicons dashicons-id"></span> Coordonnées & RGPD <span class="ccrgpd-version">v<?php echo esc_html(CCRGPD_VERSION); ?></span></h1>
            <?php
            settings_errors();
            $notice = get_transient('ccrgpd_notice_' . get_current_user_id());
            if ($notice) {
                delete_transient('ccrgpd_notice_' . get_current_user_id());
                echo '<div class="notice notice-info is-dismissible"><p>' . implode('<br>', array_map('esc_html', (array) $notice)) . '</p></div>';
            }
            ?>
            <?php if (($_GET['ccrgpd_seo'] ?? '') === 'saved') : ?>
                <div class="notice notice-success is-dismissible"><p>✅ Données enregistrées dans SEOPress.</p></div>
            <?php elseif (($_GET['ccrgpd_seo'] ?? '') === 'incompatible') : ?>
                <div class="notice notice-error is-dismissible"><p>SEOPress absent ou trop ancien (<?php echo esc_html(CCRGPD_SEOPress::MIN_VERSION); ?> minimum) : rien n'a été enregistré.</p></div>
            <?php endif; ?>

            <nav class="nav-tab-wrapper">
                <?php foreach (self::TABS as $id => list($label, $main)) :
                    $n = $id === 'conformite' ? $counts['error'] + $counts['warning'] : ($by_tab[$id] ?? 0);
                    ?>
                    <a href="#tab-<?php echo esc_attr($id); ?>" class="nav-tab<?php echo $id === 'conformite' ? ' nav-tab-active' : ''; ?>" data-main="<?php echo $main ? '1' : '0'; ?>"><?php echo esc_html($label); ?><?php if ($n) : ?> <span class="ccrgpd-tab-count<?php echo $id === 'conformite' && $counts['error'] ? ' is-error' : ''; ?>"><?php echo (int) $n; ?></span><?php endif; ?></a>
                <?php endforeach; ?>
            </nav>

            <div id="tab-conformite" class="tab-content active"><?php self::render_compliance_tab($checks, $counts); ?></div>

            <!-- Formulaire principal : Coordonnées, Juridique, Agence & hébergeur, Cookies & traceurs, Accessibilité.
                 options.php met à null toute option du groupe absente du POST : chaque option du groupe a son champ ici. -->
            <form method="post" action="options.php" id="form-main">
                <?php settings_fields(CCRGPD_Constants::OPTION_GROUP); ?>
                <div id="tab-coordonnees" class="tab-content"><?php self::render_contact_tab(); ?></div>
                <div id="tab-juridique" class="tab-content"><?php self::render_legal_tab(); ?></div>
                <div id="tab-agence" class="tab-content"><?php self::render_agency_tab(); ?></div>
                <div id="tab-cookies" class="tab-content"><?php self::render_cookies_tab(); ?></div>
                <div id="tab-accessibilite" class="tab-content"><?php self::render_a11y_tab(); ?></div>
                <p class="submit" id="submit-main">
                    <input type="submit" class="button button-primary" value="💾 Enregistrer">
                </p>
            </form>

            <div id="tab-rgpd" class="tab-content"><?php self::render_rgpd_tab(); ?></div>
            <div id="tab-seo" class="tab-content"><?php self::render_seo_tab(); ?></div>
            <div id="tab-outils" class="tab-content"><?php self::render_tools_tab(); ?></div>
            <div id="tab-shortcodes" class="tab-content"><?php self::render_shortcodes_tab(); ?></div>

            <!-- Formulaire de relance des détections, appelé par les boutons form="ccrgpd-rescan" -->
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="ccrgpd-rescan">
                <input type="hidden" name="action" value="ccrgpd_rescan">
                <input type="hidden" name="ccrgpd_tab" value="tab-conformite">
                <?php wp_nonce_field('ccrgpd_rescan'); ?>
            </form>
            <!-- Contrôle DNS de l'hébergement, appelé par le bouton form="ccrgpd-host-check" -->
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="ccrgpd-host-check">
                <input type="hidden" name="action" value="ccrgpd_host_check">
                <?php wp_nonce_field('ccrgpd_host_check'); ?>
            </form>
            <!-- Ajout d'un service à WPConsent, appelé par les boutons form="ccrgpd-wpconsent-add" name="key" -->
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="ccrgpd-wpconsent-add">
                <input type="hidden" name="action" value="ccrgpd_wpconsent_add">
                <?php wp_nonce_field('ccrgpd_wpconsent_add'); ?>
            </form>
        </div>
        <?php
    }

    // ==================== HELPERS DE CHAMPS ====================

    private static function row($label, $field_html, $desc = '', $attrs = '')
    {
        echo '<tr' . $attrs . '><th>' . $label . '</th><td>' . $field_html . ($desc !== '' ? '<p class="description">' . $desc . '</p>' : '') . '</td></tr>';
    }

    private static function input($name, $args = [])
    {
        $a = wp_parse_args($args, ['type' => 'text', 'value' => null, 'class' => 'regular-text', 'placeholder' => '', 'attrs' => '']);
        $value = $a['value'] ?? get_option($name, '');
        return '<input type="' . esc_attr($a['type']) . '" name="' . esc_attr($name) . '" id="' . esc_attr($name) . '" value="' . esc_attr(is_scalar($value) ? $value : '') . '" class="' . esc_attr($a['class']) . '"'
            . ($a['placeholder'] !== '' ? ' placeholder="' . esc_attr($a['placeholder']) . '"' : '') . ' ' . $a['attrs'] . '>';
    }

    private static function textarea($name, $args = [])
    {
        $a = wp_parse_args($args, ['value' => null, 'rows' => 3, 'placeholder' => '']);
        $value = $a['value'] ?? get_option($name, '');
        return '<textarea name="' . esc_attr($name) . '" id="' . esc_attr($name) . '" rows="' . (int) $a['rows'] . '" class="large-text"'
            . ($a['placeholder'] !== '' ? ' placeholder="' . esc_attr($a['placeholder']) . '"' : '') . '>' . esc_textarea((string) $value) . '</textarea>';
    }

    private static function select($name, $choices, $current, $attrs = '')
    {
        $id = strpos($name, '[') === false && strpos($attrs, 'id=') === false ? ' id="' . esc_attr($name) . '"' : '';
        $out = '<select name="' . esc_attr($name) . '"' . $id . ' ' . $attrs . '>';
        foreach ($choices as $k => $label) {
            $out .= '<option value="' . esc_attr($k) . '"' . selected((string) $current, (string) $k, false) . '>' . esc_html($label) . '</option>';
        }
        return $out . '</select>';
    }

    private static function checkbox($name, $label, $checked, $value = '1')
    {
        return '<label><input type="checkbox" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '"' . checked($checked, true, false) . '> ' . $label . '</label>';
    }

    private static function alert($level, $message)
    {
        return '<div class="ccrgpd-alert ccrgpd-alert--' . esc_attr($level) . '">' . $message . '</div>';
    }

    private static function tab_checks($tab)
    {
        foreach (CCRGPD_Checks::all() as $c) {
            if ($c['tab'] === $tab && $c['level'] !== 'info') {
                echo self::alert($c['level'], esc_html($c['message']));
            }
        }
    }

    // ==================== ONGLET CONFORMITÉ ====================

    private static function render_compliance_tab($checks, $counts)
    {
        $labels = ['error' => 'erreur(s)', 'warning' => 'avertissement(s)', 'info' => 'information(s)'];
        ?>
        <div class="ccrgpd-box">
            <h2>État de conformité</h2>
            <p class="ccrgpd-counts">
                <?php foreach ($labels as $lvl => $l) : ?>
                    <span class="ccrgpd-count ccrgpd-count--<?php echo esc_attr($lvl); ?>"><strong><?php echo (int) $counts[$lvl]; ?></strong> <?php echo esc_html($l); ?></span>
                <?php endforeach; ?>
                <button type="submit" form="ccrgpd-rescan" class="button button-secondary">🔄 Relancer les détections</button>
            </p>
            <p class="description">Détections (traceurs, intégration des formulaires) en cache 12 h, relancées à chaque modification de contenu. Le même état est lisible par MCP (ability <code>ccrgpd/status</code>) et en REST (<code>/wp-json/ccrgpd/v1/status</code>).</p>
            <?php if (!$checks) : ?>
                <div class="ccrgpd-alert ccrgpd-alert--success">Aucun point à signaler.</div>
            <?php endif; ?>
            <?php
            $order = ['error' => 0, 'warning' => 1, 'info' => 2];
            usort($checks, function ($a, $b) use ($order) { return $order[$a['level']] <=> $order[$b['level']]; });
            foreach ($checks as $c) :
                $tab = self::TABS[$c['tab']][0] ?? $c['tab'];
                ?>
                <div class="ccrgpd-alert ccrgpd-alert--<?php echo esc_attr($c['level']); ?>">
                    <?php echo esc_html($c['message']); ?>
                    <a href="#tab-<?php echo esc_attr($c['tab']); ?>" class="ccrgpd-goto"><?php echo esc_html($tab); ?> →</a>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

    // ==================== ONGLET COORDONNÉES ====================

    private static function render_contact_tab()
    {
        $country = CCRGPD_Settings::get('client_country');
        $countries = [];
        foreach (CCRGPD_Constants::COUNTRIES as $code => $data) {
            $countries[$code] = $data['name'] . ' (' . $data['code'] . ')';
        }
        $tel = (string) get_option('client_tel');
        $tel2 = (string) get_option('client_tel2');
        ?>
        <?php self::tab_checks('coordonnees'); ?>
        <div class="ccrgpd-box">
            <h2>Coordonnées de contact</h2>
            <p class="description">Saisies une seule fois, diffusées par shortcodes (pied de page, page contact, pages légales).</p>
            <table class="form-table">
                <?php
                self::row('<label for="client_email">Email *</label>', self::input('client_email', ['type' => 'email']));
                self::row('<label for="client_tel">Téléphone</label>',
                    self::select('client_country', $countries, $country, 'style="width:180px"') . ' ' . self::input('client_tel', ['type' => 'tel']),
                    $tel !== '' ? 'Lien généré : <code>' . esc_html(CCRGPD_Phone::href($tel, $country)) . '</code>' : 'Saisie libre (05 58..., +33 5 58..., 0033...) : le lien tel: est normalisé.');
                self::row('<label for="client_tel2">Second téléphone</label>',
                    self::input('client_tel2', ['type' => 'tel']) . ' ' . self::input('client_tel2_label', ['class' => '', 'placeholder' => 'Libellé : Portable, Atelier...']),
                    'Shortcode <code>[client_tel n="2"]</code>.' . ($tel2 !== '' ? ' Lien généré : <code>' . esc_html(CCRGPD_Phone::href($tel2, $country)) . '</code>' : ''));
                self::row('<label for="client_address">Adresse établissement *</label>',
                    self::textarea('client_address', ['placeholder' => "28 rue Victor Hugo\n40400 Tartas"]),
                    'Rue sur une ligne, puis code postal et ville : format requis pour le Knowledge Graph et le lien d\'itinéraire.');
                ?>
            </table>
        </div>

        <div class="ccrgpd-box">
            <h2>Horaires d'ouverture</h2>
            <p class="description">Shortcode <code>[client_horaires]</code> (formats <code>list</code>, <code>inline</code>, <code>table</code>). Les jours identiques consécutifs sont regroupés. Pour le JSON-LD du thème : <code>ccrgpd_opening_hours_schema()</code>.</p>
            <?php self::render_hours(); ?>
            <table class="form-table">
                <?php self::row('<label for="client_horaires_note">Précision</label>', self::input('client_horaires_note', ['class' => 'large-text', 'placeholder' => 'Ex. : fermeture annuelle du 1er au 15 août']), 'Affichée sous les horaires.'); ?>
            </table>
            <?php if ($lines = CCRGPD_Hours::lines()) : ?>
                <p class="description">Aperçu : <?php echo esc_html(implode(' ; ', array_map(function ($l) { return $l['label'] . ' : ' . $l['text']; }, $lines))); ?></p>
            <?php endif; ?>
        </div>

        <div class="ccrgpd-box">
            <h2>Fiche d'établissement Google</h2>
            <table class="form-table">
                <?php
                self::row('<label for="client_gbp_url">URL de la fiche</label>', self::input('client_gbp_url', ['type' => 'url', 'class' => 'large-text', 'placeholder' => 'https://maps.app.goo.gl/...']),
                    'Shortcode <code>[client_fiche_google]</code>. Ajoutée aux profils liés (sameAs) du Knowledge Graph SEOPress quand la synchronisation est active.');
                self::row('<label for="client_gbp_place_id">Identifiant de lieu (Place ID)</label>', self::input('client_gbp_place_id', ['placeholder' => 'ChIJ...']),
                    'Outil « Place ID Finder » de Google. Active <code>[client_avis_google]</code> (formulaire d\'avis) et précise <code>[client_itineraire]</code>.');
                ?>
            </table>
            <?php if (get_option('client_gbp_place_id') || get_option('client_address')) : ?>
                <p class="description">Liens générés : <?php echo CCRGPD_Shortcodes::avis_google(); ?> <?php echo CCRGPD_Shortcodes::itineraire(); ?> <?php echo CCRGPD_Shortcodes::fiche_google(); ?></p>
            <?php endif; ?>
        </div>
        <?php
    }

    private static function render_hours()
    {
        $hours = CCRGPD_Hours::get();
        $names = ['mon' => 'Lundi', 'tue' => 'Mardi', 'wed' => 'Mercredi', 'thu' => 'Jeudi', 'fri' => 'Vendredi', 'sat' => 'Samedi', 'sun' => 'Dimanche'];
        echo '<table class="ccrgpd-hours widefat striped"><thead><tr><th>Jour</th><th>Fermé</th><th>Matin ou journée</th><th>Après-midi</th></tr></thead><tbody>';
        foreach (CCRGPD_Constants::DAYS as $day) {
            $d = $hours[$day] ?? ['closed' => false, 'slots' => []];
            $s = $d['slots'] ?? [];
            $n = 'client_horaires[' . $day . ']';
            $t = function ($key, $val) use ($n) {
                return '<input type="time" name="' . esc_attr($n . '[' . $key . ']') . '" value="' . esc_attr($val) . '" step="300">';
            };
            echo '<tr class="ccrgpd-hours__day' . (!empty($d['closed']) ? ' is-closed' : '') . '"><th scope="row">' . esc_html($names[$day]) . '</th>';
            echo '<td><input type="checkbox" class="ccrgpd-hours__closed" name="' . esc_attr($n . '[closed]') . '" value="1"' . checked(!empty($d['closed']), true, false) . ' aria-label="' . esc_attr($names[$day] . ' fermé') . '"></td>';
            echo '<td>' . $t('s1o', $s[0][0] ?? '') . ' à ' . $t('s1c', $s[0][1] ?? '') . '</td>';
            echo '<td>' . $t('s2o', $s[1][0] ?? '') . ' à ' . $t('s2c', $s[1][1] ?? '') . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    // ==================== ONGLET JURIDIQUE ====================

    private static function render_legal_tab()
    {
        $profile = (string) get_option('client_profile', '');
        ?>
        <?php self::tab_checks('juridique'); ?>
        <div class="ccrgpd-box">
            <h2>🔍 Recherche automatique par SIRET</h2>
            <p class="description">Remplissez automatiquement les informations légales via l'API Recherche d'Entreprises (data.gouv.fr)</p>
            <div class="siret-search">
                <input type="text" id="siret_search" placeholder="Ex: 123 456 789 00012" maxlength="20">
                <button type="button" id="btn-search-siret" class="button button-secondary">🔍 Rechercher</button>
                <span class="spinner" id="siret-spinner"></span>
            </div>
            <div id="siret-result"></div>
        </div>

        <div class="ccrgpd-box">
            <h2>Profil de la structure</h2>
            <p class="description">Le profil décide des mentions publiées (RNE, capital, DPO...) et des contrôles de l'onglet Conformité.</p>
            <table class="form-table">
                <?php
                self::row('<label for="client_profile">Profil</label>', self::select('client_profile', CCRGPD_Constants::PROFILES, $profile));
                self::row('Clientèle', self::checkbox('client_b2c', 'Vend à des particuliers (consommateurs)', (bool) get_option('client_b2c')),
                    'Coché : le médiateur de la consommation devient obligatoire et apparaît dans les mentions légales.');
                ?>
            </table>
        </div>

        <div class="ccrgpd-box">
            <h2>Informations légales (Éditeur du site)</h2>
            <p class="description">Informations obligatoires pour les mentions légales (LCEN)</p>
            <table class="form-table">
                <?php
                self::row('<label for="client_raison_sociale">Raison sociale *</label>', self::input('client_raison_sociale'));
                self::row('<label for="client_address_siege">Adresse siège social</label>', self::textarea('client_address_siege'), 'Si différente de l\'adresse établissement. Sinon laissez vide.');
                self::row('<label for="client_responsable">Directeur ou directrice de la publication *</label>',
                    self::select('client_responsable_titre', CCRGPD_Constants::RESPONSABLE_TITRES, (string) get_option('client_responsable_titre', '')) . ' '
                    . self::input('client_responsable', ['placeholder' => 'Nom du représentant légal']),
                    'Société : son représentant légal. Association : son président. Collectivité : le maire ou le président. Le libellé choisi est celui publié dans les mentions légales.');
                $formes = '';
                foreach (CCRGPD_Constants::FORMES_JURIDIQUES as $k => $l) {
                    $formes .= '<option value="' . esc_attr($k) . '"' . selected(get_option('client_forme_juridique'), $k, false) . '>' . esc_html($l) . '</option>';
                }
                self::row('<label for="client_forme_juridique">Forme juridique</label>',
                    '<select name="client_forme_juridique" id="client_forme_juridique">' . $formes . '</select><div id="forme_autre_wrap" style="margin-top:10px;display:none;">' . self::input('client_forme_juridique_autre', ['placeholder' => 'Précisez...']) . '</div>');
                self::row('<label for="client_capital">Capital social</label>', self::input('client_capital', ['placeholder' => 'Ex: 10 000 €']), '', ' data-profiles="societe,artisan,liberal,"');
                self::row('<label for="client_siret">SIRET</label>', self::input('client_siret'));
                self::row('<label for="client_siren">SIREN</label>', self::input('client_siren'));
                self::row('<label for="client_rcs">RCS</label>', self::input('client_rcs'),
                    'Société commerciale, commerçant. Pas de RCS pour un artisan en entreprise individuelle (RNE, mention ajoutée d\'office avec le profil Artisan), un libéral, une association ou une collectivité.', ' data-profiles="societe,artisan,liberal,"');
                self::row('<label for="client_tva">N° TVA Intracommunautaire</label>', self::input('client_tva'));
                self::row('<label for="client_rna">N° RNA</label>', self::input('client_rna', ['placeholder' => 'W401234567']), '', ' data-profiles="association,"');
                ?>
            </table>
        </div>

        <div class="ccrgpd-box" data-b2c="1">
            <h2>Médiation de la consommation</h2>
            <p class="description">Obligatoire pour toute vente à des particuliers (Code de la consommation, art. L.612-1 et L.616-1) : nom, adresse et site du médiateur, publiés dans les mentions légales et par <code>[client_mediateur]</code> (CGV). Le médiateur doit figurer sur la <a href="https://www.economie.gouv.fr/mediation-conso/mediateurs-references" target="_blank" rel="noopener">liste des médiateurs référencés</a>. Ne pas ajouter de lien vers la plateforme européenne RLL : fermée le 20 juillet 2025.</p>
            <table class="form-table">
                <?php
                self::row('<label for="client_mediateur_name">Médiateur</label>', self::input('client_mediateur_name', ['class' => 'large-text', 'placeholder' => 'Nom de l\'entité de médiation']));
                self::row('<label for="client_mediateur_address">Adresse postale</label>', self::textarea('client_mediateur_address'));
                self::row('<label for="client_mediateur_url">Site internet</label>', self::input('client_mediateur_url', ['type' => 'url', 'class' => 'large-text']));
                self::row('Précisions',
                    self::checkbox('client_mediateur_delai', 'Délai de 60 jours : le médiateur se saisit si notre réponse à la réclamation écrite ne satisfait pas, ou en l\'absence de réponse sous 60 jours', (bool) get_option('client_mediateur_delai'))
                    . '<br>' . self::checkbox('client_mediateur_sante', 'Exclure les litiges nés d\'une prestation sous prescription médicale (cure thermale, soins)', (bool) get_option('client_mediateur_sante')),
                    'Ajoutées sous le médiateur, dans les mentions légales et dans <code>[client_mediateur]</code>.');
                ?>
            </table>
        </div>

        <div class="ccrgpd-box<?php echo $profile === 'collectivite' ? ' ccrgpd-box--highlight' : ''; ?>">
            <h2>Délégué à la protection des données (DPO)</h2>
            <p class="description">Obligatoire pour une collectivité ou un organisme public (souvent mutualisé). Affiché dans « Exercer vos droits ».</p>
            <table class="form-table">
                <?php
                self::row('<label for="client_dpo_name">Nom ou organisme</label>', self::input('client_dpo_name', ['class' => 'large-text']));
                self::row('<label for="client_dpo_email">E-mail</label>', self::input('client_dpo_email', ['type' => 'email']));
                self::row('<label for="client_dpo_address">Adresse postale</label>', self::textarea('client_dpo_address', ['rows' => 2]));
                ?>
            </table>
        </div>

        <div class="ccrgpd-box" data-profiles="liberal,societe,artisan,">
            <h2>Profession réglementée</h2>
            <p class="description">Architecte, géomètre, expert-comptable, agent immobilier, profession de santé... Vide : section absente des mentions légales.</p>
            <table class="form-table">
                <?php
                self::row('<label for="client_profession_title">Titre professionnel</label>', self::input('client_profession_title', ['placeholder' => 'Ex. : Architecte DPLG']));
                self::row('<label for="client_profession_pays">Pays d\'obtention</label>', self::input('client_profession_pays', ['value' => CCRGPD_Settings::get('client_profession_pays')]));
                self::row('<label for="client_profession_ordre">Ordre ou organisme</label>', self::input('client_profession_ordre', ['class' => 'large-text', 'placeholder' => 'Ex. : Conseil régional de l\'Ordre des architectes de Nouvelle-Aquitaine']));
                self::row('<label for="client_profession_regles">Règles professionnelles</label>', self::input('client_profession_regles', ['class' => 'large-text', 'placeholder' => 'Intitulé ou URL du code de déontologie']));
                ?>
            </table>
        </div>

        <div class="ccrgpd-box">
            <h2>Crédits</h2>
            <table class="form-table">
                <?php self::row('<label for="client_credits">Crédits photos et illustrations</label>', self::textarea('client_credits', ['placeholder' => "Photos : Jean Dupont\nIllustrations : Adobe Stock"]), 'Une ligne par crédit, dans « Propriété intellectuelle ».'); ?>
            </table>
        </div>
        <?php
    }

    // ==================== ONGLET AGENCE & HÉBERGEUR ====================

    private static function render_agency_tab()
    {
        $d = CCRGPD_Constants::DEFAULT_OPTIONS;
        $mode = CCRGPD_Settings::get('ccrgpd_host_mode');
        $countries = ['' => 'Par défaut (' . CCRGPD_Constants::COUNTRIES[$d['matrys_country']]['name'] . ')'];
        foreach (CCRGPD_Constants::COUNTRIES as $code => $data) {
            $countries[$code] = $data['name'];
        }
        $modes = [];
        foreach (CCRGPD_Constants::HOSTS as $k => $h) {
            $modes[$k] = $h['label'];
        }
        $host = CCRGPD_Shortcodes::host();
        ?>
        <?php self::tab_checks('agence'); ?>
        <div class="ccrgpd-box">
            <h2>Agence (réalisation)</h2>
            <p class="description">Champs vides : coordonnées MATRYS du plugin, mises à jour sur tout le parc à chaque version. Ne remplir que pour une exception propre à ce site.</p>
            <table class="form-table">
                <?php
                self::row('<label for="matrys_name">Nom de l\'agence</label>', self::input('matrys_name', ['placeholder' => $d['matrys_name']]));
                self::row('<label for="matrys_url">URL du site</label>', self::input('matrys_url', ['type' => 'url', 'placeholder' => $d['matrys_url']]));
                self::row('<label for="matrys_address">Adresse</label>', self::textarea('matrys_address', ['placeholder' => $d['matrys_address']]));
                self::row('<label for="matrys_tel">Téléphone</label>', self::select('matrys_country', $countries, (string) get_option('matrys_country', ''), 'style="width:180px"') . ' ' . self::input('matrys_tel', ['type' => 'tel', 'placeholder' => $d['matrys_tel']]));
                ?>
            </table>
        </div>

        <div class="ccrgpd-box">
            <h2>Hébergeur du site</h2>
            <p class="description">LCEN : nom, adresse et téléphone de l'hébergeur. Identique à l'agence : un seul bloc « Réalisation et hébergement » ; sinon deux sections.</p>
            <table class="form-table">
                <?php self::row('<label for="ccrgpd_host_mode">Hébergeur</label>', self::select('ccrgpd_host_mode', $modes, $mode)); ?>
                <tbody class="ccrgpd-host-custom"<?php echo $mode === 'custom' ? '' : ' style="display:none"'; ?>>
                <?php
                self::row('<label for="ccrgpd_host_name">Raison sociale</label>', self::input('ccrgpd_host_name'));
                self::row('<label for="ccrgpd_host_address">Adresse</label>', self::textarea('ccrgpd_host_address'));
                self::row('<label for="ccrgpd_host_tel">Téléphone</label>', self::input('ccrgpd_host_tel', ['type' => 'tel']));
                self::row('<label for="ccrgpd_host_url">Site internet</label>', self::input('ccrgpd_host_url', ['type' => 'url']));
                ?>
                </tbody>
            </table>
            <?php if (!empty($host['missing'])) : ?>
                <p class="description"><strong>Publié : « <?php echo esc_html(CCRGPD_Shortcodes::t('ml_host_missing')); ?> »</strong> Le domaine ne pointe plus sur l'infrastructure Matrys-Tech : choisissez l'hébergeur réel ci-dessus.</p>
            <?php elseif ($mode !== 'custom') : ?>
                <p class="description">Publié : <strong><?php echo esc_html($host['name']); ?></strong>, <?php echo esc_html(CCRGPD_Shortcodes::inline_address($host['address'])); ?>, tél. <?php echo esc_html($host['tel']); ?></p>
            <?php endif; ?>
            <p class="description">
                <?php echo esc_html(CCRGPD_Hosting::summary()); ?>
                IP Matrys-Tech attendue : <?php echo esc_html(implode(', ', CCRGPD_Hosting::matrys_ips())); ?>.
                <button type="submit" class="button button-small" form="ccrgpd-host-check">Vérifier maintenant</button>
            </p>
        </div>
        <?php
    }

    // ==================== ONGLET COOKIES & TRACEURS ====================

    private static function render_cookies_tab()
    {
        $situation = CCRGPD_Trackers::situation();
        $detected = CCRGPD_Trackers::detected();
        $declared = CCRGPD_Trackers::declared();
        $source = CCRGPD_Trackers::source();
        $gaps = CCRGPD_Trackers::gaps();
        $label = function ($k) { return CCRGPD_Trackers::CATALOG[$k]['label'] ?? $k; };
        $texts = [
            'cmp' => ['success', 'WPConsent est actif : la politique publie son inventaire (liste des cookies, bouton de retrait du consentement). La détection et le scan ne servent qu\'à repérer les écarts.'],
            'none' => ['info', 'Aucun traceur détecté ni déclaré : la politique indique que le site n\'en dépose aucun. À confirmer dans le navigateur.'],
            'exempt_only' => ['info', 'Seule mesure d\'audience : Matomo exempté. La politique le décrit avec le moyen de s\'y opposer.'],
            'unmanaged' => ['error', 'Des traceurs sont déclarés sans gestionnaire de consentement : la politique les liste, mais le site n\'est pas conforme tant qu\'ils sont chargés sans consentement. Règle MATRYS : un traceur, c\'est WPConsent.'],
            'undeclared' => ['error', 'Des traceurs sont détectés, sans gestionnaire de consentement ni déclaration : la politique ne les liste pas (elle n\'affirme pas non plus qu\'il n\'y en a aucun). Installez WPConsent, ou déclarez-les ci-dessous en attendant.'],
        ];
        ?>
        <?php self::tab_checks('cookies'); ?>
        <?php self::render_scan_box(); ?>
        <div class="ccrgpd-box">
            <h2>Situation</h2>
            <?php echo self::alert($texts[$situation][0], esc_html($texts[$situation][1])); ?>

            <?php if ($source === 'wpconsent') :
                $inventory = CCRGPD_WPConsent::inventory();
                $log = CCRGPD_WPConsent::added_log();
                ?>
                <h3>Liste publiée : inventaire WPConsent</h3>
                <p class="description">
                    Ajout automatique des balises GTM manquantes :
                    <?php if (CCRGPD_WPConsent::auto_update()) : ?>
                        <strong>actif</strong> (réglage « Auto-Update Services » de WPConsent). Après chaque scan, ce que le conteneur GTM déclenche et que WPConsent ne liste pas lui est ajouté, avec ses cookies.
                    <?php else : ?>
                        <strong>inactif</strong> (réglage « Auto-Update Services » de WPConsent désactivé) : les ajouts se font avec les boutons ci-dessous.
                    <?php endif; ?>
                    Rien n'est jamais retiré de WPConsent par ce plugin.
                </p>
                <?php if ($inventory) : ?>
                    <table class="widefat striped ccrgpd-detected">
                        <thead><tr><th>Service</th><th>Catégorie</th><th>Contrôle</th></tr></thead>
                        <tbody>
                        <?php foreach ($inventory as $svc) :
                            $k = $svc['key'];
                            if ($k === '') {
                                $state = 'hors catalogue du plugin';
                            } elseif (isset($detected[$k])) {
                                $state = 'vu : ' . implode(' ; ', array_slice($detected[$k]['sources'], 0, 2));
                            } elseif (in_array($k, $gaps['unseen'], true)) {
                                $state = 'pas vu au dernier scan complet (ne pas retirer sur cette seule base)';
                            } else {
                                $state = $gaps['reliable'] ? 'non vérifiable' : 'pas vu (scan incomplet ou ancien : pas de conclusion)';
                            }
                            ?>
                            <tr>
                                <td><strong><?php echo esc_html($svc['name']); ?></strong><?php if ($k !== '' && isset($log[$k])) : ?> <span class="plugin-badge plugin-auto" title="<?php echo esc_attr(wp_date('d/m/Y H:i', (int) $log[$k]['time'])); ?>">ajouté par le plugin</span><?php endif; ?></td>
                                <td><?php echo esc_html($svc['category_name']); ?></td>
                                <td><?php echo esc_html($state); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else : ?>
                    <?php echo self::alert('warning', 'WPConsent ne liste encore aucun service : lancez son scan (WPConsent &gt; Scanner).'); ?>
                <?php endif; ?>

                <?php if ($gaps['missing']) : ?>
                    <h3>Détecté, absent de WPConsent</h3>
                    <table class="widefat striped ccrgpd-detected">
                        <thead><tr><th>Service</th><th>Preuves</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($gaps['missing'] as $k => $sources) : ?>
                            <tr>
                                <td><strong><?php echo esc_html($label($k)); ?></strong></td>
                                <td><?php echo esc_html(implode(' ; ', self::group_evidence($sources))); ?></td>
                                <td>
                                    <?php if (!empty(CCRGPD_WPConsent::SLUGS[$k])) : ?>
                                        <button type="submit" form="ccrgpd-wpconsent-add" name="key" value="<?php echo esc_attr($k); ?>" class="button button-secondary">Ajouter à WPConsent</button>
                                    <?php else : ?>
                                        <em>à créer à la main dans WPConsent</em>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="description">L'ajout reprend la définition de la bibliothèque WPConsent (catégorie, description, cookies et durées), comme son propre scanner.</p>
                <?php endif; ?>
            <?php endif; ?>

            <h3>Détection (contrôle)</h3>
            <?php if ($detected) : ?>
                <table class="widefat striped ccrgpd-detected">
                    <thead><tr><th>Service détecté</th><th>Où</th></tr></thead>
                    <tbody>
                    <?php foreach ($detected as $key => $d) : ?>
                        <tr><td><strong><?php echo esc_html($label($key)); ?></strong></td><td><?php echo esc_html(implode(' ; ', array_slice($d['sources'], 0, 6))) . (count($d['sources']) > 6 ? ' (+' . (count($d['sources']) - 6) . ')' : ''); ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else : ?>
                <p class="description">Rien détecté dans les extensions, les contenus publiés, les mises en page Astra, les widgets, le code injecté en en-tête et le dernier scan.</p>
            <?php endif; ?>
            <p><button type="submit" form="ccrgpd-rescan" class="button button-secondary">🔄 Relancer la détection</button></p>
        </div>

        <div class="ccrgpd-box">
            <h2>Services déclarés</h2>
            <?php if ($source === 'wpconsent') : ?>
                <p class="description">Sans effet tant que WPConsent est actif : la liste publiée est son inventaire. Cette déclaration est conservée pour un site sans WPConsent.</p>
                <?php foreach ($declared as $key) : ?>
                    <input type="hidden" name="ccrgpd_trackers[]" value="<?php echo esc_attr($key); ?>">
                <?php endforeach; ?>
                <?php if (!$declared) : ?><input type="hidden" name="ccrgpd_trackers" value=""><?php endif; ?>
            <?php else : ?>
                <p class="description">Liste publiée sur un site sans WPConsent. Déclarez ce que la détection ne voit pas, en particulier les balises chargées par le conteneur GTM (GA4, Google Ads, Meta...).</p>
                <div class="ccrgpd-checklist">
                    <?php foreach (CCRGPD_Trackers::CATALOG as $key => $t) :
                        $is_detected = isset($detected[$key]);
                        ?>
                        <label><input type="checkbox" name="ccrgpd_trackers[]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $declared, true)); ?>> <?php echo esc_html($t['label']); ?><?php if ($is_detected) : ?> <span class="plugin-badge plugin-detected">détecté</span><?php endif; ?></label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="ccrgpd-box">
            <h2>Matomo et mode de consentement</h2>
            <table class="form-table">
                <?php
                self::row('<label for="ccrgpd_matomo_mode">Matomo</label>',
                    self::select('ccrgpd_matomo_mode', ['' => '-- Non utilisé ou non précisé --', 'exempt' => 'Exempté de consentement (configuration CNIL)', 'consent' => 'Soumis au consentement'], CCRGPD_Trackers::matomo_mode()),
                    'Exempté : statistiques anonymes, pas de recoupement ni de transmission, traceurs de 13 mois au plus, données conservées 25 mois au plus. La politique décrit alors la mesure et propose l\'opposition.');
                self::row('<label for="ccrgpd_matomo_url">URL de l\'instance Matomo</label>', self::input('ccrgpd_matomo_url', ['type' => 'url', 'class' => 'large-text', 'placeholder' => 'https://matomo.exemple.fr/']),
                    'Sert au module d\'opposition (optOutJS). Inutile si l\'extension Matomo du site fournit [matomo_opt_out].');
                self::row('<label for="ccrgpd_consent_mode">Consent Mode Google</label>',
                    self::select('ccrgpd_consent_mode', ['basic' => 'Basique : rien n\'est envoyé à Google avant consentement', 'advanced' => 'Avancé : signaux sans cookie envoyés même en cas de refus'], CCRGPD_Settings::get('ccrgpd_consent_mode'), 'style="max-width:100%"'),
                    'Doit correspondre au réglage réel du conteneur GTM et de WPConsent : la politique décrit le mode choisi.');
                self::row('Vérification', self::checkbox('ccrgpd_trackers_verified', 'J\'ai vérifié dans le navigateur (cookies, stockage local, appels vers d\'autres domaines) que la situation ci-dessus est exacte', (bool) get_option('ccrgpd_trackers_verified')));
                ?>
            </table>
        </div>
        <?php
    }

    /**
     * Preuves regroupées : « link fonts.googleapis.com (/) », « ... (/contact/) » deviennent
     * « link fonts.googleapis.com : 2 pages (/, /contact/) »
     */
    private static function group_evidence($evidence)
    {
        $groups = [];
        foreach ((array) $evidence as $e) {
            if (preg_match('#^(.*) \(([^()]*)\)$#', $e, $m) && ($m[2] === '' || $m[2][0] === '/')) {
                $groups[$m[1]][] = $m[2];
            } else {
                $groups[$e] = $groups[$e] ?? [];
            }
        }
        $out = [];
        foreach ($groups as $what => $pages) {
            $pages = array_values(array_unique($pages));
            if (!$pages) {
                $out[] = $what;
            } elseif (count($pages) === 1) {
                $out[] = $what . ' (' . $pages[0] . ')';
            } else {
                $out[] = $what . ' : ' . count($pages) . ' pages (' . implode(', ', array_slice($pages, 0, 3)) . (count($pages) > 3 ? '...' : '') . ')';
            }
        }
        return array_slice($out, 0, 6);
    }

    private static function render_scan_box()
    {
        $scan = CCRGPD_Scanner::results();
        $urls = CCRGPD_Scanner::urls();
        $label = function ($k) {
            return CCRGPD_Trackers::CATALOG[$k]['label'] ?? (CCRGPD_Scanner::NOTABLE[$k] ?? $k);
        };
        ?>
        <div class="ccrgpd-box ccrgpd-scan">
            <h2>🔎 Scanner du site</h2>
            <p class="description">Le site charge ses propres pages comme un visiteur anonyme et analyse ce qu'elles chargent ; chaque conteneur Google Tag Manager trouvé est lu balise par balise. Tout reste sur le serveur : aucune page n'est envoyée à un service tiers. Scan automatique chaque semaine. Limite : le JavaScript n'est pas exécuté, un cookie posé par un script ne se voit que dans un vrai navigateur.</p>
            <p>
                <button type="button" class="button button-primary" id="ccrgpd-scan-start" data-count="<?php echo (int) count($urls); ?>">🔎 Scanner le site (<?php echo (int) count($urls); ?> pages)</button>
                <span class="ccrgpd-scan-progress" aria-live="polite"></span>
            </p>
            <ol class="ccrgpd-scan-log"></ol>

            <?php if (!$scan) : ?>
                <?php echo self::alert('warning', 'Aucun scan enregistré.'); ?>
            <?php else :
                $failed = array_filter($scan['pages'], function ($p) { return $p['error'] !== ''; });
                $sources = ['manual' => 'manuel', 'cron' => 'hebdomadaire', 'mcp' => 'MCP'];
                ?>
                <p><strong>Dernier scan :</strong> <?php echo esc_html(wp_date('d/m/Y à H:i', (int) $scan['date'])); ?> (<?php echo esc_html($sources[$scan['source']] ?? $scan['source']); ?>), <?php echo (int) (count($scan['pages']) - count($failed)); ?>/<?php echo (int) count($scan['pages']); ?> pages chargées<?php echo $scan['complete'] ? '' : ', interrompu (temps écoulé)'; ?>.</p>
                <?php if ($failed) : ?>
                    <?php echo self::alert('warning', 'Pages non chargées : ' . esc_html(implode(' ; ', array_map(function ($p) { return CCRGPD_Scanner::path_label($p['url']) . ' (' . $p['error'] . ')'; }, $failed)))); ?>
                <?php endif; ?>

                <?php if ($scan['services']) : ?>
                    <table class="widefat striped ccrgpd-scan-services">
                        <thead><tr><th>Trouvé</th><th>Preuves</th></tr></thead>
                        <tbody>
                        <?php foreach ($scan['services'] as $key => $evidence) : ?>
                            <tr>
                                <td><strong><?php echo esc_html($label($key)); ?></strong><?php echo isset(CCRGPD_Scanner::NOTABLE[$key]) ? '' : ' <span class="plugin-badge plugin-issue">traceur</span>'; ?></td>
                                <td><?php echo esc_html(implode(' ; ', self::group_evidence($evidence))); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else : ?>
                    <?php echo self::alert('success', 'Aucun service connu ni domaine tiers repéré dans les pages scannées.'); ?>
                <?php endif; ?>

                <?php foreach ((array) $scan['gtm'] as $id => $g) : ?>
                    <h3>Conteneur <?php echo esc_html($id); ?><?php echo !empty($g['version']) ? ' <small>(version publiée ' . esc_html($g['version']) . ')</small>' : ''; ?></h3>
                    <?php if (empty($g['ok'])) : ?>
                        <?php echo self::alert('info', 'Non lu : ' . esc_html($g['error'])); ?>
                    <?php else : ?>
                        <p>
                            <?php
                            $types = [];
                            foreach ($g['types'] as $type => $n) {
                                if (in_array($type, ['__evl', '__lcl', '__cl', '__fsl', '__hl', '__sdl', '__tl', '__ytl', '__jel'], true)) continue; // écouteurs de déclencheurs, pas des balises
                                $types[] = (strpos($type, '__cvt_') === 0 ? 'modèle de la galerie (' . substr($type, 6) . ')' : (CCRGPD_Scanner::GTM_TAG_LABELS[$type] ?? $type)) . ($n > 1 ? ' x' . $n : '');
                            }
                            echo '<strong>Balises :</strong> ' . esc_html(implode(', ', $types) ?: 'aucune');
                            if (!empty($g['ids'])) echo '<br><strong>Identifiants :</strong> ' . esc_html(implode(', ', $g['ids']));
                            echo '<br><strong>Consentement :</strong> ' . esc_html(!empty($g['consent_template']) ? 'modèle de consentement présent' . (!empty($g['consent_default_denied']) ? ', refus par défaut' : '') : 'aucun modèle de consentement dans le conteneur');
                            ?>
                        </p>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php if ($unknown = CCRGPD_Scanner::unknown_hosts($scan)) : ?>
                    <p><strong>Domaines tiers non identifiés :</strong> <?php echo esc_html(implode(', ', $unknown)); ?></p>
                <?php endif; ?>
                <?php if (!empty($scan['cookies'])) : ?>
                    <p><strong>Cookies posés par le serveur :</strong> <?php echo esc_html(implode(', ', array_map(function ($c, $where) { return $c . ' (' . $where . ')'; }, array_keys($scan['cookies']), $scan['cookies']))); ?></p>
                <?php endif; ?>
                <?php if (!empty($scan['wpconsent'])) : ?>
                    <p><strong>Dernier scan WPConsent</strong> (<?php echo esc_html($scan['wpconsent']['date']); ?>) : <?php echo esc_html(implode(', ', array_merge(array_values($scan['wpconsent']['keys']), $scan['wpconsent']['others'])) ?: 'aucun service'); ?></p>
                <?php endif; ?>
            <?php endif; ?>

            <details class="ccrgpd-scan-urls">
                <summary>Pages scannées et pages à ajouter</summary>
                <p class="description">Sélection automatique : accueil, pages qui portent un formulaire, pages légales, contenus récents (<?php echo (int) CCRGPD_Scanner::MAX_URLS; ?> pages au plus).</p>
                <ul><?php foreach ($urls as $u) echo '<li><code>' . esc_html(CCRGPD_Scanner::path_label($u)) . '</code></li>'; ?></ul>
                <?php echo self::textarea('ccrgpd_scan_urls', ['rows' => 3, 'placeholder' => "/reservation/
/boutique/"]); ?>
                <p class="description">Une adresse par ligne (chemin ou URL du site), prise en compte au prochain scan après enregistrement.</p>
            </details>
        </div>
        <?php
    }

    // ==================== ONGLET ACCESSIBILITÉ ====================

    private static function render_a11y_tab()
    {
        $page_select = wp_dropdown_pages([
            'name' => 'ccrgpd_a11y_page',
            'id' => 'ccrgpd_a11y_page',
            'selected' => (int) get_option('ccrgpd_a11y_page', 0),
            'show_option_none' => '-- Détection automatique --',
            'option_none_value' => '',
            'echo' => 0,
        ]);
        ?>
        <?php self::tab_checks('accessibilite'); ?>
        <div class="ccrgpd-box">
            <h2>Déclaration d'accessibilité</h2>
            <p class="description">Obligatoire pour les collectivités et organismes publics ; pour la vente en ligne depuis le 28 juin 2025 (sauf micro-entreprises). Shortcodes : <code>[mention_accessibilite]</code> (pied de page, page d'accueil) et <code>[declaration_accessibilite titre="0"]</code>.</p>
            <table class="form-table">
                <?php
                self::row('<label for="ccrgpd_a11y_status">État de conformité</label>', self::select('ccrgpd_a11y_status', CCRGPD_Constants::ACCESSIBILITY_STATUS, (string) get_option('ccrgpd_a11y_status')),
                    'Sans audit, l\'état est « non conforme ».');
                self::row('<label for="ccrgpd_a11y_referentiel">Référentiel</label>', self::input('ccrgpd_a11y_referentiel', ['value' => CCRGPD_Settings::get('ccrgpd_a11y_referentiel')]));
                self::row('<label for="ccrgpd_a11y_audit_date">Date de l\'audit</label>', self::input('ccrgpd_a11y_audit_date', ['type' => 'date', 'class' => '']));
                self::row('<label for="ccrgpd_a11y_auditor">Réalisé par</label>', self::input('ccrgpd_a11y_auditor'));
                self::row('<label for="ccrgpd_a11y_rate">Taux de conformité (%)</label>', self::input('ccrgpd_a11y_rate', ['type' => 'number', 'class' => 'small-text', 'attrs' => 'min="0" max="100" step="0.01"']));
                self::row('<label for="ccrgpd_a11y_issues">Contenus non accessibles</label>', self::textarea('ccrgpd_a11y_issues', ['rows' => 5]), 'Une non-conformité par ligne.');
                self::row('<label for="ccrgpd_a11y_derogations">Dérogations</label>', self::textarea('ccrgpd_a11y_derogations', ['rows' => 2]), 'Charge disproportionnée, contenus non soumis. Une par ligne.');
                self::row('<label for="ccrgpd_a11y_contact_email">E-mail de contact</label>', self::input('ccrgpd_a11y_contact_email', ['type' => 'email', 'placeholder' => (string) get_option('client_email')]), 'Vide : e-mail de contact du site.');
                self::row('<label for="ccrgpd_a11y_scheme_url">Schéma pluriannuel (URL)</label>', self::input('ccrgpd_a11y_scheme_url', ['type' => 'url', 'class' => 'large-text']), 'Collectivités et organismes publics.', ' data-profiles="collectivite,"');
                self::row('<label for="ccrgpd_a11y_page">Page de la déclaration</label>', $page_select, 'Cible du lien de <code>[mention_accessibilite]</code>.');
                ?>
            </table>
            <?php if (get_option('ccrgpd_a11y_status')) : ?>
                <p class="description">Aperçu de la mention : <?php echo CCRGPD_Shortcodes::mention_accessibilite(); ?></p>
            <?php endif; ?>
        </div>
        <?php
    }

    // ==================== ONGLET RGPD ====================

    private static function render_rgpd_tab()
    {
        $rgpd = get_option('rgpd_settings', []);
        $forms = CCRGPD_Shortcodes::get_all_forms();
        $has_forminator = class_exists('Forminator_API');
        $has_sureforms = post_type_exists('sureforms_form');
        $proc = CCRGPD_Processors::settings();
        $detected_proc = CCRGPD_Processors::detected();
        $enabled_proc = CCRGPD_Processors::enabled_keys();
        $auto_proc = CCRGPD_Processors::from_trackers();
        ?>
        <form method="post" action="options.php" id="form-rgpd">
            <?php settings_fields(CCRGPD_Constants::OPTION_GROUP_RGPD); ?>
            <?php self::tab_checks('rgpd'); ?>

            <div class="ccrgpd-box">
                <h2>Sous-traitants du site</h2>
                <p class="description">Publiés dans « Destinataires et sous-traitants », avec les transferts hors Union européenne et leurs garanties. L'hébergeur (<?php echo esc_html(CCRGPD_Processors::host_entry()['name']); ?>) est toujours listé, comme les éditeurs des traceurs publiés (<?php echo CCRGPD_Trackers::source() === 'wpconsent' ? 'inventaire WPConsent' : 'onglet Cookies &amp; traceurs'; ?>).</p>
                <input type="hidden" name="rgpd_settings[processors][configured]" value="1">
                <div class="ccrgpd-checklist">
                    <?php foreach (CCRGPD_Processors::CATALOG as $key => $p) : ?>
                        <?php if (isset($auto_proc[$key])) : ?>
                            <label title="<?php echo esc_attr($p['role']); ?>"><input type="checkbox" checked disabled> <?php echo esc_html($p['name']); ?> <small>(<?php echo esc_html($p['role']); ?>)</small> <span class="plugin-badge plugin-auto" title="Listé d'office : découle des traceurs publiés">auto : <?php echo esc_html(implode(', ', $auto_proc[$key])); ?></span></label>
                        <?php else : ?>
                        <label title="<?php echo esc_attr($p['role']); ?>"><input type="checkbox" name="rgpd_settings[processors][enabled][]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $enabled_proc, true)); ?>> <?php echo esc_html($p['name']); ?> <small>(<?php echo esc_html($p['role']); ?>)</small><?php if (isset($detected_proc[$key])) : ?> <span class="plugin-badge plugin-detected" title="<?php echo esc_attr($detected_proc[$key]); ?>">détecté</span><?php endif; ?></label>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <?php if (!$proc['configured']) : ?>
                    <p class="description">Jamais enregistré : les sous-traitants détectés sont cochés par défaut.</p>
                <?php endif; ?>
                <h3>Autres sous-traitants</h3>
                <table class="widefat ccrgpd-repeater" data-repeater="custom-processor">
                    <thead><tr><th>Nom</th><th>Rôle</th><th>Pays</th><th>Garantie de transfert</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ((array) $proc['custom'] as $i => $c) {
                        echo self::custom_processor_row($i, $c);
                    } ?>
                    </tbody>
                </table>
                <template id="tpl-custom-processor"><?php echo self::custom_processor_row('__i__', []); ?></template>
                <p><button type="button" class="button ccrgpd-add-row" data-target="custom-processor">+ Ajouter un sous-traitant</button></p>
            </div>

            <div class="ccrgpd-box">
                <h2>Formulaires</h2>
                <p class="description">Activez et configurez chaque formulaire pour la politique de confidentialité.</p>

                <?php if (!$has_forminator && !$has_sureforms) : ?>
                    <div class="notice notice-info inline">
                        <p>ℹ️ Aucun plugin de formulaire compatible détecté.</p>
                        <p>
                            <a href="<?php echo esc_url(admin_url('plugin-install.php?s=forminator&tab=search&type=term')); ?>">Installer Forminator</a> ou
                            <a href="<?php echo esc_url(admin_url('plugin-install.php?s=sureforms&tab=search&type=term')); ?>">Installer SureForms</a>
                        </p>
                    </div>
                <?php elseif (empty($forms)) : ?>
                    <div class="notice notice-warning inline"><p>⚠️ Aucun formulaire détecté.</p></div>
                <?php else : ?>
                    <?php foreach ($forms as $id => $form) {
                        self::render_form_config($id, $form, $rgpd['forms'][$id] ?? [], $enabled_proc);
                    } ?>
                <?php endif; ?>
            </div>

            <div class="ccrgpd-box">
                <h2>Traitements hors formulaire</h2>
                <p class="description">Newsletter inscrite par un formulaire Brevo, réservation ou prise de rendez-vous sur un outil externe, messagerie de la fiche Google... Publiés dans le tableau des traitements, après les formulaires.</p>
                <input type="hidden" name="rgpd_settings[manual_present]" value="1">
                <div class="ccrgpd-manual-list" data-repeater="manual">
                    <?php foreach ((array) ($rgpd['manual'] ?? []) as $i => $m) {
                        echo self::manual_row($i, $m);
                    } ?>
                </div>
                <template id="tpl-manual"><?php echo self::manual_row('__i__', ['enabled' => true]); ?></template>
                <p>
                    <button type="button" class="button ccrgpd-add-row" data-target="manual">+ Traitement vide</button>
                    <button type="button" class="button ccrgpd-add-row" data-target="manual" data-preset="newsletter">+ Newsletter Brevo</button>
                    <button type="button" class="button ccrgpd-add-row" data-target="manual" data-preset="booking">+ Réservation en ligne</button>
                    <button type="button" class="button ccrgpd-add-row" data-target="manual" data-preset="appointment">+ Prise de rendez-vous</button>
                    <button type="button" class="button ccrgpd-add-row" data-target="manual" data-preset="gbp_chat">+ Messagerie Google</button>
                </p>
            </div>

            <?php submit_button('💾 Enregistrer la configuration RGPD'); ?>
        </form>
        <?php
    }

    private static function render_form_config($id, $form, $config, $enabled_proc)
    {
        // Jamais configuré : coché par défaut
        $enabled = empty($config) ? true : !empty($config['enabled']);
        $plugin_badge = isset($form['plugin']) ? '<span class="plugin-badge plugin-' . esc_attr(strtolower($form['plugin'])) . '">' . esc_html($form['plugin']) . '</span>' : '';
        $suggestions = CCRGPD_Form_Analyzer::getSuggestions($form['name']);
        $retention = CCRGPD_Retention::resolve($form, $config);
        $usage = CCRGPD_Form_Usage::where($id);
        $basis = $config['legal_basis'] ?? $suggestions['legal_basis'];
        $n = 'rgpd_settings[forms][' . $id . ']';
        $alerts = $retention['alerts'];
        if ($basis === 'consent' && empty($form['has_consent'])) {
            $alerts[] = ['level' => 'warning', 'message' => 'Base légale « consentement » sans case de consentement dans le formulaire : ajoutez-en une ou choisissez une autre base.'];
        }
        $has_issue = (bool) array_filter($alerts, function ($a) { return $a['level'] !== 'info'; });
        ?>
        <div class="rgpd-form <?php echo $enabled ? 'enabled' : ''; ?><?php echo $has_issue ? ' has-issue' : ''; ?>">
            <div class="rgpd-form-header">
                <label class="toggle">
                    <input type="checkbox" name="<?php echo esc_attr($n); ?>[enabled]" value="1" <?php checked($enabled); ?>>
                    <span class="slider"></span>
                </label>
                <div class="rgpd-form-title">
                    <strong><?php echo esc_html($form['name']); ?></strong> <?php echo $plugin_badge; ?>
                    <?php if (!empty($form['turnstile'])) : ?><span class="plugin-badge plugin-turnstile" title="Paragraphe Cloudflare Turnstile ajouté à la politique">Turnstile</span><?php endif; ?>
                    <?php if (!empty($form['has_consent'])) : ?><span class="plugin-badge plugin-consent">case de consentement</span><?php endif; ?>
                    <?php if ($has_issue) : ?><span class="plugin-badge plugin-issue">à corriger</span><?php endif; ?>
                    <span class="meta"><?php echo count($form['fields']); ?> champs · <?php echo $usage ? 'intégré sur ' . esc_html(implode(', ', array_unique(array_map(function ($w) { return $w['title']; }, $usage)))) : '<em>intégré nulle part</em>'; ?></span>
                </div>
                <span class="dashicons dashicons-arrow-down-alt2"></span>
            </div>
            <div class="rgpd-form-body">
                <?php
                if (!empty($form['analysis']['categories'])) {
                    $parts = [];
                    foreach ($form['analysis']['categories'] as $catData) {
                        $parts[] = '<span class="category-tag" title="' . esc_attr(implode(', ', array_map('strtolower', $catData['fields']))) . '">' . $catData['info']['icon'] . ' ' . esc_html($catData['info']['label']) . '</span>';
                    }
                    echo '<div class="detected categories-detected"><strong>📊 Données collectées :</strong> ' . implode(' ', $parts) . '</div>';
                }
                if (!empty($form['analysis']['unrecognized']) && trim((string) ($config['data_override'] ?? '')) === '') {
                    $unrecognized = array_map(function ($f) { return $f['label'] ?: $f['type']; }, $form['analysis']['unrecognized']);
                    echo '<div class="notice notice-info inline" style="margin:10px 0;padding:8px 12px">ℹ️ <strong>Champs sans catégorie :</strong> ' . esc_html(implode(', ', $unrecognized)) . '<br><small>Publiés sous « Informations sur votre demande ». À relire : si l\'un d\'eux relève d\'une autre catégorie ou d\'une donnée sensible (santé, situation familiale...), saisissez le texte dans « Données collectées ».</small></div>';
                }
                foreach ($alerts as $a) {
                    echo self::alert($a['level'], esc_html($a['message']));
                }
                $auto = !empty($form['analysis']['categories'])
                    ? trim(wp_strip_all_tags(str_replace('<br>', "\n", CCRGPD_Form_Analyzer::generateLegalText($form['analysis']))))
                    : '';
                $selected_proc = CCRGPD_Processors::for_form($form, $config);
                ?>
                <input type="hidden" name="<?php echo esc_attr($n); ?>[processors_present]" value="1">
                <table class="rgpd-config">
                    <tr>
                        <th>Nom affiché</th>
                        <td><input type="text" name="<?php echo esc_attr($n); ?>[name_override]" value="<?php echo esc_attr($config['name_override'] ?? ''); ?>" placeholder="<?php echo esc_attr($form['name']); ?>"></td>
                    </tr>
                    <tr>
                        <th>Données collectées</th>
                        <td>
                            <textarea name="<?php echo esc_attr($n); ?>[data_override]" rows="3" placeholder="<?php echo esc_attr($auto); ?>"><?php echo esc_textarea($config['data_override'] ?? ''); ?></textarea>
                            <p class="description">Vide : texte détecté automatiquement (affiché en grisé). À remplir quand la détection se trompe ou oublie un champ.</p>
                        </td>
                    </tr>
                    <tr>
                        <th>Finalité</th>
                        <td><input type="text" name="<?php echo esc_attr($n); ?>[purpose]" value="<?php echo esc_attr($config['purpose'] ?? $suggestions['purpose']); ?>" placeholder="Ex: Répondre à vos demandes de contact"></td>
                    </tr>
                    <tr>
                        <th>Base légale</th>
                        <td><?php echo self::select($n . '[legal_basis]', CCRGPD_Constants::LEGAL_BASIS, $basis); ?></td>
                    </tr>
                    <tr>
                        <th>Conservation</th>
                        <td class="ccrgpd-retention">
                            <?php
                            $choices = [];
                            if (!empty($form['privacy'])) {
                                $choices['forminator'] = 'Selon Forminator' . ($form['privacy']['stored'] && !$form['privacy']['retention']['forever'] ? ' (' . CCRGPD_Forminator_Privacy::label($form['privacy']['retention']) . ')' : '');
                            }
                            $choices += CCRGPD_Constants::RETENTION;
                            echo self::select($n . '[retention]', $choices, $retention['key'], 'class="ccrgpd-retention-key"');
                            echo self::custom_retention_fields($n, $config);
                            if (!empty($form['privacy'])) {
                                $fp = $form['privacy'];
                                $state = !$fp['stored']
                                    ? 'soumissions non stockées'
                                    : CCRGPD_Forminator_Privacy::label($fp['retention']) . ($fp['source'] === 'form' ? ' (réglage propre au formulaire)' : ' (réglage global)')
                                      . ', IP : ' . CCRGPD_Forminator_Privacy::label($fp['ip']);
                                echo '<p class="description">Forminator : ' . esc_html($state) . '. Politique : <strong>' . esc_html($retention['label']) . '</strong></p>';
                            }
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th>Destinataires</th>
                        <td><input type="text" name="<?php echo esc_attr($n); ?>[recipients]" value="<?php echo esc_attr($config['recipients'] ?? ''); ?>" placeholder="Ex. : notre service commercial (suit « destinées à »)"></td>
                    </tr>
                    <tr>
                        <th>Sous-traitants</th>
                        <td>
                            <div class="ccrgpd-checklist ccrgpd-checklist--inline">
                                <?php foreach (array_merge(['host'], $enabled_proc) as $pk) :
                                    $e = CCRGPD_Processors::entry($pk);
                                    if (!$e) continue;
                                    ?>
                                    <label><input type="checkbox" name="<?php echo esc_attr($n); ?>[processors][]" value="<?php echo esc_attr($pk); ?>" <?php checked(in_array($pk, $selected_proc, true)); ?>> <?php echo esc_html($e['name']); ?></label>
                                <?php endforeach; ?>
                            </div>
                            <input type="text" name="<?php echo esc_attr($n); ?>[third_party]" value="<?php echo esc_attr($config['third_party'] ?? ''); ?>" placeholder="Autres, en texte libre">
                        </td>
                    </tr>
                    <tr>
                        <th>Mention sous le formulaire</th>
                        <td>
                            <?php echo self::checkbox($n . '[notice]', 'Ajouter automatiquement la mention d\'information sous ce formulaire', !empty($config['notice'])); ?>
                            <p class="description">Ou à la main : <code class="ccrgpd-copy" title="Cliquer pour copier">[rgpd_form id="<?php echo esc_html($id); ?>"]</code>. À ne pas cumuler avec un texte RGPD déjà saisi dans le formulaire.</p>
                            <?php $preview = CCRGPD_Form_Notice::render($id); if ($preview) : ?>
                                <div class="ccrgpd-notice-preview"><?php echo wp_kses_post($preview); ?></div>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
            </div>
        </div>
        <?php
    }

    private static function custom_retention_fields($n, $config)
    {
        $show = ($config['retention'] ?? '') === 'custom';
        return '<span class="ccrgpd-retention-custom"' . ($show ? '' : ' style="display:none"') . '> '
            . '<input type="number" min="1" class="small-text" name="' . esc_attr($n . '[retention_number]') . '" value="' . esc_attr($config['retention_number'] ?? '') . '"> '
            . self::select($n . '[retention_unit]', CCRGPD_Constants::RETENTION_UNITS, $config['retention_unit'] ?? 'months')
            . '</span>';
    }

    private static function custom_processor_row($i, $c)
    {
        $n = 'rgpd_settings[processors][custom][' . $i . ']';
        $countries = ['EU' => 'Union européenne', 'US' => 'États-Unis', 'GB' => 'Royaume-Uni', 'CH' => 'Suisse', 'OTHER' => 'Autre'];
        return '<tr>'
            . '<td><input type="text" name="' . esc_attr($n . '[name]') . '" value="' . esc_attr($c['name'] ?? '') . '" placeholder="Ex. : Zenchef SAS"></td>'
            . '<td><input type="text" name="' . esc_attr($n . '[role]') . '" value="' . esc_attr($c['role'] ?? '') . '" placeholder="Ex. : Réservation de tables"></td>'
            . '<td>' . self::select($n . '[country]', $countries, $c['country'] ?? 'EU') . '</td>'
            . '<td><input type="text" name="' . esc_attr($n . '[guarantee]') . '" value="' . esc_attr($c['guarantee'] ?? '') . '" placeholder="Hors UE : DPF, clauses contractuelles types..."></td>'
            . '<td><button type="button" class="button-link ccrgpd-remove-row" aria-label="Supprimer">✕</button></td>'
            . '</tr>';
    }

    private static function manual_row($i, $m)
    {
        $n = 'rgpd_settings[manual][' . $i . ']';
        $retention = $m['retention'] ?? '3_years';
        ob_start();
        ?>
        <div class="rgpd-form rgpd-manual enabled open">
            <div class="rgpd-form-header">
                <label class="toggle">
                    <input type="checkbox" name="<?php echo esc_attr($n); ?>[enabled]" value="1" <?php checked(!empty($m['enabled'])); ?>>
                    <span class="slider"></span>
                </label>
                <div class="rgpd-form-title"><input type="text" class="regular-text" name="<?php echo esc_attr($n); ?>[name]" value="<?php echo esc_attr($m['name'] ?? ''); ?>" placeholder="Nom du traitement (ex. : Newsletter)" data-field="name"></div>
                <button type="button" class="button-link ccrgpd-remove-row" aria-label="Supprimer ce traitement">Supprimer</button>
            </div>
            <div class="rgpd-form-body">
                <table class="rgpd-config">
                    <tr><th>Données collectées</th><td><textarea rows="2" name="<?php echo esc_attr($n); ?>[data]" data-field="data"><?php echo esc_textarea($m['data'] ?? ''); ?></textarea></td></tr>
                    <tr><th>Finalité</th><td><input type="text" name="<?php echo esc_attr($n); ?>[purpose]" value="<?php echo esc_attr($m['purpose'] ?? ''); ?>" data-field="purpose"></td></tr>
                    <tr><th>Base légale</th><td><?php echo self::select($n . '[legal_basis]', CCRGPD_Constants::LEGAL_BASIS, $m['legal_basis'] ?? 'consent', 'data-field="legal_basis"'); ?></td></tr>
                    <tr><th>Conservation</th><td class="ccrgpd-retention"><?php echo self::select($n . '[retention]', CCRGPD_Constants::RETENTION, $retention, 'class="ccrgpd-retention-key" data-field="retention"'); ?><?php echo self::custom_retention_fields($n, $m); ?></td></tr>
                    <tr><th>Destinataires</th><td><input type="text" name="<?php echo esc_attr($n); ?>[recipients]" value="<?php echo esc_attr($m['recipients'] ?? ''); ?>" data-field="recipients"></td></tr>
                    <tr><th>Sous-traitants</th><td><input type="text" name="<?php echo esc_attr($n); ?>[third_party]" value="<?php echo esc_attr($m['third_party'] ?? ''); ?>" data-field="third_party"></td></tr>
                </table>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    // ==================== ONGLET SEO ====================

    private static function render_seo_tab()
    {
        if (!CCRGPD_SEOPress::is_active()) {
            echo '<div class="ccrgpd-box"><h2>Données structurées (SEOPress)</h2><div class="notice notice-info inline"><p>SEOPress n\'est pas actif sur ce site.</p></div></div>';
            return;
        }
        if (!CCRGPD_SEOPress::is_compatible()) {
            echo '<div class="ccrgpd-box"><h2>Données structurées (SEOPress)</h2><div class="notice notice-warning inline"><p>SEOPress ' . esc_html(SEOPRESS_VERSION) . ' détecté : version ' . esc_html(CCRGPD_SEOPress::MIN_VERSION) . ' minimum requise (champs d\'adresse du Knowledge Graph).</p></div></div>';
            return;
        }

        $opts = CCRGPD_SEOPress::current();
        $sync = CCRGPD_SEOPress::is_sync_enabled();
        $ours = CCRGPD_SEOPress::identity_values();
        $settings = CCRGPD_SEOPress::settings();
        $icon = CCRGPD_SEOPress::square_icon();
        $theme_logo = CCRGPD_SEOPress::theme_logo();
        $val = function ($key) use ($opts) { return (string) ($opts[$key] ?? ''); };
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="form-seo">
            <input type="hidden" name="action" value="ccrgpd_save_seopress">
            <?php wp_nonce_field('ccrgpd_save_seopress'); ?>

            <div class="ccrgpd-box">
                <h2>Données structurées (SEOPress <?php echo esc_html(SEOPRESS_VERSION); ?>)</h2>
                <p class="description">SEOPress imprime le Knowledge Graph (JSON-LD de l'organisation) sur la page d'accueil. Les valeurs ci-dessous sont celles de SEOPress ; l'enregistrement les écrit dans SEOPress, sans toucher à ses autres réglages.</p>
                <?php foreach (CCRGPD_SEOPress::checks() as $c) : ?>
                    <div class="ccrgpd-alert ccrgpd-alert--<?php echo esc_attr($c['level']); ?>"><?php echo esc_html($c['message']); ?></div>
                <?php endforeach; ?>
                <p>
                    <label><input type="checkbox" name="ccrgpd_sync" value="1" id="ccrgpd_sync" <?php checked($sync); ?>> <strong>Synchroniser automatiquement les champs d'identité</strong> depuis les onglets Coordonnées et Juridique</label>
                    <?php if ($settings['last_sync']) : ?><br><small>Dernière écriture dans SEOPress : <?php echo esc_html(wp_date('d/m/Y H:i', (int) $settings['last_sync'])); ?></small><?php endif; ?>
                </p>
            </div>

            <div class="ccrgpd-box">
                <h2>Identité</h2>
                <p class="description"><?php echo $sync ? 'Synchronisée : ces champs se modifient dans les onglets Coordonnées et Juridique, et sont réécrits dans SEOPress à chaque enregistrement.' : 'Synchronisation désactivée : saisie libre, écrite telle quelle dans SEOPress.'; ?></p>
                <table class="form-table ccrgpd-seo-identity">
                    <?php foreach (CCRGPD_SEOPress::IDENTITY_FIELDS as $key => $label) :
                        $theirs = $val($key);
                        $mine = $ours[$key] ?? null;
                        ?>
                        <tr>
                            <th><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
                            <td>
                                <input type="text" class="regular-text" id="<?php echo esc_attr($key); ?>" name="seo[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($sync && $mine !== null ? $mine : $theirs); ?>" <?php disabled($sync); ?>>
                                <?php if ($mine === null) : ?>
                                    <span class="status-replace">non synchronisé (adresse non reconnue)</span>
                                <?php elseif ($theirs === $mine) : ?>
                                    <span class="status-existing">✓ identique dans SEOPress</span>
                                <?php else : ?>
                                    <span class="status-replace">⚠️ SEOPress : <?php echo esc_html($theirs !== '' ? $theirs : '(vide)'); ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>

            <div class="ccrgpd-box">
                <h2>Description de l'entité</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="seopress_social_knowledge_type">Type d'entité</label></th>
                        <td>
                            <?php echo self::select('seo[seopress_social_knowledge_type]', CCRGPD_SEOPress::TYPES, $val('seopress_social_knowledge_type') ?: 'none', 'id="seopress_social_knowledge_type"'); ?>
                            <p class="description">Association : NGO. Artisan, commerce, restaurant : LocalBusiness (adresse complète obligatoire).</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="seopress_social_knowledge_name">Nom affiché</label></th>
                        <td>
                            <input type="text" class="regular-text" name="seo[seopress_social_knowledge_name]" id="seopress_social_knowledge_name" value="<?php echo esc_attr($val('seopress_social_knowledge_name')); ?>" placeholder="<?php echo esc_attr(get_bloginfo('name')); ?>">
                            <p class="description">Vide : SEOPress reprend le nom du site (« <?php echo esc_html(get_bloginfo('name')); ?> »), y compris s'il change.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="seopress_social_knowledge_desc">Description</label></th>
                        <td>
                            <textarea class="large-text" rows="3" name="seo[seopress_social_knowledge_desc]" id="seopress_social_knowledge_desc"><?php echo esc_textarea($val('seopress_social_knowledge_desc')); ?></textarea>
                            <p class="description">Une à deux phrases sur l'activité. Vide : SEOPress affiche le nom du site à la place.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="seopress_social_knowledge_img">Logo (URL)</label></th>
                        <td>
                            <input type="url" class="large-text" name="seo[seopress_social_knowledge_img]" id="seopress_social_knowledge_img" value="<?php echo esc_attr($val('seopress_social_knowledge_img')); ?>">
                            <p>
                                <?php if ($icon) : ?>
                                    <button type="button" class="button button-secondary ccrgpd-use-logo" data-url="<?php echo esc_attr($icon['url']); ?>">Icône carrée du site (<?php echo (int) $icon['w']; ?> x <?php echo (int) $icon['h']; ?>)</button>
                                <?php endif; ?>
                                <?php if ($theme_logo) : ?>
                                    <button type="button" class="button button-secondary ccrgpd-use-logo" data-url="<?php echo esc_attr($theme_logo['url']); ?>">Logo du thème<?php echo $theme_logo['w'] ? ' (' . (int) $theme_logo['w'] . ' x ' . (int) $theme_logo['h'] . ')' : ''; ?></button>
                                <?php endif; ?>
                            </p>
                            <p class="description">Google demande au moins <?php echo (int) CCRGPD_SEOPress::LOGO_MIN; ?> x <?php echo (int) CCRGPD_SEOPress::LOGO_MIN; ?> px : un logo carré passe mieux qu'un logo en bandeau.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="seopress_social_knowledge_region">Région</label></th>
                        <td><input type="text" class="regular-text" name="seo[seopress_social_knowledge_region]" id="seopress_social_knowledge_region" value="<?php echo esc_attr($val('seopress_social_knowledge_region')); ?>" placeholder="Nouvelle-Aquitaine"></td>
                    </tr>
                    <tr>
                        <th><label for="seopress_social_knowledge_founding_date">Date de création</label></th>
                        <td><input type="text" class="regular-text" name="seo[seopress_social_knowledge_founding_date]" id="seopress_social_knowledge_founding_date" value="<?php echo esc_attr($val('seopress_social_knowledge_founding_date')); ?>" placeholder="AAAA ou AAAA-MM-JJ"></td>
                    </tr>
                    <tr>
                        <th><label for="seopress_social_knowledge_employees">Effectif</label></th>
                        <td><input type="number" min="0" class="small-text" name="seo[seopress_social_knowledge_employees]" id="seopress_social_knowledge_employees" value="<?php echo esc_attr($val('seopress_social_knowledge_employees')); ?>"></td>
                    </tr>
                </table>
            </div>

            <div class="ccrgpd-box">
                <h2>Réseaux sociaux</h2>
                <p class="description">Également diffusés par <code>[client_reseaux]</code> (pied de page).</p>
                <table class="form-table">
                    <?php foreach (CCRGPD_SEOPress::SOCIAL_FIELDS as $key => $label) : ?>
                        <tr>
                            <th><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
                            <td><input type="<?php echo $key === 'seopress_social_accounts_twitter' ? 'text' : 'url'; ?>" class="large-text" name="seo[<?php echo esc_attr($key); ?>]" id="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($val($key)); ?>"></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <th><label for="seopress_social_accounts_extra">Autres profils</label></th>
                        <td><textarea class="large-text" rows="3" name="seo[seopress_social_accounts_extra]" id="seopress_social_accounts_extra" placeholder="Une URL par ligne"><?php echo esc_textarea($val('seopress_social_accounts_extra')); ?></textarea></td>
                    </tr>
                </table>
            </div>

            <?php submit_button('💾 Enregistrer dans SEOPress'); ?>
        </form>
        <?php
    }

    // ==================== ONGLET OUTILS ====================

    private static function render_tools_tab()
    {
        $pages = CCRGPD_Tools::pages_status();
        $labels = ['mentions_legales' => 'Mentions légales', 'politique_confidentialite' => 'Politique de confidentialité', 'declaration_accessibilite' => 'Déclaration d\'accessibilité'];
        $wp_privacy = CCRGPD_Tools::wp_privacy_page();
        ?>
        <?php self::tab_checks('outils'); ?>
        <div class="ccrgpd-box">
            <h2>Pages légales</h2>
            <table class="widefat striped">
                <thead><tr><th>Page</th><th>État</th></tr></thead>
                <tbody>
                <?php foreach ($pages as $sc => $p) : ?>
                    <tr>
                        <td><strong><?php echo esc_html($labels[$sc]); ?></strong> <code>[<?php echo esc_html($sc); ?>]</code></td>
                        <td>
                            <?php if ($p['id']) : ?>
                                ✓ <a href="<?php echo esc_url($p['url']); ?>" target="_blank"><?php echo esc_html($p['title']); ?></a>
                                · <a href="<?php echo esc_url(get_edit_post_link($p['id'])); ?>">modifier</a>
                                <?php if ($sc === 'politique_confidentialite') : ?>
                                    <?php echo $wp_privacy === $p['id'] ? ' · déclarée dans Réglages > Confidentialité' : ' · <strong>non déclarée</strong> dans Réglages > Confidentialité'; ?>
                                <?php endif; ?>
                            <?php else : ?>
                                <span class="status-replace">absente</span><?php echo $sc === 'declaration_accessibilite' && !get_option('ccrgpd_a11y_status') ? ' (créée quand l\'état de conformité est renseigné)' : ''; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="ccrgpd_create_pages">
                <?php wp_nonce_field('ccrgpd_create_pages'); ?>
                <p><button type="submit" class="button button-primary">Créer les pages manquantes</button></p>
                <p class="description">Pages publiées avec le shortcode dans un bloc Shortcode, sans H1 (<code>titre="0"</code> : le thème affiche déjà le titre). Le brouillon « Politique de confidentialité » de WordPress est réutilisé, une page déjà publiée n'est jamais modifiée. La politique est déclarée dans Réglages > Confidentialité.</p>
            </form>
        </div>

        <div class="ccrgpd-box">
            <h2>Versions des pages légales</h2>
            <p class="description">Le texte publié est comparé chaque jour, après chaque modification de réglage, chaque scan et chaque changement dans WPConsent. Quand il change vraiment, la version est archivée et la date « Dernière mise à jour » avance ; sinon la date ne bouge pas. Les <?php echo (int) CCRGPD_Versions::KEEP; ?> dernières versions de chaque page sont conservées (preuve de ce qui était en ligne à une date donnée).</p>
            <table class="widefat striped">
                <thead><tr><th>Document</th><th>Dernière mise à jour</th><th>Versions archivées</th></tr></thead>
                <tbody>
                <?php $vstate = CCRGPD_Versions::state();
                foreach (CCRGPD_Versions::DOCS as $doc => $def) :
                    $ts = (int) ($vstate[$doc]['date'] ?? 0);
                    $history = CCRGPD_Versions::history($doc, 5);
                    ?>
                    <tr>
                        <td><strong><?php echo esc_html($labels[$def[0]]); ?></strong></td>
                        <td><?php echo $ts ? esc_html(wp_date('d/m/Y H:i', $ts)) : '-'; ?></td>
                        <td>
                            <?php if ($history) : ?>
                                <?php echo implode(' · ', array_map(function ($v) {
                                    $url = wp_nonce_url(admin_url('admin-post.php?action=ccrgpd_version_view&id=' . (int) $v['id']), 'ccrgpd_version_view');
                                    return '<a href="' . esc_url($url) . '" target="_blank">' . esc_html(wp_date('d/m/Y H:i', $v['date'])) . '</a>';
                                }, $history)); ?>
                            <?php else : ?>
                                <em>aucune (première version archivée au prochain contrôle)</em>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="ccrgpd-box">
            <h2>Exporter les réglages</h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="ccrgpd_export">
                <?php wp_nonce_field('ccrgpd_export'); ?>
                <p><button type="submit" class="button">⬇️ Télécharger le JSON</button></p>
                <p class="description">Coordonnées, juridique, agence, hébergeur, cookies, accessibilité, configuration RGPD et réglages SEO du plugin. Le Knowledge Graph lui-même reste dans SEOPress.</p>
            </form>
        </div>

        <div class="ccrgpd-box">
            <h2>Importer des réglages</h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data">
                <input type="hidden" name="action" value="ccrgpd_import">
                <?php wp_nonce_field('ccrgpd_import'); ?>
                <p><input type="file" name="ccrgpd_file" accept="application/json,.json"></p>
                <p><textarea name="ccrgpd_json" rows="4" class="large-text code" placeholder="Ou collez le JSON ici"></textarea></p>
                <p>
                    <label><input type="radio" name="ccrgpd_mode" value="template" checked> <strong>Gabarit</strong> : sous-traitants, traitements hors formulaire, hébergeur, Matomo, mode de consentement. Sans les coordonnées du client ni la configuration des formulaires (identifiants propres à chaque site).</label><br>
                    <label><input type="radio" name="ccrgpd_mode" value="all"> <strong>Complet</strong> : restauration de tous les réglages (même site, migration).</label>
                </p>
                <p><button type="submit" class="button">⬆️ Importer</button></p>
            </form>
        </div>
        <?php
    }

    // ==================== ONGLET SHORTCODES ====================

    private static function render_shortcodes_tab()
    {
        $groups = [
            '📍 Coordonnées' => [
                '[client_email]' => 'E-mail cliquable, encodé contre la collecte. Options : label, link="0", class',
                '[client_tel]' => 'Téléphone cliquable (lien normalisé). Options : n="2", label, link="0", class',
                '[client_address]' => 'Adresse de l\'établissement. Option : inline="1"',
                '[client_address_siege]' => 'Adresse du siège (ou de l\'établissement). Option : inline="1"',
                '[client_horaires]' => 'Horaires groupés. Options : format="list|inline|table", class',
                '[client_avis_google]' => 'Lien vers le formulaire d\'avis de la fiche Google. Options : label, class',
                '[client_itineraire]' => 'Lien d\'itinéraire Google Maps (sans traceur). Options : label, class',
                '[client_fiche_google]' => 'Lien vers la fiche Google. Options : label, class',
                '[client_reseaux]' => 'Liste des réseaux de l\'onglet SEO. Options : icons="1", class',
                '[site_title]' => 'Nom du site WordPress',
                '[site_link]' => 'Lien vers l\'accueil',
                '[matrys_block]' => 'Bloc complet agence MATRYS',
            ],
            '📄 Pages légales complètes' => [
                '[mentions_legales titre="0"]' => 'Mentions légales (titre="0" : sans H1)',
                '[politique_confidentialite titre="0"]' => 'Politique de confidentialité',
                '[declaration_accessibilite titre="0"]' => 'Déclaration d\'accessibilité',
            ],
            '🧩 Composants' => [
                '[rgpd_form id="forminator_12"]' => 'Mention d\'information sous un formulaire',
                '[rgpd_mentions]' => 'Tableau des traitements de données',
                '[rgpd_droits]' => 'Bloc « Exercer vos droits » (DPO compris) + contact CNIL',
                '[rgpd_cookies]' => 'Cookies : liste WPConsent, services détectés ou phrase sans traceur',
                '[client_mediateur]' => 'Médiateur de la consommation (CGV)',
                '[mention_accessibilite]' => '« Accessibilité : partiellement conforme », lien vers la déclaration',
            ],
        ];
        ?>
        <div class="ccrgpd-box">
            <h2>Shortcodes disponibles</h2>
            <div class="shortcode-list">
                <?php foreach ($groups as $title => $items) : ?>
                    <h3><?php echo esc_html($title); ?></h3>
                    <?php foreach ($items as $sc => $desc) : ?>
                        <p><code class="ccrgpd-copy" title="Cliquer pour copier"><?php echo esc_html($sc); ?></code> → <?php echo esc_html($desc); ?></p>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                <h3>🧑‍💻 Pour le thème</h3>
                <p><code>ccrgpd_opening_hours_schema()</code> → openingHoursSpecification pour le JSON-LD du thème (même nœud que le Knowledge Graph).</p>
                <p><code>add_filter('ccrgpd_has_trackers', '__return_true');</code> → force la phrase « mesures d'audience » des Données collectées.</p>
            </div>
        </div>
        <?php
    }
}
