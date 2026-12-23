{{-- M79.10 The lines of one member. Needs $book (PfBook::statement). Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<table class="table text-sm">
    <thead><tr><th>{{ __('staff_funds.columns.date') }}</th><th>{{ __('staff_funds.columns.what') }}</th><th class="text-right">{{ __('staff_funds.fields.own') }}</th><th class="text-right">{{ __('staff_funds.fields.business') }}</th><th class="text-right">{{ __('staff_funds.pf.after') }}</th></tr></thead>
    <tbody>
        @forelse ($book['rows'] as $r)
            <tr><td class="whitespace-nowrap">{{ Display::date($r['row']->day) }}</td><td>{{ $r['row']->kind === 'salary' && $r['row']->run ? $r['row']->run->title() : __('staff_funds.kinds.'.$r['row']->kind) }}@if ($r['moved']) <span class="block text-xs text-gray-500">{{ __('staff_funds.pf.moved_note', ['amount' => Money::show($r['moved'])]) }}</span>@endif @if ($r['row']->note)<span class="block text-xs text-gray-500">{{ $r['row']->note }}</span>@endif</td>
                <td class="whitespace-nowrap text-right">{{ $r['own'] ? Money::signed($r['own']) : '—' }}</td><td class="whitespace-nowrap text-right">{{ $r['business'] ? Money::signed($r['business']) : '—' }}</td><td class="whitespace-nowrap text-right font-medium">{{ Money::signed($r['after']) }}</td></tr>
        @empty<tr><td colspan="5" class="text-gray-600">{{ __('staff_funds.pf.nothing') }}</td></tr>@endforelse
    </tbody>
    <tfoot><tr class="font-semibold"><td colspan="2">{{ __('staff_funds.pf.total') }}</td><td class="whitespace-nowrap text-right">{{ Money::signed($book['own']) }}</td><td class="whitespace-nowrap text-right">{{ Money::signed($book['business']) }}</td><td class="whitespace-nowrap text-right">{{ Money::signed($book['own'] + $book['business']) }}</td></tr></tfoot>
</table>
