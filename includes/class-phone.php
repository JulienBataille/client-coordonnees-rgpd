<?php
/**
 * Numéros de téléphone : une seule normalisation pour les liens tel:, le Knowledge Graph et les contrôles.
 */
defined('ABSPATH') || exit;

class CCRGPD_Phone
{
    /**
     * Format E.164 (+33558734157), quelle que soit la saisie :
     * « 05 58 73 41 57 », « +33 5 58 73 41 57 », « 0033 5 58... », « +33 (0)5 58... ».
     * L'Italie garde le 0 initial à l'international (+39 06...).
     */
    public static function e164($tel, $country = 'FR')
    {
        $tel = trim((string) $tel);
        if ($tel === '') {
            return '';
        }
        $tel = preg_replace('/\(\s*0\s*\)/', '', $tel);
        $digits = preg_replace('/\D/', '', $tel);
        if ($digits === '') {
            return '';
        }
        if (strpos($tel, '+') === 0) {
            return '+' . $digits;
        }
        if (strpos($digits, '00') === 0) {
            return '+' . substr($digits, 2);
        }
        $country = $country ?: 'FR';
        $code = CCRGPD_Constants::COUNTRIES[$country]['code'] ?? '+33';
        $national = in_array($country, CCRGPD_Constants::KEEP_TRUNK_ZERO, true) ? $digits : preg_replace('/^0/', '', $digits);
        return $code . $national;
    }

    /** Numéro court (3 à 6 chiffres, ex. 1007, 3949) : pas de préfixe international possible */
    public static function is_short($tel)
    {
        $digits = preg_replace('/\D/', '', (string) $tel);
        return strlen($digits) >= 3 && strlen($digits) <= 6 && strpos(trim((string) $tel), '+') !== 0;
    }

    /** Valeur du href (tel:...) */
    public static function href($tel, $country = 'FR')
    {
        if (self::is_short($tel)) {
            return 'tel:' . preg_replace('/\D/', '', (string) $tel);
        }
        $e164 = self::e164($tel, $country);
        return $e164 !== '' ? 'tel:' . $e164 : '';
    }

    /** Numéro plausible (8 chiffres au moins après normalisation) */
    public static function is_valid($tel, $country = 'FR')
    {
        if (self::is_short($tel)) {
            return true;
        }
        return strlen(preg_replace('/\D/', '', self::e164($tel, $country))) >= 8;
    }
}
