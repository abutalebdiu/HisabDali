{{-- M02.02 What came of the SMS of an invitation, and its words to copy and send by hand. Needs $membership (invited). Added by hand (batch 49). --}}
@php
    use App\Modules\Staff\Support\InviteSms;
    use App\Support\Display;
    $lastSms = InviteSms::last($membership);
@endphp
<div>
    @if ($lastSms)
        <p class="mb-2 text-sm text-gray-700">{{ __('staff.sms.last', ['state' => __('sms.options.status.'.$lastSms->status), 'date' => Display::date(($lastSms->sent_at ?? $lastSms->created_at)->copy()->timezone('Asia/Dhaka'))]) }}</p>
    @endif
    <label for="invite_words" class="label">{{ __('staff.sms.copy_label') }}</label>
    <textarea id="invite_words" class="input text-sm" rows="4" readonly>{{ InviteSms::of(\App\Support\Access\CurrentBusiness::get(), $membership) }}</textarea>
    <button type="button" class="btn-secondary mt-2" id="invite_copy" hidden>{{ __('staff.sms.copy') }}</button>
    <script>
        document.addEventListener('DOMContentLoaded', () => { const button = document.getElementById('invite_copy'), box = document.getElementById('invite_words'); if (! navigator.clipboard) return; button.hidden = false;
            button.addEventListener('click', () => navigator.clipboard.writeText(box.value).then(() => { button.textContent = @js(__('staff.sms.copied')); }).catch(() => box.select())); });
    </script>
</div>
