<?php
/**
 * Durée de conservation affichée dans la politique pour un formulaire (ou un traitement saisi à la main),
 * avec contrôle de cohérence par rapport aux réglages Forminator.
 */
defined('ABSPATH') || exit;

class CCRGPD_Retention
{
    /**
     * Libellé public d'une durée (traduit), durée personnalisée comprise
     *
     * @param string $key    Clé de CCRGPD_Constants::RETENTION
     * @param array  $config retention_number / retention_unit pour « custom »
     */
    public static function label($key, $config = [])
    {
        $lang = CCRGPD_Shortcodes::get_lang();
        if ($key === 'custom') {
            $n = self::custom($config);
            return $n ? CCRGPD_Forminator_Privacy::label($n, $lang) : '-';
        }
        if (!isset(CCRGPD_Constants::RETENTION[$key])) {
            return '-';
        }
        $t = CCRGPD_Shortcodes::t('rt_' . $key);
        return $t !== 'rt_' . $key ? $t : CCRGPD_Constants::RETENTION[$key];
    }

    /** Durée personnalisée normalisée (null si incomplète) */
    public static function custom($config)
    {
        $n = (int) ($config['retention_number'] ?? 0);
        $u = (string) ($config['retention_unit'] ?? 'months');
        if ($n <= 0) {
            return null;
        }
        return CCRGPD_Forminator_Privacy::normalize($n, $u);
    }

    /** Durée en jours d'une clé (null si non comparable) */
    public static function days($key, $config = [])
    {
        if ($key === 'custom') {
            $n = self::custom($config);
            return $n ? $n['days'] : null;
        }
        return CCRGPD_Forminator_Privacy::DECLARED_DAYS[$key] ?? null;
    }

    /**
     * @param array $form   Entrée de CCRGPD_Shortcodes::get_all_forms() (ou [] pour un traitement manuel)
     * @param array $config Configuration enregistrée (rgpd_settings['forms'][id])
     * @return array [
     *   'key'    => clé retenue (forminator, 3_years...),
     *   'label'  => texte affiché dans la politique,
     *   'source' => forminator | manual | default,
     *   'alerts' => [['level' => error|warning|info, 'message' => string], ...],
     * ]
     */
    public static function resolve($form, $config = [])
    {
        $lang = CCRGPD_Shortcodes::get_lang();
        $suggestions = CCRGPD_Form_Analyzer::getSuggestions($form['name'] ?? ($config['name'] ?? ''));
        $privacy = $form['privacy'] ?? null; // renseigné pour Forminator uniquement
        $fallback_key = isset(CCRGPD_Constants::RETENTION[$suggestions['retention']]) ? $suggestions['retention'] : '3_years';
        $fallback = self::label($fallback_key);

        $key = ($config['retention'] ?? '') ?: ($privacy ? 'forminator' : $fallback_key);
        if ($key === 'forminator' && !$privacy) {
            $key = $fallback_key;
        }
        if ($key !== 'forminator' && !isset(CCRGPD_Constants::RETENTION[$key])) {
            $key = $fallback_key;
        }

        $alerts = [];
        $source = 'manual';
        $shown_days = self::days($fallback_key); // durée affichée, en jours

        if ($key === 'forminator') {
            $ret = $privacy['retention'];
            $where = $privacy['source'] === 'form' ? 'réglage propre au formulaire' : 'réglage global';
            if (!$privacy['stored']) {
                $label = $fallback;
                $source = 'default';
                $alerts[] = self::alert('info', sprintf('Forminator ne stocke pas les soumissions de ce formulaire : la politique affiche la durée par défaut (%s), qui doit couvrir les e-mails reçus.', $fallback));
            } elseif ($ret['forever']) {
                $label = $fallback;
                $source = 'default';
                $alerts[] = self::alert('error', sprintf('Forminator conserve les soumissions sans limite (%s). La politique affiche %s : réglez une durée dans Forminator.', $where, $fallback));
            } else {
                $label = CCRGPD_Forminator_Privacy::label($ret, $lang);
                $source = 'forminator';
                $shown_days = $ret['days'];
            }
        } else {
            $label = self::label($key, $config);
            $label_mid = preg_match('/^\d/', $label) ? $label : mb_strtolower(mb_substr($label, 0, 1)) . mb_substr($label, 1);
            $declared = self::days($key, $config);
            $shown_days = $declared;
            if ($key === 'custom' && !self::custom($config)) {
                $alerts[] = self::alert('error', 'Durée personnalisée incomplète : indiquez un nombre et une unité.');
            }
            if ($privacy && $privacy['stored']) {
                $ret = $privacy['retention'];
                $fm = CCRGPD_Forminator_Privacy::label($ret);
                if ($ret['forever']) {
                    $alerts[] = self::alert('error', sprintf('Forminator conserve les soumissions sans limite, alors que la politique annonce « %s ».', $label_mid));
                } elseif ($declared !== null && $ret['days'] > $declared) {
                    $alerts[] = self::alert('warning', sprintf('Forminator conserve les soumissions %s, plus longtemps que la durée annoncée (%s).', $fm, $label_mid));
                } elseif ($declared !== null && $ret['days'] < $declared) {
                    $alerts[] = self::alert('info', sprintf('Forminator supprime les soumissions après %s ; la politique annonce « %s » (durée globale, e-mails compris).', $fm, $label_mid));
                }
            }
        }

        // Adresse IP : mentionnée quand Forminator l'anonymise avant la fin de la durée affichée
        if ($privacy && $privacy['stored']) {
            $ip = $privacy['ip'];
            if (!$ip['forever'] && ($shown_days === null || $ip['days'] < $shown_days)) {
                $label = sprintf(CCRGPD_Shortcodes::t('pc_retention_ip'), $label, CCRGPD_Forminator_Privacy::label($ip, $lang));
            }
        }

        return [
            'key' => $key,
            'label' => $label,
            'source' => $source,
            'alerts' => $alerts,
        ];
    }

    private static function alert($level, $message)
    {
        return ['level' => $level, 'message' => $message];
    }
}
