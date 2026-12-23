{{-- M39.04 Every voucher of the trip, newest first, with who wrote it and the way to take it back. Part of trips.show and with its variables. Added by hand (batch 24). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Trips\Support\TripBook; use App\Modules\Vouchers\Support\VoucherAccess; use App\Modules\Vouchers\Support\Vouchers; use App\Support\Display; @endphp
@if ($vouchers->isNotEmpty())
    <details class="card mb-4 scroll-mt-4" id="vouchers" @if (str_starts_with((string) old('form'), 'v-')) open @endif>
        <summary class="cursor-pointer font-medium">{{ __('trips.parts.vouchers') }} ({{ Display::number($vouchers->count()) }})</summary>
        <ul class="mt-2 divide-y divide-gray-100 text-sm">
            @foreach ($vouchers as $v)
                @php $f = 'v-'.$v->id; @endphp
                <li class="scroll-mt-4 py-3" id="v-{{ $v->id }}">
                    <div class="flex justify-between gap-3"><span class="min-w-0"><span @class(['line-through text-gray-400' => ! $v->isPosted()])>{{ Vouchers::label($v->voucher_type) }}@if ($v->party) · {{ $v->party->name }}@endif</span>
                            <span class="block text-xs text-gray-500">{{ Display::date($v->voucher_date) }} · @if (VoucherAccess::canView($v->voucher_type))<a href="{{ route('panel.vouchers.show', $v) }}" class="font-mono hover:underline">{{ $v->number }}</a>@else<span class="font-mono">{{ $v->number }}</span>@endif · {{ $v->creator?->name ?? '—' }}@if ($v->notes) · {{ $v->notes }}@endif</span></span>
                        <span @class(['whitespace-nowrap', 'line-through text-gray-400' => ! $v->isPosted()])>{{ Money::show($v->total_paisa) }}</span></div>
                    @if (! $v->isPosted())<p class="text-xs text-gray-500">{{ __('trips.taken_back', ['reason' => $v->reversal_reason, 'name' => $v->reverser?->name ?? '—']) }}</p>
                    @elseif ($undo && in_array($v->voucher_type, TripBook::OWN, true))
                        @if ($blocked)<p class="text-xs text-gray-500">{{ $blocked }}</p>
                        @else
                            <details class="mt-1" @if (old('form') === $f) open @endif>
                                <summary class="cursor-pointer text-xs text-red-700">{{ __('trips.undo') }}</summary>
                                <form method="POST" action="{{ route('panel.trips.reverse', [$trip, $v]) }}" class="mt-2 space-y-2" novalidate>
                                    @csrf<input type="hidden" name="form" value="{{ $f }}">
                                    @include('trips::partials.box', ['form' => $f, 'type' => 'text', 'name' => 'reason', 'label' => $w('reason'), 'value' => null, 'needed' => true, 'max' => $reason[1], 'help' => __('trips.help.reason', ['min' => Display::number($reason[0])])])
                                    <button type="submit" class="btn-danger">{{ __('trips.undo') }}</button>
                                </form>
                            </details>
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>
    </details>
@endif
