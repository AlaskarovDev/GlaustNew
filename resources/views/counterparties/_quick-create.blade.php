{{-- Modal on every page: add a counterparty to the CRM without leaving the form. Opened from any counterparty picker
     ($dispatch('quick-counterparty', {target, role, name})); the new one is picked in that same picker. --}}
@php
    $qcTypes = ['customer' => __('Müştəri'), 'supplier' => __('Təchizatçı'), 'both' => __('Hər ikisi'), 'logistics' => __('Logistika')];
    $qcBlank = ['type' => 'customer', 'entity_type' => 'legal', 'name' => '', 'voen' => '', 'country' => 'Azərbaycan', 'city' => '', 'phone' => '', 'email' => ''];
@endphp
<div x-data="{
        open: false, busy: false, errors: {}, target: 'counterparty_id',
        form: {},
        show(d) {
            d = d || {};
            this.target = d.target || 'counterparty_id';
            this.errors = {};
            this.form = Object.assign({}, @js($qcBlank), {
                type: ({ customer: 'customer', supplier: 'supplier', logistics: 'logistics' })[d.role] || 'customer',
                name: (d.name || '').trim(),
            });
            this.open = true;
            this.$nextTick(() => this.$refs.name.focus());
        },
        async submit() {
            this.busy = true; this.errors = {};
            try {
                const d = await glaustApi(@js(route('ajax.counterparties.store')), { method: 'POST', body: this.form });
                if (!d.ok) { this.errors = d.errors || {}; if (d.message) toast('error', d.message); return; }
                window.dispatchEvent(new CustomEvent('combobox:set:' + this.target, { detail: d.item }));
                toast('success', d.item.label + ' ' + @js(__('CRM-ə əlavə edildi və seçildi')));
                this.open = false;
            } catch (e) { toast('error', e.message); } finally { this.busy = false; }
        }
     }"
     @quick-counterparty.window="show($event.detail)"
     x-cloak x-show="open" class="fixed inset-0 z-[90] grid place-items-center p-4" role="dialog" aria-modal="true" aria-labelledby="qc-title" @keydown.escape.window="open = false">
    <div x-show="open" x-transition.opacity class="absolute inset-0 bg-night/50 backdrop-blur-sm" @click="open = false"></div>
    <form x-show="open" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
          @submit.prevent="submit()" class="relative w-full max-w-lg max-h-[calc(100vh-2rem)] overflow-y-auto card !shadow-[var(--shadow-pop)] p-6" x-trap.noscroll="open">
        <div class="flex items-start justify-between gap-3 mb-5">
            <div class="flex items-center gap-3">
                <span class="grid place-items-center size-10 rounded-xl bg-brand-soft text-brand"><x-icon name="user-plus" class="size-5"/></span>
                <div>
                    <h2 id="qc-title" class="text-lg font-semibold leading-tight">{{ __('CRM-ə sürətli əlavə') }}</h2>
                    <p class="text-xs text-muted">{{ __('Səhifədən çıxmadan: yadda saxlayanda dərhal seçiləcək.') }}</p>
                </div>
            </div>
            <button type="button" class="btn btn-ghost btn-icon" @click="open = false" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-5"/></button>
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <fieldset class="sm:col-span-2">
                <legend class="field-label">{{ __('Növ') }}</legend>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                    @foreach($qcTypes as $k => $label)
                        <label class="flex items-center justify-center h-10 rounded-lg border text-sm font-medium cursor-pointer transition-colors"
                               :class="form.type === @js($k) ? 'border-brand bg-brand-soft text-brand-ink' : 'border-line text-ink-2 hover:border-line-strong'">
                            <input type="radio" class="sr-only" x-model="form.type" value="{{ $k }}">{{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div class="sm:col-span-2">
                <label class="field-label" for="qc-name">{{ __('Ad') }} <span class="text-danger">*</span></label>
                <input id="qc-name" x-ref="name" class="input" x-model="form.name" required maxlength="190" :class="errors.name && 'is-invalid'" placeholder="{{ __('Şirkətin və ya şəxsin adı') }}">
                <p class="field-error" x-show="errors.name" x-text="errors.name?.[0]"></p>
            </div>
            <div>
                <label class="field-label" for="qc-entity">{{ __('Şəxs') }}</label>
                <select id="qc-entity" class="input" x-model="form.entity_type"><option value="legal">{{ __('Hüquqi şəxs') }}</option><option value="individual">{{ __('Fiziki şəxs') }}</option></select>
            </div>
            <div>
                <label class="field-label" for="qc-voen">{{ __('VÖEN') }}</label>
                <input id="qc-voen" class="input font-mono" x-model="form.voen" maxlength="32" :class="errors.voen && 'is-invalid'">
                <p class="field-error" x-show="errors.voen" x-text="errors.voen?.[0]"></p>
            </div>
            <div>
                <label class="field-label" for="qc-country">{{ __('Ölkə') }}</label>
                <input id="qc-country" class="input" x-model="form.country" maxlength="64" list="qc-countries" :class="errors.country && 'is-invalid'">
                <datalist id="qc-countries">@foreach(['Azərbaycan', 'Rusiya', 'Türkiyə', 'Gürcüstan', 'Qazaxıstan', 'Almaniya', 'İtaliya', 'Çin', 'BƏƏ', 'Özbəkistan'] as $c)<option value="{{ $c }}">@endforeach</datalist>
                <p class="field-error" x-show="errors.country" x-text="errors.country?.[0]"></p>
            </div>
            <div>
                <label class="field-label" for="qc-city">{{ __('Şəhər') }}</label>
                <input id="qc-city" class="input" x-model="form.city" maxlength="64">
            </div>
            <div>
                <label class="field-label" for="qc-phone">{{ __('Telefon') }}</label>
                <input id="qc-phone" class="input" x-model="form.phone" maxlength="40">
            </div>
            <div>
                <label class="field-label" for="qc-email">{{ __('Email') }}</label>
                <input id="qc-email" type="email" class="input" x-model="form.email" :class="errors.email && 'is-invalid'">
                <p class="field-error" x-show="errors.email" x-text="errors.email?.[0]"></p>
            </div>
        </div>
        <p class="mt-4 text-xs text-muted">{{ __('Digər rekvizitləri (IBAN, ünvan, əlaqə şəxsləri) sonra CRM-də əlavə edə bilərsiniz.') }}</p>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn btn-secondary" @click="open = false">{{ __('Ləğv et') }}</button>
            <button class="btn btn-primary" :disabled="busy"><x-icon name="check" class="size-4"/> {{ __('Əlavə et və seç') }}</button>
        </div>
    </form>
</div>
