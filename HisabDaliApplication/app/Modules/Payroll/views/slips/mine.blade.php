{{-- M79.07 My payslips (/panel/my_payslips), for an employee with a login. Needs $me, $lines. Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('payroll.slip.mine')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('payroll.slip.mine') }}</h1>
    <p class="mb-4 mt-1 text-sm text-gray-600">{{ $me->displayName() }} · {{ Display::digits($me->number) }}@if ($me->post) · {{ $me->post->name }}@endif</p>
    @if ($lines->isEmpty())
        <p class="card text-gray-600">{{ __('payroll.slip.none') }}</p>
    @else
        <div class="card max-w-3xl overflow-x-auto p-0"><table class="table"><tbody>
            @foreach ($lines as $line)<tr><td><a href="{{ route('panel.my_payslips.show', $line) }}" class="font-medium text-gray-900 hover:underline">{{ $line->run->title() }}</a></td><td class="text-right whitespace-nowrap font-medium">{{ Money::show($line->net_paisa) }}</td><td class="text-right"><a href="{{ route('panel.my_payslips.show', $line) }}" class="btn-link">{{ __('ui.view') }}</a></td></tr>@endforeach
        </tbody></table></div>
        <div class="mt-4">{{ $lines->links() }}</div>
    @endif
    <p class="help">{{ __('payroll.slip.wrong') }}</p>
</x-layouts.panel>
