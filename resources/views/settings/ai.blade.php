<x-layouts.app :title="__('AI ayarları')">
    <x-page-header :title="__('Tənzimləmələr')" icon="settings"/>
    @include('settings._nav')
    <div class="grid lg:grid-cols-[minmax(0,1fr)_360px] gap-6 items-start max-w-5xl">
        <form method="POST" action="{{ route('settings.ai.update') }}" class="card p-6 space-y-5" autocomplete="off">
            @csrf @method('PUT')
            <div>
                <h2 class="text-base font-semibold flex items-center gap-2"><x-icon name="sparkles" class="size-4 text-brand"/> Claude API</h2>
                <p class="text-sm text-muted mt-1">{{ __('Packing List-də «AI ilə düzəlt»: istehsalçının fayllarını (PDF, şəkil, Excel) bizim formaya Claude çevirir. Bunun üçün Anthropic hesabınızın API açarı lazımdır.') }}</p>
            </div>
            <x-input name="anthropic_key" type="password" :label="__('API açarı')" autocomplete="new-password" placeholder="sk-ant-…"
                     :hint="$badKey ? __('Saxlanılmış açar oxunmur (server açarı dəyişib) — açarı yenidən daxil edin.') : ($hasKey ? __('Açar saxlanılıb (şifrələnmiş, bir daha göstərilmir). Dəyişmək istəmirsinizsə boş saxlayın.') : ($groupKey ? __('Şirkətin öz açarı yoxdur — qrupdakı «:v1» şirkətinin açarı istifadə olunur.', ['v1' => $groupKey]) : ($serverKey ? __('Şirkətin öz açarı yoxdur — serverin ümumi açarı istifadə olunur.') : __('Açar hələ daxil edilməyib.'))))"/>
            <div class="flex items-center gap-2 justify-end">
                @if($hasKey)
                    <button name="remove" value="1" class="btn btn-ghost text-danger" @cannot('settings.update') disabled @endcannot>{{ __('Açarı sil') }}</button>
                @endif
                <button class="btn btn-primary" @cannot('settings.update') disabled @endcannot>{{ __('Yadda saxla') }}</button>
            </div>
        </form>
        <aside class="card p-6 space-y-3 text-sm">
            <h2 class="text-base font-semibold">{{ __('Necə əldə etmək olar') }}</h2>
            <ol class="list-decimal pl-5 space-y-1.5 text-ink-2">
                <li>{{ __('console.anthropic.com saytında şirkət hesabı ilə daxil olun.') }}</li>
                <li>{{ __('«API Keys» → «Create Key», açarı kopyalayın.') }}</li>
                <li>{{ __('Buraya yapışdırıb yadda saxlayın.') }}</li>
            </ol>
            <p class="text-xs text-muted">{{ __('Model') }}: <span class="font-mono">{{ $model }}</span>. {{ __('Hər çevirmə Anthropic hesabınızdan ödənilir (faylların həcminə görə). Fayllar yalnız çevirmə üçün göndərilir və serverdə saxlanılmır.') }}</p>
        </aside>
    </div>
</x-layouts.app>
