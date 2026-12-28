{{-- M65.05 A red line for every float or drawer below its limit. Needs $rows of FloatBook::rows. Added by hand (batch 39). --}}
@foreach (collect($rows)->where('is_low', true) as $r)
    <p class="mb-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="status">{{ __('mfs_floats.low_line', ['name' => $r['name'], 'balance' => \App\Modules\Ledger\Support\Money::signed($r['balance'])]) }}
        @if (Route::has('panel.mfs_floats.fill') && \App\Support\Access\Access::allows('core.ledger.transfer.create')) <a class="font-medium underline" href="{{ route('panel.mfs_floats.fill', ['to' => $r['account_id']]) }}">{{ __('mfs_floats.fill_it') }}</a>@endif</p>
@endforeach
