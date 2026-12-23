{{--
    M80.13 The verified mark (/account/verify): how far it is, and the form. What was sent is never shown again, only the last
    four digits of the NID while it waits. Needs $check (?IdentityCheck), $whyNot (?IdentityException), $asked (sure to take it back?).
    Added by hand (batch 22).
--}}
@php
    use App\Modules\Classifieds\Support\AdSettings; use App\Modules\IdentityChecks\Models\IdentityPaper; use App\Modules\IdentityChecks\Support\IdentitySettings; use App\Support\Display;
    $box = 'rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6';
    $day = fn ($at) => $at ? Display::date($at->copy()->timezone('Asia/Dhaka')) : '';
    $open = $check !== null && ($check->isWaiting() || $check->isVerified());
    $days = ['verified' => Display::number(IdentitySettings::get('keep_verified_days')), 'refused' => Display::number(IdentitySettings::get('keep_refused_days'))];
@endphp
<x-layouts.site :title="__('identity_checks.link.title')">
    @include('site.partials.page-head', ['heading' => __('identity_checks.link.title'), 'intro' => __('identity_checks.page.intro'.(AdSettings::get('verified_lift_hours') > 0 ? '' : '_no_lift')), 'parent' => [__('account.menu'), route('account.home')]])
    <section class="mx-auto max-w-3xl space-y-5 px-4 py-8">
        @error('identity')<p class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert">{{ $message }}</p>@enderror

        @if ($check !== null)
            <div class="{{ $box }}">
                <h2 class="text-lg font-bold text-gray-900">{{ __('identity_checks.page.'.$check->state.'_title') }}</h2>
                @if ($check->isWaiting())
                    <p class="mt-2 text-gray-700">{{ __('identity_checks.page.waiting', ['date' => $day($check->sent_at), 'number' => $check->number, 'hours' => Display::number(IdentitySettings::get('answer_hours')), 'last4' => Display::digits((string) $check->nid_last4)]) }}</p>
                @elseif ($check->isVerified())
                    <p class="mt-2 text-gray-700">{{ __('identity_checks.page.verified', ['date' => $day($check->decided_at)]) }}@include('identity_checks::partials.mark')</p>
                    <p class="mt-2 text-sm text-gray-600">{{ $check->purge_on === null ? __('identity_checks.page.pictures_gone') : __('identity_checks.page.pictures_go', ['date' => Display::date($check->purge_on)]) }}</p>
                    <p class="mt-2 text-sm text-gray-600">{{ __('identity_checks.page.changes') }}</p>
                @else
                    <p class="mt-2 text-gray-700">{{ __('identity_checks.page.why', ['why' => $check->reasonLabel()]) }}@if ($check->note) {{ $check->note }}@endif</p>
                    @if ($check->reason === 'nid_used')
                        <p class="mt-2 text-gray-700">{{ __('identity_checks.page.nid_used') }}</p>
                        <p class="mt-3 flex flex-wrap gap-2"><a href="{{ route('site.contact') }}" class="btn-secondary">{{ __('identity_checks.page.contact') }}</a></p>
                    @elseif (is_string($help = __('identity_checks.page.help')[$check->reason] ?? null))
                        <p class="mt-2 text-gray-700">{{ $help }}</p>
                    @endif
                    @if ($check->purge_on)<p class="mt-2 text-sm text-gray-600">{{ __('identity_checks.page.all_goes', ['date' => Display::date($check->purge_on)]) }}</p>@endif
                @endif

                @if ($open)
                    <div id="take_back" class="mt-4 border-t border-gray-100 pt-4">
                        @if ($asked)
                            <form method="POST" action="{{ route('account.verify.take_back') }}" class="rounded-xl bg-rose-50 p-4 text-sm text-rose-900">
                                @csrf
                                @method('DELETE')
                                <p>{{ __('identity_checks.page.take_back_sure') }}</p>
                                <div class="mt-3 flex flex-wrap gap-2"><button type="submit" class="btn-danger">{{ __('identity_checks.page.take_back_yes') }}</button><a href="{{ route('account.verify') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
                            </form>
                        @else
                            <a href="{{ route('account.verify', ['take_back' => 1]) }}#take_back" class="text-sm font-medium text-gray-600 underline hover:text-rose-700">{{ __('identity_checks.page.take_back_'.$check->state) }}</a>
                        @endif
                    </div>
                @endif
            </div>
        @endif

        @if (! $open && $whyNot !== null)
            <div class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $whyNot->userMessage() }}
                @if ($whyNot->key === 'mobile')<a href="{{ route('mobile.prove') }}" class="mt-1 block font-semibold underline">{{ __('identity_checks.page.prove') }}</a>@endif</div>
        @endif

        @if (! $open && $whyNot === null)
            <form id="identity_form" method="POST" action="{{ route('account.verify.send') }}" enctype="multipart/form-data" class="space-y-5" novalidate>
                @csrf
                <div class="{{ $box }} space-y-4">
                    <h2 class="text-lg font-bold text-gray-900">{{ __('identity_checks.page.form') }}</h2>
                    @if ($errors->any())<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="alert">{{ __('identity_checks.page.again') }}</p>@endif
                    <x-form.text name="name" :label="__('identity_checks.fields.name')" :help="__('identity_checks.page.name_help')" maxlength="100" autocomplete="name" required />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form.text name="nid_no" :label="__('identity_checks.fields.nid')" :help="__('identity_checks.page.nid_help')" inputmode="numeric" autocomplete="off" maxlength="25" required />
                        <x-form.date name="birth_date" :label="__('identity_checks.fields.birth_date')" autocomplete="bday" required />
                    </div>
                </div>
                <div class="{{ $box }} space-y-4">
                    <h2 class="text-lg font-bold text-gray-900">{{ __('identity_checks.page.pictures') }}</h2>
                    <p class="text-sm text-gray-600">{{ __('identity_checks.page.pictures_help', ['mb' => Display::number(intdiv((int) IdentitySettings::get('photo_kb'), 1024))]) }}</p>
                    @foreach (IdentityPaper::KINDS as $kind)
                        <div>
                            <label for="paper_{{ $kind }}" class="label">{{ __('identity_checks.papers.'.$kind) }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></label>
                            <input type="file" id="paper_{{ $kind }}" name="papers[{{ $kind }}]" accept="image/jpeg,image/png,image/webp" class="block w-full text-sm" @error('papers.'.$kind) aria-invalid="true" aria-describedby="paper_{{ $kind }}_error" @enderror>
                            @error('papers.'.$kind)<p id="paper_{{ $kind }}_error" class="error">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                <div class="{{ $box }}">
                    <h2 class="text-lg font-bold text-gray-900">{{ __('identity_checks.page.keep_title') }}</h2>
                    <ul class="mt-3 list-disc space-y-2 pl-5 text-sm text-gray-700">
                        @foreach (__('identity_checks.page.keep', $days) as $line)<li>{{ $line }}</li>@endforeach
                    </ul>
                    <x-form.checkbox name="agree" :label="__('identity_checks.fields.agree')" />
                    <button type="submit" class="btn-primary mt-4 h-11 px-6">{{ __('identity_checks.page.send') }}</button>
                </div>
            </form>
            {{-- A phone's picture is made smaller before it is sent, to spare the line. Without this script it goes as it is. --}}
            <script>
                (() => {
                    if (! window.createImageBitmap || ! window.DataTransfer) return;
                    const side = {{ (int) IdentitySettings::get('photo_side') }};
                    document.querySelectorAll('#identity_form input[type=file]').forEach((input) => input.addEventListener('change', async () => {
                        const file = input.files[0];
                        if (! file || file.size < 700000) return;
                        try {
                            const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
                            const scale = Math.min(1, side / Math.max(bitmap.width, bitmap.height));
                            const canvas = document.createElement('canvas');
                            canvas.width = Math.round(bitmap.width * scale);
                            canvas.height = Math.round(bitmap.height * scale);
                            canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                            const blob = await new Promise((done) => canvas.toBlob(done, 'image/jpeg', 0.88));
                            if (! blob || blob.size >= file.size || input.files[0] !== file) return;
                            const files = new DataTransfer();
                            files.items.add(new File([blob], 'picture.jpg', { type: 'image/jpeg' }));
                            input.files = files.files;
                        } catch (e) { /* The picture goes as it is. */ }
                    }));
                })();
            </script>
        @endif
    </section>
</x-layouts.site>
