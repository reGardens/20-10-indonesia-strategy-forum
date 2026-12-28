<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Server-side HTML sanitizer berbasis whitelist untuk konten editor (Artikel & Surat Pembaca).
 *
 * Mencegah Stored XSS dengan membuang tag berbahaya (<script>, <iframe>, <svg>, <style>, <form>, dll.),
 * atribut event handler (on*), serta skema URL berbahaya (javascript:, vbscript:, data:text/html, data:image/svg+xml).
 */
class HtmlSanitizer
{
    /** @var list<string> */
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins',
        'sub', 'sup', 'mark', 'small',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'hr',
        'a', 'img', 'span', 'div', 'figure', 'figcaption',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
    ];

    /** Tag yang seluruh isinya wajib dibuang total (bukan sekadar di-unwrap). */
    private const DROP_CONTENT_TAGS = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed',
        'applet', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select',
        'option', 'meta', 'link', 'base', 'noscript', 'template',
    ];

    /** @var array<string, list<string>> */
    private const ALLOWED_ATTRS = [
        '*' => ['class', 'style'],
        'a' => ['href', 'target', 'rel', 'title'],
        'img' => ['src', 'alt', 'title', 'width', 'height'],
        'span' => ['data-weight'],
        'div' => ['data-baca-juga'],
        'mark' => ['data-color'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan'],
    ];

    /** Properti CSS aman yang dipakai TipTap RichTextEditor. */
    private const ALLOWED_CSS_PROPERTIES = [
        'color',
        'background-color',
        'font-family',
        'font-size',
        'font-weight',
        'font-style',
        'text-align',
        'text-decoration',
    ];

    public static function clean(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        $trimmed = trim($html);
        if ($trimmed === '') {
            return '';
        }

        // Plain text tanpa tag HTML tetap aman dikembalikan apa adanya.
        if (! str_contains($trimmed, '<') && ! str_contains($trimmed, '>')) {
            return $html;
        }

        $wrapped = '<?xml encoding="utf-8" ?><div id="__isf_sanitize_root__">' . $html . '</div>';
        $dom = new DOMDocument('1.0', 'UTF-8');

        $prevUseErrors = libxml_use_internal_errors(true);
        try {
            $loaded = $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }

        if (! $loaded) {
            return e(strip_tags($html));
        }

        $root = $dom->getElementById('__isf_sanitize_root__');
        if (! $root) {
            return '';
        }

        self::sanitizeChildren($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        return $output;
    }

    /**
     * Validasi URL aman untuk tautan eksternal/internal (`href` / `link_url`).
     */
    public static function isSafeLinkUrl(string $url): bool
    {
        $clean = self::normalizeControlChars($url);
        if ($clean === '' || str_starts_with($clean, '//')) {
            return false;
        }

        if (str_starts_with($clean, '/') || str_starts_with($clean, '#')) {
            return ! str_starts_with($clean, '/\\');
        }

        if (! preg_match('/^([a-z][a-z0-9+\-.]*):/i', $clean, $m)) {
            return false;
        }

        return in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel'], true);
    }

    /**
     * Validasi URL sumber gambar aman (`src` / `image_url`), menolak `data:image/svg+xml`.
     */
    public static function isSafeImageUrl(string $url): bool
    {
        $clean = self::normalizeControlChars($url);
        if ($clean === '' || str_starts_with($clean, '//')) {
            return false;
        }

        if (str_starts_with($clean, '/')) {
            return ! str_starts_with($clean, '/\\');
        }

        if (preg_match('#^data:image/(png|jpeg|jpg|gif|webp);base64,[A-Za-z0-9+/=]+$#i', $clean)) {
            return true;
        }

        if (! preg_match('/^([a-z][a-z0-9+\-.]*):/i', $clean, $m)) {
            return false;
        }

        return in_array(strtolower($m[1]), ['http', 'https'], true);
    }

    private static function sanitizeChildren(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $node) {
            if ($node->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($node);
                continue;
            }

            if ($node->nodeType !== XML_ELEMENT_NODE || ! ($node instanceof DOMElement)) {
                continue;
            }

            $tag = strtolower($node->tagName);

            if (in_array($tag, self::DROP_CONTENT_TAGS, true)) {
                $parent->removeChild($node);
                continue;
            }

            // Rekursif bersihkan anak terlebih dahulu sebelum unwrap agar aman.
            self::sanitizeChildren($node);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                self::unwrapElement($parent, $node);
                continue;
            }

            self::sanitizeAttributes($node, $tag);
        }
    }

    private static function unwrapElement(DOMNode $parent, DOMElement $element): void
    {
        while ($element->firstChild) {
            $parent->insertBefore($element->firstChild, $element);
        }
        $parent->removeChild($element);
    }

    private static function sanitizeAttributes(DOMElement $element, string $tag): void
    {
        $allowedForTag = array_merge(
            self::ALLOWED_ATTRS['*'] ?? [],
            self::ALLOWED_ATTRS[$tag] ?? []
        );

        $attrNames = [];
        foreach ($element->attributes as $attr) {
            $attrNames[] = $attr->name;
        }

        foreach ($attrNames as $name) {
            $lower = strtolower($name);
            $val = $element->getAttribute($name);

            if (str_starts_with($lower, 'on') || ! in_array($lower, $allowedForTag, true)) {
                $element->removeAttribute($name);
                continue;
            }

            if ($lower === 'href') {
                if (! self::isSafeLinkUrl($val)) {
                    $element->removeAttribute($name);
                }
                continue;
            }

            if ($lower === 'src') {
                if (! self::isSafeImageUrl($val)) {
                    $element->removeAttribute($name);
                }
                continue;
            }

            if ($lower === 'target') {
                if (! in_array($val, ['_blank', '_self'], true)) {
                    $element->removeAttribute($name);
                }
                continue;
            }

            if ($lower === 'style') {
                $cleanStyle = self::sanitizeStyle($val);
                if ($cleanStyle === '') {
                    $element->removeAttribute('style');
                } else {
                    $element->setAttribute('style', $cleanStyle);
                }
                continue;
            }

            if (in_array($lower, ['colspan', 'rowspan', 'width', 'height'], true)) {
                if (! preg_match('/^\d{1,4}$/', trim($val))) {
                    $element->removeAttribute($name);
                }
            }
        }

        if ($tag === 'a' && $element->getAttribute('target') === '_blank') {
            $element->setAttribute('rel', 'noopener noreferrer');
        }
    }

    private static function sanitizeStyle(string $style): string
    {
        $lower = strtolower($style);
        if (
            str_contains($lower, 'expression')
            || str_contains($lower, 'javascript')
            || str_contains($lower, 'vbscript')
            || str_contains($lower, 'url(')
            || str_contains($lower, '/*')
        ) {
            return '';
        }

        $safe = [];
        foreach (explode(';', $style) as $decl) {
            if (! str_contains($decl, ':')) {
                continue;
            }
            [$prop, $val] = array_map('trim', explode(':', $decl, 2));
            $propLower = strtolower($prop);

            if (! in_array($propLower, self::ALLOWED_CSS_PROPERTIES, true)) {
                continue;
            }

            if ($propLower === 'font-family') {
                if (preg_match('/^[a-zA-Z0-9., \-\'"]+$/', $val)) {
                    $safe[] = "{$propLower}: {$val}";
                }
            } elseif (preg_match('/^[#a-zA-Z0-9.,()% \-_]+$/', $val)) {
                $safe[] = "{$propLower}: {$val}";
            }
        }

        return implode('; ', $safe);
    }

    private static function normalizeControlChars(string $value): string
    {
        // Hilangkan kontrol ASCII & whitespace tersembunyi sebelum memeriksa skema URI.
        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[\x00-\x20\x7F]+/', '', $decoded) ?? '');
    }
}
