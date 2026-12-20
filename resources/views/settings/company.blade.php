<x-layouts.app :title="__('Şirkət')">
    <x-page-header :title="__('Tənzimləmələr')" icon="settings"/>
    @include('settings._nav')
    <form method="POST" action="{{ route('settings.company.update') }}" enctype="multipart/form-data" class="card p-6 max-w-3xl space-y-5">
        @csrf @method('PUT')
        <h2 class="text-base font-semibold">{{ __('Şirkət məlumatları') }}</h2>
        <p class="text-sm text-muted -mt-3">{{ __('PDF-lərdə (müqavilə, hesabat) və maillərdə istifadə olunur.') }}</p>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-input name="name" :label="__('Şirkətin adı')" :value="$company->name" required wrapper="sm:col-span-2"/>
            <x-input name="voen" :label="__('VÖEN')" :value="$company->voen" class="font-mono" maxlength="10"/>
            <x-input name="phone" :label="__('Telefon')" :value="$company->phone"/>
            <x-input name="email" type="email" :label="__('Email')" :value="$company->email"/>
            <x-input name="address" :label="__('Ünvan')" :value="$company->address"/>
            <x-input name="director_name" :label="__('Direktorun adı, soyadı')" :value="$company->director_name" wrapper="sm:col-span-2"
                     :hint="__('Sənədlərdə satıcı tərəfdən imza yerində yazılır: Спецификация — «Генеральный директор …», Proforma və invoice — «General Director …»')"/>
            <x-input name="bank_details" :label="__('Bank rekvizitləri')" :value="$company->bank_details" wrapper="sm:col-span-2" :placeholder="__('Bank, IBAN, SWIFT')"/>
            <x-field :label="__('Loqo')" name="logo" class="sm:col-span-2" :hint="__('PNG/JPG/WEBP, 1 MB-a qədər')">
                <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="input !h-auto py-2 text-sm">
            </x-field>
            @if($company->setting('documents.design'))
                @foreach(['stamp' => __('Möhür'), 'signature' => __('İmza')] as $mark => $label)
                    <x-field :label="$label" :name="$mark" :hint="__('PNG/JPG, 1 MB-a qədər. Proforma, spesifikasiya və Commercial Invoice PDF-lərinə qoyulur.')">
                        <input type="file" name="{{ $mark }}" accept="image/png,image/jpeg" class="input !h-auto py-2 text-sm">
                        @if($company->setting('documents.'.$mark))
                            <label class="flex items-center gap-2 text-sm mt-1.5"><input type="checkbox" name="remove_{{ $mark }}" value="1"> {{ __('Yüklənib — PDF-dən çıxar') }}</label>
                        @endif
                    </x-field>
                @endforeach
            @endif
        </div>
        <div class="flex justify-end"><button class="btn btn-primary" @cannot('settings.update') disabled @endcannot>{{ __('Yadda saxla') }}</button></div>
    </form>
</x-layouts.app>
