<?php

declare(strict_types=1);

namespace App\Shared\Postback;

/** Mask at display time only: the journal retains the original request. */
final class Display
{
    private static function sensitive(string $key): bool
    {
        return (bool)preg_match('/token|secret|password|authorization|cookie|api[-_]?key/i', $key);
    }

    /** @param array<mixed> $values
     * @return array<mixed> */
    public static function values(array $values): array
    {
        foreach ($values as $key => $value) {
            $values[$key] = self::sensitive((string)$key) ? '[hidden]' : (is_array($value) ? self::values($value) : $value);
        }
        return $values;
    }

    public static function query(string $value): string
    {
        return (string)preg_replace_callback('/(^|[?&])([^=&?]+)=([^&#]*)/', static fn (array $m): string => $m[1] . $m[2] . '=' . (self::sensitive(urldecode($m[2])) ? '[hidden]' : $m[3]), $value);
    }

    public static function body(string $body, string $type, bool $reveal): string
    {
        if ($body === '') return '';
        if (!mb_check_encoding($body, 'UTF-8') || str_contains($body, "\0")) return $reveal ? "[base64]\n" . base64_encode($body) : '[binary payload hidden]';
        if ($reveal) return $body;
        if (str_contains(strtolower($type), 'application/x-www-form-urlencoded')) return self::query($body);
        if (str_contains(strtolower($type), 'json')) {
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                $masked = self::values($decoded);
                if ($masked !== $decoded) return json_encode($masked, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
                return $body;
            }
        }
        // Unknown or malformed formats cannot be reliably redacted.
        return '[unstructured payload hidden]';
    }
}
