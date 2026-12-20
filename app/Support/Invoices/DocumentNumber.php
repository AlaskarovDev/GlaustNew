<?php

namespace App\Support\Invoices;

/**
 * The document's number out of its file name («Proforma PVF26077082.pdf» → PVF26077082), for a document in which no number
 * was found. Only a suggestion: the review screen says where it came from. Dates, years, sizes, copies («(2)») and the
 * names phones and messengers give to pictures are not numbers.
 */
class DocumentNumber
{
    private const LABELS = 'pro[\s_-]?forma|commercial|invoice|inv|pfi|pi|faktura|rechnung|proforması|order|auftrag|счет|счёт|инвойс|проформа|number|nömrə|no|nr|№';

    public static function fromFileName(string $name): ?string
    {
        $base = trim((string) preg_replace('/\.[A-Za-z]{3,4}$/', '', basename(str_replace('\\', '/', $name))));
        if (preg_match('/^(img|dsc|scan|pxl|photo|image|screenshot|whatsapp|telegram|signal|document\d*$)/iu', $base)) {
            return null;
        }
        $base = (string) preg_replace('/\(\d{1,2}\)/', ' ', $base);
        // dates with separators, and one glued to nothing else (20261125, 25112026)
        $base = (string) preg_replace('/(?<![\p{L}\d])(\d{1,2}[.\-_]\d{1,2}[.\-_]\d{2,4}|\d{4}[.\-_]\d{1,2}[.\-_]\d{1,2})(?![\p{L}\d])/u', ' ', $base);
        // the label does not have to be followed by a space: «Proforma-10040», «Invoice№55»
        $base = (string) preg_replace('/(?<![\p{L}\d])('.self::LABELS.')(?!\p{L})[\s.:_#-]*/iu', ' § ', $base);

        $best = null;
        $bestScore = 0;
        $labelled = false;
        foreach (preg_split('/[\s_,;()\[\]]+/u', $base, -1, PREG_SPLIT_NO_EMPTY) as $token) {
            if ($token === '§') {
                $labelled = true;

                continue;
            }
            $token = trim($token, '.-–—#№:');
            $digits = preg_match_all('/\d/', $token);
            $ok = preg_match('/^[A-Za-z0-9][A-Za-z0-9.\/\-]*$/', $token) && mb_strlen($token) <= 40 && ! self::isDate($token)
                && ! preg_match('/^(19|20)\d{2}$/', $token) && ! preg_match('/^v\d+$/i', $token);
            $letters = (bool) preg_match('/[A-Za-z]/', $token);
            if ($ok && $digits >= ($labelled ? ($letters ? 2 : 3) : 5)) {
                $score = ($labelled ? 4 : 0) + ($letters ? 2 : 0) + min($digits, 12) / 12;
                if ($score > $bestScore) {
                    [$best, $bestScore] = [$token, $score];
                }
            }
            $labelled = false;
        }

        return $best;
    }

    private static function isDate(string $t): bool
    {
        if (! preg_match('/^\d{8}$/', $t)) {
            return false;
        }

        return ((int) substr($t, 0, 4) >= 2000 && (int) substr($t, 0, 4) <= 2099 && checkdate((int) substr($t, 4, 2), (int) substr($t, 6, 2), (int) substr($t, 0, 4)))
            || ((int) substr($t, 4) >= 2000 && (int) substr($t, 4) <= 2099 && checkdate((int) substr($t, 2, 2), (int) substr($t, 0, 2), (int) substr($t, 4)));
    }
}
