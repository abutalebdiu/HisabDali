{{-- M46.03 A proof that waits: what the customer said, words to send to him, take it back. Needs $proof, $job, $business (name). Added by hand (batch 29). --}}
@php use App\Modules\PressProofs\Support\Proofs; use App\Modules\PressRates\Support\PressSettings; $key = (string) $proof->getKey(); $box = 'text_'.$key; @endphp
<div class="mt-2 grid gap-3 sm:grid-cols-2">
    <form method="POST" action="{{ route('panel.press_proofs.answer', $proof) }}" class="space-y-2 rounded-lg border border-emerald-200 p-3" novalidate>@csrf<input type="hidden" name="state" value="agreed">
        <x-form.text name="answer_by" :id="'by_'.$key" :label="__('press_proofs.fields.answer_by')" maxlength="100" required /><x-form.text type="date" name="answered_on" :id="'on_'.$key" :label="__('press_proofs.fields.answered_on')" :value="PressSettings::today()" required />
        <button type="submit" class="btn-primary w-full justify-center">{{ __('press_proofs.agreed') }}</button></form>
    <form method="POST" action="{{ route('panel.press_proofs.answer', $proof) }}" class="space-y-2 rounded-lg border border-amber-200 p-3" novalidate>@csrf<input type="hidden" name="state" value="change"><input type="hidden" name="answered_on" value="{{ PressSettings::today() }}">
        <x-form.textarea name="answer" :id="'what_'.$key" rows="3" :label="__('press_proofs.fields.change')" maxlength="500" required />
        <button type="submit" class="btn-secondary w-full justify-center">{{ __('press_proofs.change') }}</button></form>
</div>
<details class="mt-2"><summary class="cursor-pointer text-sm text-emerald-800 underline">{{ __('press_proofs.message.title') }}</summary>
    <textarea id="{{ $box }}" readonly rows="4" class="input mt-2 text-sm" aria-label="{{ __('press_proofs.message.title') }}">{{ Proofs::message($proof, $job, $business) }}</textarea>
    <button type="button" hidden data-copy="{{ $box }}" data-done="{{ __('press_proofs.message.copied') }}" class="btn-secondary mt-1">{{ __('press_proofs.message.copy') }}</button><p class="help">{{ __('press_proofs.message.help') }}</p></details>
@once
<script>
    document.addEventListener('DOMContentLoaded', () => navigator.clipboard && document.querySelectorAll('button[data-copy]').forEach((b) => { const t = document.getElementById(b.dataset.copy); b.hidden = false; b.addEventListener('click', () => navigator.clipboard.writeText(t.value).then(() => { b.textContent = b.dataset.done; }).catch(() => t.select())); }));
</script>
@endonce
