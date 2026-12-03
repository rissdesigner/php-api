<?php

namespace App\Services\Email;

use Illuminate\Mail\Message;

/**
 * Images pasted into an email body. Quill stores them as base64 data: URIs: they stay that way in the stored body,
 * which the CRM shows as it is, and become inline (CID) parts when the email is sent, since mail clients block
 * data: images. Only PNG, JPEG, GIF and WebP qualify; SVG can carry scripts.
 */
final class InlineImages
{
    // Possessive quantifiers: a body can hold megabytes of base64, and backtracking would hit pcre.backtrack_limit.
    private const PATTERN = '/\ssrc="data:(image\/(?:png|jpeg|gif|webp));base64,([A-Za-z0-9+\/]++={0,2}+)"/i';

    private const PLACEHOLDER = 'https://inline-image.invalid/';

    /**
     * Swaps each image for an https placeholder, so the sanitizer (http and https media only) keeps it
     * without parsing the base64. The token is random per call, so a body cannot point at another image.
     *
     * @return array{0: string, 1: array<string, string>} The HTML, and the data URI behind each placeholder.
     */
    public static function protect(string $html): array
    {
        $token = bin2hex(random_bytes(8));
        $images = [];

        $protected = preg_replace_callback(
            self::PATTERN,
            function (array $match) use ($token, &$images): string {
                $url = self::PLACEHOLDER.$token.'/'.count($images);
                $images[$url] = 'data:'.strtolower($match[1]).';base64,'.$match[2];

                return ' src="'.$url.'"';
            },
            $html
        );

        // If the regex fails the images are not protected, and the sanitizer drops them like any data: URI.
        return $protected === null ? [$html, []] : [$protected, $images];
    }

    /**
     * @param  array<string, string>  $images  From protect().
     */
    public static function restore(string $html, array $images): string
    {
        // strtr tries the longest key first, so ".../1" never replaces part of ".../10".
        return $images === [] ? $html : strtr($html, $images);
    }

    /**
     * Decoded size in bytes of each image.
     *
     * @return list<int>
     */
    public static function sizes(string $html): array
    {
        if (preg_match_all(self::PATTERN, $html, $matches) === false) {
            return [];
        }

        return array_map(
            fn (string $base64): int => intdiv(strlen($base64) * 3, 4) - substr_count(substr($base64, -2), '='),
            $matches[2]
        );
    }

    /**
     * The body without the image data, to measure its text.
     */
    public static function withoutData(string $html): string
    {
        return preg_replace(self::PATTERN, ' src=""', $html) ?? $html;
    }

    /**
     * Attaches each image to the message as an inline part and points its src at the part's cid:.
     */
    public static function embed(string $html, Message $message): string
    {
        $count = 0;

        $embedded = preg_replace_callback(
            self::PATTERN,
            function (array $match) use ($message, &$count): string {
                $mime = strtolower($match[1]);
                $extension = $mime === 'image/jpeg' ? 'jpg' : substr($mime, strlen('image/'));
                $count++;

                return ' src="'.$message->embedData(base64_decode($match[2]), "image-{$count}.{$extension}", $mime).'"';
            },
            $html
        );

        return $embedded ?? $html;
    }
}
