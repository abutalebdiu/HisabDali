{{-- M42.01 The price list to hang up (A4). Needs $business, $groups, $bare, $whom. Added by hand (batch 26). --}}
@php use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('salon_services.print.title').' · '.$business->name, 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-3xl p-4 print:max-w-none print:p-0">
        <div class="mb-4 space-y-2 print:hidden">
            <div class="flex items-center justify-between gap-3"><a href="{{ route('panel.salon_services.index') }}" class="btn-link !px-0">← {{ __('salon_services.title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('salon_services.print.print') }}</button></div>
            <nav class="flex flex-wrap gap-2 text-sm">@foreach ([null, 'women', 'men', 'children'] as $key)<a href="{{ route('panel.salon_services.print', array_filter(['for' => $key])) }}" @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium' => $whom === $key, 'border-gray-200' => $whom !== $key])>{{ __('salon_services.for_whom.'.($key ?? 'all')) }}</a>@endforeach</nav>
            @if ($bare > 0)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('salon_services.print.left_out', ['n' => Display::number($bare)]) }}</p>@endif
        </div>
        <header class="mb-4 border-b-2 border-gray-800 pb-3 text-center"><p class="text-2xl font-bold">{{ $business->name }}</p><p class="text-lg">{{ __('salon_services.print.title') }}@if ($whom) ({{ __('salon_services.for_whom.'.$whom) }})@endif</p></header>
        @forelse ($groups as $kind => $services)
            <section class="mb-4" style="break-inside: avoid"><h2 class="mb-1 text-lg font-semibold">{{ __('salon_services.kinds.'.$kind) }}</h2>
                <table class="w-full text-base"><tbody>
                    @foreach ($services as $service)
                        <tr class="border-b border-dotted border-gray-400 align-top"><td class="py-1.5 pr-3">{{ $service->label() }}@if ($service->note)<span class="block text-sm text-gray-600">{{ $service->note }}</span>@endif @if ($service->is_package)<span class="block text-sm text-gray-600">{{ $service->parts->map(fn ($p) => $p->label())->implode(', ') }}</span>@endif</td><td class="whitespace-nowrap py-1.5 text-right font-semibold tabular-nums">{{ $service->priceText() }}</td></tr>
                    @endforeach
                </tbody></table>
            </section>
        @empty
            <p>{{ __('salon_services.print.none') }}</p>
        @endforelse
        <footer class="mt-4 text-center text-sm text-gray-600">{{ __('salon_services.print.day', ['day' => Display::date(now('Asia/Dhaka'))]) }}</footer>
    </main>
</body>
</html>
