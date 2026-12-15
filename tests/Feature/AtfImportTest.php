<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Counterparty;
use App\Models\CurrencyExchange;
use App\Models\Deal;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\LogisticsAct;
use App\Models\LogisticsPayment;
use App\Models\Project;
use App\Models\SupplierPayment;
use App\Support\Reports\TradeReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Toplu Trade importu: an ATF workbook → Trades worked through end to end, row by row. */
class AtfImportTest extends TestCase
{
    use RefreshDatabase;

    /** A workbook in the ATF layout (sheet «ATF», headers on row 2, data from row 3). */
    private function workbook(array $rows, ?array $headers = null): UploadedFile
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('ATF');
        foreach ($headers ?? ['B' => 'Номер инвойса Ellis', 'H' => 'Цена инвойса AXIOS', 'AX' => 'ODENIS LOGISTIKA', 'BI' => 'AKT TARIX'] as $col => $h) {
            $sheet->setCellValue($col.'2', $h);
        }
        foreach ($rows as $i => $row) {
            foreach ($row as $col => $v) {
                $sheet->setCellValue($col.($i + 3), $v);
            }
        }
        $sheet->setCellValue('J3', '=D3*0.25%');   // a formula cell, as in the sheet
        $path = tempnam(sys_get_temp_dir(), 'atf').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'ATF (kurslarla).xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_rows_become_trades_with_every_operation(): void
    {
        $this->fakeCbar();
        $admin = $this->makeCompany();
        [$ellis, $axios, $carrier, $eur, $rub, $azn] = $this->inTenant($admin, fn () => [
            Counterparty::create(['type' => 'supplier', 'entity_type' => 'legal', 'name' => 'Ellis GmbH', 'country' => 'Almaniya']),
            Counterparty::create(['type' => 'customer', 'entity_type' => 'legal', 'name' => 'Axios LLC', 'country' => 'Russia']),
            Counterparty::create(['type' => 'logistics', 'entity_type' => 'legal', 'name' => 'Ritloga', 'country' => 'Poland']),
            BankAccount::create(['name' => 'EURO', 'bank_name' => 'Turan', 'currency' => 'EUR', 'is_active' => true]),
            BankAccount::create(['name' => 'RUBL', 'bank_name' => 'Turan', 'currency' => 'RUB', 'is_active' => true]),
            BankAccount::create(['name' => 'AZN', 'bank_name' => 'Turan', 'currency' => 'AZN', 'is_active' => true]),
        ]);
        $this->actingAs($admin);
        $this->get(route('imports.atf.create'))->assertOk()->assertSee('Toplu sifariş importu');

        // the template keeps the ATF sheet's columns (A…BT) and headers, so rows can be pasted over
        $this->get(route('imports.atf.create'))->assertSee(route('imports.atf.template'), false);
        $tpl = $this->get(route('imports.atf.template'))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        file_put_contents($path, $tpl->streamedContent());
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getSheetByName('ATF');
        $this->assertSame(['Номер инвойса Ellis', 'Цена инвойса AXIOS', 'ODENIS LOGISTIKA', 'AKT TARIX', 'XALIS MENFEET'],
            [$sheet->getCell('B2')->getValue(), $sheet->getCell('H2')->getValue(), $sheet->getCell('AX2')->getValue(), $sheet->getCell('BI2')->getValue(), $sheet->getCell('BT2')->getValue()]);
        $this->assertSame(['rows' => [], 'errors' => ['Cədvəldə sifariş sətri tapılmadı.']], \App\Imports\Atf\AtfSheet::parse($path));

        $file = $this->workbook([
            ['A' => 1, 'B' => '916161494', 'C' => '27.12.2024', 'D' => 73644.8, 'E' => '07.01.2025', 'F' => 'ATFAXI-1204', 'G' => '27.12.2024', 'H' => 9898036.68, 'I' => 9300,
                'K' => '27.12.2024', 'N' => 1.79, 'O' => 0.0165, 'T' => '29.12.2024', 'X' => '07.01.2025', 'AF' => 1.779, 'AG' => 0.0159, 'AO' => 9898036.68, 'AP' => 73829,
                'AX' => 979732.68, 'AY' => '10.02.2025', 'BA' => 0.017526, 'BB' => 42.93, 'BF' => 'VAM25006583_179', 'BG' => '28.01.2025', 'BH' => 'VAM25006583', 'BI' => '28.01.2025'],
            ['A' => 54, 'B' => '02/EXP/2026', 'C' => '19.06.2026', 'D' => 68114, 'F' => 'ATFAXI-0601', 'G' => '30.06.2026', 'H' => 7250948.08, 'I' => 7900,
                'K' => '30.06.2026', 'N' => 1.95, 'O' => 0.0214, 'T' => '01.07.2026', 'X' => '01.07.2026', 'AF' => 1.944, 'AG' => 0.0215, 'AO' => 6528048.08, 'AP' => 67961,
                'AX' => 722900, 'AY' => '01.07.2026', 'BA' => 0.021697, 'BF' => 'KIK26011981_1358', 'BG' => '01.07.2026'],
            ['A' => 55, 'D' => 100],   // no seller invoice number: refused
        ]);
        $setup = ['supplier_id' => $ellis->id, 'buyer_id' => $axios->id, 'logistics_id' => $carrier->id, 'eur_account' => $eur->id, 'rub_account' => $rub->id, 'azn_account' => $azn->id];

        $this->post(route('imports.atf.store'), ['eur_account' => $rub->id] + $setup + ['file' => $file, 'project_name' => 'ATF'])->assertSessionHasErrors('eur_account');
        $res = $this->post(route('imports.atf.store'), $setup + ['file' => $this->workbook([]), 'project_name' => 'ATF']);
        $res->assertSessionHas('error');   // no Trade rows

        $res = $this->post(route('imports.atf.store'), $setup + ['file' => $file, 'project_name' => 'ATF 2025–2026']);
        $res->assertRedirect();
        $token = basename($res->headers->get('Location'));
        $this->get(route('imports.atf.show', $token))->assertOk()->assertSee('916161494')->assertSee('02/EXP/2026')
            ->assertSee('Satıcıya ödəniş tarixi yoxdur — əməliyyat tarixi (X) götürülür.')->assertSee('Akt hələ yoxdur');

        $this->postJson(route('imports.atf.row', [$token, 0]))->assertJsonPath('ok', true)->assertJsonCount(7, 'steps');
        $this->postJson(route('imports.atf.row', [$token, 1]))->assertJsonPath('ok', true);
        $this->postJson(route('imports.atf.row', [$token, 2]))->assertJsonPath('ok', false);
        $this->postJson(route('imports.atf.row', [$token, 0]))->assertJsonPath('skipped', true);   // never twice
        // the whole sheet again into another project: a Trade imported elsewhere is not imported again
        $again = $this->post(route('imports.atf.store'), $setup + ['file' => $this->workbook([['A' => 54, 'B' => '02/EXP/2026', 'C' => '19.06.2026', 'D' => 68114, 'H' => 7250948.08]]),
            'project_name' => 'ATF 2026']);
        $this->postJson(route('imports.atf.row', [basename($again->headers->get('Location')), 0]))->assertJsonPath('skipped', true);
        $this->assertSame(2, $this->inTenant($admin, fn () => Deal::count()));

        $this->inTenant($admin, function () use ($eur, $azn) {
            $project = Project::where('name', 'ATF 2025–2026')->firstOrFail();
            $this->assertSame(2, Deal::where('project_id', $project->id)->count());
            $inv = Invoice::where('number', '916161494')->firstOrFail();
            $this->assertSame(['manual', '73644.80', '9898036.68', 'ATFAXI-1204', '1.79000000', '0.01650000', 'forecast', '9300.00'],
                [$inv->entry_mode, $inv->total, $inv->final_amount, $inv->sale_number, $inv->fx_base_azn, $inv->fx_target_azn, $inv->logistics_mode, $inv->logistics_amount]);
            $deal = $inv->deal;
            $this->assertSame('completed', $deal->status);
            $this->assertSame(9898036.68, (float) BankTransaction::where('deal_id', $deal->id)->where('direction', 'in')->where('kind', 'regular')->sum('amount'));
            $this->assertSame([['sell', 'RUB', '9898036.68'], ['buy', 'EUR', '73829.00']],
                CurrencyExchange::where('deal_id', $deal->id)->orderBy('id')->get()->map(fn ($x) => [$x->direction, $x->currency, $x->amount])->all());
            $sp = SupplierPayment::where('deal_id', $deal->id)->firstOrFail();
            $this->assertSame(['2025-01-07', '73644.80', '184.11'], [$sp->payment_date->toDateString(), $sp->amount, $sp->fee_amount], 'the fee from the formula J = D × 0.25%');
            $act = LogisticsAct::where('deal_id', $deal->id)->firstOrFail();
            $this->assertSame(['VAM25006583_179', 'VAM25006583', '2025-01-28', 'RUB', '979732.68'], [$act->logistics_invoice_number, $act->act_number, $act->act_date->toDateString(), $act->currency, $act->amount]);
            $lp = LogisticsPayment::where('logistics_act_id', $act->id)->firstOrFail();
            $this->assertSame([979732.68, 42.93, $azn->id], [(float) $lp->amount, (float) $lp->fee_account_amount, (int) $lp->fee_account_id], 'fee 42.93 AZN at the bank rate 0.017526');
            $this->assertSame(1, Expense::where('deal_id', $deal->id)->where('currency', 'AZN')->count());

            // the last row: no act yet, seller paid on the operation day, fees by the bank's rule
            $late = Invoice::where('number', '02/EXP/2026')->firstOrFail()->deal;
            $this->assertSame('2026-07-01', SupplierPayment::where('deal_id', $late->id)->firstOrFail()->payment_date->toDateString());
            $this->assertNull(LogisticsAct::where('deal_id', $late->id)->firstOrFail()->act_date);
            // the balance: no act yet — the buyer's money an advance received (64), the carrier's an advance paid (61)
            $bal = app(\App\Support\Reports\BalanceReport::class)->build('2026-07-31');
            $this->assertContains('Sifariş '.$late->code.' · logistikaya avans', array_column($bal['assets']['61']['items'], 't'));
            $this->assertContains('Sifariş '.$late->code.' · alıcıdan avans', array_column($bal['liabilities']['64']['items'], 't'));
            $this->assertNotContains('Sifariş '.$late->code.' · logistikaya borc', array_column($bal['liabilities']['60']['items'], 't'));
            // every figure opens into the operations it is made of — dated, adding up to it
            $opened = 0;
            foreach (['assets', 'liabilities'] as $side) {
                foreach ($bal[$side] as $code => $l) {
                    foreach ($l['items'] as $it) {
                        if (! empty($it['d'])) {
                            $opened++;
                            $this->assertEqualsWithDelta($it['a'], array_sum(array_column($it['d'], 'a')), 0.011, "{$code}: {$it['t']}");
                        }
                    }
                }
            }
            $this->assertGreaterThan(3, $opened);
            $avans = collect($bal['assets']['61']['items'])->firstWhere('t', 'Sifariş '.$late->code.' · logistikaya avans');
            $this->assertStringContainsString('Logistikaya ödəniş', collect($avans['d'])->pluck('t')->implode(' | '));
            $this->assertStringContainsString('Akt hələ yoxdur', collect($avans['d'])->pluck('t')->implode(' | '));
            // no act, no sale in MZ — the logistics invoice's day does not stand in for the act
            $pl = (new \App\Support\Reports\ProfitLossReport)->build('2026-06', '2026-07');
            $this->assertSame([0.0, 0.0], [$pl['lines']['217.2']['total'], $pl['lines']['232.1']['total']]);

            // and the report picks them up
            $rows = app(TradeReport::class)->rows(Deal::where('project_id', $project->id)->get());
            $this->assertSame(['916161494', '02/EXP/2026'], array_column($rows, 'seller_no'));
            $this->assertSame('ATFAXI-1204', $rows[0]['buyer_no']);
            $this->assertNotNull($rows[0]['AQ']);
        });

        // deleting the Trades takes every operation with them — the accounts are back to zero
        foreach ($this->inTenant($admin, fn () => Deal::pluck('code', 'id')) as $id => $code) {
            $this->delete(route('deals.destroy', $id), ['confirm_code' => $code])->assertSessionHasNoErrors();
        }
        $this->inTenant($admin, function () use ($eur, $rub, $azn) {
            $this->assertSame([0, 0, 0, 0], [Deal::count(), CurrencyExchange::count(), BankTransaction::count(), Expense::count()]);
            $this->assertSame([0.0, 0.0, 0.0], [BankAccount::find($eur->id)->balance(), BankAccount::find($rub->id)->balance(), BankAccount::find($azn->id)->balance()]);
        });
    }

    /** Roubles sold in parts at different rates: AI typed as a×r1 + b×r2 → one exchange per part, the report adds them up. */
    public function test_money_exchanged_in_parts_at_different_rates(): void
    {
        $this->fakeCbar();
        $admin = $this->makeCompany();
        [$ellis, $axios, $eur, $rub, $azn] = $this->inTenant($admin, fn () => [
            Counterparty::create(['type' => 'supplier', 'entity_type' => 'legal', 'name' => 'Ellis GmbH', 'country' => 'Almaniya']),
            Counterparty::create(['type' => 'customer', 'entity_type' => 'legal', 'name' => 'Axios LLC', 'country' => 'Russia']),
            BankAccount::create(['name' => 'EURO', 'bank_name' => 'Turan', 'currency' => 'EUR', 'is_active' => true]),
            BankAccount::create(['name' => 'RUBL', 'bank_name' => 'Turan', 'currency' => 'RUB', 'is_active' => true]),
            BankAccount::create(['name' => 'AZN', 'bank_name' => 'Turan', 'currency' => 'AZN', 'is_active' => true]),
        ]);
        $this->actingAs($admin);
        $file = $this->workbook([
            ['A' => 3, 'B' => '916161697', 'C' => '15.01.2025', 'D' => 73166.72, 'E' => '28.01.2025', 'F' => 'ATFAXI-1402', 'G' => '24.01.2025', 'H' => 9895225.84,
                'K' => '25.01.2025', 'N' => 1.787, 'O' => 0.0167, 'T' => '27.01.2025', 'X' => '27.01.2025', 'AF' => 1.789, 'AG' => 0.01728, 'AO' => 9895225.84, 'AP' => 73350,
                'AH' => '=AF3*D3', 'AI' => '=9220769.58*0.01728+674456.26*0.017382'],
            ['A' => 4, 'B' => '916161698', 'C' => '15.01.2025', 'D' => 1000, 'H' => 120000, 'T' => '27.01.2025', 'X' => '27.01.2025', 'AF' => 1.8, 'AG' => 0.018, 'AO' => 120000, 'AP' => 1000,
                'AI' => '=AG4*H4'],   // the usual formula: one rate
        ]);
        $parsed = \App\Imports\Atf\AtfSheet::parse($file->getRealPath());
        $this->assertSame([[9220769.58, 0.01728], [674456.26, 0.017382]], $parsed['rows'][0]['rub_parts']);
        $this->assertNull($parsed['rows'][0]['eur_parts'], '=AF3*D3 refers to cells — the usual single rate');
        $this->assertNull($parsed['rows'][1]['rub_parts']);
        $this->assertStringContainsString('Rubl 2 hissədə, fərqli kurslarla', implode(' ', $parsed['rows'][0]['notes']));

        $res = $this->post(route('imports.atf.store'), ['file' => $file, 'project_name' => 'ATF', 'supplier_id' => $ellis->id, 'buyer_id' => $axios->id,
            'eur_account' => $eur->id, 'rub_account' => $rub->id, 'azn_account' => $azn->id]);
        $token = basename($res->headers->get('Location'));
        $this->postJson(route('imports.atf.row', [$token, 0]))->assertJsonPath('ok', true)->assertJsonFragment(['Rubl satışı (2 hissə)']);
        $this->postJson(route('imports.atf.row', [$token, 1]))->assertJsonPath('ok', true);

        $this->inTenant($admin, function () {
            $deal = Invoice::where('number', '916161697')->firstOrFail()->deal;
            $this->assertSame([['9220769.58', '0.017280000000'], ['674456.26', '0.017382000000']],
                CurrencyExchange::where('deal_id', $deal->id)->where('direction', 'sell')->orderBy('id')->get()->map(fn ($x) => [$x->amount, $x->bank_rate])->all());
            $this->assertSame(1, CurrencyExchange::where('deal_id', $deal->id)->where('direction', 'buy')->count());
            $r = app(TradeReport::class)->rows(Deal::whereKey($deal->id)->get())[0];
            $this->assertEqualsWithDelta(9220769.58 * 0.01728 + 674456.26 * 0.017382, $r['AI'], 0.01, 'AI as the sheet types it');
            $this->assertEqualsWithDelta(9895225.84 * $r['Z'] - $r['AI'], $r['AL'], 0.01, 'AL = AD − AI');
            $plain = Invoice::where('number', '916161698')->firstOrFail()->deal;
            $this->assertSame(1, CurrencyExchange::where('deal_id', $plain->id)->where('direction', 'sell')->count());
        });
    }

    /** Exchanges left by Trades deleted before deleting took them along: removed from the exchanges page. */
    public function test_leftover_import_exchanges_can_be_removed(): void
    {
        $this->fakeCbar();
        $admin = $this->makeCompany();
        [$azn, $eur] = $this->inTenant($admin, fn () => [
            BankAccount::create(['name' => 'AZN', 'bank_name' => 'Turan', 'currency' => 'AZN', 'opening_balance' => 1000000, 'is_active' => true]),
            BankAccount::create(['name' => 'EUR', 'bank_name' => 'Turan', 'currency' => 'EUR', 'is_active' => true]),
        ]);
        $this->actingAs($admin);
        $day = today()->subDay()->toDateString();
        foreach (['ATF 916161494', ''] as $ref) {
            $this->post(route('bank.exchanges.store'), ['exchange_date' => $day, 'direction' => 'buy', 'currency' => 'EUR', 'counter_currency' => 'AZN',
                'amount' => '1000', 'bank_rate' => '2', 'from_account_id' => $azn->id, 'to_account_id' => $eur->id, 'reference' => $ref])->assertSessionHasNoErrors();
        }
        $this->get(route('bank.exchanges.index'))->assertOk()->assertSee('Silinmiş sifarişlərdən qalan 1 valyuta əməliyyatı');
        $this->delete(route('bank.exchanges.orphans'))->assertSessionHas('success');
        $this->inTenant($admin, function () use ($eur) {
            $this->assertSame([''], CurrencyExchange::pluck('reference')->map(fn ($r) => (string) $r)->all(), 'only the import leftover goes');
            $this->assertSame(1000.0, BankAccount::find($eur->id)->balance());
        });
        $this->get(route('bank.exchanges.index'))->assertDontSee('Silinmiş sifarişlərdən qalan');
    }

    /** cbar.az unreachable: the sheet's own CBAR columns (L/M, U/V, Y/Z, BJ/BK) stand in for their days, nothing else. */
    public function test_cbar_down_the_sheets_rates_of_the_same_days_are_used(): void
    {
        $this->fakeCbar(['11.03.2025', '14.03.2025', '07.04.2025']);
        $admin = $this->makeCompany();
        [$ellis, $axios, $eur, $rub, $azn] = $this->inTenant($admin, fn () => [
            Counterparty::create(['type' => 'supplier', 'entity_type' => 'legal', 'name' => 'Ellis GmbH', 'country' => 'Almaniya']),
            Counterparty::create(['type' => 'customer', 'entity_type' => 'legal', 'name' => 'Axios LLC', 'country' => 'Russia']),
            BankAccount::create(['name' => 'EURO', 'bank_name' => 'Turan', 'currency' => 'EUR', 'is_active' => true]),
            BankAccount::create(['name' => 'RUBL', 'bank_name' => 'Turan', 'currency' => 'RUB', 'is_active' => true]),
            BankAccount::create(['name' => 'AZN', 'bank_name' => 'Turan', 'currency' => 'AZN', 'is_active' => true]),
        ]);
        $this->actingAs($admin);
        $file = $this->workbook([
            ['A' => 1, 'B' => '916163090', 'C' => '11.03.2025', 'D' => 76054.39, 'E' => '14.03.2025', 'F' => 'ATFAXI-0303', 'G' => '11.03.2025', 'H' => 9198534.96,
                'K' => '11.03.2025', 'L' => 1.8435, 'M' => 0.019551, 'N' => 1.85, 'O' => 0.0196,
                'T' => '14.03.2025', 'U' => 1.8429, 'V' => 0.019736, 'X' => '14.03.2025', 'Y' => 1.8429, 'Z' => 0.019736,
                'AF' => 1.851, 'AG' => 0.0196, 'AO' => 9198534.96, 'AP' => 76054.39, 'BI' => '07.04.2025', 'BJ' => 1.8592, 'BK' => 0.020224],
        ]);
        $parsed = \App\Imports\Atf\AtfSheet::parse($file->getRealPath());
        $this->assertContains(['EUR', '2025-03-11', 1.8435], $parsed['rows'][0]['cbar']);
        $this->assertContains(['RUB', '2025-04-07', 0.020224], $parsed['rows'][0]['cbar']);

        $res = $this->post(route('imports.atf.store'), ['file' => $file, 'project_name' => 'ATF', 'supplier_id' => $ellis->id, 'buyer_id' => $axios->id,
            'eur_account' => $eur->id, 'rub_account' => $rub->id, 'azn_account' => $azn->id]);
        $token = basename($res->headers->get('Location'));
        $this->postJson(route('imports.atf.row', [$token, 0]))->assertJsonPath('ok', true);

        $this->inTenant($admin, function () {
            $inv = Invoice::where('number', '916163090')->firstOrFail();
            $this->assertSame('1.84350000', (string) $inv->cbar_rate, 'the invoice at the sheet rate of 11.03');
            $this->assertSame(['ATF Excel'], \App\Models\CurrencyRate::where('rate_date', '2025-03-11')->pluck('source')->unique()->values()->all());
        });
    }

    /**
     * A later copy of the sheet whose columns moved (AS…AU deleted: the logistics from AV, the act in BF/BG) is read by its
     * headers; a Trade imported before without logistics gets them from it, nothing else changes.
     */
    public function test_shifted_columns_and_logistics_added_to_an_imported_trade(): void
    {
        $this->fakeCbar();
        $admin = $this->makeCompany();
        [$ellis, $axios, $carrier, $eur, $rub, $azn] = $this->inTenant($admin, fn () => [
            Counterparty::create(['type' => 'supplier', 'entity_type' => 'legal', 'name' => 'Ellis GmbH', 'country' => 'Almaniya']),
            Counterparty::create(['type' => 'customer', 'entity_type' => 'legal', 'name' => 'Axios LLC', 'country' => 'Russia']),
            Counterparty::create(['type' => 'logistics', 'entity_type' => 'legal', 'name' => 'OOO ORIENTLOG', 'country' => 'Russia']),
            BankAccount::create(['name' => 'EURO', 'bank_name' => 'Turan', 'currency' => 'EUR', 'is_active' => true]),
            BankAccount::create(['name' => 'RUBL', 'bank_name' => 'Turan', 'currency' => 'RUB', 'is_active' => true]),
            BankAccount::create(['name' => 'AZN', 'bank_name' => 'Turan', 'currency' => 'AZN', 'is_active' => true]),
        ]);
        $this->actingAs($admin);
        $base = ['A' => 7, 'B' => '916162010', 'C' => '04.02.2025', 'D' => 79859.88, 'E' => '10.02.2025', 'F' => 'ATFAXI-0201', 'G' => '07.02.2025', 'H' => 10126927.68,
            'T' => '10.02.2025', 'X' => '10.02.2025', 'AF' => 1.759, 'AG' => 0.0174, 'AO' => 10126927.68, 'AP' => 80050];
        $setup = ['project_name' => 'ATF', 'supplier_id' => $ellis->id, 'buyer_id' => $axios->id, 'logistics_id' => $carrier->id,
            'eur_account' => $eur->id, 'rub_account' => $rub->id, 'azn_account' => $azn->id];

        // 1. the first copy: no logistics yet
        $res = $this->post(route('imports.atf.store'), ['file' => $this->workbook([$base])] + $setup);
        $this->postJson(route('imports.atf.row', [basename($res->headers->get('Location')), 0]))->assertJsonPath('ok', true);
        $project = $this->inTenant($admin, fn () => \App\Models\Project::firstOrFail());
        $deal = $this->inTenant($admin, fn () => Invoice::where('number', '916162010')->firstOrFail()->deal);
        $this->assertSame(0, $this->inTenant($admin, fn () => $deal->logisticsActs()->count()));

        // 2. the later copy, columns shifted two to the left from AV on
        $shifted = ['B' => 'Номер инвойса Ellis', 'H' => 'Цена инвойса AXIOS', 'AV' => 'ODENIS LOGISTIKA', 'AW' => 'Log OdemeTARIX', 'AX' => 'MB Rubl', 'AY' => 'MB EUR',
            'AZ' => 'LOGISTIKA KOMISSIYA (AZN)', 'BD' => 'INV N', 'BE' => 'INV TARIX', 'BF' => 'AKT N', 'BG' => 'AKT TARIX', 'BH' => 'MB EUR AKTIN TARIXI', 'BI' => 'MB RUR AKTIN TARIXI '];
        $file = $this->workbook([$base + ['AV' => 854077, 'AW' => '05.03.2025', 'AX' => 0.018942, 'AY' => 1.8053, 'AZ' => 40.45,
            'BD' => 'VAM25006712_398', 'BE' => '03.03.2025', 'BF' => 'VAM25006712', 'BG' => '03.03.2025', 'BH' => 1.771, 'BI' => 0.019004]], $shifted);
        $row = \App\Imports\Atf\AtfSheet::parse($file->getRealPath())['rows'][0];
        $this->assertSame([854077.0, '2025-03-05', 'VAM25006712_398', '2025-03-03', 'VAM25006712', '2025-03-03', 0.018942],
            [$row['logistics_paid'], $row['logistics_date'], $row['logistics_no'], $row['logistics_inv_date'], $row['act_no'], $row['act_date'], $row['logistics_rate']]);

        $res = $this->post(route('imports.atf.store'), ['file' => $file, 'project_id' => $project->id] + array_diff_key($setup, ['project_name' => 1]));
        $token = basename($res->headers->get('Location'));
        $this->get(route('imports.atf.show', $token))->assertOk()->assertSee('Yenilənəcək');
        $this->postJson(route('imports.atf.row', [$token, 0]))->assertJsonPath('ok', true)->assertJsonPath('updated', true);
        $this->inTenant($admin, function () use ($deal, $carrier) {
            $act = $deal->logisticsActs()->with('payments')->sole();
            $this->assertSame(['VAM25006712', '2025-03-03', $carrier->id, '854077.00'], [$act->act_number, $act->act_date->toDateString(), $act->counterparty_id, (string) $act->payments->sole()->amount]);
            $this->assertSame(1, Invoice::where('number', '916162010')->count(), 'no second sifariş');
        });
        // a second run leaves it be
        $this->postJson(route('imports.atf.row', [$token, 0]))->assertJsonPath('skipped', true);
    }

    /** glaust:atf-complete: the same completion from a command — the carrier and accounts of the company's other logistics. */
    public function test_complete_command_adds_missing_logistics(): void
    {
        $this->fakeCbar();
        $admin = $this->makeCompany();
        [$ellis, $axios, $carrier, $eur, $rub, $azn] = $this->inTenant($admin, fn () => [
            Counterparty::create(['type' => 'supplier', 'entity_type' => 'legal', 'name' => 'Ellis GmbH', 'country' => 'Almaniya']),
            Counterparty::create(['type' => 'customer', 'entity_type' => 'legal', 'name' => 'Axios LLC', 'country' => 'Russia']),
            Counterparty::create(['type' => 'logistics', 'entity_type' => 'legal', 'name' => 'Xezer Logistic', 'country' => 'Azərbaycan']),
            BankAccount::create(['name' => 'EURO', 'bank_name' => 'Turan', 'currency' => 'EUR', 'is_active' => true]),
            BankAccount::create(['name' => 'RUBL', 'bank_name' => 'Turan', 'currency' => 'RUB', 'is_active' => true]),
            BankAccount::create(['name' => 'AZN', 'bank_name' => 'Turan', 'currency' => 'AZN', 'is_active' => true]),
        ]);
        $this->actingAs($admin);
        $row = fn ($no) => ['B' => $no, 'C' => '04.02.2025', 'D' => 1000, 'H' => 120000, 'T' => '10.02.2025', 'X' => '10.02.2025', 'AF' => 1.759, 'AG' => 0.0174, 'AO' => 120000, 'AP' => 1000];
        $withLogistics = ['AX' => 50000, 'AY' => '26.02.2025', 'BA' => 0.0197, 'BB' => 10, 'BF' => 'INV-1', 'BG' => '25.02.2025', 'BH' => 'AKT-1', 'BI' => '25.02.2025'];
        $res = $this->post(route('imports.atf.store'), ['file' => $this->workbook([$row('A-1') + $withLogistics, $row('B-2')]), 'project_name' => 'ATF', 'supplier_id' => $ellis->id,
            'buyer_id' => $axios->id, 'logistics_id' => $carrier->id, 'eur_account' => $eur->id, 'rub_account' => $rub->id, 'azn_account' => $azn->id]);
        $token = basename($res->headers->get('Location'));
        $this->postJson(route('imports.atf.row', [$token, 0]))->assertJsonPath('ok', true);
        $this->postJson(route('imports.atf.row', [$token, 1]))->assertJsonPath('ok', true);

        $later = $this->workbook([$row('B-2') + ['AX' => 60000, 'AY' => '14.03.2025', 'BA' => 0.0197, 'BB' => 12, 'BF' => 'INV-2', 'BG' => '12.03.2025', 'BH' => 'AKT-2', 'BI' => '12.03.2025'], $row('A-1') + $withLogistics]);
        $payload = base64_encode(gzencode(json_encode(['rows' => \App\Imports\Atf\AtfSheet::parse($later->getRealPath())['rows']])));
        $this->artisan('glaust:atf-complete', ['company' => (string) $admin->company_id, 'payload' => $payload, '--dry' => true])
            ->expectsOutputToContain('B-2 TR-2026-0002: əlavə olunacaq')->assertSuccessful();
        $this->assertSame(1, $this->inTenant($admin, fn () => \App\Models\LogisticsAct::count()), 'a dry run adds nothing');
        $this->artisan('glaust:atf-complete', ['company' => (string) $admin->company_id, 'payload' => $payload])
            ->expectsOutputToContain('logistika əlavə olundu')->expectsOutputToContain('A-1')->assertSuccessful();
        $this->inTenant($admin, function () use ($carrier, $rub) {
            $act = Invoice::where('number', 'B-2')->firstOrFail()->deal->logisticsActs()->with('payments')->sole();
            $this->assertSame(['AKT-2', $carrier->id, $rub->id], [$act->act_number, $act->counterparty_id, $act->payments->sole()->bank_account_id]);
            $this->assertSame(2, \App\Models\LogisticsAct::count());
        });
    }

    /** glaust:atf-import: a new row as a Trade with the setup of an imported one (--like); a dry run leaves nothing, never twice. */
    public function test_import_command_takes_the_setup_of_an_imported_trade(): void
    {
        $this->fakeCbar();
        $admin = $this->makeCompany();
        [$zenit, $axios, $carrier, $eur, $rub, $azn] = $this->inTenant($admin, fn () => [
            Counterparty::create(['type' => 'supplier', 'entity_type' => 'legal', 'name' => 'ZENIT', 'country' => 'Makedoniya']),
            Counterparty::create(['type' => 'customer', 'entity_type' => 'legal', 'name' => 'Axios LLC', 'country' => 'Russia']),
            Counterparty::create(['type' => 'logistics', 'entity_type' => 'legal', 'name' => 'ORIENTLOG', 'country' => 'Russia']),
            BankAccount::create(['name' => 'EURO', 'bank_name' => 'Turan', 'currency' => 'EUR', 'is_active' => true]),
            BankAccount::create(['name' => 'RUBL', 'bank_name' => 'Turan', 'currency' => 'RUB', 'is_active' => true]),
            BankAccount::create(['name' => 'AZN', 'bank_name' => 'Turan', 'currency' => 'AZN', 'is_active' => true]),
        ]);
        $this->actingAs($admin);
        $row = fn ($no) => ['B' => $no, 'C' => '04.02.2025', 'D' => 1000, 'H' => 120000, 'I' => 300, 'N' => 1.99, 'O' => 0.0192, 'T' => '10.02.2025', 'X' => '10.02.2025',
            'AF' => 1.759, 'AG' => 0.0174, 'AO' => 100000, 'AP' => 1000, 'AX' => 20000, 'AY' => '10.02.2025', 'BA' => 0.0197, 'BB' => 1.5, 'BF' => 'KIK-1', 'BG' => '10.02.2025'];
        $res = $this->post(route('imports.atf.store'), ['file' => $this->workbook([$row('01/EXP')]), 'project_name' => 'ZENIT 2026', 'supplier_id' => $zenit->id,
            'buyer_id' => $axios->id, 'logistics_id' => $carrier->id, 'eur_account' => $eur->id, 'rub_account' => $rub->id, 'azn_account' => $azn->id]);
        $this->postJson(route('imports.atf.row', [basename($res->headers->get('Location')), 0]))->assertJsonPath('ok', true);

        $payload = base64_encode(gzencode(json_encode(['rows' => \App\Imports\Atf\AtfSheet::parse($this->workbook([$row('01/EXP'), $row('04/EXP')])->getRealPath())['rows']])));
        $args = ['company' => (string) $admin->company_id, 'payload' => $payload, '--like' => '01/EXP'];
        $this->artisan('glaust:atf-import', $args + ['--dry' => true])->expectsOutputToContain('01/EXP: artıq var')
            ->expectsOutputToContain('04/EXP: Sifariş')->expectsOutputToContain('Yoxlama: heç nə yazılmadı.')->assertSuccessful();
        $this->assertSame(1, $this->inTenant($admin, fn () => Deal::count()), 'a dry run imports nothing');
        $this->artisan('glaust:atf-import', $args)->expectsOutputToContain('04/EXP: Sifariş')->assertSuccessful();
        $this->artisan('glaust:atf-import', $args)->expectsOutputToContain('04/EXP: artıq var')->assertSuccessful();
        $this->artisan('glaust:atf-import', ['--like' => 'yoxdur'] + $args)->assertFailed();

        $this->inTenant($admin, function () use ($zenit, $axios, $carrier, $eur, $rub, $azn) {
            $first = Invoice::where('number', '01/EXP')->firstOrFail()->deal;
            $inv = Invoice::where('number', '04/EXP')->firstOrFail();
            $deal = $inv->deal;
            $this->assertSame([$first->project_id, $zenit->id, $axios->id], [$deal->project_id, $deal->supplier_id, $deal->counterparty_id]);
            $this->assertSame(['1.99000000', '0.01920000', '300.00'], [$inv->fx_base_azn, $inv->fx_target_azn, $inv->logistics_amount]);
            $this->assertSame($eur->id, SupplierPayment::where('deal_id', $deal->id)->sole()->bank_account_id);
            $this->assertSame($rub->id, BankTransaction::where('deal_id', $deal->id)->where('direction', 'in')->where('kind', 'regular')->sole()->bank_account_id);
            $this->assertSame([$azn->id, $eur->id], [CurrencyExchange::where('deal_id', $deal->id)->where('direction', 'buy')->sole()->from_account_id,
                CurrencyExchange::where('deal_id', $deal->id)->where('direction', 'buy')->sole()->to_account_id]);
            $act = LogisticsAct::where('deal_id', $deal->id)->with('payments')->sole();
            $this->assertSame([$carrier->id, null, 1.5], [$act->counterparty_id, $act->act_date, (float) $act->payments->sole()->fee_account_amount]);
        });

        // glaust:deal-move: both Trades into a new project, with everything booked on them; the money stays where it is
        $before = $this->inTenant($admin, fn () => [BankAccount::find($eur->id)->balance(), BankAccount::find($azn->id)->balance()]);
        $move = ['company' => (string) $admin->company_id, '--deals' => '01/EXP,04/EXP', '--project' => 'ATF 2026'];
        $this->artisan('glaust:deal-move', $move + ['--dry' => true])->expectsOutputToContain('Layihə yaradıldı')->expectsOutputToContain('Yoxlama: heç nə dəyişmədi.')->assertSuccessful();
        $this->assertSame(0, $this->inTenant($admin, fn () => Project::where('name', 'ATF 2026')->count()), 'a dry run creates nothing');
        $this->artisan('glaust:deal-move', $move)->expectsOutputToContain('«ZENIT 2026» → «ATF 2026»')->assertSuccessful();
        $this->artisan('glaust:deal-move', $move)->expectsOutputToContain('artıq «ATF 2026» layihəsindədir')->assertSuccessful();
        $this->artisan('glaust:deal-move', ['--deals' => 'yoxdur'] + $move)->assertFailed();
        $this->inTenant($admin, function () use ($zenit, $axios, $eur, $azn, $before) {
            $p = Project::where('name', 'ATF 2026')->firstOrFail();
            $this->assertSame([$axios->id, $zenit->id, 'active'], [$p->counterparty_id, $p->supplier_id, $p->status]);
            $this->assertSame(2, Deal::where('project_id', $p->id)->count());
            foreach ([Invoice::class, BankTransaction::class, CurrencyExchange::class, Expense::class] as $model) {
                $this->assertSame(0, $model::whereNotNull('deal_id')->where('project_id', '!=', $p->id)->count(), $model.' moved with its sifariş');
            }
            $this->assertSame($before, [BankAccount::find($eur->id)->balance(), BankAccount::find($azn->id)->balance()]);
            $this->assertSame(2, count(app(TradeReport::class)->rows(Deal::where('project_id', $p->id)->get())));
        });
    }
}
