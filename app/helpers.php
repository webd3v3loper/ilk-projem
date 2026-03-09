<?php
/**
 * Genel yardımcılar – output escape vb.
 */

if (!function_exists('e')) {
    /** HTML çıktı için güvenli escape (XSS) */
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
