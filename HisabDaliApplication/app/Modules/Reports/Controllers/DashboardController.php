<?php

namespace App\Modules\Reports\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\Home\Support\Home;
use App\Modules\Parties\Models\Party;
use App\Modules\ProfitLoss\Support\ProfitService;
use App\Modules\Reports\Support\CardProvider;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Reports\Support\ReportSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * M23.03 Panel dashboard (PG-W03), replacing the batch-1 page of sample
 * figures. Added by hand.
 *
 *  - The cards are the registry cards this person may see (FR-M23.03-01,
 *    ReportRegistry::cards), in registry order; the dashboard holds no list.
 *  - Each card's provider runs on its own inside one read-only snapshot: a
 *    failing card shows MSG-M23.03-02 with a trace code and the others still
 *    show (FR-M23.03-03). A card with empty: hide and no rows is left out.
 *  - The period chips change only the period-aware cards (default this_month).
 *  - Without a card's money key the provider leaves amounts out (data entry
 *    sees counts).
 *  - Kept from the old page: greeting, date, quick actions (now real pages,
 *    each only with its key), first steps (now checked against real data) and the team.
 *
 * Reading writes nothing (FR-M23.03-14).
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        $business = CurrentBusiness::get();

        // Batch 32 (M53.01): a member of a family who may see only a part of the costs begins on that page.
        if (\App\Modules\Family\Support\FamilyRights::only($business)) {
            return redirect()->route('panel.family_costs.index');
        }

        $user = $request->user();
        $period = ReportPeriod::fromRequest($request, (string) ReportSettings::get('dashboard.default_preset'));

        $entries = ReportRegistry::cards($business, $user);
        // Batch 39 (M65): an agent has no customers who owe him; his floats have their own card.
        if ($business->type === 'mfs_agent' && ! ModuleSwitch::on($business, 'core.sales')) {
            $entries = array_values(array_filter($entries, fn (array $entry) => $entry['key'] !== 'core.report.dues'));
        }

        // Batch 43 (M73, M74), 44 (M75, M76): a school, a coaching centre, a tutor and a chamber sell nothing, and fees that are owed stand on their own card, not in the books: no "sold", no "to get: 0".
        if (in_array($business->type, ['school', 'coaching', 'tutor', 'doctor', 'diagnostic'], true) && ! ModuleSwitch::on($business, 'core.sales')) {
            $entries = array_values(array_filter($entries, fn (array $entry) => ! in_array($entry['key'], ['core.report.sales_expense', 'core.report.dues'], true)));
        }

        $cards = ProfitService::snapshot(fn () => array_values(array_filter(array_map(fn (array $entry) => self::fill($entry, $business, $user, $period), $entries))));

        $staff = Membership::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $hasEntries = Voucher::query()->exists();

        return view('reports::dashboard.index', [
            'business' => $business,
            'guide' => BusinessTypeCatalog::guide((string) $business->type),
            'period' => $period,
            'cards' => $cards,
            'hasPeriodCards' => collect($cards)->contains(fn ($c) => $c['entry']['period_aware']),
            'firstEntry' => ! $hasEntries,
            'staffActive' => (int) ($staff[Membership::ACTIVE] ?? 0),
            'staffInvited' => (int) ($staff[Membership::INVITED] ?? 0),
            'quick' => self::quick($business, $user),
            'steps' => self::steps($business, $user, (int) ($staff[Membership::ACTIVE] ?? 0) + (int) ($staff[Membership::INVITED] ?? 0), $hasEntries),
            'reportsUrl' => ReportRegistry::reports($business, $user) !== [] ? route('panel.reports.index') : null,
        ]);
    }

    /** One card with its data, or null when it is empty and declared empty: hide. */
    private static function fill(array $entry, $business, $user, ReportPeriod $period): ?array
    {
        try {
            /** @var CardProvider $provider */
            $provider = app($entry['provider']);
            $data = DB::transaction(fn () => $provider->card($business, $user, $period, (bool) $entry['money_visible']));
        } catch (Throwable $e) {
            $trace = Str::upper(Str::random(8));
            Log::error('dashboard card failed', ['card' => $entry['key'], 'trace' => $trace, 'error' => $e->getMessage()]);

            return ['entry' => $entry, 'status' => 'error', 'trace' => $trace, 'data' => []];
        }

        if (($data['empty'] ?? false) && $entry['empty'] === 'hide') {
            return null;
        }

        if ($entry['widget'] === 'list' && isset($data['rows'])) {
            $data['rows'] = array_slice($data['rows'], 0, max(1, (int) $entry['max_rows']));
        }

        $url = $entry['url'];
        if ($url && $entry['period_aware']) {
            $url .= (str_contains($url, '?') ? '&' : '?').http_build_query($period->query());
        }

        return ['entry' => $entry + ['open_url' => $url], 'status' => 'ok', 'trace' => null, 'data' => $data];
    }

    /** Quick actions: each needs its page to exist, its key and its module. */
    private static function quick($business, $user): array
    {
        // Batch 32 (M52): a person's or a family's own book has no sales.
        $rows = Home::is($business) ? [
            ['label' => __('home_money.write.expense'), 'icon' => 'minus', 'route' => 'panel.home_money.create', 'key' => 'home.personal.money.record', 'module' => 'home.personal'],
            ['label' => __('home_money.write.income'), 'icon' => 'plus', 'route' => 'panel.home_money.create', 'with' => ['kind' => 'income'], 'key' => 'home.personal.money.record', 'module' => 'home.personal'],
            ['label' => __('home_money.write.move'), 'icon' => 'cash', 'route' => 'panel.home_accounts.move', 'key' => 'home.personal.money.record', 'module' => 'home.personal'],
        ] : [
            ['label' => __('panel.dashboard.q_sale'), 'icon' => 'bag', 'route' => 'panel.sales.create', 'key' => 'core.sales.sale.create', 'module' => 'core.sales'],
            ['label' => __('panel.dashboard.q_expense'), 'icon' => 'doc', 'route' => 'panel.expenses.create', 'key' => 'core.ledger.expense.create', 'module' => 'core.ledger'],
            ['label' => __('panel.dashboard.q_collect'), 'icon' => 'cash', 'route' => 'panel.collections.create', 'key' => 'core.sales.collection.create', 'module' => 'core.sales'],
            ['label' => __('reports.dashboard.q_purchase'), 'icon' => 'truck', 'route' => 'panel.purchases.create', 'key' => 'core.purchase.purchase.create', 'module' => 'core.purchase'],
            ['label' => __('panel.dashboard.q_staff'), 'icon' => 'users', 'route' => 'panel.staff.create', 'key' => 'core.business.member.create', 'module' => 'core.business'],
        ];

        // Batch 33 (M54): in a mess the bazar, the money of the members and the meals are written; a member with a login has the own page.
        if ($business->type === 'mess') {
            $rows = [
                ['label' => __('mess_money.costs.bazar'), 'icon' => 'bag', 'route' => 'panel.mess_costs.create', 'key' => 'home.mess.cost.record', 'module' => 'home.mess'],
                ['label' => __('mess_money.money.give'), 'icon' => 'cash', 'route' => 'panel.mess_money.give', 'key' => 'home.mess.cost.record', 'module' => 'home.mess'],
                ['label' => __('mess_meals.title'), 'icon' => 'check', 'route' => 'panel.mess_meals.index', 'key' => 'home.mess.meal.record', 'module' => 'home.mess'],
                ['label' => __('panel.menu.my_mess'), 'icon' => 'home', 'route' => 'panel.my_mess.index', 'key' => 'home.mess.own.view', 'module' => 'home.mess'],
            ];
        }

        // Batch 51 (M50.06): the guard of a building opens the panel only for the gate book.
        if ($business->type === 'apartment' && \App\Modules\GateBook\Support\GateBook::isOn($business)) {
            array_unshift($rows, ['label' => __('gate_book.title'), 'icon' => 'key', 'route' => 'panel.gate_book.index', 'key' => 'community.building.visit.create', 'module' => 'community.building']);
        }

        // Batch 33 (M55): a landlord writes tenants, units and costs.
        if ($business->type === 'landlord') {
            $rows = [
                // Batch 34 (M55.03).
                ['label' => __('rent_bills.take.title'), 'icon' => 'cash', 'route' => 'panel.rent_bills.take', 'key' => 'home.rent.bill.record', 'module' => 'home.rent'],
                ['label' => __('rent_bills.title'), 'icon' => 'doc', 'route' => 'panel.rent_bills.index', 'key' => 'home.rent.bill.view', 'module' => 'home.rent'],
                ['label' => __('rent_tenants.form.new'), 'icon' => 'users', 'route' => 'panel.rent_tenants.create', 'key' => 'home.rent.tenant.manage', 'module' => 'home.rent'],
                ['label' => __('rent_units.form.new'), 'icon' => 'key', 'route' => 'panel.rent_units.create', 'key' => 'home.rent.unit.manage', 'module' => 'home.rent'],
                // Batch 34 (M55.06): the short form with the house on it.
                ['label' => __('rent_costs.title'), 'icon' => 'doc', 'route' => 'panel.rent_costs.create', 'key' => 'home.rent.repair.record', 'module' => 'home.rent'],
            ];
        }

        // Batch 34 (M56): a personal assistant: today, speaking, and what is to remember.
        if ($business->type === 'assistant') {
            $rows = [
                ['label' => __('panel.menu.my_day'), 'icon' => 'home', 'route' => 'panel.my_day.index', 'key' => 'home.assistant.task.view', 'module' => 'home.assistant'],
                ['label' => __('panel.menu.my_voice'), 'icon' => 'sparkle', 'route' => 'panel.my_voice.create', 'key' => 'home.assistant.voice.use', 'module' => 'home.assistant'],
                ['label' => __('my_bills.title'), 'icon' => 'cash', 'route' => 'panel.my_bills.index', 'key' => 'home.assistant.bill.view', 'module' => 'home.assistant'],
                ['label' => __('my_papers.form.new'), 'icon' => 'doc', 'route' => 'panel.my_papers.create', 'key' => 'home.assistant.paper.manage', 'module' => 'home.assistant'],
                ['label' => __('my_days.calendar.title'), 'icon' => 'calendar', 'route' => 'panel.my_days.calendar', 'key' => 'home.assistant.day.view', 'module' => 'home.assistant'],
            ];
        }

        // Batch 35 (M57): a poultry farm: the sheet of the evening, chicks, birds sold and eggs.
        if ($business->type === 'poultry') {
            $rows = [
                ['label' => __('poultry_daily.title'), 'icon' => 'check', 'route' => 'panel.poultry_daily.index', 'key' => 'agri.livestock.record.create', 'module' => 'M57'],
                ['label' => __('poultry_flocks.nav.eggs'), 'icon' => 'sparkle', 'route' => 'panel.poultry_eggs.index', 'key' => 'agri.livestock.record.create', 'module' => 'M57'],
                ['label' => __('poultry_flocks.nav.sales'), 'icon' => 'cash', 'route' => 'panel.poultry_sales.index', 'key' => 'agri.livestock.money.create', 'module' => 'M57'],
                ['label' => __('poultry_flocks.new'), 'icon' => 'plus', 'route' => 'panel.poultry_flocks.create', 'key' => 'agri.livestock.unit.manage', 'module' => 'M57'],
                ['label' => __('panel.dashboard.q_expense'), 'icon' => 'doc', 'route' => 'panel.expenses.create', 'key' => 'core.ledger.expense.create', 'module' => 'core.ledger'],
            ];
        }

        // Batch 47 (M85): a fish farm: the feed of today, fish sold, a sample weighed, a new cycle.
        if ($business->type === 'fish') {
            $rows = [
                ['label' => __('fish_cycles.do.daily'), 'icon' => 'check', 'route' => 'panel.fish_daily.index', 'key' => 'agri.livestock.record.create', 'module' => 'M85'],
                ['label' => __('fish_cycles.do.sell'), 'icon' => 'cash', 'route' => 'panel.fish_sales.create', 'key' => 'agri.livestock.money.create', 'module' => 'M85'],
                ['label' => __('fish_cycles.do.weight'), 'icon' => 'sparkle', 'route' => 'panel.fish_daily.weights', 'key' => 'agri.livestock.record.create', 'module' => 'M85'],
                ['label' => __('fish_cycles.new'), 'icon' => 'plus', 'route' => 'panel.fish_cycles.create', 'key' => 'agri.livestock.unit.manage', 'module' => 'M85'],
                ['label' => __('panel.dashboard.q_expense'), 'icon' => 'doc', 'route' => 'panel.expenses.create', 'key' => 'core.ledger.expense.create', 'module' => 'core.ledger'],
            ];
        }

        // Batch 35 (M58): a dairy farm: milk, feed, a cow that is ill, milk sold.
        if ($business->type === 'dairy') {
            $rows = [
                ['label' => __('dairy_cows.show.write_milk'), 'icon' => 'check', 'route' => 'panel.dairy_milk.index', 'key' => 'agri.livestock.record.create', 'module' => 'M58'],
                ['label' => __('dairy_cows.nav.feed'), 'icon' => 'bag', 'route' => 'panel.dairy_feed.index', 'key' => 'agri.livestock.record.create', 'module' => 'M58'],
                ['label' => __('milk_rounds.title'), 'icon' => 'cash', 'route' => 'panel.milk_rounds.index', 'key' => 'agri.livestock.milk.deliver', 'module' => 'M58'], // batch 36: milk to daily customers
                ['label' => __('dairy_cows.title'), 'icon' => 'heart', 'route' => 'panel.dairy_cows.index', 'key' => 'agri.livestock.unit.view', 'module' => 'M58'],
                ['label' => __('panel.dashboard.q_expense'), 'icon' => 'doc', 'route' => 'panel.expenses.create', 'key' => 'core.ledger.expense.create', 'module' => 'core.ledger'],
            ];
        }

        // Batch 36 (M59): a fattening farm: feed, weights, animals bought and sold.
        if ($business->type === 'cattle') {
            $rows = [
                ['label' => __('dairy_cows.nav.feed'), 'icon' => 'bag', 'route' => 'panel.fat_costs.index', 'key' => 'agri.livestock.record.create', 'module' => 'M59'],
                ['label' => __('fat_weights.write'), 'icon' => 'chart', 'route' => 'panel.fat_weights.index', 'key' => 'agri.livestock.record.create', 'module' => 'M59'],
                ['label' => __('fat_buys.new'), 'icon' => 'plus', 'route' => 'panel.fat_buys.create', 'key' => 'agri.livestock.money.create', 'module' => 'M59'],
                ['label' => __('fat_cattle.nav.sales'), 'icon' => 'cash', 'route' => 'panel.fat_sales.index', 'key' => 'agri.livestock.money.create', 'module' => 'M59'],
                ['label' => __('fat_cattle.title'), 'icon' => 'heart', 'route' => 'panel.fat_cattle.index', 'key' => 'agri.livestock.unit.view', 'module' => 'M59'],
            ];
        }

        // Batch 36 (M60): a feed and vet medicine shop: selling, goods that came, farmers and companies.
        if ($business->type === 'feed') {
            $rows = [
                ['label' => __('panel.dashboard.q_sale'), 'icon' => 'cash', 'route' => 'panel.sales.create', 'key' => 'core.sales.sale.create', 'module' => 'core.sales'],
                ['label' => __('feed_goods.arrived'), 'icon' => 'bag', 'route' => 'panel.purchases.create', 'key' => 'core.purchase.purchase.create', 'module' => 'core.purchase'],
                ['label' => __('feed_goods.nav.credits'), 'icon' => 'users', 'route' => 'panel.farmer_credits.index', 'key' => 'commerce.feed_shop.credit.view', 'module' => 'commerce.feed_shop'],
                ['label' => __('expiry_watch.title'), 'icon' => 'bell', 'route' => 'panel.expiry_watch.index', 'key' => 'core.inventory.lot.view', 'module' => 'commerce.feed_shop'], // batch 37
                ['label' => __('feed_goods.nav.companies'), 'icon' => 'doc', 'route' => 'panel.company_dues.index', 'key' => 'commerce.feed_shop.company.view', 'module' => 'commerce.feed_shop'],
            ];
        }

        // Batch 37 (M61): a rice mill, a cold storage or both: only what it does (MillKinds).
        if ($business->type === 'ricemill') {
            $rows = array_merge(\App\Modules\MillRuns\Support\MillKinds::does($business, 'mill') ? [
                ['label' => __('paddy_buys.new'), 'icon' => 'bag', 'route' => 'panel.paddy_buys.create', 'key' => 'core.purchase.purchase.create', 'module' => 'M61'],
                ['label' => __('mill_runs.new.mill'), 'icon' => 'cog', 'route' => 'panel.mill_runs.create', 'key' => 'agri.rice_mill.mill.record', 'module' => 'M61'],
            ] : [], \App\Modules\MillRuns\Support\MillKinds::does($business, 'storage') ? [
                ['label' => __('panel.dashboard.q_sacks_in'), 'icon' => 'box', 'route' => 'panel.cold_lots.create', 'key' => 'agri.rice_mill.storage.record', 'module' => 'M61'],
                ['label' => __('panel.dashboard.q_sacks_out'), 'icon' => 'arrow', 'route' => 'panel.cold_outs.index', 'key' => 'agri.rice_mill.storage.record', 'module' => 'M61'],
            ] : [], [
                ['label' => __('panel.dashboard.q_sale'), 'icon' => 'cash', 'route' => 'panel.sales.create', 'key' => 'core.sales.sale.create', 'module' => 'M61'],
                ['label' => __('panel.dashboard.q_mill_cost'), 'icon' => 'doc', 'route' => 'panel.mill_costs.index', 'key' => 'agri.rice_mill.cost.record', 'module' => 'M61'],
            ]);
        }

        // Batch 37 (M62): a shop of clothes with a tailor: selling, goods that came, sizes, orders and what is due.
        if ($business->type === 'clothing') {
            $rows = [
                ['label' => __('panel.dashboard.q_sale'), 'icon' => 'cash', 'route' => 'panel.sales.create', 'key' => 'core.sales.sale.create', 'module' => 'core.sales'],
                ['label' => __('cloth_goods.title'), 'icon' => 'tag', 'route' => 'panel.cloth_goods.index', 'key' => 'core.inventory.item.view', 'module' => 'commerce.tailoring'],
                ['label' => __('cloth_goods.nav.orders'), 'icon' => 'plus', 'route' => 'panel.tailor_orders.create', 'key' => 'commerce.tailoring.order.create', 'module' => 'commerce.tailoring'],
                ['label' => __('cloth_goods.nav.work'), 'icon' => 'check', 'route' => 'panel.tailor_work.index', 'key' => 'commerce.tailoring.work.manage', 'module' => 'commerce.tailoring'],
                ['label' => __('cloth_goods.nav.deliveries'), 'icon' => 'bag', 'route' => 'panel.tailor_deliveries.index', 'key' => 'commerce.tailoring.order.view', 'module' => 'commerce.tailoring'],
            ];

            // Batch 38 (M62.05): the season that runs now.
            if (($season = \App\Modules\EidSeasons\Support\Seasons::running($business)) !== null) {
                $rows[] = ['label' => $season->label(), 'icon' => 'sparkle', 'route' => 'panel.eid_seasons.show', 'with' => ['eidSeason' => (string) $season->getKey()], 'key' => 'core.sales.sale.view', 'module' => 'commerce.tailoring'];
            }
        }

        // Batch 38 (M63): a phone and electronics shop.
        if ($business->type === 'electronics') {
            $rows = [
                ['label' => __('panel.dashboard.q_sale'), 'icon' => 'cash', 'route' => 'panel.sales.create', 'key' => 'core.sales.sale.create', 'module' => 'core.sales'],
                ['label' => __('phone_goods.arrived'), 'icon' => 'box', 'route' => 'panel.purchases.create', 'key' => 'core.purchase.purchase.create', 'module' => 'core.purchase'],
                ['label' => __('phone_goods.take_repair'), 'icon' => 'cog', 'route' => 'panel.repairs.create', 'key' => 'commerce.phone_shop.repair.create', 'module' => 'commerce.phone_shop'],
                ['label' => __('phone_goods.nav.used'), 'icon' => 'bag', 'route' => 'panel.used_phones.index', 'key' => 'commerce.phone_shop.used.view', 'module' => 'commerce.phone_shop'],
                ['label' => __('serials.look_up'), 'icon' => 'tag', 'route' => 'panel.serials.index', 'key' => 'core.inventory.item.view', 'module' => 'commerce.phone_shop'],
            ];

            // Numbers that wait to be written come first.
            if (ReportAccess::holds($business, $user, 'commerce.phone_shop.serial.manage') && ($n = array_sum(array_column(\App\Modules\Serials\Support\StockCount::of($business), 'missing'))) > 0) {
                array_unshift($rows, ['label' => __('serials.dashboard', ['n' => \App\Support\Display::number($n)]), 'icon' => 'tag', 'route' => 'panel.serials.count', 'key' => 'core.inventory.stock.view', 'module' => 'commerce.phone_shop']);
            }
        }

        // Batch 38 (M64): a shop of building materials: selling, goods that came, goods for a site, dues by site, the reckoner.
        if ($business->type === 'hardware') {
            $rows = [
                ['label' => __('panel.dashboard.q_sale'), 'icon' => 'cash', 'route' => 'panel.sales.create', 'key' => 'core.sales.sale.create', 'module' => 'core.sales'],
                ['label' => __('build_goods.arrived'), 'icon' => 'bag', 'route' => 'panel.purchases.create', 'key' => 'core.purchase.purchase.create', 'module' => 'core.purchase'],
                ['label' => __('build_goods.home.give'), 'icon' => 'arrow', 'route' => 'panel.site_deliveries.create', 'key' => 'commerce.hardware.delivery.manage', 'module' => 'M64'],
                ['label' => __('build_goods.nav.sites'), 'icon' => 'users', 'route' => 'panel.site_credits.index', 'key' => 'commerce.hardware.site.view', 'module' => 'M64'],
                ['label' => __('build_goods.nav.reckon'), 'icon' => 'tag', 'route' => 'panel.build_goods.reckon', 'key' => 'core.inventory.item.view', 'module' => 'M64'],
                ['label' => __('build_goods.nav.quotes'), 'icon' => 'doc', 'route' => 'panel.build_quotes.index', 'key' => 'core.sales.quotation.view', 'module' => 'M64'], // batch 39
                ['label' => __('build_goods.nav.prices'), 'icon' => 'tag', 'route' => 'panel.price_changes.index', 'key' => 'core.inventory.item.view', 'module' => 'M64'],
            ];
        }

        // Batch 39 (M66): a shop of books and stationery: the counter (or the sale form without it), goods that came, a book, orders of schools, small goods.
        if ($business->type === 'books') {
            $rows = [
                ModuleSwitch::on($business, 'M14') && ReportAccess::holds($business, $user, 'commerce.pos.sale.create')
                    ? ['label' => __('small_goods.counter'), 'icon' => 'cash', 'route' => 'panel.pos.index', 'key' => 'commerce.pos.sale.create', 'module' => 'M14']
                    : ['label' => __('panel.dashboard.q_sale'), 'icon' => 'cash', 'route' => 'panel.sales.create', 'key' => 'core.sales.sale.create', 'module' => 'core.sales'],
                ['label' => __('book_goods.arrived'), 'icon' => 'box', 'route' => 'panel.purchases.create', 'key' => 'core.purchase.purchase.create', 'module' => 'core.purchase'],
                ['label' => __('book_goods.add'), 'icon' => 'plus', 'route' => 'panel.book_goods.create', 'key' => 'core.inventory.item.create', 'module' => 'M66'],
                ['label' => __('book_goods.nav.schools'), 'icon' => 'users', 'route' => 'panel.school_orders.index', 'key' => 'commerce.book_shop.school.view', 'module' => 'M66'],
                ['label' => __('book_goods.nav.small'), 'icon' => 'tag', 'route' => 'panel.small_goods.index', 'key' => 'core.inventory.item.view', 'module' => 'M66'],
                ['label' => __('book_goods.nav.season'), 'icon' => 'calendar', 'route' => 'panel.book_seasons.index', 'key' => 'commerce.book_shop.season.view', 'module' => 'M66'], // batch 40 (M66.04)
            ];
        }

        // Batch 40 (M68): a caterer, decorator or community centre: the calendar, a new booking, money, what was spent. Nothing of the sales module is needed.
        if ($business->type === 'catering') {
            $rows = [
                ['label' => __('event_bookings.calendar.title'), 'icon' => 'calendar', 'route' => 'panel.event_bookings.index', 'key' => 'service.events.booking.view', 'module' => 'M68'],
                ['label' => __('event_bookings.new'), 'icon' => 'plus', 'route' => 'panel.event_bookings.create', 'key' => 'service.events.booking.manage', 'module' => 'M68'],
                ['label' => __('event_money.take_title'), 'icon' => 'cash', 'route' => 'panel.event_money.index', 'key' => 'service.events.money.take', 'module' => 'M68'],
                ['label' => __('event_bookings.home.cost'), 'icon' => 'bag', 'route' => 'panel.event_costs.create', 'key' => 'service.events.cost.record', 'module' => 'M68'],
                ['label' => __('event_bookings.home.coming'), 'icon' => 'check', 'route' => 'panel.event_bookings.list', 'key' => 'service.events.booking.view', 'module' => 'M68'],
            ];
        }

        // Batch 41 (M70): a small factory: orders, what was made (the open orders), purchases, sales, what is in the store.
        if ($business->type === 'factory') {
            $rows = [
                ['label' => __('factory_orders.title'), 'icon' => 'cog', 'route' => 'panel.factory_orders.index', 'key' => 'commerce.factory.order.view', 'module' => 'M70'],
                ['label' => __('factory_orders.write_made'), 'icon' => 'plus', 'route' => 'panel.factory_orders.pick', 'key' => 'commerce.factory.order.record', 'module' => 'M70'],
                ['label' => __('factory_goods.bought'), 'icon' => 'bag', 'route' => 'panel.purchases.create', 'key' => 'core.purchase.purchase.create', 'module' => 'core.purchase'],
                ['label' => __('panel.dashboard.q_sale'), 'icon' => 'cash', 'route' => 'panel.sales.create', 'key' => 'core.sales.sale.create', 'module' => 'core.sales'],
                ['label' => __('factory_goods.titles.made'), 'icon' => 'box', 'route' => 'panel.factory_goods.index', 'key' => 'core.inventory.item.view', 'module' => 'M70'],
            ];
        }

        // Batch 42 (M72): a brick kiln: the three steps of the day, costs, money ahead, wages.
        if ($business->type === 'brick') {
            $rows = [
                ['label' => __('brick_seasons.buttons.raw'), 'icon' => 'plus', 'route' => 'panel.brick_seasons.raw', 'key' => 'commerce.brick.season.record', 'module' => 'M72'],
                ['label' => __('brick_seasons.buttons.load'), 'icon' => 'cog', 'route' => 'panel.brick_seasons.load', 'key' => 'commerce.brick.season.record', 'module' => 'M72'],
                ['label' => __('brick_seasons.buttons.out'), 'icon' => 'box', 'route' => 'panel.brick_seasons.out', 'key' => 'commerce.brick.season.record', 'module' => 'M72'],
                ['label' => __('brick_goods.sort'), 'icon' => 'grid', 'route' => 'panel.brick_goods.sort', 'key' => 'commerce.brick.stock.record', 'module' => 'M72'], // batch 43 (M72.04)
                ['label' => __('brick_sales.title'), 'icon' => 'truck', 'route' => 'panel.brick_sales.create', 'key' => 'core.sales.sale.create', 'module' => 'core.sales'], // batch 43 (M72.04)
                ['label' => __('brick_costs.new'), 'icon' => 'bag', 'route' => 'panel.brick_costs.create', 'key' => 'commerce.brick.cost.record', 'module' => 'M72'],
                ['label' => __('brick_seasons.nav.dadons'), 'icon' => 'users', 'route' => 'panel.brick_dadons.index', 'key' => 'commerce.brick.dadon.view', 'module' => 'M72'],
                ['label' => __('brick_seasons.nav.wages'), 'icon' => 'cash', 'route' => 'panel.brick_wages.index', 'key' => 'commerce.brick.wage.view', 'module' => 'M72'],
            ];
        }

        // Batch 43 (M73): a school or madrasa: admission, fees, dues, costs, donations, pay of the staff.
        if ($business->type === 'school') {
            $rows = [
                ['label' => __('coaching_batches.home.admit'), 'icon' => 'plus', 'route' => 'panel.school_students.create', 'key' => 'education.school.student.manage', 'module' => 'M73'],
                ['label' => __('coaching_batches.home.take'), 'icon' => 'cash', 'route' => 'panel.school_fees.index', 'key' => 'education.school.fee.take', 'module' => 'M73'],
                ['label' => __('coaching_batches.home.owed'), 'icon' => 'doc', 'route' => 'panel.school_fees.dues', 'key' => 'education.school.fee.view', 'module' => 'M73'],
                ['label' => __('coaching_batches.home.cost'), 'icon' => 'bag', 'route' => 'panel.school_costs.create', 'key' => 'education.school.cost.record', 'module' => 'M73'],
                ['label' => __('coaching_batches.home.gift'), 'icon' => 'heart', 'route' => 'panel.school_gifts.create', 'key' => 'education.school.gift.record', 'module' => 'M73'],
                ['label' => __('coaching_batches.home.pay'), 'icon' => 'users', 'route' => 'panel.school_pay.index', 'key' => 'education.school.pay.view', 'module' => 'M73'],
            ];
        }

        // Batch 44 (M75): a private tutor: today's lessons, taking money, a new student, dues.
        if ($business->type === 'tutor') {
            $rows = [
                ['label' => __('tutor_tuitions.home.today'), 'icon' => 'calendar', 'route' => 'panel.tutor_days.index', 'key' => 'education.tutor.lesson.view', 'module' => 'M75'],
                ['label' => __('tutor_tuitions.home.take'), 'icon' => 'cash', 'route' => 'panel.tutor_fees.index', 'key' => 'education.tutor.fee.take', 'module' => 'M75'],
                ['label' => __('tutor_tuitions.home.student'), 'icon' => 'plus', 'route' => 'panel.tutor_tuitions.create', 'key' => 'education.tutor.fee.manage', 'module' => 'M75'],
                ['label' => __('tutor_tuitions.home.owed'), 'icon' => 'doc', 'route' => 'panel.tutor_fees.dues', 'key' => 'education.tutor.fee.view', 'module' => 'M75'],
            ];
        }

        // Batch 43 (M74): a coaching centre: admission, fees, today's lessons, dues.
        if ($business->type === 'coaching') {
            $rows = [
                ['label' => __('coaching_batches.home.admit'), 'icon' => 'plus', 'route' => 'panel.coaching_students.create', 'key' => 'education.coaching.student.manage', 'module' => 'M74'],
                ['label' => __('coaching_batches.home.take'), 'icon' => 'cash', 'route' => 'panel.coaching_fees.index', 'key' => 'education.coaching.fee.take', 'module' => 'M74'],
                ['label' => __('edu_days.home'), 'icon' => 'check', 'route' => 'panel.coaching_days.index', 'key' => 'education.coaching.presence.view', 'module' => 'M74'],
                ['label' => __('coaching_batches.home.today'), 'icon' => 'calendar', 'route' => 'panel.coaching_batches.today', 'key' => 'education.coaching.batch.view', 'module' => 'M74'],
                ['label' => __('coaching_batches.home.owed'), 'icon' => 'doc', 'route' => 'panel.coaching_fees.dues', 'key' => 'education.coaching.fee.view', 'module' => 'M74'],
                ['label' => __('coaching_costs.home'), 'icon' => 'bag', 'route' => 'panel.coaching_costs.create', 'key' => 'education.coaching.cost.record', 'module' => 'M74'], // batch 44 (M74.05)
            ];
        }

        // Batch 44 (M76): a doctor's chamber: a serial, who is next, a fee, the income of the day.
        if ($business->type === 'doctor') {
            $rows = [
                ['label' => __('chamber_income.home.give'), 'icon' => 'plus', 'route' => 'panel.chamber_serials.index', 'key' => 'health.chamber.serial.record', 'module' => 'M76'],
                ['label' => __('chamber_income.home.next'), 'icon' => 'users', 'route' => 'panel.chamber_serials.index', 'key' => 'health.chamber.serial.view', 'module' => 'M76'],
                ['label' => __('chamber_income.home.take'), 'icon' => 'cash', 'route' => 'panel.chamber_fees.index', 'key' => 'health.chamber.fee.take', 'module' => 'M76'],
                ['label' => __('chamber_income.home.day'), 'icon' => 'chart', 'route' => 'panel.chamber_income.index', 'key' => 'health.chamber.income.view', 'module' => 'M76'],
            ];
        }

        // Batch 45 (M77): a diagnostic centre: a bill, money, papers, the income of the day.
        if ($business->type === 'diagnostic') {
            $rows = [
                ['label' => __('diag_income.home.new'), 'icon' => 'plus', 'route' => 'panel.diag_bills.create', 'key' => 'health.diagnostic.bill.record', 'module' => 'M77'],
                ['label' => __('diag_income.home.take'), 'icon' => 'cash', 'route' => 'panel.diag_bills.owed', 'key' => 'health.diagnostic.bill.record', 'module' => 'M77'],
                ['label' => __('diag_income.home.ready'), 'icon' => 'check', 'route' => 'panel.diag_ready.index', 'key' => 'health.diagnostic.ready.record', 'module' => 'M77'],
                ['label' => __('diag_income.home.day'), 'icon' => 'chart', 'route' => 'panel.diag_income.index', 'key' => 'health.diagnostic.income.view', 'module' => 'M77'],
            ];
        }

        // Batch 47 (M84): a garage: a job card, a vehicle, the work of today, bills.
        if ($business->type === 'garage') {
            $rows = [
                ['label' => __('garage_bills.home.job'), 'icon' => 'plus', 'route' => 'panel.garage_jobs.create', 'key' => 'service.garage.job.record', 'module' => 'M84'],
                ['label' => __('garage_bills.home.vehicle'), 'icon' => 'arrow', 'route' => 'panel.garage_vehicles.index', 'key' => 'service.garage.vehicle.view', 'module' => 'M84'],
                ['label' => __('garage_bills.home.work'), 'icon' => 'check', 'route' => 'panel.garage_work.index', 'key' => 'service.garage.work.record', 'module' => 'M84'],
                ['label' => __('garage_bills.home.bill'), 'icon' => 'cash', 'route' => 'panel.garage_bills.index', 'key' => 'service.garage.bill.record', 'module' => 'M84'],
            ];
        }

        // Batch 46 (M82): a restaurant: an order, a parcel, the kitchen, the market, the close of the day.
        if ($business->type === 'restaurant') {
            $rows = [
                ['label' => __('rest_days.home.order'), 'icon' => 'plus', 'route' => 'panel.rest_orders.index', 'key' => 'service.restaurant.order.view', 'module' => 'M82'],
                ['label' => __('rest_days.home.parcel'), 'icon' => 'bag', 'route' => 'panel.rest_orders.create', 'with' => ['kind' => 'parcel'], 'key' => 'service.restaurant.order.record', 'module' => 'M82'],
                ['label' => __('rest_days.home.kitchen'), 'icon' => 'check', 'route' => 'panel.rest_kitchen.index', 'key' => 'service.restaurant.kitchen.record', 'module' => 'M82'],
                ['label' => __('rest_days.home.market'), 'icon' => 'box', 'route' => 'panel.rest_market.create', 'key' => 'service.restaurant.market.record', 'module' => 'M82'],
                ['label' => __('rest_days.home.day'), 'icon' => 'chart', 'route' => 'panel.rest_day.index', 'key' => 'service.restaurant.report.view', 'module' => 'M82'],
            ];
        }

        // Batch 46 (M83): a pharmacy: the counter, another brand of a generic, medicine that came, expiry.
        if ($business->type === 'pharmacy') {
            $rows = [
                ['label' => __('med_report.home.sell'), 'icon' => 'cash', 'route' => 'panel.pos.index', 'key' => 'commerce.pos.sale.create', 'module' => 'M14'],
                ['label' => __('med_report.home.generic'), 'icon' => 'tag', 'route' => 'panel.med_goods.search', 'key' => 'core.inventory.item.view', 'module' => 'M83'],
                ['label' => __('med_report.home.buy'), 'icon' => 'bag', 'route' => 'panel.purchases.create', 'key' => 'core.purchase.purchase.create', 'module' => 'core.purchase'],
                ['label' => __('med_report.home.expiry'), 'icon' => 'bell', 'route' => 'panel.expiry_watch.index', 'key' => 'core.inventory.lot.view', 'module' => 'M83'],
            ];
        }

        // Batch 45 (M78): a vet clinic: a visit, an animal, medicine at the counter, vaccines.
        if ($business->type === 'vet') {
            $rows = [
                ['label' => __('vet_report.home.visit'), 'icon' => 'plus', 'route' => 'panel.vet_visits.create', 'key' => 'health.vet.visit.record', 'module' => 'M78'],
                ['label' => __('vet_report.home.animal'), 'icon' => 'heart', 'route' => 'panel.vet_animals.create', 'key' => 'health.vet.animal.manage', 'module' => 'M78'],
                ['label' => __('vet_report.home.sell'), 'icon' => 'cash', 'route' => 'panel.pos.index', 'key' => 'commerce.pos.sale.create', 'module' => 'M14'],
                ['label' => __('vet_report.home.vaccine'), 'icon' => 'shield', 'route' => 'panel.vet_vaccines.index', 'key' => 'health.vet.vaccine.view', 'module' => 'M78'],
            ];
        }

        // Batch 42 (M71): a furniture workshop: quotes and orders, wood measured, goods used, the showroom, instalments.
        if ($business->type === 'furniture') {
            $rows = [
                ['label' => __('furniture_makes.home.quotes'), 'icon' => 'doc', 'route' => 'panel.furniture_orders.index', 'key' => 'commerce.furniture.order.view', 'module' => 'M71'],
                ['label' => __('furniture_makes.home.order'), 'icon' => 'plus', 'route' => 'panel.furniture_orders.create', 'key' => 'commerce.furniture.order.manage', 'module' => 'M71'],
                ['label' => __('furniture_makes.home.measure'), 'icon' => 'cog', 'route' => 'panel.furniture_goods.measure', 'key' => 'commerce.furniture.make.view', 'module' => 'M71'],
                ['label' => __('furniture_makes.home.use'), 'icon' => 'bag', 'route' => 'panel.furniture_makes.create', 'with' => ['kind' => 'use'], 'key' => 'commerce.furniture.make.record', 'module' => 'M71'],
                ['label' => __('furniture_makes.home.showroom'), 'icon' => 'box', 'route' => 'panel.furniture_goods.showroom', 'key' => 'core.inventory.item.view', 'module' => 'M71'],
                ['label' => __('furniture_makes.home.plans'), 'icon' => 'calendar', 'route' => 'panel.sale_plans.index', 'key' => 'commerce.furniture.plan.view', 'module' => 'M71'],
            ];
        }

        // Batch 41 (M69): a hotel, guest house or resort: the calendar, a new booking, who comes and leaves, what goes on a room, the bills.
        if ($business->type === 'hotel') {
            $rows = [
                ['label' => __('hotel_bills.home.calendar'), 'icon' => 'calendar', 'route' => 'panel.hotel_stays.index', 'key' => 'service.hotel.booking.view', 'module' => 'M69'],
                ['label' => __('hotel_bills.home.new'), 'icon' => 'plus', 'route' => 'panel.hotel_stays.create', 'key' => 'service.hotel.booking.manage', 'module' => 'M69'],
                ['label' => __('hotel_bills.home.desk'), 'icon' => 'key', 'route' => 'panel.hotel_desk.index', 'key' => 'service.hotel.guest.view', 'module' => 'M69'],
                ['label' => __('hotel_bills.room.title'), 'icon' => 'bag', 'route' => 'panel.hotel_bills.room', 'key' => 'service.hotel.bill.record', 'module' => 'M69'],
                ['label' => __('hotel_bills.title'), 'icon' => 'cash', 'route' => 'panel.hotel_bills.index', 'key' => 'service.hotel.bill.view', 'module' => 'M69'],
            ];
        }

        // Batch 40 (M67): a bakery or sweet shop: the counter (or the sale form without it), what was made, the end of the day, orders for events, shops that take goods.
        if ($business->type === 'bakery') {
            $rows = [
                ModuleSwitch::on($business, 'M14') && ReportAccess::holds($business, $user, 'commerce.pos.sale.create')
                    ? ['label' => __('small_goods.counter'), 'icon' => 'cash', 'route' => 'panel.pos.index', 'key' => 'commerce.pos.sale.create', 'module' => 'M14']
                    : ['label' => __('panel.dashboard.q_sale'), 'icon' => 'cash', 'route' => 'panel.sales.create', 'key' => 'core.sales.sale.create', 'module' => 'core.sales'],
                ['label' => __('bake_batches.title'), 'icon' => 'plus', 'route' => 'panel.bake_batches.index', 'key' => 'commerce.bakery.batch.record', 'module' => 'M67'],
                ['label' => __('bake_days.title'), 'icon' => 'check', 'route' => 'panel.bake_days.index', 'key' => 'commerce.bakery.batch.record', 'module' => 'M67'],
                ['label' => __('bake_batches.home.orders'), 'icon' => 'calendar', 'route' => 'panel.bake_orders.index', 'key' => 'commerce.bakery.order.view', 'module' => 'M67'],
                ['label' => __('bake_batches.home.supplies'), 'icon' => 'truck', 'route' => 'panel.bake_supplies.index', 'key' => ReportAccess::holds($business, $user, 'commerce.bakery.supply.view') ? 'commerce.bakery.supply.view' : 'commerce.bakery.supply.record', 'module' => 'M67'],
            ];
        }

        // Batch 39 (M65): the counter of a mobile banking agent. No goods, no parties.
        if ($business->type === 'mfs_agent') {
            $rows = [
                ['label' => __('mfs_entries.kinds.in'), 'icon' => 'plus', 'route' => 'panel.mfs_entries.index', 'with' => ['kind' => 'in'], 'key' => 'commerce.mfs_agent.entry.create', 'module' => 'M65'],
                ['label' => __('mfs_entries.kinds.out'), 'icon' => 'minus', 'route' => 'panel.mfs_entries.index', 'with' => ['kind' => 'out'], 'key' => 'commerce.mfs_agent.entry.create', 'module' => 'M65'],
                ['label' => __('mfs_floats.nav.recharges'), 'icon' => 'chat', 'route' => 'panel.mfs_recharges.index', 'key' => 'commerce.mfs_agent.entry.create', 'module' => 'M65'],
                ['label' => __('mfs_floats.home_fill'), 'icon' => 'cash', 'route' => 'panel.mfs_floats.fill', 'key' => 'core.ledger.transfer.create', 'module' => 'M65'],
                ['label' => __('mfs_floats.home_match'), 'icon' => 'check', 'route' => 'panel.mfs_days.index', 'key' => 'commerce.mfs_agent.day.close', 'module' => 'M65'],
            ];
        }

        return array_values(array_map(fn ($r) => $r + ['url' => route($r['route'], $r['with'] ?? [])], array_filter($rows, fn ($r) => Route::has($r['route'])
            && ReportAccess::holds($business, $user, $r['key']) && ModuleSwitch::on($business, $r['module']))));
    }

    /** First steps (kept from the old page), now done when the data says so. */
    private static function steps($business, $user, int $team, bool $hasEntries): array
    {
        $url = fn (string $route, string $key) => Route::has($route) && ReportAccess::holds($business, $user, $key) ? route($route) : null;

        if (Home::is($business)) {
            return [
                ['label' => __('home_money.first.start'), 'done' => VoucherLine::query()->whereIn('voucher_id', Voucher::query()->select('id')->ofType('opening_balance')->posted())->exists(), 'url' => $url('panel.home_accounts.start', 'home.personal.money.manage')],
                ['label' => __('home_money.first.write'), 'done' => Voucher::query()->ofType(['expense', 'income'])->exists(), 'url' => $url('panel.home_money.create', 'home.personal.money.record')],
                ['label' => __('home_money.budget.make'), 'done' => DB::table('budgets')->where('business_id', $business->getKey())->exists(), 'url' => $url('panel.home_money.first_budget', 'core.report.budget.manage')],
            ];
        }

        // Batch 33 (M54, M55): a mess and a landlord have nothing to sell.
        $first = [
            'mess' => [['mess_members', 'panel.mess_members.create', 'home.mess.member.manage'], ['mess_meals', 'panel.mess_meals.index', 'home.mess.meal.record'], ['mess_costs', 'panel.mess_costs.create', 'home.mess.cost.record'], ['mess_costs_all', 'panel.mess_months.index', 'home.mess.account.view', 'mess_months']],
            'landlord' => [['rent_houses', 'panel.rent_houses.create', 'home.rent.unit.manage'], ['rent_units', 'panel.rent_units.many', 'home.rent.unit.manage'], ['rent_tenancies', 'panel.rent_tenants.create', 'home.rent.tenant.manage'],
                ['rent_agreements', 'panel.rent_agreements.index', 'home.rent.agreement.manage'], ['rent_bills', 'panel.rent_bills.index', 'home.rent.bill.record']], // batch 34
            // Batch 34 (M56).
            'assistant' => [['my_tasks', 'panel.my_tasks.index', 'home.assistant.task.manage'], ['my_bills', 'panel.my_bills.create', 'home.assistant.bill.manage', 'recurring_bills'], ['my_papers', 'panel.my_papers.create', 'home.assistant.paper.manage'], ['my_days', 'panel.my_days.create', 'home.assistant.day.manage']],
            // Batch 35 (M57): the last word says of what kind the rows have to be.
            'poultry' => [['poultry_flocks', 'panel.poultry_flocks.create', 'agri.livestock.unit.manage'], ['poultry_daily', 'panel.poultry_daily.index', 'agri.livestock.record.create', 'livestock_records', 'feed'], ['care_plans', 'panel.care_plans.index', 'agri.livestock.plan.manage'],
                ['poultry_sales', 'panel.poultry_sales.index', 'agri.livestock.money.create', 'livestock_trades', 'sale']],
            // Batch 35 (M58).
            'dairy' => [['dairy_cows', 'panel.dairy_cows.create', 'agri.livestock.unit.manage'], ['dairy_milk', 'panel.dairy_milk.index', 'agri.livestock.record.create', 'livestock_records', 'milk'], ['dairy_plans', 'panel.care_plans.index', 'agri.livestock.plan.manage', 'care_plans'],
                ['dairy_sales', 'panel.livestock_books.trades.index', 'agri.livestock.money.create', 'livestock_trades', 'sale']],
            // Batch 36 (M59).
            'cattle' => [['fat_cattle', 'panel.fat_buys.create', 'agri.livestock.money.create', 'livestock_units'], ['fat_costs', 'panel.fat_costs.index', 'agri.livestock.record.create', 'livestock_records', 'feed'], ['fat_weights', 'panel.fat_weights.index', 'agri.livestock.record.create', 'livestock_records', 'weight'],
                ['fat_sales', 'panel.fat_sales.index', 'agri.livestock.money.create', 'livestock_trades', 'sale']],
            // Batch 36 (M60).
            'feed' => [['feed_goods', 'panel.feed_goods.create', 'core.inventory.item.create'], ['company_terms', 'panel.company_dues.create', 'commerce.feed_shop.company.manage'], ['farmer_farms', 'panel.farmer_credits.index', 'commerce.feed_shop.credit.manage']],
            // Batch 37 (M61): the mill, the storage or both.
            'ricemill' => array_merge(\App\Modules\MillRuns\Support\MillKinds::does($business, 'mill') ? [['mill_goods', 'panel.mill_goods.index', 'core.inventory.item.create'], ['paddy_buys', 'panel.paddy_buys.create', 'core.purchase.purchase.create'], ['mill_runs', 'panel.mill_runs.create', 'agri.rice_mill.mill.record']] : [],
                \App\Modules\MillRuns\Support\MillKinds::does($business, 'storage') ? array_filter([['cold_rooms', 'panel.cold_rooms.index', 'agri.rice_mill.storage.manage'], ['cold_seasons', 'panel.cold_seasons.index', 'agri.rice_mill.storage.manage'], ['cold_lots', 'panel.cold_lots.index', 'agri.rice_mill.storage.record']], fn ($s) => Route::has($s[1])) : []),
            // Batch 41 (M70): the last word says of what kind the rows have to be.
            'factory' => [['factory_raw', 'panel.factory_goods.raw', 'core.inventory.item.create', 'factory_goods', 'raw'], ['factory_goods', 'panel.factory_goods.index', 'core.inventory.item.create', 'factory_goods', 'made'], ['factory_boms', 'panel.factory_boms.index', 'commerce.factory.bom.manage'], ['factory_orders', 'panel.factory_orders.index', 'commerce.factory.order.record']],
            // Batch 42 (M72).
            'brick' => [['brick_seasons', 'panel.brick_seasons.create', 'commerce.brick.season.manage'], ['brick_sardars', 'panel.brick_sardars.create', 'commerce.brick.dadon.manage'], ['brick_raws', 'panel.brick_seasons.raw', 'commerce.brick.season.record']],
            // Batch 43 (M73, M74).
            'school' => [['edu_groups', 'panel.school_classes.index', 'education.school.student.manage'], ['edu_fee_heads', 'panel.school_fee_heads.index', 'education.school.fee.manage'], ['edu_students', 'panel.school_students.create', 'education.school.student.manage']],
            'coaching' => [['edu_batches', 'panel.coaching_batches.create', 'education.coaching.batch.manage'], ['edu_fee_heads', 'panel.coaching_fee_heads.index', 'education.coaching.fee.manage'], ['edu_students', 'panel.coaching_students.create', 'education.coaching.student.manage']],
            // Batch 44 (M75): student, days and fee are one form; then a day taught and the first money.
            'tutor' => [['tutor_student', 'panel.tutor_tuitions.create', 'education.tutor.fee.manage', 'edu_batches'], ['tutor_day', 'panel.tutor_days.index', 'education.tutor.lesson.record', 'edu_sessions'], ['tutor_fee', 'panel.tutor_fees.index', 'education.tutor.fee.take', 'edu_receipts']],
            // Batch 44 (M76): the hours stand in the schedules.
            'doctor' => [['chamber_hours', 'panel.chamber_hours.index', 'health.chamber.hours.manage', 'schedules', 'chamber_time', 'schedule_type'], ['chamber_fee_rates', 'panel.chamber_fee_rates.index', 'health.chamber.fee.manage'], ['chamber_serials', 'panel.chamber_serials.index', 'health.chamber.serial.record']],
            // Batch 47 (M85): a pond, fish in it, the feed of a day.
            'fish' => [['fish_ponds', 'panel.fish_ponds.create', 'agri.livestock.unit.manage', 'livestock_units', 'pond', 'form'], ['fish_cycles', 'panel.fish_cycles.create', 'agri.livestock.unit.manage', 'livestock_batches'], ['fish_daily', 'panel.fish_daily.index', 'agri.livestock.record.create', 'livestock_records', 'feed']],
            // Batch 47 (M84).
            'garage' => [['garage_vehicles', 'panel.garage_vehicles.create', 'service.garage.vehicle.manage'], ['garage_works', 'panel.garage_works.index', 'service.garage.job.manage'], ['garage_mechanics', 'panel.garage_mechanics.create', 'service.garage.wage.manage'], ['garage_jobs', 'panel.garage_jobs.create', 'service.garage.job.record']],
            // Batch 46 (M82).
            'restaurant' => [['rest_dishes', 'panel.rest_menu.index', 'service.restaurant.menu.manage'], ['rest_tables', 'panel.rest_tables.index', 'service.restaurant.menu.manage'], ['rest_settings', 'panel.rest_settings.edit', 'service.restaurant.bill.manage', 'done' => \App\Modules\RestSettings\Support\RestSettings::answered($business)], ['rest_recipes', 'panel.rest_recipes.index', 'service.restaurant.recipe.manage', 'bake_recipes'], ['rest_orders', 'panel.rest_orders.index', 'service.restaurant.order.record']],
            // Batch 46 (M83).
            'pharmacy' => [['med_goods', 'panel.med_goods.create', 'core.inventory.item.create', 'med_details'], ['med_buy', 'panel.purchases.create', 'core.purchase.purchase.create', 'vouchers', 'purchase', 'voucher_type'], ['med_licence', 'panel.licences.index', 'core.document.document.view', 'documents', 'drug_license']],
            // Batch 45 (M77).
            'diagnostic' => [['diag_tests', 'panel.diag_tests.create', 'health.diagnostic.test.manage'], ['diag_bills', 'panel.diag_bills.create', 'health.diagnostic.bill.record'], ['diag_reagents', 'panel.diag_reagents.create', 'health.diagnostic.reagent.record']],
            // Batch 45 (M78).
            'vet' => [['vet_fees', 'panel.vet_fees.create', 'health.vet.fee.manage'], ['vet_animals', 'panel.vet_animals.create', 'health.vet.animal.manage'], ['vet_goods', 'panel.feed_goods.create', 'core.inventory.item.create', 'feed_goods']],
            // Batch 42 (M71).
            'furniture' => [['furniture_goods', 'panel.furniture_goods.index', 'core.inventory.item.create'], ['furniture_orders', 'panel.furniture_orders.create', 'commerce.furniture.order.manage'], ['furniture_makes', 'panel.furniture_makes.index', 'commerce.furniture.make.record']],
            // Batch 40 (M67).
            'bakery' => [['bake_goods', 'panel.bake_goods.index', 'core.inventory.item.create'], ['bake_recipes', 'panel.bake_recipes.index', 'commerce.bakery.recipe.manage'], ['bake_batches', 'panel.bake_batches.index', 'commerce.bakery.batch.record']],
            // Batch 40 (M68).
            'catering' => [['event_halls', 'panel.event_halls.index', 'service.events.package.manage'], ['event_packages', 'panel.event_packages.create', 'service.events.package.manage'], ['event_bookings', 'panel.event_bookings.create', 'service.events.booking.manage']],
            // Batch 41 (M69).
            'hotel' => [['hotel_room_types', 'panel.hotel_room_types.index', 'service.hotel.room.manage'], ['hotel_rooms', 'panel.hotel_rooms.index', 'service.hotel.room.manage'], ['hotel_stays', 'panel.hotel_stays.create', 'service.hotel.booking.manage']],
            // Batch 39 (M65).
            'mfs_agent' => [['mfs_floats', 'panel.mfs_floats.start', 'commerce.mfs_agent.float.manage'], ['mfs_entries', 'panel.mfs_entries.index', 'commerce.mfs_agent.entry.create'], ['mfs_days', 'panel.mfs_days.index', 'commerce.mfs_agent.day.close']],
            // Batch 38 (M64).
            'hardware' => [['build_goods', 'panel.build_goods.usual', 'core.inventory.item.create'], ['customer_sites', 'panel.customer_sites.create', 'commerce.hardware.site.manage'], ['site_deliveries', 'panel.site_deliveries.index', 'commerce.hardware.delivery.manage']],
            // Batch 39 (M66).
            'books' => [['book_goods', 'panel.book_goods.create', 'core.inventory.item.create'], ['small_keys', 'panel.small_keys.index', 'core.inventory.item.update'], ['schools', 'panel.schools.create', 'commerce.book_shop.school.manage']],
            // Batch 37 (M62).
            'clothing' => [['cloth_goods', 'panel.cloth_goods.create', 'core.inventory.item.create'], ['tailor_garments', 'panel.tailor_garments.index', 'commerce.tailoring.order.manage'], ['tailor_orders', 'panel.tailor_orders.create', 'commerce.tailoring.order.create']],
            // Batch 38 (M63).
            'electronics' => [['phone_goods', 'panel.phone_goods.create', 'core.inventory.item.create'], ['serial_units', 'panel.serials.index', 'commerce.phone_shop.serial.manage'], ['warranties', 'panel.sales.create', 'core.sales.sale.create']],
        ][$business->type] ?? null;

        if ($first !== null) {
            return array_map(fn (array $s) => ['label' => __('panel.dashboard.first.'.$s[0]), 'done' => $s['done'] ?? DB::table($s[3] ?? $s[0])->where('business_id', $business->getKey())->when(isset($s[4]), fn ($q) => $q->where($s[5] ?? 'kind', $s[4]))->exists(), 'url' => $url($s[1], $s[2])], $first);
        }

        $hasParty = class_exists(Party::class) ? Party::query()->exists() : false;
        $hasSale = Voucher::query()->where('voucher_type', 'sale')->exists();

        return [
            ['label' => __('panel.dashboard.business_made'), 'done' => true, 'url' => null],
            ['label' => __('panel.dashboard.step_staff'), 'done' => $team > 1, 'url' => $url('panel.staff.create', 'core.business.member.create')],
            ['label' => __('panel.dashboard.step_party'), 'done' => $hasParty, 'url' => $url('panel.parties.create', 'core.party.party.create')],
            ['label' => __('panel.dashboard.step_sale'), 'done' => $hasSale || ($hasEntries && ! ModuleSwitch::on($business, 'core.sales')), 'url' => ModuleSwitch::on($business, 'core.sales') ? $url('panel.sales.create', 'core.sales.sale.create') : null],
        ];
    }
}
