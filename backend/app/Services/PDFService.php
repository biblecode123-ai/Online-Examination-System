<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PDFService
{
    /**
     * Generate a PDF from a list of image URLs.
     * 
     * @param array $imageUrls
     * @param string $mode 'clean' (2 images) or 'structured' (multiple)
     * @return array Contains 'url' and 'path' of the generated PDF file
     */
    public function generateFromImages(array $imageUrls, string $mode = 'structured'): array
    {
        // SECURITY: Validate image URLs to prevent SSRF
        $allowedDomains = [
            'api.telegram.org', // Telegram Bot API
            parse_url(config('app.url'), PHP_URL_HOST), // Local application
        ];

        $filteredUrls = array_filter($imageUrls, function($url) use ($allowedDomains) {
            $host = parse_url($url, PHP_URL_HOST);
            return in_array($host, $allowedDomains);
        });

        if (count($filteredUrls) < count($imageUrls)) {
            \Log::warning('SSRF attempt blocked in PDFService. Some URLs were filtered.', [
                'provided_urls' => $imageUrls,
                'filtered_count' => count($imageUrls) - count($filteredUrls)
            ]);
        }

        $data = [
            'images' => $filteredUrls,
            'mode' => $mode,
            'generated_at' => now()->format('Y-m-d H:i:s'),
        ];

        $view = $mode === 'clean' ? 'pdf.clean_layout' : 'pdf.structured_layout';
        
        $pdf = Pdf::loadView($view, $data);
        
        // Use a unique name for the PDF
        $fileName = 'ofijan_pdf_' . Str::random(10) . '_' . time() . '.pdf';
        $filePath = 'public/pdfs/' . $fileName;
        
        // Ensure directory exists
        Storage::makeDirectory('public/pdfs');
        
        // Save PDF to storage
        Storage::put($filePath, $pdf->output());
        
        return [
            'url' => Storage::url($filePath),
            'path' => storage_path('app/' . $filePath)
        ];
    }
}
