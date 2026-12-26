{{-- M62.02 The slip that goes with the cloth: clothes, model, figures, days; no mobile, no price. Needs $layout, $title, $docNumber, $docDate, $order. Added by hand (batch 37). --}}
@extends('print_templates::layouts.sheet')
@php
    use App\Modules\PrintTemplates\Support\PrintLayout; use App\Modules\TailorMeasures\Support\Figures;
    $l = $layout['language']; $n = fn ($v) => PrintLayout::num($layout, $v); $t = fn (string $key, array $v = []) => __($key, $v, $l);
@endphp
@section('tools')<a class="alt" href="{{ route('panel.tailor_work.show', $order) }}">{{ __('tailor_orders.one', ['n' => $order->number()]) }}</a>@endsection
@section('body')
    <p style="font-weight:700">{{ $order->name() }} · {{ $t('tailor_orders.fields.due_on') }}: {{ $n($order->due_on->format('d-m-Y')) }}@if ($order->trial_on) · {{ $t('tailor_orders.fields.trial_on') }}: {{ $n($order->trial_on->format('d-m-Y')) }}@endif</p>
    @foreach ($order->lines as $line)
        <p style="margin:10px 0 2px;font-weight:700">{{ $line->label($l) }} × {{ $n($line->pieces) }} · {{ $order->pieces->where('line_id', $line->id)->map(fn ($p) => $n($p->tag))->implode(', ') }}</p>
        @if ($line->model)<p style="margin:2px 0">{{ $line->model }}</p>@endif @if ($line->cloth_words)<p style="margin:2px 0" class="muted">{{ $line->cloth_words }}</p>@endif
        <table class="grid"><tbody>@foreach (array_chunk(Figures::rows($line->figures, $l), 3) as $three)<tr>@foreach ($three as [$word, $figure])<td>{{ $word }}: <strong style="font-size:1.25em">{{ $figure }}</strong></td>@endforeach</tr>@endforeach</tbody></table>
        @if (filled($line->figures['sit'] ?? null))<p style="margin:2px 0">{{ $t('tailor_measures.fields.sit') }}: <strong>{{ $line->figures['sit'] }}</strong></p>@endif
    @endforeach
    <p class="muted">{{ $t('tailor_measures.slip.inches') }}</p>
@endsection
