{{-- M81.11 On the provider's page of a booking: the job card with what the job brought in and cost, what is in the books and what is not and why, and a cost of the job. Needs $booking. Draws nothing while this business has no job card for it. Added by hand (batch 23). --}}
@php
    use App\Modules\Cashbook\Support\MoneyAccounts; use App\Modules\IncomeExpense\Support\CategoryVouchers; use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBooks\Models\BookEntry; use App\Modules\ServiceBooks\Models\JobBook;
    use App\Modules\ServiceBooks\Support\BooksSettings; use App\Modules\ServiceBooks\Support\ServiceMoney; use App\Modules\Vouchers\Support\VoucherAccess; use App\Support\Access\Access; use App\Support\Access\CurrentBusiness; use Illuminate\Support\Str;
    $shop = CurrentBusiness::get();
    $job = JobBook::query()->where('service_booking_id', $booking->getKey())->where('business_id', $shop?->getKey())->whereNotNull('operation_id')->with(['operation', 'entries.voucher'])->first();
    $seesMoney = $job !== null && Access::allows('commerce.service.money.view');
    $maySettle = $job !== null && Access::allows('commerce.service.bill.take');
    $mayCost = $job !== null && Access::allows('core.ledger.expense.create');
@endphp
@if ($job && ($seesMoney || $maySettle || $mayCost))
    @php
        $open = $job->entries->filter(fn (BookEntry $e) => $e->isOpen()); $trouble = $job->entries->firstWhere('state', BookEntry::PROBLEM); $off = $job->entries->contains('state', BookEntry::OFF) && ! $job->entries->contains('state', BookEntry::TAKEN_OUT);
        $links = ['sale' => 'panel.sales.show', 'collection' => 'panel.collections.show'];
        $costs = $seesMoney || $mayCost ? \App\Models\Voucher::query()->where('voucher_type', 'expense')->where('operation_id', $job->operation_id)->where('status', 'posted')->orderBy('voucher_date')->orderBy('created_at')->get() : collect();
    @endphp
    <section class="card text-sm" id="books">
        <div class="flex flex-wrap items-center gap-3"><h2 class="text-base font-semibold">{{ __('service_books.cards.one') }}</h2> <span class="font-mono text-xs text-gray-600">{{ $job->operation->code }}</span> <span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700">{{ __('service_books.states.'.$job->state) }}</span></div>

        @if ($seesMoney)
            <div class="mt-3">@include('service_books::partials.result', ['r' => ServiceMoney::results($shop, [$job->operation_id])[(string) $job->operation_id] ?? null, 'share' => ServiceMoney::shares($shop, [$booking->getKey()])[(string) $booking->getKey()] ?? 0])</div>
        @endif

        @if (($seesMoney || $maySettle) && ($trouble || $off || $open->isNotEmpty()))
            <div @class(['mt-3 rounded-xl px-4 py-3', 'border border-red-200 bg-red-50 text-red-900' => (bool) $trouble, 'bg-gray-50 text-gray-700' => ! $trouble])>
                <p class="font-medium">{{ $trouble ? __('service_books.trouble.one', ['why' => __('service_books.problems.'.$trouble->problem, ['note' => (string) $trouble->note])]) : __('service_books.trouble.'.($off ? 'off' : 'soon')) }}</p>
                @if ($trouble)<p class="mt-1">{{ __('service_books.trouble.'.($trouble->next_try_at ? 'again_soon' : 'again_no_more')) }}</p>@endif
                @if ($maySettle)
                    <form method="POST" action="{{ route('panel.service_jobs.again', $booking->number) }}" class="mt-3 flex flex-wrap gap-2">
                        @csrf
                        <button type="submit" class="btn-primary h-11">{{ __('service_books.trouble.'.($trouble ? 'again' : 'write')) }}</button>
                        @if ($trouble?->problem === 'stock')<button type="submit" name="how" value="without_stock" class="btn-secondary h-11">{{ __('service_books.trouble.without_stock') }}</button>@endif
                        @if ($trouble?->problem === 'period')<button type="submit" name="how" value="today" class="btn-secondary h-11">{{ __('service_books.trouble.today') }}</button>@endif
                    </form>
                    @if ($trouble?->problem === 'stock')<p class="mt-2 text-xs">{{ __('service_books.trouble.without_stock_note') }}</p>@endif
                @endif
            </div>
        @endif

        @if ($seesMoney && $job->entries->whereIn('state', [BookEntry::WRITTEN, BookEntry::UNDONE, BookEntry::TAKEN_OUT])->isNotEmpty())
            <h3 class="mt-4 font-medium">{{ __('service_books.entries.title') }}</h3>
            <ul class="mt-1 divide-y divide-gray-100">
                @foreach ($job->entries->whereIn('state', [BookEntry::WRITTEN, BookEntry::UNDONE, BookEntry::TAKEN_OUT]) as $e)
                    <li @class(['flex items-baseline justify-between gap-3 py-1.5', 'text-gray-500' => $e->state !== BookEntry::WRITTEN])>
                        <span>{{ __('service_books.entries.'.$e->kind) }}
                            @if ($e->voucher)@if (VoucherAccess::canView($e->voucher->voucher_type))<a href="{{ route($links[$e->voucher->voucher_type] ?? 'panel.vouchers.show', $e->voucher) }}" class="btn-link !px-0 font-mono text-xs">{{ $e->voucher->number }}</a>@else<span class="font-mono text-xs">{{ $e->voucher->number }}</span>@endif @endif
                            @if ($e->state !== BookEntry::WRITTEN)<span class="block text-xs">{{ __('service_books.entries.'.$e->state) }}</span>@endif
                        </span>
                        <span class="whitespace-nowrap">{{ Money::show($e->amount_paisa) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($costs->isNotEmpty())
            <h3 class="mt-4 font-medium">{{ __('service_books.cards.costs') }}</h3>
            <ul class="mt-1 divide-y divide-gray-100">
                @foreach ($costs as $v)
                    <li class="flex items-baseline justify-between gap-3 py-1.5"><span class="min-w-0 break-words">{{ $v->notes ?: __('service_books.cards.cost_word') }} <span class="font-mono text-xs text-gray-500">{{ $v->number }}</span></span><span class="whitespace-nowrap">{{ Money::show((int) $v->total_paisa) }}</span></li>
                @endforeach
            </ul>
        @endif

        @if ($mayCost)
            <details class="mt-4" @if ($errors->hasAny(['job_amount', 'job_category', 'job_account', 'job_day', 'job_note'])) open @endif>
                <summary class="cursor-pointer font-medium">{{ __('service_books.cards.add_cost') }}</summary>
                <form method="POST" action="{{ route('panel.service_jobs.expense', $booking->number) }}" class="mt-3 max-w-sm space-y-3" novalidate>
                    @csrf
                    <input type="hidden" name="job_key" value="{{ old('job_key', (string) Str::uuid()) }}">
                    <p class="text-gray-600">{{ __('service_books.cards.add_cost_note') }}</p>
                    <x-form.number name="job_amount" :label="__('service_books.fields.job_amount')" required />
                    <x-form.select name="job_category" :label="__('service_books.fields.job_category')" required :options="CategoryVouchers::categoryOptions('expense')" />
                    <x-form.select name="job_account" :label="__('service_books.fields.job_account')" required :options="MoneyAccounts::options()" :value="BooksSettings::accountId($shop, 'cash')" />
                    <x-form.date name="job_day" :label="__('service_books.fields.job_day')" required :value="now('Asia/Dhaka')->toDateString()" />
                    <x-form.text name="job_note" :label="__('service_books.fields.job_note')" :maxlength="BooksSettings::get('note')" />
                    <button type="submit" class="btn-primary h-11">{{ __('service_books.cards.save_cost') }}</button>
                </form>
            </details>
        @endif
    </section>
@endif
