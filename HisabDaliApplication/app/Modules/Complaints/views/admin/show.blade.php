{{-- M20.01 One complaint for HisabDali: read, take, write, decide or open again. Needs $complaint, $messages, $others. Added by hand (batch 15). --}}
@php use App\Modules\Complaints\Support\ComplaintSettings; [$least, $most] = (array) ComplaintSettings::get('note'); $open = $complaint->isOpen(); $asks = collect(['buyer', 'seller', 'note'])->mapWithKeys(fn ($k) => [$k => $complaint->says('admin.asks.'.$k)])->when($complaint->business_id === null, fn ($a) => $a->except('seller'))->when(! $open, fn ($a) => $a->only('note'))->all(); $button = '!bg-indigo-600 hover:!bg-indigo-700'; @endphp
<x-layouts.admin :title="$complaint->number">
    <a href="{{ route('admin.complaints.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('complaint.admin.title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold sm:text-2xl"><span class="font-mono">{{ $complaint->number }}</span> @include('complaints::partials.state')</h1>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <section class="card">@include('complaints::partials.thread', ['viewer' => 'support', 'photoRoute' => 'admin.complaints.photo'])</section>
            @if ($complaint->order)@include('disputes::partials.admin_open', ['complaint' => $complaint])@endif
            @include('shop_chats::partials.admin_order', ['order' => $complaint->order])
            @includeIf('service_warranty::partials.comp_admin')
            @if ($complaint->result_note)<section class="card text-sm"><h2 class="font-semibold">{{ $complaint->says('results.'.$complaint->result) }}</h2><p class="mt-1 break-words">{{ $complaint->result_note }}</p></section>@endif

            @allowed('admin.complaint.answer')
            <form method="POST" action="{{ route('admin.complaints.write', $complaint->number) }}" enctype="multipart/form-data" class="card space-y-3" novalidate>
                @csrf
                <h2 class="font-semibold">{{ __('complaint.admin.answer') }}</h2>
                <p class="help">{{ $complaint->says('admin.answer_help') }}</p>
                <x-form.select name="asks" :label="__('complaint.fields.asks')" :value="array_key_first($asks)" :options="$asks" required />
                @include('complaints::partials.words', ['id' => 'answer'])
                <button type="submit" class="btn-primary {{ $button }}">{{ __('complaint.admin.send') }}</button>
            </form>
            @if ($open)
                <form method="POST" action="{{ route('admin.complaints.decide', $complaint->number) }}" class="card space-y-3" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __('complaint.admin.decide') }}</h2>
                    <p class="help">{{ $complaint->says('admin.decide_help') }}</p>
                    <x-form.select name="result" :label="__('complaint.fields.result')" :options="$complaint->resultWords()" required />
                    <x-form.textarea name="note" :label="__('complaint.fields.note')" :minlength="$least" :maxlength="$most" required />
                    <button type="submit" class="btn-primary {{ $button }}">{{ __('complaint.admin.decide_do') }}</button>
                </form>
            @else
                <details class="card">
                    <summary class="cursor-pointer text-sm font-medium">{{ __('complaint.admin.reopen') }}</summary>
                    <form method="POST" action="{{ route('admin.complaints.reopen', $complaint->number) }}" enctype="multipart/form-data" class="mt-3 space-y-3" novalidate>
                        @csrf
                        @include('complaints::partials.words', ['id' => 'reopen'])
                        <button type="submit" class="btn-secondary">{{ __('complaint.admin.reopen') }}</button>
                    </form>
                </details>
            @endif
            @endallowed
        </div>
        <aside class="space-y-4">
            @include('complaints::partials.facts', ['orderUrl' => $complaint->order && Route::has('admin.shop_orders.show') && App\Support\Access\Access::allows('admin.shop_order.view') ? route('admin.shop_orders.show', $complaint->order->number) : null, 'bookingUrl' => $complaint->booking && App\Support\Access\Access::allows('admin.service_booking.view') ? route('admin.service_board.show', $complaint->booking->number) : null])
            <section class="card space-y-3 text-sm">
                <p><span class="text-gray-500">{{ $complaint->says('seller') }}:</span> {{ $complaint->business?->name ?? '—' }}</p>
                <p><span class="text-gray-500">{{ __('complaint.taker') }}:</span> {{ $complaint->taker?->name ?? __('complaint.nobody') }}</p>
                @allowed('admin.complaint.answer')
                @if ($open && (string) $complaint->taken_by !== (string) auth('admin')->id())
                    <form method="POST" action="{{ route('admin.complaints.take', $complaint->number) }}">@csrf<button type="submit" class="btn-secondary">{{ __('complaint.admin.'.($complaint->taken_by ? 'take_over' : 'take')) }}</button></form>
                @endif
                @endallowed
            </section>
            @if ($others->isNotEmpty())
                <section class="card text-sm">
                    <h2 class="font-semibold">{{ $complaint->says('admin.earlier') }}</h2>
                    <ul class="mt-2 space-y-1">@foreach ($others as $row)<li><a href="{{ route('admin.complaints.show', $row->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $row->number }}</a> {{ $row->kindLabel() }}</li>@endforeach</ul>
                </section>
            @endif
        </aside>
    </div>
</x-layouts.admin>
