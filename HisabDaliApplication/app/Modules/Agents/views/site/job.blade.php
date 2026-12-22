{{--
    M19.06 One job on the agent's phone: the next step first. The buyer's name,
    mobile and address only while the agent has the job. Needs $job, $order,
    $seller, $needed, $locked, $tries, $left, $fetchLocked. Added by hand (batch 17).
--}}
@php
    use App\Modules\Agents\Models\AgentJob; use App\Modules\Agents\Support\AgentJobs; use App\Modules\Agents\Support\AgentSettings; use App\Modules\Delivery\Support\DeliverySettings;
    use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $box = 'rounded-2xl border border-gray-200 bg-white p-4 shadow-sm';
    $has = in_array($job->state, [AgentJob::WITH_AGENT, AgentJob::RETURNING], true);
    $backFee = intdiv($job->fee_paisa * $job->back_percent, 10000) * 100;
    [$least, $most] = (array) AgentSettings::get('reason');
    $today = Carbon::now('Asia/Dhaka');
    $phone = $seller['store']?->phone ?: $job->business?->owner?->mobile;
    $place = $seller['store']?->address_line ?: $job->business?->address;
@endphp
<x-layouts.site :title="$job->isMine() ? $order->number : $job->wayText()">
    <section class="mx-auto max-w-2xl space-y-4 px-4 py-6">
        <a href="{{ route('agent.home') }}" class="text-sm text-emerald-700 hover:underline">← {{ __('agent_jobs.page.back') }}</a>
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="text-xl font-bold text-gray-900">@if ($job->state === AgentJob::OFFERED){{ $job->wayText() }}@else<span class="font-mono">{{ $order->number }}</span>@endif</h1>
            <span class="rounded-full bg-sky-50 px-2 py-0.5 text-xs text-sky-800">{{ $job->state === AgentJob::OFFERED ? __('agent_jobs.home.offers') : $job->stateLabel() }}</span>
        </div>
        @foreach (['agent', 'order'] as $key)@error($key)<p class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-900" role="alert">{{ $message }}</p>@enderror @endforeach

        <div class="{{ $box }} grid grid-cols-2 gap-3 text-sm">
            <div><p class="text-gray-500">{{ __('agent_jobs.fee') }}</p><p class="text-lg font-semibold text-emerald-800">{{ Money::show($job->fee_paisa) }}</p></div>
            <div><p class="text-gray-500">{{ __('agent_jobs.weight') }}</p><p class="text-lg font-semibold">{{ AgentJobs::kgText($job->milli_kg) ?: '—' }}</p></div>
            <p class="col-span-2 rounded-xl bg-amber-50 px-3 py-2 text-base font-semibold text-amber-950">{{ $job->collect_paisa > 0 ? __('agent_jobs.collect').': '.Money::show($job->collect_paisa) : __('agent_jobs.collect_none') }}</p>
            @if ($job->isOpen())<p class="col-span-2 text-xs text-gray-500">{{ $backFee > 0 ? __('agent_jobs.page.back_fee', ['fee' => Money::show($backFee)]) : __('agent_jobs.page.back_fee_none') }}</p>@endif
        </div>

        @if ($job->state === AgentJob::OFFERED)
            <div class="{{ $box }} space-y-3 text-sm">
                <p>{{ __('agent_jobs.home.until', ['time' => $time($job->offer_until)]) }}</p>
                <p class="text-gray-600">{{ __('agent_jobs.page.buyer_later') }}</p>
                <form method="POST" action="{{ route('agent.jobs.take', $job) }}">@csrf<button type="submit" class="btn-primary h-12 w-full justify-center text-base">{{ __('agent_jobs.page.take') }}</button></form>
                <details>
                    <summary class="cursor-pointer text-gray-700">{{ __('agent_jobs.page.refuse') }}</summary>
                    <form method="POST" action="{{ route('agent.jobs.refuse', $job) }}" class="mt-2 space-y-2" novalidate>@csrf<x-form.text name="reason" :label="__('agent_jobs.page.refuse_why')" :maxlength="$most" /><button type="submit" class="btn-secondary">{{ __('agent_jobs.page.refuse') }}</button></form>
                </details>
            </div>
        @elseif ($job->state === AgentJob::TAKEN)
            <div class="{{ $box }} space-y-3 text-sm">
                <h2 class="text-base font-bold">{{ __('agent_jobs.page.fetch_title') }}</h2>
                <p>{{ __('agent_jobs.home.fetch_by', ['time' => $time($job->fetch_by)]) }}</p>
                @if ($fetchLocked)
                    <p class="rounded-lg bg-rose-50 px-3 py-2 text-rose-900" role="alert">{{ __('agent_jobs.page.locked') }}</p>
                @else
                    <form method="POST" action="{{ route('agent.jobs.fetched', $job) }}" class="space-y-3" novalidate>
                        @csrf
                        <x-form.text name="code" :label="__('agent_jobs.page.fetch_code')" :help="__('agent_jobs.page.fetch_help')" inputmode="numeric" autocomplete="off" :maxlength="AgentSettings::get('code_length')" required />
                        <button type="submit" class="btn-primary h-12 w-full justify-center text-base">{{ __('agent_jobs.page.fetch_do') }}</button>
                    </form>
                @endif
                <details @if ($errors->has('reason')) open @endif>
                    <summary class="cursor-pointer text-gray-700">{{ __('agent_jobs.page.give_up') }}</summary>
                    <form method="POST" action="{{ route('agent.jobs.give_up', $job) }}" class="mt-2 space-y-2" novalidate>@csrf<x-form.text name="reason" :label="__('agents.fields.reason')" :minlength="$least" :maxlength="$most" required /><button type="submit" class="btn-secondary">{{ __('agent_jobs.page.give_up_do') }}</button></form>
                </details>
            </div>
        @elseif ($has)
            @if ($job->state === AgentJob::RETURNING)<p class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('agent_jobs.page.returning') }}</p>@endif
            <form method="POST" action="{{ route('agent.jobs.delivered', $job) }}" enctype="multipart/form-data" class="{{ $box }} space-y-3 text-sm" novalidate>
                @csrf
                <h2 class="text-base font-bold">{{ __('agent_jobs.page.deliver_title') }}</h2>
                <p>{{ __($needed ? 'agent_jobs.page.deliver_code' : 'agent_jobs.page.deliver_photo') }}</p>
                @if ($needed && ! $locked)
                    <x-form.text name="proof_code" :label="__('delivery.proof.code')" inputmode="numeric" autocomplete="off" :maxlength="DeliverySettings::get('code_length')" />
                @elseif ($locked)
                    <p class="rounded-lg bg-rose-50 px-3 py-2 text-rose-900" role="alert">{{ __('seller_order.errors.code_locked') }}</p>
                @endif
                <details @if (! $needed || $locked || $errors->hasAny(['photo', 'proof_why'])) open @endif>
                    <summary class="cursor-pointer text-gray-700">{{ __($needed ? 'agent_jobs.page.no_code' : 'agent_jobs.photo') }}</summary>
                    <div class="mt-2 space-y-3">
                        <div>
                            <label for="photo" class="label">{{ __('agent_jobs.photo') }}</label>
                            <input type="file" id="photo" name="photo" accept="image/*" capture="environment" class="block w-full text-sm">
                            <p class="help">{{ __('agent_jobs.page.photo_help') }}</p>
                            @error('photo')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        @if ($needed)<x-form.text name="proof_why" :label="__('delivery.proof.why')" :minlength="DeliverySettings::why()[0]" :maxlength="DeliverySettings::why()[1]" />@endif
                    </div>
                </details>
                <button type="submit" class="btn-primary h-12 w-full justify-center text-base">{{ __('agent_jobs.page.deliver_do') }}</button>
            </form>
            @if ($job->state === AgentJob::WITH_AGENT)
                @if ($left > 0)
                    <details class="{{ $box }} text-sm" @if ($errors->hasAny(['try_reason', 'try_note', 'next_on'])) open @endif>
                        <summary class="cursor-pointer font-medium">{{ __('delivery.try.do_title') }}</summary>
                        <form method="POST" action="{{ route('agent.jobs.not_given', $job) }}" class="mt-3 space-y-3" novalidate>
                            @csrf
                            <p class="text-gray-600">{{ $left === 1 ? __('delivery.try.last_help') : __('delivery.try.help', ['left' => Display::number($left)]) }}</p>
                            <x-form.select name="try_reason" :label="__('delivery.try.fields.try_reason')" :options="__('delivery.try.reasons')" required />
                            <x-form.text name="try_note" :label="__('delivery.try.fields.try_note')" maxlength="300" />
                            @if ($left > 1)<x-form.date name="next_on" :label="__('delivery.try.fields.next_on')" :value="$today->copy()->addDay()->toDateString()" :min="$today->toDateString()" :max="$today->copy()->addDays((int) DeliverySettings::get('next_try_days'))->toDateString()" required />@endif
                            <button type="submit" class="btn-secondary">{{ __('delivery.try.do') }}</button>
                        </form>
                    </details>
                @endif
                <details class="{{ $box }} text-sm" @if ($errors->hasAny(['reason', 'kind'])) open @endif>
                    <summary class="cursor-pointer font-medium">{{ __('agent_jobs.page.bring_back') }}</summary>
                    <form method="POST" action="{{ route('agent.jobs.bring_back', $job) }}" class="mt-3 space-y-3" novalidate>
                        @csrf
                        <p class="text-gray-600">{{ __('agent_jobs.page.bring_back_help') }}</p>
                        <x-form.select name="kind" :label="__('agent_jobs.back_kind')" :options="__('agent_jobs.back_kinds')" required />
                        <x-form.text name="reason" :label="__('agents.fields.reason')" :minlength="$least" :maxlength="$most" required />
                        <button type="submit" class="btn-secondary">{{ __('agent_jobs.page.bring_back_do') }}</button>
                    </form>
                </details>
            @endif
        @else
            <div class="{{ $box }} space-y-1 text-sm">
                @if ($job->over_why)<p>{{ __('agent_money.why', ['why' => $job->over_why]) }}</p>@endif
                @if ($job->earned_paisa > 0)<p>{{ __('agent_jobs.page.fee_now', ['fee' => Money::show($job->earned_paisa), 'state' => __('agent_jobs.fee_states.'.$job->fee_state)]) }}</p>@endif
                @if ($job->state === AgentJob::DELIVERED && $job->collect_paisa > 0)<p>{{ __('agent_jobs.page.cash_now') }} <a href="{{ route('agent.money') }}" class="font-medium text-emerald-700 hover:underline">{{ __('agent_jobs.home.money') }}</a></p>@endif
                @if ($job->proof_path)<p><a href="{{ route('agent.jobs.photo', $job) }}" target="_blank" rel="noopener" class="text-emerald-700 hover:underline">{{ __('agent_jobs.see_photo') }}</a></p>@endif
            </div>
        @endif

        <div class="{{ $box }} space-y-3 text-sm">
            <div>
                <p class="text-gray-500">{{ __('agent_jobs.page.from') }}</p>
                <p class="font-medium">{{ $seller['name'] }}</p>
                <p>@if ($job->isMine() && $place){{ $place }}, @endif{{ App\Support\Site\Upazilas::label($job->district, $job->from_upazila) }}</p>
                @if ($job->isMine() && $phone)<a href="tel:{{ $phone }}" class="btn-secondary mt-2">{{ __('agent_jobs.page.call') }}</a>@endif
            </div>
            <div class="border-t border-gray-100 pt-3">
                <p class="text-gray-500">{{ __('agent_jobs.page.to') }}</p>
                @if ($job->isMine())
                    <p class="font-medium">{{ $order->buyer_name }}</p>
                    <p>{{ $order->buyer_address }}, {{ $order->areaLabel() }}</p>
                    <p>{{ Display::digits($order->mobileText()) }}</p>
                    @if ($order->buyer_note)<p class="mt-1 rounded-lg bg-gray-50 px-3 py-2">{{ $order->buyer_note }}</p>@endif
                    <a href="tel:{{ $order->buyer_mobile }}" class="btn-secondary mt-2">{{ __('agent_jobs.page.call') }}</a>
                @else
                    <p>{{ App\Support\Site\Upazilas::label($job->district, $job->to_upazila) }}@if ($job->to_union) ({{ $job->to_union }})@endif</p>
                @endif
            </div>
            @if ($job->isMine())
                <div class="border-t border-gray-100 pt-3">
                    <p class="text-gray-500">{{ __('agent_jobs.page.goods') }}</p>
                    <ul>@foreach ($order->takenLines() as $line)<li>{{ $line->title() }}: {{ $line->qtyText() }}</li>@endforeach</ul>
                </div>
            @endif
        </div>
        @if ($tries->isNotEmpty())<div class="{{ $box }} text-sm"><h2 class="mb-2 font-bold">{{ __('delivery.try.title') }}</h2>@include('delivery::partials.tries', ['tries' => $tries])</div>@endif
    </section>
</x-layouts.site>
