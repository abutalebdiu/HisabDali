{{-- M58.01 One page of a cow: who she is, her calves, milk by month, last treatments and vaccines. No sums of money. Needs $layout, $title, $cow, $group, $calvings, $months, $records, $breeding. Added by hand (batch 35). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\Livestock\Support\UnitFigures; use App\Support\Display;
    $d = $cow->dairy; $rows = array_filter([
        __('dairy_cows.fields.tag') => $cow->tag, __('dairy_cows.show.group') => __('dairy_cows.groups.'.$group), __('dairy_cows.fields.sex') => $cow->sex ? __('dairy_cows.sexes.'.$cow->sex) : null, __('dairy_cows.fields.breed') => $cow->breed, __('dairy_cows.fields.colour') => $cow->colour,
        __('dairy_cows.show.born') => $cow->born_on ? ($cow->born_about ? __('dairy_cows.card.about').' ' : '').Display::date($cow->born_on) : null, __('dairy_cows.show.age') => UnitFigures::ageOf($cow), __('dairy_cows.show.mother') => $cow->mother?->asset->name, __('dairy_cows.show.father') => $d?->father,
        __('dairy_cows.show.got') => __('dairy_cows.gots.'.$cow->got).', '.Display::date($cow->got_on), __('dairy_cows.show.calvings') => $cow->sex === 'male' ? null : __('dairy_cows.show.times', ['n' => Display::number($calvings)]), __('dairy_cows.fields.in_milk_since') => $d?->in_milk_since ? Display::date($d->in_milk_since) : null,
        __('dairy_cows.nav.breeding') => \App\Modules\DairyCows\Support\CowList::breeding($breeding),
    ], fn ($v) => filled($v));
@endphp
@section('head')<style>.cow { display: flex; gap: 12px; align-items: flex-start; } .cow img { width: 55mm; height: 55mm; object-fit: cover; } h2 { font-size: 1.05em; margin: 12px 0 2px; }</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.dairy_cows.show', $cow) }}">{{ $cow->asset->name }}</a>@endsection
@section('body')
    <p class="doc-title">{{ $cow->asset->name }}</p>
    <div class="cow"><table class="grid"><tbody>@foreach ($rows as $word => $value)<tr><td>{{ $word }}</td><td>{{ $value }}</td></tr>@endforeach</tbody></table>@if ($cow->photo_path)<img src="{{ route('panel.livestock.photo', $cow) }}" alt="">@endif</div>
    @if ($cow->children->isNotEmpty())<h2>{{ __('dairy_cows.show.calves') }}</h2><p>@foreach ($cow->children as $calf){{ $calf->asset->name }} ({{ implode(', ', array_filter([$calf->sex ? __('dairy_cows.sexes.'.$calf->sex) : null, $calf->born_on ? Display::date($calf->born_on) : null])) }})@if (! $loop->last); @endif @endforeach</p>@endif
    @if ($months !== [])<h2>{{ __('dairy_cows.show.months') }}</h2><table class="grid"><thead><tr><th>{{ __('dairy_cows.show.month') }}</th><th class="num">{{ __('dairy_cows.show.litre') }}</th><th class="num">{{ __('dairy_cows.show.days') }}</th><th class="num">{{ __('dairy_cows.show.average') }}</th></tr></thead>
        <tbody>@foreach ($months as $m => $v)<tr><td>{{ \App\Modules\DairyMilk\Support\MilkSheet::monthName($m) }}</td><td class="num">{{ Display::quantity($v['litre']) }}</td><td class="num">{{ Display::number($v['days']) }}</td><td class="num">{{ Display::quantity(round($v['litre'] / max(1, $v['days']), 1)) }}</td></tr>@endforeach</tbody></table>@endif
    <h2>{{ __('dairy_cows.paper.last') }}</h2>
    @if ($records->isEmpty())<p>{{ __('dairy_cows.paper.none') }}</p>@else<table class="grid"><tbody>@foreach ($records as $r)<tr><td>{{ Display::date($r->done_on) }}</td><td>{{ __('livestock.records.'.$r->kind) }}</td><td>@include('livestock::partials.what')</td></tr>@endforeach</tbody></table>@endif
@endsection
