<?php

namespace App\Helpers;

/**
 * Allow-list cleaner for rich text (product descriptions) and for JSON-LD schema markup. Keeps ordinary formatting
 * (headings, lists, links, images, tables, colours) and removes everything that can run script: script / iframe /
 * object / form tags, on* attributes, javascript: and non-image data: URLs, and CSS that can load or execute things.
 */
class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'hr', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'sub', 'sup', 'small', 'mark',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code',
        'a', 'img', 'figure', 'figcaption',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'colgroup', 'col',
    ];

    /** Removed together with everything inside them. */
    private const DROP_TAGS = ['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'input',
        'button', 'select', 'textarea', 'link', 'meta', 'base', 'svg', 'math', 'noscript', 'template', 'audio', 'video', 'source'];

    private const ALLOWED_ATTRS = [
        '*' => ['class', 'style', 'title', 'align'],
        'a' => ['href', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height'],
        'td' => ['colspan', 'rowspan', 'width', 'height'],
        'th' => ['colspan', 'rowspan', 'width', 'height'],
        'table' => ['width', 'border', 'cellpadding', 'cellspacing'],
        'col' => ['span', 'width'],
    ];

    /**
     * For names and labels (brands, attributes and their values): drops anything that looks like an HTML tag but keeps
     * ordinary text such as "< 5 kg" or "Ben & Jerry's" (strip_tags would cut the text after a lone "<").
     */
    public static function plainText($text): string
    {
        // Anything that is not a plain value (an array sent in its place) is no text at all.
        $text = is_scalar($text) ? (string) $text : '';
        $text = preg_replace('/<\/?[a-zA-Z!?][^>]*>?/', '', (string) $text);
        return trim(str_replace("\0", '', $text));
    }

    public static function clean(?string $html): string
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return '';
        }

        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('__root');
        if (!$root) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8');
        }
        self::cleanChildren($root);

        $out = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $out .= $doc->saveHTML($child);
        }
        return $out;
    }

    private static function cleanChildren(\DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof \DOMComment || $node instanceof \DOMProcessingInstruction) {
                $parent->removeChild($node);
                continue;
            }
            if (!($node instanceof \DOMElement)) {
                continue;
            }
            $tag = strtolower($node->nodeName);
            if (in_array($tag, self::DROP_TAGS, true)) {
                $parent->removeChild($node);
                continue;
            }
            self::cleanChildren($node);
            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                // Unknown tag: keep its (already cleaned) content, drop the tag.
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }
            self::cleanAttributes($node, $tag);
        }
    }

    private static function cleanAttributes(\DOMElement $node, string $tag): void
    {
        $allowed = array_merge(self::ALLOWED_ATTRS['*'], self::ALLOWED_ATTRS[$tag] ?? []);
        foreach (iterator_to_array($node->attributes) as $attr) {
            $name = strtolower($attr->nodeName);
            $value = $attr->nodeValue;
            if (!in_array($name, $allowed, true)
                || ($name === 'href' && !self::safeUrl($value, false))
                || ($name === 'src' && !self::safeUrl($value, true))
                || ($name === 'style' && !self::safeStyle($value))) {
                $node->removeAttribute($attr->nodeName);
            }
        }
        if ($tag === 'a' && $node->hasAttribute('target')) {
            $node->setAttribute('rel', 'noopener noreferrer');
        }
    }

    private static function safeUrl(string $url, bool $image): bool
    {
        $url = trim(preg_replace('/[\x00-\x20]+/', '', $url));
        if ($url === '' || str_starts_with($url, '#') || str_starts_with($url, '/') || str_starts_with($url, '?')) {
            return true;
        }
        if (preg_match('/^(https?:|mailto:|tel:)/i', $url)) {
            return !preg_match('/^(mailto:|tel:)/i', $url) || !$image;
        }
        if ($image && preg_match('/^data:image\/(png|jpe?g|gif|webp);base64,[a-z0-9+\/=]+$/i', $url)) {
            return true;
        }
        // A relative path ("images/a.png") has no scheme; anything with a scheme that is not listed is refused.
        return !preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url);
    }

    private static function safeStyle(string $style): bool
    {
        return !preg_match('/expression|javascript|vbscript|url\s*\(|@import|behavior|-moz-binding|[<>\\\\]/i', $style);
    }

    /**
     * JSON-LD schema markup: valid JSON, optionally wrapped in <script type="application/ld+json">. Returns the markup
     * re-encoded so no string inside it can close the script tag, '' for empty, or null when it is not valid JSON.
     */
    public static function schemaMarkup(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        $wrapped = false;
        if (preg_match('/^<script\b[^>]*type\s*=\s*["\']application\/ld\+json["\'][^>]*>(.*)<\/script>$/is', $value, $m)) {
            $value = trim($m[1]);
            $wrapped = true;
        }
        $data = json_decode($value, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            return null;
        }
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        return $wrapped ? '<script type="application/ld+json">' . $json . '</script>' : $json;
    }
}
