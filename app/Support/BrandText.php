<?php

namespace App\Support;

/**
 * Text typed by brand representatives. The public site builds parts of its HTML in JavaScript
 * (assets/app.js puts names and card values into innerHTML and attributes unescaped), so tags and
 * straight double quotes are defused before they are stored. "<45 dB" and "3/4″" stay readable.
 */
class BrandText
{
    public static function clean(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map([self::class, 'clean'], $value);
        }
        if (! is_string($value)) {
            return $value;
        }
        $value = preg_replace('/[^\P{C}\n\t]+/u', '', $value) ?? '';
        $value = preg_replace('/<(?=[a-z!\/?])/i', '‹', $value);
        $value = str_replace(['"', '`'], ['″', '´'], $value);

        return trim($value);
    }
}
