{{-- M13.16 Lines on one side only. Needs $rows. --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; @endphp
@if ($rows === [])
    <p class="text-sm text-gray-500">{{ __('bank_recons.left.none') }}</p>
@else
    <div class="overflow-x-auto">
        <table class="table text-sm">
            @foreach ($rows as $r)
                <tr><td class="whitespace-nowrap">{{ Display::date(Carbon::parse($r['date'])) }}</td><td>{{ $r['number'] ?? '' }} {{ $r['party'] ?? '' }} {{ $r['text'] }}</td><td class="text-right whitespace-nowrap">{{ Money::signed($r['amount']) }}</td></tr>
            @endforeach
        </table>
    </div>
@endif
