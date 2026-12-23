{{-- M81.10 One paper on /panel/service_checks: how it stands, and the form to send it. The errors of each form have the bag of its kind. Needs $kind, $papers, $needed, $help, $may, $t, $day; also $mark (brings a mark of its own), $about (words on the one that passed). Added by hand (batch 23). --}}
@php
    use App\Modules\ServiceProviders\Models\ProviderPaper; use App\Modules\ServiceProviders\Support\ProviderChecks; use App\Modules\ServiceProviders\Support\ProviderRules; use App\Support\Display;
    $now = $papers[$kind]['now']; $passed = $papers[$kind]['passed']; $isPhoto = in_array($kind, ProviderPaper::PHOTOS, true); $bag = $errors->getBag($kind);
    $state = $now?->state ?? 'none';
    if ($kind === ProviderPaper::POLICE && $state === ProviderPaper::PASSED && ! ProviderChecks::policeGood($now)) { $state = 'too_old'; }
@endphp
<h2 class="flex flex-wrap items-center gap-2 font-semibold">{{ $t('papers.'.$kind) }} @include('service_providers::partials.check_state', ['state' => $state])</h2>
<p class="mt-1 text-xs text-gray-500">{{ $needed ? $t('needed') : $t('optional') }}@if ($mark ?? false). {{ $t('brings_mark') }}@endif</p>
<p class="mt-2 text-sm text-gray-700">{{ $help }}</p>
@if ($about ?? null)<p class="mt-2 text-sm text-gray-900">{{ $about }}</p>@endif
@if ($passed)<p class="mt-1 text-sm text-gray-600">{{ $t('passed_on', ['date' => $day($passed->decided_at)]) }}@if (! $isPhoto) {{ $passed->file_path === null ? $t('picture_gone') : ($passed->purge_on ? $t('picture_goes', ['date' => Display::date($passed->purge_on)]) : '') }}@endif</p>@endif
@if ($now && $now->state === ProviderPaper::REFUSED)
    <p class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-900">{{ $t('refused_why', ['why' => $t('reasons.'.$now->reason)]) }} {{ $now->note }}</p>
@endif
@if ($isPhoto && $may)
    <div class="mt-3 flex flex-wrap gap-3">@foreach (array_filter([$passed, $now?->state === ProviderPaper::WAITING ? $now : null]) as $one)<img src="{{ route('panel.service_checks.photo', $one->state) }}?{{ $one->id }}" alt="{{ $t('papers.'.$kind) }}" class="h-32 w-32 rounded-xl object-cover">@endforeach</div>
@endif
@if ($now?->state === ProviderPaper::WAITING)
    <p class="mt-2 text-sm text-gray-600">{{ $t('sent_on', ['date' => $day($now->sent_at)]) }}</p>
    @if ($may)<form method="POST" action="{{ route('panel.service_checks.take_back', $kind) }}" class="mt-2">@csrf @method('DELETE')<button type="submit" class="text-sm font-medium text-rose-700 underline">{{ $t('take_back') }}</button></form>@endif
@endif
@if ($may)
    <details class="mt-3" @if ($bag->isNotEmpty() || ($needed && in_array($state, ['none', 'refused', 'too_old'], true))) open @endif>
        <summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ $t($now === null ? 'send' : 'send_new') }}</summary>
        <form method="POST" action="{{ route('panel.service_checks.send', $kind) }}" enctype="multipart/form-data" class="mt-3 space-y-3" novalidate>
            @csrf
            <div>
                <label for="picture_{{ $kind }}" class="label">{{ $t('fields.picture') }} <span class="text-red-600">*</span></label>
                <input type="file" id="picture_{{ $kind }}" name="picture" accept="image/jpeg,image/png,image/webp" @if ($kind === ProviderPaper::FACE) capture="user" @endif class="block w-full text-sm">
                <p class="help">{{ $t('picture_help', ['mb' => Display::number(intdiv((int) ProviderRules::get('photo_kb'), 1024))]) }}</p>
                @if ($bag->has('picture'))<p class="error" role="alert">{{ $bag->first('picture') }}</p>@endif
            </div>
            @unless ($isPhoto)
                <div>
                    <label for="number_{{ $kind }}" class="label">{{ $t('fields.number') }} <span class="text-red-600">*</span></label>
                    <input type="text" id="number_{{ $kind }}" name="number" value="" maxlength="60" autocomplete="off" class="input">
                    @if ($bag->has('number'))<p class="error" role="alert">{{ $bag->first('number') }}</p>@endif
                </div>
            @endunless
            @if ($kind === ProviderPaper::POLICE)
                <div>
                    <label for="issued_on" class="label">{{ $t('fields.issued_on') }} <span class="text-red-600">*</span></label>
                    <input type="date" id="issued_on" name="issued_on" value="{{ old('issued_on') }}" max="{{ now('Asia/Dhaka')->toDateString() }}" class="input">
                    @if ($bag->has('issued_on'))<p class="error" role="alert">{{ $bag->first('issued_on') }}</p>@endif
                </div>
            @endif
            <button type="submit" class="btn-primary h-11">{{ $t('send') }}</button>
        </form>
    </details>
@endif
