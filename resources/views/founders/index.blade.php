<x-layouts.app :title="__('Təsisçi qoyuluşu')">
    <x-page-header :title="__('Təsisçi qoyuluşu')" icon="crown" :subtitle="__('Təsisçilərin şirkət hesablarına qoyduğu (mədaxil) və geri götürdüyü (məxaric) vəsait — hər yazı seçilmiş hesabın hərəkətidir')"/>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6 stagger">
        <div class="card p-4" style="--i:0"><div class="text-xs text-muted">{{ __('Mədaxil (dövr)') }}</div><div class="text-xl font-semibold font-mono text-success">{{ money($stats['in']) }}</div><div class="text-[11px] text-muted">{{ azdate($from) }} — {{ azdate($to) }} · {{ __('CBAR ilə AZN') }}</div></div>
        <div class="card p-4" style="--i:1"><div class="text-xs text-muted">{{ __('Məxaric (dövr)') }}</div><div class="text-xl font-semibold font-mono text-danger">{{ money($stats['out']) }}</div></div>
        <div class="card p-4" style="--i:2"><div class="text-xs text-muted">{{ __('Təsisçilərə borc (bu gün)') }}</div>
            @forelse($owed as $name => $byCur)
                <div class="flex justify-between gap-3 text-sm"><span class="truncate">{{ $name }}</span><span class="font-mono font-semibold">{{ $byCur->map(fn ($v, $c) => money($v, $c))->implode(' · ') }}</span></div>
            @empty
                <div class="text-sm text-faint">—</div>
            @endforelse
        </div>
    </div>

    <div class="grid xl:grid-cols-[minmax(0,1fr)_360px] gap-6 items-start">
        <div class="space-y-4 min-w-0">
            <form method="GET" action="{{ route('founders.index') }}" class="card p-4 grid sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                <x-field :label="__('Başlanğıc')" name="from"><input type="date" name="from" value="{{ $from }}" class="input"></x-field>
                <x-field :label="__('Son')" name="to"><input type="date" name="to" value="{{ $to }}" class="input"></x-field>
                <x-field :label="__('Təsisçi')" name="founder">
                    <select name="founder" class="input"><option value="">{{ __('Hamısı') }}</option>@foreach($names as $n)<option value="{{ $n }}" @selected(($filters['founder'] ?? null) === $n)>{{ $n }}</option>@endforeach</select>
                </x-field>
                <x-field :label="__('Hesab')" name="account">
                    <select name="account" class="input"><option value="">{{ __('Hamısı') }}</option>@foreach($accounts as $a)<option value="{{ $a->id }}" @selected((string) ($filters['account'] ?? '') === (string) $a->id)>{{ $a->bank_name }} · {{ $a->name }}</option>@endforeach</select>
                </x-field>
                <div class="flex gap-2">
                    <select name="direction" class="input flex-1 min-w-0" aria-label="{{ __('Növ') }}"><option value="">{{ __('Hamısı') }}</option><option value="in" @selected(($filters['direction'] ?? null) === 'in')>{{ __('Mədaxil') }}</option><option value="out" @selected(($filters['direction'] ?? null) === 'out')>{{ __('Məxaric') }}</option></select>
                    <button class="btn btn-primary btn-icon" aria-label="{{ __('Filtr') }}"><x-icon name="filter" class="size-4"/></button>
                </div>
            </form>

            <section class="card overflow-hidden">
                @if($entries->isEmpty())
                    <x-empty icon="crown" :title="__('Bu dövrdə yazı yoxdur')" :text="__('Sağdakı formadan təsisçinin mədaxilini və ya məxaricini əlavə edin.')"/>
                @else
                    <div class="overflow-x-auto">
                        <table class="table-g table-stack text-[13px]">
                            <thead><tr><th>{{ __('Tarix') }}</th><th>{{ __('Təsisçi') }}</th><th>{{ __('Növ') }}</th><th>{{ __('Hesab') }}</th><th class="!text-right">{{ __('Məbləğ') }}</th><th class="!text-right">AZN</th><th class="w-24"></th></tr></thead>
                            <tbody>
                            @foreach($entries as $e)
                                <tr @class(['bg-brand-soft/40' => $entry->exists && $entry->id === $e->id])>
                                    <td data-label="{{ __('Tarix') }}" class="font-mono text-xs whitespace-nowrap">{{ azdate($e->entry_date) }}</td>
                                    <td data-label="{{ __('Təsisçi') }}"><div class="font-medium text-ink">{{ $e->founder }}</div>@if($e->description)<div class="text-[11px] text-muted line-clamp-2">{{ $e->description }}</div>@endif</td>
                                    <td data-label="{{ __('Növ') }}"><span @class(['badge', 'badge-green' => $e->direction === 'in', 'badge-rose' => $e->direction === 'out'])>{{ $e->direction === 'in' ? __('Mədaxil') : __('Məxaric') }}</span>@if($e->nature !== 'loan')<div class="text-[11px] text-muted mt-0.5">{{ $e->nature === 'capital' ? __('Nizamnamə kapitalı') : __('Dividend') }}</div>@endif</td>
                                    <td data-label="{{ __('Hesab') }}" class="text-xs">{{ $e->account?->bank_name }} · {{ $e->account?->name }}</td>
                                    <td data-label="{{ __('Məbləğ') }}" @class(['num font-semibold whitespace-nowrap', 'text-danger' => $e->direction === 'out'])>{{ $e->direction === 'out' ? '−' : '' }}{{ money($e->amount, $e->currency) }}</td>
                                    <td data-label="AZN" class="num text-muted whitespace-nowrap">{{ money($e->amount_azn) }}</td>
                                    <td class="text-right whitespace-nowrap">
                                        @can('bank.update')<a href="{{ route('founders.edit', $e) }}" class="btn btn-ghost btn-icon btn-sm" aria-label="{{ __('Redaktə et') }}" title="{{ __('Redaktə et') }}"><x-icon name="pencil" class="size-4"/></a>@endcan
                                        @can('bank.delete')<x-delete-form :action="route('founders.destroy', $e)" label="" :message="__('Bu yazı silinsin? Hesabdakı hərəkət də silinəcək.')"/>@endcan
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        @can($entry->exists ? 'bank.update' : 'bank.create')
            <form method="POST" action="{{ $entry->exists ? route('founders.update', $entry) : route('founders.store') }}" class="card p-5 space-y-4 xl:sticky xl:top-24"
                  x-data="{ dir: @js(old('direction', $entry->direction ?? 'in')), accounts: @js($accounts->map(fn ($a) => ['id' => $a->id, 'cur' => $a->currency, 'bal' => $a->currentBalance()])->values()),
                            account: @js((string) old('bank_account_id', $entry->bank_account_id ?? $accounts->first(fn ($a) => $a->isTuran())?->id ?? '')), cur() { return this.accounts.find(a => String(a.id) === this.account)?.cur ?? ''; },
                            bal() { return this.accounts.find(a => String(a.id) === this.account)?.bal; } }">
                @csrf @if($entry->exists) @method('PUT') @endif
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold">{{ $entry->exists ? __('Yazını redaktə et') : __('Yeni yazı') }}</h2>
                    @if($entry->exists)<a href="{{ route('founders.index') }}" class="text-xs text-muted hover:text-ink">{{ __('Ləğv et') }}</a>@endif
                </div>
                <div class="grid grid-cols-2 gap-1 p-1 rounded-lg bg-surface-2 border border-line">
                    <label class="text-center h-9 grid place-items-center rounded-md text-sm font-medium cursor-pointer" :class="dir === 'in' ? 'bg-surface shadow-sm text-success' : 'text-muted'"><input type="radio" name="direction" value="in" x-model="dir" class="sr-only">{{ __('Mədaxil') }}</label>
                    <label class="text-center h-9 grid place-items-center rounded-md text-sm font-medium cursor-pointer" :class="dir === 'out' ? 'bg-surface shadow-sm text-danger' : 'text-muted'"><input type="radio" name="direction" value="out" x-model="dir" class="sr-only">{{ __('Məxaric') }}</label>
                </div>
                <p class="text-[11px] text-muted" x-text="dir === 'in' ? {{ \Illuminate\Support\Js::from(__('Təsisçi hesaba pul qoyur — hesabın qalığı artır.')) }} : {{ \Illuminate\Support\Js::from(__('Hesabdan təsisçiyə pul qaytarılır — hesabın qalığı azalır.')) }}"></p>
                @foreach(\App\Models\FounderEntry::NATURES as $dir => $natures)
                    <x-field :label="__('Təyinatı')" name="nature" x-show="dir === '{{ $dir }}'">
                        <select name="nature" class="input" :disabled="dir !== '{{ $dir }}'" aria-label="{{ __('Təyinatı') }}">@foreach($natures as $k => $l)<option value="{{ $k }}" @selected(old('nature', $entry->nature ?? 'loan') === $k)>{{ __($l) }}</option>@endforeach</select>
                    </x-field>
                @endforeach
                <x-input name="entry_date" type="date" :label="__('Tarix')" :value="$entry->entry_date" required/>
                <x-field :label="__('Təsisçi')" name="founder" required>
                    <input name="founder" list="founder-names" value="{{ old('founder', $entry->founder) }}" class="input @error('founder') is-invalid @enderror" required maxlength="190" autocomplete="off">
                    <datalist id="founder-names">@foreach($names as $n)<option value="{{ $n }}">@endforeach</datalist>
                </x-field>
                <x-field :label="__('Hesab')" name="bank_account_id" required>
                    <select name="bank_account_id" x-model="account" class="input @error('bank_account_id') is-invalid @enderror" required>
                        <option value="">{{ __('— Hesab seçin —') }}</option>
                        @foreach($accounts as $a)<option value="{{ $a->id }}">{{ $a->bank_name }} · {{ $a->name }} ({{ $a->currency }})</option>@endforeach
                    </select>
                    <p class="text-[11px] text-muted" x-show="bal() !== undefined">{{ __('Qalıq:') }} <span class="font-mono" x-text="glaustFmt.fmt(bal() ?? 0, 2) + ' ' + cur()"></span></p>
                </x-field>
                <x-field :label="__('Məbləğ')" name="amount" required>
                    <div class="relative"><input name="amount" value="{{ old('amount', $entry->exists ? num($entry->amount) : '') }}" inputmode="decimal" class="input font-mono text-right !pr-14 @error('amount') is-invalid @enderror" required>
                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-muted font-mono text-xs pointer-events-none" x-text="cur()"></span></div>
                </x-field>
                <x-input name="description" :label="__('Təsvir')" :value="$entry->description" maxlength="255"/>
                <button class="btn btn-primary w-full"><x-icon name="check" class="size-4"/> {{ $entry->exists ? __('Yadda saxla') : __('Əlavə et') }}</button>
            </form>
        @endcan
    </div>
</x-layouts.app>
