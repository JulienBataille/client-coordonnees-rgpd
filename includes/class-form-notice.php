<?php
/**
 * Mention d'information sous un formulaire (première couche RGPD), générée depuis la même configuration
 * que la politique de confidentialité : [rgpd_form id="forminator_12"], ou injection automatique sous le
 * formulaire (shortcode Forminator / SureForms et blocs correspondants) quand l'option est cochée.
 */
defined('ABSPATH') || exit;

class CCRGPD_Form_Notice
{
    private static $injected = [];

    public static function register()
    {
        add_filter('do_shortcode_tag', [__CLASS__, 'after_shortcode'], 20, 3);
        add_filter('render_block', [__CLASS__, 'after_block'], 20, 2);
    }

    /** « 12 » → forminator_12 ; forminator_12 et sureforms_34 inchangés */
    public static function normalize_id($id)
    {
        $id = trim((string) $id);
        if (preg_match('/^\d+$/', $id)) {
            return 'forminator_' . $id;
        }
        return preg_match('/^(forminator|sureforms)_\d+$/', $id) ? $id : '';
    }

    public static function render($id)
    {
        $key = self::normalize_id($id);
        $forms = CCRGPD_Shortcodes::get_all_forms();
        if ($key === '' || !isset($forms[$key])) {
            return '';
        }
        $f = $forms[$key];
        $rgpd = get_option('rgpd_settings', []);
        $config = $rgpd['forms'][$key] ?? [];
        $s = CCRGPD_Form_Analyzer::getSuggestions($f['name']);

        $purpose = ($config['purpose'] ?? '') ?: $s['purpose'];
        if ($purpose === '') {
            return '';
        }
        $basis = $config['legal_basis'] ?? $s['legal_basis'];
        $retention = CCRGPD_Retention::resolve($f, $config);
        $recipients = trim((string) ($config['recipients'] ?? '')) ?: CCRGPD_Shortcodes::t('notice_default_recipients');
        $email = sanitize_email((string) get_option('client_email'));

        $text = sprintf(
            esc_html(CCRGPD_Shortcodes::t('notice_text')),
            '<strong>' . esc_html(CCRGPD_Shortcodes::editor_name()) . '</strong>',
            esc_html(self::lcfirst($purpose)),
            esc_html(self::lcfirst(CCRGPD_Shortcodes::legal_basis_label($basis))),
            esc_html(self::retention_phrase($retention)),
            esc_html($recipients)
        );
        if ($email) {
            $text .= ' ' . sprintf(esc_html(CCRGPD_Shortcodes::t('notice_rights')), '<a href="mailto:' . antispambot($email) . '">' . antispambot($email) . '</a>');
        }
        if ($basis === 'consent') {
            $text .= ' ' . esc_html(CCRGPD_Shortcodes::t('notice_withdraw'));
        }
        $privacy = CCRGPD_Shortcodes::privacy_url();
        if ($privacy) {
            $text .= ' ' . sprintf(esc_html(CCRGPD_Shortcodes::t('notice_more')), '<a href="' . esc_url($privacy) . '">' . esc_html(CCRGPD_Shortcodes::t('ml_privacy_page')) . '</a>');
        }
        return '<p class="ccrgpd-form-notice"><small>' . $text . '</small></p>';
    }

    /** « pendant 3 ans », « jusqu'à votre désinscription »... */
    private static function retention_phrase($retention)
    {
        $special = CCRGPD_Shortcodes::t('notice_rt_' . $retention['key']);
        if ($special !== 'notice_rt_' . $retention['key']) {
            return $special;
        }
        $label = (string) $retention['label'];
        if (preg_match('/^\d/', $label)) {
            return sprintf(CCRGPD_Shortcodes::t('notice_during'), $label);
        }
        return self::lcfirst($label);
    }

    private static function lcfirst($s)
    {
        $s = trim((string) $s);
        if ($s === '') return '';
        // Pas de minuscule sur un sigle (« RGPD », « CNIL »)
        if (preg_match('/^\p{Lu}{2}/u', $s)) return $s;
        return mb_strtolower(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }

    private static function wants_notice($key)
    {
        if ($key === '' || isset(self::$injected[$key]) || is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return false;
        }
        $rgpd = get_option('rgpd_settings', []);
        return !empty($rgpd['forms'][$key]['notice']) && CCRGPD_Shortcodes::is_form_enabled($rgpd, $key);
    }

    public static function after_shortcode($output, $tag, $attr)
    {
        if (!in_array($tag, ['forminator_form', 'sureforms'], true) || !is_array($attr) || empty($attr['id'])) {
            return $output;
        }
        $key = ($tag === 'sureforms' ? 'sureforms_' : 'forminator_') . (int) $attr['id'];
        return self::append($output, $key);
    }

    public static function after_block($content, $block)
    {
        $name = $block['blockName'] ?? '';
        if ($name === 'forminator/forms' && !empty($block['attrs']['module_id'])) {
            return self::append($content, 'forminator_' . (int) $block['attrs']['module_id']);
        }
        if ($name === 'srfm/form' && !empty($block['attrs']['id'])) {
            return self::append($content, 'sureforms_' . (int) $block['attrs']['id']);
        }
        return $content;
    }

    private static function append($output, $key)
    {
        if (!self::wants_notice($key)) {
            return $output;
        }
        $notice = self::render($key);
        if ($notice === '') {
            return $output;
        }
        self::$injected[$key] = true;
        return $output . $notice;
    }
}
