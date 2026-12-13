{{--
    M24.12 Sender ID for the business (panel). Added by hand: the business's
    applications with status and the reason of a rejection, and the
    application form (sender name and 1 to 5 papers) while none is open.
--}}
@php
    use App\Support\Display;
@endphp

<x-layouts.panel :title="__('sms_sender_ids.title')">
    @if (Route::has('panel.sms_purchases.index'))
        <a href="{{ route('panel.sms_purchases.index') }}" class="btn-link !px-0">← {{ __('sms_purchases.title') }}</a>
    @endif
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('sms_sender_ids.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('sms_sender_ids.panel_intro') }}</p>

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card h-fit">
            @if ($applications->isEmpty())
                <p class="text-sm text-gray-600">{{ __('sms_sender_ids.panel_empty') }}</p>
            @else
                <ul class="divide-y divide-gray-100">
                    @foreach ($applications as $application)
                        <li class="py-3">
                            <div class="flex items-center justify-between gap-3">
                                <span class="font-mono font-medium">{{ $application->sender_id }}</span>
                                @include('sms_packs::sms_sender_ids._status', ['status' => $application->status])
                            </div>
                            <p class="text-xs text-gray-500 mt-0.5">{{ Display::date($application->created_at) }} · {{ __('sms_sender_ids.fields.documents') }}: {{ Display::number(count($application->documents ?? [])) }}</p>
                            @if ($application->reject_reason)
                                <p class="text-sm text-rose-700 mt-1">{{ __('sms_sender_ids.fields.reject_reason') }}: {{ $application->reject_reason }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @allowed('core.billing.sms.create')
        <section class="card h-fit">
            <h2 class="font-semibold mb-3">{{ __('sms_sender_ids.apply_title') }}</h2>
            @if ($open)
                <p class="rounded-lg bg-gray-50 px-4 py-3 text-sm text-gray-700">{{ __('sms_sender_ids.open_note') }}</p>
            @else
                <form method="POST" action="{{ route('panel.sms_sender_ids.store') }}" enctype="multipart/form-data" class="space-y-4" novalidate>
                    @csrf
                    <x-form.text name="sender_id" :label="__('sms_sender_ids.fields.sender_id')" required maxlength="11" :help="__('sms_sender_ids.help.sender_id')" />
                    <div>
                        <label for="documents" class="label">{{ __('sms_sender_ids.fields.documents') }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></label>
                        <input type="file" id="documents" name="documents[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="block w-full text-sm" @error('documents') aria-invalid="true" @enderror>
                        <p class="text-xs text-gray-500 mt-1">{{ __('sms_sender_ids.help.documents') }}</p>
                        @error('documents')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                        @error('documents.*')<p class="text-sm text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <button type="submit" class="btn-primary">{{ __('sms_sender_ids.apply_button') }}</button>
                </form>
            @endif
        </section>
        @endallowed
    </div>
</x-layouts.panel>
