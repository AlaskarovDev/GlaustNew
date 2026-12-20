<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Category;
use App\Models\Company;
use App\Models\CompanyLoan;
use App\Support\Reports\ProfitLossReport;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\DB;

/** A loan between two companies and its two movements — out of the one's account, into the other's — kept together. */
class CompanyLoanService
{
    public function __construct(private BankLedger $ledger, private Tenant $tenant) {}

    /** @param array{kind: string, loan_date: string, from_account_id: int, to_account_id: int, amount: float, contract_no?: ?string, description?: ?string} $d */
    public function save(CompanyLoan $loan, Company $from, Company $to, array $d): CompanyLoan
    {
        return DB::transaction(function () use ($loan, $from, $to, $d) {
            $this->removeMovements($loan);
            $amount = round((float) $d['amount'], 2);
            $text = ($d['kind'] === 'loan' ? 'Şirkətlərarası borc: ' : 'Şirkətlərarası borcun qaytarılması: ').$from->name.' → '.$to->name
                .(! empty($d['contract_no']) ? ' · müqavilə № '.$d['contract_no'] : '').(! empty($d['description']) ? ' · '.$d['description'] : '');
            $leg = fn (Company $c, int $account, string $direction, string $category) => $this->tenant->runAs($c, fn () => $this->ledger->record(BankAccount::findOrFail($account), [
                'direction' => $direction, 'transaction_date' => $d['loan_date'], 'amount' => $amount, 'purpose' => mb_substr($text, 0, 255), 'reference' => 'company-loan',
                'category_id' => Category::firstOrCreate(['scope' => 'bank', 'name' => mb_substr($category, 0, 100)], ['color' => '#7c3aed', 'pl_line' => ProfitLossReport::NONE])->id]));
            // the names the cash flow lists them under
            $out = $leg($from, $d['from_account_id'], 'out', ($d['kind'] === 'loan' ? 'Verilmiş borc' : 'Alınmış borcun qaytarılması').' ('.$to->name.')');
            $in = $leg($to, $d['to_account_id'], 'in', ($d['kind'] === 'loan' ? 'Alınmış borc' : 'Verilmiş borcun geri alınması').' ('.$from->name.')');
            $loan->fill(['from_company_id' => $from->id, 'to_company_id' => $to->id, 'kind' => $d['kind'], 'loan_date' => $d['loan_date'], 'amount' => $amount, 'currency' => $out->currency,
                'from_account_id' => $d['from_account_id'], 'to_account_id' => $d['to_account_id'], 'from_transaction_id' => $out->id, 'to_transaction_id' => $in->id, 'linked' => false,
                'contract_no' => $d['contract_no'] ?? null, 'description' => $d['description'] ?? null]);
            $loan->created_by ??= auth()->id();
            $loan->save();

            return $loan;
        });
    }

    /** A loan made from movements booked before (linked) leaves them in their place. */
    public function delete(CompanyLoan $loan): void
    {
        DB::transaction(function () use ($loan) {
            $this->removeMovements($loan);
            $loan->delete();
        });
    }

    private function removeMovements(CompanyLoan $loan): void
    {
        if (! $loan->exists || $loan->linked) {
            return;
        }
        foreach ([[$loan->from, $loan->from_transaction_id], [$loan->to, $loan->to_transaction_id]] as [$company, $id]) {
            $this->tenant->runAs($company, fn () => ($tx = BankTransaction::find($id)) ? $this->ledger->delete($tx) : null);
        }
    }
}
