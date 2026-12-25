{{-- M54.06 Who gets, who owes, and what is still open. Needs $sheet. Added by hand (batch 33). --}}
@php use App\Modules\MessPeople\Support\Handover; use App\Modules\MessPeople\Support\Open; $w ??= fn (string $k, array $v = []) => __('mess_people.handover.'.$k, $v); @endphp
<section class="card max-w-2xl"><h2 class="font-semibold">{{ $w('members') }}</h2>
    <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($sheet['members'] as $row)<li class="flex justify-between gap-3 py-2"><span>{{ $row['name'] }}@unless ($row['here']) <span class="text-gray-500">({{ $w('left') }})</span>@endunless</span>@include('mess_people::partials.sum', ['sum' => $row['paisa']])</li>@endforeach</ul></section>
<section class="card max-w-2xl text-sm"><h2 class="text-base font-semibold">{{ $w('still_open') }}</h2>
    @if ($sheet['open_days'] === [] && $sheet['open_months'] === [] && $sheet['bills'] === [])<p class="mt-1 text-gray-600">{{ $w('nothing_open') }}</p>@endif
    @if ($sheet['open_days'] !== [])<p class="mt-2"><span class="font-medium">{{ $w('days') }}:</span> {{ Handover::days($sheet['open_days']) }}</p>@endif
    @if ($sheet['open_months'] !== [])<p class="mt-2"><span class="font-medium">{{ $w('months') }}:</span> {{ implode(', ', array_map(Open::label(...), $sheet['open_months'])) }}</p>@endif
    @if ($sheet['bills'] !== [])<p class="mt-2"><span class="font-medium">{{ $w('bills') }}:</span> {{ implode(', ', $sheet['bills']) }}</p>@endif</section>
