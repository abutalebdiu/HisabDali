{{-- M65.02 The counter: company, cash in or out, sum, save; ready for the next at once. Works without javascript. Needs $floats, $float, $kind, $chips, $recent, $undo, $rows (by id, empty for who may not see the balances), $closed, $key, $today. Written by hand (batch 39). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $see = $rows->isNotEmpty(); $chosen = old('float_id', $float?->getKey()); $way = old('kind', $kind); @endphp
<x-layouts.panel :title="__('mfs_entries.title')">
    @include('mfs_floats::partials.nav', ['at' => 'entries'])
    <div class="mx-auto max-w-xl">
        <h1 class="sr-only">{{ __('mfs_entries.title') }}</h1>
        @include('mfs_floats::partials.low', ['rows' => $rows->values()])
        @if ($floats->isEmpty())
            <section class="card"><p>{{ __('mfs_entries.no_float') }}</p>@allowed('commerce.mfs_agent.float.manage')<a class="btn-primary mt-3" href="{{ route(\App\Modules\MfsFloats\Support\Floats::started(\App\Support\Access\CurrentBusiness::get()) ? 'panel.mfs_floats.create' : 'panel.mfs_floats.start') }}">{{ __('mfs_floats.start.title') }}</a>@endallowed</section>
        @elseif ($closed)
            <section class="card"><p>{{ __('mfs_entries.today_closed') }}</p>@allowed('commerce.mfs_agent.day.close')<a class="btn-secondary mt-3" href="{{ route('panel.mfs_days.show', $today) }}">{{ __('mfs_entries.to_day') }}</a>@endallowed</section>
        @else
            <form method="POST" action="{{ route('panel.mfs_entries.store') }}" class="card space-y-4" novalidate id="mfs-entry">
                @csrf
                <input type="hidden" name="form_key" value="{{ $errors->has('form_key') ? $key : old('form_key', $key) }}">
                @error('form_key')<p class="error">{{ $message }}</p>@enderror
                <fieldset>
                    <legend class="label">{{ __('mfs_entries.fields.float') }}</legend>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        @foreach ($floats as $f)
                            @php $r = $rows->get((string) $f->getKey()); @endphp
                            <label class="cursor-pointer"><input type="radio" name="float_id" value="{{ $f->getKey() }}" class="peer sr-only" @checked((string) $chosen === (string) $f->getKey())>
                                <span class="block min-h-14 rounded-xl border-2 border-gray-200 px-3 py-2 peer-checked:border-emerald-600 peer-checked:bg-emerald-50 peer-focus-visible:ring-2"><span class="block truncate font-semibold">{{ $f->name }}</span>@if ($r)<span @class(['text-sm', 'text-red-700' => $r['is_low'] || $r['balance'] < 0, 'text-gray-600' => ! $r['is_low'] && $r['balance'] >= 0])>{{ Money::signed($r['balance']) }}</span>@endif</span></label>
                        @endforeach
                    </div>
                    @error('float_id')<p class="error">{{ $message }}</p>@enderror
                </fieldset>
                <fieldset class="grid grid-cols-2 gap-2">
                    <legend class="sr-only">{{ __('mfs_entries.fields.kind') }}</legend>
                    @foreach (['in', 'out'] as $k)
                        <label class="cursor-pointer"><input type="radio" name="kind" value="{{ $k }}" class="peer sr-only" @checked($way === $k)>
                            <span class="block rounded-xl border-2 border-gray-200 px-3 py-3 text-center peer-checked:border-emerald-600 peer-checked:bg-emerald-600 peer-checked:text-white peer-focus-visible:ring-2"><span class="block text-lg font-semibold">{{ __('mfs_entries.kinds.'.$k) }}</span><span class="block text-xs">{{ __('mfs_entries.means.'.$k) }}</span></span></label>
                    @endforeach
                    @error('kind')<p class="error col-span-2">{{ $message }}</p>@enderror
                </fieldset>
                <div>
                    <x-form.number name="amount" :label="__('mfs_entries.fields.amount')" :decimals="0" required class="!py-3 !text-3xl font-semibold" autofocus />
                    <div class="mt-2 hidden flex-wrap gap-2" data-chips>@foreach ($chips as $c)<button type="button" class="btn-secondary" data-sum="{{ $c }}">{{ Display::number($c) }}</button>@endforeach</div>
                </div>
                @include('mfs_floats::partials.sure')
                <button type="submit" class="btn-primary w-full !py-3 text-lg">{{ __('mfs_entries.write') }}</button>
            </form>
            <p class="mt-2 text-sm"><a class="btn-link !px-0" href="{{ route('panel.mfs_entries.total') }}">{{ __('mfs_entries.total.title') }}</a></p>
        @endif

        @if ($see)
            <p class="mt-4 flex justify-between rounded-lg bg-gray-50 px-3 py-2"><span>{{ __('mfs_floats.drawer') }}</span><strong @class(['text-red-700' => $rows['drawer']['is_low'] || $rows['drawer']['balance'] < 0])>{{ Money::signed($rows['drawer']['balance']) }}</strong></p>
        @endif

        <section class="mt-5" aria-labelledby="recent">
            <div class="mb-2 flex items-baseline justify-between"><h2 id="recent" class="font-semibold">{{ __('mfs_entries.recent') }}</h2>@allowed('commerce.mfs_agent.float.view')<a class="btn-link" href="{{ route('panel.mfs_entries.all') }}">{{ __('mfs_entries.all.title') }}</a>@endallowed</div>
            @include('mfs_entries::partials.rows', ['entries' => $recent])
        </section>
    </div>
    @if ($floats->isNotEmpty() && ! $closed)
        <script>
            (function () {
                const box = document.querySelector('[data-chips]'), sum = document.querySelector('#mfs-entry [name="amount"]');
                box.classList.replace('hidden', 'flex');
                box.addEventListener('click', (e) => { const b = e.target.closest('[data-sum]'); if (b) { sum.value = b.dataset.sum; } });
                document.getElementById('mfs-entry').addEventListener('submit', (e) => { const b = e.target.querySelector('[type="submit"]'); setTimeout(() => { b.disabled = true; }, 0); });
            })();
        </script>
    @endif
</x-layouts.panel>
