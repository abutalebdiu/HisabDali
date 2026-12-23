{{-- M44.01 The paper of a group for customers. Needs $layout, $title, $docNumber, $docDate, $group, $licences. Never says how many seats are left, never promises a visa. Added by hand (batch 27). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\TravelPackages\Support\Packages;
    $l = $layout['language']; $t = fn (string $key, array $values = []) => __('travel_packages.'.$key, $values, $l); $package = $group->package; $day = fn ($d) => PrintLayout::date($layout, $d);
@endphp
@section('body')
    <p class="center" style="font-size:1.3em;margin:4px 0"><strong>{{ $group->name }}</strong></p>
    <p class="center" style="margin:2px 0">{{ $t('days_text', ['from' => $day($group->departs_on), 'to' => $day($group->returns_on)]) }}, {{ PrintLayout::num($layout, $t('length'.($package->nights === null ? '_days' : ''), ['days' => $package->days, 'nights' => $package->nights])) }}@if ($package->places)<br>{{ $package->places }}@endif</p>
    @if ($gather)<p class="center" style="margin:2px 0"><strong>{{ __('travel_reminders.gather', [], $l) }}:</strong> {{ $gather }}</p>@endif
    @if ($package->description)<p style="white-space:pre-line">{{ $package->description }}</p>@endif
    <table class="grid"><tr><th>{{ $t('group_fields.price_name') }}</th><th>{{ $t('group_fields.for_whom') }}</th><th class="num">{{ $t('group_fields.price') }}</th></tr>
        @foreach ($group->prices->where('active', true) as $price)<tr><td>{{ $price->name }}</td><td>{{ $t('for_whom.'.$price->for_whom) }}@unless ($price->takes_seat) {{ $t('no_seat') }}@endunless</td><td class="num">{{ PrintLayout::money($layout, $price->price_paisa) }}</td></tr>@endforeach
    </table>
    @foreach (['includes', 'excludes'] as $field)@if ($package->lines($field) !== [])<p style="margin:10px 0 2px"><strong>{{ $t('fields.'.$field) }}</strong></p><ul style="margin:0;padding-left:18px">@foreach ($package->lines($field) as $line)<li>{{ $line }}</li>@endforeach</ul>@endif @endforeach
    @if ($group->book_until)<p>{{ $t('paper.book_until', ['date' => $day($group->book_until)]) }}</p>@endif
    @if ($package->terms)<p style="margin:10px 0 2px"><strong>{{ $t('paper.terms') }}</strong></p><p style="white-space:pre-line;margin:0">{{ $package->terms }}</p>@endif
    @if ($licences !== [])<p style="margin-top:14px;border-top:1px solid #999;padding-top:6px">@foreach ($licences as $licence){{ $licence }}@unless ($loop->last)<br>@endunless @endforeach</p>@endif
@endsection
