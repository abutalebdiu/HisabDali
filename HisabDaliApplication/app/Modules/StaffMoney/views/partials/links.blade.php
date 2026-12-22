{{-- M79.09 Links between the pages of the money of employees. Needs $at. Added by hand (batch 19). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter([
        'staff_money.title' => 'panel.staff_book.index', 'staff_payments.title' => 'panel.staff_payments.index', 'staff_advances.title' => 'panel.staff_advances.index',
        'staff_advances.settings.title' => Access::allows('core.business.settings.update') ? 'panel.staff_advances.settings' : null,
    ]);
@endphp
<div class="mb-4 flex flex-wrap gap-x-4 gap-y-1 text-sm print:hidden">
    @foreach ($links as $key => $route)
        @if ($key === $at)<span class="font-semibold text-gray-900" aria-current="page">{{ __($key) }}</span>@else<a href="{{ route($route) }}" class="btn-link !px-0">{{ __($key) }}</a>@endif
    @endforeach
</div>
