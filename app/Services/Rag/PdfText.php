<?php

namespace App\Services\Rag;

use Illuminate\Support\Facades\Log;
use Smalot\PdfParser\Parser;
use Throwable;

class PdfText
{
    /**
     * Text of each page keyed by page number. Scanned pages have no text layer and are left out (there is no OCR).
     *
     * @return array<int, string>
     */
    public function pages(string $content): array
    {
        try {
            $pages = (new Parser)->parseContent($content)->getPages();
        } catch (Throwable $exception) {
            Log::warning('PDF text could not be extracted.', ['error' => $exception->getMessage()]);

            throw $exception;
        }

        $texts = [];

        foreach (array_slice($pages, 0, (int) config('rag.pdf.max_pages')) as $index => $page) {
            $text = trim((string) preg_replace('/[ \t]+/', ' ', $page->getText()));

            if ($text !== '') {
                $texts[$index + 1] = $text;
            }
        }

        return $texts;
    }
}
