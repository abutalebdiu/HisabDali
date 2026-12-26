{{-- M57.03, M58.04 The days of one flock or cow on paper (A4), with room to sign. Needs $business, $who, $open, $past, $key, $unit, $batch. Added by hand (batch 35). --}}
@php use App\Support\Display; $rows = $past->where('state', 'done')->concat($open)->sortBy(fn ($t) => $t->due_on->toDateString())->values(); @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('care_plans.paper.title').' · '.$who, 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="p-4 print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.care_plans.of', $key) }}" class="btn-link !px-0">← {{ $who }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('care_plans.print') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p><p class="text-sm">{{ __('care_plans.paper.title') }}: {{ $who }}</p></header>
        <table class="w-full border-collapse text-left text-sm">
            <thead><tr>@foreach ([__('care_plans.paper.day'), __('care_plans.step.name'), __('care_plans.paper.given_on'), __('care_plans.paper.who'), __('care_plans.paper.sign')] as $h)<th class="border border-gray-400 px-2 py-1">{{ $h }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($rows as $t)<tr class="align-top"><td class="whitespace-nowrap border border-gray-400 px-2 py-2">{{ Display::date($t->due_on) }}@if ($batch?->ageOn($t->due_on->toDateString()))<br><span class="text-xs">{{ __('care_plans.at.day', ['n' => Display::number($batch->ageOn($t->due_on->toDateString()))]) }}</span>@endif</td><td class="border border-gray-400 px-2 py-2">{{ $t->name }}@if ($t->how)<br><span class="text-xs">{{ $t->how }}</span>@endif</td><td class="w-28 border border-gray-400 px-2 py-2">{{ $t->state === 'done' && $t->record ? Display::date($t->record->done_on) : '' }}</td><td class="w-32 border border-gray-400 px-2 py-2">{{ $t->state === 'done' ? $t->record?->detail('by_whom') : '' }}</td><td class="w-24 border border-gray-400 px-2 py-2"></td></tr>@endforeach
            </tbody>
        </table>
        <p class="mt-3 text-xs">{{ __('care_plans.check') }}</p>
    </main>
</body>
</html>
