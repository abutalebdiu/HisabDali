{{-- M80.17 Who pays when the AI is asked: one line, or a choice. Needs $payers (AdPayers::choices). Added by hand (batch 48). --}}
@if (count($payers) === 1)
    <p class="mt-3">{{ __('ad_writer.payer.title') }}: <span class="font-medium">{{ reset($payers) }}</span></p>
    <input type="hidden" name="ai_payer" value="{{ array_key_first($payers) }}">
@else
    <fieldset class="mt-3">
        <legend class="label">{{ __('ad_writer.payer.title') }}</legend>
        @foreach ($payers as $key => $words)
            <label class="mt-1 flex items-start gap-2"><input type="radio" name="ai_payer" value="{{ $key }}" @checked($loop->first) class="mt-1 h-4 w-4 accent-violet-700"> <span>{{ $words }}</span></label>
        @endforeach
    </fieldset>
@endif
