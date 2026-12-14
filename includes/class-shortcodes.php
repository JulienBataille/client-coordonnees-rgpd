<?php
defined('ABSPATH') || exit;

class CCRGPD_Shortcodes
{
    private static $forms_cache = null;

    public static function register()
    {
        $shortcodes = [
            'client_email' => 'email',
            'client_tel' => 'tel',
            'client_address' => 'address',
            'client_address_siege' => 'address_siege',
            'client_horaires' => 'horaires',
            'client_avis_google' => 'avis_google',
            'client_itineraire' => 'itineraire',
            'client_fiche_google' => 'fiche_google',
            'client_reseaux' => 'reseaux',
            'client_mediateur' => 'mediateur',
            'site_title' => 'site_title',
            'site_link' => 'site_link',
            'matrys_block' => 'matrys_block',
            'rgpd_mentions' => 'rgpd_mentions',
            'rgpd_droits' => 'rgpd_droits',
            'rgpd_cookies' => 'rgpd_cookies',
            'rgpd_form' => 'rgpd_form',
            'mentions_legales' => 'mentions_legales',
            'politique_confidentialite' => 'politique_confidentialite',
            'mention_accessibilite' => 'mention_accessibilite',
            'declaration_accessibilite' => 'declaration_accessibilite',
        ];

        foreach ($shortcodes as $tag => $method) {
            add_shortcode($tag, [__CLASS__, $method]);
        }
    }

    // ==================== COORDONNÉES ====================

    /** [client_email label="Écrivez-nous" link="0" class=""] : adresse encodée contre la collecte automatique */
    public static function email($atts = [])
    {
        $a = shortcode_atts(['label' => '', 'link' => '1', 'class' => ''], $atts, 'client_email');
        $e = sanitize_email((string) get_option('client_email'));
        if (!$e) return '';
        $text = $a['label'] !== '' ? esc_html($a['label']) : antispambot($e);
        if (!self::truthy($a['link'])) {
            return $text;
        }
        return '<a href="mailto:' . antispambot($e) . '"' . self::class_attr($a['class']) . '>' . $text . '</a>';
    }

    /** [client_tel n="2" label="Appelez-nous" link="0" class=""] */
    public static function tel($atts = [])
    {
        $a = shortcode_atts(['n' => '1', 'label' => '', 'link' => '1', 'class' => ''], $atts, 'client_tel');
        $t = (string) get_option((string) $a['n'] === '2' ? 'client_tel2' : 'client_tel');
        if ($t === '') return '';
        $text = $a['label'] !== '' ? $a['label'] : $t;
        if (!self::truthy($a['link'])) {
            return esc_html($text);
        }
        $href = CCRGPD_Phone::href($t, CCRGPD_Settings::get('client_country'));
        if ($href === '') {
            return esc_html($text);
        }
        return '<a href="' . esc_attr($href) . '"' . self::class_attr($a['class']) . '>' . esc_html($text) . '</a>';
    }

    /** [client_address inline="1"] */
    public static function address($atts = [])
    {
        $a = shortcode_atts(['inline' => '0'], $atts, 'client_address');
        $addr = (string) get_option('client_address');
        return self::truthy($a['inline']) ? esc_html(self::inline_address($addr)) : nl2br(esc_html(trim($addr)));
    }

    public static function address_siege($atts = [])
    {
        $a = shortcode_atts(['inline' => '0'], $atts, 'client_address_siege');
        $siege = (string) (get_option('client_address_siege') ?: get_option('client_address'));
        return self::truthy($a['inline']) ? esc_html(self::inline_address($siege)) : nl2br(esc_html(trim($siege)));
    }

    /** [client_horaires format="list|inline|table" class=""] */
    public static function horaires($atts = [])
    {
        $a = shortcode_atts(['format' => 'list', 'class' => ''], $atts, 'client_horaires');
        $lines = CCRGPD_Hours::lines();
        $note = trim((string) get_option('client_horaires_note', ''));
        if (!$lines && $note === '') return '';
        $sep = self::get_lang() === 'en_US' ? ': ' : ' : ';
        $cls = trim('ccrgpd-horaires ' . $a['class']);

        if ($a['format'] === 'inline') {
            $parts = array_map(function ($l) use ($sep) { return $l['label'] . $sep . $l['text']; }, $lines);
            $out = esc_html(implode(self::get_lang() === 'en_US' ? '; ' : ' ; ', $parts));
            return '<span class="' . esc_attr($cls) . '">' . $out . ($note !== '' ? ($out !== '' ? '. ' : '') . esc_html($note) : '') . '</span>';
        }
        if ($a['format'] === 'table') {
            $out = '<table class="' . esc_attr($cls) . '"><tbody>';
            foreach ($lines as $l) {
                $out .= '<tr><th scope="row">' . esc_html($l['label']) . '</th><td>' . esc_html($l['text']) . '</td></tr>';
            }
            $out .= '</tbody></table>';
            return $out . ($note !== '' ? '<p class="ccrgpd-horaires-note">' . esc_html($note) . '</p>' : '');
        }
        $out = $lines ? '<ul class="' . esc_attr($cls) . '">' : '';
        foreach ($lines as $l) {
            $out .= '<li><span class="ccrgpd-horaires__jours">' . esc_html($l['label']) . '</span>' . esc_html($sep . $l['text']) . '</li>';
        }
        $out .= $lines ? '</ul>' : '';
        return $out . ($note !== '' ? '<p class="ccrgpd-horaires-note">' . esc_html($note) . '</p>' : '');
    }

    /** [client_avis_google label="" class=""] : lien direct vers le formulaire d'avis de la fiche */
    public static function avis_google($atts = [])
    {
        $a = shortcode_atts(['label' => self::t('review_google'), 'class' => ''], $atts, 'client_avis_google');
        $pid = (string) get_option('client_gbp_place_id', '');
        if ($pid === '') return '';
        return self::external_link('https://search.google.com/local/writereview?placeid=' . rawurlencode($pid), $a['label'], $a['class']);
    }

    /** [client_itineraire label="" class=""] : lien Google Maps (aucun traceur sur le site, contrairement à une carte intégrée) */
    public static function itineraire($atts = [])
    {
        $a = shortcode_atts(['label' => self::t('directions'), 'class' => ''], $atts, 'client_itineraire');
        $addr = self::inline_address((string) get_option('client_address'));
        if ($addr === '') return '';
        $url = 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($addr);
        $pid = (string) get_option('client_gbp_place_id', '');
        if ($pid !== '') {
            $url .= '&destination_place_id=' . rawurlencode($pid);
        }
        return self::external_link($url, $a['label'], $a['class']);
    }

    /** [client_fiche_google label="" class=""] */
    public static function fiche_google($atts = [])
    {
        $a = shortcode_atts(['label' => self::t('gbp'), 'class' => ''], $atts, 'client_fiche_google');
        $url = (string) get_option('client_gbp_url', '');
        return $url === '' ? '' : self::external_link($url, $a['label'], $a['class']);
    }

    /** [client_reseaux icons="1" class=""] : réseaux saisis dans l'onglet SEO (source unique) */
    public static function reseaux($atts = [])
    {
        $a = shortcode_atts(['icons' => '0', 'class' => ''], $atts, 'client_reseaux');
        $opts = get_option('seopress_social_option_name');
        $opts = is_array($opts) ? $opts : [];
        $networks = [
            'facebook' => ['Facebook', 'facebook'],
            'instagram' => ['Instagram', 'instagram'],
            'linkedin' => ['LinkedIn', 'linkedin'],
            'youtube' => ['YouTube', 'youtube'],
            'pinterest' => ['Pinterest', 'pinterest'],
            'twitter' => ['X', 'twitter'],
        ];
        $icons = self::truthy($a['icons']);
        $items = '';
        foreach ($networks as $key => list($label, $icon)) {
            $url = trim((string) ($opts['seopress_social_accounts_' . $key] ?? ''));
            if ($url === '') continue;
            if ($key === 'twitter' && strpos($url, 'http') !== 0) {
                $url = 'https://x.com/' . ltrim($url, '@');
            }
            $inner = $icons
                ? '<span class="dashicons dashicons-' . esc_attr($icon) . '" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html($label) . '</span>'
                : esc_html($label);
            $items .= '<li class="ccrgpd-reseaux__item ccrgpd-reseaux__item--' . esc_attr($key) . '"><a href="' . esc_url($url) . '" target="_blank" rel="noopener" aria-label="' . esc_attr($label . ' ' . self::t('new_tab')) . '">' . $inner . '</a></li>';
        }
        if ($items === '') return '';
        if ($icons && !is_admin()) {
            wp_enqueue_style('dashicons');
        }
        return '<ul class="' . esc_attr(trim('ccrgpd-reseaux ' . $a['class'])) . '">' . $items . '</ul>';
    }

    /** [client_mediateur] : bloc médiateur de la consommation (CGV, page contact) */
    public static function mediateur()
    {
        $m = self::mediator();
        if (!$m) return '';
        return self::mediation_html($m);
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
        $n = CCRGPD_Settings::get('matrys_name');
        $u = CCRGPD_Settings::get('matrys_url');
        $a = CCRGPD_Settings::get('matrys_address');
        $t = CCRGPD_Settings::get('matrys_tel');

        $out = '<div class="matrys-block">';
        $out .= '<strong><a href="' . esc_url($u) . '" target="_blank" rel="noopener nofollow">' . esc_html($n) . '</a></strong><br>';
        $out .= nl2br(esc_html(trim($a)));
        if ($t) $out .= '<br>' . self::t('tel') . ' : ' . esc_html($t);
        $out .= '</div>';
        return $out;
    }

    // ==================== RGPD ====================

    /** Tableau des traitements : formulaires activés puis traitements saisis à la main */
    public static function rgpd_mentions($atts = [])
    {
        $rgpd = get_option('rgpd_settings', []);
        $out = '';

        foreach (self::get_all_forms() as $id => $f) {
            if (!self::is_form_enabled($rgpd, $id)) continue;
            $config = $rgpd['forms'][$id] ?? [];
            $suggestions = CCRGPD_Form_Analyzer::getSuggestions($f['name']);

            $dataText = self::form_data_html($f, $config);

            $third = array_filter([CCRGPD_Processors::names_for_form($f, $config), trim((string) ($config['third_party'] ?? ''))]);

            $out .= self::treatment_table([
                'name' => ($config['name_override'] ?? '') ?: $f['name'],
                'data_html' => $dataText,
                'purpose' => ($config['purpose'] ?? '') ?: ($suggestions['purpose'] ?: '-'),
                'legal' => self::legal_basis_label($config['legal_basis'] ?? $suggestions['legal_basis']),
                'retention' => CCRGPD_Retention::resolve($f, $config)['label'],
                'recipients' => $config['recipients'] ?? '',
                'third_party' => implode(', ', $third),
            ]);
        }

        foreach (self::manual_treatments() as $m) {
            $out .= self::treatment_table([
                'name' => $m['name'],
                'data_html' => nl2br(esc_html($m['data'])),
                'purpose' => $m['purpose'] ?: '-',
                'legal' => self::legal_basis_label($m['legal_basis']),
                'retention' => CCRGPD_Retention::label($m['retention'], $m),
                'recipients' => $m['recipients'],
                'third_party' => $m['third_party'],
            ]);
        }
        return $out;
    }

    /**
     * « Données collectées » publiées pour un formulaire (HTML) : texte saisi, sinon texte validé (figé à la
     * validation), sinon phrase générique. La détection ne publie jamais directement : elle propose.
     */
    public static function form_data_html($f, $config)
    {
        $override = trim((string) ($config['data_override'] ?? ''));
        if ($override !== '') {
            return nl2br(esc_html($override));
        }
        if (!empty($config['validation']) && isset($config['data_auto']) && $config['data_auto'] !== '') {
            return (string) $config['data_auto'];
        }
        return esc_html(self::t('pc_form_data_generic'));
    }

    /** Texte proposé par l'analyse des champs (HTML), figé quand le formulaire est validé */
    public static function proposed_data_html($f)
    {
        if (!empty($f['analysis']['categories'])) {
            return CCRGPD_Form_Analyzer::generateLegalText($f['analysis']);
        }
        return esc_html(implode(', ', array_map(function ($field) {
            if (is_array($field)) {
                return $field['label'] ?: (CCRGPD_Constants::FIELD_TYPES[$field['type']] ?? $field['type']);
            }
            return CCRGPD_Constants::FIELD_TYPES[$field] ?? $field;
        }, (array) $f['fields'])));
    }

    /** Empreinte des champs d'un formulaire (type et libellé) : un champ ajouté, retiré ou renommé la change */
    public static function form_fingerprint($f)
    {
        return md5((string) wp_json_encode(array_map(function ($field) {
            return is_array($field) ? [(string) ($field['type'] ?? ''), (string) ($field['label'] ?? '')] : (string) $field;
        }, (array) ($f['fields'] ?? []))));
    }

    /**
     * État de validation d'un formulaire
     *
     * @return array ['state' => none|valid|stale, 'by' => migration|identifiant, 'at' => timestamp]
     */
    public static function form_validation($f, $config)
    {
        $v = $config['validation'] ?? null;
        if (!is_array($v) || empty($v['at'])) {
            // Texte saisi à la main sans validation enregistrée : c'est une déclaration, pas une détection
            return ['state' => trim((string) ($config['data_override'] ?? '')) !== '' ? 'valid' : 'none', 'by' => '', 'at' => 0];
        }
        $state = ($v['fields'] ?? '') === self::form_fingerprint($f) ? 'valid' : 'stale';
        return ['state' => $state, 'by' => (string) ($v['by'] ?? ''), 'at' => (int) $v['at']];
    }

    private static function treatment_table($r)
    {
        $td = 'padding:10px 15px;border:1px solid #ddd';
        $th = 'padding:10px 15px;border:1px solid #ddd;width:35%;vertical-align:top;background:#fafafa';
        $row = function ($label, $html) use ($td, $th) {
            return '<tr><th scope="row" style="' . $th . ';text-align:left"><strong>' . esc_html($label) . '</strong></th><td style="' . $td . '">' . $html . '</td></tr>';
        };
        $out = '<table class="rgpd-table" style="width:100%;border-collapse:collapse;margin-bottom:25px">';
        $out .= '<caption style="padding:12px 15px;text-align:left;border:1px solid #ddd;border-bottom:0;background:#f5f5f5;font-size:1.1em;font-weight:600">' . esc_html($r['name']) . '</caption>';
        $out .= $row(self::t('pc_table_data'), wp_kses_post($r['data_html']));
        $out .= $row(self::t('pc_table_purpose'), esc_html($r['purpose']));
        $out .= $row(self::t('pc_table_legal'), esc_html($r['legal']));
        $out .= $row(self::t('pc_table_retention'), esc_html($r['retention']));
        if (!empty($r['recipients'])) {
            $out .= $row(self::t('pc_recipients'), esc_html($r['recipients']));
        }
        if (!empty($r['third_party'])) {
            $out .= $row(self::t('pc_third_party'), esc_html($r['third_party']));
        }
        return $out . '</table>';
    }

    /** Traitements hors formulaire (newsletter Brevo, réservation externe...) activés */
    public static function manual_treatments()
    {
        $rgpd = get_option('rgpd_settings', []);
        $out = [];
        foreach ((array) ($rgpd['manual'] ?? []) as $m) {
            if (!is_array($m) || empty($m['enabled']) || trim((string) ($m['name'] ?? '')) === '') continue;
            $out[] = wp_parse_args($m, ['data' => '', 'purpose' => '', 'legal_basis' => 'consent', 'retention' => '3_years', 'recipients' => '', 'third_party' => '']);
        }
        return $out;
    }

    public static function rgpd_droits()
    {
        $n = self::editor_name();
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
        $dpo = self::dpo_text();
        if ($dpo !== '') {
            $out .= '<li>' . sprintf(esc_html(self::t('rights_dpo')), $dpo) . '</li>';
        }
        $out .= '</ul>';
        $out .= '<p>' . self::t('rights_list') . '</p>';
        $out .= '<p>' . sprintf(self::t('rights_dpa'), '<strong>' . esc_html($dpa) . '</strong>', '<a href="' . esc_url($dpa_url) . '" target="_blank" rel="noopener">' . esc_url($dpa_url) . '</a>') . '</p>';

        return $out;
    }

    /** Coordonnées du DPO (HTML) */
    private static function dpo_text()
    {
        $name = trim((string) get_option('client_dpo_name', ''));
        $email = sanitize_email((string) get_option('client_dpo_email', ''));
        $addr = trim((string) get_option('client_dpo_address', ''));
        if ($name === '' && $email === '') return '';
        $parts = [];
        if ($name !== '') $parts[] = '<strong>' . esc_html($name) . '</strong>';
        if ($email !== '') $parts[] = '<a href="mailto:' . esc_attr($email) . '">' . esc_html($email) . '</a>';
        if ($addr !== '') $parts[] = esc_html(self::inline_address($addr));
        return implode(', ', $parts);
    }

    /** Partie « finalités des cookies » : liste WPConsent, services détectés ou phrase sans traceur */
    public static function rgpd_cookies()
    {
        switch (CCRGPD_Trackers::situation()) {
            case 'cmp':
                return do_shortcode('[wpconsent_cookie_policy]');
            case 'unmanaged':
                return self::services_list(CCRGPD_Trackers::consent_required());
            case 'undeclared':
                // Traceurs détectés mais non déclarés : jamais « aucun traceur », l'erreur est dans l'admin
                return '<p>' . esc_html(self::t('cookies_info_text')) . '</p>';
            case 'exempt_only':
                return '<p>' . esc_html(self::exempt_only_text()) . '</p>';
            default:
                return '<p>' . esc_html(self::cookies_none_text()) . '</p>';
        }
    }

    /** [rgpd_form id="forminator_12"] : mention d'information à placer sous un formulaire */
    public static function rgpd_form($atts = [])
    {
        $a = shortcode_atts(['id' => ''], $atts, 'rgpd_form');
        return CCRGPD_Form_Notice::render($a['id']);
    }

    // ==================== PAGES LÉGALES COMPLÈTES ====================

    public static function mentions_legales($atts = [])
    {
        $n = self::editor_name();
        $e = get_option('client_email');
        $t = get_option('client_tel');
        $a = get_option('client_address_siege') ?: get_option('client_address');
        $r = get_option('client_responsable');
        $siret = get_option('client_siret');
        $siren = preg_replace('/\D/', '', (string) (get_option('client_siren') ?: substr(preg_replace('/\D/', '', (string) $siret), 0, 9)));
        $rcs = get_option('client_rcs');
        $cap = get_option('client_capital');
        $tva = get_option('client_tva');
        $rna = get_option('client_rna');
        $profile = get_option('client_profile');
        $forme = get_option('client_forme_juridique');
        $forme_autre = get_option('client_forme_juridique_autre');
        $forme_display = ($forme === 'Autre' && $forme_autre) ? $forme_autre : (CCRGPD_Constants::FORMES_JURIDIQUES[$forme] ?? '');
        $u = home_url();

        self::enqueue_front_style();

        ob_start();

        if (self::show_title($atts)) {
            echo '<h1>' . esc_html(self::t('ml_title')) . '</h1>';
        }

        // === ÉDITEUR DU SITE ===
        echo '<div class="ccrgpd-section ccrgpd-section--editeur">';
        echo '<h2>' . esc_html(self::t('ml_editor')) . '</h2>';
        echo '<p>' . sprintf(self::t('ml_editor_intro'), '<a href="' . esc_url($u) . '">' . esc_url($u) . '</a>') . '</p>';

        echo '<p><strong>' . esc_html($n) . '</strong>';
        if ($forme_display) echo '<br>' . esc_html($forme_display);
        if ($cap) echo ' ' . esc_html(sprintf(self::t('ml_capital'), $cap));
        echo '<br>' . nl2br(esc_html(trim((string) $a)));
        if ($e) echo '<br>' . self::t('email') . ' : <a href="mailto:' . esc_attr($e) . '">' . esc_html($e) . '</a>';
        if ($t) echo '<br>' . self::t('tel') . ' : ' . esc_html($t);
        if ($siret) echo '<br>' . esc_html(self::t('ml_siret')) . ' : ' . esc_html($siret);
        if ($rcs) echo '<br>' . esc_html(self::t('ml_rcs')) . ' : ' . esc_html($rcs);
        if ($profile === 'artisan' && strlen($siren) === 9) {
            echo '<br>' . esc_html(sprintf(self::t('ml_rne'), CCRGPD_API_Entreprises::format_siren($siren)));
        }
        if ($tva) echo '<br>' . esc_html(self::t('ml_tva')) . ' : ' . esc_html($tva);
        if ($rna) echo '<br>' . esc_html(self::t('ml_rna')) . ' : ' . esc_html($rna);
        echo '</p>';

        if ($r) {
            $titre = get_option('client_responsable_titre') === 'directrice' ? 'ml_responsible_directrice' : 'ml_responsible';
            echo '<p><strong>' . esc_html(self::t($titre)) . '</strong> ' . esc_html($r) . '</p>';
        }
        echo '</div>';

        // === PROFESSION RÉGLEMENTÉE ===
        $pro_title = trim((string) get_option('client_profession_title', ''));
        if ($pro_title !== '') {
            echo '<div class="ccrgpd-section ccrgpd-section--profession">';
            echo '<h2>' . esc_html(self::t('ml_profession')) . '</h2>';
            echo '<p>' . esc_html(sprintf(self::t('ml_profession_title'), $pro_title, CCRGPD_Settings::get('client_profession_pays')));
            $ordre = trim((string) get_option('client_profession_ordre', ''));
            if ($ordre !== '') echo '<br>' . esc_html(sprintf(self::t('ml_profession_ordre'), $ordre));
            $regles = trim((string) get_option('client_profession_regles', ''));
            if ($regles !== '') {
                $regles_html = preg_match('#^https?://#', $regles)
                    ? '<a href="' . esc_url($regles) . '" target="_blank" rel="noopener">' . esc_html($regles) . '</a>'
                    : esc_html($regles);
                echo '<br>' . sprintf(esc_html(self::t('ml_profession_regles')), $regles_html);
            }
            echo '</p></div>';
        }

        // === RÉALISATION ET HÉBERGEMENT ===
        $host = self::host();
        if (self::host_is_agency($host)) {
            echo '<div class="ccrgpd-section ccrgpd-section--hebergement">';
            echo '<h2>' . esc_html(self::t('ml_hosting')) . '</h2>';
            echo self::matrys_block();
            echo '</div>';
        } else {
            echo '<div class="ccrgpd-section ccrgpd-section--realisation">';
            echo '<h2>' . esc_html(self::t('ml_realisation')) . '</h2>';
            echo self::matrys_block();
            echo '</div>';
            echo '<div class="ccrgpd-section ccrgpd-section--hebergement">';
            echo '<h2>' . esc_html(self::t('ml_host')) . '</h2>';
            echo '<p>' . esc_html(self::t('ml_host_intro')) . '</p>';
            echo self::host_block($host);
            echo '</div>';
        }

        // === MÉDIATION DE LA CONSOMMATION ===
        $m = self::mediator();
        if ($m) {
            echo '<div class="ccrgpd-section ccrgpd-section--mediation">';
            echo '<h2>' . esc_html(self::t('ml_mediation')) . '</h2>';
            echo self::mediation_html($m);
            echo '</div>';
        }

        // === PROPRIÉTÉ INTELLECTUELLE ===
        echo '<div class="ccrgpd-section ccrgpd-section--propriete">';
        echo '<h2>' . esc_html(self::t('ml_intellectual')) . '</h2>';
        echo '<p>' . esc_html(self::t('ml_intellectual_text')) . '</p>';
        if ($e) {
            echo '<p>' . sprintf(self::t('ml_intellectual_contact'), '<a href="mailto:' . esc_attr($e) . '">' . esc_html($e) . '</a>') . '</p>';
        }
        $credits = trim((string) get_option('client_credits', ''));
        if ($credits !== '') {
            echo '<p><strong>' . esc_html(self::t('ml_credits')) . '</strong><br>' . nl2br(esc_html($credits)) . '</p>';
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

        $privacy_url = self::privacy_url();
        if ($privacy_url) {
            echo '<p>' . sprintf(self::t('ml_privacy_link'), '<a href="' . esc_url($privacy_url) . '">' . esc_html(self::t('ml_privacy_page')) . '</a>') . '</p>';
        }
        echo '</div>';

        echo self::updated_line('mentions');

        return ob_get_clean();
    }

    public static function politique_confidentialite($atts = [])
    {
        $n = self::editor_name();
        $u = home_url();
        $rgpd = get_option('rgpd_settings', []);
        $forms = self::get_all_forms();

        // Formulaires activés (jamais configuré = actif, comme dans [rgpd_mentions]) ou traitements manuels
        $has_forms = (bool) self::manual_treatments();
        foreach ($forms as $id => $f) {
            if (self::is_form_enabled($rgpd, $id)) {
                $has_forms = true;
                break;
            }
        }
        $has_turnstile = self::has_turnstile($forms, $rgpd);
        $has_trackers = CCRGPD_Trackers::has_trackers();

        self::enqueue_front_style();

        ob_start();

        if (self::show_title($atts)) {
            echo '<h1>' . esc_html(self::t('pc_title')) . '</h1>';
        }

        // === INTRODUCTION ===
        echo '<div class="ccrgpd-section ccrgpd-section--intro">';
        echo '<p>' . sprintf(self::t('pc_intro'), '<strong>' . esc_html($n) . '</strong>', '<a href="' . esc_url($u) . '">' . esc_url($u) . '</a>') . '</p>';
        echo '</div>';

        // === DONNÉES COLLECTÉES ===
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

        // === DESTINATAIRES, SOUS-TRAITANTS ET TRANSFERTS ===
        echo CCRGPD_Processors::render_public($n);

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
        echo self::cookies_section($has_turnstile);
        echo '</div>';

        echo self::updated_line('politique');

        return ob_get_clean();
    }

    /** Contenu de la section Cookies selon la situation du site */
    private static function cookies_section($has_turnstile)
    {
        $situation = CCRGPD_Trackers::situation();
        $out = '';

        if ($situation === 'none') {
            return '<p>' . esc_html(self::cookies_none_text($has_turnstile)) . '</p>';
        }
        if ($situation === 'exempt_only') {
            return '<p>' . esc_html(self::exempt_only_text($has_turnstile)) . '</p>' . self::matomo_block();
        }

        $out .= '<h3>' . esc_html(self::t('cookies_info_title')) . '</h3>';
        $out .= '<p>' . esc_html(self::t('cookies_info_text')) . '</p>';

        if ($situation === 'cmp') {
            $out .= '<h3>' . esc_html(self::t('cookies_purpose_title')) . '</h3>';
            $out .= do_shortcode('[wpconsent_cookie_policy]');
            if (CCRGPD_Trackers::uses_google()) {
                $mode = CCRGPD_Settings::get('ccrgpd_consent_mode');
                if ($mode === 'advanced') {
                    $out .= '<p>' . esc_html(self::t('cookies_consent_advanced')) . '</p>';
                } else {
                    // Finalités des seuls services Google publiés (GA4 seul : « mesure d'audience », sans publicité inventée)
                    $purposes = CCRGPD_Trackers::google_purposes(self::get_lang() === 'en_US');
                    $out .= '<p>' . esc_html($purposes ? sprintf(self::t('cookies_consent_basic_services'), implode(', ', $purposes)) : self::t('cookies_consent_basic')) . '</p>';
                }
            }
        } elseif ($situation === 'unmanaged') {
            // Traceurs déclarés sans gestionnaire de consentement : liste honnête des services, signalée en erreur dans l'admin
            $out .= '<h3>' . esc_html(self::t('cookies_services_title')) . '</h3>';
            $out .= self::services_list(CCRGPD_Trackers::consent_required());
        }
        // undeclared : détectés, non déclarés, sans bannière. Texte général seulement, sans liste inventée ni « aucun traceur ».

        if (CCRGPD_Trackers::uses_matomo_exempt()) {
            $out .= self::matomo_block();
        }

        $out .= '<h3>' . esc_html(self::t('cookies_choices_title')) . '</h3>';
        if ($situation === 'cmp') {
            $out .= '<p>' . esc_html(self::t('cookies_manage_text')) . ' <a href="#" class="wpconsent-open-preferences ccrgpd-cookie-preferences" role="button">' . esc_html(self::t('cookies_manage_button')) . '</a></p>';
        }
        $out .= '<p>' . esc_html(self::t('cookies_choices_text')) . '</p>';
        $out .= '<p>' . esc_html(self::t('cookies_browser_text')) . '</p>';
        $out .= '<ul>';
        $out .= '<li><a href="https://support.microsoft.com/fr-fr/microsoft-edge/supprimer-les-cookies-dans-microsoft-edge-63947406-40ac-c3b8-57b9-2a946a29ae09" target="_blank" rel="noopener">Microsoft Edge</a></li>';
        $out .= '<li><a href="https://support.apple.com/fr-fr/guide/safari/sfri11471/mac" target="_blank" rel="noopener">Safari</a></li>';
        $out .= '<li><a href="https://support.google.com/chrome/answer/95647?hl=fr" target="_blank" rel="noopener">Google Chrome</a></li>';
        $out .= '<li><a href="https://support.mozilla.org/fr/kb/activer-desactiver-cookies" target="_blank" rel="noopener">Mozilla Firefox</a></li>';
        $out .= '<li><a href="https://help.opera.com/fr/latest/web-preferences/#cookies" target="_blank" rel="noopener">Opera</a></li>';
        $out .= '</ul>';
        return $out;
    }

    private static function services_list($services)
    {
        if (!$services) return '';
        $en = self::get_lang() === 'en_US';
        $out = '<p>' . esc_html(self::t('cookies_services_intro')) . '</p><ul class="ccrgpd-services">';
        foreach ($services as $s) {
            $purpose = $en ? ($s['purpose_en'] ?? $s['purpose']) : $s['purpose'];
            $out .= '<li><strong>' . esc_html($s['label']) . '</strong> (' . esc_html($s['provider']) . ') : ' . esc_html($purpose);
            if (!empty($s['url'])) {
                $out .= ', <a href="' . esc_url($s['url']) . '" target="_blank" rel="noopener nofollow">' . esc_html($en ? 'privacy policy' : 'politique de confidentialité') . '</a>';
            }
            $out .= '</li>';
        }
        return $out . '</ul>';
    }

    private static function matomo_block()
    {
        $out = '<h3>' . esc_html(self::t('matomo_title')) . '</h3>';
        $out .= '<p>' . esc_html(self::t('matomo_exempt_text')) . '</p>';
        $optout = CCRGPD_Trackers::matomo_optout_html();
        if ($optout !== '') {
            $out .= '<p>' . esc_html(self::t('matomo_optout_text')) . '</p>' . $optout;
        } elseif ($e = get_option('client_email')) {
            $out .= '<p>' . sprintf(esc_html(self::t('matomo_optout_mail')), '<a href="mailto:' . esc_attr($e) . '">' . esc_html($e) . '</a>') . '</p>';
        }
        return $out;
    }

    // ==================== ACCESSIBILITÉ ====================

    /** [mention_accessibilite] : « Accessibilité : partiellement conforme », lien vers la déclaration */
    public static function mention_accessibilite($atts = [])
    {
        $a = shortcode_atts(['class' => ''], $atts, 'mention_accessibilite');
        $status = (string) get_option('ccrgpd_a11y_status', '');
        if ($status === '') return '';
        $text = sprintf(self::t('a11y_mention'), self::t('a11y_status_' . $status));
        $url = self::a11y_url();
        return $url
            ? '<a href="' . esc_url($url) . '"' . self::class_attr($a['class']) . '>' . esc_html($text) . '</a>'
            : '<span' . self::class_attr($a['class']) . '>' . esc_html($text) . '</span>';
    }

    /** [declaration_accessibilite titre="0"] */
    public static function declaration_accessibilite($atts = [])
    {
        $status = (string) get_option('ccrgpd_a11y_status', '');
        $n = self::editor_name();
        $u = home_url();
        $u_link = '<a href="' . esc_url($u) . '">' . esc_html(preg_replace('#^https?://#', '', untrailingslashit($u))) . '</a>';
        $ref = CCRGPD_Settings::get('ccrgpd_a11y_referentiel');
        $is_public = get_option('client_profile') === 'collectivite';
        $date = (string) get_option('ccrgpd_a11y_audit_date', '');
        $rate = (string) get_option('ccrgpd_a11y_rate', '');
        $auditor = trim((string) get_option('ccrgpd_a11y_auditor', ''));
        $issues = trim((string) get_option('ccrgpd_a11y_issues', ''));
        $derog = trim((string) get_option('ccrgpd_a11y_derogations', ''));
        $email = get_option('ccrgpd_a11y_contact_email') ?: get_option('client_email');
        $addr = get_option('client_address_siege') ?: get_option('client_address');

        self::enqueue_front_style();
        ob_start();

        if (self::show_title($atts)) {
            echo '<h1>' . esc_html(self::t('a11y_title')) . '</h1>';
        }
        echo '<div class="ccrgpd-section ccrgpd-section--a11y-intro"><p>';
        echo sprintf(esc_html(self::t('a11y_intro')), '<strong>' . esc_html($n) . '</strong>', $is_public ? esc_html(self::t('a11y_law')) : '', $u_link);
        echo '</p></div>';

        echo '<div class="ccrgpd-section ccrgpd-section--a11y-etat">';
        echo '<h2>' . esc_html(self::t('a11y_state_title')) . '</h2>';
        if ($status !== '') {
            echo '<p>' . sprintf(esc_html(self::t('a11y_state')), $u_link, '<strong>' . esc_html(self::t('a11y_status_' . $status)) . '</strong>', esc_html($ref));
            if ($status !== 'total' && ($issues !== '' || $derog !== '')) echo ' ' . esc_html(self::t('a11y_state_reason'));
            echo '</p>';
        }
        if ($date === '') {
            echo '<p>' . esc_html(self::t('a11y_no_audit')) . '</p>';
        }
        echo '</div>';

        if ($date !== '' && $rate !== '') {
            echo '<div class="ccrgpd-section ccrgpd-section--a11y-resultats">';
            echo '<h2>' . esc_html(self::t('a11y_results_title')) . '</h2>';
            echo '<p>' . esc_html(sprintf(self::t('a11y_results'), self::format_date($date), $auditor !== '' ? sprintf(self::t('a11y_by'), $auditor) : '', self::format_number($rate), $ref)) . '</p>';
            echo '</div>';
        }

        if ($issues !== '' || $derog !== '') {
            echo '<div class="ccrgpd-section ccrgpd-section--a11y-contenus">';
            if ($issues !== '') {
                echo '<h2>' . esc_html(self::t('a11y_issues_title')) . '</h2>' . self::lines_list($issues);
            }
            if ($derog !== '') {
                echo '<h3>' . esc_html(self::t('a11y_derogations_title')) . '</h3>' . self::lines_list($derog);
            }
            echo '</div>';
        }

        // Sans date d'audit : date de la dernière version de la déclaration (jamais dans le rendu d'empreinte)
        $established = $date;
        if ($established === '' && !CCRGPD_Versions::rendering() && ($ts = CCRGPD_Versions::date('accessibilite'))) {
            $established = wp_date('Y-m-d', $ts);
        }
        if ($established !== '') {
            echo '<div class="ccrgpd-section ccrgpd-section--a11y-etablissement">';
            echo '<h2>' . esc_html(self::t('a11y_established_title')) . '</h2>';
            echo '<p>' . esc_html(sprintf(self::t('a11y_established'), self::format_date($established))) . '</p>';
            echo '</div>';
        }

        echo '<div class="ccrgpd-section ccrgpd-section--a11y-contact">';
        echo '<h2>' . esc_html(self::t('a11y_contact_title')) . '</h2>';
        echo '<p>' . esc_html(self::t('a11y_contact')) . '</p><ul>';
        if ($email) {
            echo '<li>' . sprintf(self::t('rights_email'), '<a href="mailto:' . esc_attr($email) . '">' . esc_html($email) . '</a>') . '</li>';
        }
        if ($addr) {
            echo '<li>' . esc_html(self::t('rights_mail')) . ' <strong>' . esc_html($n) . '</strong>, ' . esc_html(self::inline_address($addr)) . '</li>';
        }
        echo '</ul></div>';

        if ($is_public) {
            echo '<div class="ccrgpd-section ccrgpd-section--a11y-recours">';
            echo '<h2>' . esc_html(self::t('a11y_recourse_title')) . '</h2>';
            echo '<p>' . esc_html(self::t('a11y_recourse')) . '</p><ul>';
            echo '<li><a href="https://formulaire.defenseurdesdroits.fr/" target="_blank" rel="noopener">' . esc_html(self::t('a11y_recourse_form')) . '</a></li>';
            echo '<li><a href="https://www.defenseurdesdroits.fr/" target="_blank" rel="noopener">' . esc_html(self::t('a11y_recourse_delegate')) . '</a></li>';
            echo '<li>' . esc_html(self::t('a11y_recourse_mail')) . '</li>';
            echo '</ul>';
            $scheme = (string) get_option('ccrgpd_a11y_scheme_url', '');
            if ($scheme !== '') {
                echo '<p>' . sprintf(esc_html(self::t('a11y_scheme')), '<a href="' . esc_url($scheme) . '">' . esc_html($scheme) . '</a>') . '</p>';
            }
            echo '</div>';
        }

        return ob_get_clean();
    }

    public static function a11y_url()
    {
        $id = (int) get_option('ccrgpd_a11y_page', 0);
        if ($id && get_post_status($id) === 'publish') {
            return get_permalink($id);
        }
        $found = CCRGPD_Tools::find_page('declaration_accessibilite');
        return $found ? get_permalink($found) : '';
    }

    private static function lines_list($text)
    {
        $lines = array_filter(array_map('trim', preg_split('/\R/u', $text)));
        $out = '<ul>';
        foreach ($lines as $l) {
            $out .= '<li>' . esc_html(preg_replace('/^[\-\*\x{2022}\s]+/u', '', $l)) . '</li>';
        }
        return $out . '</ul>';
    }

    // ==================== HELPERS ====================

    /** Nom de l'éditeur : raison sociale, sinon nom du site */
    public static function editor_name()
    {
        return get_option('client_raison_sociale') ?: get_bloginfo('name');
    }

    /** Hébergeur effectif */
    public static function host()
    {
        $mode = CCRGPD_Settings::get('ccrgpd_host_mode');
        if ($mode === 'custom') {
            return [
                'mode' => 'custom',
                'name' => (string) get_option('ccrgpd_host_name', ''),
                'address' => (string) get_option('ccrgpd_host_address', ''),
                'tel' => (string) get_option('ccrgpd_host_tel', ''),
                'url' => (string) get_option('ccrgpd_host_url', ''),
                'country' => 'FR',
            ];
        }
        $h = CCRGPD_Constants::HOSTS[$mode] ?? CCRGPD_Constants::HOSTS['matrys'];
        $h['mode'] = isset(CCRGPD_Constants::HOSTS[$mode]) ? $mode : 'matrys';
        // Mode MATRYS mais le domaine pointe ailleurs : on ne publie pas MATRYS comme hébergeur
        if ($h['mode'] === 'matrys' && CCRGPD_Hosting::is_external()) {
            return [
                'mode' => 'matrys',
                'missing' => true,
                'name' => '',
                'address' => '',
                'tel' => '',
                'url' => '',
                'country' => 'FR',
            ];
        }
        return $h;
    }

    /** L'hébergeur est-il l'agence affichée en « Réalisation » ? (un seul bloc « Réalisation et hébergement ») */
    public static function host_is_agency($host)
    {
        return $host['mode'] === 'matrys' && empty($host['missing'])
            && CCRGPD_Settings::same($host['name'], CCRGPD_Settings::get('matrys_name'))
            && CCRGPD_Settings::same($host['tel'], CCRGPD_Settings::get('matrys_tel'));
    }

    private static function host_block($h)
    {
        if (!empty($h['missing'])) {
            return '<div class="ccrgpd-host ccrgpd-host--missing"><em>' . esc_html(self::t('ml_host_missing')) . '</em></div>';
        }
        $out = '<div class="ccrgpd-host"><strong>' . esc_html($h['name']) . '</strong>';
        if (!empty($h['address'])) $out .= '<br>' . nl2br(esc_html(trim($h['address'])));
        if (!empty($h['tel'])) $out .= '<br>' . self::t('tel') . ' : ' . esc_html($h['tel']);
        if (!empty($h['url'])) $out .= '<br><a href="' . esc_url($h['url']) . '" target="_blank" rel="noopener nofollow">' . esc_html(preg_replace('#^https?://#', '', untrailingslashit($h['url']))) . '</a>';
        return $out . '</div>';
    }

    /** Médiateur de la consommation (si clientèle de particuliers et médiateur renseigné) */
    public static function mediator()
    {
        $name = trim((string) get_option('client_mediateur_name', ''));
        if (!get_option('client_b2c') || $name === '') return null;
        return [
            'name' => $name,
            'address' => trim((string) get_option('client_mediateur_address', '')),
            'url' => trim((string) get_option('client_mediateur_url', '')),
            'delai' => (bool) get_option('client_mediateur_delai'),
            'sante' => (bool) get_option('client_mediateur_sante'),
        ];
    }

    /** Texte de la médiation, coordonnées du médiateur et précisions cochées dans l'onglet Juridique */
    private static function mediation_html($m)
    {
        $out = '<p>' . esc_html(self::t(!empty($m['delai']) ? 'ml_mediation_text_delai' : 'ml_mediation_text')) . '</p>';
        $out .= self::mediator_block($m);
        $out .= '<p>' . esc_html(self::t('ml_mediation_un_an')) . '</p>';
        if (!empty($m['sante'])) {
            $out .= '<p>' . esc_html(self::t('ml_mediation_sante')) . '</p>';
        }
        return $out;
    }

    private static function mediator_block($m)
    {
        $out = '<p class="ccrgpd-mediateur"><strong>' . esc_html($m['name']) . '</strong>';
        if ($m['address'] !== '') $out .= '<br>' . nl2br(esc_html($m['address']));
        if ($m['url'] !== '') $out .= '<br><a href="' . esc_url($m['url']) . '" target="_blank" rel="noopener">' . esc_html(preg_replace('#^https?://#', '', untrailingslashit($m['url']))) . '</a>';
        return $out . '</p>';
    }

    /** URL de la politique : page de confidentialité WordPress, sinon page qui porte le shortcode */
    public static function privacy_url()
    {
        $url = get_privacy_policy_url();
        if ($url) return $url;
        $found = CCRGPD_Tools::find_page('politique_confidentialite');
        return $found ? get_permalink($found) : '';
    }

    /**
     * Ligne « Dernière mise à jour » : date de la dernière modification réelle du texte (CCRGPD_Versions).
     * Absente du rendu qui sert à calculer l'empreinte, sinon chaque nouvelle date créerait une nouvelle version.
     */
    public static function updated_line($doc = 'politique')
    {
        if (CCRGPD_Versions::rendering()) return '';
        $ts = CCRGPD_Versions::date($doc);
        if (!$ts) return '';
        return '<p class="ccrgpd-updated"><em>' . esc_html(sprintf(self::t('updated'), self::format_date(wp_date('Y-m-d', $ts)))) . '</em></p>';
    }

    /** Date AAAA-MM-JJ au format long de la langue (« 9 décembre 2026 ») */
    public static function format_date($ymd)
    {
        $ts = strtotime($ymd . ' 12:00:00');
        if (!$ts) return $ymd;
        if (self::get_lang() === 'en_US') {
            return gmdate('F j, Y', $ts);
        }
        $months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
        $d = (int) gmdate('j', $ts);
        return ($d === 1 ? '1er' : $d) . ' ' . $months[(int) gmdate('n', $ts) - 1] . ' ' . gmdate('Y', $ts);
    }

    private static function format_number($n)
    {
        $f = (float) $n;
        $s = floor($f) == $f ? (string) (int) $f : rtrim(rtrim(number_format($f, 2, '.', ''), '0'), '.');
        return self::get_lang() === 'en_US' ? $s : str_replace('.', ',', $s);
    }

    public static function legal_basis_label($key)
    {
        $t = self::t('lb_' . $key);
        if ($t !== 'lb_' . $key) return $t;
        return CCRGPD_Constants::LEGAL_BASIS[$key] ?? '-';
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
     * Le site dépose-t-il des traceurs soumis à consentement ? (compatibilité, voir CCRGPD_Trackers)
     */
    public static function has_trackers()
    {
        return CCRGPD_Trackers::has_trackers();
    }

    /**
     * Texte de la section Cookies quand aucun traceur n'est détecté ni déclaré.
     * Avec Turnstile, la phrase « rien n'est lu sur votre terminal » serait fausse : variante dédiée.
     */
    public static function cookies_none_text($has_turnstile = null)
    {
        $has_turnstile = $has_turnstile ?? self::has_turnstile();
        return self::t($has_turnstile ? 'cookies_none_text_antibot' : 'cookies_none_text');
    }

    /** Texte quand la seule mesure d'audience est Matomo exempté */
    public static function exempt_only_text($has_turnstile = null)
    {
        $has_turnstile = $has_turnstile ?? self::has_turnstile();
        return self::t('cookies_exempt_only') . ($has_turnstile ? ' ' . self::t('cookies_antibot_sentence') : '') . ' ' . self::t('cookies_admin_sentence');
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
        wp_add_inline_style('ccrgpd-front', '.ccrgpd-section :is(p, li) a{text-decoration:underline;text-underline-offset:.18em}.ccrgpd-cookie-preferences{cursor:pointer}');
    }

    /** [mentions_legales titre="0"] ou title="0" : pas de H1 (le thème affiche déjà le titre de la page) */
    private static function show_title($atts)
    {
        $atts = (array) $atts;
        $v = $atts['titre'] ?? ($atts['title'] ?? '1');
        return self::truthy($v);
    }

    private static function truthy($v)
    {
        return !in_array(strtolower(trim((string) $v)), ['0', 'false', 'non', 'no', 'off', ''], true);
    }

    private static function class_attr($class)
    {
        $class = trim((string) $class);
        return $class !== '' ? ' class="' . esc_attr($class) . '"' : '';
    }

    private static function external_link($url, $label, $class)
    {
        return '<a href="' . esc_url($url) . '"' . self::class_attr($class) . ' target="_blank" rel="noopener" aria-label="' . esc_attr($label . ' ' . self::t('new_tab')) . '">' . esc_html($label) . '</a>';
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

    public static function get_forms()
    {
        if (!class_exists('Forminator_API')) return [];

        $forms = [];
        $all = Forminator_API::get_forms(null, 1, 100, 'publish');
        if (empty($all) || is_wp_error($all)) return [];

        foreach ($all as $formSummary) {
            $fields = [];
            $formId = $formSummary->id;

            // Récupérer le formulaire complet pour avoir accès à raw['field_label']
            $form = Forminator_API::get_form($formId);
            if (!$form || is_wp_error($form) || empty($form->fields)) {
                continue;
            }

            foreach ($form->fields as $field) {
                $type = $field->type ?? ($field->raw['type'] ?? 'text');

                // Forminator stocke le libellé dans raw['field_label']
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

                // Champs composés (name, address) avec sous-libellés
                if ($type === 'name') {
                    $raw = $field->raw ?? [];
                    if (!empty($raw['fname']) || !empty($raw['fname_label'])) {
                        $fields[] = ['type' => 'name', 'label' => $raw['fname_label'] ?? 'Prénom'];
                    }
                    if (!empty($raw['lname']) || !empty($raw['lname_label'])) {
                        $fields[] = ['type' => 'name', 'label' => $raw['lname_label'] ?? 'Nom de famille'];
                    }
                    if (empty($raw['fname']) && empty($raw['lname']) && empty($raw['fname_label']) && empty($raw['lname_label'])) {
                        $fields[] = ['type' => 'name', 'label' => $label];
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

            $analysis = CCRGPD_Form_Analyzer::analyze($fields);

            $forms['forminator_' . $formId] = [
                'name' => $form->settings['formName'] ?? ($form->name ?? 'Formulaire #' . $formId),
                'fields' => $fields,
                'analysis' => $analysis,
                'plugin' => 'Forminator',
                'form_id' => (int) $formId,
                'privacy' => CCRGPD_Forminator_Privacy::for_form((int) $formId, $form->settings ?? []),
                'turnstile' => CCRGPD_Forminator_Privacy::uses_turnstile($form->fields),
                'has_consent' => CCRGPD_Form_Analyzer::hasConsentField($fields),
            ];
        }
        return $forms;
    }

    /**
     * Récupère les formulaires SureForms
     */
    public static function get_sureforms()
    {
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

            $extractFields = function ($blocks) use (&$extractFields, &$fields) {
                foreach ($blocks as $block) {
                    if (strpos($block['blockName'] ?? '', 'srfm/') === 0) {
                        $type = str_replace('srfm/', '', $block['blockName']);
                        $attrs = $block['attrs'] ?? [];
                        $label = $attrs['label'] ?? $attrs['fieldLabel'] ?? $attrs['placeholder'] ?? '';
                        $fields[] = [
                            'type' => $type,
                            'label' => $label,
                        ];
                    }
                    if (!empty($block['innerBlocks'])) {
                        $extractFields($block['innerBlocks']);
                    }
                }
            };

            $extractFields($blocks);

            $forms['sureforms_' . $form->ID] = [
                'name' => $form->post_title ?: 'Formulaire #' . $form->ID,
                'fields' => $fields,
                'analysis' => CCRGPD_Form_Analyzer::analyze($fields),
                'plugin' => 'SureForms',
                'form_id' => (int) $form->ID,
                'has_consent' => CCRGPD_Form_Analyzer::hasConsentField($fields),
            ];
        }
        return $forms;
    }

    /**
     * Tous les formulaires (Forminator + SureForms), calculés une fois par requête
     */
    public static function get_all_forms()
    {
        if (self::$forms_cache === null) {
            self::$forms_cache = array_merge(self::get_forms(), self::get_sureforms());
        }
        return self::$forms_cache;
    }

    public static function reset_forms_cache()
    {
        self::$forms_cache = null;
    }
}
