{{-- M80.02 The rules a poster agrees to, with their number and date. Added by hand (batch 19). --}}
@php use App\Modules\Classifieds\Support\AdSettings; use App\Support\Display; @endphp
<ol class="list-decimal space-y-1 pl-5 text-sm text-gray-700">
    @foreach (AdSettings::rules() as $rule)<li>{{ $rule }}</li>@endforeach
</ol>
<p class="mt-3 text-xs text-gray-500">{{ __('classifieds.rules.version', ['version' => Display::number((int) AdSettings::get('rules_version')), 'date' => Display::date(AdSettings::rulesOn())]) }}</p>
