{{-- M61.01 The slip of one purchase for the farmer: no mobile and no address of him. Needs $layout, $title, $docNumber, $docDate, $buy, $v. Added by hand (batch 37). --}}
@extends('print_templates::layouts.sheet')
@php use App\Modules\Ledger\Support\Money; use App\Modules\MillRuns\Support\Kilos; use App\Support\Display; $m = $buy->maund(); $due = (int) $v->total_paisa - (int) $v->paid_paisa; @endphp
@section('tools')<a class="alt" href="{{ route('panel.paddy_buys.show', $buy) }}">{{ __('ui.back_to_list') }}</a>@endsection
@section('body')
    @if (! $v->isPosted())<p><strong>{{ __('paddy_buys.undone') }}</strong></p>@endif
    <p>{{ __('paddy_buys.show.party') }}: <strong>{{ $v->party?->name ?? __('paddy_buys.no_party') }}</strong></p>
    <table class="grid"><tbody>
        @foreach (array_filter([
            'item' => $buy->item->name, 'sacks' => $buy->sacks ? Display::number($buy->sacks) : null, 'gross' => Kilos::text($buy->gross(), $m), 'off' => $buy->off() > 0 ? Kilos::kg($buy->off()) : null, 'net' => Kilos::text($buy->net(), $m).' = '.Kilos::kg($buy->net()),
            'maund_price' => Money::show((int) $buy->maund_price_paisa), 'total' => Money::show((int) $v->total_paisa), 'paid' => Money::show((int) $v->paid_paisa), 'due' => $due > 0 ? Money::show($due) : null,
        ]) as $k => $word)<tr><td>{{ __('paddy_buys.show.'.$k) }}</td><td class="num"><strong>{{ $word }}</strong></td></tr>@endforeach
    </tbody></table>
    <p class="muted">{{ __('mill_runs.units.one_maund', ['kg' => Kilos::kg($m)]) }}</p>
@endsection
