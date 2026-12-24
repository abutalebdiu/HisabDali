{{-- M52.06 Came in, went out, left. Needs $now, $before (or null) and $was (lang key). Added by hand (batch 32). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<dl class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
    @foreach (['in' => 'came_in', 'out' => 'went_out', 'left' => 'left'] as $key => $label)
        <div @class(['card !p-4', 'col-span-2 sm:col-span-1' => $key === 'left'])>
            <dt class="text-sm text-gray-600">{{ __('home_reports.'.($key === 'left' && $now['left'] < 0 ? 'short' : $label)) }}</dt>
            <dd class="text-xl font-semibold tabular-nums">{{ Money::show($now[$key]) }}</dd>
            <dd class="text-xs text-gray-600">{{ __($was, ['amount' => Money::signed($before[$key])]) }}</dd>
        </div>
    @endforeach
</dl>
