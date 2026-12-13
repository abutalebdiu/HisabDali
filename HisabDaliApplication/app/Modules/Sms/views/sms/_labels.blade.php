{{--
    M22.06 Small helpers shared by the SMS pages: the purpose and status
    labels, and the error text. Written by hand. Use with @include and
    'what' => purpose|status|error, 'value' => ….
--}}
@if ($what === 'purpose')
    {{ \Illuminate\Support\Facades\Lang::has('sms.options.purpose.'.$value) ? __('sms.options.purpose.'.$value) : __('sms.other_purpose').' ('.$value.')' }}
@elseif ($what === 'status')
    <span @class([
        'inline-block rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap',
        'bg-emerald-100 text-emerald-800' => $value === 'delivered',
        'bg-sky-100 text-sky-800' => $value === 'sent',
        'bg-gray-100 text-gray-700' => $value === 'queued',
        'bg-rose-100 text-rose-800' => $value === 'failed',
        'bg-amber-100 text-amber-800' => $value === 'no_balance',
    ])>{{ __('sms.options.status.'.$value) }}</span>
@elseif ($what === 'error')
    {{ \Illuminate\Support\Facades\Lang::has('sms.errors.'.$value) ? __('sms.errors.'.$value) : $value }}
@endif
