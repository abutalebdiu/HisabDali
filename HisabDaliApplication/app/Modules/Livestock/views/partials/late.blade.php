{{-- M30.02, M57.01 A flock that is over: a bill that came later goes on it as an expense, and feed or medicine that was forgotten on one of its days. Needs $batch, $kinds. Added by hand (batch 51). --}}
@if ($batch->operation->status === 'completed')
    @if (\App\Support\Access\Access::allowsAny(['core.ledger.expense.create', 'agri.livestock.record.create']))
        <section class="card mb-4 text-sm"><h2 class="font-semibold">{{ __('livestock.late_write.title') }}</h2><p class="help">{{ __('livestock.late_write.help') }}</p>
            @allowed('core.ledger.expense.create')<a href="{{ route('panel.expenses.create', ['operation' => $batch->operation_id]) }}" class="btn-secondary mt-2">{{ __('livestock.late_write.bill') }}</a>@endallowed
            @allowed('agri.livestock.record.create')<p class="mt-3">{{ __('livestock.late_write.forgot') }} @foreach ($kinds as $k)<a href="{{ route('panel.livestock.records.create', ['of' => 'b-'.$batch->getKey(), 'kind' => $k]) }}" class="mr-2 underline">{{ __('livestock.records.'.$k) }}</a>@endforeach</p>@endallowed
        </section>
    @endif
@endif
