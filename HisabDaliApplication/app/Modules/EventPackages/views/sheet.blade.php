{{-- M68.02 Packages to print or send to a customer, with or without prices (A4). Needs $business, $packages (with items), $one, $kind, $prices. Added by hand (batch 40). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $with = fn (int $on) => route('panel.event_packages.sheet', array_filter(['package' => $one?->id, 'kind' => $kind], filled(...)) + ['prices' => $on]);
    $price = fn ($p) => Money::show($p->price_paisa).' '.__('event_packages.price_words.'.$p->price_by).($p->least_guests ? ', '.__('event_packages.least', ['n' => Display::number($p->least_guests)]) : '');
    $text = $business->name."\n\n".$packages->map(fn ($p) => $p->name.($prices ? ': '.$price($p) : '').$p->items->map(fn ($i) => "\n- ".$i->words)->implode('').($p->note ? "\n".$p->note : ''))->implode("\n\n");
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('event_packages.sheet.title').' · '.$business->name, 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-3xl p-4 print:max-w-none print:p-0">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
            <a href="{{ $one ? route('panel.event_packages.show', $one) : route('panel.event_packages.index') }}" class="btn-link !px-0">← {{ __('event_packages.title') }}</a>
            <span class="flex gap-2"><a href="{{ $with($prices ? 0 : 1) }}" class="btn-secondary">{{ __($prices ? 'event_packages.sheet.without' : 'event_packages.sheet.with') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('event_packages.sheet.print') }}</button></span>
        </div>
        <header class="mb-4 border-b-2 border-gray-800 pb-3 text-center"><p class="text-2xl font-bold">{{ $business->name }}</p><p class="text-lg">{{ __('event_packages.sheet.title') }}</p></header>
        @forelse ($packages as $p)
            <section class="mb-4 border-b border-dotted border-gray-400 pb-3" style="break-inside: avoid">
                <h2 class="text-lg font-semibold">{{ $p->name }}</h2>
                @if ($prices)<p class="font-medium">{{ $price($p) }}</p>@endif
                @if ($p->items->isNotEmpty())<ul class="mt-1 columns-2 list-disc pl-5">@foreach ($p->items as $item)<li>{{ $item->words }}</li>@endforeach</ul>@endif
                @if ($p->note)<p class="mt-1 text-sm">{{ $p->note }}</p>@endif
            </section>
        @empty
            <p>{{ __('event_packages.sheet.none') }}</p>
        @endforelse
        <footer class="mt-4 text-center text-sm text-gray-600">{{ __('event_packages.sheet.day', ['day' => Display::date(now('Asia/Dhaka'))]) }}</footer>
        @if ($packages->isNotEmpty())<div class="mt-6 print:hidden"><label for="send" class="label">{{ __('event_packages.sheet.send') }}</label><textarea id="send" rows="8" class="input" readonly onfocus="this.select()">{{ $text }}</textarea></div>@endif
    </main>
</body>
</html>
