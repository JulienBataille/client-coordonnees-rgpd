<?php
/**
 * Où chaque formulaire est-il intégré ? (shortcodes et blocs Forminator / SureForms dans les contenus,
 * mises en page Astra, widgets). Un formulaire publié mais intégré nulle part n'a pas à figurer
 * dans la politique de confidentialité : l'onglet RGPD le signale.
 */
defined('ABSPATH') || exit;

class CCRGPD_Form_Usage
{
    public const TRANSIENT = 'ccrgpd_form_usage';

    private const SCANNED_OPTIONS = ['widget_block', 'widget_text', 'widget_custom_html', 'astra-settings'];

    /**
     * @return array ['forminator_12' => [['id' => 5, 'title' => 'Contact', 'type' => 'page'], ...], ...]
     */
    public static function map($refresh = false)
    {
        $cached = $refresh ? false : get_transient(self::TRANSIENT);
        if (is_array($cached)) {
            return $cached;
        }
        global $wpdb;
        $rows = $wpdb->get_results(
            "SELECT ID, post_type, post_title, post_content FROM {$wpdb->posts}
             WHERE post_status IN ('publish','private','future')
             AND post_type NOT IN ('revision','nav_menu_item','customize_changeset','oembed_cache','forminator_forms','sureforms_form')
             AND (post_content LIKE '%forminator%' OR post_content LIKE '%sureforms%' OR post_content LIKE '%srfm/form%')
             LIMIT 1000"
        );
        $map = [];
        foreach ((array) $rows as $row) {
            foreach (self::ids_in((string) $row->post_content) as $key) {
                $map[$key][] = ['id' => (int) $row->ID, 'title' => $row->post_title ?: '(sans titre)', 'type' => $row->post_type];
            }
        }
        foreach (self::SCANNED_OPTIONS as $option) {
            $value = get_option($option);
            if (!$value) continue;
            $text = is_string($value) ? $value : (string) wp_json_encode($value, JSON_UNESCAPED_SLASHES);
            foreach (self::ids_in($text) as $key) {
                $map[$key][] = ['id' => 0, 'title' => 'Réglage « ' . $option . ' »', 'type' => 'option'];
            }
        }
        set_transient(self::TRANSIENT, $map, 12 * HOUR_IN_SECONDS);
        return $map;
    }

    /** Identifiants de formulaires présents dans un contenu */
    public static function ids_in($text)
    {
        $text = str_replace(['\\"', '\\/'], ['"', '/'], $text);
        $keys = [];
        if (preg_match_all('/\[forminator_form[^\]]*\bid\s*=\s*["\']?(\d+)/i', $text, $m)) {
            foreach ($m[1] as $id) $keys[] = 'forminator_' . (int) $id;
        }
        if (preg_match_all('/wp:forminator\/forms\s+\{[^}]*"module_id"\s*:\s*"?(\d+)/i', $text, $m)) {
            foreach ($m[1] as $id) $keys[] = 'forminator_' . (int) $id;
        }
        if (preg_match_all('/\[sureforms[^\]]*\bid\s*=\s*["\']?(\d+)/i', $text, $m)) {
            foreach ($m[1] as $id) $keys[] = 'sureforms_' . (int) $id;
        }
        if (preg_match_all('/wp:srfm\/form\s+\{[^}]*"id"\s*:\s*"?(\d+)/i', $text, $m)) {
            foreach ($m[1] as $id) $keys[] = 'sureforms_' . (int) $id;
        }
        return array_values(array_unique($keys));
    }

    public static function where($form_key)
    {
        $map = self::map();
        return $map[$form_key] ?? [];
    }

    public static function flush_cache()
    {
        delete_transient(self::TRANSIENT);
    }
}
