<x-layouts.app :title="__('Yeni alış qəbulu')">
    @php $h = fn ($k, $d = null) => old($k, $header[$k] ?? $d); @endphp
    <x-page-header :title="__('Yeni alış qəbulu')" icon="inbox" :back="$order ? route('purchasing.orders.show', $order) : route('purchasing.receipts.index')"
        :subtitle="$order ? __('Sifariş').' '.$order->doc_no.' — '.__('qalan miqdarlar') : __('Mal anbara daxil olur; qiymət sənəd gününün CBAR kursu ilə AZN-ə çevrilir. Daşınma, gömrük və s. sonra «Maliyyət dağıtımı» ilə əlavə olunur.')"/>
    <form method="POST" action="{{ route('purchasing.receipts.store') }}" class="space-y-6">
        @csrf
        @if($order)<input type="hidden" name="purchase_order_id" value="{{ $order->id }}">@endif
        @if($errors->any())<div class="card p-4 border-danger/40 bg-danger-soft/40 text-sm text-danger">{{ $errors->first() }}</div>@endif
        <section class="card p-5 grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <x-field :label="__('Satıcı')" name="counterparty_id" required><select name="counterparty_id" class="input" required><option value="">—</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((string) $h('counterparty_id') === (string) $s->id)>{{ $s->name }}</option>@endforeach</select></x-field>
            <x-input name="date" type="date" :label="__('Qəbul tarixi')" :value="today()" required max="{{ today()->toDateString() }}"/>
            <x-field :label="__('Anbar')" name="warehouse_id" required><select name="warehouse_id" class="input" required>@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected((string) $h('warehouse_id') === (string) $w->id)>{{ $w->label() }}</option>@endforeach</select></x-field>
            <x-field :label="__('Valyuta')" name="currency" required><select name="currency" class="input">@foreach(config('glaust.currencies') as $c)<option value="{{ $c }}" @selected($h('currency', 'EUR') === $c)>{{ $c }}</option>@endforeach</select></x-field>
            <x-input name="supplier_invoice_no" :label="__('Satıcının faktura №')" maxlength="64"/>
            <x-input name="supplier_invoice_date" type="date" :label="__('Faktura tarixi')"/>
            <x-field label="Sifariş" name="deal_id"><select name="deal_id" class="input"><option value="">—</option>@foreach($deals as $d)<option value="{{ $d->id }}" @selected((string) $h('deal_id') === (string) $d->id)>{{ $d->code }}{{ $d->title ? ' · '.\Illuminate\Support\Str::limit($d->title, 40) : '' }}</option>@endforeach</select></x-field>
            <x-input name="note" :label="__('Qeyd')"/>
        </section>
        @include('purchasing._lines', ['weight' => true])
        <p class="text-[11px] text-muted -mt-3">{{ __('Çəki yalnız xərcləri «çəkiyə görə» bölmək üçün lazımdır.') }}</p>
        <div class="flex justify-end gap-2"><a href="{{ route('purchasing.receipts.index') }}" class="btn btn-ghost">{{ __('Ləğv et') }}</a><button class="btn btn-primary"><x-icon name="check" class="size-4"/> {{ __('Qəbul et və anbara yaz') }}</button></div>
    </form>
</x-layouts.app>
