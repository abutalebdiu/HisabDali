{{-- M24.09 Orders by one thing. Needs $rows, $head, $label (row => text). Added by hand (batch 17). --}}
@php use App\Modules\DeliveryDesk\Support\DeskFigures; use App\Support\Display; @endphp
<div class="card overflow-x-auto p-0">
    <table class="table">
        <thead><tr><th>{{ $head }}</th>@foreach (['sent', 'delivered', 'back', 'back_percent', 'hours', 'away', 'late'] as $c)<th class="text-right">{{ __('delivery_desk.columns.'.$c) }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $label($row) }}</td>
                    <td class="text-right">{{ Display::number($row->sent) }}</td><td class="text-right">{{ Display::number($row->delivered) }}</td><td class="text-right">{{ Display::number($row->back) }}</td>
                    <td class="text-right">{{ ($p = DeskFigures::backPercent($row)) === null ? '—' : Display::number($p).'%' }}</td>
                    <td class="text-right">{{ $row->hours === null ? '—' : Display::digits((string) $row->hours) }}</td>
                    <td class="text-right">{{ Display::number($row->away) }}</td>
                    <td @class(['text-right', 'text-rose-700' => $row->late > 0])>{{ Display::number($row->late) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
