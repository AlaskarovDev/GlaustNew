<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Category;
use App\Models\Deal;
use App\Models\Expense;
use App\Models\LogisticsPayment;
use App\Models\SupplierPayment;
use App\Services\BankLedger;
use App\Services\ExpenseService;
use App\Services\SupplierPaymentService;
use App\Support\Reports\ProfitLossReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * glaust:report-trades: the Trades of the company's own report are bound to the bank operations already in the
 * books; the P&L, cash flow and balance stay as they were, and removing a payment keeps the bank operation.
 */
class ReportTradesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_trades_of_the_report_bind_the_bank_and_leave_the_books_as_they_are(): void
    {
        $this->fakeCbar();
        $admin = $this->makeCompany();
        $day = fn (int $back) => today()->subDays($back)->toDateString();
        $years = implode(',', array_unique([substr($day(20), 0, 4), substr($day(0), 0, 4)]));

        [$in, $out, $log, $pl] = $this->inTenant($admin, function () use ($day) {
            $eur = BankAccount::create(['name' => 'Bank EUR', 'bank_name' => 'Bank A', 'currency' => 'EUR']);
            $rub = BankAccount::create(['name' => 'Bank RUB', 'bank_name' => 'Bank A', 'currency' => 'RUB']);
            $in = app(BankLedger::class)->record($rub, ['direction' => 'in', 'transaction_date' => $day(10), 'amount' => 150000, 'purpose' => 'Alıcının ödənişi']);
            $expense = fn (BankAccount $a, string $cat, float $amount, int $back) => app(ExpenseService::class)->save(new Expense, [
                'expense_date' => $day($back), 'category_id' => Category::firstOrCreate(['scope' => 'expense', 'name' => $cat], ['color' => '#64748b'])->id,
                'description' => $cat, 'amount' => $amount, 'currency' => $a->currency, 'status' => 'paid', 'payment_method' => 'bank',
                'paid_at' => $day($back), 'bank_account_id' => $a->id,
            ]);
            $expense($eur, 'Satıcı GmbH', 1000, 9);
            $out = BankTransaction::latest('id')->firstOrFail();
            $expense($rub, 'Daşıyıcı OOO', 20000, 8);
            $log = BankTransaction::latest('id')->firstOrFail();

            return [$in->id, $out->id, $log->id, json_encode((new ProfitLossReport)->build(substr($day(20), 0, 7), substr($day(0), 0, 7)))];
        });

        $file = tempnam(sys_get_temp_dir(), 'rt');
        file_put_contents($file, json_encode([
            'parties' => [['key' => 's', 'name' => 'Satıcı GmbH', 'type' => 'supplier'], ['key' => 'b', 'name' => 'Alıcı OOO', 'type' => 'customer'],
                ['key' => 'l', 'name' => 'Daşıyıcı OOO', 'type' => 'logistics']],
            'projects' => [['key' => 'p', 'code' => 'R-SB', 'name' => 'Satıcı → Alıcı', 'currency' => 'EUR']],
            'deals' => [[
                'key' => 'd1', 'project' => 'p', 'title' => 'A-1 · S-1', 'date' => $day(20), 'seller' => 's', 'buyer' => 'b', 'currency' => 'EUR', 'sale_currency' => 'RUB', 'completed' => true,
                'invoices' => [['number' => 'S-1', 'date' => $day(20), 'amount' => 1000, 'final' => ['amount' => 150000, 'currency' => 'RUB', 'number' => 'A-1', 'date' => $day(5)]]],
                'receipts' => [$in], 'payments' => [['tx' => $out, 'amount' => 1000]],
                'logistics' => [['party' => 'l', 'number' => 'L-1', 'date' => $day(8), 'amount' => 20000, 'currency' => 'RUB', 'act_number' => 'AKT-1', 'act_date' => $day(5),
                    'invoice' => 0, 'payments' => [['tx' => $log, 'amount' => 20000]]]],
            ]],
        ]));
        $id = (string) $admin->company_id;

        $code = \Illuminate\Support\Facades\Artisan::call('glaust:report-trades', ['company' => $id, 'file' => $file, '--tag' => 'R1', '--years' => $years, '--dry' => true]);
        $said = \Illuminate\Support\Facades\Artisan::output();
        $this->assertSame(0, $code, $said);
        $this->assertStringContainsString('hesabatlar eynidir — heç nə yazılmadı', $said);
        $this->assertSame(0, $this->inTenant($admin, fn () => Deal::count()), 'the dry run leaves nothing');

        $this->artisan('glaust:report-trades', ['company' => $id, 'file' => $file, '--tag' => 'R1', '--years' => $years])
            ->expectsOutputToContain('Yazıldı: hesabatlar eynidir.')->assertSuccessful();
        $this->artisan('glaust:report-trades', ['company' => $id, 'file' => $file, '--tag' => 'R1', '--years' => $years])->expectsOutputToContain('artıq yazılıb')->assertFailed();

        $this->inTenant($admin, function () use ($admin, $in, $out, $log, $pl, $day) {
            $deal = Deal::with('invoices', 'payments', 'supplierPayments', 'logisticsActs.payments')->firstOrFail();
            $this->assertTrue($deal->pl_external);
            $this->assertSame('completed', $deal->status);
            $this->assertSame([$in], $deal->payments->pluck('id')->all(), 'the buyer\'s money is the statement\'s operation');
            $this->assertSame($out, $deal->supplierPayments->first()->transaction_id);
            $this->assertSame($log, $deal->logisticsActs->first()->payments->first()->transaction_id);
            $this->assertSame(3, BankTransaction::count(), 'no bank operation is made');
            $this->assertSame($pl, json_encode((new ProfitLossReport)->build(substr($day(20), 0, 7), substr($day(0), 0, 7))));

            $this->actingAs($admin)->get(route('deals.show', $deal))->assertOk()->assertSee('Mənfəət-zərərə artıq daxildir.');

            // removing the payment keeps the operation of the statement
            app(SupplierPaymentService::class)->delete($deal->supplierPayments->first());
            $this->assertTrue(BankTransaction::whereKey($out)->exists());
        });

        $this->artisan('glaust:report-trades', ['company' => $id, '--tag' => 'R1', '--years' => $years, '--undo' => true])
            ->expectsOutputToContain('Geri alındı: 1 sifariş')->assertSuccessful();
        $this->inTenant($admin, function () use ($in) {
            $this->assertSame(0, Deal::count());
            $this->assertSame(3, BankTransaction::count(), 'undo keeps every operation');
            $this->assertNull(BankTransaction::find($in)->deal_id);
            $this->assertSame(0, SupplierPayment::count() + LogisticsPayment::count());
        });
    }
}
