{{-- M78.03 The vaccine card of an animal for its owner (A4 or half of it). Needs $business, $animal, $rows, $vet. Added by hand (batch 45). --}}
@php use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('vet_vaccines.card.title'), 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="p-4 print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.vet_vaccines.index') }}" class="btn-link !px-0">← {{ __('vet_vaccines.title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('vet_vaccines.card.print') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p>@if ($vet['vet_name'] !== '')<p class="text-sm">{{ $vet['vet_name'] }}@if ($vet['vet_reg'] !== '') · {{ __('vet_vaccines.card.reg', ['no' => $vet['vet_reg']]) }}@endif</p>@endif<p class="mt-1 font-medium">{{ __('vet_vaccines.card.title') }}</p></header>
        <p class="mb-3 text-sm">{{ __('vet_vaccines.card.animal') }}: <strong>{{ $animal->label() }}</strong>@if ($animal->ageText()) · {{ $animal->ageText() }}@endif<br>{{ __('vet_vaccines.card.owner') }}: {{ $animal->party->name }}</p>
        <table class="w-full border-collapse text-left text-sm">
            <thead><tr>@foreach (['name', 'given', 'next', 'lot', 'by'] as $h)<th class="border border-gray-400 px-2 py-1">{{ __('vet_vaccines.card.'.$h) }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse ($rows->sortBy(fn ($v) => ($v->given_on ?? $v->due_on)->toDateString())->values() as $v)<tr class="align-top"><td class="border border-gray-400 px-2 py-2">{{ $v->name }}</td><td class="whitespace-nowrap border border-gray-400 px-2 py-2">{{ $v->given_on ? Display::date($v->given_on) : '' }}</td><td class="whitespace-nowrap border border-gray-400 px-2 py-2">{{ $v->isGiven() ? '' : Display::date($v->due_on) }}</td><td class="border border-gray-400 px-2 py-2">{{ $v->lotLabel() }}</td><td class="border border-gray-400 px-2 py-2">{{ $v->by_name }}</td></tr>
                @empty<tr><td colspan="5" class="border border-gray-400 px-2 py-3">{{ __('vet_vaccines.card.none') }}</td></tr>@endforelse
            </tbody>
        </table>
    </main>
</body>
</html>
