<?php

namespace App\Support\Invoices;

use App\Models\Company;
use Illuminate\Support\Facades\Storage;

/**
 * A company's own look of the buyer's documents. Its settings: documents.design (a folder of views in pdf/), documents.heading and
 * documents.seller_block, documents.payment_terms_en|ru and documents.delivery_terms_en|ru (what a new document starts with), documents.stamp and documents.signature (private files put on the PDF).
 */
class DocumentDesign
{
    /** The view of the kind in the company's design, or null — the standard one. */
    public static function view(Company $company, string $kind): ?string
    {
        $design = $company->setting('documents.design');
        $view = "pdf.{$design}.{$kind}";

        return is_string($design) && preg_match('/^[a-z]+$/', $design) && view()->exists($view) ? $view : null;
    }

    /** The sheet's paper: the specification and the packing list are on Letter like their Excel, the rest on A4. */
    public static function paper(string $kind): string
    {
        return in_array($kind, ['specification', 'packing'], true) ? 'letter' : 'a4';
    }

    /** @return array{stamp: ?string, signature: ?string} data URIs */
    public static function marks(Company $company): array
    {
        $out = [];
        foreach (['stamp', 'signature'] as $k) {
            $out[$k] = self::dataUri($company->setting('documents.'.$k));
        }

        return $out;
    }

    public static function dataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }
        $mime = Storage::disk('local')->mimeType($path);

        return in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true) ? 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($path)) : null;
    }

    /** 1.855.350,00 as the sheets write it; more digits only when the figure has them. */
    public static function num(mixed $v, int $max = 2): string
    {
        $v = (float) $v;
        $d = 2;
        while ($d < $max && abs($v - round($v, $d)) > 1e-7) {
            $d++;
        }

        return number_format($v, $d, ',', '.');
    }
}
