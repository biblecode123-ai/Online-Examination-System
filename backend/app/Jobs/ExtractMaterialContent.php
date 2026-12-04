<?php

namespace App\Jobs;

use App\Models\StudyMaterial;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser as PdfParser;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;

class ExtractMaterialContent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $timeout = 300;

    protected $studyMaterial;

    public function __construct(StudyMaterial $studyMaterial)
    {
        $this->studyMaterial = $studyMaterial;
    }

    public function handle(): void
    {
        try {
            $material = $this->studyMaterial;
            $filePath = $material->file_path;
            $materialType = $material->material_type ?? $material->type;

            // Check if file exists
            if (!Storage::exists($filePath)) {
                Log::error("File not found for material extraction: {$filePath}");
                return;
            }

            $extractedContent = '';
            $cleanedContent = '';

            // Extract content based on material type
            switch (strtolower($materialType)) {
                case 'pdf':
                    $extractedContent = $this->extractFromPdf($filePath);
                    break;
                case 'doc':
                case 'docx':
                    $extractedContent = $this->extractFromWord($filePath);
                    break;
                case 'txt':
                    $extractedContent = $this->extractFromTxt($filePath);
                    break;
                default:
                    Log::info("Unsupported material type for extraction: {$materialType}");
                    return;
            }

            if (empty($extractedContent)) {
                Log::warning("No content extracted from material: {$material->id}");
                return;
            }

            // Clean the extracted content
            $cleanedContent = $this->cleanContent($extractedContent);

            // Update the material with extracted content
            $material->update([
                'extracted_content' => $extractedContent,
                'cleaned_content' => $cleanedContent,
                'content_indexed' => true,
                'indexed_at' => now(),
            ]);

            Log::info("Successfully extracted content for material: {$material->id}");

        } catch (\Exception $e) {
            Log::error("Error extracting content for material {$this->studyMaterial->id}: " . $e->getMessage());
            throw $e;
        }
    }

    protected function extractFromPdf(string $filePath): string
    {
        try {
            $fileContent = Storage::get($filePath);
            $parser = new PdfParser();
            $pdf = $parser->parseContent($fileContent);
            return $pdf->getText();
        } catch (\Exception $e) {
            Log::error("PDF extraction error: " . $e->getMessage());
            return '';
        }
    }

    protected function extractFromWord(string $filePath): string
    {
        try {
            $localPath = Storage::path($filePath);
            $phpWord = WordIOFactory::load($localPath);
            
            $text = '';
            foreach ($phpWord->getSections() as $section) {
                foreach ($section->getElements() as $element) {
                    if (method_exists($element, 'getText')) {
                        $text .= $element->getText() . "\n";
                    }
                }
            }
            
            return $text;
        } catch (\Exception $e) {
            Log::error("Word extraction error: " . $e->getMessage());
            return '';
        }
    }

    protected function extractFromTxt(string $filePath): string
    {
        try {
            return Storage::get($filePath);
        } catch (\Exception $e) {
            Log::error("TXT extraction error: " . $e->getMessage());
            return '';
        }
    }

    protected function cleanContent(string $content): string
    {
        // Remove excessive whitespace
        $cleaned = preg_replace('/\s+/', ' ', $content);
        
        // Remove special characters that might interfere with search
        $cleaned = preg_replace('/[\x00-\x1F\x7F]/', '', $cleaned);
        
        // Trim
        $cleaned = trim($cleaned);
        
        return $cleaned;
    }
}
