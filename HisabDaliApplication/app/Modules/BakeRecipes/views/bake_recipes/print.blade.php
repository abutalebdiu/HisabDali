{{-- M67.01 A recipe for the kitchen, without any price. Needs $layout, $title, $bakeRecipe, $lines. Added by hand (batch 40). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\Stock\Support\Num; use App\Support\Display; @endphp
@section('tools')<a class="alt" href="{{ route('panel.bake_recipes.show', $bakeRecipe) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    <p><strong>{{ __('bake_recipes.for', ['qty' => Display::quantity($bakeRecipe->yield_qty).' '.$bakeRecipe->item->unitSymbol()]) }}</strong></p>
    <table class="grid"><thead><tr><th>{{ __('bake_recipes.fields.line_item') }}</th><th class="num">{{ __('bake_recipes.fields.line_qty') }}</th></tr></thead><tbody>@foreach ($lines as $l)<tr><td>{{ $l['item']->name }}</td><td class="num">{{ Display::quantity(Num::format($l['qty'], 3)) }} {{ $l['unit'] }}</td></tr>@endforeach</tbody></table>
    @if ($bakeRecipe->method)<p style="white-space: pre-line">{{ $bakeRecipe->method }}</p>@endif
@endsection
