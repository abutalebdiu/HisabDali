{{--
    M01.05 "অ্যাকাউন্ট মুছে ফেলা হবে {date}-এ" with "বাতিল করুন" on every screen while a deletion
    request is open (M01.05 §3 step 4). Added by hand. The layouts include it (see the build report):
    @include('account_security::partials.deletion_banner')
--}}
@auth
    @php
        $openDeletion = \Illuminate\Support\Facades\Schema::hasTable('deletion_requests')
            ? \App\Modules\AccountSecurity\Models\DeletionRequest::openFor(auth()->user())
            : null;
    @endphp
    @if ($openDeletion)
        <div class="border-b border-red-200 bg-red-50" role="status">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-3 px-4 py-2 text-sm text-red-800">
                <span class="min-w-0 flex-1">{{ __('account_deletion.banner', ['date' => \App\Modules\AccountSecurity\Support\AccountDeletion::date($openDeletion->effective_at)]) }}</span>
                @if (Route::has('account.deletion.show'))
                    <a href="{{ route('account.deletion.show') }}" class="font-medium underline">{{ __('account_deletion.cancel') }}</a>
                @endif
            </div>
        </div>
    @endif
@endauth
