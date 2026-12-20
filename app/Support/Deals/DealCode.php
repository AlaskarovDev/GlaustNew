<?php

namespace App\Support\Deals;

use App\Models\Counterparty;
use App\Models\Deal;

/**
 * An order's code and name from its three sides: the first letter of the seller, of us (the
 * company) and of the buyer — Fedrigoni, ARTLABEL, Printagency OOO → FAP/01, FAP/02 … and
 * «Fedrigoni-Artlabel-Printagency 01». Legal forms (OOO, LLC, MMC…) and quotes are skipped.
 */
class DealCode
{
    private const LEGAL = ['OOO', 'ООО', 'LLC', 'MMC', 'ASC', 'QSC', 'ASC.', 'LTD', 'LTD.', 'GMBH', 'SA', 'S.A.', 'SAU', 'S.A.U.', 'SRL', 'SPA', 'S.P.A.',
        'JSC', 'AO', 'АО', 'ZAO', 'ЗАО', 'OAO', 'ОАО', 'PAO', 'ПАО', 'TOV', 'ТОВ', 'IP', 'ИП', 'CO', 'CO.', 'INC', 'INC.', 'CORP', 'AŞ', 'A.Ş.', 'FZE', 'FZCO', 'BV', 'B.V.', 'AG', 'KG'];

    /** @return array{code: string, title: string}|null  null when no side is known */
    public static function suggest(?Counterparty $supplier, ?Counterparty $buyer, ?int $ignoreId = null): ?array
    {
        $words = array_values(array_filter([
            self::word($supplier?->name), self::word(tenant()?->name), self::word($buyer?->name),
        ]));
        if ($words === []) {
            return null;
        }
        $prefix = implode('', array_map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)), $words));
        $n = self::next($prefix, $ignoreId);
        $num = str_pad((string) $n, 2, '0', STR_PAD_LEFT);

        return [
            'code' => $prefix.'/'.$num,
            'title' => implode('-', array_map(fn ($w) => mb_convert_case(mb_strtolower($w), MB_CASE_TITLE), $words)).' '.$num,
        ];
    }

    /** The next free code of a typed one's prefix: «FAP/01» → «FAP/03»; null when it is not of this form. */
    public static function free(string $code): ?string
    {
        return preg_match('/^(.+)\/\d+$/u', $code, $m) ? $m[1].'/'.str_pad((string) self::next($m[1], null), 2, '0', STR_PAD_LEFT) : null;
    }

    /** The first meaningful word of a name: quotes and legal forms dropped. */
    public static function word(?string $name): ?string
    {
        $clean = preg_replace('/["“”«»\'‘’()]/u', ' ', (string) $name);
        foreach (preg_split('/[\s,]+/u', trim($clean)) ?: [] as $w) {
            if ($w !== '' && ! in_array(mb_strtoupper($w), self::LEGAL, true) && preg_match('/\p{L}/u', $w)) {
                return $w;
            }
        }

        return null;
    }

    /** The lowest number a deleted order gave back («PREFIX/NN ~id»), else the next after the highest «PREFIX/NN» of the company. */
    private static function next(string $prefix, ?int $ignoreId): int
    {
        $used = [];
        $freed = [];
        Deal::withTrashed()->where('code', 'like', str_replace(['%', '_'], ['\%', '\_'], $prefix).'/%')
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->pluck('code')
            ->each(function ($code) use ($prefix, &$used, &$freed) {
                if (preg_match('/^'.preg_quote($prefix, '/').'\/(\d+)( ~\d+)?$/u', $code, $m)) {
                    isset($m[2]) ? $freed[] = (int) $m[1] : $used[] = (int) $m[1];
                }
            });

        return min([max([0, ...$used]) + 1, ...array_filter(array_diff($freed, $used))]);
    }
}
