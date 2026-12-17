<?php

namespace App\Email;

final class EmailContent
{
    public function original(string $key): array
    {
        $definition = EmailCatalog::get($key);
        $html = $definition[7];
        return ['subject' => $definition[6], 'preview' => '', 'html' => $html, 'text' => $this->plainText($html), 'logo' => '', 'footer' => 'L’équipe SymBoost'];
    }

    public function validate(string $key, array $content): array
    {
        $definition = EmailCatalog::get($key);
        $subject = trim((string) ($content['subject'] ?? ''));
        $preview = trim((string) ($content['preview'] ?? ''));
        $html = trim((string) ($content['html'] ?? ''));
        if ($subject === '' || strlen($subject) > 200 || preg_match('/[\r\n]/', $subject) || $html === '' || strlen($html) > 100000 || strlen($preview) > 250) {
            throw new \InvalidArgumentException('Objet ou contenu invalide.');
        }
        foreach ([$subject, $preview, $html] as $part) {
            preg_match_all('/{{\s*([a-z_]+)\s*}}/', $part, $matches);
            $remaining = preg_replace('/{{\s*([a-z_]+)\s*}}/', '', $part);
            if (str_contains($remaining, '{{') || str_contains($remaining, '{%') || str_contains($remaining, '{#') || array_diff($matches[1], array_keys($definition[4]))) {
                throw new \InvalidArgumentException('Variable inconnue ou syntaxe interdite.');
            }
        }
        if (preg_match('/{{\s*(mot_de_passe|lien)\s*}}/', $subject.' '.$preview)) {
            throw new \InvalidArgumentException('Les secrets et liens sécurisés sont réservés au contenu.');
        }
        // HTML parsers percent-encode spaces in URL attributes.
        $html = preg_replace('/{{\s*([a-z_]+)\s*}}/', '{{$1}}', $html);
        $html = $this->sanitize($html);
        foreach ($definition[5] as $required) {
            if (!preg_match('/{{\s*'.preg_quote($required, '/').'\s*}}/', $html)) {
                throw new \InvalidArgumentException('Variable obligatoire manquante : '.$required);
            }
        }
        if (in_array($key, ['registration.verify', 'account.approved', 'account.welcome', 'account.reset'], true)
            && !preg_match('~href="{{\s*lien\s*}}"~', $html)) {
            throw new \InvalidArgumentException('Le lien sécurisé doit rester présent dans un bouton ou un lien.');
        }
        $logo = trim((string) ($content['logo'] ?? ''));
        $footer = trim((string) ($content['footer'] ?? 'L’équipe SymBoost'));
        if (($logo !== '' && (!filter_var($logo, FILTER_VALIDATE_URL) || !str_starts_with($logo, 'https://'))) || strlen($footer) > 250) {
            throw new \InvalidArgumentException('Logo HTTPS ou pied de page invalide.');
        }
        $text = $this->plainText($html);
        return compact('subject', 'preview', 'html', 'text', 'logo', 'footer');
    }

    private function plainText(string $html): string
    {
        $html = preg_replace('~<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>~is', '$2 ($1)', $html);
        return trim(html_entity_decode(strip_tags(str_ireplace(['</p>', '</div>', '</h1>', '</h2>', '</li>', '<br>', '<br/>', '<br />'], "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function sanitize(string $html): string
    {
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET);
        } finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
        $tags = ['p','div','span','h1','h2','h3','h4','strong','b','em','i','u','br','hr','a','img','ul','ol','li','table','thead','tbody','tr','td','th'];
        $walk = function (\DOMNode $node) use (&$walk, $tags): void {
            foreach (iterator_to_array($node->childNodes) as $child) {
                if ($child instanceof \DOMElement) {
                    if (!in_array(strtolower($child->tagName), $tags, true)) { $node->removeChild($child); continue; }
                    foreach (iterator_to_array($child->attributes) as $attr) {
                        $name = strtolower($attr->name); $value = trim($attr->value);
                        $ok = in_array($name, ['alt','width','height','colspan','rowspan','align','role','cellpadding','cellspacing','border'], true);
                        if ($name === 'href' && $child->tagName === 'a') {
                            $ok = preg_match('~^{{\s*lien\s*}}$~D', $value) || $this->validUrl($value);
                        }
                        if ($name === 'src' && $child->tagName === 'img') $ok = $this->validUrl($value, true);
                        if ($name === 'style') {
                            $ok = true;
                            foreach (explode(';', $value) as $rule) {
                                if (trim($rule) !== '' && !preg_match('/^\s*(color|background-color|font-size|font-weight|font-family|text-align|padding|margin|border|border-radius|line-height|width|height|text-decoration)\s*:\s*[a-z0-9#.,% pxremt-]+\s*$/iD', $rule)) { $ok = false; break; }
                            }
                        }
                        if (!$ok) $child->removeAttributeNode($attr);
                    }
                    $walk($child);
                } elseif (!$child instanceof \DOMText) { $node->removeChild($child); }
            }
        };
        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body) throw new \InvalidArgumentException('HTML invalide.');
        $walk($body);
        $result = '';
        foreach ($body->childNodes as $child) $result .= $doc->saveHTML($child);
        return $result;
    }

    public function render(string $key, array $content, array $values): array
    {
        $content = $this->validate($key, $content);
        $allowed = EmailCatalog::get($key)[4];
        foreach (EmailCatalog::get($key)[5] as $required) {
            if (!isset($values[$required]) || (string) $values[$required] === '') throw new \InvalidArgumentException('Donnée obligatoire absente.');
        }
        if (isset($values['lien']) && !$this->validUrl((string) $values['lien'])) {
            throw new \InvalidArgumentException('Lien invalide.');
        }
        $replace = static function (string $text, bool $html) use ($values, $allowed): string {
            return preg_replace_callback('/{{\s*([a-z_]+)\s*}}/', static function ($match) use ($values, $allowed, $html) {
                if (!array_key_exists($match[1], $allowed) || !array_key_exists($match[1], $values)) throw new \InvalidArgumentException('Donnée absente.');
                $value = (string) $values[$match[1]];
                return $html ? htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $value;
            }, $text);
        };
        $subject = $replace($content['subject'], false);
        if (preg_match('/[\r\n]/', $subject)) throw new \InvalidArgumentException('Objet invalide.');
        return ['subject' => $subject, 'preview' => $replace($content['preview'], true), 'html' => $replace($content['html'], true), 'text' => $replace($content['text'], false), 'logo' => $content['logo'], 'footer' => $content['footer']];
    }

    private function validUrl(string $url, bool $httpsOnly = false): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array($scheme, $httpsOnly ? ['https'] : ['http', 'https'], true)
            && !str_contains($url, '{') && !str_contains($url, '}')
            && !preg_match('/[\r\n]/', $url);
    }

    public function examples(string $key): array
    {
        $values = [];
        foreach (EmailCatalog::get($key)[4] as $name => $label) {
            $values[$name] = match ($name) {
                'lien' => 'https://example.com/demo', 'email' => 'karim@example.com',
                'mot_de_passe' => 'EXEMPLE-123', 'nom', 'commercial', 'client' => 'Karim Martin',
                'montant', 'total', 'quantite' => '50', 'date', 'expiration' => '17/12/2026',
                default => 'Exemple',
            };
        }
        return $values;
    }
}
