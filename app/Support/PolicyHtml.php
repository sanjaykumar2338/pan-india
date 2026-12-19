<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class PolicyHtml
{
    public static function sanitize(string $html): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $body = $dom->getElementsByTagName('body')->item(0);
        if (! $body) {
            return '';
        }
        self::clean($body);
        $result = '';
        foreach ($body->childNodes as $child) {
            $result .= $dom->saveHTML($child);
        }

        return $result;
    }

    private static function clean(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof DOMElement) {
                if (in_array(strtolower($node->tagName), ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'input', 'button'], true)) {
                    $parent->removeChild($node);

                    continue;
                }
                self::clean($node);
                if (! in_array(strtolower($node->tagName), ['h1', 'h2', 'h3', 'h4', 'p', 'ul', 'ol', 'li', 'strong', 'em', 'b', 'i', 'br', 'div', 'a'], true)) {
                    while ($node->firstChild) {
                        $parent->insertBefore($node->firstChild, $node);
                    }
                    $parent->removeChild($node);

                    continue;
                }
                foreach (iterator_to_array($node->attributes) as $attribute) {
                    $allowedClass = $attribute->name === 'class' && in_array($attribute->value, ['contact-box', 'updated'], true);
                    $allowedHref = $node->tagName === 'a' && $attribute->name === 'href'
                        && preg_match('~^(https://|mailto:|tel:)~i', $attribute->value)
                        && ! preg_match('/[\x00-\x20]/', $attribute->value);
                    if (! $allowedClass && ! $allowedHref) {
                        $node->removeAttribute($attribute->name);
                    }
                }
            } elseif ($node->nodeType !== XML_TEXT_NODE) {
                $parent->removeChild($node);
            }
        }
    }
}
