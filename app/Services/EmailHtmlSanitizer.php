<?php

namespace App\Services;

use App\Services\Email\ImageSizeAttributeSanitizer;
use App\Services\Email\InlineImages;
use App\Services\Email\InlineStyleAttributeSanitizer;
use DOMDocument;
use DOMElement;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class EmailHtmlSanitizer
{
    private const ALIGN = [
        'ql-align-left' => 'left',
        'ql-align-center' => 'center',
        'ql-align-right' => 'right',
        'ql-align-justify' => 'justify',
    ];

    private const SIGNATURE_IMAGE_MAX_HEIGHT = 100;

    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $elements = ['p', 'br', 'strong', 'em', 'u', 's', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'blockquote', 'span'];

        $config = (new HtmlSanitizerConfig)
            ->allowElement('a', ['href'])
            ->allowElement('img', ['src', 'alt', 'width', 'height'])
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks(false)
            ->allowMediaSchemes(['http', 'https'])
            ->allowRelativeMedias(false)
            ->dropElement('script')
            ->dropElement('style')
            ->dropElement('head')
            ->blockElement('html')
            ->blockElement('body')
            ->blockElement('div')
            ->withMaxInputLength(500_000)
            ->withAttributeSanitizer(new InlineStyleAttributeSanitizer)
            ->withAttributeSanitizer(new ImageSizeAttributeSanitizer);

        foreach ($elements as $element) {
            $config = $config->allowElement($element);
        }

        $this->sanitizer = new HtmlSanitizer($config->allowAttribute('style', '*'));
    }

    public function clean(string $html): string
    {
        return trim($this->sanitizer->sanitize($this->inlineQuillClasses($html)));
    }

    /**
     * An email body: like clean(), but keeps the PNG, JPEG, GIF and WebP images pasted into it as data: URIs.
     * They are sent inline (InlineImages::embed). Signatures go through cleanOrNull(), without them.
     */
    public function cleanBody(string $html): string
    {
        [$protected, $images] = InlineImages::protect($html);

        return InlineImages::restore($this->clean($protected), $images);
    }

    public function cleanOrNull(?string $html): ?string
    {
        $clean = $this->limitSignatureImages($this->clean($html ?? ''));

        return $clean === '' ? null : $clean;
    }

    /**
     * True when the HTML shows nothing: an empty Quill editor still sends markup such as <p><br></p>.
     */
    public function isBlank(string $html): bool
    {
        $text = html_entity_decode(strip_tags($html, '<img>'), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('/[\s\x{00A0}]+/u', '', $text) === '';
    }

    private function inlineQuillClasses(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $document = new DOMDocument;
        $internal = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML(
            '<?xml encoding="UTF-8"><div id="email-root">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($internal);

        $root = $loaded ? $document->getElementById('email-root') : null;

        if (! $root instanceof DOMElement) {
            return $html;
        }

        $this->applyQuillStyles($root);

        $converted = '';

        foreach ($root->childNodes as $child) {
            $converted .= $document->saveHTML($child);
        }

        return $converted;
    }

    /**
     * A company logo is often a large source file. Scale down every absolute image in a signature through its
     * width and height: Quill and the sanitizer drop a max-height style, and Outlook ignores it.
     * An image without a height keeps its natural size, since measuring it would mean downloading it.
     */
    private function limitSignatureImages(string $html): string
    {
        if (! str_contains($html, '<img')) {
            return $html;
        }

        $updated = preg_replace_callback(
            '/<img\b[^>]*+>/i',
            fn (array $matches): string => $this->scaleSignatureImage($matches[0]),
            $html
        );

        return is_string($updated) ? $updated : $html;
    }

    private function scaleSignatureImage(string $tag): string
    {
        $max = self::SIGNATURE_IMAGE_MAX_HEIGHT;

        if (preg_match('/\ssrc="https?:\/\/[^"]+"/i', $tag) !== 1
            || preg_match('/\sheight="(\d+)"/i', $tag, $height) !== 1
            || (int) $height[1] <= $max) {
            return $tag;
        }

        $scaled = preg_replace('/\sheight="\d+"/i', ' height="'.$max.'"', $tag) ?? $tag;

        if (preg_match('/\swidth="(\d+)"/i', $scaled, $width) === 1) {
            $newWidth = max(1, (int) round((int) $width[1] * $max / (int) $height[1]));
            $scaled = preg_replace('/\swidth="\d+"/i', ' width="'.$newWidth.'"', $scaled) ?? $scaled;
        }

        return $scaled;
    }

    private function applyQuillStyles(DOMElement $element): void
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $this->applyQuillStyles($child);
            }
        }

        $styles = [];

        foreach (preg_split('/\s+/', trim($element->getAttribute('class'))) ?: [] as $class) {
            if (isset(self::ALIGN[$class])) {
                $styles[] = 'text-align: '.self::ALIGN[$class];
            }

            if (preg_match('/^ql-indent-([1-8])$/', $class, $matches) === 1) {
                $styles[] = 'padding-left: '.((int) $matches[1] * 3).'em';
            }
        }

        if ($styles !== []) {
            $element->setAttribute('style', implode('; ', $styles));
        }

        $element->removeAttribute('class');
    }
}
