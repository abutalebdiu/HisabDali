{{-- M13.19 What stands above every sheet: a proposal, and whether a scholar has looked at the method. $checked: null, or name and day. Added by hand (batch 26). --}}
@php use App\Modules\Zakat\Support\Paper; use App\Modules\Zakat\Support\ZakatSettings; $words = ZakatSettings::all()['words']; @endphp
<div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900" role="note">
    <p class="font-medium">{{ Paper::method($checked) }}</p>
    @if (filled($words))<p class="mt-1 whitespace-pre-line">{{ $words }}</p>@endif
    <p class="mt-1 text-xs">{{ __('zakat.method.scope') }}</p>
    <p class="mt-1 text-xs">{{ __('zakat.method.source') }}</p>
</div>
