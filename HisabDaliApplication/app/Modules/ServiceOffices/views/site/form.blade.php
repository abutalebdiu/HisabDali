{{-- M81.16 The form of an office: new, or its details with paper and closing. Needs $office, $people (user id => name) and $businesses (id => name). Added by hand (batch 48). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceOffices\Models\ServiceOffice; use App\Support\Display;
    $new = ! $office->exists; $t = fn (string $k, array $v = []) => __('service_offices.form.'.$k, $v); $f = fn (string $k) => __('service_offices.fields.'.$k);
    $box = 'mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm'; $above = $office->approval_above_paisa;
@endphp
<x-layouts.market :title="$t($new ? 'create' : 'edit')" active="services" :sample="false">
    <div class="mx-auto max-w-2xl">
        @if ($new)
            <nav class="text-sm text-gray-500"><a href="{{ route('account.service_offices.index') }}" class="hover:text-teal-700">← {{ __('service_offices.back') }}</a></nav>
            <h1 class="mt-2 text-2xl font-bold text-gray-900">{{ $t('create') }}</h1>
            @include('service_offices::partials.said')
        @else
            @include('service_offices::partials.head', ['here' => 'edit'])
        @endif
        <form method="POST" action="{{ $new ? route('account.service_offices.store') : route('account.service_offices.update', $office) }}" class="{{ $box }} space-y-5" novalidate>
            @csrf
            @unless ($new) @method('PUT') @endunless
            <x-form.text name="name" :label="$f('name')" :value="$office->name" required maxlength="120" :help="$t('name_help')" class="h-12" />
            <x-form.select name="kind" :label="$f('kind')" :value="$office->kind" required :options="collect(ServiceOffice::KINDS)->mapWithKeys(fn ($k) => [$k => __('service_offices.kinds.'.$k)])->all()" class="h-12" />
            <fieldset>
                <legend class="label">{{ $f('approval') }}</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach (['always', 'above'] as $way)
                        <label class="flex min-h-12 cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2 text-sm has-checked:border-teal-600 has-checked:bg-teal-50"><input type="radio" name="approval" value="{{ $way }}" @checked(old('approval', $above === null ? 'always' : 'above') === $way) class="h-4 w-4 accent-teal-600"> <span class="font-medium text-gray-900">{{ $t($way) }}</span></label>
                    @endforeach
                </div>
                <p class="help">{{ $t('approval_help') }}</p>
                @error('approval')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            <x-form.number name="approval_above" :label="$f('approval_above')" :value="$above === null ? null : preg_replace('/\.00$/', '', Money::toTaka($above))" class="h-12" />
            <x-form.text name="registration_no" :label="$f('registration_no')" :value="$office->registration_no" maxlength="60" :help="$t('optional')" class="h-12" />
            <x-form.text name="bin" :label="$f('bin')" :value="$office->bin" maxlength="20" inputmode="numeric" :help="$t('bin_help')" class="h-12" />
            @unless ($new)
                <x-form.select name="contact_user_id" :label="$f('contact_user_id')" :value="$office->contact_user_id" :options="$people->all()" class="h-12" />
                @if ($businesses !== [])<x-form.select name="business_id" :label="$f('business_id')" :value="$office->business_id" :options="['' => $t('no_business')] + $businesses" :help="$t('business_help')" class="h-12" />@endif
            @endunless
            <button type="submit" class="btn-primary h-12 w-full text-base sm:w-auto">{{ $t('save') }}</button>
        </form>
        @unless ($new)
            <section class="{{ $box }}" id="paper">
                <h2 class="font-semibold text-gray-900">{{ $t('paper_title') }}</h2>
                <p class="mt-1 text-sm text-gray-700">{{ __('service_offices.papers.'.$office->paper_state) }}@if ($office->paper_reason): {{ __('service_offices.reasons.'.$office->paper_reason) }} {{ $office->paper_note }}@endif</p>
                @if ($office->paper_path)<p class="mt-1 text-sm"><a href="{{ route('account.service_offices.paper', $office) }}" target="_blank" rel="noopener" class="font-medium text-teal-700 hover:underline">{{ $t('paper_open') }}</a></p>@endif
                <p class="help">{{ $t('paper_help') }}</p>
                <form method="POST" action="{{ route('account.service_offices.paper.send', $office) }}" enctype="multipart/form-data" class="mt-3 space-y-3" novalidate>
                    @csrf
                    <div><label for="paper_file" class="label">{{ $f('paper') }}</label><input type="file" id="paper_file" name="paper" accept="image/jpeg,image/png,image/webp" class="input h-auto py-2">@error('paper')<p class="error">{{ $message }}</p>@enderror</div>
                    <button type="submit" class="btn-secondary h-12">{{ $t('paper_send') }}</button>
                </form>
            </section>
            @if ($office->state !== 'closed')
                <details class="{{ $box }}">
                    <summary class="cursor-pointer font-medium text-red-700">{{ $t('close_title') }}</summary>
                    <p class="mt-2 text-sm text-gray-600">{{ $t('close_help') }}</p>
                    <form method="POST" action="{{ route('account.service_offices.close', $office) }}" class="mt-3">@csrf<button type="submit" class="btn-danger h-12">{{ $t('close_sure') }}</button></form>
                </details>
            @endif
        @endunless
    </div>
</x-layouts.market>
