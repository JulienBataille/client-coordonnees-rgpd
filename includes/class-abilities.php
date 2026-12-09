<?php
/**
 * Exposition de l'état de conformité pour l'audit du parc :
 * - ability ccrgpd/status (Abilities API, WordPress 6.9+) : MCP via le MCP Adapter, REST via
 *   GET /wp-json/wp-abilities/v1/abilities/ccrgpd/status/run (readonly => GET) ;
 * - route REST GET /wp-json/ccrgpd/v1/status pour les sites sans Abilities API.
 * Lecture seule, réservée aux administrateurs (manage_options).
 */
defined('ABSPATH') || exit;

class CCRGPD_Abilities
{
    public const CATEGORY = 'ccrgpd';

    public static function register()
    {
        add_action('wp_abilities_api_categories_init', [__CLASS__, 'register_category']);
        add_action('wp_abilities_api_init', [__CLASS__, 'register_abilities']);
        add_action('rest_api_init', [__CLASS__, 'register_rest']);
    }

    public static function can()
    {
        return current_user_can('manage_options');
    }

    public static function register_category()
    {
        if (!function_exists('wp_register_ability_category')) return;
        wp_register_ability_category(self::CATEGORY, [
            'label' => 'Coordonnées & RGPD',
            'description' => 'État de conformité du site : mentions légales, politique de confidentialité, traceurs, formulaires, accessibilité.',
        ]);
    }

    public static function register_abilities()
    {
        if (!function_exists('wp_register_ability')) return;
        wp_register_ability('ccrgpd/status', [
            'label' => 'État de conformité Coordonnées & RGPD',
            'description' => 'Contrôles de conformité du site (erreurs, avertissements, informations), pages légales, traceurs détectés ou déclarés, résultat du dernier scan (pages, conteneurs GTM, domaines tiers), formulaires et leur base légale, sous-traitants. Option scan : relance le scan avant de répondre.',
            'category' => self::CATEGORY,
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'refresh' => ['type' => 'boolean', 'description' => 'Relancer les détections (traceurs, intégration des formulaires) au lieu de lire le cache de 12 h.', 'default' => false],
                    'scan' => ['type' => 'boolean', 'description' => 'Lancer un scan des pages et du conteneur GTM avant de répondre (jusqu\'à 40 s).', 'default' => false],
                ],
                'additionalProperties' => false,
                'default' => [],
            ],
            'output_schema' => ['type' => 'object'],
            'execute_callback' => [__CLASS__, 'execute'],
            'permission_callback' => [__CLASS__, 'can'],
            'meta' => [
                'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true, 'openWorldHint' => false],
                'show_in_rest' => true,
                'mcp' => ['public' => true],
            ],
        ]);
    }

    public static function execute($input = [])
    {
        if (!empty($input['scan']) && filter_var($input['scan'], FILTER_VALIDATE_BOOLEAN)) {
            CCRGPD_Scanner::run(40, 'mcp');
        }
        if (!empty($input['refresh']) && filter_var($input['refresh'], FILTER_VALIDATE_BOOLEAN)) {
            CCRGPD_Trackers::flush_cache();
            CCRGPD_Form_Usage::flush_cache();
        }
        return CCRGPD_Checks::status();
    }

    public static function register_rest()
    {
        register_rest_route('ccrgpd/v1', '/status', [
            'methods' => 'GET',
            'callback' => function (WP_REST_Request $r) {
                return rest_ensure_response(self::execute(['refresh' => $r->get_param('refresh'), 'scan' => $r->get_param('scan')]));
            },
            'permission_callback' => [__CLASS__, 'can'],
            'args' => ['refresh' => ['type' => 'boolean', 'default' => false], 'scan' => ['type' => 'boolean', 'default' => false]],
        ]);
    }
}
