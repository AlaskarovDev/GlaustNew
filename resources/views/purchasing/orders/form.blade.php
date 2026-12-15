<x-layouts.app :title="__('Yeni satınalma sifarişi')">
    <x-page-header :title="__('Yeni satınalma sifarişi')" icon="send" :back="route('purchasing.orders.index')"/>
    <form method="POST" action="{{ route('purchasing.orders.store') }}" class="space-y-6">
        @csrf
        @if($errors->any())<div class="card p-4 border-danger/40 bg-danger-soft/40 text-sm text-danger">{{ $errors->first() }}</div>@endif
        <section class="card p-5 grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <x-field :label="__('Satıcı')" name="counterparty_id" required><select name="counterparty_id" class="input" required><option value="">—</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((string) old('counterparty_id') === (string) $s->id)>{{ $s->name }}</option>@endforeach</select></x-field>
            <x-input name="date" type="date" :label="__('Tarix')" :value="today()" required/>
            <x-input name="expected_date" type="date" :label="__('Gözlənilən tarix')"/>
            <x-field :label="__('Valyuta')" name="currency" required><select name="currency" class="input">@foreach(config('glaust.currencies') as $c)<option value="{{ $c }}" @selected(old('currency', $header['currency']) === $c)>{{ $c }}</option>@endforeach</select></x-field>
            <x-field :label="__('Anbar')" name="warehouse_id"><select name="warehouse_id" class="input"><option value="">—</option>@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected((string) old('warehouse_id') === (string) $w->id)>{{ $w->label() }}</option>@endforeach</select></x-field>
            <x-field label="Sifariş" name="deal_id"><select name="deal_id" class="input"><option value="">—</option>@foreach($deals as $d)<option value="{{ $d->id }}" @selected((string) old('deal_id') === (string) $d->id)>{{ $d->code }}{{ $d->title ? ' · '.\Illuminate\Support\Str::limit($d->title, 40) : '' }}</option>@endforeach</select></x-field>
            <x-input name="note" :label="__('Qeyd')" wrapper="sm:col-span-2 lg:col-span-3"/>
        </section>
        @include('purchasing._lines', ['lines' => [], 'weight' => false])
        <div class="flex justify-end gap-2"><a href="{{ route('purchasing.orders.index') }}" class="btn btn-ghost">{{ __('Ləğv et') }}</a><button class="btn btn-primary"><x-icon name="check" class="size-4"/> {{ __('Sifarişi yaz') }}</button></div>
    </form>
</x-layouts.app>
