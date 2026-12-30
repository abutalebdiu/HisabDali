{{-- M81.16 The terms of a package or of a contract. Needs $terms (Contracts::terms or $c->terms). Added by hand (batch 48). --}}
<dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[11rem_1fr]">
    @foreach (App\Modules\ServicePlans\Support\ContractWords::terms($terms) as $key => $words)
        <dt class="text-gray-500">{{ __('service_contracts.terms.'.$key) }}</dt>
        <dd class="text-gray-900">@if (is_array($words))<ul class="list-disc pl-5">@foreach ($words as $line)<li>{{ $line }}</li>@endforeach</ul>@else<span class="whitespace-pre-line">{{ $words }}</span>@endif</dd>
    @endforeach
</dl>
