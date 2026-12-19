{{-- Payment terms editor: the text and the parts. $plan (rows), $terms (text), $lang (the language they are in), $total (an Alpine expression), $currency (an Alpine expression).
     A percent follows the total; typing an amount makes the part a fixed one. --}}
@php
    $languages = \App\Support\Invoices\TermsTranslator::LANGUAGES;
    $mainLanguages = \App\Support\Invoices\TermsTranslator::MAIN;
    $lang = isset($languages[$lang ?? '']) ? $lang : 'az';
@endphp
<div x-data="{
        plan: @js(array_values($plan)),
        terms: @js((string) $terms),
        lang: @js($lang),
        others: @js(! in_array($lang, $mainLanguages, true)),
        translating: '', langError: '', seen: {},
        texts() { return [this.terms, ...this.plan.map(p => p.note ?? '')]; },
        {{-- a language already seen comes back as it was, unless the text has been edited since --}}
        async setLang(to) {
            if (to === this.lang || this.translating) return;
            const now = this.texts(), key = JSON.stringify(now);
            if (key !== JSON.stringify(this.seen[this.lang] ?? null)) this.seen = { [this.lang]: now };
            this.langError = '';
            if (! this.seen[to]) {
                this.translating = to;
                try { this.seen[to] = now.join('') === '' ? now : (await glaustApi('{{ route('ajax.terms.translate', [], false) }}', { method: 'POST', body: { lang: to, texts: now } })).texts; }
                catch (e) { this.langError = e.message; }
                this.translating = '';
                if (! this.seen[to] || JSON.stringify(this.texts()) !== key) { delete this.seen[to]; return; }
            }
            this.terms = this.seen[to][0];
            this.plan.forEach((p, i) => p.note = this.seen[to][i + 1]);
            this.lang = to;
        },
        pnum(v) { const s = String(v ?? '').replace(/[^0-9.,]/g, ''); if (s === '') return null; const n = parseFloat(s.includes(',') && s.includes('.') ? (s.lastIndexOf('.') > s.lastIndexOf(',') ? s.replaceAll(',', '') : s.replaceAll('.', '').replace(',', '.')) : s.replace(',', '.')); return isNaN(n) ? null : n; },
        part(p, total) { const q = this.pnum(p.percent); return q !== null ? Math.round(total * q) / 100 : (this.pnum(p.amount) ?? 0); },
        planned(total) { return Math.round(this.plan.reduce((s, p) => s + this.part(p, total), 0) * 100) / 100; },
        addPart() { const used = this.plan.reduce((s, p) => s + (this.pnum(p.percent) ?? 0), 0); const fixed = this.plan.some(p => this.pnum(p.percent) === null);
            this.plan.push({ percent: ! fixed && used < 100 ? String(Math.round((100 - used) * 10000) / 10000) : '', amount: '', note: '', due_date: '' }); },
     }">
    <input type="hidden" name="plan_present" value="1">
    <input type="hidden" name="payment_terms_lang" :value="lang">
    <div class="mb-3 flex flex-wrap items-center gap-2" role="radiogroup" aria-label="{{ __('Şərtlərin dili') }}">
        <span class="text-xs text-muted">{{ __('Şərtlərin dili') }}</span>
        @foreach($languages as $code => [$label])
            @if($loop->index === count($mainLanguages))
                <button type="button" class="btn btn-secondary btn-sm" @click="others = !others" :aria-expanded="others">{{ __('Digər') }} <x-icon name="chevron-down" class="size-3.5"/></button>
            @endif
            <button type="button" role="radio" :aria-checked="lang === '{{ $code }}'" class="btn btn-sm" :class="lang === '{{ $code }}' ? 'btn-primary' : 'btn-secondary'" :disabled="translating !== ''"
                    @click="setLang('{{ $code }}')" @unless(in_array($code, $mainLanguages, true)) x-show="others" x-cloak @endunless>{{ $label }}<span x-show="translating === '{{ $code }}'" x-cloak>…</span></button>
        @endforeach
        <span class="text-xs text-muted" x-show="translating" x-cloak>{{ __('AI tərcümə edir…') }}</span>
        <span class="text-xs text-danger" x-show="langError" x-text="langError" x-cloak role="alert"></span>
    </div>
    <label class="field-label" for="pp-terms">{{ __('Şərtlərin mətni') }}</label>
    <input id="pp-terms" name="payment_terms" x-model="terms" dir="auto" maxlength="255" class="input" placeholder="{{ __('Məs: 30% istehsaldan əvvəl, 70% yükləmədən əvvəl') }}">
    @error('payment_terms')<p class="field-error">{{ $message }}</p>@enderror

    <div class="mt-4 space-y-3">
        <template x-for="(p, i) in plan" :key="i">
            <div class="grid grid-cols-2 lg:grid-cols-[6rem_10rem_1fr_11rem_auto] gap-3 items-end rounded-xl border border-line p-3">
                <label class="text-xs text-muted">{{ __('Faiz') }} %
                    <input :name="`plan[${i}][percent]`" x-model="p.percent" inputmode="decimal" autocomplete="off" class="input !h-9 mt-1 font-mono text-right text-ink"></label>
                <label class="text-xs text-muted">{{ __('Məbləğ') }} <span x-text="{{ $currency }}"></span>
                    <input :name="`plan[${i}][amount]`" :value="pnum(p.percent) !== null ? part(p, {{ $total }}).toFixed(2) : p.amount" @input="p.percent = ''; p.amount = $event.target.value"
                           inputmode="decimal" autocomplete="off" class="input !h-9 mt-1 font-mono text-right text-ink"></label>
                <label class="text-xs text-muted col-span-2 lg:col-span-1">{{ __('Nə vaxt ödənilməlidir') }}
                    <input :name="`plan[${i}][note]`" x-model="p.note" dir="auto" maxlength="190" class="input !h-9 mt-1 text-ink" placeholder="{{ __('Məs: yükləmədən əvvəl') }}"></label>
                <label class="text-xs text-muted">{{ __('Ödəniş tarixi') }}
                    <input type="date" :name="`plan[${i}][due_date]`" x-model="p.due_date" class="input !h-9 mt-1 text-ink"></label>
                <button type="button" class="btn btn-ghost btn-sm text-danger" @click="plan.splice(i, 1)" aria-label="{{ __('Hissəni sil') }}" title="{{ __('Hissəni sil') }}"><x-icon name="trash" class="size-4"/></button>
            </div>
        </template>
    </div>
    @error('plan')<p class="field-error mt-2">{{ $message }}</p>@enderror
    <div class="mt-3 flex flex-wrap items-center gap-3">
        <button type="button" class="btn btn-secondary btn-sm" @click="addPart()"><x-icon name="plus" class="size-4"/> {{ __('Hissə əlavə et') }}</button>
        <span class="text-xs" x-show="plan.length" x-cloak :class="planned({{ $total }}) > {{ $total }} + 0.05 ? 'text-danger font-medium' : 'text-muted'">{{ __('Hissələrin cəmi:') }}
            <span class="font-mono" x-text="glaustFmt.fmt(planned({{ $total }}), 2) + ' / ' + glaustFmt.fmt({{ $total }}, 2)"></span></span>
        <span class="text-xs text-saffron" x-show="plan.some(p => ! p.due_date)" x-cloak>{{ __('Tarixi olmayan hissə üçün xatırlatma gəlmir — tarix bəlli olanda yazın.') }}</span>
    </div>
</div>
