{{-- Buyer and seller sides with their contracts. Fields are named alike on projects and deals.
     $holder: Project|Deal (relations counterparty, saleContract, supplier, purchaseContract); $files: show the PDF upload. --}}
            <div class="grid xl:grid-cols-2 gap-6">
                @foreach([
                    ['party' => 'counterparty_id', 'contract' => 'sale_contract_id', 'kind' => 'sale', 'role' => 'customer', 'icon' => 'arrow-up-right', 'tone' => 'bg-brand-soft text-brand', 'bar' => 'before:bg-brand',
                     'title' => __('Alıcı tərəf'), 'sub' => __('Ona satırıq (satış müqaviləsi)'), 'partyLabel' => __('Alıcı'), 'contractLabel' => __('Alqı-satqı müqaviləsi'),
                     'partyValue' => $holder->counterparty, 'contractValue' => $holder->saleContract],
                    ['party' => 'supplier_id', 'contract' => 'purchase_contract_id', 'kind' => 'purchase', 'role' => 'supplier', 'icon' => 'arrow-down-left', 'tone' => 'bg-saffron-soft text-saffron', 'bar' => 'before:bg-saffron',
                     'title' => __('Satıcı tərəf'), 'sub' => __('Ondan alırıq (alış müqaviləsi)'), 'partyLabel' => __('Satıcı'), 'contractLabel' => __('Alqı-satqı müqaviləsi'),
                     'partyValue' => $holder->supplier, 'contractValue' => $holder->purchaseContract],
                ] as $side)
                    @php
                        $c = $side['contractValue'];
                        $linked = $c && (session()->hasOldInput() ? filled(old($side['contract'])) : true);
                    @endphp
                    <section id="{{ $side['kind'] }}" class="scroll-mt-24 card p-6 relative before:absolute before:inset-x-0 before:top-0 before:h-1 before:rounded-t-[inherit] {{ $side['bar'] }}">
                        <div class="flex items-center gap-3 mb-5">
                            <span class="grid place-items-center size-10 rounded-xl {{ $side['tone'] }}"><x-icon :name="$side['icon']" class="size-5"/></span>
                            <div><h2 class="text-base font-semibold">{{ $side['title'] }}</h2><p class="text-xs text-muted">{{ $side['sub'] }}</p></div>
                        </div>
                        <div class="space-y-4">
                            <x-combobox :name="$side['party']" :label="$side['partyLabel']" :url="route('ajax.lookup', ['counterparties', 'role' => $side['role']])"
                                        :value="$side['partyValue']?->id" :display="$side['partyValue']?->name" :placeholder="__('CRM-dən seçin')"/>
                            <div x-data="{ linked: {{ $linked ? 'true' : 'false' }}, name: '', drop: [] }"
                                 @combobox-change.window="if ($event.detail.name === @js($side['party']) && String($event.detail.item?.id ?? '') !== @js((string) $c?->counterparty_id)) linked = false">
                                <div class="field-label">{{ $side['contractLabel'] }}</div>
                                @if($c)
                                    <input type="hidden" name="{{ $side['contract'] }}" value="{{ $linked ? $c->id : '' }}" :value="linked ? '{{ $c->id }}' : ''">
                                    <div x-show="linked" @unless($linked) x-cloak @endunless class="rounded-xl border border-line bg-surface-2/60 p-3 space-y-1.5">
                                        <div class="flex items-center gap-2">
                                            <x-icon name="signature" class="size-4 text-muted shrink-0"/>
                                            <a href="{{ route('contracts.show', $c) }}" target="_blank" class="min-w-0 flex-1 truncate text-sm font-medium hover:text-brand-ink">{{ $c->number.($c->subject ? ' · '.$c->subject : '') }}</a>
                                            <button type="button" @click="linked = false" class="grid place-items-center size-7 rounded-md text-faint hover:text-danger hover:bg-surface-2" title="{{ __('Müqaviləni ayır') }}" aria-label="{{ __('Müqaviləni ayır') }}"><x-icon name="x" class="size-4"/></button>
                                        </div>
                                        @if($files && $holder->exists)
                                            @foreach($c->attachments as $f)
                                                <div class="flex items-center gap-2 text-sm">
                                                    <x-icon name="file-pdf" class="size-4 text-danger shrink-0"/>
                                                    <a href="{{ route('attachments.download', $f) }}" class="min-w-0 flex-1 truncate hover:text-brand-ink" :class="drop.includes({{ $f->id }}) && 'line-through text-faint'">{{ $f->original_name }}</a>
                                                    @can('contracts.update')
                                                        <input type="hidden" name="remove_files[]" value="{{ $f->id }}" disabled :disabled="!drop.includes({{ $f->id }})">
                                                        <button type="button" class="btn btn-ghost btn-sm" :class="drop.includes({{ $f->id }}) || 'text-danger'"
                                                                @click="drop = drop.includes({{ $f->id }}) ? drop.filter(i => i !== {{ $f->id }}) : [...drop, {{ $f->id }}]"
                                                                x-text="drop.includes({{ $f->id }}) ? @js(__('Geri qaytar')) : @js(__('Faylı sil'))">{{ __('Faylı sil') }}</button>
                                                    @endcan
                                                </div>
                                            @endforeach
                                            <p x-show="drop.length" x-cloak class="text-xs text-danger">{{ __('Seçilmiş fayl «Yadda saxla» basanda müqavilədən silinəcək.') }}</p>
                                        @endif
                                    </div>
                                @endif
                                @if($files && $holder->exists)
                                    @foreach($holder->attachments->where('side', $side['kind']) as $f)
                                        <div class="mt-2 flex items-center gap-2 text-sm">
                                            <x-icon name="file-pdf" class="size-4 text-danger shrink-0"/>
                                            <a href="{{ route('attachments.download', $f) }}" class="min-w-0 flex-1 truncate hover:text-brand-ink" :class="drop.includes({{ $f->id }}) && 'line-through text-faint'">{{ $f->original_name }}</a>
                                            <input type="hidden" name="remove_files[]" value="{{ $f->id }}" disabled :disabled="!drop.includes({{ $f->id }})">
                                            <button type="button" class="btn btn-ghost btn-sm" :class="drop.includes({{ $f->id }}) || 'text-danger'"
                                                    @click="drop = drop.includes({{ $f->id }}) ? drop.filter(i => i !== {{ $f->id }}) : [...drop, {{ $f->id }}]"
                                                    x-text="drop.includes({{ $f->id }}) ? @js(__('Geri qaytar')) : @js(__('Faylı sil'))">{{ __('Faylı sil') }}</button>
                                        </div>
                                    @endforeach
                                @endif
                                @if($files)
                                    <div class="mt-2 flex items-center gap-2">
                                        <label class="flex-1 min-w-0 flex items-center gap-2 h-11 px-3 rounded-[10px] border border-dashed border-line-strong cursor-pointer hover:border-brand">
                                            <x-icon name="upload" class="size-4 text-muted shrink-0"/>
                                            <span class="text-sm truncate" :class="!name && 'text-muted'" x-text="name || @js(__('Müqavilə faylı əlavə et'))">{{ __('Müqavilə faylı əlavə et') }}</span>
                                            <input type="file" name="{{ $side['kind'] }}_contract_file" x-ref="file" accept=".pdf,.docx,.png,.jpg,.jpeg,.webp" class="sr-only" @change="name = $event.target.files[0]?.name || ''">
                                        </label>
                                        <button type="button" x-show="name" x-cloak @click="$refs.file.value = ''; name = ''" class="btn btn-secondary btn-icon text-danger" title="{{ __('Faylı sil') }}" aria-label="{{ __('Faylı sil') }}"><x-icon name="trash" class="size-4"/></button>
                                    </div>
                                    @error($side['kind'].'_contract_file')<p class="field-error">{{ $message }}</p>@enderror
                                    <p class="field-hint" x-text="linked ? @js(__('İstəyə bağlı. Fayl bu müqaviləyə əlavə olunur; AI onu oxuyub CRM-in boş sahələrini doldurur.')) : @js(__('İstəyə bağlı. AI faylı oxuyub müqaviləni yaradır (və ya bu nömrəli müqaviləyə bağlayır), CRM-in boş sahələrini və sənədləri doldurur.'))"></p>
                                @else
                                    <p x-show="!linked" @if($linked) x-cloak @endif class="field-hint">{{ __('Müqavilə faylı sifarişdə əlavə olunur.') }}</p>
                                @endif
                                @error($side['contract'])<p class="field-error">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </section>
                @endforeach
            </div>
