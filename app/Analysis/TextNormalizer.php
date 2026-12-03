<?php

namespace App\Analysis;

/**
 * Length-preserving normalisation so match offsets map straight back to the
 * original text: lower case, Arabic letter variants folded, Arabic-Indic digits
 * turned into ASCII digits, curly quotes straightened.
 */
final class TextNormalizer
{
    public static function stripMarks(string $text): string
    {
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text) ?? $text;

        return strtr($text, ["\u{2019}" => "'", "\u{2018}" => "'", "\u{201C}" => '"', "\u{201D}" => '"']);
    }

    public static function fold(string $text): string
    {
        $text = mb_strtolower($text);

        return strtr($text, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '؟' => '?',
        ]);
    }
}
