{{-- M26.04 The age on "আমার সম্মতি" (batch 49): what the person said, "I am 18 now", the guardian that is missing, and how a guardian asks for the data or the deletion (a person does that). Needs $user, $guardian. Added by hand. --}}
@php
    use App\Modules\Privacy\Support\Age;
    use App\Modules\SmsPurchases\Support\SmsPurchaseSettings;
    use App\Support\Display;
    $support = SmsPurchaseSettings::get('support_mobile');
@endphp
<div id="age" class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
    <h2 class="font-bold text-gray-900">{{ __('consents.age.title') }}</h2>
    @if ($user->is_minor)
        <p class="mt-2 text-sm text-gray-700">{{ __('consents.age.is_minor') }}</p>
        @if ($guardianNeeded)
            <p class="mt-2 text-sm text-amber-900">{{ __('consents.age.guardian_missing') }} <a href="{{ route('account.ask.show') }}" class="font-medium underline">{{ __('consents.age.guardian_give') }}</a></p>
        @endif
        <details class="mt-3" @if ($errors->hasAny(['am_18', 'accept_own'])) open @endif>
            <summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('consents.age.now_18') }}</summary>
            <form method="POST" action="{{ route('account.consents.came_of_age') }}" class="mt-2 space-y-2" novalidate>
                @csrf
                <p class="text-sm text-gray-600">{{ __('consents.age.now_18_help') }}</p>
                @foreach (['am_18' => __('consents.age.am_18'), 'accept_own' => __('consents.accept_label')] as $box => $label)
                    <label class="flex items-start gap-2 text-sm text-gray-900"><input type="checkbox" name="{{ $box }}" value="1" class="mt-0.5 h-4 w-4 shrink-0 rounded border-gray-300 text-emerald-600"> <span>{{ $label }}</span></label>
                    @error($box)<p class="error">{{ $message }}</p>@enderror
                @endforeach
                <button type="submit" class="btn-primary h-10 justify-center px-4">{{ __('consents.age.now_18_button') }}</button>
            </form>
        </details>
        <h3 class="mt-4 text-sm font-semibold text-gray-900">{{ __('consents.age.guardian_asks_title') }}</h3>
        <p class="mt-1 text-sm text-gray-700">{{ __('consents.age.guardian_asks') }} <a href="{{ route('site.contact') }}" class="text-emerald-700 underline">{{ __('consents.age.guardian_asks_link') }}</a>@if (filled($support)) · {{ __('consents.age.support_mobile', ['mobile' => Display::digits($support)]) }}@endif</p>
    @elseif (Age::asked($user))
        <p class="mt-2 text-sm text-gray-700">{{ __('consents.age.is_grown') }}</p>
    @else
        <p class="mt-2 text-sm text-gray-700">{{ __('consents.age.not_asked') }} <a href="{{ route('account.ask.show') }}" class="font-medium text-emerald-700 underline">{{ __('consents.age.answer') }}</a></p>
    @endif
</div>
