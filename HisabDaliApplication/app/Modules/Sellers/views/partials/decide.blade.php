{{-- The admin's decision with its reason. Needs $action (URL), $decisions and $lang (sellers or seller_licences). Added by hand (batch 10). --}}
@if ($decisions !== [])
    @allowed('admin.seller.approve')
        <section class="card">
            <h2 class="font-semibold">{{ __('sellers.review.title') }}</h2>
            <form method="POST" action="{{ $action }}" class="mt-3 space-y-4" novalidate>
                @csrf
                @method('PATCH')
                <fieldset>
                    <legend class="label">{{ __('sellers.review.decision') }}</legend>
                    <div class="space-y-2">
                        @foreach ($decisions as $decision)
                            <label class="flex items-start gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm hover:bg-gray-50">
                                <input type="radio" name="decision" value="{{ $decision }}" @checked(old('decision') === $decision) class="mt-0.5 h-4 w-4 border-gray-300 text-indigo-600">
                                <span>{{ __($lang.'.review.decisions.'.$decision) }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('decision')<p class="error">{{ $message }}</p>@enderror
                </fieldset>
                <x-form.textarea name="reason" :label="__('sellers.review.reason')" :help="__('sellers.review.reason_help')" maxlength="500" required />
                <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('sellers.review.save') }}</button>
            </form>
        </section>
    @endallowed
@endif
