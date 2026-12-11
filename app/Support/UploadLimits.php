<?php

namespace App\Support;

/**
 * Upload limits as the user sees them: per file (the app limit, capped by PHP's
 * upload_max_filesize) and per request (PHP's post_max_size). A request above
 * the per-request limit never reaches the validation: it is turned into a
 * friendly message (bootstrap/app.php) instead of the bare 413.
 */
final class UploadLimits
{
    public static function perFileBytes(): int
    {
        $app = (int) config('equilibra.extraction.max_upload_kb') * 1024;
        $php = self::iniBytes((string) ini_get('upload_max_filesize'));

        return $php > 0 ? min($app, $php) : $app;
    }

    public static function perRequestBytes(): int
    {
        return self::iniBytes((string) ini_get('post_max_size'));
    }

    public static function human(int $bytes): string
    {
        return $bytes <= 0 ? 'sem limite' : number_format($bytes / 1048576, $bytes % 1048576 === 0 ? 0 : 1, ',', '.').' MB';
    }

    /** The message shown when a request goes over the limit (HTTP 413). */
    public static function tooLargeMessage(): string
    {
        return 'O envio passou do limite de '.self::human(self::perRequestBytes()).' por vez. '
            .'Envie menos arquivos de cada vez (cada PDF pode ter até '.self::human(self::perFileBytes()).') ou divida o documento.';
    }

    /** "8M", "512K", "1G" or bytes; 0 = no limit. */
    public static function iniBytes(string $value): int
    {
        $value = trim($value);

        if ($value === '' || $value === '0' || $value === '-1') {
            return 0;
        }

        $number = (int) $value;

        return match (strtoupper(substr($value, -1))) {
            'G' => $number * 1024 ** 3,
            'M' => $number * 1024 ** 2,
            'K' => $number * 1024,
            default => $number,
        };
    }
}
