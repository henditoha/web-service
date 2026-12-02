<?php

declare(strict_types=1);

final class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'a', 'blockquote', 'br', 'b', 'code', 'div', 'em', 'h1', 'h2', 'h3', 'h4',
        'hr', 'i', 'img', 'li', 'ol', 'p', 'pre', 'span', 'strong', 'table', 'tbody',
        'td', 'th', 'thead', 'tr', 'u', 'ul',
    ];

    public static function sanitize(string $html): string
    {
        if (!class_exists(DOMDocument::class)) {
            return nl2br(htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div id="sanitized-root">' . $html . '</div>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('sanitized-root');
        if (!$root) {
            return '';
        }

        self::sanitizeChildren($root);
        $result = '';
        foreach ($root->childNodes as $child) {
            $result .= $document->saveHTML($child);
        }

        return $result;
    }

    private static function sanitizeChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof DOMElement) {
                $tag = strtolower($node->tagName);
                if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                    if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form'], true)) {
                        $parent->removeChild($node);
                    } else {
                        self::sanitizeChildren($node);
                        while ($node->firstChild) {
                            $parent->insertBefore($node->firstChild, $node);
                        }
                        $parent->removeChild($node);
                    }
                    continue;
                }

                $allowedAttributes = $tag === 'a'
                    ? ['href']
                    : ($tag === 'img' ? ['src', 'alt'] : []);
                foreach (iterator_to_array($node->attributes) as $attribute) {
                    $name = strtolower($attribute->name);
                    if (!in_array($name, $allowedAttributes, true)) {
                        $node->removeAttributeNode($attribute);
                    }
                }

                if ($tag === 'a' && $node->hasAttribute('href')
                    && !self::isSafeUrl($node->getAttribute('href'), false)) {
                    $node->removeAttribute('href');
                }
                if ($tag === 'img' && $node->hasAttribute('src')
                    && !self::isSafeUrl($node->getAttribute('src'), true)) {
                    $node->removeAttribute('src');
                }

                self::sanitizeChildren($node);
            }
        }
    }

    private static function isSafeUrl(string $url, bool $image): bool
    {
        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x20\\\\]/', $url) === 1 || str_starts_with($url, '//')) {
            return false;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);
        if ($scheme !== null) {
            if (!in_array(strtolower((string)$scheme), ['http', 'https'], true)) {
                return false;
            }
            return !$image;
        }

        if ($image) {
            return str_starts_with($url, '/') || str_starts_with($url, 'uploads/');
        }

        return str_starts_with($url, '/') || str_starts_with($url, '#') || !str_starts_with($url, ':');
    }
}
