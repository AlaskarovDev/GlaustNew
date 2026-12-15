@use(App\Models\WorkflowStage)
<x-layouts.app :title="__('Layihə idarəetməsi · addımlar')" wide>
    <x-page-header :title="__('Layihə idarəetməsinin addımları')" icon="settings" :back="route('workflow.index')"
                   :subtitle="__('Sifarişin keçdiyi addımlar, hər birinin müddəti, icraçısı, sistemin yoxladığı şərt və görüləcək işlər')"/>
    @php
        $rows = old('stages') !== null ? collect(old('stages'))->values()->map(fn ($r, $i) => $r + ['k' => 'o'.$i, 'cards' => 0])
            : $stages->map(fn ($s) => ['k' => 's'.$s->id, 'id' => $s->id, 'name' => $s->name, 'color' => $s->color, 'sla_days' => $s->sla_days, 'wip_limit' => $s->wip_limit,
                'default_assignee_id' => $s->default_assignee_id, 'rule' => $s->rule, 'cards' => $s->cards_count,
                'checklist' => collect((array) $s->checklist)->map(fn ($it) => (($it['required'] ?? false) ? '* ' : '').$it['title'])->implode("\n")])->values();
        $final = old('final', $stages->search(fn ($s) => $s->is_final));
    @endphp
    <form method="POST" action="{{ route('workflow.settings.update') }}" x-data="{
            rows: @js($rows), final: @js((int) ($final === false ? max(0, $rows->count() - 1) : $final)), seq: 0,
            add() { this.rows.splice(Math.max(0, this.rows.length - 1), 0, { k: 'n' + (++this.seq), id: '', name: '', color: 'slate', sla_days: 3, wip_limit: '', default_assignee_id: '', rule: '', checklist: '', cards: 0 }); if (this.final >= this.rows.length - 1) this.final = this.rows.length - 1; },
            remove(i) { if (this.rows[i].cards) return; this.rows.splice(i, 1); if (this.final >= this.rows.length) this.final = this.rows.length - 1; },
            up(i) { if (i < 1) return; [this.rows[i - 1], this.rows[i]] = [this.rows[i], this.rows[i - 1]]; if (this.final === i) this.final = i - 1; else if (this.final === i - 1) this.final = i; },
        }">
        @csrf @method('PUT')
        <input type="hidden" name="final" :value="final">
        @if($errors->any())<div class="card p-4 mb-4 text-sm text-danger">{{ $errors->first() }}</div>@endif
        <div class="space-y-3">
            <template x-for="(r, i) in rows" :key="r.k">
                <div class="card p-4">
                    <input type="hidden" :name="'stages[' + i + '][id]'" :value="r.id">
                    <div class="flex flex-wrap items-center gap-2 mb-3">
                        <span class="font-mono text-xs text-muted w-6" x-text="i + 1"></span>
                        <input :name="'stages[' + i + '][name]'" x-model="r.name" class="input !h-9 flex-1 min-w-48 font-medium" maxlength="80" required aria-label="{{ __('Addımın adı') }}">
                        <select :name="'stages[' + i + '][color]'" x-model="r.color" class="input !h-9 !w-auto" aria-label="{{ __('Rəng') }}">
                            @foreach(WorkflowStage::COLOR_LABELS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach
                        </select>
                        <label class="inline-flex items-center gap-1.5 text-sm"><input type="radio" :checked="final === i" @change="final = i" class="checkbox"> {{ __('Son addım') }}</label>
                        <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="up(i)" :disabled="i === 0" aria-label="{{ __('Yuxarı') }}"><x-icon name="arrow-up" class="size-4"/></button>
                        <button type="button" class="btn btn-ghost btn-icon btn-sm text-danger" @click="remove(i)" :disabled="r.cards > 0"
                                :title="r.cards ? {{ \Illuminate\Support\Js::from(__('Bu addımda kartlar var')) }} : ''" aria-label="{{ __('Sil') }}"><x-icon name="trash" class="size-4"/></button>
                    </div>
                    <div class="grid md:grid-cols-4 gap-3">
                        <div><label class="field-label">{{ __('Müddət (iş günü)') }}</label><input type="number" min="1" max="365" :name="'stages[' + i + '][sla_days]'" x-model="r.sla_days" class="input !h-9" placeholder="—"></div>
                        <div><label class="field-label">{{ __('Eyni anda limit (WIP)') }}</label><input type="number" min="1" max="999" :name="'stages[' + i + '][wip_limit]'" x-model="r.wip_limit" class="input !h-9" placeholder="—"></div>
                        <div><label class="field-label">{{ __('Bu addımı adətən kim edir') }}</label>
                            <select :name="'stages[' + i + '][default_assignee_id]'" x-model="r.default_assignee_id" class="input !h-9">
                                <option value="">{{ __('Kartda olan şəxs qalır') }}</option>
                                @foreach($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
                            </select></div>
                        <div><label class="field-label">{{ __('Sistem bu addımı bitmiş sayır, əgər') }}</label>
                            <select :name="'stages[' + i + '][rule]'" x-model="r.rule" class="input !h-9">
                                <option value="">{{ __('— yalnız əl ilə keçirilir —') }}</option>
                                @foreach($rules as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach
                            </select></div>
                        <div class="md:col-span-4"><label class="field-label">{{ __('Görüləcək işlər (hər sətirdə biri; «*» ilə başlayan — məcburi)') }}</label>
                            <textarea :name="'stages[' + i + '][checklist]'" x-model="r.checklist" rows="3" class="input font-mono text-xs"></textarea></div>
                    </div>
                    <p class="mt-2 text-[11px] text-muted" x-show="r.cards" x-text="r.cards + ' ' + {{ \Illuminate\Support\Js::from(__('kart bu addımdadır')) }}"></p>
                </div>
            </template>
        </div>
        <div class="flex flex-wrap items-center gap-2 mt-4">
            <button type="button" class="btn btn-secondary" @click="add()"><x-icon name="plus" class="size-4"/> {{ __('Addım əlavə et') }}</button>
            <span class="text-xs text-muted">{{ __('Müddət iş günləri ilə sayılır (şənbə, bazar sayılmır); keçəndə addım gecikmiş olur və icraçıya bildiriş gedir. Sistemin işləri (⚡) adlarını saxladıqca öz şərtini saxlayır.') }}</span>
            <button class="btn btn-primary ml-auto"><x-icon name="check" class="size-4"/> {{ __('Yadda saxla') }}</button>
        </div>
    </form>
</x-layouts.app>
