<?php

namespace App\Support\Invoices;

use App\Models\Deal;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Is the document for this Trade? The seller read from the PDF against the Trade's seller, the company it is billed to
 * against ours. Names are compared loosely (legal forms, case, alphabet, spaces and small typos do not matter); a name
 * the document does not give raises nothing.
 */
class PartyCheck
{
    private const LEGAL = ['llc', 'mmc', 'asc', 'qsc', 'ooo', 'oao', 'zao', 'pao', 'ao', 'ip', 'tov', 'too', 'gmbh', 'mbh', 'ag', 'kg', 'kgaa', 'co', 'ltd', 'limited', 'inc',
        'corp', 'corporation', 'company', 'plc', 'sa', 'sau', 'sl', 'slu', 'srl', 'spa', 'sas', 'bv', 'nv', 'ab', 'as', 'oy', 'oyj', 'aps', 'kft', 'sro', 'doo', 'pte', 'pty',
        'sti', 'san', 'tic', 've', 'lp', 'llp', 'the', 'and'];

    /** Words many companies share: they alone do not make two names the same. */
    private const COMMON = ['trade', 'trading', 'group', 'international', 'global', 'logistics', 'industry', 'industries', 'industrial', 'material', 'materials', 'label', 'labels',
        'print', 'printing', 'packaging', 'paper', 'export', 'import', 'machinery', 'maschinenbau', 'technology', 'technologies', 'tech', 'service', 'services', 'holding', 'systems',
        'products', 'chemical', 'chemicals', 'ink', 'inks', 'line', 'new', 'china', 'baku', 'azerbaijan', 'turkey', 'russia', 'europe', 'shanghai', 'shandong', 'self', 'adhesives', 'solutions'];

    /** @return list<array{side: string, found: string, expected: string, other: ?string, file?: string}> */
    public static function warnings(array $analysis, Deal $deal, ?User $user = null): array
    {
        if (empty($analysis['documents'])) {
            return self::of($analysis, $deal, $user);
        }
        $out = [];
        foreach ($analysis['documents'] as $d) {   // several documents in one invoice: each is checked
            foreach (self::of($d, $deal, $user) as $w) {
                $out[] = $w + ['file' => $d['name']];
            }
        }
        $currencies = array_filter(array_column($analysis['documents'], 'currency', 'name'));
        if (count(array_unique($currencies)) > 1) {   // one invoice has one currency; the amounts are not converted
            $out[] = ['side' => 'currency', 'found' => implode(', ', array_map(fn ($n, $c) => $n.' — '.$c, array_keys($currencies), $currencies)), 'expected' => '', 'other' => null];
        }

        return $out;
    }

    private static function of(array $analysis, Deal $deal, ?User $user): array
    {
        $out = [];
        $seller = trim((string) ($analysis['seller'] ?? ''));
        if ($deal->supplier && ! self::same($seller, $deal->supplier->name, (string) ($analysis['seller_vat'] ?? ''), (string) $deal->supplier->voen)) {
            $out[] = ['side' => 'seller', 'found' => $seller, 'expected' => $deal->supplier->name, 'other' => null];
        }
        $buyer = trim((string) ($analysis['buyer'] ?? ''));
        $us = tenant();
        $vat = (string) ($analysis['buyer_vat'] ?? '');
        if (! self::same($buyer, $us->name, $vat, (string) $us->voen)) {
            // billed to another of the user's companies: say which
            $other = $user?->companies()->where('companies.id', '!=', $us->id)->get()->first(fn ($c) => self::same($buyer, $c->name, $vat, (string) $c->voen));
            $out[] = ['side' => 'buyer', 'found' => $buyer, 'expected' => $us->name, 'other' => $other?->name];
        }

        return $out;
    }

    /** True also when there is nothing to compare. */
    public static function same(string $a, string $b, string $vatA = '', string $vatB = ''): bool
    {
        $digits = fn (string $v) => ltrim(preg_replace('/\D/', '', $v), '0');
        if (strlen($digits($vatA)) >= 6 && $digits($vatA) === $digits($vatB)) {
            return true;
        }
        [$x, $y] = [self::words($a), self::words($b)];
        [$cx, $cy] = [implode('', $x), implode('', $y)];
        if ($cx === '' || $cy === '' || $cx === $cy) {
            return true;
        }
        $short = strlen($cx) <= strlen($cy) ? $cx : $cy;
        if (strlen($short) >= 4 && ! in_array($short, self::COMMON, true) && str_contains($short === $cx ? $cy : $cx, $short)) {
            return true;
        }
        $own = fn (array $w) => array_filter($w, fn ($t) => strlen($t) >= 3 && ! ctype_digit($t) && ! in_array($t, self::COMMON, true));
        if (array_intersect($own($x), $own($y))) {
            return true;
        }
        similar_text($cx, $cy, $percent);

        return $percent >= 82;
    }

    /** @return list<string> */
    private static function words(string $name): array
    {
        $s = strtolower(Str::ascii(str_replace(['.', '’', "'"], '', $name)));
        $words = preg_split('/[^a-z0-9]+/', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter($words, fn ($w) => ! in_array($w, self::LEGAL, true)));
    }
}
