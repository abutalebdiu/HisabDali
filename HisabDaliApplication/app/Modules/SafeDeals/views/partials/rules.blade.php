{{-- M80.18 How a safe deal works, in a few lines; a draft that a lawyer checks. Added by hand (batch 48). --}}
@php use App\Modules\SafeDeals\Support\SafeDealSettings; use App\Support\Display; @endphp
<ul class="list-disc space-y-1 pl-5 text-sm text-gray-700">
    @foreach (__('safe_deals.rules', ['hours' => Display::number((int) SafeDealSettings::get('look_hours'))]) as $line)<li>{{ $line }}</li>@endforeach
</ul>
<p class="mt-2 text-xs text-gray-500">{{ __('safe_deals.draft') }}</p>
