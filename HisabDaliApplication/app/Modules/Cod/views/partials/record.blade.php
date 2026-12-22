{{-- M18.01 On the seller's order page: where the money is and how it got there. Needs $record with moves. Added by hand (batch 14). --}}
@php use App\Modules\Cod\Models\CodRecord; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<section class="card text-sm">
    <h2 class="font-semibold">{{ __('cod.title') }}</h2>
    <p class="mt-1">{{ __('cod.now.'.$record->state, ['who' => $record->holderText(), 'total' => Money::show($record->state === CodRecord::RECEIVED ? $record->received_paisa : $record->amount_paisa - $record->received_paisa)]) }}</p>
    @if ($record->moves->count() > 1)
        <ol class="mt-2 space-y-1 text-xs text-gray-600">
            @foreach ($record->moves as $move)
                <li>{{ Display::digits($move->created_at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }} · {{ __('cod.move.'.match (true) { $move->amount_paisa < 0 => 'taken_back', $move->from_state === $move->to_state => 'part', default => $move->to_state }) }}@if ($move->from_state === $move->to_state && $move->amount_paisa > 0) {{ Money::show($move->amount_paisa) }}@endif @if ($move->account) ({{ $move->account->name }})@endif @if ($move->user) · {{ $move->user->name }}@endif</li>
            @endforeach
        </ol>
    @endif
</section>
