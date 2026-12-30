{{-- M81.16 The words of a contract: who it is between, and that HisabDali is no party of it. A draft until a lawyer has read them. Added by hand (batch 48). --}}
<ul class="list-disc space-y-1 pl-5 text-sm text-gray-700">@foreach ((array) __('service_contracts.text.lines') as $line)<li>{{ $line }}</li>@endforeach</ul>
<p class="mt-2 text-xs text-amber-800">{{ __('service_contracts.text.draft') }}</p>
