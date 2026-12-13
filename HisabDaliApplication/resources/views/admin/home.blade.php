{{--
    Admin dashboard (W-ADMIN home). User, business, staff and admin counts
    and the business types are real. Income, signups, plans, SMS, queues,
    recent signups, system status and tickets are samples (marked "নমুনা")
    until billing, SMS and the review queues are built. Income is HisabDali's
    own fees; no business's books are shown (FR-M24.02-09, OI-17).
--}}
@php
    use App\Support\Display;
    use App\Support\Access\Access;
    use App\Support\Site\BusinessGuide;

    $en = app()->getLocale() === 'en';
    $admin = auth('admin')->user();
    $n = fn ($v) => Display::digits(number_format((float) $v));
    $money = fn ($v) => '৳ '.Display::digits(number_format((float) $v));
    $seeMoney = Access::allows('admin.report.view');
    $change = function (array $k) {
        return $k['before'] ? round(($k['now'] - $k['before']) / $k['before'] * 100) : 0;
    };
    $typeName = function ($code) use ($en) {
        $g = BusinessGuide::find($code);
        return $g ? ($en ? $g['en'] : $g['bn']) : $code;
    };

    // Sparkline points for a list of values, in a 100 x 30 box.
    $spark = function (array $values) {
        $max = max($values) ?: 1; $min = min($values); $span = max(1, $max - $min); $last = count($values) - 1;
        return implode(' ', array_map(fn ($v, $i) => round($i / max(1, $last) * 100, 1).','.round(28 - ($v - $min) / $span * 26, 1), $values, array_keys($values)));
    };

    $signups = $sample['signups'];
    $revenue = $sample['revenue'];
    $queueTotal = array_sum(array_column($sample['queues'], 'count'));

    $kpis = [
        ['label' => __('admin.dashboard.k_users'), 'value' => $n($counts['users']), 'note' => __('admin.dashboard.users_today', ['count' => Display::number($counts['users_today'])]), 'icon' => 'users', 'tone' => 'indigo', 'trend' => null, 'spark' => null, 'sample' => false],
        ['label' => __('admin.dashboard.k_businesses'), 'value' => $n($counts['businesses']), 'note' => __('admin.dashboard.trial', ['count' => Display::number($counts['trial'])]), 'icon' => 'shop', 'tone' => 'emerald', 'trend' => null, 'spark' => null, 'sample' => false],
        ['label' => __('admin.dashboard.k_signups'), 'value' => $n($sample['kpis']['signups']['now']), 'note' => __('admin.dashboard.vs_last'), 'icon' => 'sparkle', 'tone' => 'sky', 'trend' => $change($sample['kpis']['signups']), 'spark' => $spark($signups), 'sample' => true],
    ];
    if ($seeMoney) {
        $kpis[] = ['label' => __('admin.dashboard.k_revenue'), 'value' => $money($sample['kpis']['revenue']['now']), 'note' => __('admin.dashboard.k_revenue_note'), 'icon' => 'cash', 'tone' => 'violet', 'trend' => $change($sample['kpis']['revenue']), 'spark' => $spark($revenue), 'sample' => true];
    }
    $kpis[] = ['label' => __('admin.dashboard.k_paying'), 'value' => $n($sample['kpis']['paying']['now']), 'note' => __('admin.dashboard.k_paying_note', ['count' => Display::number($counts['trial'])]), 'icon' => 'check', 'tone' => 'amber', 'trend' => $change($sample['kpis']['paying']), 'spark' => null, 'sample' => true];
    $kpis[] = ['label' => __('admin.dashboard.k_sms'), 'value' => $n($sample['sms']['balance']), 'note' => __('admin.dashboard.k_sms_note', ['count' => Display::number($sample['sms']['today'])]), 'icon' => 'chat', 'tone' => 'rose', 'trend' => null, 'spark' => null, 'sample' => true,
        'bar' => round($sample['sms']['balance'] / ($sample['sms']['balance'] + $sample['sms']['used']) * 100)];

    $tones = [
        'indigo' => 'bg-indigo-50 text-indigo-600', 'emerald' => 'bg-emerald-50 text-emerald-600', 'sky' => 'bg-sky-50 text-sky-600',
        'violet' => 'bg-violet-50 text-violet-600', 'amber' => 'bg-amber-50 text-amber-600', 'rose' => 'bg-rose-50 text-rose-600',
    ];

    // Main chart: signup bars (left scale) and income line (right scale), 640 x 220 drawing area.
    $W = 640; $H = 200; $left = 4; $right = 4; $top = 10; $bottom = 4;
    $plotW = $W - $left - $right; $plotH = $H - $top - $bottom;
    $sMax = (int) ceil(max($signups) / 20) * 20; $rMax = (int) ceil(max($revenue) / 10000) * 10000;
    $step = $plotW / count($signups); $barW = $step * 0.5;
    $months = __('admin.dashboard.months');
    $thisMonth = (int) now('Asia/Dhaka')->format('n');
    $monthOf = fn ($i) => $months[(($thisMonth - 12 + $i) % 12 + 12) % 12];
    $line = implode(' ', array_map(fn ($v, $i) => round($left + $step * $i + $step / 2, 1).','.round($top + $plotH - $v / $rMax * $plotH, 1), $revenue, array_keys($revenue)));

    // Donut for plans.
    $planTotal = array_sum(array_column($sample['plans'], 'count'));
    $circ = 2 * M_PI * 40; $offset = 0;

    $statusTone = ['paid' => 'bg-emerald-50 text-emerald-700 ring-emerald-200', 'trial' => 'bg-sky-50 text-sky-700 ring-sky-200', 'due' => 'bg-amber-50 text-amber-800 ring-amber-200'];
    $healthTone = ['ok' => 'bg-emerald-500', 'warn' => 'bg-amber-500', 'down' => 'bg-red-500'];
    $typeTotal = max(1, (int) $types->sum());
@endphp

<x-layouts.admin :title="__('admin.dashboard.title')">
    {{-- Greeting --}}
    <div class="flex flex-wrap items-end justify-between gap-3 mb-5">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold tracking-tight">{{ __('admin.dashboard.hello', ['name' => $admin?->name]) }}</h1>
            <p class="text-sm text-slate-500 mt-0.5">{{ __('admin.dashboard.subtitle', ['date' => Display::date(now('Asia/Dhaka'))]) }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @allowed('admin.admin_user.create')
            <a href="{{ route('admin.admins.create') }}" class="btn-secondary">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('admin.dashboard.q_admin') }}</a>
            @endallowed
            @allowed('admin.settings.view')
            <a href="{{ route('admin.settings.shop') }}" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">@include('site.partials.icon', ['name' => 'truck', 'class' => 'h-4 w-4']) {{ __('admin.dashboard.q_rules') }}</a>
            @endallowed
        </div>
    </div>

    @if ($counts['supers'] < config('hisabdali.admin.min_supers'))
        <div class="mb-4 flex items-center justify-between gap-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <span class="flex items-center gap-2">@include('site.partials.icon', ['name' => 'shield', 'class' => 'h-5 w-5 shrink-0']) {{ __('admin.dashboard.supers_low') }}</span>
            @allowed('admin.admin_user.create')
            <a href="{{ route('admin.admins.create') }}" class="font-medium underline whitespace-nowrap">{{ __('admin.menu.admin_users') }}</a>
            @endallowed
        </div>
    @endif

    {{-- KPI cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4">
        @foreach ($kpis as $kpi)
            <div class="rounded-2xl bg-white border border-slate-200/80 shadow-sm p-4 sm:p-5">
                <div class="flex items-start justify-between gap-2">
                    <span class="h-10 w-10 rounded-xl grid place-items-center {{ $tones[$kpi['tone']] }}">@include('site.partials.icon', ['name' => $kpi['icon'], 'class' => 'h-5 w-5'])</span>
                    @if ($kpi['trend'] !== null)
                        <span @class(['inline-flex items-center gap-0.5 rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-emerald-50 text-emerald-700' => $kpi['trend'] >= 0, 'bg-red-50 text-red-700' => $kpi['trend'] < 0])>
                            {{ $kpi['trend'] >= 0 ? '▲' : '▼' }} {{ Display::number(abs($kpi['trend'])) }}%
                        </span>
                    @elseif ($kpi['sample'])
                        <span class="text-[10px] rounded-full bg-slate-100 px-2 py-0.5 text-slate-500">{{ __('admin.dashboard.sample') }}</span>
                    @endif
                </div>
                <p class="mt-3 text-sm text-slate-500">{{ $kpi['label'] }}</p>
                <div class="mt-1 flex items-end justify-between gap-2">
                    <p class="text-2xl sm:text-3xl font-semibold tracking-tight text-slate-900">{{ $kpi['value'] }}</p>
                    @if ($kpi['spark'])
                        <svg viewBox="0 0 100 30" class="hidden sm:block h-8 w-24" preserveAspectRatio="none" aria-hidden="true">
                            <polyline points="{{ $kpi['spark'] }}" fill="none" stroke="#6366f1" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
                        </svg>
                    @endif
                </div>
                @isset($kpi['bar'])
                    <div class="mt-2 h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-rose-500" style="width: {{ $kpi['bar'] }}%"></div></div>
                @endisset
                <p class="mt-2 text-xs text-slate-500">{{ $kpi['note'] }}</p>
            </div>
        @endforeach
    </div>

    {{-- Chart and plans --}}
    <div class="mt-4 grid gap-4 lg:grid-cols-3">
        <section class="rounded-2xl bg-white border border-slate-200/80 shadow-sm p-4 sm:p-5 lg:col-span-2" aria-labelledby="chart-title">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="chart-title" class="font-semibold">{{ __('admin.dashboard.chart') }}</h2>
                <div class="flex items-center gap-3 text-xs text-slate-600">
                    <span class="flex items-center gap-1.5 whitespace-nowrap"><span class="h-2.5 w-2.5 rounded-sm bg-indigo-500"></span>{{ __('admin.dashboard.chart_signups') }}</span>
                    @if ($seeMoney)
                        <span class="flex items-center gap-1.5 whitespace-nowrap"><span class="h-0.5 w-4 rounded bg-emerald-500"></span>{{ __('admin.dashboard.chart_revenue') }}</span>
                    @endif
                    <span class="text-[10px] rounded-full bg-slate-100 px-2 py-0.5 text-slate-500">{{ __('admin.dashboard.sample') }}</span>
                </div>
            </div>
            <svg viewBox="0 0 {{ $W }} {{ $H }}" class="mt-3 w-full h-auto" role="img" aria-label="{{ __('admin.dashboard.chart') }}">
                @foreach ([0, 0.25, 0.5, 0.75, 1] as $g)
                    @php $y = round($top + $plotH - $g * $plotH, 1); @endphp
                    <line x1="{{ $left }}" x2="{{ $W - $right }}" y1="{{ $y }}" y2="{{ $y }}" stroke="#e2e8f0" stroke-width="1" @if ($g > 0) stroke-dasharray="4 4" @endif/>
                @endforeach
                @foreach ($signups as $i => $v)
                    @php $h = $v / $sMax * $plotH; $x = $left + $step * $i + ($step - $barW) / 2; @endphp
                    <rect x="{{ round($x, 1) }}" y="{{ round($top + $plotH - $h, 1) }}" width="{{ round($barW, 1) }}" height="{{ round($h, 1) }}" rx="4" fill="{{ $loop->last ? '#4f46e5' : '#c7d2fe' }}"/>
                @endforeach
                @if ($seeMoney)
                    <polyline points="{{ $line }}" fill="none" stroke="#10b981" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>
                    @foreach (explode(' ', $line) as $pt)
                        @php [$px, $py] = explode(',', $pt); @endphp
                        <circle cx="{{ $px }}" cy="{{ $py }}" r="3" fill="#fff" stroke="#10b981" stroke-width="2"/>
                    @endforeach
                @endif
            </svg>
            {{-- Month names under the bars, as text so Bangla shapes well everywhere. --}}
            <div class="mt-1 grid grid-cols-12 text-center text-[10px] sm:text-xs text-slate-500">
                @foreach ($signups as $i => $v)
                    <span @class(['font-semibold text-indigo-700' => $loop->last])>{{ $monthOf($i) }}</span>
                @endforeach
            </div>
            <div class="mt-4 grid grid-cols-2 gap-3 text-sm">
                <div class="rounded-xl bg-indigo-50/60 px-3 py-2">
                    <p class="text-xs text-slate-500">{{ __('admin.dashboard.chart_signups') }}, {{ __('admin.dashboard.year_total') }}</p>
                    <p class="font-semibold text-indigo-700">{{ $n(array_sum($signups)) }}</p>
                </div>
                @if ($seeMoney)
                    <div class="rounded-xl bg-emerald-50/60 px-3 py-2">
                        <p class="text-xs text-slate-500">{{ __('admin.dashboard.k_revenue_year') }}</p>
                        <p class="font-semibold text-emerald-700">{{ $money(array_sum($revenue)) }}</p>
                    </div>
                @endif
            </div>
        </section>

        <section class="rounded-2xl bg-white border border-slate-200/80 shadow-sm p-4 sm:p-5" aria-labelledby="plans-title">
            <div class="flex items-center justify-between gap-2">
                <h2 id="plans-title" class="font-semibold">{{ __('admin.dashboard.plans') }}</h2>
                <span class="text-[10px] rounded-full bg-slate-100 px-2 py-0.5 text-slate-500">{{ __('admin.dashboard.sample') }}</span>
            </div>
            <div class="mt-4 flex items-center gap-5">
                <svg viewBox="0 0 100 100" class="h-32 w-32 shrink-0 -rotate-90" aria-hidden="true">
                    <circle cx="50" cy="50" r="40" fill="none" stroke="#f1f5f9" stroke-width="14"/>
                    @foreach ($sample['plans'] as $plan)
                        @php $len = $plan['count'] / $planTotal * $circ; @endphp
                        <circle cx="50" cy="50" r="40" fill="none" stroke="{{ $plan['color'] }}" stroke-width="14" stroke-dasharray="{{ round($len, 2) }} {{ round($circ - $len, 2) }}" stroke-dashoffset="{{ round(-$offset, 2) }}"/>
                        @php $offset += $len; @endphp
                    @endforeach
                </svg>
                <div class="min-w-0">
                    <p class="text-xs text-slate-500">{{ __('admin.dashboard.plan_total') }}</p>
                    <p class="text-2xl font-semibold">{{ $n($planTotal) }}</p>
                </div>
            </div>
            <ul class="mt-4 space-y-2 text-sm">
                @foreach ($sample['plans'] as $plan)
                    <li class="flex items-center gap-2">
                        <span class="h-2.5 w-2.5 rounded-full shrink-0" style="background: {{ $plan['color'] }}"></span>
                        <span class="flex-1">{{ __('admin.dashboard.plan.'.$plan['key']) }}</span>
                        <span class="font-medium">{{ $n($plan['count']) }}</span>
                        <span class="w-10 text-right text-xs text-slate-500">{{ Display::number(round($plan['count'] / $planTotal * 100)) }}%</span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    {{-- Recent signups and review queue --}}
    <div class="mt-4 grid gap-4 lg:grid-cols-3">
        <section class="rounded-2xl bg-white border border-slate-200/80 shadow-sm lg:col-span-2 overflow-hidden" aria-labelledby="recent-title">
            <div class="flex items-center justify-between gap-2 px-4 sm:px-5 pt-4 sm:pt-5 pb-3">
                <h2 id="recent-title" class="font-semibold">{{ __('admin.dashboard.recent') }}</h2>
                <span class="text-[10px] rounded-full bg-slate-100 px-2 py-0.5 text-slate-500">{{ __('admin.dashboard.sample') }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-xs text-slate-500">
                        <tr>
                            <th class="text-left font-medium px-4 sm:px-5 py-2">{{ __('admin.dashboard.col_business') }}</th>
                            <th class="text-left font-medium px-3 py-2 hidden md:table-cell">{{ __('admin.dashboard.col_district') }}</th>
                            <th class="text-left font-medium px-3 py-2">{{ __('admin.dashboard.col_plan') }}</th>
                            <th class="text-right font-medium px-4 sm:px-5 py-2">{{ __('admin.dashboard.col_status') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($sample['recent'] as $row)
                            <tr>
                                <td class="px-4 sm:px-5 py-3">
                                    <div class="flex items-center gap-3">
                                        <span class="h-9 w-9 shrink-0 rounded-xl bg-indigo-50 text-indigo-700 grid place-items-center font-semibold">{{ mb_substr($row['name'], 0, 1) }}</span>
                                        <span class="min-w-0">
                                            <span class="block font-medium truncate">{{ $row['name'] }}</span>
                                            <span class="block text-xs text-slate-500 truncate">{{ $typeName($row['type']) }} · {{ $row['ago'] < 60 ? __('admin.dashboard.ago_min', ['count' => Display::number($row['ago'])]) : __('admin.dashboard.ago_hour', ['count' => Display::number(intdiv($row['ago'], 60))]) }}</span>
                                        </span>
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-slate-600 hidden md:table-cell">{{ $row['district'] }}</td>
                                <td class="px-3 py-3 text-slate-600 whitespace-nowrap">{{ __('admin.dashboard.plan.'.$row['plan']) }}</td>
                                <td class="px-4 sm:px-5 py-3 text-right">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $statusTone[$row['status']] }}">{{ __('admin.dashboard.status.'.$row['status']) }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-2xl bg-white border border-slate-200/80 shadow-sm p-4 sm:p-5" aria-labelledby="queue-title">
            <div class="flex items-center justify-between gap-2">
                <h2 id="queue-title" class="font-semibold">{{ __('admin.dashboard.queues') }}</h2>
                <span class="rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-xs font-semibold">{{ $n($queueTotal) }}</span>
            </div>
            <ul class="mt-3 space-y-2">
                @foreach ($sample['queues'] as $queue)
                    <li class="flex items-center gap-3 rounded-xl border border-slate-100 px-3 py-2.5">
                        <span class="h-8 w-8 rounded-lg bg-amber-50 text-amber-600 grid place-items-center shrink-0">@include('site.partials.icon', ['name' => $queue['icon'], 'class' => 'h-4 w-4'])</span>
                        <span class="flex-1 text-sm">{{ __('admin.dashboard.queue.'.$queue['key']) }}</span>
                        <span class="text-sm font-semibold">{{ $n($queue['count']) }}</span>
                    </li>
                @endforeach
            </ul>
            <p class="mt-3 text-[11px] text-slate-400">{{ __('admin.dashboard.sample') }}</p>
        </section>
    </div>

    {{-- Business types, system status, quick actions --}}
    <div class="mt-4 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        <section class="rounded-2xl bg-white border border-slate-200/80 shadow-sm p-4 sm:p-5" aria-labelledby="types-title">
            <h2 id="types-title" class="font-semibold">{{ __('admin.dashboard.types') }}</h2>
            @if ($types->isEmpty())
                <p class="mt-3 text-sm text-slate-500">{{ __('admin.dashboard.no_types') }}</p>
            @else
                <ul class="mt-3 space-y-3">
                    @foreach ($types as $type => $total)
                        <li>
                            <div class="flex justify-between text-sm"><span class="truncate">{{ $typeName($type) }}</span><span class="text-slate-500">{{ Display::number($total) }}</span></div>
                            <div class="mt-1 h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full rounded-full bg-indigo-500" style="width: {{ round($total / $typeTotal * 100) }}%"></div></div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="rounded-2xl bg-white border border-slate-200/80 shadow-sm p-4 sm:p-5" aria-labelledby="health-title">
            <div class="flex items-center justify-between gap-2">
                <h2 id="health-title" class="font-semibold">{{ __('admin.dashboard.health') }}</h2>
                @if (Route::has('admin.system_health.index'))
                    <a href="{{ route('admin.system_health.index') }}" class="text-xs font-medium text-indigo-600 hover:underline">{{ __('admin.dashboard.see_all') }}</a>
                @endif
            </div>
            <ul class="mt-3 divide-y divide-slate-100 text-sm">
                @foreach ($sample['health'] as $item)
                    <li class="py-2.5 flex items-center gap-3">
                        <span class="h-2.5 w-2.5 rounded-full shrink-0 {{ $healthTone[$item['state']] }}"></span>
                        <span class="flex-1">{{ __('admin.dashboard.health_items.'.$item['key']) }}</span>
                        <span class="text-xs text-slate-500">{{ __('admin.dashboard.health_state.'.$item['state']) }}</span>
                    </li>
                @endforeach
            </ul>
            <div class="mt-3 rounded-xl bg-slate-50 px-3 py-2.5 flex items-center gap-3">
                @include('site.partials.icon', ['name' => 'chat', 'class' => 'h-5 w-5 text-slate-500 shrink-0'])
                <span class="flex-1 text-sm">{{ __('admin.dashboard.tickets') }}</span>
                <span class="text-xs text-slate-600">{{ __('admin.dashboard.tickets_line', ['open' => Display::number($sample['tickets']['open']), 'urgent' => Display::number($sample['tickets']['urgent'])]) }}</span>
            </div>
        </section>

        <section class="rounded-2xl bg-white border border-slate-200/80 shadow-sm p-4 sm:p-5 md:col-span-2 lg:col-span-1" aria-labelledby="quick-title">
            <h2 id="quick-title" class="font-semibold">{{ __('admin.dashboard.quick') }}</h2>
            @php
                $quick = array_filter([
                    Access::allows('admin.admin_user.create') ? ['label' => __('admin.dashboard.q_admin'), 'icon' => 'key', 'url' => route('admin.admins.create')] : null,
                    Access::allows('admin.settings.view') ? ['label' => __('admin.dashboard.q_rules'), 'icon' => 'truck', 'url' => route('admin.settings.shop')] : null,
                    Access::allows('admin.master_data.view') ? ['label' => __('admin.dashboard.q_units'), 'icon' => 'box', 'url' => route('admin.units.index')] : null,
                    Access::allows('admin.sms.view') ? ['label' => __('admin.dashboard.q_sms'), 'icon' => 'chat', 'url' => null] : null,
                ]);
            @endphp
            <div class="mt-3 grid grid-cols-2 gap-3">
                @foreach ($quick as $action)
                    @if ($action['url'])
                        <a href="{{ $action['url'] }}" class="rounded-xl border border-slate-200 px-3 py-4 flex flex-col items-center gap-2 text-center text-sm hover:border-indigo-300 hover:bg-indigo-50/50">
                            <span class="h-10 w-10 rounded-xl bg-indigo-600 text-white grid place-items-center">@include('site.partials.icon', ['name' => $action['icon'], 'class' => 'h-5 w-5'])</span>
                            {{ $action['label'] }}
                        </a>
                    @else
                        <span class="rounded-xl border border-dashed border-slate-200 px-3 py-4 flex flex-col items-center gap-2 text-center text-sm text-slate-400" aria-disabled="true">
                            <span class="h-10 w-10 rounded-xl bg-slate-100 grid place-items-center">@include('site.partials.icon', ['name' => $action['icon'], 'class' => 'h-5 w-5'])</span>
                            {{ $action['label'] }} · {{ __('admin.menu.soon') }}
                        </span>
                    @endif
                @endforeach
            </div>
            <p class="mt-4 text-xs text-slate-500 flex gap-2">@include('site.partials.icon', ['name' => 'lock', 'class' => 'h-4 w-4 shrink-0 text-indigo-500']) {{ __('admin.dashboard.books_note') }}</p>
        </section>
    </div>

    <p class="mt-4 text-xs text-slate-400">{{ __('admin.sample_note') }}</p>
</x-layouts.admin>
