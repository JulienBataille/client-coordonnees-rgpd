<?php
/**
 * Registre des sous-traitants du site (rgpd_settings['processors']) : catalogue de la stack MATRYS,
 * détection, sélection par formulaire, sections « Destinataires et sous-traitants » et « Transferts ».
 */
defined('ABSPATH') || exit;

class CCRGPD_Processors
{
    public const DPF = 'Data Privacy Framework UE-États-Unis';
    public const DPF_EN = 'EU-U.S. Data Privacy Framework';

    public const CATALOG = [
        'brevo' => ['name' => 'Brevo (Sendinblue SAS)', 'country' => 'EU',
            'role' => 'Envoi des e-mails du site et des campagnes', 'role_en' => 'Sending of website emails and campaigns'],
        'ovh_mail' => ['name' => 'OVH SAS', 'country' => 'EU',
            'role' => 'Messagerie électronique', 'role_en' => 'Email hosting'],
        'cloudflare' => ['name' => 'Cloudflare, Inc.', 'country' => 'US',
            'role' => 'Protection des formulaires contre les robots', 'role_en' => 'Bot protection of forms'],
        'google' => ['name' => 'Google Ireland Ltd / Google LLC', 'country' => 'US',
            'role' => 'Services Google utilisés sur le site (mesure d\'audience, cartes, vidéos)', 'role_en' => 'Google services used on the site (analytics, maps, videos)',
            'services_role' => 'Services Google utilisés sur le site', 'services_role_en' => 'Google services used on the site'],
        'meta' => ['name' => 'Meta Platforms Ireland Ltd / Meta Platforms, Inc.', 'country' => 'US',
            'role' => 'Mesure publicitaire et contenus intégrés', 'role_en' => 'Advertising measurement and embedded content'],
        'linkedin' => ['name' => 'LinkedIn Ireland Unlimited Company', 'country' => 'US',
            'role' => 'Mesure publicitaire', 'role_en' => 'Advertising measurement'],
        'microsoft' => ['name' => 'Microsoft Corporation', 'country' => 'US',
            'role' => 'Analyse du comportement des visiteurs (Clarity)', 'role_en' => 'Visitor behaviour analysis (Clarity)'],
        'hotjar' => ['name' => 'Hotjar Ltd', 'country' => 'EU',
            'role' => 'Analyse du comportement des visiteurs', 'role_en' => 'Visitor behaviour analysis'],
        'vimeo' => ['name' => 'Vimeo.com, Inc.', 'country' => 'US',
            'role' => 'Lecture des vidéos intégrées', 'role_en' => 'Playback of embedded videos'],
        'calendly' => ['name' => 'Calendly LLC', 'country' => 'US',
            'role' => 'Prise de rendez-vous en ligne', 'role_en' => 'Online appointment booking'],
        'stripe' => ['name' => 'Stripe Payments Europe Ltd', 'country' => 'EU',
            'role' => 'Paiement en ligne', 'role_en' => 'Online payment'],
        'paypal' => ['name' => 'PayPal (Europe) S.à r.l. et Cie, S.C.A.', 'country' => 'EU',
            'role' => 'Paiement en ligne', 'role_en' => 'Online payment'],
    ];

    /** Options des extensions SMTP lues pour détecter un relais Brevo */
    private const SMTP_OPTIONS = ['postman_options', 'wp_mail_smtp', 'fluentmail-settings', 'swpsmtp_options', 'easy_wp_smtp'];

    public static function settings()
    {
        $rgpd = get_option('rgpd_settings', []);
        $p = is_array($rgpd['processors'] ?? null) ? $rgpd['processors'] : [];
        return wp_parse_args($p, ['configured' => false, 'enabled' => [], 'custom' => []]);
    }

    /** L'hébergeur du site, toujours sous-traitant */
    public static function host_entry()
    {
        $host = CCRGPD_Shortcodes::host();
        if (!empty($host['missing'])) {
            // Hébergeur inconnu : ni nom inventé ni pays affirmé (ni « Union européenne », ni transfert hors UE)
            return [
                'name' => rtrim(CCRGPD_Shortcodes::t('ml_host_missing'), '. '),
                'country' => '',
                'role' => 'Hébergement du site et des données',
                'role_en' => 'Website and data hosting',
            ];
        }
        return [
            'name' => $host['name'] ?: '-',
            'country' => ($host['country'] ?? 'FR') === 'FR' ? 'EU' : ($host['country'] ?? 'EU'),
            'role' => 'Hébergement du site et des données',
            'role_en' => 'Website and data hosting',
        ];
    }

    /**
     * Sous-traitants détectés sur le site
     *
     * @return array [clé => raison]
     */
    /**
     * Usage de Brevo détecté : api (clé, formulaires vers les listes), plugin (extension Brevo), smtp (relais
     * d'envoi seul, réglage de l'extension SMTP en second élément) ou chaîne vide
     *
     * @return array [mode, réglage SMTP]
     */
    public static function brevo_usage()
    {
        if (defined('CLIENT_BREVO_API_KEY')) return ['api', ''];
        if (defined('SIB_PLUGIN_VERSION') || class_exists('SIB_Manager')) return ['plugin', ''];
        foreach (self::SMTP_OPTIONS as $opt) {
            $v = get_option($opt);
            if ($v && preg_match('/brevo|sendinblue/i', is_string($v) ? $v : (string) wp_json_encode($v))) {
                return ['smtp', $opt];
            }
        }
        return ['', ''];
    }

    public static function detected()
    {
        $found = [];
        list($brevo, $brevo_opt) = self::brevo_usage();
        if ($brevo === 'api') {
            $found['brevo'] = 'Clé CLIENT_BREVO_API_KEY (formulaires vers les listes Brevo)';
        } elseif ($brevo === 'plugin') {
            $found['brevo'] = 'Extension Brevo';
        } elseif ($brevo === 'smtp') {
            $found['brevo'] = sprintf('Relais SMTP Brevo (réglage « %s »)', $brevo_opt);
        }
        if (CCRGPD_Shortcodes::has_turnstile()) {
            $found['cloudflare'] = 'Cloudflare Turnstile sur un formulaire';
        }
        foreach (CCRGPD_Shortcodes::get_all_forms() as $f) {
            foreach ((array) $f['fields'] as $field) {
                $type = is_array($field) ? ($field['type'] ?? '') : (string) $field;
                if (in_array($type, ['stripe', 'paypal'], true)) {
                    $found[$type] = sprintf('Champ de paiement du formulaire « %s »', $f['name']);
                }
            }
        }
        return apply_filters('ccrgpd_detected_processors', $found);
    }

    /**
     * Sous-traitants qui découlent des traceurs publiés (WPConsent ou déclaration) : toujours listés,
     * sans case à cocher, pour que politique et bannière ne divergent jamais.
     *
     * @return array [clé sous-traitant => [libellés des services]]
     */
    public static function from_trackers()
    {
        $out = [];
        foreach (CCRGPD_Trackers::published() as $t) {
            $p = (string) ($t['processor'] ?? '');
            if ($p !== '' && isset(self::CATALOG[$p])) {
                $out[$p][] = $t['label'];
            }
        }
        return $out;
    }

    /** Clés activées (catalogue + custom_N) ; jamais configuré : celles détectées. Plus celles des traceurs publiés. */
    public static function enabled_keys()
    {
        $s = self::settings();
        // Seule la liste enregistrée est publiée : la détection ne fait que proposer (cases précochées, alerte)
        $keys = $s['configured'] ? (array) $s['enabled'] : [];
        $keys = array_merge($keys, array_keys(self::from_trackers()));
        foreach (array_keys((array) $s['custom']) as $i) {
            $keys[] = 'custom_' . $i;
        }
        return array_values(array_unique($keys));
    }

    /** Entrée (nom, rôle, pays, garantie) d'une clé */
    public static function entry($key)
    {
        if ($key === 'host') {
            return self::host_entry();
        }
        if (strpos($key, 'custom_') === 0) {
            $s = self::settings();
            $c = $s['custom'][(int) substr($key, 7)] ?? null;
            if (!$c || empty($c['name'])) return null;
            return [
                'name' => $c['name'],
                'role' => $c['role'] ?? '',
                'role_en' => $c['role'] ?? '',
                'country' => $c['country'] ?? 'EU',
                'guarantee' => $c['guarantee'] ?? '',
            ];
        }
        $e = self::CATALOG[$key] ?? null;
        if (!$e) return null;
        // Éditeur de traceurs (Google...) : le rôle nomme les services réellement publiés et leur finalité
        if (!empty($e['services_role'])) {
            $fr = $en = [];
            foreach (CCRGPD_Trackers::published_for_processor($key) as $t) {
                // « Google Maps (cartes intégrées) » : la précision du libellé fait doublon avec la finalité
                $t['label'] = preg_replace('/\s*\([^)]*\)$/u', '', $t['label']);
                $fr[] = $t['label'] . ' (' . mb_strtolower(mb_substr($t['purpose'], 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($t['purpose'], 1, null, 'UTF-8') . ')';
                $en[] = $t['label'] . ' (' . lcfirst($t['purpose_en'] ?? $t['purpose']) . ')';
            }
            if ($fr) {
                $e['role'] = $e['services_role'] . ' : ' . implode(', ', $fr);
                $e['role_en'] = $e['services_role_en'] . ': ' . implode(', ', $en);
            }
        }
        // Brevo en simple relais SMTP : pas de campagne à annoncer
        if ($key === 'brevo' && self::brevo_usage()[0] === 'smtp') {
            $e['role'] = 'Envoi des e-mails du site';
            $e['role_en'] = 'Sending of website emails';
        }
        return $e;
    }

    /** Liste publique : hébergeur + sous-traitants activés */
    public static function public_list()
    {
        $list = ['host' => self::host_entry()];
        foreach (self::enabled_keys() as $key) {
            $e = self::entry($key);
            if ($e) $list[$key] = $e;
        }
        return $list;
    }

    /** Sous-traitants d'un formulaire : sélection enregistrée, sinon valeur par défaut */
    public static function for_form($form, $config)
    {
        if (isset($config['processors']) && is_array($config['processors'])) {
            $keys = $config['processors'];
        } else {
            $keys = ['host'];
            $enabled = self::enabled_keys();
            if (in_array('brevo', $enabled, true)) $keys[] = 'brevo';
            if (!empty($form['turnstile'])) $keys[] = 'cloudflare';
            foreach ((array) ($form['fields'] ?? []) as $field) {
                $type = is_array($field) ? ($field['type'] ?? '') : (string) $field;
                if (in_array($type, ['stripe', 'paypal'], true)) $keys[] = $type;
            }
        }
        return array_values(array_unique($keys));
    }

    /** Noms des sous-traitants d'un formulaire, séparés par des virgules */
    public static function names_for_form($form, $config)
    {
        $names = [];
        foreach (self::for_form($form, $config) as $key) {
            $e = self::entry($key);
            if ($e) $names[] = $e['name'];
        }
        return implode(', ', $names);
    }

    public static function is_outside_eu($entry)
    {
        $c = strtoupper((string) ($entry['country'] ?? 'EU'));
        return $c !== '' && !in_array($c, ['EU', 'FR', 'EEE', 'EEA'], true);
    }

    public static function guarantee($entry)
    {
        if (!empty($entry['guarantee'])) return $entry['guarantee'];
        if (strtoupper((string) ($entry['country'] ?? '')) === 'US') {
            return CCRGPD_Shortcodes::get_lang() === 'en_US' ? self::DPF_EN : self::DPF;
        }
        return '';
    }

    public static function country_label($entry)
    {
        $c = strtoupper((string) ($entry['country'] ?? 'EU'));
        if ($c === '') {
            return '';
        }
        if (in_array($c, ['EU', 'FR', 'EEE', 'EEA'], true)) {
            return CCRGPD_Shortcodes::t('country_eu');
        }
        $labels = ['US' => CCRGPD_Shortcodes::get_lang() === 'en_US' ? 'United States' : 'États-Unis', 'GB' => CCRGPD_Shortcodes::get_lang() === 'en_US' ? 'United Kingdom' : 'Royaume-Uni', 'CH' => CCRGPD_Shortcodes::get_lang() === 'en_US' ? 'Switzerland' : 'Suisse'];
        return $labels[$c] ?? $c;
    }

    /** Sections publiques « Destinataires et sous-traitants » et « Transferts hors UE » */
    public static function render_public($site_name)
    {
        $en = CCRGPD_Shortcodes::get_lang() === 'en_US';
        $list = self::public_list();
        $out = '<div class="ccrgpd-section ccrgpd-section--sous-traitants">';
        $out .= '<h2>' . esc_html(CCRGPD_Shortcodes::t('pc_processors_title')) . '</h2>';
        $out .= '<p>' . sprintf(esc_html(CCRGPD_Shortcodes::t('pc_processors_intro')), '<strong>' . esc_html($site_name) . '</strong>') . '</p><ul>';
        $outside = [];
        foreach ($list as $e) {
            $role = $en && !empty($e['role_en']) ? $e['role_en'] : ($e['role'] ?? '');
            $country = self::country_label($e);
            $out .= '<li><strong>' . esc_html($e['name']) . '</strong>' . ($role !== '' ? ' : ' . esc_html($role) : '') . ($country !== '' ? ' (' . esc_html($country) . ')' : '') . '</li>';
            if (self::is_outside_eu($e)) $outside[] = $e;
        }
        $out .= '</ul></div>';

        if ($outside) {
            $out .= '<div class="ccrgpd-section ccrgpd-section--transferts">';
            $out .= '<h2>' . esc_html(CCRGPD_Shortcodes::t('pc_transfers_title')) . '</h2>';
            $out .= '<p>' . esc_html(CCRGPD_Shortcodes::t('pc_transfers_text')) . '</p><ul>';
            foreach ($outside as $e) {
                $g = self::guarantee($e);
                $out .= '<li>' . esc_html($e['name']) . ' (' . esc_html(self::country_label($e)) . ')' . ($g !== '' ? ' : ' . esc_html($g) : '') . '</li>';
            }
            $out .= '</ul></div>';
        }
        return $out;
    }

    /** Nettoyage de rgpd_settings['processors'] */
    public static function sanitize($input)
    {
        $input = is_array($input) ? $input : [];
        $enabled = array_values(array_intersect(array_keys(self::CATALOG), array_map('strval', (array) ($input['enabled'] ?? []))));
        $custom = [];
        foreach ((array) ($input['custom'] ?? []) as $row) {
            if (!is_array($row) || trim((string) ($row['name'] ?? '')) === '') continue;
            $custom[] = [
                'name' => sanitize_text_field($row['name']),
                'role' => sanitize_text_field($row['role'] ?? ''),
                'country' => strtoupper(substr(sanitize_text_field($row['country'] ?? 'EU'), 0, 3)) ?: 'EU',
                'guarantee' => sanitize_text_field($row['guarantee'] ?? ''),
            ];
        }
        return ['configured' => !empty($input['configured']) || isset($input['enabled']), 'enabled' => $enabled, 'custom' => $custom];
    }
}
