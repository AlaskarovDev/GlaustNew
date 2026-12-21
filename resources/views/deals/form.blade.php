@php $editing = $deal->exists; @endphp
<x-layouts.app :title="$editing ? 'Sifariş '.$deal->code : 'Yeni sifariş'">
    <x-page-header :title="$editing ? 'Sifariş '.$deal->code : 'Yeni sifariş'" :back="$editing ? route('deals.show', $deal) : route('projects.show', [$project, 'tab' => 'deals'])"
                   :subtitle="__('Layihə: ').$project->code.' · '.$project->name.__(' — məhsulu satıcıdan alıb alıcıya satırıq')"/>

    @if($errors->any())
        <div class="card border-danger/30 bg-danger-soft/50 p-4 mb-6 text-sm text-danger flex gap-2" role="alert">
            <x-icon name="alert" class="size-5 shrink-0"/> Formda {{ $errors->count() }} {{ __('xəta var — aşağıdakı sahələri yoxlayın.') }}
        </div>
        {{-- the code is taken: where its order is, with a way straight to it (a new tab keeps what was typed here) --}}
        @php $holder = $errors->has('code') && is_string(old('code')) ? \App\Models\Deal::with('project')->where('code', old('code'))->whereKeyNot($deal->id ?? 0)->first() : null; @endphp
        @if($holder)
            <div class="card p-4 mb-6 flex flex-wrap items-center gap-x-6 gap-y-3 text-sm">
                <div class="min-w-0"><div class="text-xs text-muted">{{ __('Sifariş') }}</div><div class="font-semibold"><span class="font-mono">{{ $holder->code }}</span> · {{ $holder->title }}</div></div>
                @if($holder->project)<div class="min-w-0"><div class="text-xs text-muted">{{ __('Layihə') }}</div><div class="font-semibold">{{ $holder->project->code }} · {{ $holder->project->name }}</div></div>@endif
                <div class="ml-auto flex flex-wrap gap-2">
                    @if($holder->project)<a href="{{ route('projects.show', [$holder->project, 'tab' => 'deals']) }}" target="_blank" class="btn btn-secondary btn-sm"><x-icon name="folder" class="size-4"/> {{ __('Layihəyə keç') }}</a>@endif
                    <a href="{{ route('deals.show', $holder) }}" target="_blank" class="btn btn-primary btn-sm"><x-icon name="external" class="size-4"/> {{ __('Sifarişə keç') }}</a>
                </div>
            </div>
        @endif
    @endif

    @if(! $editing && ($from ?? null))
        <div class="card border-brand/30 bg-brand-soft/50 p-4 mb-6 text-sm flex gap-2" role="status">
            <x-icon name="check" class="size-5 shrink-0 text-brand"/> <span>{{ __('Məlumatlar :v1 sifarişindən dolduruldu — yoxlayın, lazım olanı dəyişin.', ['v1' => $from->code]) }}</span>
        </div>
    @elseif(! $editing && ($earlier ?? null)?->isNotEmpty() && ! session()->hasOldInput())
        @include('deals._fill-from')
    @endif

    <form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('deals.update', $deal) : route('deals.store', $project) }}"
          class="grid xl:grid-cols-[minmax(0,1fr)_340px] gap-6 items-start" x-data="{ busy: false }" @submit="busy = true">
        @csrf
        @if($editing) @method('PUT') @endif
        <div class="space-y-6 min-w-0">
            <section class="card p-6">
                <h2 class="text-base font-semibold mb-5">{{ __('Sifariş') }}</h2>
                <div class="grid sm:grid-cols-4 gap-4">
                    <x-input name="code" :label="__('Kod')" :value="$deal->code" required class="font-mono" :hint="$editing ? __('Avtomatik') : __('Satıcı · biz · alıcı baş hərfləri')"/>
                    @unless($editing)
                        <input type="hidden" name="suggested_code" value="{{ old('suggested_code', $deal->code) }}">
                        <input type="hidden" name="suggested_title" value="{{ old('suggested_title', $deal->title) }}">
                    @endunless
                    <x-input name="title" :label="__('Ad')" :value="$deal->title" required wrapper="sm:col-span-3" :placeholder="__('Məs: Boya partiyası — oktyabr')"/>
                    <x-input name="deal_date" type="date" :label="__('Tarix')" :value="$deal->deal_date" required/>
                    <x-select name="currency" :label="__('Alış hansı valyuta ilə olacaq')" :hint="__('Satıcıya ödəniş və onun fakturası bu valyutadadır')" :options="array_combine(config('glaust.currencies'), config('glaust.currencies'))" :value="$deal->currency" required/>
                    <x-select name="sale_currency" :label="__('Satış hansı valyuta ilə olacaq')" :hint="__('Alıcıya proforma, Commercial Invoice və onun ödənişi bu valyutadadır')" :options="array_combine(config('glaust.currencies'), config('glaust.currencies'))" :value="$deal->sale_currency ?? 'RUB'" required/>
                </div>
            </section>

            @include('partials.sides-form', ['holder' => $deal, 'files' => true])
        </div>

        <aside class="space-y-6 xl:sticky xl:top-24">
            <section class="card p-6 space-y-4">
                <x-select name="status" :label="__('Status')" :options="status_options('deal')" :value="$deal->status" required/>
                <x-select name="responsible_id" :label="__('Məsul şəxs')" :options="\App\Http\Controllers\DealController::users()" :value="$deal->responsible_id" placeholder="—"/>
                <x-input name="notes" type="textarea" :label="__('Qeydlər')" :value="$deal->notes" rows="4"/>
            </section>
            <div class="flex gap-2">
                <a href="{{ $editing ? route('deals.show', $deal) : route('projects.show', [$project, 'tab' => 'deals']) }}" class="btn btn-secondary flex-1">{{ __('Ləğv et') }}</a>
                <button class="btn btn-primary flex-1" :disabled="busy"><x-icon name="check" class="size-4"/> {{ $editing ? 'Yadda saxla' : 'Yarat' }}</button>
            </div>
            @unless($editing)
                <p class="text-xs text-muted px-1">{{ __('Növbəti addım: Sifariş yaradıldıqdan sonra satıcının fakturasını (proforma) Excel şablonu ilə import edəcəksiniz.') }}</p>
            @endunless
        </aside>
    </form>
</x-layouts.app>
