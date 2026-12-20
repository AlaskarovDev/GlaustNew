{{-- The seller's payment terms: what is paid, what is left and when. Payments are recorded on the Trade («Pul köçürmələri»). --}}
@php
    $parts = \App\Support\Invoices\PaymentPlan::forDeal($invoice->deal)[$invoice->id] ?? [];
    $canEdit = auth()->user()->can('projects.update') && $invoice->status !== 'cancelled';
    $planFailed = $errors->has('plan') || $errors->has('payment_terms');
    $planRows = old('plan_present') ? (array) old('plan', []) : $invoice->instalments->map(fn ($r) => [
        'percent' => $r->percent === null ? '' : (string) (float) $r->percent, 'amount' => $r->amount === null ? '' : (string) $r->amount,
        'note' => (string) $r->note, 'due_date' => $r->due_date?->toDateString() ?? ''])->all();
@endphp
@if($parts || $invoice->payment_terms || $canEdit)
<section class="card mb-6" x-data="{ edit: {{ $planFailed ? 'true' : 'false' }} }" data-testid="payment-plan">
    <header class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
        <div class="min-w-0">
            <h2 class="text-sm font-semibold">{{ __('Satıcıya ödəniş şərtləri') }}</h2>
            <p class="text-xs text-muted" dir="auto">{{ $invoice->payment_terms ?: __('Hissələr və tarixlər: ödəniş vaxtı yaxınlaşanda xatırlatma gəlir.') }}</p>
        </div>
        @if($canEdit)<button type="button" class="btn btn-secondary btn-sm" @click="edit = !edit" :aria-expanded="edit"><span x-text="edit ? {{ \Illuminate\Support\Js::from(__('Bağla')) }} : {{ \Illuminate\Support\Js::from($parts ? __('Dəyiş') : __('Əlavə et')) }}"></span></button>@endif
    </header>
    @if($parts)
        <ul class="border-t border-line divide-y divide-line" x-show="!edit">
            @foreach($parts as $p)
                @php $r = $p['row']; $late = $p['left'] > 0 && $r->due_date?->lt(today()); @endphp
                <li class="px-5 py-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                    <span class="font-mono font-semibold">{{ money($p['amount'], $invoice->currency) }}</span>
                    @if($r->percent !== null)<span class="text-muted font-mono">{{ rtrim(rtrim(num($r->percent, 4), '0'), ',') }}%</span>@endif
                    <span class="flex-1 min-w-40" dir="auto">{{ $r->note }}</span>
                    <span @class(['font-mono text-xs', 'text-danger' => $late, 'text-muted' => ! $late])>{{ $r->due_date ? azdate($r->due_date) : __('tarix yoxdur') }}</span>
                    @if($p['left'] <= 0)<span class="badge badge-green">{{ __('Ödənilib') }}</span>
                    @elseif($late)<span class="badge badge-rose">{{ __('Gecikir') }} · {{ money($p['left'], $invoice->currency) }}</span>
                    @elseif($p['left'] < $p['amount'])<span class="badge badge-amber">{{ __('Qalıq') }} {{ money($p['left'], $invoice->currency) }}</span>
                    @else<span class="badge badge-slate">{{ __('Gözləyir') }}</span>@endif
                </li>
            @endforeach
        </ul>
    @endif
    @if($canEdit)
        <form method="POST" action="{{ route('invoices.payment-plan', $invoice) }}" x-show="edit" @unless($planFailed) x-cloak @endunless class="px-5 pb-5 pt-4 border-t border-line">
            @csrf @method('PUT')
            @include('invoices._plan_rows', ['plan' => $planRows, 'terms' => old('payment_terms', $invoice->payment_terms), 'total' => (string) $invoice->adjustedTotal(), 'currency' => "'".$invoice->currency."'", 'lang' => old('payment_terms_lang', $invoice->payment_terms_lang ?? 'az')])
            <button class="btn btn-primary mt-4"><x-icon name="check" class="size-4"/> {{ __('Yadda saxla') }}</button>
        </form>
    @endif
</section>
@endif
