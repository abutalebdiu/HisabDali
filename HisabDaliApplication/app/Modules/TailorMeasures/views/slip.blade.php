{{-- M62.02 The slip for the tailor: figures and how it should sit; no mobile, no price. Needs $layout, $title, $docNumber, $docDate, $m. Added by hand (batch 37). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\TailorMeasures\Models\TailorMeasure; use App\Modules\TailorMeasures\Support\Figures; $l = $layout['language']; @endphp
@section('tools')<a class="alt" href="{{ route('panel.tailor_measures.show', $m->party_id) }}">{{ $m->party->name }}</a>@endsection
@section('body')
    <p style="font-weight:700">{{ $m->party->name }} · {{ $m->garment?->label($l) }} · {{ filled($m->for_whom) ? $m->for_whom : __('tailor_measures.self', [], $l) }}</p>
    <table class="grid"><tbody>@foreach (Figures::rows($m->figures, $l) as [$word, $figure])<tr><td>{{ $word }}</td><td class="num" style="font-size:1.3em;font-weight:700">{{ $figure }}</td></tr>@endforeach</tbody></table>
    @if (filled($m->figures['sit'] ?? null))<p>{{ __('tailor_measures.fields.sit', [], $l) }}: <strong>{{ $m->figures['sit'] }}</strong></p>@endif
    <p class="muted">{{ __('tailor_measures.slip.inches', [], $l) }}</p>
@endsection
