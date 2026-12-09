<?php
/**
 * Plugin Name: Coordonnées & RGPD - By MATRYS
 * Plugin URI: https://github.com/JulienBataille/client-coordonnees-rgpd
 * Description: Coordonnées client/agence, mentions légales, politique de confidentialité, déclaration d'accessibilité et contrôles de conformité (LCEN, RGPD, Code de la consommation).
 * Version: 5.1.0
 * Author: MATRYS - Julien Bataillé
 * Author URI: https://matrys.fr
 * Text Domain: client-coordonnees
 * Requires at least: 5.3
 * Requires PHP: 7.4
 * GitHub Plugin URI: JulienBataille/client-coordonnees-rgpd
 */

defined('ABSPATH') || exit;

define('CCRGPD_VERSION', '5.1.0');
define('CCRGPD_PATH', plugin_dir_path(__FILE__));
define('CCRGPD_URL', plugin_dir_url(__FILE__));

require_once CCRGPD_PATH . 'includes/constants.php';
require_once CCRGPD_PATH . 'includes/class-matrys-github-updater.php';
require_once CCRGPD_PATH . 'includes/class-settings.php';
require_once CCRGPD_PATH . 'includes/class-phone.php';
require_once CCRGPD_PATH . 'includes/class-hours.php';
require_once CCRGPD_PATH . 'includes/class-api-entreprises.php';
require_once CCRGPD_PATH . 'includes/class-form-analyzer.php';
require_once CCRGPD_PATH . 'includes/class-forminator-privacy.php';
require_once CCRGPD_PATH . 'includes/class-retention.php';
require_once CCRGPD_PATH . 'includes/class-form-usage.php';
require_once CCRGPD_PATH . 'includes/class-trackers.php';
require_once CCRGPD_PATH . 'includes/class-processors.php';
require_once CCRGPD_PATH . 'includes/class-scanner.php';
require_once CCRGPD_PATH . 'includes/class-wpconsent.php';
require_once CCRGPD_PATH . 'includes/class-versions.php';
require_once CCRGPD_PATH . 'includes/class-hosting.php';
require_once CCRGPD_PATH . 'includes/class-seopress.php';
require_once CCRGPD_PATH . 'includes/class-shortcodes.php';
require_once CCRGPD_PATH . 'includes/class-form-notice.php';
require_once CCRGPD_PATH . 'includes/class-tools.php';
require_once CCRGPD_PATH . 'includes/class-checks.php';
require_once CCRGPD_PATH . 'includes/class-abilities.php';
require_once CCRGPD_PATH . 'includes/class-admin.php';
require_once CCRGPD_PATH . 'includes/class-plugin.php';

// GitHub Updater
if (class_exists('MATRYS_GitHub_Updater')) {
    new MATRYS_GitHub_Updater(__FILE__, 'JulienBataille', 'client-coordonnees-rgpd');
}

// Init
add_action('plugins_loaded', ['CCRGPD_Plugin', 'init']);

// Activation
register_activation_hook(__FILE__, ['CCRGPD_Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['CCRGPD_Plugin', 'deactivate']);

/**
 * Horaires d'ouverture au format schema.org, pour le JSON-LD du thème (même nœud que le Knowledge Graph SEOPress)
 */
function ccrgpd_opening_hours_schema()
{
    return class_exists('CCRGPD_Hours') ? CCRGPD_Hours::schema() : [];
}
