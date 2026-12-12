<?php
declare(strict_types=1);

namespace Core;

use DOMAttr;
use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * DOM-based allow-list sanitizer for content written by users who do not hold
 * the unfiltered_html capability. It mirrors the approach of SvgSanitizer and
 * runs on the server, so a disabled JavaScript editor cannot bypass it.
 */
final class HtmlSanitizer
{
    /** Elements kept as-is. */
    private const ALLOWED = [
        'a', 'abbr', 'b', 'blockquote', 'br', 'caption', 'cite', 'code', 'col',
        'colgroup', 'dd', 'del', 'details', 'div', 'dl', 'dt', 'em', 'figcaption',
        'figure', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i', 'img', 'ins',
        'kbd', 'li', 'mark', 'ol', 'p', 'pre', 'q', 's', 'section', 'small',
        'span', 'strong', 'sub', 'summary', 'sup', 'table', 'tbody', 'td',
        'tfoot', 'th', 'thead', 'time', 'tr', 'u', 'ul', 'audio', 'video',
        'source', 'picture',
    ];

    /** Elements removed together with their content. */
    private const DROP = [
        'script', 'style', 'iframe', 'object', 'embed', 'form', 'input',
        'button', 'textarea', 'select', 'option', 'optgroup', 'meta', 'link',
        'base', 'noscript', 'template', 'svg', 'math', 'applet', 'frame',
        'frameset', 'portal',
    ];

    private const GLOBAL_ATTRIBUTES = [
        'class', 'id', 'title', 'lang', 'dir', 'role', 'tabindex', 'hidden',
    ];

    private const TAG_ATTRIBUTES = [
        'a'          => ['href', 'target', 'rel', 'name', 'download'],
        'img'        => ['src', 'alt', 'width', 'height', 'loading', 'decoding', 'srcset', 'sizes'],
        'audio'      => ['src', 'controls', 'loop', 'muted', 'preload', 'width', 'height'],
        'video'      => ['src', 'controls', 'loop', 'muted', 'preload', 'width', 'height', 'poster', 'playsinline'],
        'source'     => ['src', 'srcset', 'type', 'media', 'sizes'],
        'blockquote' => ['cite'],
        'q'          => ['cite'],
        'del'        => ['cite', 'datetime'],
        'ins'        => ['cite', 'datetime'],
        'time'       => ['datetime'],
        'ol'         => ['start', 'reversed', 'type'],
        'li'         => ['value'],
        'details'    => ['open'],
        'table'      => ['summary'],
        'td'         => ['colspan', 'rowspan', 'headers', 'scope', 'align', 'valign'],
        'th'         => ['colspan', 'rowspan', 'headers', 'scope', 'align', 'valign', 'abbr'],
        'col'        => ['span', 'width'],
        'colgroup'   => ['span', 'width'],
        'hr'         => ['width', 'size', 'noshade'],
    ];

    public static function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $previous = libxml_use_internal_errors(true);
        $doc = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="modo-sanitize-root">'
            . $html . '</div></body></html>';

        if (!$doc->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET)) {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            return '';
        }

        $xpath = new DOMXPath($doc);
        $root = $xpath->query('//*[@id="modo-sanitize-root"]')->item(0);
        if (!$root instanceof DOMElement) {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            return '';
        }

        self::cleanNode($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $doc->saveHTML($child);
        }

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return trim($output);
    }

    /** Sanitizes the HTML-ish custom field values stored in a revision JSON. */
    public static function sanitizeMetaJson(string $json): string
    {
        $fields = json_decode($json, true);
        if (!is_array($fields)) {
            return $json;
        }

        $htmlTypes = ['text', 'textarea', 'html', 'richtext', 'tinymce'];
        foreach ($fields as &$field) {
            if (!is_array($field)) {
                continue;
            }
            if (in_array((string) ($field['type'] ?? 'text'), $htmlTypes, true)) {
                $field['value'] = self::sanitize((string) ($field['value'] ?? ''));
            }
        }
        unset($field);

        $encoded = json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($encoded) ? $encoded : $json;
    }

    private static function cleanNode(DOMNode $node): void
    {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof DOMComment) {
                $node->removeChild($child);
                continue;
            }
            if (!$child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->nodeName);

            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);
                continue;
            }

            if (!in_array($tag, self::ALLOWED, true)) {
                // Keep the text and safe descendants of unknown wrappers.
                self::cleanNode($child);
                while ($child->firstChild !== null) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            self::cleanAttributes($child, $tag);
            self::cleanNode($child);
        }
    }

    private static function cleanAttributes(DOMElement $element, string $tag): void
    {
        $allowed = array_merge(
            self::GLOBAL_ATTRIBUTES,
            self::TAG_ATTRIBUTES[$tag] ?? []
        );

        $attributes = [];
        foreach ($element->attributes as $attribute) {
            if ($attribute instanceof DOMAttr) {
                $attributes[] = $attribute;
            }
        }

        foreach ($attributes as $attribute) {
            $name = strtolower($attribute->nodeName);
            $value = $attribute->value;

            if (str_starts_with($name, 'on')) {
                $element->removeAttributeNode($attribute);
                continue;
            }

            // Data and ARIA attributes are inert. Keep them for themes/plugins.
            if (str_starts_with($name, 'data-') || str_starts_with($name, 'aria-')) {
                continue;
            }

            if (!in_array($name, $allowed, true)) {
                $element->removeAttributeNode($attribute);
                continue;
            }

            if ($name === 'class') {
                $clean = preg_replace('/[^A-Za-z0-9_\-\s]/', '', $value);
                $element->setAttribute('class', trim((string) $clean));
                continue;
            }

            if ($name === 'id') {
                $clean = preg_replace('/[^A-Za-z0-9_\-:.]/', '', $value);
                $element->setAttribute('id', (string) $clean);
                continue;
            }

            if ($name === 'target') {
                if (!in_array(strtolower($value), ['_blank', '_self', '_parent', '_top'], true)) {
                    $element->removeAttribute('target');
                }
                continue;
            }

            if ($name === 'srcset') {
                if (!self::isSafeSrcset($value, $tag)) {
                    $element->removeAttribute('srcset');
                }
                continue;
            }

            if (in_array($name, ['href', 'src', 'cite', 'poster'], true)) {
                if (!self::isSafeUrl($value, $tag)) {
                    $element->removeAttribute($name);
                }
            }
        }

        if ($tag === 'a' && strtolower($element->getAttribute('target')) === '_blank') {
            $rel = trim($element->getAttribute('rel'));
            $tokens = preg_split('/\s+/', $rel) ?: [];
            foreach (['noopener', 'noreferrer'] as $required) {
                if (!in_array($required, $tokens, true)) {
                    $tokens[] = $required;
                }
            }
            $element->setAttribute('rel', trim(implode(' ', array_filter($tokens))));
        }
    }

    private static function isSafeUrl(string $url, string $tag): bool
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '') {
            return true;
        }

        $compact = preg_replace('/[\x00-\x20\x7F]+/', '', $url);
        if (!is_string($compact)) {
            return false;
        }

        if (str_starts_with($compact, '#')) {
            return true;
        }

        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $compact, $matches) !== 1) {
            // Relative URL, protocol-relative URL or a fragment.
            return true;
        }

        $scheme = strtolower($matches[1]);
        if (in_array($scheme, ['http', 'https', 'mailto', 'tel'], true)) {
            return true;
        }

        if ($scheme === 'data' && $tag === 'img' && preg_match('#^data:image/[a-z0-9.+-]+[;,]?#i', $compact) === 1) {
            return true;
        }

        return false;
    }

    private static function isSafeSrcset(string $srcset, string $tag): bool
    {
        foreach (explode(',', $srcset) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '') {
                continue;
            }
            $parts = preg_split('/\s+/', $candidate);
            $url = (string) ($parts[0] ?? '');
            if ($url !== '' && !self::isSafeUrl($url, $tag)) {
                return false;
            }
        }

        return true;
    }
}
