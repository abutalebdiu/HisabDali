{{--
    M23.07 How much of this month's budget is spent, on the form of an expense (income_expense::partials.form). Draws nothing without a budget, or
    for who may not see it. The headings near their budget stand here for everybody; with a script each chosen heading also shows its own line.
    Added by hand (batch 23).
--}}
@php $budgetHints = \App\Modules\Budgets\Support\ExpenseHints::of(\App\Support\Access\CurrentBusiness::get()); @endphp
@if ($budgetHints['full'] !== [])
    <section class="card !border-amber-200 bg-amber-50 text-sm text-amber-900" aria-labelledby="budget-near">
        <h2 id="budget-near" class="font-semibold">{{ __('budgets.near_title') }}</h2>
        <ul class="mt-1 space-y-0.5">@foreach ($budgetHints['full'] as $text)<li>{{ $text }}</li>@endforeach</ul>
    </section>
@endif
@if ($budgetHints['lines'] !== [])
    <script>
        (function () {
            const lines = {{ \Illuminate\Support\Js::from($budgetHints['lines']) }};
            document.querySelectorAll('#cv-form [data-category]').forEach((select) => {
                const p = document.createElement('p');
                p.setAttribute('aria-live', 'polite');
                select.parentNode.appendChild(p);
                const show = () => {
                    const line = lines[select.value];
                    p.textContent = line ? line.text : '';
                    p.className = 'text-xs mt-1 ' + (line && line.bad ? 'text-red-700 font-medium' : 'text-gray-600');
                };
                select.addEventListener('change', show);
                show();
            });
        })();
    </script>
@endif
