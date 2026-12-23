{{-- M13.19 Zakat (/panel/zakat): the sheets of the business, one's own, and the yearly reminders. Needs $business, $lists, $reminders, $today. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Zakat\Support\ZakatSettings;
    use App\Support\Access\Access;
    use App\Support\Display;

    $manage = Access::allows('core.ledger.zakat.manage');
@endphp
<x-layouts.panel :title="__('zakat.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('zakat.title') }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('zakat.intro') }}</p>
    @include('zakat::partials.method', ['checked' => ZakatSettings::checked()])

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ($lists as $kind => $rows)
            <section class="card" aria-labelledby="{{ $kind }}-title">
                <h2 id="{{ $kind }}-title" class="font-semibold">{{ __('zakat.kinds.'.$kind, ['name' => $business->name]) }}</h2>
                <p class="text-sm text-gray-600">{{ __('zakat.kind_help.'.$kind) }}</p>
                @if ($rows === [])
                    <p class="mt-2 text-sm text-gray-500">{{ __('zakat.none') }}</p>
                @else
                    <ul class="mt-2 divide-y divide-gray-100 text-sm">
                        @foreach ($rows as $r)
                            <li>
                                <a href="{{ route('panel.zakat.show', $r['sheet']) }}" class="block py-2 hover:bg-gray-50">
                                    <span class="flex items-baseline justify-between gap-3"><span class="font-medium">{{ Display::date($r['sheet']->on_day) }}</span>
                                        <span>{{ $r['due'] === null ? __('zakat.states.draft') : ($r['due'] > 0 ? Money::show($r['due']) : __('zakat.result.below')) }}</span></span>
                                    @if ($r['given'] > 0)<span class="text-xs text-gray-600">{{ __('zakat.result.given') }} {{ Money::show($r['given']) }}@if ($r['due'] !== null && $r['due'] > $r['given']) · {{ __('zakat.result.left') }} {{ Money::show($r['due'] - $r['given']) }}@endif</span>@endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($manage)
                    <form method="POST" action="{{ route('panel.zakat.store') }}" class="mt-3 flex flex-wrap items-end gap-3 border-t border-gray-100 pt-3">
                        @csrf
                        <input type="hidden" name="kind" value="{{ $kind }}">
                        <div><label for="on_day_{{ $kind }}" class="label">{{ __('zakat.fields.on_day') }}</label><input type="date" id="on_day_{{ $kind }}" name="on_day" value="{{ old('kind') === $kind ? old('on_day', $today) : $today }}" max="{{ $today }}" class="input" required></div>
                        <button type="submit" class="btn-primary">{{ __('zakat.start') }}</button>
                        <p class="help w-full">{{ __('zakat.start_help') }}</p>
                        @if (old('kind') === $kind)@error('on_day')<p class="error w-full">{{ $message }}</p>@enderror @endif
                    </form>
                @endif
            </section>
        @endforeach
    </div>

    <section id="reminders" class="card mt-4" aria-labelledby="reminders-title">
        <h2 id="reminders-title" class="font-semibold">{{ __('zakat.reminder.title') }}</h2>
        <p class="text-sm text-gray-600">{{ __('zakat.reminder.help', ['days' => Display::number(ZakatSettings::get('year_days'))]) }}</p>
        @foreach ($reminders as $r)
            <form method="POST" action="{{ route('panel.zakat.reminder') }}" class="mt-3 border-t border-gray-100 pt-3" novalidate>
                @csrf @method('PUT')
                <input type="hidden" name="kind" value="{{ $r['kind'] }}">
                <p class="text-sm"><strong>{{ __('zakat.kinds.'.$r['kind'], ['name' => $business->name]) }}:</strong> {{ $r['row'] ? __('zakat.reminder.on', ['day' => Display::date($r['row']->on_day)]) : __('zakat.reminder.off') }}</p>
                <div class="mt-1 flex flex-wrap items-end gap-2">
                    <div><label for="remind_{{ $r['kind'] }}" class="label">{{ __('zakat.fields.remind_on') }}</label><input type="date" id="remind_{{ $r['kind'] }}" name="remind_on" value="{{ $r['row']?->on_day->toDateString() ?? $r['offer'] }}" class="input"></div>
                    <button type="submit" class="btn-secondary">{{ __('zakat.reminder.set') }}</button>
                    @if ($r['row'])<button type="submit" name="off" value="1" class="btn-link">{{ __('zakat.reminder.stop') }}</button>@endif
                </div>
                @if (old('kind') === $r['kind'])@error('remind_on')<p class="error">{{ $message }}</p>@enderror @endif
            </form>
        @endforeach
    </section>
</x-layouts.panel>
