<?php

namespace App\Services\Email;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Keeps only the inline styles produced from Quill alignment and indent classes.
 */
final class InlineStyleAttributeSanitizer implements AttributeSanitizerInterface
{
    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): ?array
    {
        return ['style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $kept = [];

        foreach (explode(';', $value) as $declaration) {
            [$property, $raw] = array_pad(explode(':', $declaration, 2), 2, '');
            $property = strtolower(trim($property));
            $raw = strtolower(trim($raw));

            if ($property === 'text-align' && in_array($raw, ['left', 'center', 'right', 'justify'], true)) {
                $kept['text-align'] = 'text-align: '.$raw;
            }

            if ($property === 'padding-left' && preg_match('/^(\d+)em$/', $raw, $matches) === 1) {
                $ems = (int) $matches[1];

                if ($ems >= 3 && $ems <= 24 && $ems % 3 === 0) {
                    $kept['padding-left'] = 'padding-left: '.$ems.'em';
                }
            }
        }

        return $kept === [] ? null : implode('; ', $kept);
    }
}
