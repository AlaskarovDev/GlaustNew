<?php

namespace App\Support\Invoices;

use RuntimeException;

/**
 * Several documents of the seller uploaded together: the goods of all of them become one invoice. Every file keeps its own
 * analysis; combine() makes one of them in our columns, with `documents` telling what came from where. The review screen,
 * the checks and the confirmation are the same as for one file.
 */
class InvoiceBundle
{
    public const MAX_FILES = 10;

    public const MAX_LINES = 1000;

    /** The files of a pending import (an import started before several files were possible has one, on the import itself). */
    public static function files(array $import, string $token): array
    {
        return $import['files'] ?? [['name' => $import['name'], 'ext' => $import['ext'], 'mime' => $import['mime'] ?? null, 'size' => $import['size'] ?? null,
            'stored' => $token.'.'.$import['ext'], 'analysis' => $import['analysis'] ?? null]];
    }

    /** Can the lines be taken without choosing the columns by hand? */
    public static function readable(array $a): bool
    {
        $m = $a['map'];

        return isset($m['description'], $m['quantity']) && (isset($m['unit_price']) || isset($m['total'])) && AnyInvoiceSheet::rows($a['raw'], $m) !== [];
    }

    /** @param  list<array{name: string, analysis: array}>  $files */
    public static function combine(array $files): array
    {
        if (count($files) === 1) {
            return $files[0]['analysis'];
        }
        $fields = array_keys(AnyInvoiceSheet::FIELDS);
        $raw = $docs = [];
        foreach (array_values($files) as $i => $f) {
            $a = $f['analysis'];
            $rows = AnyInvoiceSheet::rows($a['raw'], $a['map']);
            $number = trim((string) ($a['number'] ?? '')) ?: implode(' + ', array_unique(array_filter(array_map(fn ($r) => trim((string) $r['proforma']), $rows))));
            $sum = 0.0;
            foreach ($rows as $r) {
                $r['proforma'] = $r['proforma'] !== '' ? $r['proforma'] : ($number !== '' ? $number : pathinfo($f['name'], PATHINFO_FILENAME));   // which document the line is from
                $raw[] = ['r' => count($raw) + 1, 'd' => $i, 'c' => array_map(fn ($k) => $r[$k], $fields)];
                $sum += parse_number($r['total']) ?? round((parse_number($r['quantity']) ?? 0) * (parse_number($r['unit_price']) ?? 0), 2);
            }
            $docs[] = ['name' => $f['name'], 'number' => $number, 'lines' => count($rows), 'sum' => round($sum, 2), 'total' => $a['document_total'] ?? null]
                + array_intersect_key($a, array_flip(['number_from_name', 'currency', 'invoice_date', 'adjustments', 'notes', 'ai', 'seller', 'seller_vat', 'buyer', 'buyer_vat', 'payment_terms', 'payments']));
        }
        if (count($raw) > self::MAX_LINES) {
            throw new RuntimeException(__('Sənədlərdə birlikdə :n sətir var — ən çoxu :m ola bilər. Daha az sənəd seçin.', ['n' => count($raw), 'm' => self::MAX_LINES]));
        }
        $map = [];
        foreach ($fields as $c => $field) {
            if (collect($raw)->contains(fn ($r) => trim((string) $r['c'][$c]) !== '')) {
                $map[$field] = $c;
            }
        }

        return [
            'sheet' => null, 'header_row' => null, 'headers' => array_column(AnyInvoiceSheet::FIELDS, 0), 'raw' => $raw, 'map' => $map,
            'number' => self::number(array_column($docs, 'number')),
            'currency' => collect($docs)->pluck('currency')->filter()->countBy()->sortDesc()->keys()->first(),
            'invoice_date' => collect($docs)->pluck('invoice_date')->filter()->max(),   // the latest of them
            'documents' => $docs,
        ] + self::terms($docs);
    }

    /** One number for the invoice of all documents: «10040 + 10041», or the first and how many more when that is too long. */
    public static function number(array $numbers): ?string
    {
        $numbers = array_values(array_unique(array_filter($numbers)));
        $all = implode(' + ', $numbers);

        return $all === '' ? null : (mb_strlen($all) <= 60 ? $all : mb_substr($numbers[0], 0, 50).' + '.(count($numbers) - 1));
    }

    /** The numbers inside a number made above. @return list<string> */
    public static function numbers(string $number): array
    {
        return array_values(array_unique([$number, ...explode(' + ', $number)]));
    }

    /** The same terms everywhere stay as they are; different ones become parts of the whole, each document's by its share. */
    private static function terms(array $docs): array
    {
        $terms = array_values(array_unique(array_filter(array_map(fn ($d) => trim((string) ($d['payment_terms'] ?? '')), $docs))));
        $plans = array_map(fn ($d) => $d['payments'] ?? [], $docs);
        $label = fn ($d) => $d['number'] !== '' ? $d['number'] : $d['name'];
        $text = count($terms) <= 1 ? ($terms[0] ?? '')
            : implode('; ', array_map(fn ($d) => $label($d).': '.$d['payment_terms'], array_filter($docs, fn ($d) => trim((string) ($d['payment_terms'] ?? '')) !== '')));
        $out = ['payment_terms' => mb_substr($text, 0, 255), 'payments' => $plans[0]];
        $same = collect($plans)->every(fn ($p) => $p == $plans[0]) && collect($plans[0])->every(fn ($p) => $p['percent'] !== '');
        $of = fn ($d) => (float) ($d['total'] ?: $d['sum']);
        $whole = array_sum(array_map($of, $docs));
        if ($same || $whole <= 0) {
            return $out;
        }
        $parts = [];
        $full = true;
        foreach ($docs as $i => $d) {
            $given = 0.0;
            foreach ($plans[$i] as $p) {
                $amount = $p['percent'] !== '' ? $of($d) * (float) $p['percent'] / 100 : (float) $p['amount'];
                $given += $amount;
                $parts[] = ['percent' => round($amount / $whole * 100, 4), 'amount' => '', 'note' => mb_substr($label($d).': '.$p['note'], 0, 190), 'due_date' => $p['due_date']];
            }
            $full = $full && abs($given - $of($d)) < 0.05;
        }
        if ($full && $parts) {   // everything is covered: the parts end exactly on 100
            $parts[count($parts) - 1]['percent'] = round($parts[count($parts) - 1]['percent'] + 100 - array_sum(array_column($parts, 'percent')), 4);
        }

        return ['payments' => array_map(fn ($p) => ['percent' => (string) $p['percent']] + $p, array_slice($parts, 0, 24))] + $out;
    }
}
