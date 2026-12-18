{{-- Seconds passed since a moment (ISO time), counting on the page; the start is the server's, so a reload goes on from where it was. --}}
@props(['since'])
@php $ms = (int) max(0, now()->diffInMilliseconds(\Carbon\Carbon::parse($since), true)); @endphp
<span x-data="{ from: Date.now() - {{ $ms }}, s: {{ intdiv($ms, 1000) }}, t: null, init() { this.t = setInterval(() => this.s = Math.floor((Date.now() - this.from) / 1000), 200); }, destroy() { clearInterval(this.t); } }"
      {{ $attributes->class('font-mono tabular-nums') }} role="timer"><span x-text="s">{{ intdiv($ms, 1000) }}</span> {{ __('san') }}</span>
