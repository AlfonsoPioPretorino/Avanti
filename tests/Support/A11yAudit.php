<?php

declare(strict_types=1);

namespace Tests\Support;

use Dom\Element;
use Dom\HTMLDocument;

/**
 * Lightweight static accessibility checks on rendered HTML (no browser, no npm tools): the WCAG basics we
 * can verify server side. Returns human-readable problems; an empty list means the page passed.
 */
final class A11yAudit
{
    /**
     * Full-page checks: lang="it", a non-empty <title>, exactly one <h1>, the skip link to #main, plus
     * everything in {@see fragment()}.
     *
     * @return list<string>
     */
    public static function page(string $html): array
    {
        $doc = self::parse($html);
        $problems = [];

        if ($doc->documentElement?->getAttribute('lang') !== 'it') {
            $problems[] = 'html[lang] is not "it"';
        }

        if (trim((string) $doc->querySelector('title')?->textContent) === '') {
            $problems[] = 'empty <title>';
        }

        $h1 = $doc->querySelectorAll('h1')->length;
        if ($h1 !== 1) {
            $problems[] = "expected one <h1>, found {$h1}";
        }

        if ($doc->querySelector('a[href="#main"]') === null || $doc->getElementById('main') === null) {
            $problems[] = 'missing skip link to #main';
        }

        return [...$problems, ...self::check($doc)];
    }

    /**
     * Checks for any HTML: form controls have a label, buttons and links have an accessible name, images
     * have alt, ids are unique and aria-describedby / aria-labelledby point to existing elements.
     *
     * @return list<string>
     */
    public static function fragment(string $html): array
    {
        return self::check(self::parse('<!DOCTYPE html><html><body>'.$html.'</body></html>'));
    }

    /** @return list<string> */
    private static function check(HTMLDocument $doc): array
    {
        $problems = [];

        foreach ($doc->querySelectorAll('input, select, textarea') as $control) {
            $type = strtolower($control->getAttribute('type') ?? 'text');
            if (in_array($type, ['hidden', 'submit', 'button', 'reset', 'image'], true)) {
                continue;
            }
            if (! self::hasLabel($doc, $control)) {
                $problems[] = 'unlabelled control: '.self::describe($control);
            }
        }

        foreach ($doc->querySelectorAll('button, a[href]') as $control) {
            if (self::accessibleName($doc, $control) === '') {
                $problems[] = 'no accessible name: '.self::describe($control);
            }
        }

        foreach ($doc->querySelectorAll('img') as $img) {
            if (! $img->hasAttribute('alt') && ! $img->hasAttribute(':alt')) {
                $problems[] = 'img without alt: '.self::describe($img);
            }
        }

        $seen = [];
        foreach ($doc->querySelectorAll('[id]') as $element) {
            $id = (string) $element->getAttribute('id');
            if (isset($seen[$id])) {
                $problems[] = "duplicate id \"{$id}\"";
            }
            $seen[$id] = true;
        }

        foreach ($doc->querySelectorAll('[aria-describedby], [aria-labelledby]') as $element) {
            foreach (['aria-describedby', 'aria-labelledby'] as $attribute) {
                foreach (preg_split('/\s+/', trim((string) $element->getAttribute($attribute))) ?: [] as $ref) {
                    if ($ref !== '' && $doc->getElementById($ref) === null) {
                        $problems[] = "{$attribute} points to missing #{$ref}: ".self::describe($element);
                    }
                }
            }
        }

        return array_values(array_unique($problems));
    }

    private static function hasLabel(HTMLDocument $doc, Element $control): bool
    {
        if (trim((string) $control->getAttribute('aria-label')) !== '' || $control->hasAttribute('aria-labelledby')) {
            return true;
        }

        $id = $control->getAttribute('id');
        if ($id !== null && $id !== '' && $doc->querySelector('label[for="'.addcslashes($id, '"\\').'"]') !== null) {
            return true;
        }

        return $control->closest('label') !== null;
    }

    private static function accessibleName(HTMLDocument $doc, Element $element): string
    {
        foreach (['aria-label', 'title'] as $attribute) {
            $value = trim((string) $element->getAttribute($attribute));
            if ($value !== '') {
                return $value;
            }
        }

        // Alpine-bound names (`:aria-label`, `x-text`) are filled in the browser.
        if ($element->hasAttribute(':aria-label') || $element->hasAttribute('x-text')) {
            return 'dynamic';
        }

        if ($element->hasAttribute('aria-labelledby')) {
            return trim((string) $doc->getElementById((string) $element->getAttribute('aria-labelledby'))?->textContent);
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', (string) $element->textContent));
        foreach ($element->querySelectorAll('img[alt]') as $img) {
            $text .= trim((string) $img->getAttribute('alt'));
        }

        return trim($text);
    }

    private static function describe(Element $element): string
    {
        return mb_substr((string) preg_replace('/\s+/', ' ', $element->ownerDocument?->saveHtml($element) ?? $element->tagName), 0, 160);
    }

    private static function parse(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString($html, LIBXML_NOERROR | \Dom\HTML_NO_DEFAULT_NS);
    }
}
