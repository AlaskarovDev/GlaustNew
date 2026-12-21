{{-- The seller's invoice PDF while Claude reads it (the page reloads itself), or why it could not. --}}
<x-layouts.app :title="__('Faktura importu')">
    <x-page-header :title="__('Satıcının fakturası — AI oxuyur')" :back="route('deals.show', $deal)" :subtitle="$import['name'].' · Sifariş '.$deal->code"/>
    <section class="card max-w-2xl p-8 text-center">
        @if($import['status'] === 'failed')
            <span class="mx-auto grid place-items-center size-14 rounded-2xl bg-danger-soft text-danger"><x-icon name="alert" class="size-7"/></span>
            <h2 class="mt-4 text-lg font-semibold">{{ __('Faktura oxunmadı') }}</h2>
            <p class="mt-2 text-sm text-danger">{{ $import['error'] ?? __('Gözlənilməz xəta — yenidən cəhd edin.') }}</p>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <form method="POST" action="{{ route('invoices.import.retry', [$deal, $token]) }}" x-data="{ busy: false }" @submit="busy = true">@csrf <button class="btn btn-primary" :disabled="busy"><x-icon name="refresh" class="size-4"/> {{ __('Yenidən oxu') }}</button></form>
                <a href="{{ route('deals.show', $deal) }}" class="btn btn-secondary"><x-icon name="arrow-left" class="size-4"/> {{ __('Sifarişə qayıt və yenidən yüklə') }}</a>
            </div>
        @else
            <div x-data x-init="setTimeout(() => location.reload(), 3000)"></div>
            <span class="mx-auto grid place-items-center size-14 rounded-2xl bg-brand-soft text-brand"><x-icon name="sparkles" class="size-7 animate-pulse"/></span>
            <h2 class="mt-4 text-lg font-semibold">{{ __('AI fakturanı oxuyur…') }}</h2>
            <x-seconds :since="$import['created']" class="mt-3 block text-3xl font-semibold text-brand"/>
            <p class="mt-2 text-sm text-muted">{{ __('Məhsulları, ölçüləri, miqdarı, qiyməti, məbləği və HS kodunu bizim formaya salır. Adətən 20–60 saniyə çəkir (sənəd çoxdursa, bir az artıq); hazır olanda yoxlama səhifəsi özü açılacaq.') }}</p>
            <div class="mt-6 mx-auto h-1.5 w-48 rounded-full bg-surface-2 overflow-hidden"><div class="h-full w-1/3 rounded-full bg-brand animate-[assistant-float_1.2s_ease-in-out_infinite]"></div></div>
            <p class="mt-6 text-xs text-muted">{{ __('Heç nə yadda saxlanmayıb: nəticəni yoxlayıb təsdiq edəndən sonra faktura yaranacaq.') }}</p>
        @endif
    </section>
</x-layouts.app>
