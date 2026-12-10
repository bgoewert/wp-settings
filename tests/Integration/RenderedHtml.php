<?php

declare(strict_types=1);

namespace BGoewert\WP_Settings\Tests\Integration;

/**
 * Query rendered markup as a browser reads it, so a test does not depend on attribute order or spacing.
 */
trait RenderedHtml
{
    /**
     * The elements an XPath query finds in an HTML fragment.
     *
     * @return list<\DOMElement>
     */
    private static function elements(string $html, string $xpath): array
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>', LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $found = [];
        foreach ((new \DOMXPath($document))->query($xpath) ?: [] as $node) {
            if ($node instanceof \DOMElement) {
                $found[] = $node;
            }
        }

        return $found;
    }

    /** The one element an XPath query finds, failing the test when there is not exactly one. */
    private static function element(string $html, string $xpath): \DOMElement
    {
        $found = self::elements($html, $xpath);
        self::assertCount(1, $found, "Expected one element for $xpath");

        return $found[0];
    }
}
