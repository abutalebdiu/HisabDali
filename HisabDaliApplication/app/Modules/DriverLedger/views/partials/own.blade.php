{{-- M38.06 Letting the driver see the own account: off, waiting, "is it him?", on, paused (another number of the account). Needs $driver, $access (DriverViews::of). Added by hand (batch 24). --}}
@php use App\Support\Access\Access; use App\Support\Display; $can = Access::allows('transport.collection.driver_view.manage'); $day = fn ($t) => Display::date($t->copy()->timezone('Asia/Dhaka')); $names = ['name' => $driver->displayName(), 'account' => $access['name'] ?? '—']; @endphp
<section class="card mb-3 text-sm" id="own" aria-labelledby="own-title">
    <h2 id="own-title" class="flex flex-wrap items-center gap-2 font-semibold">{{ __('driver_ledger.own.title') }} @include('driver_ledger::partials.chip', ['state' => $access['state']])</h2>
    @if ($access['state'] === 'off')
        <p class="mt-1 text-gray-700">{{ __('driver_ledger.own.off', $names) }}</p>
        @if ($access['last'])<p class="help">{{ __('driver_ledger.own.last', ['day' => $day($access['last']->closed_at), 'why' => __('driver_ledger.why.'.$access['last']->closed_why)]) }}</p>@endif
        @if ($can && ! $driver->isLeft())
            @if ($driver->party?->mobile)<form method="POST" action="{{ route('panel.driver_ledger.view.open', $driver) }}" class="mt-3">@csrf<button type="submit" class="btn-primary">{{ __('driver_ledger.own.open') }}</button></form>
            @else<p class="mt-2 text-amber-900">{{ __('driver_ledger.own.needs_mobile') }}</p>@endif
        @endif
    @else
        <p class="mt-1 text-gray-700">{{ __('driver_ledger.own.'.['waiting' => 'waiting', 'confirm' => 'confirm', 'open' => 'on', 'paused' => 'paused'][$access['state']], $names) }}</p>
        @if ($access['state'] === 'waiting' && $access['view']->link?->expires_at)<p class="help">{{ __('driver_ledger.own.until', ['day' => $day($access['view']->link->expires_at)]) }}</p>@endif
        <p class="help">{{ __('driver_ledger.own.help') }}</p>
        @if ($can)
            <div class="mt-3 flex flex-wrap gap-2">
                @if ($access['state'] === 'confirm')
                    @foreach (['1' => 'yes', '0' => 'no'] as $value => $key)
                        <form method="POST" action="{{ route('panel.driver_ledger.view.confirm', $driver) }}">@csrf<input type="hidden" name="view" value="{{ $access['view']->id }}"><input type="hidden" name="yes" value="{{ $value }}"><button type="submit" class="{{ $key === 'yes' ? 'btn-primary' : 'btn-secondary' }}">{{ __('driver_ledger.own.'.$key) }}</button></form>
                    @endforeach
                @else
                    @if ($access['state'] === 'paused')<form method="POST" action="{{ route('panel.driver_ledger.view.same', $driver) }}">@csrf<input type="hidden" name="view" value="{{ $access['view']->id }}"><button type="submit" class="btn-primary">{{ __('driver_ledger.own.same') }}</button></form>@endif
                    <form method="POST" action="{{ route('panel.driver_ledger.view.close', $driver) }}">@csrf @method('DELETE')<button type="submit" class="btn-secondary">{{ __('driver_ledger.own.close') }}</button></form>
                @endif
            </div>
        @endif
    @endif
</section>
