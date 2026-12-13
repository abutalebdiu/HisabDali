{{-- Error line for the account security pages (the site layout shows only "status"). Added by hand. --}}
@if (session('error'))
    <p class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ session('error') }}</p>
@endif
