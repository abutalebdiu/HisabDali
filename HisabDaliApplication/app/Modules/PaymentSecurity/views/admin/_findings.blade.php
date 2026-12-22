{{-- M26.09 What one run found, what is not right first, each with how to put it right. Needs $run. Added by hand (batch 16). --}}
@php use App\Modules\PaymentSecurity\Support\Report; @endphp
<ul class="divide-y divide-gray-100">
    @foreach ($run->sorted() as $f)
        <li class="py-3 text-sm">
            <p class="flex flex-wrap items-center gap-2">
                <span @class(['rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset', 'bg-emerald-50 text-emerald-800 ring-emerald-200' => $f['ok'], 'bg-red-50 text-red-800 ring-red-200' => ! $f['ok'] && $f['must'], 'bg-amber-50 text-amber-800 ring-amber-200' => ! $f['ok'] && ! $f['must']])>{{ __('payment_security.state.'.($f['ok'] ? 'ok' : ($f['must'] ? 'must' : 'should'))) }}</span>
                <span class="font-medium text-gray-900">{{ Report::words($f, 'title') }}</span>
            </p>
            @unless ($f['ok'])
                <p class="mt-1 break-words text-gray-700">{{ Report::words($f, 'bad') }}</p>
                <p class="mt-1 break-words text-gray-600">{{ __('payment_security.how') }} {{ Report::words($f, 'fix') }}</p>
            @endunless
        </li>
    @endforeach
</ul>
