<?php
/**
 * Registre des réglages du plugin : type, nettoyage, groupe.
 *
 * Le nettoyage est branché sur sanitize_option_{option} dès l'init (et pas seulement sur admin_init
 * comme le ferait register_setting) : il s'applique aussi aux écritures par MCP, REST, WP-CLI ou import.
 *
 * Attention : options.php met à null toute option d'un groupe absente du POST. Chaque option du groupe
 * principal doit donc avoir son champ dans le formulaire principal de l'écran de réglages.
 */
defined('ABSPATH') || exit;

class CCRGPD_Settings
{
    public const MAIN = [
        // Coordonnées
        'client_email' => 'email',
        'client_tel' => 'text',
        'client_country' => 'country',
        'client_tel2' => 'text',
        'client_tel2_label' => 'text',
        'client_address' => 'textarea',
        'client_horaires' => 'hours',
        'client_horaires_note' => 'text',
        'client_gbp_url' => 'url',
        'client_gbp_place_id' => 'place_id',
        // Juridique
        'client_profile' => 'profile',
        'client_b2c' => 'bool',
        'client_raison_sociale' => 'text',
        'client_address_siege' => 'textarea',
        'client_responsable' => 'text',
        'client_responsable_titre' => 'responsable_titre',
        'client_forme_juridique' => 'forme',
        'client_forme_juridique_autre' => 'text',
        'client_capital' => 'text',
        'client_siret' => 'text',
        'client_siren' => 'text',
        'client_rcs' => 'text',
        'client_tva' => 'text',
        'client_rna' => 'text',
        'client_mediateur_name' => 'text',
        'client_mediateur_address' => 'textarea',
        'client_mediateur_url' => 'url',
        'client_mediateur_delai' => 'bool',
        'client_mediateur_sante' => 'bool',
        'client_dpo_name' => 'text',
        'client_dpo_email' => 'email',
        'client_dpo_address' => 'textarea',
        'client_profession_title' => 'text',
        'client_profession_pays' => 'text',
        'client_profession_ordre' => 'text',
        'client_profession_regles' => 'text',
        'client_credits' => 'textarea',
        // Agence (surcharge des constantes) et hébergeur
        'matrys_name' => 'agency_text',
        'matrys_url' => 'agency_url',
        'matrys_address' => 'agency_textarea',
        'matrys_tel' => 'agency_text',
        'matrys_country' => 'agency_country',
        'ccrgpd_host_mode' => 'host_mode',
        'ccrgpd_host_name' => 'text',
        'ccrgpd_host_address' => 'textarea',
        'ccrgpd_host_tel' => 'text',
        'ccrgpd_host_url' => 'url',
        // Cookies et traceurs
        'ccrgpd_trackers' => 'trackers',
        'ccrgpd_matomo_mode' => 'matomo_mode',
        'ccrgpd_matomo_url' => 'url',
        'ccrgpd_consent_mode' => 'consent_mode',
        'ccrgpd_trackers_verified' => 'verified',
        // Accessibilité
        'ccrgpd_a11y_status' => 'a11y_status',
        'ccrgpd_a11y_rate' => 'percent',
        'ccrgpd_a11y_audit_date' => 'date',
        'ccrgpd_a11y_auditor' => 'text',
        'ccrgpd_a11y_referentiel' => 'text',
        'ccrgpd_a11y_issues' => 'textarea',
        'ccrgpd_a11y_derogations' => 'textarea',
        'ccrgpd_a11y_contact_email' => 'email',
        'ccrgpd_a11y_scheme_url' => 'url',
        'ccrgpd_a11y_page' => 'int',
    ];

    /** Valeurs par défaut à la lecture (jamais écrites en base) */
    public const DEFAULTS = [
        'client_country' => 'FR',
        'ccrgpd_host_mode' => 'matrys',
        'ccrgpd_consent_mode' => 'basic',
        'ccrgpd_a11y_referentiel' => 'RGAA 4.1.2',
        'client_profession_pays' => 'France',
    ];

    /** Options exportées en plus du groupe principal */
    public const EXTRA_EXPORT = ['rgpd_settings', 'ccrgpd_seopress'];

    public static function register_sanitizers()
    {
        foreach (self::MAIN as $option => $type) {
            add_filter('sanitize_option_' . $option, function ($value) use ($type, $option) {
                return CCRGPD_Settings::sanitize($type, $value, $option);
            });
        }
        add_filter('sanitize_option_rgpd_settings', [CCRGPD_Admin::class, 'sanitize_rgpd']);
    }

    /** Lecture avec valeur par défaut (constantes de l'agence comprises) */
    public static function get($option)
    {
        $value = get_option($option, null);
        if ($value !== null && $value !== false && $value !== '' && $value !== []) {
            return $value;
        }
        if (isset(CCRGPD_Constants::DEFAULT_OPTIONS[$option])) {
            return CCRGPD_Constants::DEFAULT_OPTIONS[$option];
        }
        return self::DEFAULTS[$option] ?? (in_array(self::MAIN[$option] ?? '', ['hours', 'trackers'], true) ? [] : '');
    }

    public static function sanitize($type, $value, $option = '')
    {
        switch ($type) {
            case 'text':
                return sanitize_text_field((string) $value);
            case 'textarea':
                return self::textarea($value);
            case 'email':
                return sanitize_email((string) $value);
            case 'url':
                $value = trim((string) $value);
                return $value === '' ? '' : esc_url_raw($value);
            case 'verified':
                // '1' : vérifié dans le navigateur ; 'migration' : situation 5.x conservée au passage en 6.0, pas encore relue
                return in_array((string) $value, ['1', 'migration'], true) ? (string) $value : '';
            case 'bool':
                return (!empty($value) && $value !== '0') ? '1' : '';
            case 'int':
                return $value === '' || $value === null ? '' : (string) absint($value);
            case 'percent':
                $value = str_replace(',', '.', trim((string) $value));
                if ($value === '' || !is_numeric($value)) return '';
                return (string) round(min(100, max(0, (float) $value)), 2);
            case 'date':
                $value = trim((string) $value);
                return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
            case 'place_id':
                return preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $value);
            case 'country':
                return isset(CCRGPD_Constants::COUNTRIES[$value]) ? $value : 'FR';
            case 'profile':
                return isset(CCRGPD_Constants::PROFILES[$value]) ? (string) $value : '';
            case 'responsable_titre':
                return isset(CCRGPD_Constants::RESPONSABLE_TITRES[$value]) ? (string) $value : '';
            case 'forme':
                return isset(CCRGPD_Constants::FORMES_JURIDIQUES[$value]) ? (string) $value : '';
            case 'host_mode':
                return isset(CCRGPD_Constants::HOSTS[$value]) ? $value : 'matrys';
            case 'a11y_status':
                return isset(CCRGPD_Constants::ACCESSIBILITY_STATUS[$value]) ? (string) $value : '';
            case 'matomo_mode':
                return in_array($value, ['exempt', 'consent'], true) ? $value : '';
            case 'consent_mode':
                return in_array($value, ['basic', 'advanced'], true) ? $value : 'basic';
            case 'trackers':
                return array_values(array_intersect(array_keys(CCRGPD_Trackers::CATALOG), array_map('strval', (array) $value)));
            case 'hours':
                return CCRGPD_Hours::sanitize($value);
            // Agence : seule une valeur différente des constantes est stockée
            case 'agency_text':
            case 'agency_textarea':
            case 'agency_url':
            case 'agency_country':
                $clean = $type === 'agency_textarea' ? self::textarea($value)
                    : ($type === 'agency_url' ? esc_url_raw(trim((string) $value))
                    : ($type === 'agency_country' ? (isset(CCRGPD_Constants::COUNTRIES[$value]) ? $value : '') : sanitize_text_field((string) $value)));
                $default = CCRGPD_Constants::DEFAULT_OPTIONS[$option] ?? null;
                return ($default !== null && self::same($clean, $default)) ? '' : $clean;
        }
        return is_scalar($value) ? sanitize_text_field((string) $value) : '';
    }

    /** Texte multiligne : fins de ligne Unix, lignes nettoyées */
    public static function textarea($value)
    {
        $value = str_replace(["\r\n", "\r"], "\n", (string) $value);
        return sanitize_textarea_field($value);
    }

    /** Comparaison insensible aux fins de ligne et aux espaces de bord */
    public static function same($a, $b)
    {
        $norm = function ($s) { return trim(str_replace(["\r\n", "\r"], "\n", (string) $s)); };
        return $norm($a) === $norm($b);
    }

    /** Toutes les options gérées (export, liste blanche, purge) */
    public static function all_options()
    {
        return array_merge(array_keys(self::MAIN), self::EXTRA_EXPORT);
    }
}
