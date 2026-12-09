<?php
/**
 * Détection de l'hébergement Matrys-Tech par le DNS.
 *
 * Les domaines du parc sont chez OVH, avec un enregistrement A vers l'IP publique de Matrys-Tech
 * (Nginx Proxy Manager). En mode « matrys », l'hébergeur MATRYS n'est publié que tant que le domaine
 * du site pointe sur cette IP. S'il pointe ailleurs, les mentions légales affichent « Hébergeur à
 * renseigner » et l'onglet Conformité lève une erreur, jusqu'à ce que l'hébergeur réel soit choisi.
 *
 * Règles de prudence :
 * - le DNS n'est interrogé qu'en tâche planifiée ou sur clic, jamais pendant l'affichage d'une page ;
 * - dns_get_record() (vraie requête DNS) et pas gethostbyname(), qui lit /etc/hosts : derrière un
 *   proxy, la VM se résout souvent elle-même vers une IP interne ;
 * - échec de résolution, IP privée, IP Cloudflare (proxy), réponse mixte ou site local : « inconnu »,
 *   qui ne change rien à l'état publié ;
 * - un changement d'état n'est retenu qu'après deux contrôles automatiques concordants
 *   (le second une heure après le premier), ou après un contrôle lancé à la main.
 */
defined('ABSPATH') || exit;

class CCRGPD_Hosting
{
    public const OPTION = 'ccrgpd_host_detect';
    public const CRON = 'ccrgpd_host_check';

    /** Plages IPv4 publiées par Cloudflare (https://www.cloudflare.com/ips-v4) */
    private const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    ];

    public static function register()
    {
        add_action(self::CRON, [__CLASS__, 'run_cron']);
        add_action('admin_post_ccrgpd_host_check', [__CLASS__, 'handle_check']);
        if (!wp_next_scheduled(self::CRON)) {
            // Premier contrôle une minute après la mise à jour, puis chaque jour
            wp_schedule_event(time() + MINUTE_IN_SECONDS, 'daily', self::CRON);
        }
    }

    public static function unschedule()
    {
        wp_clear_scheduled_hook(self::CRON);
        wp_clear_scheduled_hook(self::CRON, ['confirm']);
    }

    /** IP publiques de Matrys-Tech (filtre ccrgpd_matrys_ips pour en ajouter ou en changer) */
    public static function matrys_ips()
    {
        $ips = (array) apply_filters('ccrgpd_matrys_ips', CCRGPD_Constants::MATRYS_IPS);
        return array_values(array_filter(array_map('trim', array_map('strval', $ips))));
    }

    /**
     * État retenu
     *
     * @return array ['status' => matrys|external|'' (jamais contrôlé), 'domain', 'ips', 'checked' (ts),
     *                'last' => dernier résultat brut, 'reason', 'pending']
     */
    public static function state()
    {
        $s = get_option(self::OPTION, []);
        return wp_parse_args(is_array($s) ? $s : [], [
            'status' => '', 'domain' => '', 'ips' => [], 'checked' => 0,
            'last' => '', 'reason' => '', 'pending' => '',
        ]);
    }

    /** Le domaine pointe-t-il ailleurs que chez Matrys-Tech (état confirmé) ? */
    public static function is_external()
    {
        return self::state()['status'] === 'external';
    }

    /** Domaine contrôlé : hôte de l'adresse du site */
    public static function domain()
    {
        return strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
    }

    /**
     * Une résolution du domaine
     *
     * @return array ['result' => matrys|external|unknown, 'ips' => [...], 'reason' => string]
     */
    public static function lookup($domain = null)
    {
        $domain = $domain ?? self::domain();
        // Court-circuit : tests, ou résolution particulière (DNS interne, autre source)
        $pre = apply_filters('pre_ccrgpd_host_lookup', null, $domain);
        if (is_array($pre) && isset($pre['result'])) {
            return wp_parse_args($pre, ['ips' => [], 'reason' => '']);
        }
        $unknown = function ($reason, $ips = []) {
            return ['result' => 'unknown', 'ips' => $ips, 'reason' => $reason];
        };

        if ($domain === '' || filter_var($domain, FILTER_VALIDATE_IP) || $domain === 'localhost'
            || preg_match('/\.(local|localhost|test|example|invalid|lan)$/', $domain)) {
            return $unknown('Site local ou adresse IP : pas de contrôle DNS.');
        }
        if (!function_exists('dns_get_record')) {
            return $unknown('Fonction dns_get_record indisponible sur ce serveur.');
        }

        $records = @dns_get_record($domain, DNS_A);
        if (!is_array($records) || !$records) {
            return $unknown('Résolution DNS impossible ou sans enregistrement A.');
        }
        $ips = array_values(array_unique(array_filter(array_map(function ($r) { return $r['ip'] ?? ''; }, $records))));
        $public = array_values(array_filter($ips, function ($ip) {
            return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }));
        if (!$public) {
            return $unknown('Le DNS ne renvoie que des adresses privées ou réservées.', $ips);
        }
        foreach ($public as $ip) {
            if (self::in_ranges($ip, self::CLOUDFLARE)) {
                return $unknown('Domaine derrière le proxy Cloudflare : le serveur réel n\'est pas visible.', $public);
            }
        }

        $matrys = self::matrys_ips();
        $in = array_intersect($public, $matrys);
        if (count($in) === count($public)) {
            return ['result' => 'matrys', 'ips' => $public, 'reason' => ''];
        }
        if (!$in) {
            return ['result' => 'external', 'ips' => $public, 'reason' => ''];
        }
        return $unknown('Le domaine pointe à la fois sur Matrys-Tech et sur un autre serveur.', $public);
    }

    /**
     * Contrôle et mise à jour de l'état
     *
     * @param bool $manual Contrôle lancé à la main : un résultat certain est retenu tout de suite.
     */
    public static function check($manual = false)
    {
        $before = self::state();
        $s = $before;
        $r = self::lookup();

        $s['domain'] = self::domain();
        $s['ips'] = $r['ips'];
        $s['checked'] = time();
        $s['last'] = $r['result'];
        $s['reason'] = $r['reason'];

        if ($r['result'] !== 'unknown') {
            $current = $s['status'] ?: 'matrys'; // jamais contrôlé : l'affichage actuel est MATRYS
            if ($manual || $r['result'] === $current || $s['pending'] === $r['result']) {
                $s['status'] = $r['result'];
                $s['pending'] = '';
            } else {
                // Premier résultat différent : confirmation une heure plus tard
                $s['pending'] = $r['result'];
                self::schedule_confirm();
            }
        } elseif ($s['pending'] !== '') {
            // Second contrôle indéterminé : la confirmation est retentée dans l'heure, pas au contrôle du lendemain
            self::schedule_confirm();
        }

        update_option(self::OPTION, $s, false);

        if ($s['status'] !== $before['status'] && ($before['status'] === 'external' || $s['status'] === 'external')) {
            // L'hébergeur publié change : purge du cache de page et nouvelle version des mentions
            CCRGPD_Plugin::schedule_page_cache_flush();
        }
        return $s;
    }

    private static function schedule_confirm()
    {
        if (!wp_next_scheduled(self::CRON, ['confirm'])) {
            wp_schedule_single_event(time() + HOUR_IN_SECONDS, self::CRON, ['confirm']);
        }
    }

    public static function run_cron()
    {
        self::check(false);
    }

    public static function handle_check()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Permission refusée');
        }
        check_admin_referer('ccrgpd_host_check');
        $s = self::check(true);
        set_transient('ccrgpd_notice_' . get_current_user_id(), [self::summary($s)], 60);
        wp_safe_redirect(admin_url('admin.php?page=' . CCRGPD_Constants::MENU_SLUG) . '#tab-agence');
        exit;
    }

    /** Résumé en texte brut (admin, MCP) */
    public static function summary($s = null)
    {
        $s = $s ?? self::state();
        if (!$s['checked']) {
            return 'Hébergement : pas encore contrôlé par le DNS.';
        }
        $ips = $s['ips'] ? implode(', ', $s['ips']) : 'aucune IP';
        $date = wp_date('d/m/Y H:i', $s['checked']);
        switch ($s['last']) {
            case 'matrys':
                $txt = sprintf('%s pointe sur Matrys-Tech (%s), contrôlé le %s.', $s['domain'], $ips, $date);
                break;
            case 'external':
                $txt = sprintf('%s pointe sur %s, hors Matrys-Tech, contrôlé le %s.', $s['domain'], $ips, $date);
                break;
            default:
                $txt = sprintf('%s : résultat indéterminé le %s (%s). L\'état précédent est conservé.', $s['domain'], $date, $s['reason']);
        }
        if ($s['pending']) {
            $txt .= ' Changement en attente de confirmation par un second contrôle.';
        }
        return 'Hébergement : ' . $txt;
    }

    /** Pour ability et REST */
    public static function status()
    {
        $s = self::state();
        return [
            'status' => $s['status'] ?: null,
            'domain' => $s['domain'] ?: self::domain(),
            'ips' => $s['ips'],
            'last_result' => $s['last'] ?: null,
            'reason' => $s['reason'] ?: null,
            'pending' => $s['pending'] ?: null,
            'checked' => $s['checked'] ? gmdate('c', $s['checked']) : null,
            'matrys_ips' => self::matrys_ips(),
        ];
    }

    private static function in_ranges($ip, $ranges)
    {
        $long = ip2long($ip);
        if ($long === false) return false;
        foreach ($ranges as $cidr) {
            list($net, $bits) = explode('/', $cidr);
            $mask = $bits == 0 ? 0 : (-1 << (32 - (int) $bits)) & 0xFFFFFFFF;
            if ((($long & 0xFFFFFFFF) & $mask) === ((ip2long($net) & 0xFFFFFFFF) & $mask)) {
                return true;
            }
        }
        return false;
    }
}
