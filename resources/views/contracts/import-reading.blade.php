{{-- An uploaded contract while Claude reads it (the page reloads itself), or why it could not. --}}
<x-layouts.app :title="__('Müqavilənin oxunması')">
    <x-page-header :title="__('Müqavilə — AI oxuyur')" :back="route('contracts.create')" :subtitle="$import['name']"/>
    <section class="card max-w-2xl p-8 text-center">
        @if($import['status'] === 'failed')
            <span class="mx-auto grid place-items-center size-14 rounded-2xl bg-danger-soft text-danger"><x-icon name="alert" class="size-7"/></span>
            <h2 class="mt-4 text-lg font-semibold">{{ __('Müqavilə oxunmadı') }}</h2>
            <p class="mt-2 text-sm text-danger">{{ $import['error'] ?? __('Gözlənilməz xəta — yenidən cəhd edin.') }}</p>
            <a href="{{ route('contracts.create') }}" class="btn btn-primary mt-6"><x-icon name="arrow-left" class="size-4"/> {{ __('Qayıt və yenidən yüklə') }}</a>
        @else
            <div x-data x-init="setTimeout(() => location.reload(), 3000)"></div>
            <span class="mx-auto grid place-items-center size-14 rounded-2xl bg-brand-soft text-brand"><x-icon name="sparkles" class="size-7 animate-pulse"/></span>
            <h2 class="mt-4 text-lg font-semibold">{{ __('AI müqaviləni oxuyur…') }}</h2>
            <x-seconds :since="$import['created']" class="mt-3 block text-3xl font-semibold text-brand"/>
            <p class="mt-2 text-sm text-muted">{{ __('Nömrəni, tarixi, müddəti, şərtləri və qarşı tərəfin rekvizitlərini çıxarır. Adətən 15–30 saniyə çəkir; hazır olanda doldurulmuş forma özü açılacaq.') }}</p>
            <p class="mt-6 text-xs text-muted">{{ __('Hələ heç nə yadda saxlanmayıb: yoxlayıb «Yarat» basandan sonra müqavilə və CRM yazısı yaranacaq.') }}</p>
        @endif
    </section>
</x-layouts.app>
