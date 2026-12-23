{{--
    M10.05 Send now, step 1 "কাকে পাঠাবেন" (SRS R1 Part 7 §7.1 party_ids[],
    template_key). Written by hand. Customers who owe, oldest due first;
    those who can't get an SMS are shown but not ticked. Next: the cost
    preview (MSG-M10.05-03).
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Modules\Parties\Support\ManualReminder;
    use App\Support\Display;
    $sent = \App\Support\TickBox::sent('party_ids');
    $old = \App\Support\TickBox::picked('party_ids', $picked);
@endphp

<x-layouts.panel :title="__('parties.reminder.send_now')">
    <a href="{{ route('panel.parties.reminders') }}" class="btn-link !px-0">← {{ __('parties.reminder.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1">{{ __('parties.reminder.send_now') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('parties.reminder.pick_intro') }}</p>

    <form method="POST" action="{{ route('panel.parties.reminder_preview') }}" class="space-y-4">
        @csrf
        <section class="card">
            <x-form.select name="template_key" :label="__('parties.reminder.fields.template_key')" :value="old('template_key', 'dues_reminder')"
                :options="collect(ManualReminder::TEMPLATES)->mapWithKeys(fn ($k) => [$k => __('parties.reminder.templates.'.$k)])->all()" required />
        </section>

        <section class="card">
            <div class="flex items-center justify-between gap-2">
                <h2 class="font-semibold">{{ __('parties.reminder.fields.party_ids') }}</h2>
                <label class="text-sm inline-flex items-center gap-1.5"><input type="checkbox" class="h-4 w-4 rounded border-gray-300" data-all> {{ __('parties.reminder.tick_all') }}</label>
            </div>
            @error('party_ids')<p class="error">{{ $message }}</p>@enderror
            @error('party_ids.*')<p class="error">{{ $message }}</p>@enderror

            @if ($rows === [] && $extra->isEmpty())
                <p class="text-sm text-gray-500 mt-2">{{ __('parties.dues_age.none') }}</p>
            @else
                {{ \App\Support\TickBox::mark('party_ids') }}
                <ul class="mt-3 divide-y divide-gray-100">
                    @foreach ($rows as $r)
                        @php $p = $parties->get($r['party_id']); $can = $p && $p->canGetSms(); @endphp
                        <li class="py-2">
                            <label class="flex items-start gap-3 cursor-pointer">
                                <input type="checkbox" name="party_ids[]" value="{{ $r['party_id'] }}" class="mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600" data-party
                                       @checked(! $sent && $old === [] ? $can : in_array($r['party_id'], $old, true))>
                                <span class="min-w-0 flex-1">
                                    <span class="flex justify-between gap-2"><span class="font-medium">{{ $r['party_name'] }}</span><span class="font-semibold text-emerald-700">{{ Money::show($r['due']) }}</span></span>
                                    <span class="block text-xs text-gray-500">
                                        {{ __('parties.credit.age', ['days' => Display::number($r['oldest_age'] ?? 0)]) }}
                                        @unless ($can) · {{ ! $p?->mobile ? __('parties.reminder.skip.no_mobile', ['name' => $r['party_name']]) : __('parties.reminder.skip.opt_out', ['name' => $r['party_name']]) }} @endunless
                                    </span>
                                </span>
                            </label>
                        </li>
                    @endforeach
                    @foreach ($extra as $p)
                        <li class="py-2">
                            <label class="flex items-start gap-3 cursor-pointer">
                                <input type="checkbox" name="party_ids[]" value="{{ $p->id }}" class="mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600" data-party @checked(! $sent || in_array((string) $p->id, $old, true))>
                                <span class="font-medium">{{ $p->name }}</span>
                            </label>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <div class="flex flex-wrap gap-2">
            <button class="btn-primary">{{ __('parties.reminder.see_cost') }}</button>
            <a href="{{ route('panel.parties.reminders') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>

    <script>
        document.querySelector('[data-all]')?.addEventListener('change', (e) => {
            document.querySelectorAll('[data-party]').forEach((box) => { box.checked = e.target.checked; });
        });
    </script>
</x-layouts.panel>
