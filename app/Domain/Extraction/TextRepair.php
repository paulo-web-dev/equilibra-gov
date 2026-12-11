<?php

namespace App\Domain\Extraction;

/**
 * Repairs broken accents in text copied from a PDF ("licitaÁ„o" → "licitação").
 *
 * PDFs often carry a text layer whose font encoding does not match the bytes
 * (Windows-1252 bytes declared as MacRomanEncoding, or UTF-8 bytes read as
 * Windows-1252). The model copies the excerpt literally, garbled accents
 * included. Each word is tried against the two usual mis-decodings and the
 * repaired form is kept only when it looks more like Portuguese than the
 * original — a correct word ("ÁGUA", "não", "São") never changes.
 *
 * Also: invalid UTF-8 is scrubbed, control characters are removed and the
 * text is normalized to NFC (composed accents).
 */
final class TextRepair
{
    /** Mac Roman 0x80–0xFF, in order. */
    private const MAC_ROMAN = 'ÄÅÇÉÑÖÜáàâäãåçéèêëíìîïñóòôöõúùûü†°¢£§•¶ß®©™´¨≠ÆØ∞±≤≥¥µ∂∑∏π∫ªºΩæø¿¡¬√ƒ≈∆«»…'
        ."\u{00A0}".'ÀÃÕŒœ–—“”‘’÷◊ÿŸ⁄€‹›ﬁﬂ‡·‚„‰ÂÊÁËÈÍÎÏÌÓÔ'."\u{F8FF}".'ÒÚÛÙıˆ˜¯˘˙˚¸˝˛ˇ';

    /** Characters that practically never appear in Portuguese administrative text. */
    private const UNLIKELY = '„‚·ı˙ˆ˜¯˘˚¸˝˛ˇ∫∞≤≥∂∑∏πΩ√≈∆◊⁄‹›ﬁﬂ‡†‰¬ƒ¿¡™ßŒœÆØæøÿŸåÅ¼½¾¤¦¨´¹²³µ¶ÞþÐð×'."\u{F8FF}\u{FFFD}".'?';

    /** @var array<string, int>|null char → Mac Roman byte */
    private static ?array $macRoman = null;

    public static function repair(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        $text = mb_scrub($text, 'UTF-8');
        $text = (string) preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u', '', $text);

        if (preg_match('/[^\x{0000}-\x{007F}]/u', $text) === 1) {
            // Words are split on ASCII whitespace only: a mis-decoded "Ê" is a no-break space in Mac Roman.
            $text = (string) preg_replace_callback('/[^\t\n\r ]+/u', fn (array $m) => self::repairWord($m[0]), $text);
        }

        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }

        return $text;
    }

    private static function repairWord(string $word): string
    {
        if (preg_match('/[^\x{0000}-\x{007F}]/u', $word) !== 1) {
            return $word;
        }

        $best = $word;
        $bestScore = self::score($word);

        if ($bestScore === 0) {
            return $word;
        }

        foreach ([self::fromUtf8ReadAsCp1252($word), self::fromMacRoman($word)] as $candidate) {
            if ($candidate === null) {
                continue;
            }

            $score = self::score($candidate);

            if ($score < $bestScore) {
                [$best, $bestScore] = [$candidate, $score];
            }
        }

        return $best;
    }

    /** Lower is better: 0 = nothing suspicious. */
    public static function score(string $word): int
    {
        $score = 0;

        foreach (mb_str_split($word) as $char) {
            if (str_contains(self::UNLIKELY, $char)) {
                $score += 2;
            }
        }

        // Classic UTF-8 read as Windows-1252: "Ã§", "Ã£", "Ã©", "Âº"…
        $score += 2 * (int) preg_match_all('/[ÃÂ][\x{0080}-\x{00BF}\x{0152}\x{0153}\x{0160}\x{0161}\x{0178}\x{017D}\x{017E}\x{0192}\x{02C6}\x{02DC}\x{2013}-\x{2026}\x{2030}\x{2039}\x{203A}\x{20AC}\x{2122}]/u', $word);

        // An accented capital right after a lowercase letter ("licitaÁ").
        $score += (int) preg_match_all('/(?<=[a-zà-ÿ])[À-Ý]/u', $word);

        // A no-break space inside a word: "Ê" read as Mac Roman ("CONCORR NCIA").
        $score += (int) preg_match_all('/(?<=\p{L})\x{00A0}(?=\p{L})/u', $word);

        // Quotes inside a word: "Ô", "Ò", "Ó" read as Mac Roman ("ELETR‘NICA"). The
        // apostrophe (’) is left out: "d’Oeste" is correct.
        $score += 2 * (int) preg_match_all('/(?<=\p{L})[\x{2018}\x{201C}\x{201D}](?=\p{L})/u', $word);

        // Guillemets inside a word: "Ç" ("A«’ES" = "AÇÕES").
        $score += 2 * (int) preg_match_all('/(?<=\p{L})[«»](?=[\p{L}\x{2019}])/u', $word);

        return $score;
    }

    /** The word's characters as Mac Roman bytes, read again as Windows-1252. */
    private static function fromMacRoman(string $word): ?string
    {
        self::$macRoman ??= array_combine(mb_str_split(self::MAC_ROMAN), range(0x80, 0xFF));
        $bytes = '';

        foreach (mb_str_split($word) as $char) {
            if (strlen($char) === 1) {
                $bytes .= $char;
            } elseif (isset(self::$macRoman[$char])) {
                $bytes .= chr(self::$macRoman[$char]);
            } else {
                return null; // not a Mac Roman mis-decoding
            }
        }

        return mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
    }

    /** The word's characters as Windows-1252 bytes, read again as UTF-8. */
    private static function fromUtf8ReadAsCp1252(string $word): ?string
    {
        $bytes = mb_convert_encoding($word, 'Windows-1252', 'UTF-8');

        return mb_check_encoding($bytes, 'UTF-8') && $bytes !== $word ? $bytes : null;
    }
}
