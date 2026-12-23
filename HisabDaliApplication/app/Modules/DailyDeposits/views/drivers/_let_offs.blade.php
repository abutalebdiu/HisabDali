{{-- M38.04 What was let off or given up before, each to be taken back with a reason. Needs $lets, $kinds, $blocked. Added by hand (batch 22). --}}
@php use App\Modules\Vouchers\Support\VoucherSettings; use App\Support\Access\Access; use App\Support\Display; $range = VoucherSettings::range('reason'); @endphp
<details class="card mb-3 text-sm" @if ($errors->has('reason')) open @endif>
    <summary class="cursor-pointer font-medium">{{ __('daily_arrears.let.list') }} ({{ Display::number($lets->count()) }})</summary>
    @error('reason')<p class="error" role="alert">{{ $message }}</p>@enderror
    <ul class="mt-2 divide-y divide-gray-100">
        @foreach ($lets as $line)
            <li class="py-2">
                <p>{{ Display::date($line->day) }}: @include('daily_deposits::partials.let_line', ['ofDay' => true])</p>
                <p class="text-xs text-gray-500">{{ __('daily_deposits.fields.written_by') }}: {{ $line->creator?->name ?? '—' }}@if (! $line->counts()) · {{ __('daily_deposits.reversed') }}: {{ $line->voucher?->reversal_reason }} ({{ $line->voucher?->reverser?->name }})@endif</p>
                @if ($line->counts() && Access::allows('transport.collection.'.$line->kind.'.create'))
                    @if ($blocked)<p class="text-xs text-gray-500">{{ $blocked }}</p>
                    @else
                        <form method="POST" action="{{ route('panel.daily_deposits.let_offs.reverse', $line) }}" class="mt-1 flex flex-wrap items-center gap-2" novalidate>
                            @csrf
                            <input type="text" name="reason" maxlength="{{ $range[1] }}" class="input !w-56 text-sm" placeholder="{{ __('daily_arrears.fields.reason') }}" aria-label="{{ __('daily_arrears.fields.reason') }}: {{ $line->voucher?->number }}">
                            <button type="submit" class="btn-secondary !px-3">{{ __('daily_arrears.let.take_back') }}</button>
                        </form>
                    @endif
                @endif
            </li>
        @endforeach
    </ul>
    <p class="help">{{ __('daily_arrears.let.take_back_help') }}</p>
</details>
