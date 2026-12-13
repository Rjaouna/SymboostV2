<?php

declare(strict_types=1);

namespace App\Monitoring;

final class LogSanitizer
{
    private const SENSITIVE_KEY = '/password|passwd|secret|token|authorization|cookie|card|cvc|cvv|iban|api.?key|session.?id|email|telephone|phone|adresse|address/i';

    public function metadata(array $values, int $depth = 0): array
    {
        if ($depth > 3) {
            return [];
        }

        $safe = [];
        foreach (array_slice($values, 0, 40, true) as $key => $value) {
            $name = $this->slice((string) $key, 0, 80);
            if (preg_match(self::SENSITIVE_KEY, $name)) {
                continue;
            }
            if (is_array($value)) {
                $safe[$name] = $this->metadata($value, $depth + 1);
            } elseif (is_bool($value) || is_int($value) || $value === null) {
                $safe[$name] = $value;
            } elseif (is_float($value)) {
                $safe[$name] = is_finite($value) ? $value : null;
            } elseif (is_string($value)) {
                $safe[$name] = $this->text($value, 1000);
            }
        }

        return $safe;
    }

    public function text(string $value, int $limit = 4000): string
    {
        $value = preg_replace('/\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b/i', '[e-mail masqué]', $value) ?? '';
        $value = preg_replace('/(?<![\w])\+?(?:\d[\s().-]*){8,15}(?![\w])/u', '[coordonnée masquée]', $value) ?? '';
        $value = preg_replace('/\b(?:sk|pk|rk)_(?:live|test)_[A-Za-z0-9]+\b|\bwhsec_[A-Za-z0-9]+\b/', '[clé masquée]', $value) ?? '';
        $value = preg_replace('/\beyJ[A-Za-z0-9_-]{20,}\.[A-Za-z0-9_.-]+\b/', '[jeton masqué]', $value) ?? '';
        $value = preg_replace('/(?<!\d)(?:\d[ -]?){12,19}(?!\d)/', '[numéro masqué]', $value) ?? '';
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';

        return $this->slice(trim($value), 0, $limit);
    }

    public function path(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }
        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) ? $this->slice($this->text($path, 500), 0, 500) : null;
    }

    private function slice(string $value, int $start, int $length): string
    {
        $slice = iconv_substr($value, $start, $length, 'UTF-8');

        return $slice === false ? substr($value, $start, $length) : $slice;
    }
}
