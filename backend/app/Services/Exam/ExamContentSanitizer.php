<?php

namespace App\Services\Exam;

/**
 * Allow-list sanitizer for the rich text a teacher writes into an exam:
 * general exam instructions, section instructions and shared material.
 *
 * The stored value is plain HTML (paragraphs, lists, tables, emphasis), so
 * the student clients can render it directly. Everything that can execute
 * script — script/iframe/object/embed elements, event handler attributes,
 * javascript: URLs — is removed before the value reaches the database.
 */
final class ExamContentSanitizer
{
    /** Elements that survive sanitization. */
    private const ALLOWED_TAGS = [
        'p', 'br', 'hr', 'div', 'span',
        'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'mark',
        'ul', 'ol', 'li',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'blockquote', 'code', 'pre',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
        'a', 'img', 'figure', 'figcaption',
    ];

    /** Attributes that survive sanitization. */
    private const ALLOWED_ATTRIBUTES = [
        'href', 'title', 'alt', 'class', 'id', 'target', 'rel',
        'colspan', 'rowspan', 'align',
    ];

    /** Elements removed together with everything inside them. */
    private const STRIPPED_BLOCKS = [
        'script', 'style', 'iframe', 'object', 'embed', 'form',
        'noscript', 'template', 'svg', 'math', 'meta', 'link', 'base',
    ];

    private const SAFE_URL_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /**
     * Sanitize a rich-text fragment.
     */
    public static function clean(?string $html): string
    {
        $html = (string) $html;

        if (trim($html) === '') {
            return '';
        }

        // 1. Drop dangerous elements *with their content* before parsing.
        $blocks = implode('|', self::STRIPPED_BLOCKS);
        $html = preg_replace('#<(' . $blocks . ')\b[^>]*>.*?</\1\s*>#is', '', $html) ?? $html;
        $html = preg_replace('#<(' . $blocks . ')\b[^>]*\/?>#is', '', $html) ?? $html;

        // 2. Parse and walk the DOM.
        if (! class_exists(\DOMDocument::class)) {
            return trim(strip_tags($html, '<' . implode('><', self::ALLOWED_TAGS) . '>'));
        }

        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="utf-8" ?><div data-root="1">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = null;
        foreach ($document->getElementsByTagName('div') as $candidate) {
            if ($candidate->getAttribute('data-root') === '1') {
                $root = $candidate;
                break;
            }
        }

        if ($root === null) {
            return trim(strip_tags($html, '<' . implode('><', self::ALLOWED_TAGS) . '>'));
        }

        self::sanitizeChildren($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return trim($output);
    }

    /**
     * Recursively sanitize the children of a node.
     */
    private static function sanitizeChildren(\DOMNode $node): void
    {
        // Iterate over a snapshot: the live NodeList shifts while we mutate.
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof \DOMComment) {
                $child->parentNode?->removeChild($child);
                continue;
            }

            if (! $child instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($child->nodeName);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                // Unknown element: keep its text, drop the element itself.
                self::sanitizeChildren($child);
                self::unwrap($child);
                continue;
            }

            self::stripAttributes($child);

            if ($tag === 'a' || $tag === 'img') {
                self::enforceSafeUrl($child);
            }

            self::sanitizeChildren($child);
        }
    }

    /**
     * Remove every attribute that is not explicitly allowed.
     */
    private static function stripAttributes(\DOMElement $element): void
    {
        if (! $element->hasAttributes()) {
            return;
        }

        $names = [];
        foreach ($element->attributes as $attribute) {
            $names[] = $attribute->nodeName;
        }

        foreach ($names as $name) {
            $lower = strtolower($name);

            if (in_array($lower, self::ALLOWED_ATTRIBUTES, true)) {
                continue;
            }

            // on* handlers, style attributes and data-* payloads never survive.
            $element->removeAttribute($name);
        }
    }

    /**
     * Reject javascript:/data: URLs on links and images.
     */
    private static function enforceSafeUrl(\DOMElement $element): void
    {
        $attribute = $element->nodeName === 'img' ? 'src' : 'href';

        if (! $element->hasAttribute($attribute)) {
            return;
        }

        $url = trim($element->getAttribute($attribute));

        if ($url === '') {
            $element->removeAttribute($attribute);
            return;
        }

        // Relative and protocol-relative URLs are fine.
        if (str_starts_with($url, '/') || str_starts_with($url, '#') || str_starts_with($url, '?')) {
            return;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if ($scheme === '' || in_array($scheme, self::SAFE_URL_SCHEMES, true)) {
            return;
        }

        $element->removeAttribute($attribute);
    }

    /**
     * Replace an element with its own children.
     */
    private static function unwrap(\DOMElement $element): void
    {
        $parent = $element->parentNode;

        if ($parent === null) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }
}
