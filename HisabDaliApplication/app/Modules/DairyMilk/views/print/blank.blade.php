{{-- M58.02 An empty sheet of seven days, morning and evening, for the wall of the cow shed. Needs $layout, $title, $cows, $days. Added by hand (batch 35). --}}
@extends('print_templates::layouts.sheet')
@php use App\Support\Display; @endphp
@section('head')<style>
    @page { size: A4 landscape; margin: 8mm; } .paper-a4 .page { width: 297mm; min-height: 210mm; padding: 10mm; }
    .paper-a4 table.grid th { text-align: center; font-size: 11px; } .paper-a4 table.grid td { height: 11mm; } .paper-a4 table.grid .who { text-align: left; white-space: nowrap; font-size: 14px; width: 45mm; }
</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.dairy_milk.index') }}">{{ __('dairy_milk.nav.day') }}</a>@endsection
@section('body')
    @if ($cows->isEmpty())<p>{{ __('dairy_milk.blank.none') }}</p>
    @else
        <table class="grid"><thead><tr><th class="who" rowspan="2">{{ __('dairy_milk.cow') }}</th>@foreach ($days as $d)<th colspan="2">{{ Display::date($d) }}</th>@endforeach</tr><tr>@foreach ($days as $d)<th>{{ __('dairy_milk.times.morning') }}</th><th>{{ __('dairy_milk.times.evening') }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($cows as $cow)<tr><td class="who">{{ $cow->asset->name }}</td>@foreach ($days as $d)<td></td><td></td>@endforeach</tr>@endforeach<tr><td class="who"><strong>{{ __('dairy_milk.month.total') }}</strong></td>@foreach ($days as $d)<td></td><td></td>@endforeach</tr></tbody></table>
        <p class="muted">{{ __('dairy_milk.blank.help') }}</p>
    @endif
@endsection
