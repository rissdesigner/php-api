<?php

namespace Tests\Unit;

use App\Services\Email\InlineImages;
use App\Services\EmailHtmlSanitizer;
use PHPUnit\Framework\TestCase;

class EmailHtmlSanitizerTest extends TestCase
{
    private EmailHtmlSanitizer $sanitizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sanitizer = new EmailHtmlSanitizer;
    }

    public function test_it_drops_scripts_event_handlers_and_javascript_urls(): void
    {
        $clean = $this->sanitizer->clean(
            '<p onclick="alert(1)">Hi</p><script>alert(1)</script>'
            .'<a href="javascript:alert(1)">click</a>'
            .'<img src="javascript:alert(1)" alt="x">'
            .'<img src="/relative.png" alt="rel">'
            .'<img src="data:image/png;base64,aaaa" alt="data">'
            .'<img src="https://cdn.example.com/a.png" alt="ok">'
        );

        $this->assertStringContainsString('Hi', $clean);
        $this->assertStringContainsString('https://cdn.example.com/a.png', $clean);
        $this->assertStringNotContainsString('script', $clean);
        $this->assertStringNotContainsString('alert', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringNotContainsString('relative.png', $clean);
        $this->assertStringNotContainsString('base64', $clean);
    }

    public function test_it_turns_quill_alignment_and_indent_into_inline_styles(): void
    {
        $clean = $this->sanitizer->clean(
            '<p class="ql-align-center ql-indent-1" style="background:url(javascript:alert(1))">Cotización</p>'
        );

        $this->assertStringContainsString('text-align: center', $clean);
        $this->assertStringContainsString('padding-left: 3em', $clean);
        $this->assertStringContainsString('Cotización', $clean);
        $this->assertStringNotContainsString('ql-align', $clean);
        $this->assertStringNotContainsString('ql-indent', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringNotContainsString('background', $clean);
    }

    public function test_signature_images_are_scaled_to_100px_tall_keeping_their_ratio(): void
    {
        $this->assertSame(
            '<p><img src="https://cdn.example.com/a.png" alt="ok" width="95" height="100" /></p>',
            $this->sanitizer->cleanOrNull(
                '<p><img src="https://cdn.example.com/a.png" alt="ok" width="786" height="826" style="max-height: 400px"></p>'
            )
        );

        $this->assertSame(
            '<p><img src="https://cdn.example.com/a.png" alt="ok" width="40" height="20" /></p>',
            $this->sanitizer->cleanOrNull('<p><img src="https://cdn.example.com/a.png" alt="ok" width="40" height="20"></p>')
        );

        $this->assertSame(
            '<p><img src="https://cdn.example.com/a.png" alt="ok" /></p>',
            $this->sanitizer->cleanOrNull('<p><img src="https://cdn.example.com/a.png" alt="ok"></p>')
        );
    }

    public function test_message_bodies_keep_image_sizes_only_as_whole_pixels(): void
    {
        $this->assertSame(
            '<p><img src="https://cdn.example.com/a.png" alt="ok" width="600" height="400" /></p>',
            $this->sanitizer->clean('<p><img src="https://cdn.example.com/a.png" alt="ok" width="600" height="400"></p>')
        );

        $this->assertSame(
            '<p><img src="https://cdn.example.com/a.png" alt="ok" /></p>',
            $this->sanitizer->clean(
                '<p><img src="https://cdn.example.com/a.png" alt="ok" width="100%" height="javascript:alert(1)"></p>'
            )
        );
    }

    public function test_it_returns_empty_when_nothing_allowed_remains(): void
    {
        $this->assertSame('', $this->sanitizer->clean('<script>alert(1)</script>'));
    }

    public function test_markup_without_text_or_images_is_blank(): void
    {
        $this->assertTrue($this->sanitizer->isBlank(''));
        $this->assertTrue($this->sanitizer->isBlank('<p><br></p>'));
        $this->assertTrue($this->sanitizer->isBlank("<p>&nbsp;</p><p>\u{00A0} </p><ul><li><br></li></ul>"));

        $this->assertFalse($this->sanitizer->isBlank('<p>Hi</p>'));
        $this->assertFalse($this->sanitizer->isBlank('<p><img src="https://cdn.example.com/a.png" alt=""></p>'));
    }

    public function test_a_body_keeps_pasted_raster_images_and_drops_other_data_uris(): void
    {
        $png = 'data:image/png;base64,iVBORw0KGgo=';
        $jpeg = 'data:image/jpeg;base64,/9j/4AAQ';

        $clean = $this->sanitizer->cleanBody(
            '<p class="ql-align-center">Hi</p><p><img src="'.$png.'"><img src="'.$jpeg.'"></p>'
            .'<img src="data:image/svg+xml;base64,PHN2Zz48L3N2Zz4=">'
            .'<img src="data:text/html;base64,PHNjcmlwdD4=">'
            .'<a href="data:image/png;base64,iVBORw0KGgo=">link</a>'
            .'<img src="https://inline-image.invalid/0000000000000000/0"><script>alert(1)</script>'
        );

        $this->assertStringContainsString('text-align: center', $clean);
        $this->assertStringContainsString('src="'.$png.'"', $clean);
        $this->assertStringContainsString('src="'.$jpeg.'"', $clean);
        $this->assertSame(2, substr_count($clean, 'base64'));
        $this->assertStringNotContainsString('svg', $clean);
        $this->assertStringNotContainsString('text/html', $clean);
        $this->assertStringNotContainsString('script', $clean);
        // A placeholder typed by the user is not swapped for an image: the token is random per call.
        $this->assertStringContainsString('https://inline-image.invalid/0000000000000000/0', $clean);
    }

    public function test_signatures_and_plain_cleaning_still_drop_data_images(): void
    {
        $body = '<p>Ada</p><p><img src="data:image/png;base64,iVBORw0KGgo="></p>';

        $this->assertStringNotContainsString('base64', (string) $this->sanitizer->cleanOrNull($body));
        $this->assertStringNotContainsString('base64', $this->sanitizer->clean($body));
    }

    public function test_a_large_pasted_image_survives_cleaning_and_is_measured(): void
    {
        // About 4 M base64 characters: well past pcre.backtrack_limit if the pattern backtracked.
        $bytes = 3 * 1024 * 1024;
        $data = 'data:image/png;base64,'.base64_encode(random_bytes($bytes));

        $clean = $this->sanitizer->cleanBody('<p>Hi</p><p><img src="'.$data.'"></p>');

        $this->assertStringContainsString('src="'.$data.'"', $clean);
        $this->assertSame([$bytes], InlineImages::sizes($clean));
        $this->assertSame('<p>Hi</p><p><img src="" /></p>', InlineImages::withoutData($clean));
    }
}
