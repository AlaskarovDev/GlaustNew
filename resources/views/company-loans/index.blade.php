<x-layouts.app :title="__('Şirkətlərarası borc əməliyyatları')">
    <x-page-header :title="__('Şirkətlərarası borc əməliyyatları')" icon="building" :subtitle="__('Bir şirkətin hesabından digər şirkətin hesabına borc və borcun qaytarılması — hər yazı hər iki şirkətin hesabında, Cash Flow-unda və «Öhdəliklərim» səhifəsində görünür')"/>

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4 mb-6">
        @forelse($pairs as $p)
            <div class="card p-4">
                <div class="text-sm"><b>{{ $p['debtor']?->name }}</b> <span class="text-muted">{{ __('borcludur') }} →</span> <b>{{ $p['creditor']?->name }}</b></div>
                <div class="text-xl font-semibold font-mono text-danger mt-1">{{ money($p['amount'], $p['currency']) }}</div>
                <div class="text-[11px] text-muted">{{ __('bu gün üçün qalıq') }}</div>
            </div>
        @empty
            <div class="card p-4 text-sm text-muted sm:col-span-2 xl:col-span-3">{{ __('Şirkətlər arasında açıq borc yoxdur.') }}</div>
        @endforelse
    </div>

    <div class="grid xl:grid-cols-[minmax(0,1fr)_380px] gap-6 items-start">
        <section class="card overflow-hidden min-w-0">
            @if($loans->isEmpty())
                <x-empty icon="building" :title="__('Hələ yazı yoxdur')" :text="__('Formadan bir şirkətdən digərinə verilən borcu əlavə edin.')"/>
            @else
                <div class="overflow-x-auto">
                    <table class="table-g table-stack text-[13px]">
                        <thead><tr><th>{{ __('Tarix') }}</th><th>{{ __('Göndərən şirkət') }} → {{ __('Alan şirkət') }}</th><th>{{ __('Növ') }}</th><th class="!text-right">{{ __('Məbləğ') }}</th><th class="w-24"></th></tr></thead>
                        <tbody>
                        @foreach($loans as $l)
                            <tr @class(['bg-brand-soft/40' => $loan->exists && $loan->id === $l->id])>
                                <td data-label="{{ __('Tarix') }}" class="font-mono text-xs whitespace-nowrap">{{ azdate($l->loan_date) }}</td>
                                <td data-label="{{ __('Şirkətlər') }}"><div class="font-medium text-ink">{{ $l->from?->name }} → {{ $l->to?->name }}</div>
                                    @if($l->contract_no || $l->description)<div class="text-[11px] text-muted line-clamp-2">{{ $l->contract_no ? __('Müqavilə').' № '.$l->contract_no : '' }}{{ $l->contract_no && $l->description ? ' · ' : '' }}{{ $l->description }}</div>@endif</td>
                                <td data-label="{{ __('Növ') }}"><span @class(['badge', 'badge-amber' => $l->kind === 'loan', 'badge-green' => $l->kind === 'repayment'])>{{ $l->kind === 'loan' ? __('Borc') : __('Qaytarılma') }}</span></td>
                                <td data-label="{{ __('Məbləğ') }}" class="num font-semibold whitespace-nowrap">{{ money($l->amount, $l->currency) }}</td>
                                <td class="text-right whitespace-nowrap">
                                    @if(! $l->linked && ! array_diff([$l->from_company_id, $l->to_company_id], $mayUpdate))<a href="{{ route('company-loans.edit', $l->id) }}" class="btn btn-ghost btn-icon btn-sm" aria-label="{{ __('Redaktə et') }}" title="{{ __('Redaktə et') }}"><x-icon name="pencil" class="size-4"/></a>@endif
                                    @if(! array_diff([$l->from_company_id, $l->to_company_id], $mayDelete))<x-delete-form class="inline-block" :action="route('company-loans.destroy', $l->id)" label="" :message="$l->linked ? __('Borc yazısı silinsin? Bank hərəkətləri yerində qalacaq.') : __('Borc yazısı silinsin? Hər iki şirkətin hesabındakı hərəkət də silinəcək.')"/>@endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @can($loan->exists ? 'bank.update' : 'bank.create')
            @if($writable->count() < 2)
                <div class="card p-5 text-sm text-muted">{{ __('Borc yazmaq üçün ən azı iki şirkətdə bank əməliyyatı hüququnuz olmalıdır.') }}</div>
            @else
            <form method="POST" action="{{ $loan->exists ? route('company-loans.update', $loan->id) : route('company-loans.store') }}" class="card p-5 space-y-4 xl:sticky xl:top-24"
                  x-data="{ kind: @js(old('kind', $loan->kind)), from: @js((string) old('from_company_id', $loan->from_company_id)), to: @js((string) old('to_company_id', $loan->to_company_id ?? '')),
                            fa: @js((string) old('from_account_id', $loan->from_account_id ?? '')), ta: @js((string) old('to_account_id', $loan->to_account_id ?? '')), accounts: @js($accounts),
                            acc(id) { return this.accounts.find(a => String(a.id) === this[id]); },
                            list(company, cur) { return this.accounts.filter(a => String(a.company) === company && (!cur || a.cur === cur)); },
                            fits() { const a = this.acc('fa'), b = this.acc('ta'); if (a && String(a.company) !== this.from) this.fa = ''; if (b && (String(b.company) !== this.to || (a && a.cur !== b.cur))) this.ta = ''; this.offer(); },
                            // TuranBank is offered first; another account is chosen by hand
                            offer() { if (!this.fa && this.from) this.fa = String(this.list(this.from, null).find(a => a.turan)?.id ?? ''); if (!this.ta && this.to) this.ta = String(this.list(this.to, this.acc('fa')?.cur).find(a => a.turan)?.id ?? ''); },
                            swap() { [this.from, this.to, this.fa, this.ta] = [this.to, this.from, this.ta, this.fa]; } }">
                @csrf @if($loan->exists) @method('PUT') @endif
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold">{{ $loan->exists ? __('Yazını redaktə et') : __('Yeni borc əməliyyatı') }}</h2>
                    @if($loan->exists)<a href="{{ route('company-loans.index') }}" class="text-xs text-muted hover:text-ink">{{ __('Ləğv et') }}</a>@endif
                </div>
                <div class="grid grid-cols-2 gap-1 p-1 rounded-lg bg-surface-2 border border-line">
                    @foreach(\App\Models\CompanyLoan::KINDS as $k => $label)
                        <label class="text-center h-9 grid place-items-center rounded-md text-sm font-medium cursor-pointer" :class="kind === '{{ $k }}' ? 'bg-surface shadow-sm text-ink' : 'text-muted'"><input type="radio" name="kind" value="{{ $k }}" x-model="kind" class="sr-only">{{ __($label) }}</label>
                    @endforeach
                </div>
                @foreach(['from' => [__('Göndərən şirkət'), 'fa'], 'to' => [__('Alan şirkət'), 'ta']] as $side => [$label, $m])
                    @if($side === 'to')<button type="button" class="btn btn-ghost btn-sm mx-auto !flex" @click="swap()"><x-icon name="transfer" class="size-4"/> {{ __('Yerini dəyiş') }}</button>@endif
                    <div class="rounded-xl border border-line p-3 space-y-3">
                        <x-field :label="$label" :name="$side.'_company_id'" required>
                            <select name="{{ $side }}_company_id" x-model="{{ $side }}" @change="fits()" class="input @error($side.'_company_id') is-invalid @enderror" required>
                                <option value="">{{ __('— Şirkət seçin —') }}</option>
                                @foreach($writable as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                            </select>
                        </x-field>
                        <x-field :label="__('Hesab')" :name="$side.'_account_id'" required>
                            <select name="{{ $side }}_account_id" @change="{{ $m }} = $event.target.value; fits()" class="input @error($side.'_account_id') is-invalid @enderror" required>
                                <option value="">{{ __('— Hesab seçin —') }}</option>
                                <template x-for="a in list({{ $side }}, {{ $side === 'to' ? "acc('fa')?.cur" : 'null' }})" :key="a.id"><option :value="a.id" x-text="a.name" :selected="String(a.id) === {{ $m }}"></option></template>
                            </select>
                            <p class="text-[11px] text-muted" x-show="acc('{{ $m }}')">{{ __('Qalıq:') }} <span class="font-mono" x-text="glaustFmt.fmt(acc('{{ $m }}')?.bal ?? 0, 2) + ' ' + (acc('{{ $m }}')?.cur ?? '')"></span></p>
                        </x-field>
                    </div>
                @endforeach
                <x-input name="loan_date" type="date" :label="__('Tarix')" :value="$loan->loan_date" required/>
                <x-field :label="__('Məbləğ')" name="amount" required>
                    <div class="relative"><input name="amount" value="{{ old('amount', $loan->exists ? num($loan->amount) : '') }}" inputmode="decimal" class="input font-mono text-right !pr-14 @error('amount') is-invalid @enderror" required>
                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-muted font-mono text-xs pointer-events-none" x-text="acc('fa')?.cur ?? ''"></span></div>
                </x-field>
                <x-input name="contract_no" :label="__('Borc müqaviləsi №')" :value="$loan->contract_no" maxlength="64"/>
                <x-input name="description" :label="__('Təsvir')" :value="$loan->description" maxlength="255"/>
                <button class="btn btn-primary w-full"><x-icon name="check" class="size-4"/> {{ $loan->exists ? __('Yadda saxla') : __('Əlavə et') }}</button>
            </form>
            @endif
        @endcan
    </div>
</x-layouts.app>
