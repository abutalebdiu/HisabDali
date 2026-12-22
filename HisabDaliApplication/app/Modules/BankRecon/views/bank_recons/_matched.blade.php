{{-- M13.16 What is matched. Needs $matched, $recon, $mayUndo. --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; @endphp
<div class="overflow-x-auto">
    <table class="table text-sm">
        <thead><tr><th>{{ __('bank_recons.sheet.date') }}</th><th>{{ __('bank_recons.sheet.bank_side') }}</th><th>{{ __('bank_recons.sheet.book_side') }}</th><th class="text-right">{{ __('bank_recons.sheet.amount') }}</th>@if ($mayUndo)<th></th>@endif</tr></thead>
        <tbody>
            @foreach ($matched as $m)
                <tr>
                    <td class="whitespace-nowrap">{{ isset($m['bank'][0]) ? Display::date(Carbon::parse($m['bank'][0]['date'])) : '' }}</td>
                    <td>@foreach ($m['bank'] as $l)<div class="break-words">{{ $l['text'] }}</div>@endforeach</td>
                    <td>@foreach ($m['books'] as $e)<div><span class="text-gray-500 whitespace-nowrap">{{ Display::date(Carbon::parse($e['date'])) }}</span> {{ $e['number'] }} {{ $e['party'] ?? '' }} {{ $e['text'] }}</div>@endforeach
                        @if ($m['how'] === 'made')<span class="text-xs text-emerald-700">{{ __('bank_recons.made') }}</span>@endif</td>
                    <td class="text-right whitespace-nowrap">{{ Money::signed($m['amount']) }}</td>
                    @if ($mayUndo)
                        <td><form method="POST" action="{{ route('panel.bank_recon.undo', [$recon, $m['id']]) }}">@csrf @method('DELETE')<button type="submit" class="btn-link text-xs">{{ __('bank_recons.undo') }}</button></form></td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
