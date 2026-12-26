{{-- M36.05 One customer: why now, the message with its tone, what they promised. Added by hand (batch 15). --}}
@php
    use App\Modules\DuesAssist\Support\DuesAssistSettings;
    use App\Modules\DuesAssist\Support\DuesMessage;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp
<x-layouts.panel :title="$party->name">
    <a href="{{ route('panel.dues_first.index') }}" class="btn-link !px-0 text-sm">← {{ __('dues_assist.title') }}</a>
    <div class="flex flex-wrap items-start justify-between gap-3 mt-1 mb-4">
        <div>
            <h1 class="text-xl font-semibold">{{ $party->name }}</h1>
            <p class="text-lg font-semibold text-emerald-700">{{ Money::show($row['due']) }}</p>
            <p class="text-sm text-gray-600">{{ implode(' · ', $row['reasons']) }}</p>
        </div>
        <div class="flex gap-2">
            @if ($party->mobile)<a href="tel:{{ $party->mobile }}" class="btn-secondary">{{ __('dues_assist.call') }}</a>@endif
            @allowed('core.ledger.dues.view')<a href="{{ route('panel.dues.show', $party) }}" class="btn-secondary">{{ __('dues_assist.which') }}</a>@endallowed
        </div>
    </div>

    <section class="card mb-4 max-w-2xl" id="draft">
        <h2 class="font-semibold mb-2">{{ __('dues_assist.message') }}</h2>
        @if ($aiOn)
            @include('ai_credits::partials.buy_hint', ['feature' => DuesMessage::FEATURE])
        @endif
        <form method="POST" action="{{ route('panel.dues_first.draft', $party) }}" class="space-y-3 mb-4">
            @csrf
            <input type="hidden" name="client_request_id" value="{{ $requestId }}">
            <fieldset>
                <legend class="label">{{ __('dues_assist.fields.tone') }}</legend>
                <div class="flex flex-wrap gap-4 text-sm">
                    @foreach (DuesMessage::TONES as $key)
                        <label class="inline-flex items-center gap-1.5"><input type="radio" name="tone" value="{{ $key }}" @checked($tone === $key)> {{ __('dues_assist.tones.'.$key) }}</label>
                    @endforeach
                </div>
                @error('tone')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            @if ($aiOn)
                <x-form.text name="extra" :label="__('dues_assist.fields.extra')" :value="$draft['extra'] ?? null" :help="__('dues_assist.extra_help')" :maxlength="DuesAssistSettings::get('extra_chars')" />
            @endif
            <button type="submit" class="btn-secondary">{{ __($aiOn ? 'dues_assist.write_ai' : 'dues_assist.write_ready') }}</button>
        </form>

        @if ($draft !== null)
            <p class="text-xs text-gray-600 mb-1">{{ __('dues_assist.by.'.$draft['by']) }} @if (filled($draft['note'])){{ $draft['note'] }}@endif</p>
        @endif
        <form method="POST" action="{{ route('panel.dues_first.preview', $party) }}" class="space-y-3">
            @csrf
            <input type="hidden" name="due_seen" value="{{ $row['due'] }}">
            <x-form.textarea name="message" :label="__('dues_assist.fields.message')" :value="$message" :maxlength="DuesAssistSettings::get('chars')[1]" :help="__('dues_assist.message_help')" required />
            <div class="flex flex-wrap gap-2">
                @if ($canSms)
                    <button type="submit" class="btn-primary">{{ __('dues_assist.see_cost') }}</button>
                @endif
                <button type="button" class="btn-secondary" data-copy data-done="{{ __('dues_assist.copied') }}">{{ __('dues_assist.copy') }}</button>
            </div>
            @unless ($canSms)<p class="text-sm text-amber-800">{{ __('dues_assist.no_sms.'.($party->sms_opt_out ? 'opt_out' : 'no_mobile')) }}</p>@endunless
        </form>
    </section>

    <section class="card max-w-2xl">
        <h2 class="font-semibold mb-2">{{ __('dues_assist.promise.title') }}</h2>
        @if ($row['promise'] !== null && ! $row['promise']->exists)
            {{-- Batch 36 (M60.02): the collection day of a farmer's batch. --}}
            <p class="text-sm mb-2">{{ __('dues_assist.reasons.collect', ['date' => Display::date($row['promise']->promised_on)]) }}@if (Route::has('panel.farmer_credits.show') && \App\Support\Access\Access::allows('commerce.feed_shop.credit.view')) <a href="{{ route('panel.farmer_credits.show', $party) }}" class="btn-link">{{ __('ui.view') }}</a>@endif</p>
        @elseif ($row['promise'] !== null)
            <p class="text-sm mb-2">{{ __('dues_assist.promise.is', ['date' => Display::date($row['promise']->promised_on), 'amount' => $row['promise']->amount_paisa === null ? __('dues_assist.promise.all') : Money::show($row['promise']->amount_paisa)]) }}
                <b>{{ __('dues_assist.promise.states.'.$row['promise_state']) }}</b> {{ $row['promise']->note }}</p>
            <form method="POST" action="{{ route('panel.dues_first.promise_drop', $party) }}" class="mb-3">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-sm">{{ __('dues_assist.promise.drop') }}</button></form>
        @endif
        <form method="POST" action="{{ route('panel.dues_first.promise', $party) }}" class="grid gap-3 sm:grid-cols-3" novalidate>
            @csrf
            <x-form.date name="promised_on" :label="__('dues_assist.fields.promised_on')" required />
            <x-form.number name="amount" :label="__('dues_assist.fields.amount')" :help="__('dues_assist.promise.amount_help')" />
            <x-form.text name="note" :label="__('dues_assist.fields.note')" maxlength="200" />
            <div class="sm:col-span-3"><button type="submit" class="btn-secondary">{{ __('dues_assist.promise.save') }}</button></div>
        </form>
    </section>

    <script>
        document.querySelector('[data-copy]')?.addEventListener('click', async (e) => {
            const field = document.querySelector('textarea[name="message"]');
            try { await navigator.clipboard.writeText(field.value); } catch { field.select(); document.execCommand('copy'); }
            e.target.textContent = e.target.dataset.done;
        });
    </script>
</x-layouts.panel>
