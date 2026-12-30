{{-- M50.06 The lines of one day on paper, with the last three digits of a mobile. Needs $layout, $title, $lines, $day. Added by hand (batch 51). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\GateBook\Models\GateVisit; use App\Support\Display; @endphp
@section('tools')<a class="alt" href="{{ route('panel.gate_book.days', ['day' => $day]) }}">{{ __('gate_book.title') }}</a>@endsection
@section('body')
    <table class="grid">
        <thead><tr>@foreach (['flat', 'name', 'kind', 'people', 'mobile', 'time', 'out'] as $key)<th>{{ $key === 'flat' ? __('gate_book.list.flat') : ($key === 'mobile' ? __('gate_book.print_mobile') : __('gate_book.fields.'.$key)) }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach ($lines as $visit)
                @php $state = $visit->state(); @endphp
                <tr><td>{{ $visit->place() }}</td><td>{{ $state === GateVisit::REMOVED ? __('gate_book.list.removed') : $visit->name }}</td><td>{{ $visit->kindLabel() }}</td><td class="num">{{ Display::number($visit->people) }}</td><td>{{ $visit->mobileEnd() }}</td><td>{{ GateVisit::clock($visit->in_at) }}</td><td>{{ $state === GateVisit::NOT_WRITTEN ? __('gate_book.list.not_written') : GateVisit::clock($visit->out_at) }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endsection
