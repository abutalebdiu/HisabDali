{{-- M81.16 What was refused, on top of a page; what was done is said by the layout. Added by hand (batch 48). --}}
@if ($errors->any())
    <div class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">@foreach (array_unique($errors->all()) as $message)<p>{{ $message }}</p>@endforeach</div>
@endif
