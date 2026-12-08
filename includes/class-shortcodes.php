<?php
defined('ABSPATH') || exit;

class CCRGPD_Shortcodes
{
    public static function register()
    {
        $shortcodes = [
            'client_email' => 'email',
            'client_tel' => 'tel',
            'client_address' => 'address',
            'client_address_siege' => 'address_siege',
            'site_title' => 'site_title',
            'site_link' => 'site_link',
            'matrys_block' => 'matrys_block',
            'rgpd_mentions' => 'rgpd_mentions',
            'rgpd_droits' => 'rgpd_droits',
            'rgpd_cookies' => 'rgpd_cookies',
            'mentions_legales' => 'mentions_legales',
            'politique_confidentialite' => 'politique_confidentialite',
        ];
        
        foreach ($shortcodes as $tag => $method) {
            add_shortcode($tag, [__CLASS__, $method]);
        }
    }

    // ==================== COORDONNÉES ====================

    public static function email()
    {
        $e = get_option('client_email');
        return $e ? '<a href="mailto:' . esc_attr($e) . '">' . esc_html($e) . '</a>' : '';
    }

    public static function tel()
    {
        $t = get_option('client_tel');
        if (!$t) return '';
        $c = get_option('client_country', 'FR');
        $code = CCRGPD_Constants::COUNTRIES[$c]['code'] ?? '+33';
        $clean = preg_replace('/^0/', '', preg_replace('/[^0-9]/', '', $t));
        return '<a href="tel:' . $code . $clean . '">' . esc_html($t) . '</a>';
    }

    public static function address()
    {
        return nl2br(esc_html(get_option('client_address')));
    }

    public static function address_siege()
    {
        $siege = get_option('client_address_siege');
        return nl2br(esc_html($siege ?: get_option('client_address')));
    }

    public static function site_title()
    {
        return esc_html(get_bloginfo('name'));
    }

    public static function site_link()
    {
        return '<a href="' . esc_url(home_url()) . '">' . esc_html(get_bloginfo('name')) . '</a>';
    }

    public static function matrys_block()
    {
        $n = self::opt('matrys_name');
        $u = self::opt('matrys_url');
        $a = self::opt('matrys_address');
        $t = self::opt('matrys_tel');

        $out = '<div class="matrys-block">';
        $out .= '<strong><a href="' . esc_url($u) . '" target="_blank" rel="noopener nofollow">' . esc_html($n) . '</a></strong><br>';
        $out .= nl2br(esc_html($a));
        if ($t) $out .= '<br>' . self::t('tel') . ' : ' . esc_html($t);
        $out .= '</div>';
        return $out;
    }

    // ==================== RGPD ====================

    public static function rgpd_mentions($atts = [])
    {
        $rgpd = get_option('rgpd_settings', []);
        $forms = self::get_all_forms();
        $out = '';

        foreach ($forms as $id => $f) {
            $config = $rgpd['forms'][$id] ?? [];
            if (!self::is_form_enabled($rgpd, $id)) continue;
            
            // Récupérer les suggestions pour les valeurs par défaut
            $suggestions = CCRGPD_Form_Analyzer::getSuggestions($f['name']);
            
            $name = ($config['name_override'] ?? '') ?: $f['name'];
            
            // Texte saisi dans l'onglet RGPD, sinon détection automatique
            $dataText = '';
            $override = trim((string) ($config['data_override'] ?? ''));
            if ($override !== '') {
                $dataText = nl2br(esc_html($override));
            } elseif (!empty($f['analysis']['categories'])) {
                $dataText = CCRGPD_Form_Analyzer::generateLegalText($f['analysis']);
            } else {
                // Fallback : ancien système
                $dataText = implode(', ', array_map(function($field) {
                    if (is_array($field)) {
                        return $field['label'] ?: (CCRGPD_Constants::FIELD_TYPES[$field['type']] ?? $field['type']);
                    }
                    return CCRGPD_Constants::FIELD_TYPES[$field] ?? $field;
                }, $f['fields']));
            }

            $out .= '<table class="rgpd-table" style="width:100%;border-collapse:collapse;margin-bottom:25px">';
            $out .= '<tr style="background:#f5f5f5"><th colspan="2" style="padding:12px 15px;text-align:left;border:1px solid #ddd;font-size:1.1em">' . esc_html($name) . '</th></tr>';
            $out .= '<tr><td style="padding:10px 15px;border:1px solid #ddd;width:35%;vertical-align:top;background:#fafafa"><strong>' . self::t('pc_table_data') . '</strong></td><td style="padding:10px 15px;border:1px solid #ddd">' . wp_kses_post($dataText) . '</td></tr>';
            $out .= '<tr><td style="padding:10px 15px;border:1px solid #ddd;vertical-align:top;background:#fafafa"><strong>' . self::t('pc_table_purpose') . '</strong></td><td style="padding:10px 15px;border:1px solid #ddd">' . esc_html(($config['purpose'] ?? '') ?: $suggestions['purpose'] ?: '-') . '</td></tr>';
            $out .= '<tr><td style="padding:10px 15px;border:1px solid #ddd;vertical-align:top;background:#fafafa"><strong>' . self::t('pc_table_legal') . '</strong></td><td style="padding:10px 15px;border:1px solid #ddd">' . esc_html(CCRGPD_Constants::LEGAL_BASIS[$config['legal_basis'] ?? $suggestions['legal_basis']] ?? '-') . '</td></tr>';
            $out .= '<tr><td style="padding:10px 15px;border:1px solid #ddd;vertical-align:top;background:#fafafa"><strong>' . self::t('pc_table_retention') . '</strong></td><td style="padding:10px 15px;border:1px solid #ddd">' . esc_html(CCRGPD_Retention::resolve($f, $config)['label']) . '</td></tr>';
            
            if (!empty($config['recipients'])) {
                $out .= '<tr><td style="padding:10px 15px;border:1px solid #ddd;vertical-align:top;background:#fafafa"><strong>' . self::t('pc_recipients') . '</strong></td><td style="padding:10px 15px;border:1px solid #ddd">' . esc_html($config['recipients']) . '</td></tr>';
            }
            if (!empty($config['third_party'])) {
                $out .= '<tr><td style="padding:10px 15px;border:1px solid #ddd;vertical-align:top;background:#fafafa"><strong>' . self::t('pc_third_party') . '</strong></td><td style="padding:10px 15px;border:1px solid #ddd">' . esc_html($config['third_party']) . '</td></tr>';
            }
            $out .= '</table>';
        }
        return $out;
    }

    public static function rgpd_droits()
    {
        $n = get_option('client_raison_sociale') ?: get_bloginfo('name');
        $e = get_option('client_email');
        $a = get_option('client_address_siege') ?: get_option('client_address');
        $dpa = self::t('dpa_name');
        $dpa_url = self::t('dpa_url');

        $out = '<p>' . sprintf(self::t('rights_intro'), '<strong>' . esc_html($n) . '</strong>') . '</p>';
        $out .= '<ul>';
        if ($e) {
            $out .= '<li>' . sprintf(self::t('rights_email'), '<a href="mailto:' . esc_attr($e) . '">' . esc_html($e) . '</a>') . '</li>';
        }
        if ($a) {
            $out .= '<li>' . self::t('rights_mail') . ' <strong>' . esc_html($n) . '</strong>, ' . esc_html(self::inline_address($a)) . '</li>';
        }
        $out .= '</ul>';
        $out .= '<p>' . self::t('rights_list') . '</p>';
        $out .= '<p>' . sprintf(self::t('rights_dpa'), '<strong>' . esc_html($dpa) . '</strong>', '<a href="' . esc_url($dpa_url) . '" target="_blank" rel="noopener">' . esc_url($dpa_url) . '</a>') . '</p>';
        
        return $out;
    }

    public static function rgpd_cookies()
    {
        // Sans traceur soumis à consentement : un paragraphe qui le dit, jamais de liste inventée
        if (!self::has_trackers()) {
            return '<p>' . esc_html(self::cookies_none_text()) . '</p>';
        }

        // WPConsent liste les cookies réellement déposés
        return shortcode_exists('wpconsent_cookie_policy') ? do_shortcode('[wpconsent_cookie_policy]') : '';
    }

    // ==================== PAGES LÉGALES COMPLÈTES ====================

    public static function mentions_legales()
    {
        $n = get_option('client_raison_sociale') ?: get_bloginfo('name');
        $e = get_option('client_email');
        $t = get_option('client_tel');
        $a = get_option('client_address_siege') ?: get_option('client_address');
        $r = get_option('client_responsable');
        $siret = get_option('client_siret');
        $rcs = get_option('client_rcs');
        $cap = get_option('client_capital');
        $tva = get_option('client_tva');
        $forme = get_option('client_forme_juridique');
        $forme_autre = get_option('client_forme_juridique_autre');
        $forme_display = ($forme === 'Autre' && $forme_autre) ? $forme_autre : (CCRGPD_Constants::FORMES_JURIDIQUES[$forme] ?? '');
        $u = home_url();

        self::enqueue_front_style();

        ob_start();

        echo '<h1>' . esc_html(self::t('ml_title')) . '</h1>';

        // === ÉDITEUR DU SITE ===
        echo '<div class="ccrgpd-section ccrgpd-section--editeur">';
        echo '<h2>' . esc_html(self::t('ml_editor')) . '</h2>';
        echo '<p>' . sprintf(self::t('ml_editor_intro'), '<a href="' . esc_url($u) . '">' . esc_url($u) . '</a>') . '</p>';
        
        echo '<p><strong>' . esc_html($n) . '</strong>';
        if ($forme_display) echo '<br>' . esc_html($forme_display);
        if ($cap) echo ' au capital de ' . esc_html($cap);
        echo '<br>' . nl2br(esc_html($a));
        if ($e) echo '<br>' . self::t('email') . ' : <a href="mailto:' . esc_attr($e) . '">' . esc_html($e) . '</a>';
        if ($t) echo '<br>' . self::t('tel') . ' : ' . esc_html($t);
        if ($siret) echo '<br>SIRET : ' . esc_html($siret);
        if ($rcs) echo '<br>RCS : ' . esc_html($rcs);
        if ($tva) echo '<br>N° TVA intracommunautaire : ' . esc_html($tva);
        echo '</p>';
        
        if ($r) {
            echo '<p><strong>' . esc_html(self::t('ml_responsible')) . '</strong> ' . esc_html($r) . '</p>';
        }
        echo '</div>';

        // === HÉBERGEMENT ===
        echo '<div class="ccrgpd-section ccrgpd-section--hebergement">';
        echo '<h2>' . esc_html(self::t('ml_hosting')) . '</h2>';
        echo self::matrys_block();
        echo '</div>';

        // === PROPRIÉTÉ INTELLECTUELLE ===
        echo '<div class="ccrgpd-section ccrgpd-section--propriete">';
        echo '<h2>' . esc_html(self::t('ml_intellectual')) . '</h2>';
        echo '<p>' . esc_html(self::t('ml_intellectual_text')) . '</p>';
        if ($e) {
            echo '<p>' . sprintf(self::t('ml_intellectual_contact'), '<a href="mailto:' . esc_attr($e) . '">' . esc_html($e) . '</a>') . '</p>';
        }
        echo '</div>';

        // === INFORMATIONS ET EXCLUSIONS ===
        echo '<div class="ccrgpd-section ccrgpd-section--informations">';
        echo '<h2>' . esc_html(self::t('ml_info')) . '</h2>';
        echo '<p>' . esc_html(self::t('ml_info_text1')) . '</p>';
        echo '<p>' . esc_html(self::t('ml_info_text2')) . '</p>';
        echo '<p>' . esc_html(self::t('ml_info_text3')) . '</p>';
        echo '</div>';

        // === DONNÉES PERSONNELLES ===
        echo '<div class="ccrgpd-section ccrgpd-section--donnees">';
        echo '<h2>' . esc_html(self::t('ml_personal_data')) . '</h2>';
        echo '<p>' . esc_html(self::t('ml_personal_data_text')) . '</p>';
        
        $privacy_url = get_privacy_policy_url();
        if ($privacy_url) {
            echo '<p>' . sprintf(self::t('ml_privacy_link'), '<a href="' . esc_url($privacy_url) . '">' . esc_html(self::t('ml_privacy_page')) . '</a>') . '</p>';
        }
        echo '</div>';

        return ob_get_clean();
    }

    public static function politique_confidentialite()
    {
        $n = get_option('client_raison_sociale') ?: get_bloginfo('name');
        $u = home_url();
        $rgpd = get_option('rgpd_settings', []);
        $forms = self::get_all_forms();

        // Formulaires activés (jamais configuré = actif, comme dans [rgpd_mentions])
        $has_forms = false;
        foreach ($forms as $id => $f) {
            if (self::is_form_enabled($rgpd, $id)) {
                $has_forms = true;
                break;
            }
        }
        $has_turnstile = self::has_turnstile($forms, $rgpd);
        $has_trackers = self::has_trackers();

        self::enqueue_front_style();

        ob_start();

        echo '<h1>' . esc_html(self::t('pc_title')) . '</h1>';

        // === INTRODUCTION ===
        echo '<div class="ccrgpd-section ccrgpd-section--intro">';
        echo '<p>' . sprintf(self::t('pc_intro'), '<strong>' . esc_html($n) . '</strong>', '<a href="' . esc_url($u) . '">' . esc_url($u) . '</a>') . '</p>';
        echo '</div>';

        // === DONNÉES COLLECTÉES (TEXTES COMPLETS) ===
        echo '<div class="ccrgpd-section ccrgpd-section--donnees">';
        echo '<h2>' . esc_html(self::t('pc_data_collected')) . '</h2>';
        echo '<p>' . esc_html(self::t('pc_data_text1')) . '</p>';
        echo '<p>' . esc_html(self::t($has_trackers ? 'pc_data_text2' : 'pc_data_text2_none')) . '</p>';
        echo '<p>' . esc_html(self::t('pc_data_text3')) . '</p>';
        echo '</div>';

        // === TRAITEMENTS DE DONNÉES ===
        if ($has_forms) {
            echo '<div class="ccrgpd-section ccrgpd-section--traitements">';
            echo '<h2>' . esc_html(self::t('pc_treatments')) . '</h2>';
            echo self::rgpd_mentions([]);
            echo '</div>';
        }

        // === PROTECTION CONTRE LES ROBOTS (Turnstile, sans cookie : non listé par WPConsent) ===
        if ($has_turnstile) {
            echo '<div class="ccrgpd-section ccrgpd-section--antibot">';
            echo '<h2>' . esc_html(self::t('pc_antibot_title')) . '</h2>';
            echo '<p>' . esc_html(self::t('pc_turnstile_text')) . '</p>';
            echo '<p>' . sprintf(esc_html(self::t('pc_turnstile_more')), '<a href="https://www.cloudflare.com/turnstile-privacy-policy/" target="_blank" rel="noopener nofollow">' . esc_html(self::t('pc_turnstile_link')) . '</a>') . '</p>';
            echo '</div>';
        }

        // === EXERCER VOS DROITS ===
        echo '<div class="ccrgpd-section ccrgpd-section--droits">';
        echo '<h2>' . esc_html(self::t('rights_title')) . '</h2>';
        echo self::rgpd_droits();
        echo '</div>';

        // === COOKIES ===
        echo '<div class="ccrgpd-section ccrgpd-section--cookies">';
        echo '<h2>' . esc_html(self::t('cookies_title')) . '</h2>';

        // Aucun traceur soumis à consentement : ni liste, ni réglages de navigateur à proposer
        if (!$has_trackers) {
            echo '<p>' . esc_html(self::cookies_none_text($has_turnstile)) . '</p>';
            echo '</div>';
            return ob_get_clean();
        }

        echo '<h3>' . esc_html(self::t('cookies_info_title')) . '</h3>';
        echo '<p>' . esc_html(self::t('cookies_info_text')) . '</p>';
        
        echo '<h3>' . esc_html(self::t('cookies_purpose_title')) . '</h3>';
        echo self::rgpd_cookies();
        
        echo '<h3>' . esc_html(self::t('cookies_choices_title')) . '</h3>';
        echo '<p>' . esc_html(self::t('cookies_choices_text')) . '</p>';
        
        // Liens vers les paramètres des navigateurs
        echo '<p>' . esc_html(self::t('cookies_browser_text')) . '</p>';
        echo '<ul>';
        echo '<li><a href="https://support.microsoft.com/fr-fr/microsoft-edge/supprimer-les-cookies-dans-microsoft-edge-63947406-40ac-c3b8-57b9-2a946a29ae09" target="_blank" rel="noopener">Microsoft Edge</a></li>';
        echo '<li><a href="https://support.apple.com/fr-fr/guide/safari/sfri11471/mac" target="_blank" rel="noopener">Safari</a></li>';
        echo '<li><a href="https://support.google.com/chrome/answer/95647?hl=fr" target="_blank" rel="noopener">Google Chrome</a></li>';
        echo '<li><a href="https://support.mozilla.org/fr/kb/activer-desactiver-cookies" target="_blank" rel="noopener">Mozilla Firefox</a></li>';
        echo '<li><a href="https://help.opera.com/fr/latest/web-preferences/#cookies" target="_blank" rel="noopener">Opera</a></li>';
        echo '</ul>';
        echo '</div>';

        return ob_get_clean();
    }

    // ==================== HELPERS ====================

    /**
     * Le site dépose-t-il des traceurs soumis à consentement ?
     * Par défaut : oui si WPConsent est actif (il les liste), non sinon.
     * add_filter('ccrgpd_has_trackers', '__return_true') force l'affichage d'origine sur un site sans WPConsent.
     */
    public static function has_trackers()
    {
        return (bool) apply_filters('ccrgpd_has_trackers', shortcode_exists('wpconsent_cookie_policy'));
    }

    /**
     * Un formulaire actif utilise-t-il Cloudflare Turnstile ?
     */
    public static function has_turnstile($forms = null, $rgpd = null)
    {
        $forms = $forms ?? self::get_all_forms();
        $rgpd = $rgpd ?? get_option('rgpd_settings', []);
        foreach ($forms as $id => $f) {
            if (!empty($f['turnstile']) && self::is_form_enabled($rgpd, $id)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Texte de la section Cookies quand aucun traceur n'est soumis à consentement.
     * Avec Turnstile, la phrase « rien n'est lu sur votre terminal » serait fausse : variante dédiée.
     */
    public static function cookies_none_text($has_turnstile = null)
    {
        $has_turnstile = $has_turnstile ?? self::has_turnstile();
        return self::t($has_turnstile ? 'cookies_none_text_antibot' : 'cookies_none_text');
    }

    /**
     * Adresse sur une ligne. Gère les fins de ligne Windows : « Hugo\r\n75016 » donnait « Hugo , 75016 ».
     */
    public static function inline_address($address)
    {
        return preg_replace('/\s*\R\s*/u', ', ', trim((string) $address));
    }

    /**
     * Liens des pages légales soulignés : sans soulignement, seule la couleur les distingue du texte (RGAA 10.6, WCAG 1.4.1).
     * Style en ligne, chargé seulement sur les pages qui affichent une page légale.
     */
    private static function enqueue_front_style()
    {
        static $done = false;
        if ($done || is_admin()) return;
        $done = true;
        wp_register_style('ccrgpd-front', false, [], CCRGPD_VERSION);
        wp_enqueue_style('ccrgpd-front');
        wp_add_inline_style('ccrgpd-front', '.ccrgpd-section :is(p, li) a{text-decoration:underline;text-underline-offset:.18em}');
    }

    public static function t($key)
    {
        $lang = self::get_lang();
        return CCRGPD_Constants::TRANSLATIONS[$lang][$key] 
            ?? CCRGPD_Constants::TRANSLATIONS['fr_FR'][$key] 
            ?? $key;
    }

    public static function get_lang()
    {
        $locale = get_locale();
        if (isset(CCRGPD_Constants::TRANSLATIONS[$locale])) return $locale;
        return (substr($locale, 0, 2) === 'en') ? 'en_US' : 'fr_FR';
    }

    /**
     * Un formulaire jamais configuré est actif par défaut
     */
    public static function is_form_enabled($rgpd, $id)
    {
        $config = $rgpd['forms'][$id] ?? [];
        return empty($config) ? true : !empty($config['enabled']);
    }

    private static function opt($key)
    {
        $value = get_option($key);
        return ($value !== false && $value !== '') ? $value : (CCRGPD_Constants::DEFAULT_OPTIONS[$key] ?? '');
    }

    public static function get_forms()
    {
        if (!class_exists('Forminator_API')) return [];
        
        $forms = [];
        $all = Forminator_API::get_forms(null, 1, 100, 'publish');
        if (empty($all)) return [];
        
        foreach ($all as $formSummary) {
            $fields = [];
            $formId = $formSummary->id;
            
            // Récupérer le formulaire complet pour avoir accès à raw['field_label']
            $form = Forminator_API::get_form($formId);
            if (!$form || empty($form->fields)) {
                continue;
            }
            
            foreach ($form->fields as $field) {
                // Récupérer le type
                $type = $field->type ?? ($field->raw['type'] ?? 'text');
                
                // Récupérer le label - Forminator stocke dans raw['field_label']
                $label = '';
                if (isset($field->raw['field_label']) && !empty($field->raw['field_label'])) {
                    $label = $field->raw['field_label'];
                } elseif (!empty($field->field_label)) {
                    $label = $field->field_label;
                } elseif (!empty($field->label)) {
                    $label = $field->label;
                } elseif (isset($field->raw['label']) && !empty($field->raw['label'])) {
                    $label = $field->raw['label'];
                }
                
                // Gérer les champs composés (name, address) avec sous-labels
                if ($type === 'name') {
                    $raw = $field->raw ?? [];
                    if (!empty($raw['fname']) || !empty($raw['fname_label'])) {
                        $fields[] = ['type' => 'name', 'label' => $raw['fname_label'] ?? 'Prénom'];
                    }
                    if (!empty($raw['lname']) || !empty($raw['lname_label'])) {
                        $fields[] = ['type' => 'name', 'label' => $raw['lname_label'] ?? 'Nom de famille'];
                    }
                    continue;
                }
                
                if ($type === 'address') {
                    $raw = $field->raw ?? [];
                    if (!empty($raw['street_address'])) {
                        $fields[] = ['type' => 'address', 'label' => $raw['street_address_label'] ?? 'Adresse'];
                    }
                    if (!empty($raw['address_city'])) {
                        $fields[] = ['type' => 'address', 'label' => $raw['address_city_label'] ?? 'Ville'];
                    }
                    if (!empty($raw['address_zip'])) {
                        $fields[] = ['type' => 'address', 'label' => $raw['address_zip_label'] ?? 'Code postal'];
                    }
                    if (!empty($raw['address_country'])) {
                        $fields[] = ['type' => 'address', 'label' => $raw['address_country_label'] ?? 'Pays'];
                    }
                    continue;
                }
                
                $fields[] = [
                    'type' => $type,
                    'label' => $label,
                ];
            }
            
            // Analyser les champs avec le nouvel analyseur
            $analysis = class_exists('CCRGPD_Form_Analyzer') 
                ? CCRGPD_Form_Analyzer::analyze($fields) 
                : ['categories' => [], 'unrecognized' => [], 'ignored' => []];
            
            $forms['forminator_' . $formId] = [
                'name' => $form->settings['formName'] ?? ($form->name ?? 'Formulaire #' . $formId),
                'fields' => $fields,
                'analysis' => $analysis,
                'plugin' => 'Forminator',
                'form_id' => (int) $formId,
                'privacy' => CCRGPD_Forminator_Privacy::for_form((int) $formId, $form->settings ?? []),
                'turnstile' => CCRGPD_Forminator_Privacy::uses_turnstile($form->fields),
            ];
        }
        return $forms;
    }
    
    /**
     * Récupère les formulaires SureForms
     */
    public static function get_sureforms()
    {
        // Vérifier si SureForms est installé
        if (!post_type_exists('sureforms_form')) return [];
        
        $forms = [];
        $all = get_posts([
            'post_type' => 'sureforms_form',
            'post_status' => 'publish',
            'numberposts' => 100,
        ]);
        
        if (empty($all)) return [];
        
        foreach ($all as $form) {
            $fields = [];
            $blocks = parse_blocks($form->post_content);
            
            // Fonction récursive pour parcourir les blocs
            $extractFields = function($blocks) use (&$extractFields, &$fields) {
                foreach ($blocks as $block) {
                    if (strpos($block['blockName'] ?? '', 'srfm/') === 0) {
                        $type = str_replace('srfm/', '', $block['blockName']);
                        $attrs = $block['attrs'] ?? [];
                        
                        // Récupérer le label depuis les attributs
                        $label = $attrs['label'] ?? $attrs['fieldLabel'] ?? $attrs['placeholder'] ?? '';
                        
                        $fields[] = [
                            'type' => $type,
                            'label' => $label,
                        ];
                    }
                    
                    // Parcourir les blocs internes
                    if (!empty($block['innerBlocks'])) {
                        $extractFields($block['innerBlocks']);
                    }
                }
            };
            
            $extractFields($blocks);
            
            // Analyser les champs avec le nouvel analyseur
            $analysis = class_exists('CCRGPD_Form_Analyzer') 
                ? CCRGPD_Form_Analyzer::analyze($fields) 
                : ['categories' => [], 'unrecognized' => [], 'ignored' => []];
            
            $forms['sureforms_' . $form->ID] = [
                'name' => $form->post_title ?: 'Formulaire #' . $form->ID,
                'fields' => $fields,
                'analysis' => $analysis,
                'plugin' => 'SureForms'
            ];
        }
        return $forms;
    }
    
    /**
     * Récupère tous les formulaires (Forminator + SureForms)
     */
    public static function get_all_forms()
    {
        return array_merge(self::get_forms(), self::get_sureforms());
    }
}
