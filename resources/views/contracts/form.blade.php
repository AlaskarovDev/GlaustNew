@php
    $editing = $contract->exists;
    $title = $editing ? __('Müqavilə ').$contract->number : ($contract->parent_id ? __('Əlavə razılaşma') : __('Yeni müqavilə'));
    $users = \App\Models\User::forTenant()->where('is_active', true)->orderBy('name')->pluck('name', 'id');
    $paymentRows = old('payments', $payments);
    $import ??= null;   // read from a file by AI (contracts.import.review)
    $partyNew = $import && (old('import_token') ? (bool) old('party_new') : ! $import['match']);
    $aiUpload = ! $editing && ! $import && ! $contract->parent_id;
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :back="$editing ? route('contracts.show', $contract) : route('contracts.index')"
                   :subtitle="__('Müqavilə yalnız CRM-də qeydiyyatda olan müştəri və ya təchizatçı ilə bağlanır')"/>

    @if($errors->any())
        <div class="card border-danger/30 bg-danger-soft/50 p-4 mb-6 text-sm text-danger flex gap-2" role="alert">
            <x-icon name="alert" class="size-5 shrink-0"/> Formda {{ $errors->count() }} {{ __('xəta var — aşağıdakı sahələri yoxlayın.') }}
        </div>
    @endif

    @if($aiUpload)
        <form method="POST" action="{{ route('contracts.import') }}" enctype="multipart/form-data" class="card p-5 mb-6 border-brand/30 bg-brand-soft/40"
              x-data="{ name: '', busy: false }" @submit="busy = true">
            @csrf
            @if($contract->project_id)<input type="hidden" name="project_id" value="{{ $contract->project_id }}">@endif
            <div class="flex flex-wrap items-center gap-4">
                <span class="grid place-items-center size-10 rounded-xl bg-surface text-brand"><x-icon name="sparkles" class="size-5"/></span>
                <div class="min-w-0 flex-1 basis-64">
                    <h2 class="text-sm font-semibold">{{ __('Müqaviləni fayldan oxu (AI)') }}</h2>
                    <p class="text-xs text-muted">{{ __('PDF, Word (.docx) və ya skan yükləyin: AI formanı özü dolduracaq, qarşı tərəf CRM-də yoxdursa, əlavə ediləcək. Yadda saxlamazdan əvvəl yoxlayırsınız.') }}</p>
                </div>
                <label class="flex items-center gap-2 h-10 px-3 rounded-[10px] border border-dashed border-line-strong bg-surface cursor-pointer hover:border-brand min-w-0 flex-1 basis-56">
                    <x-icon name="file-pdf" class="size-5 text-danger shrink-0"/>
                    <span class="text-sm truncate" :class="!name && 'text-faint'" x-text="name || {{ \Illuminate\Support\Js::from(__('Müqavilə faylını seçin')) }}"></span>
                    <input type="file" name="file" accept=".pdf,.docx,.png,.jpg,.jpeg,.webp" class="sr-only" required @change="name = $event.target.files[0]?.name || ''">
                </label>
                <button class="btn btn-primary" :disabled="busy || !name"><x-icon name="upload" class="size-4"/> <span x-text="busy ? {{ \Illuminate\Support\Js::from(__('Yüklənir…')) }} : {{ \Illuminate\Support\Js::from(__('Yüklə və oxu')) }}"></span></button>
            </div>
            @error('file')<p class="field-error">{{ $message }}</p>@enderror
        </form>
    @endif

    @if($import)
        <div class="card p-5 mb-6 border-brand/30 bg-brand-soft/40 text-sm space-y-2">
            <div class="flex items-center gap-2 font-semibold"><x-icon name="sparkles" class="size-5 text-brand"/> {{ __('AI faylı oxudu — yoxlayın və «Yarat» basın') }} <span class="font-normal text-muted truncate">{{ $import['name'] }}</span></div>
            <ul class="space-y-1 text-ink-2">
                @if($import['existing'])<li class="text-danger">• {{ __('Bu nömrə ilə müqavilə artıq var.') }} <a class="underline" href="{{ route('contracts.show', $import['existing']) }}">{{ $import['existing']->number }}</a></li>@endif
                @if(! $import['our_side'])<li class="text-danger">• {{ __('Müqavilədə «:c» tapılmadı (tərəf: «:p»). Düzgün şirkəti seçdiyinizi yoxlayın.', ['c' => $company->name, 'p' => $import['our_party'] ?: '—']) }}</li>@endif
                @if($import['no_date'])<li>• {{ __('Müqavilənin tarixi tapılmadı — özünüz yazın.') }}</li>@endif
                @if($import['no_currency'])<li>• {{ __('Valyuta tapılmadı — özünüz seçin.') }}</li>@endif
                @if($import['no_amount'])<li>• {{ __('Müqavilədə ümumi məbləğ göstərilməyib (hər çatdırılma ayrı faktura ilə) — məbləğ 0 qoyulub.') }}</li>@endif
                @if($import['signed'] === 'one')<li>• {{ __('Müqaviləni yalnız bir tərəf imzalayıb — status «Layihə» qoyulub.') }}</li>
                @elseif($import['signed'] === 'none')<li>• {{ __('Müqavilədə imza yoxdur — status «Layihə» qoyulub.') }}</li>@endif
                @if($import['check'])<li class="whitespace-pre-line">• {{ $import['check'] }}</li>@endif
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $editing ? route('contracts.update', $contract) : route('contracts.store') }}"
          x-data="{ kind: @js(old('kind', $contract->kind)), cpType: @js($contract->counterparty?->type), partyNew: @js((bool) $partyNew), busy: false }"
          @combobox-change.window="if ($event.detail.name === 'counterparty_id') { cpType = $event.detail.item?.type; if (cpType === 'customer') kind = 'sale'; if (cpType === 'supplier') kind = 'purchase'; if (cpType === 'logistics') kind = 'service'; }"
          @submit="busy = true" class="grid xl:grid-cols-[minmax(0,1fr)_360px] gap-6 items-start">
        @csrf
        @if($editing) @method('PUT') @endif
        @if($contract->parent_id)<input type="hidden" name="parent_id" value="{{ $contract->parent_id }}">@endif

        @if($import)<input type="hidden" name="import_token" value="{{ $import['token'] }}">@endif

        <div class="space-y-6 min-w-0">
            <section class="card p-6">
                <h2 class="text-base font-semibold mb-5">{{ __('Tərəflər') }}</h2>
                @if($import)
                    <fieldset x-show="partyNew" :disabled="!partyNew" @if(! $partyNew) x-cloak @endif class="mb-5 rounded-xl border border-line bg-surface-2 p-4">
                        <input type="hidden" name="party_new" value="1">
                        <div class="flex flex-wrap items-center gap-2 mb-3">
                            <x-icon name="user-plus" class="size-5 text-brand"/>
                            <span class="text-sm font-semibold">{{ __('Yeni kontragent — müqavilə ilə birlikdə CRM-ə əlavə olunacaq') }}</span>
                            <button type="button" class="btn btn-secondary btn-sm ml-auto" @click="partyNew = false">{{ __('CRM-dən seç') }}</button>
                        </div>
                        <div class="grid sm:grid-cols-2 gap-4">
                            @foreach(['name' => __('Ad'), 'director_name' => __('Direktor'), 'voen' => __('VÖEN / vergi nömrəsi'), 'country' => __('Ölkə'), 'city' => __('Şəhər'), 'address' => __('Ünvan'), 'phone' => __('Telefon'), 'email' => 'Email', 'website' => __('Vebsayt'), 'bank_name' => __('Bank'), 'iban' => 'IBAN', 'swift' => 'SWIFT'] as $f => $label)
                                <x-input name="party[{{ $f }}]" :label="$label" :value="$import['party'][$f]" :required="in_array($f, ['name', 'country'], true)"/>
                            @endforeach
                            <x-input name="party[notes]" type="textarea" :label="__('Digər rekvizitlər')" :value="$import['party']['notes']" rows="3" wrapper="sm:col-span-2"/>
                        </div>
                    </fieldset>
                    <div x-show="!partyNew" @if($partyNew) x-cloak @endif class="mb-4 rounded-xl border border-line bg-surface-2 p-4 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            @if($import['match'])<x-icon name="check-circle" class="size-5 text-success"/> {{ __('CRM-də tapıldı:') }} <b>{{ $import['match']->name }}</b> <span class="text-muted">({{ __('müqavilədə:') }} {{ $import['party']['name'] }})</span>@endif
                            <button type="button" class="btn btn-secondary btn-sm ml-auto" @click="partyNew = true">{{ __('Yeni kontragent kimi əlavə et') }}</button>
                        </div>
                        @if($import['missing'] && auth()->user()->can('crm.update'))
                            <label class="mt-3 flex items-start gap-2 cursor-pointer">
                                <input type="hidden" name="party_fill" value="0">
                                <input type="checkbox" name="party_fill" value="1" class="checkbox mt-0.5" @checked(old('party_fill', '1') === '1')>
                                <span>{{ __('CRM-də boş olan sahələri müqavilədən doldur:') }} <span class="text-muted">{{ collect($import['missing'])->map(fn ($v) => \Illuminate\Support\Str::limit($v, 60))->implode(' · ') }}</span></span>
                            </label>
                        @endif
                    </div>
                @endif
                <div class="grid sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2" @if($import) x-show="!partyNew" @if($partyNew) x-cloak @endif @endif>
                    <x-combobox name="counterparty_id" :label="__('Kontragent')" :url="route('ajax.lookup', 'counterparties')" required
                                :value="$contract->counterparty_id" :display="$contract->counterparty?->name" :placeholder="__('Müştəri və ya təchizatçı seçin')"
                                wrapper="sm:col-span-2" :hint="__('Siyahıda yoxdursa, «CRM-ə sürətli əlavə et» ilə formdan çıxmadan əlavə edin.')"/>
                    </div>

                    <fieldset class="sm:col-span-2">
                        <legend class="field-label">{{ __('Müqavilənin növü') }} <span class="text-danger">*</span></legend>
                        <div class="grid sm:grid-cols-3 gap-2">
                            @foreach(['sale' => [__('Satış'), __('Müştəri ilə — biz satırıq'), 'arrow-up-right'], 'purchase' => [__('Alış'), __('Təchizatçı ilə — biz məhsul alırıq'), 'arrow-down-left'], 'service' => [__('Xidmət alışı'), __('Yalnız logistika şirkəti ilə — daşıma xidməti'), 'truck']] as $val => [$label, $hint, $icon])
                                <label class="flex items-start gap-3 p-3.5 rounded-xl border cursor-pointer transition-all"
                                       :class="kind === '{{ $val }}' ? 'border-brand bg-brand-soft/60 ring-1 ring-brand/30' : 'border-line hover:border-line-strong'">
                                    <input type="radio" name="kind" value="{{ $val }}" x-model="kind" class="sr-only">
                                    <x-icon :name="$icon" class="size-5 mt-0.5 shrink-0 text-muted"/>
                                    <span><span class="block text-sm font-medium">{{ $label }}</span><span class="block text-xs text-muted">{{ $hint }}</span></span>
                                </label>
                            @endforeach
                        </div>
                        <p x-show="!partyNew && ((kind === 'sale' && ['supplier', 'logistics'].includes(cpType)) || (kind === 'purchase' && ['customer', 'logistics'].includes(cpType)) || (kind === 'service' && cpType && cpType !== 'logistics') || (kind !== 'service' && cpType === 'logistics'))" x-cloak class="field-error">
                            <x-icon name="alert" class="size-3.5"/> {{ __('Seçilmiş kontragentin növü bu müqavilə növünə uyğun deyil.') }}
                        </p>
                        @error('kind')<p class="field-error"><x-icon name="alert" class="size-3.5"/> {{ $message }}</p>@enderror
                    </fieldset>
                </div>
            </section>

            <section class="card p-6" x-data="rateLookup({ currency: @js(old('currency', $contract->currency)), date: @js(old('contract_date', $contract->contract_date?->format('Y-m-d'))), amount: @js((string) old('amount', $contract->amount)) })">
                <h2 class="text-base font-semibold mb-5">{{ __('Müqavilənin şərtləri') }}</h2>
                <div class="grid sm:grid-cols-6 gap-4">
                    <x-input name="number" :label="__('Nömrə')" :value="$contract->number" required wrapper="sm:col-span-2" class="font-mono" :hint="__('Avtomatik verilir, dəyişə bilərsiniz.')"/>
                    <x-input name="contract_date" type="date" :label="__('Müqavilə tarixi')" :value="$contract->contract_date" required wrapper="sm:col-span-2" x-model="date"/>
                    <x-select name="status" :label="__('Status')" :options="status_options('contract')" :value="$contract->status" required wrapper="sm:col-span-2"/>
                    <x-input name="subject" :label="__('Mövzu')" :value="$contract->subject" wrapper="sm:col-span-6" :placeholder="__('Məs: Avadanlığın sifarişi və quraşdırılması')"/>
                    <x-input name="amount" :label="__('Məbləğ')" :value="$contract->amount" required wrapper="sm:col-span-3" inputmode="decimal" class="font-mono text-right" x-model="amount"/>
                    <x-select name="currency" :label="__('Valyuta')" :options="array_combine(config('glaust.currencies'), config('glaust.currencies'))" :value="$contract->currency" required wrapper="sm:col-span-3" x-model="currency"/>
                </div>
                <div class="mt-4 rounded-xl border border-line bg-surface-2 px-4 py-3 text-sm flex flex-wrap items-center gap-x-6 gap-y-1">
                    <span class="text-muted">{{ __('CBAR məzənnəsi (') }}<span x-text="date ? date.split('-').reverse().join('.') : '—'"></span>):</span>
                    <span class="font-mono" x-show="!loading && !error" x-text="rate(cbar)"></span>
                    <span x-show="loading" class="text-muted">{{ __('yüklənir…') }}</span>
                    <span class="text-muted ml-auto">{{ __('AZN ekvivalenti:') }}</span>
                    <span class="font-mono font-semibold text-ink" x-text="cbar ? money(cbarAzn) + ' ₼' : '—'"></span>
                    <p x-show="error" x-cloak class="w-full text-saffron text-xs flex items-center gap-1"><x-icon name="alert" class="size-3.5"/> <span x-text="error"></span></p>
                </div>
            </section>

            <section class="card p-6">
                <h2 class="text-base font-semibold mb-5">{{ __('Müddət') }}</h2>
                <div class="grid sm:grid-cols-3 gap-4 items-end">
                    <x-input name="start_date" type="date" :label="__('Başlama tarixi')" :value="$contract->start_date"/>
                    <x-input name="end_date" type="date" :label="__('Bitmə tarixi')" :value="$contract->end_date" :hint="__('Bitmədən 30, 7 və 1 gün əvvəl xatırlatma gələcək.')"/>
                    <label class="flex items-center gap-2.5 h-10 text-sm cursor-pointer">
                        <input type="hidden" name="auto_renew" value="0">
                        <input type="checkbox" name="auto_renew" value="1" class="checkbox" @checked(old('auto_renew', $contract->auto_renew))> {{ __('Avtomatik uzadılır') }}
                    </label>
                </div>
                <x-input name="payment_terms" :label="__('Ödəniş şərtləri')" :value="$contract->payment_terms" wrapper="mt-4" :placeholder="__('Məs: 30% avans, qalan təhvildən sonra 15 gün ərzində')"/>
            </section>

            {{-- Service purchase: the logistics company's terms --}}
            @php $st = old('service_terms', $contract->service_terms ?? []); @endphp
            <section class="card p-6" x-show="kind === 'service'" x-cloak>
                <div class="flex items-center gap-3 mb-5">
                    <span class="grid place-items-center size-10 rounded-xl bg-saffron-soft text-saffron"><x-icon name="truck" class="size-5"/></span>
                    <div><h2 class="text-base font-semibold">{{ __('Logistika xidmətinin şərtləri') }}</h2><p class="text-xs text-muted">{{ __('Marşrut, nəqliyyat, tarif, çatdırılma və ödəniş müddəti') }}</p></div>
                </div>
                <fieldset :disabled="kind !== 'service'" class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <x-field :label="__('Haradan')" name="service_terms.route_from" class="lg:col-span-2"><input name="service_terms[route_from]" value="{{ $st['route_from'] ?? '' }}" class="input" placeholder="{{ __('Məs: Hamburq, Almaniya') }}"></x-field>
                    <x-field :label="__('Haraya')" name="service_terms.route_to" class="lg:col-span-2"><input name="service_terms[route_to]" value="{{ $st['route_to'] ?? '' }}" class="input" placeholder="{{ __('Məs: Podolsk, Rusiya') }}"></x-field>
                    <x-field :label="__('Nəqliyyat növü')" name="service_terms.transport_mode">
                        <select name="service_terms[transport_mode]" class="input"><option value="">—</option>@foreach(config('glaust.transport_modes') as $k => $l)<option value="{{ $k }}" @selected(($st['transport_mode'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
                    </x-field>
                    <x-field :label="__('Tarif')" name="service_terms.tariff"><input name="service_terms[tariff]" value="{{ isset($st['tariff']) && $st['tariff'] !== null ? $st['tariff'] : '' }}" inputmode="decimal" class="input font-mono text-right" placeholder="0,00"></x-field>
                    <x-field :label="__('Tarifin valyutası')" name="service_terms.tariff_currency">
                        <select name="service_terms[tariff_currency]" class="input">@foreach(config('glaust.currencies') as $c)<option value="{{ $c }}" @selected(($st['tariff_currency'] ?? 'EUR') === $c)>{{ $c }}</option>@endforeach</select>
                    </x-field>
                    <x-field :label="__('Tarif vahidi (1 … üçün)')" name="service_terms.tariff_unit">
                        <select name="service_terms[tariff_unit]" class="input">@foreach(config('glaust.tariff_units') as $k => $l)<option value="{{ $k }}" @selected(($st['tariff_unit'] ?? 'truck') === $k)>{{ $l }}</option>@endforeach</select>
                    </x-field>
                    <x-field :label="__('Çatdırılma müddəti, gün')" name="service_terms.transit_days"><input type="number" min="0" max="365" name="service_terms[transit_days]" value="{{ $st['transit_days'] ?? '' }}" class="input font-mono"></x-field>
                    <x-field :label="__('Maks. yük, kq')" name="service_terms.max_weight"><input name="service_terms[max_weight]" value="{{ $st['max_weight'] ?? '' }}" inputmode="decimal" class="input font-mono text-right" placeholder="22000"></x-field>
                    <x-field :label="__('Ödəniş müddəti, gün')" name="service_terms.payment_days"><input type="number" min="0" max="365" name="service_terms[payment_days]" value="{{ $st['payment_days'] ?? '' }}" class="input font-mono"></x-field>
                    <x-field :label="__('Ödəniş əsası')" name="service_terms.payment_basis">
                        <select name="service_terms[payment_basis]" class="input">@foreach(config('glaust.payment_bases') as $k => $l)<option value="{{ $k }}" @selected(($st['payment_basis'] ?? 'act') === $k)>{{ $l }}</option>@endforeach</select>
                    </x-field>
                    <label class="flex items-center gap-2 text-sm sm:col-span-2 lg:col-span-2"><input type="hidden" name="service_terms[insurance]" value="0"><input type="checkbox" name="service_terms[insurance]" value="1" @checked(! empty($st['insurance'])) class="size-4 accent-[var(--color-brand)]"> {{ __('Yükün sığortası tarifə daxildir') }}</label>
                    <label class="flex items-center gap-2 text-sm sm:col-span-2 lg:col-span-2"><input type="hidden" name="service_terms[customs]" value="0"><input type="checkbox" name="service_terms[customs]" value="1" @checked(! empty($st['customs'])) class="size-4 accent-[var(--color-brand)]"> {{ __('Gömrük rəsmiləşdirilməsi tarifə daxildir') }}</label>
                </fieldset>
            </section>

            <section class="card p-6" x-data="repeater(@js(array_values($paymentRows)), { due_date: '', amount: '', note: '', paid: false })">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h2 class="text-base font-semibold">{{ __('Ödəniş qrafiki') }}</h2>
                        <p class="text-xs text-muted">{{ __('Hər mərhələdən əvvəl məsul şəxsə xatırlatma göndərilir.') }}</p>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" @click="add()"><x-icon name="plus" class="size-4"/> {{ __('Mərhələ') }}</button>
                </div>
                <template x-if="!rows.length"><p class="text-sm text-muted">{{ __('Mərhələli ödəniş yoxdur.') }}</p></template>
                <div class="space-y-2">
                    <template x-for="(row, i) in rows" :key="row._k ?? i">
                        <div class="grid grid-cols-[1fr_1fr] sm:grid-cols-[150px_150px_1fr_auto_auto] gap-2 items-center p-2.5 rounded-xl bg-surface-2 border border-line rise">
                            <input type="date" class="input font-mono" :name="`payments[${i}][due_date]`" x-model="row.due_date" aria-label="{{ __('Tarix') }}" required>
                            <input class="input font-mono text-right" :name="`payments[${i}][amount]`" x-model="row.amount" placeholder="{{ __('Məbləğ') }}" inputmode="decimal" aria-label="{{ __('Məbləğ') }}" required>
                            <input class="input col-span-2 sm:col-span-1" :name="`payments[${i}][note]`" x-model="row.note" placeholder="{{ __('Qeyd (məs: avans)') }}" aria-label="{{ __('Qeyd') }}">
                            <label class="flex items-center gap-1.5 text-xs text-muted px-1"><input type="checkbox" class="checkbox" :name="`payments[${i}][paid]`" value="1" x-model="row.paid"> {{ __('Ödənilib') }}</label>
                            <button type="button" class="btn btn-ghost btn-icon text-danger justify-self-end" @click="remove(i)" aria-label="{{ __('Sil') }}"><x-icon name="trash" class="size-4"/></button>
                        </div>
                    </template>
                </div>
                @error('payments')<p class="field-error">{{ $message }}</p>@enderror
                @error('payments.*')<p class="field-error">{{ $message }}</p>@enderror
            </section>
        </div>

        <aside class="space-y-6 xl:sticky xl:top-24">
            <section class="card p-6 space-y-4">
                <x-select name="responsible_id" :label="__('Məsul şəxs')" :options="$users" :value="$contract->responsible_id" :placeholder="__('— seçilməyib —')"/>
                <x-combobox name="project_id" :label="__('Layihə')" :url="route('ajax.lookup', 'projects')" :value="$contract->project_id" :display="$contract->project?->name" :placeholder="__('Layihəyə bağla (istəyə bağlı)')"/>
                <x-input name="notes" type="textarea" :label="__('Qeydlər')" :value="$contract->notes" rows="4"/>
            </section>
            <div class="flex gap-2">
                <a href="{{ $editing ? route('contracts.show', $contract) : route('contracts.index') }}" class="btn btn-secondary flex-1">{{ __('Ləğv et') }}</a>
                <button class="btn btn-primary flex-1" :disabled="busy"><x-icon name="check" class="size-4"/> {{ $editing ? 'Yadda saxla' : 'Yarat' }}</button>
            </div>
        </aside>
    </form>

    @can('crm.create')
    @endcan
</x-layouts.app>
