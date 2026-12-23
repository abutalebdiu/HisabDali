{{-- M39.02 Pictures that could not be kept, after a form was sent; the rest is saved. Added by hand (batch 24). --}}
@if (session('photo_problems'))
    <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">
        <p class="font-medium">{{ __('rental_handovers.photo.left_out') }}</p>
        <ul class="mt-1 list-disc pl-5">@foreach ((array) session('photo_problems') as $problem)<li>{{ $problem }}</li>@endforeach</ul>
    </div>
@endif
