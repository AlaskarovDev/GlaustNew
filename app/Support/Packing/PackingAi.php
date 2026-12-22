<?php

namespace App\Support\Packing;

use App\Models\Company;
use App\Models\SalesDocument;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use RuntimeException;

/**
 * The manufacturer's packing list (PDF, picture, Excel — any layout, several files) turned into our form by Claude:
 * every column and row of the manufacturer kept, mapped onto our standard columns, numbers as written. The Messages
 * API is called over HTTP (Laravel's client): the official PHP SDK is not among the project's packages.
 */
class PackingAi
{
    public const MODEL = 'claude-opus-5-5';

    public const ENDPOINT = 'https://api.anthropic.com/v1/messages';

    public const IMAGE_MIMES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    private const MAX_IMAGES = 20;

    private const MAX_TEXT = 400_000;   // characters of spreadsheet text sent in all

    /**
     * The company's key (stored encrypted in its settings), else the key of another company of its group (one owner's companies:
     * a key entered in one works in all of them), else the server's ANTHROPIC_API_KEY.
     */
    public static function key(?Company $company = null): ?string
    {
        return self::source($company)[0] ?? (config('services.anthropic.key') ?: null);
    }

    /** [key, the company it is stored in] — its own first, then the group's; null when none is stored or readable. */
    public static function source(?Company $company = null): ?array
    {
        $company ??= tenant();
        if (! $company) {
            return null;
        }
        $companies = collect([$company])->merge(\App\Support\Tenancy\CompanyGroup::of($company)->where('id', '!=', $company->id));
        foreach ($companies as $c) {
            if ($key = self::readable($c)) {
                return [$key, $c];
            }
        }

        return null;
    }

    /** The company's own stored key, if it decrypts (one encrypted with another APP_KEY does not). */
    public static function readable(Company $company): ?string
    {
        $enc = $company->setting('ai.anthropic_key');
        if (! $enc) {
            return null;
        }
        try {
            return Crypt::decryptString($enc) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function configured(?Company $company = null): bool
    {
        return (bool) self::key($company);
    }

    /**
     * @param  array<int, array{path: string, name: string, mime: string}>  $files
     * @return array{table: array, usage: array}
     */
    public function convert(array $files, SalesDocument $doc): array
    {
        $key = self::key();
        if (! $key) {
            throw new RuntimeException(__('Claude API açarı daxil edilməyib: Tənzimləmələr → AI.'));
        }
        $content = [];
        $images = 0;
        $text = 0;
        foreach ($files as $f) {
            foreach ($this->blocks($f, $images, $text) as $b) {
                $content[] = $b;
            }
        }
        if (! $content) {
            throw new RuntimeException(__('Fayllarda oxunacaq məlumat tapılmadı.'));
        }
        $content[] = ['type' => 'text', 'text' => $this->task($doc)];

        try {
            $response = $this->call($key, $content);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new RuntimeException(__('Claude API-yə qoşulmaq alınmadı — bir az sonra yenidən cəhd edin.'));
        }

        return $this->process($response, $files);
    }

    private function call(string $key, array $content): \Illuminate\Http\Client\Response
    {
        return Http::withHeaders([
            'x-api-key' => $key,
            'anthropic-version' => '2026-10-21',
            'anthropic-beta' => 'server-side-fallback-2026-07-01',
        ])->acceptJson()->timeout(600)->connectTimeout(20)->post(self::ENDPOINT, [
            'model' => self::MODEL,
            'max_tokens' => 32000,
            'fallbacks' => 'default',
            'system' => self::SYSTEM,
            'output_config' => ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => self::schema()]],
            'messages' => [['role' => 'user', 'content' => $content]],
        ]);
    }

    private function process($response, array $files): array
    {
        if ($response->failed()) {
            $msg = $response->json('error.message') ?? $response->reason();
            throw new RuntimeException(match ($response->status()) {
                401, 403 => __('Claude API açarı qəbul edilmədi — Tənzimləmələr → AI-da yoxlayın.'),
                413 => __('Fayllar Claude üçün çox böyükdür — daha az və ya kiçik fayl seçin.'),
                429 => __('Claude API limiti doldu — bir az sonra yenidən cəhd edin.'),
                529, 503 => __('Claude hazırda yüklüdür — bir az sonra yenidən cəhd edin.'),
                default => __('Claude API xətası (:s): :m', ['s' => $response->status(), 'm' => mb_substr((string) $msg, 0, 300)]),
            });
        }
        $stop = $response->json('stop_reason');
        if ($stop === 'refusal') {
            throw new RuntimeException(__('Claude bu faylları emal etməkdən imtina etdi.'));
        }
        if ($stop === 'max_tokens') {
            throw new RuntimeException(__('Siyahı bir cavaba sığmadı — faylları hissə-hissə yükləyin.'));
        }
        $json = collect($response->json('content', []))->firstWhere('type', 'text')['text'] ?? null;
        $data = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($data)) {
            throw new RuntimeException(__('Claude-un cavabı oxunmadı — yenidən cəhd edin.'));
        }

        return ['table' => PackingTable::normalize($data + ['sources' => array_column($files, 'name')]),
            'usage' => (array) $response->json('usage', []) + ['model' => $response->json('model')]];
    }

    /** One file as content blocks: a PDF as a document, a picture as an image, a spreadsheet as text and its pictures. */
    private function blocks(array $f, int &$images, int &$text): array
    {
        $mime = $f['mime'];
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if ($mime === 'application/pdf' || $ext === 'pdf') {
            return [['type' => 'text', 'text' => 'File: '.$f['name']],
                ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode(file_get_contents($f['path']))]]];
        }
        if (in_array($mime, self::IMAGE_MIMES, true)) {
            $images++;

            return [['type' => 'text', 'text' => 'File: '.$f['name']],
                ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode(file_get_contents($f['path']))]]];
        }
        if (in_array($ext, ['xlsx', 'xls', 'csv', 'ods'], true)) {
            return $this->spreadsheet($f, $images, $text);
        }

        throw new RuntimeException(__(':f: bu fayl növü oxunmur (PDF, şəkil və ya Excel seçin).', ['f' => $f['name']]));
    }

    private function spreadsheet(array $f, int &$images, int &$text): array
    {
        $book = IOFactory::load($f['path']);
        $out = [];
        foreach ($book->getAllSheets() as $ws) {
            $rows = [];
            $maxRow = min($ws->getHighestDataRow(), 3000);
            $maxCol = min(Coordinate::columnIndexFromString($ws->getHighestDataColumn()), 60);
            for ($r = 1; $r <= $maxRow; $r++) {
                $cells = [];
                for ($c = 1; $c <= $maxCol; $c++) {
                    $v = $ws->cellExists([$c, $r]) ? $this->value($ws->getCell([$c, $r])) : '';
                    $cells[] = str_replace(["\t", "\r", "\n"], ' ', $v);
                }
                while ($cells && end($cells) === '') {
                    array_pop($cells);
                }
                if ($cells) {
                    $rows[] = $r."\t".implode("\t", $cells);
                }
            }
            $pics = [];
            foreach ($ws->getDrawingCollection() as $d) {
                if (! $d instanceof Drawing || $images >= self::MAX_IMAGES) {
                    continue;
                }
                $bytes = @file_get_contents($d->getPath());
                $mime = $bytes ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) : null;
                if ($bytes && in_array($mime, self::IMAGE_MIMES, true)) {
                    $images++;
                    $pics[] = ['at' => $d->getCoordinates(), 'block' => ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode($bytes)]]];
                }
            }
            if (! $rows && ! $pics) {
                continue;
            }
            $body = implode("\n", $rows);
            if ($text + mb_strlen($body) > self::MAX_TEXT) {
                $body = mb_substr($body, 0, max(0, self::MAX_TEXT - $text))."\n[… truncated]";
            }
            $text += mb_strlen($body);
            $out[] = ['type' => 'text', 'text' => 'File: '.$f['name'].' — sheet «'.$ws->getTitle()."» (row number, then the cells, tab-separated):\n".$body];
            foreach ($pics as $p) {
                $out[] = ['type' => 'text', 'text' => 'Picture placed on sheet «'.$ws->getTitle().'» at '.$p['at'].':'];
                $out[] = $p['block'];
            }
        }

        return $out;
    }

    private function value($cell): string
    {
        $v = $cell->getValue();
        if ($cell->isFormula()) {
            try {
                $v = $cell->getCalculatedValue();
            } catch (\Throwable) {
                $v = $cell->getOldCalculatedValue();
            }
        }
        if ($v instanceof RichText) {
            $v = $v->getPlainText();
        }
        if (is_float($v)) {
            $v = rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.');
        }

        return trim((string) $v);
    }

    /** What we sell on the proforma: to name the HS codes and recognise the products. */
    private function task(SalesDocument $doc): string
    {
        $proforma = $doc->deal ? (SalesDocument::proformaOf($doc->deal->salesDocuments, $doc->source_invoice_id) ?? $doc->deal->salesDocuments->firstWhere('kind', 'proforma')) : null;
        $lines = collect($proforma?->lines ?? [])->map(fn ($l) => '- '.($l['description'] ?? '').' | HS '.($l['hs_code'] ?? '—').' | '.($l['quantity'] ?? '').' '.($l['uom'] ?? ''))->implode("\n");

        return "Convert the manufacturer's packing list above into our packing list table.\n\n"
            ."Our invoice: {$doc->number}. Products on our proforma (description | HS code | quantity unit):\n".($lines ?: '- (none given)')."\n\n"
            .'Return the JSON described by the schema.';
    }

    private const SYSTEM = <<<'TXT'
You convert manufacturers' packing lists into the packing list form of a trading company. The manufacturer's document may be a PDF, a photo or screenshot, or a spreadsheet (given as tab-separated rows with row numbers, plus any pictures placed on the sheet — those pictures often ARE the list), and several files may belong to one shipment.

Build one table:
- Columns: first our standard columns that the data allows, in this order and with these labels: "No" (role no), "Description" (description), "HS Code" (hs_code), "QTY" (quantity), "UOM" (uom), "Netto (kg)" (net), "Brutto (kg)" (gross), "N of Pallets" (pallets), "Packages" (packages). Then EVERY other column of the manufacturer (order line, article, product code, barcode, size, FSC claim, package type, lot, dimensions …) with its original label and role "other". Never drop a manufacturer column or a value; if a manufacturer value has no standard column, it goes into an "other" column.
- Rows: every item row of the manufacturer, in the original order (kind "item"); the manufacturer's subtotal lines such as "Total for order line …" (kind "subtotal"); free-text lines that belong to the list (kind "note", text in the first cell). cells has exactly one string per column, "" when empty.
- Numbers exactly as the manufacturer wrote them, normalised only to a dot decimal separator without thousands separators ("19 212,63" → "19212.63"). Never compute, round or invent a number. If several files repeat the same row, keep it once and say so in warnings.
- HS Code: from the document; if absent, from our proforma when the product clearly matches, and say so in warnings; else "".
- "No": the manufacturer's line number if there is one, else 1, 2, 3 … over the item rows.
- totals: the manufacturer's grand totals as written (quantity, its uom, net, gross, number of pallets, number of packages); "" when the document has none — do not add them up yourself.
- warnings: short notes in Azerbaijani for the user: what could not be read, what was guessed, where the files disagree, totals that differ from the rows. Empty when everything is clear.
TXT;

    public static function schema(): array
    {
        $str = ['type' => 'string'];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['columns', 'rows', 'totals', 'warnings'],
            'properties' => [
                'columns' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['label', 'role'],
                    'properties' => ['label' => $str, 'role' => ['type' => 'string', 'enum' => PackingTable::ROLES]]]],
                'rows' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['kind', 'cells'],
                    'properties' => ['kind' => ['type' => 'string', 'enum' => PackingTable::KINDS], 'cells' => ['type' => 'array', 'items' => $str]]]],
                'totals' => ['type' => 'object', 'additionalProperties' => false, 'required' => PackingTable::TOTALS,
                    'properties' => array_fill_keys(PackingTable::TOTALS, $str)],
                'warnings' => ['type' => 'array', 'items' => $str],
            ],
        ];
    }
}
