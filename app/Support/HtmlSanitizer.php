<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Allow-list sanitizer for inbound email HTML. Output is additionally rendered inside a
 * sandboxed iframe with a restrictive CSP, so this is defence in depth.
 */
class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'a', 'b', 'blockquote', 'br', 'center', 'code', 'div', 'em', 'font', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i',
        'img', 'li', 'ol', 'p', 'pre', 'small', 'span', 'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th',
        'thead', 'tr', 'u', 'ul',
    ];

    private const ALLOWED_ATTRS = ['href', 'src', 'alt', 'title', 'width', 'height', 'align', 'colspan', 'rowspan', 'style', 'color'];

    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $doc = new DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="__root">'.$html.'</div>', LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $root = $doc->getElementById('__root');
        if (! $root) {
            return e(strip_tags($html));
        }
        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    private static function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'link', 'meta', 'svg', 'math', 'base', 'frame', 'frameset'], true)) {
                    $node->removeChild($child);

                    continue;
                }
                if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                    // unwrap: keep text content, drop the element
                    self::walk($child);
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);

                    continue;
                }
                foreach (iterator_to_array($child->attributes) as $attr) {
                    $name = strtolower($attr->name);
                    $value = trim($attr->value);
                    $keep = in_array($name, self::ALLOWED_ATTRS, true);
                    if ($keep && in_array($name, ['href', 'src'], true)) {
                        $keep = (bool) preg_match('#^(https?:|mailto:)#i', $value);
                    }
                    if ($keep && $name === 'style') {
                        $keep = ! preg_match('/expression|javascript:|url\s*\(|@import|behavior/i', $value);
                    }
                    if (! $keep) {
                        $child->removeAttribute($attr->name);
                    }
                }
                if ($tag === 'a') {
                    $child->setAttribute('rel', 'noopener noreferrer nofollow');
                    $child->setAttribute('target', '_blank');
                }
                if ($tag === 'img') {
                    // Block remote tracking pixels by default; store original for "load images" opt-in.
                    if ($child->hasAttribute('src')) {
                        $child->setAttribute('data-blocked-src', $child->getAttribute('src'));
                        $child->removeAttribute('src');
                    }
                }
                self::walk($child);
            } elseif ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
                $node->removeChild($child);
            }
        }
    }
}
