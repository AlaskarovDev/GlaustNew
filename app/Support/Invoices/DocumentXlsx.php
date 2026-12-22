<?php

namespace App\Support\Invoices;

use App\Models\SalesDocument;
use App\Support\Packing\PackingTable;
use App\Support\RuMoney;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * A buyer's document (proforma, specification, Commercial Invoice, Packing List) as an Excel sheet laid out like its PDF:
 * the header, the parties, the goods with real numbers (so Excel can sum them), the totals and the terms. Made from the
 * document's last saved state, as the PDF is.
 */
class DocumentXlsx
{
    private const HEAD = '4FA58F';

    private Worksheet $sheet;

    private int $row = 1;

    public function build(SalesDocument $doc): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->getProperties()->setCreator(tenant()?->name ?? 'Glaust')->setTitle($doc->title().' '.$doc->number);
        $this->sheet = $book->getActiveSheet();
        $this->sheet->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', $doc->title().' '.$doc->number), 0, 31));
        $this->sheet->getDefaultColumnDimension()->setWidth(14);
        $this->sheet->getPageSetup()->setPaperSize(DocumentDesign::paper($doc->kind) === 'letter' ? PageSetup::PAPERSIZE_LETTER : PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)->setFitToHeight(0);
        $this->row = 1;

        match (true) {
            $doc->kind === 'specification' => $this->specification($doc),
            $doc->isPacking() => $this->packing($doc),
            default => $this->invoice($doc),
        };

        return $book;
    }

    /** Proforma Invoice / Commercial Invoice (EN). */
    private function invoice(SalesDocument $doc): void
    {
        $cur = $doc->currency;
        $this->title(strtoupper($doc->kind === 'commercial' ? 'Commercial Invoice' : 'Proforma Invoice'), 7, $doc->heading);
        $prefix = $doc->kind === 'commercial' ? 'Inv.' : 'Proforma Inv.';
        $this->meta([[$prefix.' Number:', $doc->number], [$prefix.' Date:', $doc->doc_date->format('d/m/Y')],
            ['Contract N:', $doc->contract_number], ['Cont. Date:', $doc->contract_date]], 7);
        $this->parties('SELLER:', $doc->seller_block, 'CUSTOMER:', $doc->customer_block, 7);

        $this->header(['Item #', 'Description', 'Custom Code', 'QTY', 'UOM', 'Unit Price '.$cur, 'Total Price '.$cur]);
        $first = $this->row;
        foreach (array_values($doc->lines ?? []) as $i => $l) {
            $this->cells([$l['n'] ?? $i + 1, (string) ($l['description'] ?? ''), (string) ($l['hs_code'] ?? ''), (float) ($l['quantity'] ?? 0), (string) ($l['uom'] ?? ''),
                (float) ($l['unit_price'] ?? 0), (float) ($l['total'] ?? 0)], ['D' => '#,##0.###', 'F' => '#,##0.00##', 'G' => '#,##0.00']);
        }
        $this->grid("A{$first}:G".($this->row - 1));
        $sub = $this->row;
        $this->total('Subtotal ('.$cur.')', '=SUM(G'.$first.':G'.($this->row - 1).')', 7);
        $rows = [$sub];
        foreach (array_filter(['Freight' => (float) $doc->freight, 'Insurance' => (float) $doc->insurance]) as $label => $v) {
            $rows[] = $this->row;
            $this->total($label, $v, 7);
        }
        foreach ($doc->extra_rows ?? [] as $x) {
            $rows[] = $this->row;
            $this->total((string) $x['label'], (float) $x['amount'], 7);
        }
        $this->total('TOTAL ('.$cur.')', '='.implode('+', array_map(fn ($r) => 'G'.$r, $rows)), 7, true);
        if ($pay = InvoicePayments::for($doc)) {   // commercial invoice: paid and left, as on its PDF
            foreach ($pay['paid'] as $c => $v) {
                $this->total('Paid ('.$c.')', (float) $v, 7);
            }
            if ($pay['value'] !== null && array_keys($pay['paid']) !== [$cur]) {
                $this->total('Paid in '.$cur, (float) $pay['value'], 7);
            }
            if ($pay['due'] !== null) {
                $this->total('To be paid ('.$cur.')', (float) $pay['due'], 7, true);
            }
        }
        $this->row++;
        $this->terms([['Payment Terms:', $doc->payment_terms], ['Delivery Terms:', $doc->delivery_terms], ['Notes:', $doc->notes], ['Signature:', $doc->seller_signatory]], 7);
        $this->widths(['A' => 8, 'B' => 52, 'C' => 14, 'D' => 12, 'E' => 8, 'F' => 16, 'G' => 18]);
    }

    /** Спецификация к Контракту (RU); a line under a good's name is a second row, the other cells merged over both. */
    private function specification(SalesDocument $doc): void
    {
        $money = $doc->currency === 'RUB' ? 'рубли' : $doc->currency;
        $this->meta([['Спецификация №', $doc->number.'   от '.$doc->doc_date->format('d.m.Y')],
            ['к Контракту №', $doc->contract_number ? $doc->contract_number.'   от '.$doc->contract_date : null]], 6, 'C');
        $this->row++;
        $this->header(['Поз№.', 'Наименование товара', 'Един. измер.', 'Количество', 'Цена за ед., '.$money, 'Общая сумма, '.$money]);
        $noted = collect($doc->lines)->contains(fn ($l) => trim((string) ($l['note'] ?? '')) !== '');
        $first = $this->row;
        foreach (array_values($doc->lines ?? []) as $l) {
            $r = $this->row;
            $this->cells([$l['n'] ?? '', (string) ($l['description'] ?? ''), (string) ($l['uom'] ?? ''), (float) ($l['quantity'] ?? 0),
                (float) ($l['unit_price'] ?? 0), (float) ($l['total'] ?? 0)], ['D' => '#,##0.###', 'E' => '#,##0.00##', 'F' => '#,##0.00']);
            if ($noted) {
                $this->sheet->setCellValue('B'.$this->row, (string) ($l['note'] ?? ''));
                foreach (['A', 'C', 'D', 'E', 'F'] as $c) {
                    $this->sheet->mergeCells("{$c}{$r}:{$c}{$this->row}");
                }
                $this->row++;
            }
        }
        $this->grid("A{$first}:F".($this->row - 1));
        $this->sheet->getStyle("A{$first}:F".($this->row - 1))->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $this->sheet->getStyle("A{$first}:C".($this->row - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
        $rows = [];
        foreach (array_filter(['Фрахт' => (float) $doc->freight, 'Страхование' => (float) $doc->insurance]) as $label => $v) {
            $rows[] = $this->row;
            $this->total($label, $v, 6);
        }
        $this->total('ИТОГО:', '=SUM(F'.$first.':F'.($this->row - 1 - count($rows)).')'.implode('', array_map(fn ($r) => '+F'.$r, $rows)), 6, true);
        $this->row++;
        $this->terms([['Итого:', RuMoney::words($doc->grandTotal(), $doc->currency)], ['Условия оплаты:', $doc->payment_terms],
            ['Срок поставки:', $doc->delivery_terms], ['Примечание:', $doc->notes]], 6);
        $this->row++;
        $this->sheet->setCellValue('A'.$this->row, 'От ПРОДАВЦА');
        $this->sheet->setCellValue('D'.$this->row, 'От ПОКУПАТЕЛЯ');
        $this->row += 2;
        $this->sheet->setCellValue('A'.$this->row, '_________________ подпись');
        $this->sheet->setCellValue('D'.$this->row, '_________________ подпись');
        $this->row++;
        $this->sheet->setCellValue('A'.$this->row, (string) $doc->seller_signatory);
        $this->sheet->setCellValue('D'.$this->row, (string) $doc->buyer_signatory);
        $this->widths(['A' => 9, 'B' => 48, 'C' => 12, 'D' => 14, 'E' => 14, 'F' => 18]);
    }

    /** Packing List (EN): the document's own columns (ours or the manufacturer's), TOTAL as written or summed. */
    private function packing(SalesDocument $doc): void
    {
        $t = $doc->packing_table ?? ['columns' => [], 'rows' => [], 'totals' => []];
        $cols = $t['columns'] ?: [['label' => '', 'role' => 'other']];
        $n = max(2, count($cols));
        $this->title('PACKING LIST', $n, $doc->heading);
        $this->meta([['Inv. Number:', $doc->number], ['Inv. Date:', $doc->doc_date->format('d/m/Y')], ['Contract N:', $doc->contract_number], ['Cont. Date:', $doc->contract_date]], $n);
        $this->parties('SELLER:', $doc->seller_block, 'BUYER:', $doc->customer_block, $n);
        $this->header(array_column($cols, 'label'));
        $first = $this->row;
        $num = fn ($v) => PackingTable::number(is_scalar($v) ? (string) $v : '') ?? (string) $v;
        $last = Coordinate::stringFromColumnIndex($n);
        foreach ($t['rows'] ?? [] as $r) {
            if ($r['kind'] === 'note') {
                $this->sheet->setCellValue('A'.$this->row, implode(' ', array_filter($r['cells'], fn ($v) => $v !== '')));
                $this->sheet->mergeCells("A{$this->row}:{$last}{$this->row}");
                $this->row++;

                continue;
            }
            $this->cells(array_map(fn ($v, $i) => in_array($cols[$i]['role'] ?? 'other', ['quantity', 'net', 'gross', 'pallets', 'packages'], true) ? $num($v) : (string) $v,
                $r['cells'], array_keys($r['cells'])));
            if ($r['kind'] === 'subtotal') {
                $this->sheet->getStyle("A".($this->row - 1).":{$last}".($this->row - 1))->getFont()->setBold(true);
            }
        }
        $sum = PackingTable::totals($t);
        $tot = $t['totals'] ?? [];
        $cells = array_map(fn ($c, $i) => $i === 0 ? 'TOTAL' : (($tot[$c['role']] ?? '') !== '' ? $num($tot[$c['role']]) : match ($c['role']) {
            'net' => $sum['packed'] ?: '', 'gross' => $sum['weight'] ?: '', 'pallets' => $sum['pallets'] ?: '', 'packages' => $sum['packages'] ?: '', default => '',
        }), $cols, array_keys($cols));
        $this->cells($cells);
        $this->sheet->getStyle("A".($this->row - 1).":{$last}".($this->row - 1))->getFont()->setBold(true);
        $this->grid("A{$first}:{$last}".($this->row - 1));
        $this->row++;
        $this->terms([['Notes:', $doc->notes], ['Signature:', $doc->seller_signatory], ['Date:', $doc->doc_date->format('d/m/Y')]], $n);
        $width = ['no' => 7, 'description' => 44, 'hs_code' => 13, 'quantity' => 12, 'uom' => 8, 'net' => 13, 'gross' => 13, 'pallets' => 10, 'packages' => 10];
        $this->widths(array_combine(array_map(fn ($i) => Coordinate::stringFromColumnIndex($i + 1), array_keys($cols)), array_map(fn ($c) => $width[$c['role']] ?? 16, $cols)));
    }

    private function title(string $title, int $cols, ?string $heading): void
    {
        $last = Coordinate::stringFromColumnIndex($cols);
        if ($heading) {
            $this->sheet->setCellValue('A1', $heading);
            $this->sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('4A4A4A');
        }
        $this->sheet->setCellValue($last.'1', $title);
        $this->sheet->getStyle($last.'1')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('4A4A4A');
        $this->sheet->getStyle($last.'1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $this->row = 3;
    }

    /** label / value pairs (empty values left out), right-aligned at the sheet's right edge, or from a column. */
    private function meta(array $pairs, int $cols, ?string $from = null): void
    {
        $value = Coordinate::stringFromColumnIndex($cols);
        $label = $from ?? Coordinate::stringFromColumnIndex($cols - 1);
        foreach ($pairs as [$k, $v]) {
            if ($v === null || $v === '') {
                continue;
            }
            $this->sheet->setCellValue($label.$this->row, $k);
            $this->sheet->setCellValueExplicit($value.$this->row, (string) $v, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $this->sheet->getStyle($label.$this->row.':'.$value.$this->row)->getFont()->setBold(true)->setItalic(true);
            $this->sheet->getStyle($label.$this->row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $this->row++;
        }
        $this->row++;
    }

    private function parties(string $left, ?string $leftText, string $right, ?string $rightText, int $cols): void
    {
        $mid = Coordinate::stringFromColumnIndex(max(3, intdiv($cols, 2) + 1));
        $last = Coordinate::stringFromColumnIndex($cols);
        $this->sheet->setCellValue('A'.$this->row, $left);
        $this->sheet->setCellValue($mid.$this->row, $right);
        $this->sheet->getStyle("A{$this->row}:{$last}{$this->row}")->applyFromArray(['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::HEAD]]]);
        $this->row++;
        $a = preg_split('/\R/', trim((string) $leftText)) ?: [];
        $b = preg_split('/\R/', trim((string) $rightText)) ?: [];
        for ($i = 0; $i < max(count($a), count($b)); $i++) {
            $this->sheet->setCellValue('A'.$this->row, $a[$i] ?? '');
            $this->sheet->setCellValue($mid.$this->row, $b[$i] ?? '');
            $this->row++;
        }
        $this->row++;
    }

    private function header(array $labels): void
    {
        foreach (array_values($labels) as $i => $label) {
            $this->sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1).$this->row, $label);
        }
        $last = Coordinate::stringFromColumnIndex(max(1, count($labels)));
        $this->sheet->getStyle("A{$this->row}:{$last}{$this->row}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::HEAD]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        $this->sheet->getRowDimension($this->row)->setRowHeight(30);
        $this->row++;
    }

    /** @param array<string, string> $formats column letter => number format */
    private function cells(array $values, array $formats = []): void
    {
        foreach (array_values($values) as $i => $v) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            if (is_string($v)) {
                $this->sheet->setCellValueExplicit($col.$this->row, $v, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            } else {
                $this->sheet->setCellValue($col.$this->row, $v);
            }
            if (isset($formats[$col])) {
                $this->sheet->getStyle($col.$this->row)->getNumberFormat()->setFormatCode($formats[$col]);
            }
        }
        $this->sheet->getStyle('B'.$this->row)->getAlignment()->setWrapText(true);
        $this->row++;
    }

    /** A totals row: the label right-aligned over the columns before the last, the amount (a number or a formula) in the last. */
    private function total(string $label, float|string $value, int $cols, bool $bold = false): void
    {
        $last = Coordinate::stringFromColumnIndex($cols);
        $before = Coordinate::stringFromColumnIndex($cols - 1);
        $this->sheet->setCellValue('A'.$this->row, $label);
        $this->sheet->mergeCells("A{$this->row}:{$before}{$this->row}");
        $this->sheet->getStyle('A'.$this->row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $this->sheet->setCellValue($last.$this->row, $value);
        $this->sheet->getStyle($last.$this->row)->getNumberFormat()->setFormatCode('#,##0.00');
        $this->grid("A{$this->row}:{$last}{$this->row}");
        if ($bold) {
            $this->sheet->getStyle("A{$this->row}:{$last}{$this->row}")->getFont()->setBold(true);
        }
        $this->row++;
    }

    private function terms(array $pairs, int $cols): void
    {
        $last = Coordinate::stringFromColumnIndex($cols);
        foreach ($pairs as [$k, $v]) {
            if ($v === null || trim((string) $v) === '') {
                continue;
            }
            $this->sheet->setCellValue('A'.$this->row, $k);
            $this->sheet->getStyle('A'.$this->row)->getFont()->setBold(true);
            $this->sheet->setCellValueExplicit('B'.$this->row, (string) $v, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $this->sheet->mergeCells("B{$this->row}:{$last}{$this->row}");
            $this->sheet->getStyle('B'.$this->row)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $lines = max(1, substr_count((string) $v, "\n") + 1, (int) ceil(mb_strlen((string) $v) / 90));
            $this->sheet->getRowDimension($this->row)->setRowHeight(15 * $lines);
            $this->row++;
        }
    }

    private function grid(string $range): void
    {
        $this->sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('222222');
    }

    private function widths(array $w): void
    {
        foreach ($w as $col => $width) {
            $this->sheet->getColumnDimension($col)->setWidth($width);
        }
    }
}
