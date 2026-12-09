<?php
/**
 * Horaires d'ouverture : stockage structuré, rendu groupé ([client_horaires]) et schema.org pour le thème.
 *
 * Stockage (option client_horaires) :
 * ['mon' => ['closed' => false, 'slots' => [['08:00', '12:00'], ['14:00', '18:00']]], ...]
 * Un jour absent (ni créneau ni « fermé ») n'est pas affiché.
 */
defined('ABSPATH') || exit;

class CCRGPD_Hours
{
    /**
     * Accepte le format du formulaire (mon[closed], mon[s1o], mon[s1c], mon[s2o], mon[s2c])
     * ou le format stocké (idempotent, pour MCP et import).
     */
    public static function sanitize($value)
    {
        $value = is_array($value) ? $value : [];
        $out = [];
        foreach (CCRGPD_Constants::DAYS as $day) {
            $d = is_array($value[$day] ?? null) ? $value[$day] : [];
            $closed = !empty($d['closed']);
            $slots = [];
            if (isset($d['slots']) && is_array($d['slots'])) {
                foreach ($d['slots'] as $slot) {
                    $slots[] = [(string) ($slot[0] ?? ''), (string) ($slot[1] ?? '')];
                }
            } else {
                $slots[] = [(string) ($d['s1o'] ?? ''), (string) ($d['s1c'] ?? '')];
                $slots[] = [(string) ($d['s2o'] ?? ''), (string) ($d['s2c'] ?? '')];
            }
            $valid = [];
            foreach ($slots as $slot) {
                $o = self::time($slot[0]);
                $c = self::time($slot[1]);
                if ($o !== '' && $c !== '') {
                    $valid[] = [$o, $c];
                }
            }
            if ($closed) {
                $out[$day] = ['closed' => true, 'slots' => []];
            } elseif ($valid) {
                $out[$day] = ['closed' => false, 'slots' => array_slice($valid, 0, 2)];
            }
        }
        return $out;
    }

    /** « 8:00 », « 08h00 », « 8h » → « 08:00 » */
    public static function time($t)
    {
        $t = strtolower(trim((string) $t));
        if (!preg_match('/^(\d{1,2})\s*[:h]?\s*(\d{2})?$/', $t, $m)) {
            return '';
        }
        $h = (int) $m[1];
        $i = isset($m[2]) ? (int) $m[2] : 0;
        if ($h > 24 || $i > 59) {
            return '';
        }
        return sprintf('%02d:%02d', $h, $i);
    }

    public static function get()
    {
        $h = get_option('client_horaires', []);
        return is_array($h) ? $h : [];
    }

    /** « 08:00 » → « 8h », « 08:30 » → « 8h30 » (anglais : 8:00, 8:30) */
    public static function format_time($t)
    {
        list($h, $i) = array_map('intval', explode(':', $t) + [0, 0]);
        if (CCRGPD_Shortcodes::get_lang() === 'en_US') {
            return sprintf('%d:%02d', $h, $i);
        }
        return $h . 'h' . ($i ? sprintf('%02d', $i) : '');
    }

    /** Texte d'une journée : « 8h à 12h et 14h à 18h », « fermé » */
    public static function day_text($d)
    {
        if (!empty($d['closed'])) {
            return CCRGPD_Shortcodes::t('hours_closed');
        }
        $parts = [];
        foreach ($d['slots'] as $slot) {
            $parts[] = sprintf(CCRGPD_Shortcodes::t('hours_slot'), self::format_time($slot[0]), self::format_time($slot[1]));
        }
        return implode(CCRGPD_Shortcodes::t('hours_and'), $parts);
    }

    /**
     * Lignes groupées : jours consécutifs aux horaires identiques.
     *
     * @return array [['label' => 'Du lundi au vendredi', 'text' => '8h à 12h et 14h à 18h'], ...]
     */
    public static function lines($group = true)
    {
        $hours = self::get();
        $lines = [];
        $run = null;
        foreach (CCRGPD_Constants::DAYS as $day) {
            if (!isset($hours[$day])) {
                if ($run) { $lines[] = $run; $run = null; }
                continue;
            }
            $text = self::day_text($hours[$day]);
            if ($group && $run && $run['text'] === $text) {
                $run['days'][] = $day;
                continue;
            }
            if ($run) { $lines[] = $run; }
            $run = ['days' => [$day], 'text' => $text];
        }
        if ($run) { $lines[] = $run; }

        foreach ($lines as &$line) {
            $line['label'] = self::days_label($line['days']);
        }
        return $lines;
    }

    private static function days_label($days)
    {
        $name = function ($d) { return CCRGPD_Shortcodes::t('day_' . $d); };
        $n = count($days);
        if ($n === 1) {
            $label = $name($days[0]);
        } elseif ($n === 2) {
            $label = sprintf(CCRGPD_Shortcodes::t('hours_pair'), $name($days[0]), $name($days[1]));
        } else {
            $label = sprintf(CCRGPD_Shortcodes::t('hours_range'), $name($days[0]), $name(end($days)));
        }
        return function_exists('mb_strtoupper')
            ? mb_strtoupper(mb_substr($label, 0, 1)) . mb_substr($label, 1)
            : ucfirst($label);
    }

    /**
     * openingHoursSpecification pour le JSON-LD du thème (même nœud que le Knowledge Graph SEOPress).
     * Usage dans le thème : $node['openingHoursSpecification'] = CCRGPD_Hours::schema();
     */
    public static function schema()
    {
        $spec = [];
        foreach (self::get() as $day => $d) {
            if (!empty($d['closed']) || empty($d['slots'])) {
                continue;
            }
            foreach ($d['slots'] as $slot) {
                $spec[] = [
                    '@type' => 'OpeningHoursSpecification',
                    'dayOfWeek' => 'https://schema.org/' . CCRGPD_Constants::DAYS_SCHEMA[$day],
                    'opens' => $slot[0],
                    'closes' => $slot[1],
                ];
            }
        }
        return apply_filters('ccrgpd_opening_hours_schema', $spec);
    }
}
