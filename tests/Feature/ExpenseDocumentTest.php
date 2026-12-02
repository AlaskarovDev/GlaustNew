<?php

namespace Tests\Feature;

use App\Models\Expense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Xərc sənədi: numbered by its type, its type standing for the category (the MZ line). */
class ExpenseDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_numbers_and_lines_follow_the_document_type(): void
    {
        $this->fakeCbar();
        $admin = $this->makeCompany();
        $this->actingAs($admin);
        $day = today()->subDays(2)->toDateString();
        $y = substr($day, 0, 4);
        $doc = fn (array $over) => $over + ['expense_date' => $day, 'description' => 'Xidmət', 'amount' => '100', 'currency' => 'AZN', 'status' => 'unpaid'];

        $this->get(route('expenses.create'))->assertOk()->assertSee('XF-'.$y.'-0001')->assertDontSee('— Kateqoriyasız —');
        $this->post(route('expenses.store'), $doc(['doc_type' => 'service_invoice']))->assertSessionHasNoErrors();
        $this->post(route('expenses.store'), $doc(['doc_type' => 'service_invoice', 'doc_number' => 'XF-'.$y.'-0001']))->assertSessionHasNoErrors();   // the number shown was taken: the next
        $this->post(route('expenses.store'), $doc(['doc_type' => 'transport', 'doc_number' => 'CMR 77']))->assertSessionHasNoErrors();
        $this->post(route('expenses.store'), $doc(['doc_type' => 'bank', 'pl_line' => '232']))->assertSessionHasNoErrors();

        $this->inTenant($admin, function () use ($y) {
            $e = Expense::orderBy('id')->get();
            $this->assertSame(['XF-'.$y.'-0001', 'XF-'.$y.'-0002', 'CMR 77', 'BS-'.$y.'-0001'], $e->pluck('doc_number')->all());
            $this->assertSame(['232', '232', '232.1', '232'], $e->pluck('pl_line')->all(), 'by the type unless chosen');
            $this->assertNull($e->first()->category_id);
        });
        $this->get(route('expenses.index'))->assertOk()->assertSee('Alınan xidmət fakturası');
        $this->get(route('expenses.index', ['doc_type' => 'transport']))->assertOk()->assertSee('CMR 77')->assertDontSee('XF-'.$y.'-0002');
    }
}
