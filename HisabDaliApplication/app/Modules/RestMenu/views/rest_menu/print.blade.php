{{-- M82.01 The menu on paper, A4 or A5. Needs $layout, $title, $small, $sections (section id => dish id => sizes). Added by hand (batch 46). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\Ledger\Support\Money; use App\Modules\RestMenu\Support\Menu; @endphp
@section('head')<style>.menu h3 { margin: 12px 0 2px; font-size: 1.15em; border-bottom: 1px solid #999; break-after: avoid; } .menu tr { break-inside: avoid; } .paper-a4 .menu { columns: 2; column-gap: 10mm; } .menu section { break-inside: avoid-column; }</style>@endsection
@section('tools')<a class="alt" href="{{ route('panel.rest_menu.index') }}">{{ __('ui.back_to_list') }}</a><a class="alt" href="{{ route('panel.rest_menu.print', $small ? [] : ['size' => 'a5']) }}">{{ __($small ? 'rest_menu.print.a4' : 'rest_menu.print.a5') }}</a>@endsection
@section('body')
    @if ($sections->isEmpty())<p>{{ __('rest_menu.none') }}</p>@endif
    <div class="menu">
        @foreach ($sections as $dishes)
            <section><h3>{{ $dishes->first()->first()->dish->section->name }}</h3>
                <table><tbody>@foreach ($dishes as $sizes)@php $dish = $sizes->first()->dish; $one = $sizes->count() === 1 && $sizes->first()->size === 'full'; @endphp<tr><td>{{ $dish->title() }}@if ($dish->note)<br><span class="muted">{{ $dish->note }}</span>@endif</td><td class="num">@foreach ($sizes as $s){{ $one ? '' : $s->sizeWord().' ' }}{{ Money::show(Menu::price($s)) }}@if (! $loop->last)<br>@endif @endforeach</td></tr>@endforeach</tbody></table></section>
        @endforeach
    </div>
@endsection
