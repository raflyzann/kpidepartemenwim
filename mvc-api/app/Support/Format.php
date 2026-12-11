<?php

namespace App\Support;

final class Format
{
    /** Ubah URL Google Drive menjadi tautan preview (tidak bisa diunduh paksa). */
    public static function lpjPreviewUrl($url): string
    {
        if (empty($url)) {
            return '';
        }
        $url = trim((string)$url);
        if (preg_match('/(?:drive|docs)\.google\.com\/(?:uc\?(?:[^&]*&)*id=|open\?(?:[^&]*&)*id=|file\/d\/|document\/d\/|spreadsheets\/d\/)([a-zA-Z0-9_\-]+)/i', $url, $m)) {
            return 'https://drive.google.com/file/d/' . $m[1] . '/preview';
        }
        return $url;
    }

    /** Cegah formula injection pada file Excel/CSV. */
    public static function exportCell($value)
    {
        if (is_string($value) && $value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
            return "'" . $value;
        }
        return $value;
    }

    public static function exportRows(array $rows): array
    {
        return array_map(fn($row) => array_map([self::class, 'exportCell'], $row), $rows);
    }
}
