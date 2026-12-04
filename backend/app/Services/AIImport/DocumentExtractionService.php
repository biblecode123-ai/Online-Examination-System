<?php

namespace App\Services\AIImport;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Smalot\PdfParser\Parser as PdfParser;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;

class DocumentExtractionService
{
    public function extract(string $storagePath, string $mimeType): array
    {
        $fullPath = Storage::disk('public')->path($storagePath);

        if (!file_exists($fullPath)) {
            throw new \RuntimeException("File not found: {$storagePath}");
        }

        return match (true) {
            str_contains($mimeType, 'pdf') => $this->extractPdf($fullPath),
            str_contains($mimeType, 'word') || str_contains($mimeType, 'docx') => $this->extractDocx($fullPath),
            str_contains($mimeType, 'plain') || str_contains($mimeType, 'txt') => $this->extractTxt($fullPath),
            default => throw new \RuntimeException("Unsupported file type: {$mimeType}"),
        };
    }

    private function extractPdf(string $path): array
    {
        if (!class_exists(PdfParser::class)) {
            throw new \RuntimeException(
                'PDF extraction requires the smalot/pdfparser package. Please run: composer require smalot/pdfparser'
            );
        }

        $parser = new PdfParser();
        $pdf = $parser->parseFile($path);

        $pages = $pdf->getPages();
        $fullText = '';
        $pageTexts = [];

        foreach ($pages as $pageNum => $page) {
            $text = trim($page->getText());
            if ($text !== '') {
                $pageTexts[$pageNum + 1] = $text;
                $fullText .= $text . "\n\n";
            }
        }

        return [
            'full_text' => $this->cleanText($fullText),
            'total_pages' => count($pages),
            'page_texts' => $pageTexts,
        ];
    }

    private function extractDocx(string $path): array
    {
        $phpWord = IOFactory::load($path);
        $fullText = '';
        $sectionNum = 0;

        foreach ($phpWord->getSections() as $section) {
            $sectionNum++;
            foreach ($section->getElements() as $element) {
                $text = $element->getText();
                if ($text && trim($text) !== '') {
                    $fullText .= trim($text) . "\n";
                }
            }
        }

        return [
            'full_text' => $this->cleanText($fullText),
            'total_pages' => max(1, (int) ceil(str_word_count($fullText) / 300)),
            'page_texts' => [],
        ];
    }

    private function extractTxt(string $path): array
    {
        $fullText = file_get_contents($path);

        return [
            'full_text' => $this->cleanText($fullText),
            'total_pages' => max(1, (int) ceil(str_word_count($fullText) / 300)),
            'page_texts' => [],
        ];
    }

    private function cleanText(string $text): string
    {
        $text = preg_replace('/\r\n/', "\n", $text);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        $text = preg_replace('/[^\PCprintable\n]/u', '', $text);
        return trim($text);
    }

    public function chunkText(string $text, int $chunkSize = 5000): array
    {
        $chunks = [];
        $paragraphs = preg_split('/\n{2,}/', $text);
        $currentChunk = '';

        foreach ($paragraphs as $paragraph) {
            if (strlen($currentChunk) + strlen($paragraph) > $chunkSize && $currentChunk !== '') {
                $chunks[] = trim($currentChunk);
                $currentChunk = $paragraph;
            } else {
                $currentChunk .= ($currentChunk ? "\n\n" : '') . $paragraph;
            }
        }

        if (trim($currentChunk) !== '') {
            $chunks[] = trim($currentChunk);
        }

        return $chunks;
    }

    public function detectDocumentType(string $text): string
    {
        $questionPatterns = [
            '/\b\d+[\.\)]\s*.+\?/',
            '/\bQ[\.\:]\s*/',
            '/\boptions?\s*[\:\(]/i',
            '/\bcorrect\s+answer/i',
            '/\bA\)\s*.+\bB\)\s*/s',
        ];

        $matchCount = 0;
        foreach ($questionPatterns as $pattern) {
            if (preg_match($pattern, $text)) {
                $matchCount++;
            }
        }

        return $matchCount >= 2 ? 'question_paper' : 'study_material';
    }
}
