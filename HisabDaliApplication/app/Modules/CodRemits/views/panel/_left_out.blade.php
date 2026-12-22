{{-- M18.07 Rows of the courier's file that fit no order. Needs $remit. Added by hand (batch 16). --}}
@if ($remit->left_out)
    <section class="card mt-4 border-amber-300 bg-amber-50 text-sm">
        <h2 class="font-semibold">{{ __('cod_remit.left_title', ['count' => App\Support\Display::number(count($remit->left_out))]) }}</h2>
        <p class="mt-1">{{ __('cod_remit.left_help') }}</p>
        <ul class="mt-2 space-y-1">@foreach ($remit->left_out as $row)<li><span class="font-medium">{{ __('cod_remit.left_row', ['row' => App\Support\Display::number($row['row'])]) }}: {{ __('cod_remit.left.'.$row['why']) }}</span> <span class="block break-words text-gray-600">{{ $row['text'] }}</span></li>@endforeach</ul>
    </section>
@endif
