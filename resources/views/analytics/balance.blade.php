<x-layouts.app :title="__('Balans')" wide>
    <x-page-header :title="__('Balans')" :icon="$icon" :subtitle="__('Şirkətin BALANS cədvəli kimi: ay sonuna aktivlər və passivlər hesab nömrələri üzrə, AZN')">
        <x-slot:actions>
            <a href="{{ route('analytics.show', ['report' => 'balance', 'month' => $month, 'format' => 'xlsx']) }}" class="btn btn-secondary"><x-icon name="sheet" class="size-4 text-success"/> Excel</a>
        </x-slot:actions>
    </x-page-header>

    @include('analytics._bar')

    @php
        $why = [];
        foreach (['a' => $data['assets'], 'l' => $data['liabilities']] as $side => $ls) {
            foreach ($ls as $code => $l) {
                $why["{$side}{$code}"] = ['h' => $code.' · '.$l['label'], 's' => azdate($data['date']), 'rows' => $l['items'], 'v' => $l['value']];
            }
        }
        $tip = fn (string $key) => 'role="button" tabindex="0" @click="show(\''.$key.'\')" @keydown.enter="show(\''.$key.'\')"';
    @endphp

    <p class="text-[11px] text-muted -mt-3 mb-5">{{ __('Valyuta qalıqları, avanslar və borclar :v1 tarixinin CBAR kursu ilə.', ['v1' => azdate($data['date'])]) }}</p>

    <div class="grid lg:grid-cols-2 gap-6 items-start" x-data="{ open: null, why: @js($why), exp: {}, show(k) { if (this.why[k]) { this.open = k; this.exp = this.why[k].rows.length === 1 ? { 0: true } : {}; } },
        all() { const on = !Object.values(this.exp).some(Boolean); this.exp = {}; if (on) this.why[this.open].rows.forEach((r, i) => { if (r.d && r.d.length) this.exp[i] = true; }); },
        f(v) { return (v < 0 ? '−' : '') + glaustFmt.fmt(Math.abs(v), 2); } }">
        @foreach(['a' => [__('AKTİVLƏR'), $data['assets'], $data['assetsTotal']], 'l' => [__('PASSİVLƏR'), $data['liabilities'], $data['liabilitiesTotal']]] as $side => [$heading, $ls, $total])
            <section class="card overflow-hidden">
                <table class="table-g text-[13px]">
                    <thead><tr>
                        {{-- the sheet's brown header: on the cells, the table style colours them itself --}}
                        <th class="!bg-[#9a4a0c] !text-white !font-semibold w-20">{{ __('Hesab №-si') }}</th>
                        <th class="!bg-[#9a4a0c] !text-white !font-bold !text-[13px] tracking-wide">{{ $heading }}</th>
                        <th class="!bg-[#9a4a0c] !text-white !font-semibold !text-right whitespace-nowrap">{{ azdate($data['date']) }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach($ls as $code => $l)
                            <tr>
                                <td class="font-mono text-xs text-muted">{{ $code }}</td>
                                <td>{{ $l['label'] }}</td>
                                <td @class(['num font-semibold', 'text-faint' => abs($l['value']) < 0.005, 'text-danger' => $l['value'] < -0.005, 'cursor-pointer hover:underline decoration-dotted underline-offset-4' => $l['items']])
                                    @if($l['items']) {!! $tip($side.$code) !!} @endif>{{ abs($l['value']) < 0.005 ? '—' : money($l['value']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td class="!bg-[#9a4a0c]/10"></td><td class="!bg-[#9a4a0c]/10 font-bold">{{ __('Cəmi') }}</td><td class="!bg-[#9a4a0c]/10 num font-bold whitespace-nowrap">{{ money($total) }}</td></tr></tfoot>
                </table>
            </section>
        @endforeach

        <div class="lg:col-span-2 card p-4 flex flex-wrap items-center gap-3 text-sm {{ abs($data['gap']) < 0.01 ? 'border-success/30 bg-success-soft/40' : 'border-saffron/40 bg-saffron-soft/50' }}">
            <x-icon :name="abs($data['gap']) < 0.01 ? 'check-circle' : 'alert'" class="size-5 shrink-0 {{ abs($data['gap']) < 0.01 ? 'text-success' : 'text-saffron' }}"/>
            <div class="flex-1"><span class="font-semibold">{{ __('Fərq (aktivlər − passivlər)') }}: <span class="font-mono">{{ money($data['gap']) }}</span></span>
                <span class="text-muted"> — {{ __('nizamnamə kapitalı və sistemə yazılmayan hərəkətlər (məs. geri qaytarılan komissiya, uçota alınmayan qalıq). Sıfır olanda balans bağlanır.') }}</span></div>
        </div>

        <div x-cloak x-show="open" class="fixed inset-0 z-[75] grid place-items-center p-4" role="dialog" aria-modal="true" @keydown.escape.window="open = null">
            <div class="absolute inset-0 bg-night/50 backdrop-blur-sm" @click="open = null"></div>
            <template x-if="open">
                <div class="relative card w-full max-w-3xl max-h-[88vh] flex flex-col overflow-hidden">
                    <header class="flex items-start justify-between gap-4 px-5 py-4 border-b border-line">
                        <div class="min-w-0"><div class="text-[11px] uppercase tracking-wider text-muted" x-text="why[open].s"></div><h3 class="text-lg font-semibold" x-text="why[open].h"></h3></div>
                        <div class="flex items-center gap-2 shrink-0">
                            <button type="button" class="btn btn-secondary btn-sm" x-show="why[open].rows.some(r => r.d && r.d.length)" @click="all()"><span x-text="Object.values(exp).some(Boolean) ? {{ \Illuminate\Support\Js::from(__('Hamısını bağla')) }} : {{ \Illuminate\Support\Js::from(__('Əməliyyatları aç')) }}"></span></button>
                            <button type="button" class="btn btn-ghost btn-icon" @click="open = null" aria-label="{{ __('Bağla') }}"><x-icon name="x" class="size-5"/></button>
                        </div>
                    </header>
                    <div class="overflow-auto flex-1">
                        <table class="table-g text-[13px]">
                                <template x-for="(r, i) in why[open].rows" :key="i">
                                    <tbody>
                                        <tr :class="r.d && r.d.length ? 'cursor-pointer hover:bg-surface-2' : ''" @click="if (r.d && r.d.length) exp[i] = !exp[i]">
                                            <td>
                                                <span class="inline-flex items-start gap-1.5">
                                                    <span x-show="r.d && r.d.length" class="text-muted transition-transform mt-0.5" :class="exp[i] && 'rotate-90'"><x-icon name="chevron-right" class="size-3.5"/></span>
                                                    <span><span x-text="r.t"></span>
                                                        <template x-if="r.u"><a :href="r.u" @click.stop class="ml-1 text-[11px] text-brand-ink underline decoration-dotted underline-offset-2">{{ __('aç') }}</a></template>
                                                        <span x-show="r.d && r.d.length" class="ml-1 text-[11px] text-faint" x-text="'· ' + r.d.filter(x => x.a).length + ' {{ __('əməliyyat') }}'"></span></span>
                                                </span>
                                            </td>
                                            <td class="font-mono text-[12px] text-muted" x-text="r.c || ''"></td>
                                            <td class="num font-semibold whitespace-nowrap" :class="r.v < 0 ? 'text-danger' : ''" x-text="f(r.v)"></td>
                                        </tr>
                                        <template x-if="exp[i] && r.d && r.d.length">
                                            <tr><td colspan="3" class="!p-0 bg-surface-2/60">
                                                <table class="w-full text-[12px]">
                                                    <template x-for="(x, j) in r.d" :key="j">
                                                        <tr class="border-t border-line/60">
                                                            <td class="pl-10 pr-3 py-1.5 font-mono text-muted whitespace-nowrap w-24" x-text="x.d"></td>
                                                            <td class="px-3 py-1.5"><template x-if="x.u"><a :href="x.u" class="hover:text-brand-ink underline decoration-dotted underline-offset-2" x-text="x.t"></a></template><span x-show="!x.u" :class="!x.a && 'italic text-muted'" x-text="x.t"></span></td>
                                                            <td class="px-4 py-1.5 text-right font-mono whitespace-nowrap" :class="x.a < 0 ? 'text-danger' : ''" x-text="x.a ? f(x.a) + ' ' + r.cur : ''"></td>
                                                        </tr>
                                                    </template>
                                                    <tr class="border-t border-line font-semibold">
                                                        <td></td><td class="px-3 py-1.5 text-right text-muted">{{ __('Cəmi') }}</td>
                                                        <td class="px-4 py-1.5 text-right font-mono whitespace-nowrap" x-text="f(r.d.reduce((s, x) => s + x.a, 0)) + ' ' + r.cur"></td>
                                                    </tr>
                                                </table>
                                            </td></tr>
                                        </template>
                                    </tbody>
                                </template>
                        </table>
                    </div>
                    <footer class="flex justify-end px-5 py-3 border-t border-line bg-surface-2 text-sm font-semibold">{{ __('Cəmi') }}: <span class="font-mono ml-1" x-text="(why[open].v < 0 ? '−' : '') + glaustFmt.fmt(Math.abs(why[open].v), 2) + ' ₼'"></span></footer>
                </div>
            </template>
        </div>
    </div>
</x-layouts.app>
