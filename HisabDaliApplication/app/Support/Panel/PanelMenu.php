<?php

namespace App\Support\Panel;

use App\Models\Business;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\ModuleRegistry\Support\BusinessModules;
use App\Modules\ModuleRegistry\Support\OldPapers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Fields\CustomFields;
use Illuminate\Support\Facades\Route;

/**
 * The panel's side menu (W-PANEL, FR-UI-15; PG-W03): Dashboard, the
 * business type's own menus, the common accounts every business has, and
 * Settings. Each entry shows only when the person holds its permission;
 * menus whose pages are not built yet open the "next step" page.
 */
class PanelMenu
{
    /**
     * @return list<array{key: string, label: string, items: list<array{key: string, label: string, url: string, active: bool, icon: string, soon: bool}>}>
     */
    public static function groups(Business $business): array
    {
        $en = app()->getLocale() === 'en';
        $type = BusinessTypeCatalog::guide($business->type);
        $groups = [];

        $groups[] = ['key' => 'main', 'label' => '', 'items' => [
            self::item('home', __('panel.menu.dashboard'), 'home', 'core.report.dashboard.view', route: 'panel.home'),
            self::item('ai_drafts', __('ai_drafts.title'), 'sparkle', 'ai.assistant.entry.create', route: 'panel.ai_drafts.create'),
            // Batch 11: entry from a photo of a paper (M36.03).
            self::item('ai_photos', __('ai_photos.title'), 'sparkle', 'ai.assistant.entry.create', route: 'panel.ai_photos.create'),
            // Batch 16: questions about the books (M36.04).
            BusinessModules::closed($business, 'M36') ? null : self::item('ai_questions', __('ai_questions.menu'), 'sparkle', 'ai.assistant.question.create', route: 'panel.ai_questions.index'),
            self::item('notifications', __('notifications.title'), 'bell', null, route: 'panel.notifications.index'),
        ]];

        if ($type) {
            $items = [];

            // Batch 49 (M31.02): the admin's words and order; the page behind a line is known by the English label of the code.
            foreach (self::typeLines($business, $type) as $i => $line) {
                $menu = ['en' => $line['key'] ?? $line['en']];
                $label = $en ? $line['en'] : $line['bn'];
                // A type's own stock menu ("Products and stock", "Parts stock" ...) opens the product list (M09).
                if (self::isStockMenu($menu['en'])) {
                    $items[] = self::item('items', $label, 'box', 'core.inventory.item.view', route: 'panel.items.index');
                    $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
                    $items[] = self::item('stores', __('panel.menu.stores'), 'shop', 'core.inventory.stock.view', route: 'panel.stores.index');
                    $items[] = self::item('online_stock', __('online_stock.menu'), 'bag', 'core.inventory.online.view', route: 'panel.online_allotments.index');
                    $items[] = self::item('lots', __('lots.title'), 'tag', 'core.inventory.lot.view', route: 'panel.lots.index');

                    continue;
                }
                // Batch 45: the plan has no page for these two steps of a laboratory (Plan/06), so no "next step" page is promised.
                if ($business->type === 'diagnostic' && in_array($menu['en'], ['Sample collection', 'Lab workflow'], true)) {
                    continue;
                }
                // A built page for this menu (batch 3: the farm menus open their own lists).
                // The same word can mean another page in another type ("Delivery"): "type:label" goes first (batch 27).
                if (($built = self::BUILT[$business->type.':'.$menu['en']] ?? self::BUILT[$menu['en']] ?? null) !== null) {
                    [$key, $icon, $permission, $route] = $built;
                    // Batch 49: a line an admin wrote with the words of another type's page opens it only with that page's module on.
                    if (($line['added'] ?? false) && ! self::opens($route, $business)) {
                        continue;
                    }
                    // The papers of the business itself (batch 37) also need the key of its details.
                    if ($key === 'licences' && ! Access::allows('core.business.profile.view')) {
                        continue;
                    }
                    // Batch 40: who only writes there finds the page too.
                    isset(self::OR_WRITES[$key]) && ! Access::allows($permission) && $permission = self::OR_WRITES[$key];
                    $items[] = self::item($key, $label, $icon, $permission, route: $route);

                    continue;
                }
                // A line an admin added has no page of its own: nothing is promised.
                if ($line['added'] ?? false) {
                    continue;
                }
                $items[] = self::item('type-'.$i, $label, 'grid', null);
            }

            // Batch 26: packages and cards (M42.03), cosmetics used (M42.05), reminders (M42.06) of a salon.
            if (in_array('M42', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('salon_packages', __('panel.menu.salon_packages'), 'tag', 'service.salon.package.view', route: 'panel.salon_packages.index');
                $items[] = self::item('salon_supplies', __('panel.menu.salon_supplies'), 'box', 'service.salon.supply.view', route: 'panel.salon_supplies.index');
                $items[] = self::item('salon_reminders', __('panel.menu.salon_reminders'), 'chat', 'service.salon.reminder.manage', route: 'panel.salon_reminders.index');
                // The own commission of a staff member with a login (M42.04).
                \App\Modules\SalonServices\Support\Staff::behind(\App\Support\Access\CurrentBusiness::membership()) && $items[] = self::item('my_commission', __('salon_commission.mine.title'), 'cash', null, route: 'panel.my_commission.index');
            }

            // Batch 27: prices (M43.02), compensation (M43.05) and SMS (M43.06) of a laundry.
            if (in_array('M43', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('laundry_prices', __('panel.menu.laundry_prices'), 'tag', 'service.laundry.price.view', route: 'panel.laundry_prices.index');
                $items[] = self::item('laundry_claims', __('panel.menu.laundry_claims'), 'shield', 'service.laundry.claim.view', route: 'panel.laundry_claims.index');
                $items[] = self::item('laundry_sms', __('panel.menu.laundry_sms'), 'chat', 'service.laundry.order.view', route: 'panel.laundry_sms.index');
            }

            // Batch 28: reminders of a travel agency (M44.06), costs of sites and profit of projects (M45.02, M45.06), rates of a press (M46.02).
            if (in_array('M44', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('travel_reminders', __('panel.menu.travel_reminders'), 'bell', 'service.travel.booking.view', route: 'panel.travel_reminders.index');
            }
            if (in_array('M45', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('con_costs', __('panel.menu.con_costs'), 'cash', 'service.contractor.cost.view', route: 'panel.con_costs.index');
                $items[] = self::item('con_profit', __('panel.menu.con_profit'), 'chart', 'service.contractor.profit.view', route: 'panel.con_profit.index');
            }
            if (in_array('M46', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('press_rates', __('panel.menu.press_rates'), 'tag', 'service.press.rate.manage', route: 'panel.press_rates.index');
            }

            // Batch 29: work a press gives outside (M46.05), hours and profit of a freelancer (M47.01, M47.06), members of a mosque (M48.01).
            if (in_array('M46', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('press_outside', __('panel.menu.press_outside'), 'arrow', 'service.press.outside.view', route: 'panel.press_outside.index');
            }
            if (in_array('M47', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('free_time', __('panel.menu.free_time'), 'clock', 'service.freelance.time.record', route: 'panel.free_time.index');
                $items[] = self::item('free_profit', __('panel.menu.free_profit'), 'chart', 'service.freelance.profit.view', route: 'panel.free_profit.index');
                // The own pay of a member of the team with a login (M47.04).
                \App\Modules\FreeTeam\Support\People::behind(\App\Support\Access\CurrentBusiness::membership()) && $items[] = self::item('my_team_pay', __('free_team.mine.title'), 'cash', null, route: 'panel.free_team.mine');
            }
            if (in_array('M48', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('mosque_members', __('panel.menu.mosque_members'), 'users', 'community.mosque.member.view', route: 'panel.mosque_members.index');
                // Batch 30: costs and building work (M48.04), assets and waqf land (M48.07).
                $items[] = self::item('mosque_costs', __('panel.menu.mosque_costs'), 'doc', 'community.mosque.cost.view', route: 'panel.mosque_costs.index');
                $items[] = self::item('mosque_assets', __('panel.menu.mosque_assets'), 'home', 'community.mosque.asset.view', route: 'panel.mosque_assets.index');
            }
            // Batch 30: passbooks (M49.04) and loans (M49.03) of an association.
            if (in_array('M49', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('coop_passbook', __('panel.menu.coop_passbook'), 'doc', 'community.association.passbook.view', route: 'panel.coop_passbook.index');
                $items[] = self::item('coop_loans', __('panel.menu.coop_loans'), 'cash', 'community.association.loan.view', route: 'panel.coop_loans.index');
                // Batch 31: its committee (M49.06).
                $items[] = self::item('committees', __('panel.menu.committees'), 'shield', 'community.association.committee.view', route: 'panel.committees.index');
            }
            // Batch 31: meetings of a mosque; reserve fund, big repairs, committee and meetings of a building (M50); donors, subscriptions, committee and meetings of a club (M51).
            if (in_array('M48', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('meetings', __('panel.menu.meetings'), 'calendar', 'community.mosque.meeting.view', route: 'panel.meetings.index');
            }
            if (in_array('M50', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('funds', __('panel.menu.building_funds'), 'tag', 'community.building.fund.view', route: 'panel.funds.index');
                $items[] = self::item('building_works', __('panel.menu.building_works'), 'check', 'community.building.cost.view', route: 'panel.building_works.index');
                $items[] = self::item('committees', __('panel.menu.committees'), 'shield', 'community.building.committee.view', route: 'panel.committees.index');
                $items[] = self::item('meetings', __('panel.menu.meetings'), 'calendar', 'community.building.meeting.view', route: 'panel.meetings.index');
                // Batch 51 (M50.06): the guard may only write, the owner of the settings may only set.
                $items[] = self::item('gate_book', __('panel.menu.gate_book'), 'key', match (true) { Access::allows('community.building.visit.create') => 'community.building.visit.create', Access::allows('community.building.visit.view') => 'community.building.visit.view', default => 'community.building.gate.setting' }, route: 'panel.gate_book.index');
            }
            if (in_array('M51', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('club_donors', __('panel.menu.club_donors'), 'heart', 'community.club.donor.view', route: 'panel.club_donors.index');
                $items[] = self::item('club_dues', __('panel.menu.club_dues'), 'cash', 'community.club.member.view', route: 'panel.club_dues.index');
                $items[] = self::item('committees', __('panel.menu.committees'), 'shield', 'community.club.committee.view', route: 'panel.committees.index');
                $items[] = self::item('meetings', __('panel.menu.meetings'), 'calendar', 'community.club.meeting.view', route: 'panel.meetings.index');
            }

            // Batch 32: the rest of a person's or a family's own book (M52).
            if (in_array('M52', CustomFields::modulesOn($business), true)) {
                array_unshift($items, self::item('home_money', __('panel.menu.home_money'), 'home', 'home.personal.money.view', route: 'panel.home_money.index'));
                $items[] = self::item('home_accounts', __('panel.menu.home_accounts'), 'cash', 'home.personal.money.view', route: 'panel.home_accounts.index');
                $items[] = self::item('home_savings', __('panel.menu.home_savings'), 'heart', 'home.personal.saving.view', route: 'panel.home_savings.index');
                $items[] = self::item('home_lending', __('panel.menu.home_lending'), 'users', 'home.personal.lending.view', route: 'panel.home_lending.index');
                $items[] = self::item('home_reports', __('panel.menu.home_reports'), 'chart', 'home.personal.report.view', route: 'panel.home_reports.index');
                $items[] = self::item('home_tax', __('panel.menu.home_tax'), 'doc', 'home.personal.tax.view', route: 'panel.home_tax.index');
                $items[] = self::item('home_privacy', __('panel.menu.home_privacy'), 'shield', 'home.personal.privacy.manage', route: 'panel.home_privacy.edit');
            }

            // Batch 33: the rest of a family (M53.03 to M53.05), a mess (M54) and a landlord (M55).
            if (in_array('M53', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('family_year', __('panel.menu.family_year'), 'calendar', 'home.family.year.view', route: 'panel.family_year.index');
                $items[] = self::item('family_remits', __('panel.menu.family_remits'), 'arrow', 'home.family.remit.view', route: 'panel.family_remits.index');
                $items[] = self::item('family_summary', __('panel.menu.family_summary'), 'chart', 'home.family.summary.view', route: 'panel.family_summary.index');
            }
            if (in_array('M54', CustomFields::modulesOn($business), true)) {
                array_unshift($items, self::item('my_mess', __('panel.menu.my_mess'), 'home', 'home.mess.own.view', route: 'panel.my_mess.index'));
                $items[] = self::item('mess_money', __('panel.menu.mess_money'), 'cash', 'home.mess.cost.view', route: 'panel.mess_money.index');
                $items[] = self::item('mess_turns', __('panel.menu.mess_turns'), 'clock', 'home.mess.meal.view', route: 'panel.mess_turns.index');
                $items[] = self::item('mess_rooms', __('panel.menu.mess_rooms'), 'key', 'home.mess.member.view', route: 'panel.mess_rooms.index');
                $items[] = self::item('mess_manager', __('panel.menu.mess_manager'), 'shield', 'home.mess.member.view', route: 'panel.mess_manager.index');
                $items[] = self::item('home_privacy', __('panel.menu.home_privacy'), 'shield', 'home.mess.privacy.manage', route: 'panel.home_privacy.edit');
            }
            if (in_array('M55', CustomFields::modulesOn($business), true)) {
                // Batch 34 (M55.03 to M55.06).
                $items[] = self::item('rent_dues', __('panel.menu.rent_dues'), 'clock', 'home.rent.bill.view', route: 'panel.rent_dues.index');
                $items[] = self::item('rent_charges', __('panel.menu.rent_charges'), 'tag', 'home.rent.bill.view', route: 'panel.rent_charges.index');
                $items[] = self::item('rent_advances', __('panel.menu.rent_advances'), 'key', 'home.rent.advance.view', route: 'panel.rent_advances.index');
                $items[] = self::item('rent_profit', __('panel.menu.rent_profit'), 'chart', 'home.rent.report.view', route: 'panel.rent_profit.index');
                $items[] = self::item('rent_taxes', __('panel.menu.rent_taxes'), 'calendar', 'home.rent.tax.view', route: 'panel.rent_taxes.index');
                $items[] = self::item('home_privacy', __('panel.menu.home_privacy'), 'shield', 'home.rent.privacy.manage', route: 'panel.home_privacy.edit');
            }
            // Batch 34: a personal assistant (M56); today's page first.
            if (in_array('M56', CustomFields::modulesOn($business), true)) {
                array_unshift($items, self::item('my_day', __('panel.menu.my_day'), 'home', 'home.assistant.task.view', route: 'panel.my_day.index'),
                    self::item('my_voice', __('panel.menu.my_voice'), 'sparkle', 'home.assistant.voice.use', route: 'panel.my_voice.create'));
                $items[] = self::item('home_privacy', __('panel.menu.home_privacy'), 'shield', 'home.assistant.privacy.manage', route: 'panel.home_privacy.edit');
            }

            // Batch 35: the rest of a poultry farm (M57) and a dairy farm (M58).
            if (in_array('M57', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('poultry_eggs', __('panel.menu.poultry_eggs'), 'sparkle', 'agri.livestock.unit.view', route: 'panel.poultry_eggs.index');
                $items[] = self::item('poultry_profit', __('panel.menu.poultry_profit'), 'chart', 'agri.livestock.profit.view', route: 'panel.poultry_profit.index');
                $items[] = self::item('feed_dealers', __('panel.menu.feed_dealers'), 'users', 'agri.livestock.dealer.view', route: 'panel.feed_dealers.index');
            }
            if (in_array('M58', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('dairy_breeding', __('panel.menu.dairy_breeding'), 'calendar', 'agri.livestock.unit.view', route: 'panel.dairy_breeding.index');
                $items[] = self::item('care_plans', __('panel.menu.care_plans'), 'calendar', 'agri.livestock.plan.view', route: 'panel.care_plans.index');
                $items[] = self::item('dairy_costs', __('panel.menu.dairy_costs'), 'chart', 'agri.livestock.profit.view', route: 'panel.dairy_costs.index');
                // Batch 36 (M58.05, M58.06).
                $items[] = self::item('milk_customers', __('panel.menu.milk_customers'), 'users', 'agri.livestock.milk.view', route: 'panel.milk_customers.index');
                $items[] = self::item('milk_bills', __('panel.menu.milk_bills'), 'doc', 'agri.livestock.milk.view', route: 'panel.milk_bills.index');
                $items[] = self::item('cow_profit', __('panel.menu.cow_profit'), 'chart', 'agri.livestock.profit.view', route: 'panel.cow_profit.index');
            }
            // Batch 36: the rest of cattle fattening (M59) and of a feed shop (M60).
            if (in_array('M59', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('buyer_advances', __('panel.menu.buyer_advances'), 'key', 'agri.livestock.money.create', route: 'panel.buyer_advances.index');
                $items[] = self::item('care_plans', __('panel.menu.care_plans'), 'calendar', 'agri.livestock.plan.view', route: 'panel.care_plans.index');
                $items[] = self::item('fat_profit', __('panel.menu.fat_profit'), 'chart', 'agri.livestock.profit.view', route: 'panel.fat_profit.index');
            }
            if (in_array('M60', CustomFields::modulesOn($business), true)) {
                // Batch 37 (M60.04): what will soon be out of date.
                $items[] = self::item('expiry_watch', __('panel.menu.expiry_watch'), 'bell', 'core.inventory.lot.view', route: 'panel.expiry_watch.index');
                $items[] = self::item('items', __('panel.menu.feed_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
                $items[] = self::item('lots', __('lots.title'), 'tag', 'core.inventory.lot.view', route: 'panel.lots.index');
            }

            // Batch 37: the rest of a rice mill and cold storage (M61) and of a clothing shop (M62).
            if (in_array('M61', CustomFields::modulesOn($business), true)) {
                $items[] = self::item('sack_advances', __('panel.menu.sack_advances'), 'key', 'agri.rice_mill.advance.view', route: 'panel.sack_advances.index');
                $items[] = self::item('items', __('panel.menu.mill_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
                $items[] = self::item('mill_settings', __('mill_runs.settings.title'), 'cog', 'agri.rice_mill.mill.manage', route: 'panel.mill_settings.edit');
                // Who only mills has no sacks of others, who only stores buys no paddy (App\Modules\MillRuns\Support\MillKinds).
                $items = \App\Modules\MillRuns\Support\MillKinds::menu($business, $items);
            }
            $on = CustomFields::modulesOn($business); // looked up once for the three below
            if (in_array('M62', $on, true)) {
                $items[] = self::item('tailor_sms', __('panel.menu.tailor_sms'), 'chat', 'commerce.tailoring.order.view', route: 'panel.tailor_sms.index');
                $items[] = self::item('eid_seasons', __('panel.menu.eid_seasons'), 'sparkle', 'core.sales.sale.view', route: 'panel.eid_seasons.index'); // batch 38 (M62.05)
                $items[] = self::item('items', __('panel.menu.cloth_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            // Batch 38: the rest of a phone shop (M63) and of a building materials shop (M64).
            if (in_array('M63', $on, true)) {
                $items[] = self::item('repair_work', __('panel.menu.repair_work'), 'check', 'commerce.phone_shop.repair.work', route: 'panel.repair_work.index');
                $items[] = self::item('items', __('panel.menu.phone_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            if (in_array('M64', $on, true)) {
                $items[] = self::item('build_goods', __('panel.menu.build_goods'), 'tag', 'core.inventory.item.view', route: 'panel.build_goods.index');
                $items[] = self::item('items', __('panel.menu.build_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            // Batch 39 (M66): many small goods at once and their barcodes. Its season (M66.04) has a line of its own (batch 40).
            if (in_array('M66', $on, true)) {
                $items[] = self::item('small_goods', __('panel.menu.small_goods'), 'sparkle', 'core.inventory.item.view', route: 'panel.small_goods.index');
                $items[] = self::item('items', __('panel.menu.book_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            // Batch 40: what else a bakery (M67) and a caterer (M68) have.
            if (in_array('M67', $on, true)) {
                $items[] = self::item('baker_wages', __('panel.menu.baker_wages'), 'cash', 'commerce.bakery.wage.view', route: 'panel.baker_wages.index');
                $items[] = self::item('bake_goods', __('panel.menu.bake_goods'), 'tag', 'core.inventory.item.view', route: 'panel.bake_goods.index');
                $items[] = self::item('items', __('panel.menu.bake_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            if (in_array('M68', $on, true)) {
                $items[] = self::item('event_halls', __('panel.menu.event_halls'), 'home', 'service.events.package.view', route: 'panel.event_halls.index');
                $items[] = self::item('event_gears', __('panel.menu.event_gears'), 'box', 'service.events.gear.view', route: 'panel.event_gears.index'); // batch 41 (M68.05, M68.06)
                $items[] = self::item('gear_hires', __('panel.menu.gear_hires'), 'truck', 'service.events.hire.view', route: 'panel.gear_hires.index');
                $items[] = self::item('event_profits', __('panel.menu.event_profits'), 'chart', 'service.events.profit.view', route: 'panel.event_profits.index');
                $items[] = self::item('items', __('panel.menu.event_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            // Batch 41: what else a hotel (M69) and a factory (M70) have.
            if (in_array('M69', $on, true)) {
                $items[] = self::item('hotel_guests', __('panel.menu.hotel_guests'), 'doc', 'service.hotel.guest.view', route: 'panel.hotel_guests.index');
                $items[] = self::item('hotel_reports', __('panel.menu.hotel_reports'), 'chart', 'service.hotel.report.view', route: 'panel.hotel_reports.index');
                $items[] = self::item('items', __('panel.menu.hotel_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            if (in_array('M70', $on, true)) {
                $items[] = self::item('factory_wages', __('panel.menu.factory_wages'), 'cash', 'commerce.factory.wage.view', route: 'panel.factory_wages.index'); // batch 42 (M70.03)
                $items[] = self::item('items', __('panel.menu.factory_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            // Batch 42: what else a furniture workshop (M71) and a brick kiln (M72) have.
            if (in_array('M71', $on, true)) {
                $items[] = self::item('furniture_wages', __('panel.menu.furniture_wages'), 'cash', 'commerce.furniture.wage.view', route: 'panel.furniture_wages.index');
                $items[] = self::item('furniture_goods', __('panel.menu.furniture_goods'), 'tag', 'core.inventory.item.view', route: 'panel.furniture_goods.index');
                $items[] = self::item('items', __('panel.menu.furniture_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            if (in_array('M72', $on, true)) {
                $items[] = self::item('brick_goods', __('panel.menu.brick_goods'), 'tag', 'commerce.brick.stock.view', route: 'panel.brick_goods.index'); // batch 43 (M72.04)
                $items[] = self::item('brick_dadons', __('panel.menu.brick_dadons'), 'users', 'commerce.brick.dadon.view', route: 'panel.brick_dadons.index');
                $items[] = self::item('brick_wages', __('panel.menu.brick_wages'), 'cash', 'commerce.brick.wage.view', route: 'panel.brick_wages.index');
                $items[] = self::item('items', __('panel.menu.brick_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            // Batch 43: what else a school or madrasa (M73) and a coaching centre (M74) have.
            if (in_array('M73', $on, true)) {
                $items[] = self::item('school_gifts', __('panel.menu.school_gifts'), 'heart', 'education.school.gift.view', route: 'panel.school_gifts.index');
                $items[] = self::item('school_costs', __('panel.menu.school_costs'), 'doc', 'education.school.cost.view', route: 'panel.school_costs.index');
                $items[] = self::item('funds', __('panel.menu.school_funds'), 'tag', 'education.school.fund.view', route: 'panel.funds.index');
                $items[] = self::item('school_report', __('panel.menu.school_report'), 'chart', 'education.school.report.view', route: 'panel.school_report.index');
            }
            if (in_array('M74', $on, true)) {
                $items[] = self::item('coaching_fee_heads', __('panel.menu.coaching_fee_heads'), 'tag', 'education.coaching.fee.manage', route: 'panel.coaching_fee_heads.index');
                $items[] = self::item('coaching_messages', __('panel.menu.coaching_messages'), 'chat', 'education.coaching.message.send', route: 'panel.coaching_messages.index');
                $items[] = self::item('coaching_report', __('panel.menu.coaching_report'), 'chart', 'education.coaching.report.view', route: 'panel.coaching_report.index');
                // Batch 44 (M74.04, M74.05).
                $items[] = self::item('coaching_pay', __('panel.menu.coaching_pay'), 'users', 'education.coaching.pay.view', route: 'panel.coaching_pay.index');
                $items[] = self::item('coaching_costs', __('panel.menu.coaching_costs'), 'doc', 'education.coaching.cost.view', route: 'panel.coaching_costs.index');
                $items[] = self::item('coaching_profit', __('panel.menu.coaching_profit'), 'chart', 'education.coaching.profit.view', route: 'panel.coaching_profit.index');
            }
            // Batch 44: what else a private tutor (M75) and a doctor's chamber (M76) have.
            if (in_array('M75', $on, true)) {
                $items[] = self::item('tutor_messages', __('panel.menu.tutor_messages'), 'chat', 'education.tutor.message.send', route: 'panel.tutor_messages.index');
                $items[] = self::item('tutor_report', __('panel.menu.tutor_report'), 'chart', 'education.tutor.report.view', route: 'panel.tutor_report.index');
            }
            if (in_array('M76', $on, true)) {
                $items[] = self::item('chamber_patients', __('panel.menu.chamber_patients'), 'users', 'health.chamber.patient.view', route: 'panel.chamber_patients.index');
                $items[] = self::item('chamber_income', __('panel.menu.chamber_income'), 'chart', 'health.chamber.income.view', route: 'panel.chamber_income.index');
                $items[] = self::item('chamber_pay', __('panel.menu.chamber_pay'), 'cash', 'health.chamber.pay.view', route: 'panel.chamber_pay.index');
                $items[] = self::item('chamber_hours', __('panel.menu.chamber_hours'), 'cog', 'health.chamber.hours.manage', route: 'panel.chamber_hours.index');
                $items[] = self::item('chamber_places', __('panel.menu.chamber_places'), 'home', 'health.chamber.place.manage', route: 'panel.chamber_places.index'); // batch 45 (M76.04)
            }
            // Batch 45: what else a diagnostic centre (M77) and a vet clinic (M78) have.
            if (in_array('M77', $on, true)) {
                $items[] = self::item('diag_patients', __('panel.menu.diag_patients'), 'users', 'health.diagnostic.patient.view', route: 'panel.diag_patients.index');
                $items[] = self::item('diag_reagents', __('panel.menu.diag_reagents'), 'box', 'health.diagnostic.reagent.view', route: 'panel.diag_reagents.index');
                $items[] = self::item('diag_income', __('panel.menu.diag_income'), 'chart', 'health.diagnostic.income.view', route: 'panel.diag_income.index');
                $items[] = self::item('items', __('panel.menu.diag_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            if (in_array('M78', $on, true)) {
                $items[] = self::item('expiry_watch', __('panel.menu.expiry_watch'), 'bell', 'core.inventory.lot.view', route: 'panel.expiry_watch.index');
                $items[] = self::item('vet_fees', __('panel.menu.vet_fees'), 'tag', 'health.vet.fee.manage', route: 'panel.vet_fees.index');
                $items[] = self::item('vet_report', __('panel.menu.vet_report'), 'chart', 'health.vet.report.view', route: 'panel.vet_report.index');
                $items[] = self::item('items', __('panel.menu.vet_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            // Batch 47: what else a garage (M84) and a fish farm (M85) have.
            if (in_array('M84', $on, true)) {
                $items[] = self::item('garage_work', __('panel.menu.garage_work'), 'check', 'service.garage.work.record', route: 'panel.garage_work.index');
                $items[] = self::item('garage_wages', __('panel.menu.garage_wages'), 'cash', 'service.garage.wage.view', route: 'panel.garage_wages.index');
                $items[] = self::item('garage_warranties', __('panel.menu.garage_warranties'), 'shield', 'service.garage.reminder.view', route: 'panel.garage_warranties.index');
                $items[] = self::item('garage_report', __('panel.menu.garage_report'), 'chart', 'service.garage.report.view', route: 'panel.garage_report.index');
                $items[] = self::item('items', __('panel.menu.garage_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            if (in_array('M85', $on, true)) {
                $items[] = self::item('fish_arots', __('panel.menu.fish_arots'), 'users', 'agri.fishery.arot.view', route: 'panel.fish_arots.index');
                $items[] = self::item('fish_leases', __('panel.menu.fish_leases'), 'key', 'agri.fishery.lease.view', route: 'panel.fish_leases.index');
                $items[] = self::item('licences', __('panel.menu.fish_licences'), 'shield', 'core.document.document.view', route: 'panel.licences.index');
                $items[] = self::item('items', __('panel.menu.fish_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            // Batch 46: what else a restaurant (M82) and a pharmacy (M83) have.
            if (in_array('M82', $on, true)) {
                $items[] = self::item('rest_bills', __('panel.menu.rest_bills'), 'cash', 'service.restaurant.bill.record', route: 'panel.rest_bills.index');
                $items[] = self::item('rest_tables', __('panel.menu.rest_tables'), 'home', 'service.restaurant.menu.manage', route: 'panel.rest_tables.index');
                $items[] = self::item('rest_waiters', __('panel.menu.rest_waiters'), 'users', 'service.restaurant.menu.manage', route: 'panel.rest_waiters.index');
                $items[] = self::item('rest_waste', __('panel.menu.rest_waste'), 'box', 'service.restaurant.market.view', route: 'panel.rest_waste.index');
                $items[] = self::item('rest_settings', __('panel.menu.rest_settings'), 'cog', 'service.restaurant.bill.manage', route: 'panel.rest_settings.edit');
                $items[] = self::item('items', __('panel.menu.rest_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            }
            if (in_array('M83', $on, true)) {
                $items[] = self::item('med_returns', __('panel.menu.med_returns'), 'arrow', 'commerce.pharmacy.return.view', route: 'panel.med_returns.index');
                $items[] = self::item('med_report', __('panel.menu.med_report'), 'chart', 'commerce.pharmacy.report.view', route: 'panel.med_report.index');
                $items[] = self::item('items', __('panel.menu.med_items'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
                $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
                $items[] = self::item('lots', __('lots.title'), 'tag', 'core.inventory.lot.view', route: 'panel.lots.index');
            }

            $groups[] = ['key' => 'type', 'label' => $en ? $type['en'] : $type['bn'], 'items' => $items];
        }

        $groups[] = ['key' => 'farm', 'label' => __('panel.menu.farm_work'), 'items' => self::farmItems($business)];

        // Batch 21: vehicles, drivers and the daily deposit (M37, M38), when the business has them on.
        $groups[] = ['key' => 'transport', 'label' => __('panel.menu.transport'), 'items' => self::transportItems($business)];

        // Batch 22: work at people's homes by booking (M81), when the business has it on.
        if (in_array('M81', CustomFields::modulesOn($business), true)) {
            $groups[] = ['key' => 'services', 'label' => __('panel.menu.services'), 'items' => [
                self::item('service_bookings', __('panel.menu.service_bookings'), 'calendar', 'commerce.service.booking.view', route: 'panel.service_bookings.index'),
                self::item('service_provider', __('panel.menu.service_provider'), 'users', 'commerce.service.profile.view', route: 'panel.service_provider.show'),
                self::item('service_prices', __('panel.menu.service_prices'), 'tag', 'commerce.service.profile.view', route: 'panel.service_prices.index'),
                self::item('service_times', __('panel.menu.service_times'), 'calendar', 'commerce.service.profile.view', route: 'panel.service_times.index'),
                // Batch 48: yearly contracts, members and offices (M81.16).
                self::item('service_plans', __('panel.menu.service_plans'), 'doc', 'commerce.service.plan.view', route: 'panel.service_plans.index'),
                // Batch 24: stars, calling off, training and pauses (M81.12).
                self::item('service_ratings', __('panel.menu.service_ratings'), 'chat', 'commerce.service.booking.view', route: 'panel.service_ratings.index'),
                // Batch 23: NID, skill and police clearance (M81.10), income and dues (M81.11).
                self::item('service_checks', __('panel.menu.service_checks'), 'shield', 'commerce.service.profile.view', route: 'panel.service_checks.index'),
                self::item('service_money', __('panel.menu.service_money'), 'cash', 'commerce.service.money.view', route: 'panel.service_money.index'),
                // Complaints about services (M81.15); with M15 on the entry of the shop leads to the same page.
                ...(in_array('M15', CustomFields::modulesOn($business), true) && Access::allows('commerce.seller.order.view') ? [] : [self::item('complaints', __('panel.menu.complaints'), 'chat', 'commerce.service.booking.view', route: 'panel.complaints.index')]),
                // Bills paid online and where the money goes (M81.09); with a shop the entries stand there.
                ...(! in_array('M15', CustomFields::modulesOn($business), true) && \App\Modules\ServiceBills\Support\BillOnline::inPanel($business) ? [
                    self::item('online_money', __('online_payment.seller.title'), 'cash', 'commerce.service.money.view', route: 'panel.online_money.index'),
                    self::item('seller_payouts', __('seller_payout.panel.title'), 'cash', 'commerce.service.money.view', route: 'panel.seller_payouts.index'),
                ] : []),
                // What it owes HisabDali (M81.09); with a shop the entry stands there.
                ...(in_array('M15', CustomFields::modulesOn($business), true) ? [] : [self::item('seller_dues', __('panel.menu.seller_dues'), 'cash', 'commerce.service.money.view', route: 'panel.seller_dues.index')]),
            ]];
        }

        // Batch 4 (MS2): buying and selling (M11, M12).
        $groups[] = ['key' => 'trade', 'label' => __('panel.menu.trade'), 'items' => [
            self::item('sales', __('panel.menu.sales'), 'cash', 'core.sales.sale.view', route: 'panel.sales.index'),
            self::item('collections', __('panel.menu.collections'), 'tag', 'core.sales.collection.view', route: 'panel.collections.index'),
            self::item('sale_returns', __('panel.menu.sale_returns'), 'arrow', 'core.sales.sale.view', route: 'panel.sale_returns.index'),
            // Batch 9: quotations, sales orders, delivery challans (M12.07, M12.09).
            self::item('quotations', __('quotations.menu.quotations'), 'doc', 'core.sales.quotation.view', route: 'panel.quotations.index'),
            self::item('sales_orders', __('quotations.menu.orders'), 'bag', 'core.sales.quotation.view', route: 'panel.quotations.orders'),
            self::item('challans', __('challans.menu'), 'arrow', 'core.sales.challan.view', route: 'panel.challans.index'),
            self::item('purchases', __('panel.menu.purchases'), 'bag', 'core.purchase.purchase.view', route: 'panel.purchases.index'),
            self::item('supplier_payments', __('panel.menu.supplier_payments'), 'cash', 'core.purchase.purchase.view', route: 'panel.supplier_payments.index'),
            self::item('discounts', __('panel.menu.discounts'), 'tag', 'core.sales.sale.view', route: 'panel.discounts.index'),
            // Batch 9: price lists (M12.06).
            self::item('price_lists', __('price_lists.menu'), 'tag', 'core.sales.price_list.view', route: 'panel.price_lists.index'),
        ]];

        // Batch 9: the shop counter (M14), when the business has M14 on.
        if (in_array('M14', CustomFields::modulesOn($business), true)) {
            $groups[] = ['key' => 'shop', 'label' => __('pos.menu_group'), 'items' => [
                self::item('pos', __('pos.menu'), 'cash', 'commerce.pos.sale.create', route: 'panel.pos.index'),
                self::item('outlets', __('outlets.title'), 'shop', 'commerce.pos.outlet.view', route: 'panel.outlets.index'),
                self::item('pos_labels', __('pos.labels.menu'), 'tag', 'commerce.pos.label.print', route: 'panel.pos.labels'),
                // Batch 10: daily closing (M14.05) and offline bills (M14.06).
                self::item('pos_shifts', __('pos_shifts.menu'), 'check', 'commerce.pos.shift.view', route: 'panel.pos_shifts.index'),
                self::item('pos_offline', __('pos.offline.list_title'), 'cash', 'commerce.pos.sale.view', route: 'panel.pos.offline'),
                self::item('pos_stock_conflicts', __('pos_stock_conflicts.menu'), 'box', 'commerce.pos.stock_conflict.view', route: 'panel.pos_stock_conflicts.index'),
            ]];
        }

        // Batch 10: selling online (M15), when the business has M15 on.
        if (in_array('M15', CustomFields::modulesOn($business), true)) {
            $groups[] = ['key' => 'seller', 'label' => __('sellers.center.title'), 'items' => [
                // Batch 15: what to do now and what was earned (M15.07).
                self::item('seller_dashboard', __('panel.menu.seller_dashboard'), 'chart', 'commerce.seller.order.view', route: 'panel.seller_dashboard.index'),
                // Batch 12: orders (M15.08), online products (M15.11), delivery rules (M15.06).
                self::item('seller_orders', __('panel.menu.seller_orders'), 'bag', 'commerce.seller.order.view', route: 'panel.seller_orders.index'),
                self::item('seller_round', __('panel.menu.seller_round'), 'truck', 'commerce.seller.order.view', route: 'panel.seller_round.index'),
                self::item('order_returns', __('panel.menu.order_returns'), 'check', 'commerce.seller.order.view', route: 'panel.order_returns.index'),
                self::item('complaints', __('panel.menu.complaints'), 'chat', 'commerce.seller.order.view', route: 'panel.complaints.index'),
                self::item('disputes', __('dispute.menu'), 'shield', 'commerce.seller.order.view', route: 'panel.disputes.index'),
                // Batch 17: reviews of the shop's goods (M20.03).
                self::item('reviews', __('shop_review.panel.title'), 'chat', 'commerce.seller.order.view', route: 'panel.reviews.index'),
                // Batch 17: messages of buyers (M20.04).
                self::item('shop_chats', __('shop_chat.title'), 'chat', 'commerce.seller.chat.view', route: 'panel.shop_chats.index'),
                // Batch 17: price offers and bulk requests (M16.05).
                self::item('price_offers', __('price_offer.title'), 'tag', 'commerce.seller.offer.view', route: 'panel.price_offers.index'),
                self::item('online_listings', __('panel.menu.online_listings'), 'box', 'commerce.seller.listing.view', route: 'panel.online_listings.index'),
                // Batch 17: vehicles and big machines, and who comes to see them (M15.14).
                self::item('big_listings', __('big_listings.title'), 'truck', 'commerce.seller.listing.view', route: 'panel.big_listings.index'),
                self::item('viewings', __('listing_viewings.title'), 'calendar', 'commerce.seller.order.view', route: 'panel.viewings.index'),
                // Batch 18: offers and coupons (M21.01, M21.02).
                self::item('shop_offers', __('shop_offer.title'), 'tag', 'commerce.seller.promotion.view', route: 'panel.shop_offers.index'),
                self::item('coupons', __('coupon.title'), 'cash', 'commerce.seller.promotion.view', route: 'panel.coupons.index'),
                // Batch 18: products in front (M21.03).
                self::item('featured', __('featured.panel.title'), 'sparkle', 'commerce.seller.featured.view', route: 'panel.featured.index'),
                self::item('seller_delivery', __('panel.menu.seller_delivery'), 'truck', 'commerce.seller.delivery.view', route: 'panel.seller_delivery.edit'),
                self::item('seller_messages', __('order_messages.panel.title'), 'chat', 'commerce.seller.order.view', route: 'panel.seller_messages.edit'),
                self::item('cod_records', __('panel.menu.cod_records'), 'cash', 'commerce.seller.order.view', route: 'panel.cod_records.index'),
                self::item('cod_remits', __('cod_remit.title'), 'truck', 'commerce.seller.remit.view', route: 'panel.cod_remits.index'),
                // Batch 17: parcels at couriers; the seller's own courier accounts are a button there (M19.04).
                self::item('parcels', __('parcel.title'), 'truck', 'commerce.seller.order.view', route: 'panel.parcels.index'),
                // Batch 17: money and fees of delivery agents (M19.07), once an agent carried something or agents are on.
                ...(\App\Modules\Agents\Support\AgentAccess::inPanel($business) ? [self::item('agent_money', __('agent_money.title'), 'cash', 'commerce.seller.remit.view', route: 'panel.agent_money.index')] : []),
                self::item('online_money', __('online_payment.seller.title'), 'cash', 'commerce.seller.dues.view', route: 'panel.online_money.index'),
                self::item('seller_payouts', __('seller_payout.panel.title'), 'cash', 'commerce.seller.dues.view', route: 'panel.seller_payouts.index'),
                self::item('seller_dues', __('panel.menu.seller_dues'), 'cash', 'commerce.seller.dues.view', route: 'panel.seller_dues.index'),
                self::item('seller', __('panel.menu.seller'), 'shield', 'commerce.seller.profile.view', route: 'panel.seller.show'),
                self::item('seller_licences', __('seller_licences.title'), 'doc', 'commerce.seller.licence.view', route: 'panel.seller_licences.index'),
                self::item('seller_store', __('seller_store.title'), 'shop', 'commerce.seller.store.view', route: 'panel.seller_store.edit'),
            ]];
        }

        // Batch 22: packages of ads (M80.12), while they are sold or once one was bought.
        if (\App\Modules\AdPackages\Support\AdPackages::inPanel($business)) {
            $groups[] = ['key' => 'ads', 'label' => __('panel.menu.ads'), 'items' => [
                self::item('ad_package', __('panel.menu.ad_package'), 'tag', 'commerce.ads.package.view', route: 'panel.ad_package.index'),
                self::item('ad_package_ads', __('panel.menu.ad_package_ads'), 'doc', 'commerce.ads.package.view', route: 'panel.ad_package.ads'),
            ]];
        }

        $groups[] = ['key' => 'accounts', 'label' => __('panel.menu.accounts'), 'items' => [
            self::item('parties', __('panel.menu.parties'), 'users', 'core.party.party.view', route: 'panel.parties.index'),
            self::item('dues', __('panel.menu.dues'), 'users', 'core.ledger.dues.view', route: 'panel.dues.index'),
            self::item('dues_age', __('panel.menu.dues_age'), 'clock', 'core.party.ledger.view', route: 'panel.parties.dues_age'),
            // Batch 15: whom to remind first, with a drafted message (M36.05).
            self::item('dues_first', __('dues_assist.menu'), 'sparkle', 'core.party.reminder.create', route: 'panel.dues_first.index'),
            self::item('dues_sms', __('panel.menu.dues_sms'), 'chat', 'core.party.reminder.create', route: 'panel.parties.reminders'),
            self::item('money_accounts', __('panel.menu.cash'), 'cash', 'core.ledger.ledger.view', route: 'panel.money_accounts.index'),
            self::item('cashbook', __('panel.menu.cashbook'), 'doc', 'core.ledger.ledger.view', route: 'panel.cashbook.index'),
            self::item('expenses', __('panel.menu.expenses'), 'doc', 'core.ledger.expense.view', route: 'panel.expenses.index'),
            self::item('incomes', __('panel.menu.incomes'), 'doc', 'core.ledger.income.view', route: 'panel.incomes.index'),
            self::item('transfers', __('panel.menu.transfers'), 'arrow', 'core.ledger.transfer.view', route: 'panel.transfers.index'),
            // Batch 9: cheque register and post-dated cheques (M13.15).
            self::item('cheques', __('cheques.menu'), 'doc', 'core.ledger.cheque.view', route: 'panel.cheques.index'),
            self::item('cheques_pdc', __('cheques.pdc.menu'), 'calendar', 'core.ledger.cheque.view', route: 'panel.cheques.pdc'),
            // Batch 15: bank reconciliation (M13.16).
            self::item('bank_recon', __('bank_recons.menu'), 'check', 'core.ledger.bank_recon.view', route: 'panel.bank_recon.index'),
            self::item('recurring_bills', __('recurring_bills.menu'), 'calendar', 'core.ledger.bill.view', route: 'panel.recurring_bills.index'),
            self::item('petty_cash', __('petty_cash.menu'), 'cash', 'core.ledger.petty.view', route: 'panel.petty_cash.index'),
            self::item('staff_cash', __('petty_cash.staff.menu'), 'users', 'core.ledger.staff.view', route: 'panel.staff_cash.index'),
            self::item('meters', __('panel.menu.meters'), 'clock', 'core.ledger.meter.view', route: 'panel.meters.index'),
            self::item('loans', __('panel.menu.loans'), 'cash', 'core.ledger.loan.view', route: 'panel.loans.index'),
            // Batch 21: what is bought or borrowed in instalments (M13.10).
            self::item('instalments', __('panel.menu.instalments'), 'calendar', 'core.ledger.instalment.view', route: 'panel.instalments.index'),
            self::item('profit_loss', __('panel.menu.profit_loss'), 'chart', 'core.ledger.profit.view', route: 'panel.profit_loss.index'),
            // Batch 9: VAT (M13.18).
            self::item('vat', __('vat.menu'), 'doc', 'core.ledger.vat.view', route: 'panel.vat.summary'),
            self::item('vouchers', __('panel.menu.vouchers'), 'doc', null, route: 'panel.vouchers.index'),
            self::item('opening_balances', __('panel.menu.opening_balances'), 'key', 'core.ledger.opening.view', route: 'panel.opening_balances.index'),
            // Batch 21: closing the year (M13.20).
            self::item('year_close', __('panel.menu.year_close'), 'key', 'core.ledger.year.view', route: 'panel.year_close.index'),
            self::item('owner_money', __('panel.menu.owner_money'), 'user', 'core.ledger.owner_money.view', route: 'panel.owner_money.index'),
            self::item('heads', __('panel.menu.heads'), 'tag', 'core.ledger.expense.view', route: 'panel.heads.index'),
            self::item('cash', __('panel.menu.chart'), 'tag', 'core.ledger.account.view', route: 'panel.accounts.index'),
            self::item('assets', __('panel.menu.assets'), 'truck', 'core.asset.asset.view', route: 'panel.assets.index'),
            // Batch 21: services of an asset and who has it now (M33.03, M33.04).
            self::item('asset_services', __('panel.menu.asset_services'), 'cog', 'core.asset.service.view', route: 'panel.asset_services.index'),
            // Batch 25: depreciation and book value (M33.05).
            self::item('depreciation', __('panel.menu.depreciation'), 'chart', 'core.asset.depreciation.view', route: 'panel.depreciation.index'),
            self::item('asset_holders', __('panel.menu.asset_holders'), 'users', 'core.asset.holder.view', route: 'panel.asset_holders.index'),
            self::item('documents', __('panel.menu.documents'), 'doc', 'core.document.document.view', route: 'panel.documents.index'),
            // Batch 11: papers that end soon (M34.04).
            self::item('documents_expiry', __('panel.menu.documents_expiry'), 'calendar', 'core.document.document.view', route: 'panel.documents.expiry'),
            // Batch 18: QR codes and stickers (M35), when the business has M35 on.
            ...(in_array('M35', CustomFields::modulesOn($business), true) ? [self::item('qr_codes', __('qr_codes.menu'), 'grid', 'core.qr.code.view', route: 'panel.qr_codes.index'),
                // Batch 23: what people write from the page behind a code (M35.04).
                self::item('qr_messages', __('panel.menu.qr_messages'), 'mail', 'core.qr.message.view', route: 'panel.qr_messages.index')] : []),
            // Batch 26: zakat once a year (M13.19).
            self::item('zakat', __('panel.menu.zakat'), 'heart', 'core.ledger.zakat.view', route: 'panel.zakat.index'),
            // Batch 23: the monthly budget (M23.07).
            self::item('budgets', __('panel.menu.budgets'), 'check', 'core.report.budget.view', route: 'panel.budgets.index'),
            // Batch 24: what looks unusual in the books (M36.06).
            self::item('book_warnings', __('panel.menu.book_warnings'), 'bell', 'core.report.warning.view', route: 'panel.book_warnings.index'),
            self::item('reports', __('panel.menu.reports'), 'chart', 'core.report.dashboard.view', route: 'panel.reports.index'),
        ]];

        // Batch 18: employees and attendance (M79.01, M79.02), when the business has M79 on; an employee's own page needs only his login.
        if (in_array('M79', CustomFields::modulesOn($business), true)) {
            $groups[] = ['key' => 'hr', 'label' => __('hr.title'), 'items' => [
                self::item('employees', __('hr.title'), 'users', 'hr.employee.view', route: 'panel.employees.index'),
                self::item('hr_attendance', __('hr_attendance.title'), 'calendar', 'hr.attendance.view', route: 'panel.hr_attendance.index'),
                // Batch 19: salary sheets (M79.05).
                self::item('payroll', __('payroll.title'), 'doc', 'hr.salary.view', route: 'panel.payroll.index'),
                // Batch 19: leave (M79.03), what employees are owed (M79.09).
                self::item('hr_leave', __('hr_leave.title'), 'calendar', 'hr.leave.view', route: 'panel.hr_leave.index'),
                self::item('staff_book', __('staff_money.title'), 'cash', 'hr.salary.view', route: 'panel.staff_book.index'),
                // Batch 26: tax, provident fund and gratuity (M79.10); final settlements and certificates (M79.11).
                self::item('staff_funds', __('panel.menu.staff_funds'), 'shield', 'hr.fund.view', route: 'panel.staff_funds.index'),
                self::item('staff_leaving', __('panel.menu.staff_leaving'), 'doc', 'hr.leaving.view', route: 'panel.staff_leaving.index'),
                ...(\App\Modules\Hr\Support\Employees::behind(\App\Support\Access\CurrentBusiness::membership()) ? [self::item('my_attendance', __('hr_attendance.mine.title'), 'clock', null, route: 'panel.my_attendance.index'),
                    self::item('my_leave', __('hr_leave.mine.title'), 'calendar', null, route: 'panel.my_leave.index'), self::item('my_salary', __('staff_money.mine.title'), 'cash', null, route: 'panel.my_salary.index'),
                    self::item('my_payslips', __('payroll.slip.mine'), 'doc', null, route: 'panel.my_payslips.index')] : []),
            ]];
        }

        $groups[] = ['key' => 'settings', 'label' => __('panel.menu.settings'), 'items' => [
            self::item('business', __('panel.menu.business'), 'shop', 'core.business.profile.view', route: 'panel.business.show'),
            BusinessModules::closed($business, 'M12') ? null : self::item('sales_settings', __('panel.menu.sales_settings'), 'cog', 'core.business.settings.update', route: 'panel.sales.settings'),
            // Batch 9: print templates (M12.08), quotation and VAT settings.
            self::item('print_templates', __('print_templates.menu'), 'doc', 'core.business.print_template.view', route: 'panel.print_templates.index'),
            BusinessModules::closed($business, 'M12') ? null : self::item('quotation_settings', __('quotations.menu.settings'), 'cog', 'core.business.settings.update', route: 'panel.quotations.settings'),
            self::item('vat_settings', __('vat.settings_menu'), 'cog', 'core.business.settings.update', route: 'panel.vat.settings'),
            self::item('villages', __('villages.panel_title'), 'pin', 'core.business.profile.view', route: 'panel.village_proposals.index'),
            self::item('staff', __('panel.menu.staff'), 'users', 'core.business.member.view', route: 'panel.staff.index'),
            self::item('staff_devices', __('staff_devices.title'), 'phone', 'core.business.member.view', route: 'panel.staff_devices.index'),
            self::item('roles', __('panel.menu.roles'), 'key', 'core.business.role.view', route: 'panel.roles.index'),
            self::item('audit', __('panel.menu.audit'), 'shield', 'core.business.audit_log.view', route: 'panel.audit_log.index'),
            self::item('sms_balance', __('sms.menu.balance'), 'chat', 'core.notification.sms.view', route: 'panel.sms.balance'),
            self::item('sms_log', __('sms.menu.log'), 'mail', 'core.notification.sms.view', route: 'panel.sms.index'),
            self::item('sms_purchases', __('panel.menu.sms_purchases'), 'bag', 'core.billing.sms.view', route: 'panel.sms_purchases.index'),
            self::item('imports', __('imports.menu'), 'download', 'core.security.import.create', route: 'panel.imports.index'),
            self::item('data_exports', __('data_exports.title'), 'download', 'core.security.business_data.export', route: 'panel.data_exports.index'),
            self::item('sync_conflicts', __('sync_conflicts.title'), 'arrow', 'core.business.profile.view', route: 'panel.sync_conflicts.index'),
            self::item('subscription', __('billing.menu'), 'calendar', 'core.billing.subscription.view', route: 'panel.subscription.show'),
            BusinessModules::closed($business, 'M36') ? null : self::item('ai_usage', __('ai_usage.title'), 'sparkle', 'ai.assistant.usage.view', route: 'panel.ai_usage.show'),
            BusinessModules::closed($business, 'M36') ? null : self::item('ai_credits', __('ai_credits.title'), 'sparkle', 'core.billing.ai_credit.view', route: 'panel.ai_credits.index'),
            self::item('notification_prefs', __('notifications.prefs.title'), 'bell', null, route: 'panel.notifications.preferences'),
            self::item('help', __('help.title'), 'chat', null, route: 'panel.help.index'),
            self::item('modules', __('panel.menu.modules'), 'grid', Access::allows('core.registry.module.update') ? 'core.registry.module.update' : 'core.registry.module.view', route: 'panel.modules.index'),
        ]];

        // Batch 32: a home does not need the words of a shop. The pages stay where they are; the menu leaves them out.
        if (\App\Modules\Home\Support\Home::isPrivate($business)) {
            // While AI may not read the book, its pages have nothing to offer.
            $hide = [...(self::NOT_THERE[$business->type] ?? self::NOT_AT_HOME), ...(\App\Modules\Home\Support\HomeAi::allowed($business) ? [] : ['ai_drafts', 'ai_photos', 'ai_questions'])];

            foreach ($groups as $i => $group) {
                $groups[$i]['items'] = array_values(array_filter($group['items'], fn ($item) => $item === null || ! in_array($item['key'], $hide, true)));
            }
        }

        // Batch 39 (M65): an agent at a counter of mobile banking sells no goods, unless he has the sales module (M12) on as well.
        if ($business->type === 'mfs_agent' && ! in_array('M12', CustomFields::modulesOn($business), true)) {
            foreach ($groups as $i => $group) {
                $groups[$i]['items'] = array_values(array_filter($group['items'], fn ($item) => $item === null || ! in_array($item['key'], self::NOT_AT_AGENT, true)));
            }
        }

        $seen = [];
        foreach ($groups as $i => $group) {
            // A page shows once: the first group that has it keeps it.
            $groups[$i]['items'] = array_values(array_filter($group['items'], function ($item) use (&$seen) {
                if ($item === null || isset($seen[$item['key']])) {
                    return false;
                }

                return $seen[$item['key']] = true;
            }));
        }

        return array_values(array_filter($groups, fn ($g) => $g['items'] !== []));
    }

    /** Batch 40: pages that also open for who only writes on them and sees no sums of others: key of the menu line => his permission. */
    private const OR_WRITES = ['event_costs' => 'service.events.cost.record', 'bake_supplies' => 'commerce.bakery.supply.record'];

    /** The same for a mess (its own pages hold costs and money of members) and a landlord, who has no shop (batch 33). */
    private const NOT_THERE = [
        'mess' => ['dues', 'dues_age', 'dues_first', 'dues_sms', 'expenses', 'incomes', 'cheques_pdc', 'petty_cash', 'staff_cash', 'loans', 'instalments', 'profit_loss', 'vat', 'owner_money', 'zakat', 'cash', 'asset_services',
            'depreciation', 'asset_holders', 'sales_settings', 'print_templates', 'quotation_settings', 'vat_settings', 'villages', 'staff_devices', 'sales', 'collections', 'sale_returns', 'quotations', 'sales_orders', 'challans',
            'purchases', 'supplier_payments', 'discounts', 'price_lists'],
        'landlord' => ['staff_cash', 'petty_cash', 'vat', 'depreciation', 'asset_holders', 'sales_settings', 'print_templates', 'quotation_settings', 'vat_settings', 'villages', 'staff_devices', 'sales', 'collections',
            'sale_returns', 'quotations', 'sales_orders', 'challans', 'purchases', 'supplier_payments', 'discounts', 'price_lists'],
        // Batch 34 (M56).
        'assistant' => ['dues_age', 'dues_first', 'dues_sms', 'cheques_pdc', 'petty_cash', 'staff_cash', 'profit_loss', 'vat', 'owner_money', 'cash', 'asset_services', 'depreciation', 'asset_holders', 'sales_settings', 'print_templates', 'quotation_settings',
            'vat_settings', 'villages', 'staff_devices', 'sales', 'collections', 'sale_returns', 'quotations', 'sales_orders', 'challans', 'purchases', 'supplier_payments', 'discounts', 'price_lists'],
    ];

    /** Pages of selling, buying and dues of customers that an agent of mobile banking has no use for (batch 39). */
    private const NOT_AT_AGENT = [
        'sales', 'collections', 'sale_returns', 'quotations', 'sales_orders', 'challans', 'purchases', 'supplier_payments', 'discounts', 'price_lists', 'sales_settings', 'quotation_settings', 'vat', 'vat_settings', 'dues_age', 'dues_first', 'dues_sms', 'villages',
    ];

    /** Entries of the common groups that a person's or a family's menu leaves out (batch 32). */
    private const NOT_AT_HOME = [
        'dues_age', 'dues_first', 'dues_sms', 'money_accounts', 'cashbook', 'expenses', 'incomes', 'transfers', 'cheques_pdc', 'petty_cash', 'staff_cash', 'loans', 'profit_loss', 'vat', 'owner_money',
        'cash', 'asset_services', 'depreciation', 'asset_holders', 'sales_settings', 'print_templates', 'quotation_settings', 'vat_settings', 'villages', 'staff_devices', 'sales', 'collections',
        'sale_returns', 'quotations', 'sales_orders', 'challans', 'purchases', 'supplier_payments', 'discounts', 'price_lists',
    ];

    /**
     * Type menus (English label) that have their own page now:
     * key, icon, permission, route.
     */
    private const BUILT = [
        'Farms and plots' => ['plots', 'pin', 'agri.farm.plot.view', 'panel.plots.index'],
        'Crop seasons' => ['crop_cycles', 'calendar', 'agri.crop_cycle.cycle.view', 'panel.crop_cycles.index'],
        'Field work and inputs' => ['activities', 'check', 'agri.crop_cycle.activity.view', 'panel.activities.index'],
        'Workers and wages' => ['workers', 'users', 'agri.labor.worker.view', 'panel.workers.index'],
        'Machine hire' => ['machine_uses', 'truck', 'agri.labor.machine_use.view', 'panel.machine_uses.index'],
        'Harvest and crop profit' => ['harvests', 'sparkle', 'agri.harvest.harvest.view', 'panel.harvests.index'],
        // Batch 21: a transport business (M37, M38).
        'Vehicles' => ['vehicles', 'truck', 'transport.vehicle.vehicle.view', 'panel.vehicles.index'],
        'Drivers' => ['drivers', 'users', 'transport.vehicle.driver.view', 'panel.drivers.index'],
        'Vehicle documents' => ['vehicle_papers', 'doc', 'transport.vehicle.vehicle.view', 'panel.vehicle_papers.index'],
        'Daily deposit' => ['daily_deposits', 'cash', 'transport.collection.deposit.view', 'panel.daily_deposits.index'],
        // Batch 22: repair and home service (M81).
        'Service bookings' => ['service_bookings', 'calendar', 'commerce.service.booking.view', 'panel.service_bookings.index'],
        'My prices' => ['service_prices', 'tag', 'commerce.service.profile.view', 'panel.service_prices.index'],
        // Batch 26: a salon or parlour (M42).
        'Services' => ['salon_services', 'tag', 'service.salon.service.view', 'panel.salon_services.index'],
        'Appointments' => ['appointments', 'calendar', 'service.salon.appointment.view', 'panel.appointments.index'],
        'Service billing' => ['salon_bills', 'cash', 'service.salon.bill.view', 'panel.salon_bills.index'],
        'Staff commission' => ['salon_commission', 'users', 'service.salon.commission.view', 'panel.salon_commission.index'],
        'Customer history' => ['salon_customers', 'heart', 'service.salon.customer.view', 'panel.salon_customers.index'],
        // Batch 27: a laundry (M43), a travel agency (M44).
        'laundry:Pickup orders' => ['laundry_orders', 'bag', 'service.laundry.order.view', 'panel.laundry_orders.index'],
        'laundry:Item tracking' => ['laundry_pieces', 'tag', 'service.laundry.order.view', 'panel.laundry_pieces.index'],
        'laundry:Processing' => ['laundry_work', 'check', 'service.laundry.order.view', 'panel.laundry_work.index'],
        'laundry:Delivery' => ['laundry_trips', 'truck', 'service.laundry.trip.view', 'panel.laundry_trips.index'],
        'laundry:Billing' => ['laundry_bills', 'cash', 'service.laundry.bill.view', 'panel.laundry_bills.index'],
        'travel:Packages' => ['travel_packages', 'tag', 'service.travel.package.view', 'panel.travel_packages.index'],
        'travel:Bookings' => ['travel_bookings', 'calendar', 'service.travel.booking.view', 'panel.travel_bookings.index'],
        'travel:Passenger documents' => ['travellers', 'users', 'service.travel.traveller.view', 'panel.travellers.index'],
        'travel:Instalments' => ['travel_payments', 'cash', 'service.travel.booking.view', 'panel.travel_payments.index'],
        'travel:Air tickets' => ['air_tickets', 'doc', 'service.travel.ticket.view', 'panel.air_tickets.index'],
        // Batch 28: profit of packages (M44.05), a contractor (M45), a printing press (M46).
        'travel:Package profit' => ['travel_costs', 'chart', 'service.travel.cost.view', 'panel.travel_costs.index'],
        'construction:Projects' => ['con_projects', 'pin', 'service.contractor.project.view', 'panel.con_projects.index'],
        'construction:Material usage' => ['con_materials', 'box', 'service.contractor.material.view', 'panel.con_materials.index'],
        'construction:Labour attendance' => ['con_labour', 'users', 'service.contractor.labour.view', 'panel.con_labour.index'],
        'construction:Work progress' => ['con_progress', 'chart', 'service.contractor.project.view', 'panel.con_progress.index'],
        'construction:Contractor bills' => ['con_bills', 'cash', 'service.contractor.bill.view', 'panel.con_bills.index'],
        'printing:Print quotations' => ['press_estimates', 'doc', 'service.press.estimate.view', 'panel.press_estimates.index'],
        'printing:Job orders' => ['press_jobs', 'bag', 'service.press.job.view', 'panel.press_jobs.index'],
        // Batch 29: steps, stock and delivery of a press (M46.03, M46.04), a freelancer (M47), a mosque (M48).
        'printing:Production stages' => ['press_steps', 'check', 'service.press.job.view', 'panel.press_steps.index'],
        'printing:Paper and ink stock' => ['press_stock', 'box', 'service.press.stock.view', 'panel.press_stock.index'],
        'printing:Delivery' => ['press_deliveries', 'truck', 'service.press.job.view', 'panel.press_deliveries.index'],
        'freelancer:Clients' => ['free_clients', 'users', 'service.freelance.project.view', 'panel.free_clients.index'],
        'freelancer:Projects' => ['free_projects', 'bag', 'service.freelance.project.view', 'panel.free_projects.index'],
        'freelancer:Invoices' => ['free_invoices', 'doc', 'service.freelance.invoice.view', 'panel.free_invoices.index'],
        'freelancer:Marketplace fees' => ['free_wallets', 'cash', 'service.freelance.wallet.view', 'panel.free_wallets.index'],
        'freelancer:Team payments' => ['free_team', 'users', 'service.freelance.team.view', 'panel.free_team.index'],
        'freelancer:Domain and hosting renewals' => ['free_renewals', 'calendar', 'service.freelance.renewal.view', 'panel.free_renewals.index'],
        'mosque:Donors' => ['mosque_donors', 'heart', 'community.mosque.donor.view', 'panel.mosque_donors.index'],
        'mosque:Committee' => ['committees', 'shield', 'community.mosque.committee.view', 'panel.committees.index'],
        // Batch 30: the rest of a mosque (M48.02 to M48.06), an association (M49.01, M49.02, M49.04; meetings and sharing profit are still to come).
        'mosque:Donations' => ['mosque_donations', 'cash', 'community.mosque.donation.view', 'panel.mosque_donations.index'],
        'mosque:Expense funds' => ['funds', 'tag', 'community.mosque.fund.view', 'panel.funds.index'],
        'mosque:Imam and muazzin pay' => ['mosque_pay', 'users', 'community.mosque.pay.view', 'panel.mosque_pay.index'],
        'mosque:Public accounts' => ['mosque_public', 'grid', 'community.mosque.public.prepare', 'panel.mosque_public.index'],
        'cooperative:Members' => ['coop_members', 'users', 'community.association.member.view', 'panel.coop_members.index'],
        'cooperative:Contributions' => ['coop_savings', 'cash', 'community.association.saving.view', 'panel.coop_savings.index'],
        'cooperative:Dues' => ['coop_dues', 'clock', 'community.association.saving.view', 'panel.coop_savings.dues'],
        'cooperative:Fund reports' => ['coop_report', 'chart', 'community.association.passbook.view', 'panel.coop_report.index'],
        // Batch 31: profit and meetings of an association (M49.05, M49.06), a building (M50), a club (M51; fund accounts and the annual report are still to come).
        'cooperative:Meetings' => ['meetings', 'calendar', 'community.association.meeting.view', 'panel.meetings.index'],
        'cooperative:Profit sharing' => ['coop_profit', 'chart', 'community.association.profit.view', 'panel.coop_profit.index'],
        'apartment:Units' => ['flats', 'home', 'community.building.flat.view', 'panel.flats.index'],
        'apartment:Owners' => ['flat_people', 'users', 'community.building.flat.view', 'panel.flats.people'],
        'apartment:Service charges' => ['flat_charges', 'cash', 'community.building.charge.view', 'panel.flat_charges.index'],
        'apartment:Maintenance' => ['flat_costs', 'doc', 'community.building.cost.view', 'panel.flat_costs.index'],
        'apartment:Collections' => ['flat_dues', 'clock', 'community.building.charge.view', 'panel.flat_charges.dues'],
        'apartment:Notices and monthly accounts' => ['flat_notices', 'bell', 'community.building.notice.view', 'panel.flat_notices.index'],
        // The names before 30 December 2026: a type an admin changed keeps the words it had (TypeSync).
        'apartment:Notices and visitor book' => ['flat_notices', 'bell', 'community.building.notice.view', 'panel.flat_notices.index'],
        'club:Members' => ['club_members', 'users', 'community.club.member.view', 'panel.club_members.index'],
        'club:Donations' => ['club_gifts', 'heart', 'community.club.gift.view', 'panel.club_gifts.index'],
        'club:Programmes' => ['club_programs', 'calendar', 'community.club.program.view', 'panel.club_programs.index'],
        // Batch 32: fund accounts and the annual report of a club (M51.04, M51.05), a person's own book (M52), a family (M53).
        'club:Fund accounting' => ['funds', 'tag', 'community.club.fund.view', 'panel.funds.index'],
        'club:Annual report' => ['club_year', 'chart', 'community.club.report.view', 'panel.club_year.index'],
        'personal:Income' => ['home_incomes', 'cash', 'home.personal.money.view', 'panel.home_money.incomes'],
        'personal:Expenses' => ['home_expenses', 'doc', 'home.personal.money.view', 'panel.home_money.expenses'],
        'personal:Personal accounts' => ['home_accounts', 'cash', 'home.personal.money.view', 'panel.home_accounts.index'],
        'personal:Budget' => ['budgets', 'check', 'core.report.budget.view', 'panel.budgets.index'],
        'personal:Savings goals' => ['home_savings', 'heart', 'home.personal.saving.view', 'panel.home_savings.index'],
        'personal:Money lent and borrowed' => ['home_lending', 'users', 'home.personal.lending.view', 'panel.home_lending.index'],
        'family:Family members' => ['family_members', 'users', 'home.family.member.view', 'panel.family_members.index'],
        'family:Shared budget' => ['budgets', 'check', 'core.report.budget.view', 'panel.budgets.index'],
        'family:Expense split' => ['family_costs', 'doc', 'home.family.spend.view', 'panel.family_costs.index'],
        'family:Reports' => ['home_reports', 'chart', 'home.personal.report.view', 'panel.home_reports.index'],
        // Batch 33: a mess (M54), a landlord (M55; rent, collections and bills are still to come).
        'mess:Members' => ['mess_members', 'users', 'home.mess.member.view', 'panel.mess_members.index'],
        'mess:Meal entry' => ['mess_meals', 'check', 'home.mess.meal.view', 'panel.mess_meals.index'],
        'mess:Bazar' => ['mess_costs', 'bag', 'home.mess.cost.view', 'panel.mess_costs.index'],
        'mess:Meal rate' => ['mess_rate', 'chart', 'home.mess.account.view', 'panel.mess_rate.index'],
        'mess:Monthly settlement' => ['mess_months', 'calendar', 'home.mess.account.view', 'panel.mess_months.index'],
        'landlord:Properties' => ['rent_houses', 'home', 'home.rent.unit.view', 'panel.rent_houses.index'],
        'landlord:Units' => ['rent_units', 'key', 'home.rent.unit.view', 'panel.rent_units.index'],
        'landlord:Tenants' => ['rent_tenants', 'users', 'home.rent.tenant.view', 'panel.rent_tenants.index'],
        // Batch 34: the rest of a landlord, and a personal assistant (M56).
        'landlord:Rent schedule' => ['rent_agreements', 'doc', 'home.rent.agreement.view', 'panel.rent_agreements.index'],
        'landlord:Collections' => ['rent_bills', 'cash', 'home.rent.bill.view', 'panel.rent_bills.index'],
        'landlord:Utilities and repairs' => ['rent_repairs', 'check', 'home.rent.repair.view', 'panel.rent_repairs.index'],
        'assistant:Tasks' => ['my_tasks', 'check', 'home.assistant.task.view', 'panel.my_tasks.index'],
        'assistant:Bill dates' => ['my_bills', 'cash', 'home.assistant.bill.view', 'panel.my_bills.index'],
        'assistant:Documents' => ['my_papers', 'doc', 'home.assistant.paper.view', 'panel.my_papers.index'],
        'assistant:Birthdays and calendar' => ['my_days', 'calendar', 'home.assistant.day.view', 'panel.my_days.index'],
        // Batch 35: a poultry farm (M57) and a dairy farm (M58).
        'poultry:Flocks' => ['poultry_flocks', 'heart', 'agri.livestock.unit.view', 'panel.poultry_flocks.index'],
        'poultry:Feed' => ['poultry_daily', 'check', 'agri.livestock.unit.view', 'panel.poultry_daily.index'],
        'poultry:Mortality' => ['poultry_deaths', 'chart', 'agri.livestock.unit.view', 'panel.poultry_deaths.index'],
        'poultry:Vaccination' => ['care_plans', 'calendar', 'agri.livestock.plan.view', 'panel.care_plans.index'],
        'poultry:Egg and bird sales' => ['poultry_sales', 'cash', 'agri.livestock.money.create', 'panel.poultry_sales.index'],
        'dairy:Animals' => ['dairy_cows', 'heart', 'agri.livestock.unit.view', 'panel.dairy_cows.index'],
        'dairy:Milk production' => ['dairy_milk', 'check', 'agri.livestock.unit.view', 'panel.dairy_milk.index'],
        'dairy:Feed' => ['dairy_feed', 'bag', 'agri.livestock.unit.view', 'panel.dairy_feed.index'],
        'dairy:Health' => ['dairy_health', 'shield', 'agri.livestock.unit.view', 'panel.dairy_health.index'],
        'dairy:Milk sales' => ['milk_rounds', 'cash', 'agri.livestock.milk.deliver', 'panel.milk_rounds.index'], // batch 36 (M58.05)
        // Batch 36: cattle fattening (M59), a feed and vet medicine shop (M60; its licence is M60.05).
        'cattle:Animal batches' => ['fat_cattle', 'heart', 'agri.livestock.unit.view', 'panel.fat_cattle.index'],
        'cattle:Purchase' => ['fat_buys', 'bag', 'agri.livestock.money.create', 'panel.fat_buys.index'],
        'cattle:Feed cost' => ['fat_costs', 'doc', 'agri.livestock.unit.view', 'panel.fat_costs.index'],
        'cattle:Weight' => ['fat_weights', 'chart', 'agri.livestock.unit.view', 'panel.fat_weights.index'],
        'cattle:Sales' => ['fat_sales', 'cash', 'agri.livestock.money.create', 'panel.fat_sales.index'],
        'feed:Batch and expiry' => ['feed_goods', 'tag', 'core.inventory.item.view', 'panel.feed_goods.index'],
        'feed:Credit to farmers' => ['farmer_credits', 'users', 'commerce.feed_shop.credit.view', 'panel.farmer_credits.index'],
        'feed:Company dues' => ['company_dues', 'cash', 'commerce.feed_shop.company.view', 'panel.company_dues.index'],
        // Batch 37: the licence of a feed shop (M60.05); a rice mill and a cold storage (M61); a clothing shop and tailor (M62; wages of tailors are M62.04).
        'feed:Licence' => ['licences', 'shield', 'core.document.document.view', 'panel.licences.index'],
        'ricemill:Paddy buying' => ['paddy_buys', 'bag', 'agri.rice_mill.mill.view', 'panel.paddy_buys.index'],
        'ricemill:Milling' => ['mill_runs', 'cog', 'agri.rice_mill.mill.view', 'panel.mill_runs.index'],
        'ricemill:Sacks in storage' => ['cold_lots', 'box', 'agri.rice_mill.storage.view', 'panel.cold_lots.index'],
        'ricemill:Sacks out' => ['cold_outs', 'arrow', 'agri.rice_mill.storage.view', 'panel.cold_outs.index'],
        'ricemill:Sack rent' => ['cold_rents', 'cash', 'agri.rice_mill.rent.view', 'panel.cold_rents.index'],
        'ricemill:Mill and storage costs' => ['mill_costs', 'doc', 'agri.rice_mill.cost.view', 'panel.mill_costs.index'],
        'ricemill:Licence' => ['licences', 'shield', 'core.document.document.view', 'panel.licences.index'],
        'clothing:Variants and sizes' => ['cloth_goods', 'tag', 'core.inventory.item.view', 'panel.cloth_goods.index'],
        'clothing:Measurements' => ['tailor_measures', 'users', 'commerce.tailoring.measure.view', 'panel.tailor_measures.index'],
        'clothing:Tailoring orders' => ['tailor_orders', 'bag', 'commerce.tailoring.order.view', 'panel.tailor_orders.index'],
        'clothing:Fittings' => ['tailor_work', 'check', 'commerce.tailoring.work.manage', 'panel.tailor_work.index'],
        'clothing:Delivery' => ['tailor_deliveries', 'arrow', 'commerce.tailoring.order.view', 'panel.tailor_deliveries.index'],
        // Batch 38: wages of tailors (M62.04), a phone shop (M63) and a building materials shop (M64; quotes and price changes are M64.04 and M64.05).
        'clothing:Tailor wages' => ['tailor_wages', 'cash', 'commerce.tailoring.wage.view', 'panel.tailor_wages.index'],
        'electronics:IMEI and serial' => ['serials', 'tag', 'core.inventory.item.view', 'panel.serials.index'],
        'electronics:Warranty' => ['warranties', 'shield', 'commerce.phone_shop.warranty.view', 'panel.warranties.index'],
        'electronics:Repair orders' => ['repairs', 'cog', 'commerce.phone_shop.repair.view', 'panel.repairs.index'],
        'electronics:Used phones' => ['used_phones', 'bag', 'commerce.phone_shop.used.view', 'panel.used_phones.index'],
        'electronics:Instalment sales' => ['sale_plans', 'calendar', 'commerce.phone_shop.plan.view', 'panel.sale_plans.index'],
        'hardware:Delivery' => ['site_deliveries', 'arrow', 'commerce.hardware.delivery.view', 'panel.site_deliveries.index'],
        'hardware:Credit sales' => ['site_credits', 'users', 'commerce.hardware.site.view', 'panel.site_credits.index'],
        // Batch 39: the rest of a building materials shop (M64.04, M64.05), a mobile banking agent (M65), a shop of books and stationery (M66).
        'hardware:Bulk quotes' => ['build_quotes', 'doc', 'core.sales.quotation.view', 'panel.build_quotes.index'],
        'hardware:Company price changes' => ['price_changes', 'tag', 'core.inventory.item.view', 'panel.price_changes.index'],
        'mfs_agent:Float ledger' => ['mfs_floats', 'cash', 'commerce.mfs_agent.float.view', 'panel.mfs_floats.index'],
        'mfs_agent:Cash in and out' => ['mfs_entries', 'arrow', 'commerce.mfs_agent.entry.create', 'panel.mfs_entries.index'],
        'mfs_agent:Commissions' => ['mfs_commissions', 'sparkle', 'commerce.mfs_agent.commission.view', 'panel.mfs_commissions.index'],
        'mfs_agent:Reconciliation' => ['mfs_days', 'check', 'commerce.mfs_agent.day.close', 'panel.mfs_days.index'],
        'mfs_agent:Flexiload and recharge' => ['mfs_recharges', 'chat', 'commerce.mfs_agent.entry.create', 'panel.mfs_recharges.index'],
        'books:Titles and SKUs' => ['book_goods', 'tag', 'core.inventory.item.view', 'panel.book_goods.index'],
        'books:School orders' => ['school_orders', 'users', 'commerce.book_shop.school.view', 'panel.school_orders.index'],
        // Batch 40: the season of a book shop (M66.04), a bakery or sweet shop (M67), catering, decorator and community centre (M68; own things on hire are M68.05).
        'books:Season demand' => ['book_seasons', 'calendar', 'commerce.book_shop.season.view', 'panel.book_seasons.index'],
        'bakery:Recipes' => ['bake_recipes', 'doc', 'commerce.bakery.recipe.view', 'panel.bake_recipes.index'],
        'bakery:Production batch' => ['bake_batches', 'cog', 'commerce.bakery.batch.view', 'panel.bake_batches.index'],
        'bakery:Shelf life' => ['bake_shelf', 'clock', 'commerce.bakery.batch.view', 'panel.bake_days.shelf'],
        'bakery:Waste' => ['bake_days', 'chart', 'commerce.bakery.batch.view', 'panel.bake_days.index'],
        'bakery:Event orders' => ['bake_orders', 'calendar', 'commerce.bakery.order.view', 'panel.bake_orders.index'],
        'bakery:Outlet supply' => ['bake_supplies', 'truck', 'commerce.bakery.supply.view', 'panel.bake_supplies.index'],
        'catering:Event booking' => ['event_bookings', 'calendar', 'service.events.booking.view', 'panel.event_bookings.index'],
        'catering:Menu and package' => ['event_packages', 'tag', 'service.events.package.view', 'panel.event_packages.index'],
        'catering:Procurement' => ['event_costs', 'bag', 'service.events.cost.view', 'panel.event_costs.index'],
        'catering:Staff' => ['event_teams', 'users', 'service.events.cost.view', 'panel.event_teams.index'],
        'catering:Event billing' => ['event_money', 'cash', 'service.events.money.view', 'panel.event_money.index'],
        // Batch 41: hotel, guest house and resort (M69); a small factory (M70).
        'hotel:Rooms' => ['hotel_rooms', 'home', 'service.hotel.room.view', 'panel.hotel_rooms.index'],
        'hotel:Reservations' => ['hotel_stays', 'calendar', 'service.hotel.booking.view', 'panel.hotel_stays.index'],
        'hotel:Check-in and out' => ['hotel_desk', 'key', 'service.hotel.guest.view', 'panel.hotel_desk.index'],
        'hotel:Guest billing' => ['hotel_bills', 'cash', 'service.hotel.bill.view', 'panel.hotel_bills.index'],
        'hotel:Housekeeping' => ['hotel_cleaning', 'check', 'service.hotel.room.view', 'panel.hotel_rooms.cleaning'],
        'hotel:Online agent commission' => ['hotel_agents', 'users', 'service.hotel.agent.view', 'panel.hotel_agents.index'],
        'factory:Bill of materials' => ['factory_boms', 'doc', 'commerce.factory.bom.view', 'panel.factory_boms.index'],
        'factory:Production orders' => ['factory_orders', 'cog', 'commerce.factory.order.view', 'panel.factory_orders.index'],
        'factory:Raw materials' => ['factory_raw', 'bag', 'core.inventory.item.view', 'panel.factory_goods.raw'],
        'factory:Finished goods' => ['factory_goods', 'box', 'core.inventory.item.view', 'panel.factory_goods.index'],
        // Batch 42: the rest of a factory (M70.04, M70.05), a furniture workshop (M71), a brick kiln (M72).
        'factory:Costing' => ['factory_costs', 'chart', 'commerce.factory.cost.view', 'panel.factory_costs.index'],
        'factory:Buyer orders' => ['factory_buyers', 'users', 'commerce.factory.buyer.view', 'panel.factory_buyers.index'],
        'furniture:Design and quote' => ['furniture_quotes', 'doc', 'commerce.furniture.order.view', 'panel.furniture_orders.quotes'],
        'furniture:Work orders' => ['furniture_orders', 'cog', 'commerce.furniture.order.view', 'panel.furniture_orders.index'],
        'furniture:Material cutting' => ['furniture_makes', 'bag', 'commerce.furniture.make.view', 'panel.furniture_makes.index'],
        'furniture:Delivery' => ['furniture_ready', 'truck', 'commerce.furniture.order.view', 'panel.furniture_orders.ready'],
        'furniture:Instalments' => ['sale_plans', 'calendar', 'commerce.furniture.plan.view', 'panel.sale_plans.index'],
        'brick:Production lots' => ['brick_seasons', 'cog', 'commerce.brick.season.view', 'panel.brick_seasons.index'],
        'brick:Fuel and labour' => ['brick_costs', 'bag', 'commerce.brick.cost.view', 'panel.brick_costs.index'],
        'brick:Costing' => ['brick_cost_report', 'chart', 'commerce.brick.cost.view', 'panel.brick_costs.report'],
        // Batch 43: bricks by class and the papers of a kiln (M72.04, M72.05), a school or madrasa (M73), a coaching centre (M74).
        'brick:Dispatch' => ['brick_sales', 'truck', 'core.sales.sale.view', 'panel.brick_sales.index'],
        'brick:Environment clearance' => ['licences', 'shield', 'core.document.document.view', 'panel.licences.index'],
        'school:Students' => ['school_students', 'users', 'education.school.student.view', 'panel.school_students.index'],
        'school:Classes' => ['school_classes', 'grid', 'education.school.student.view', 'panel.school_classes.index'],
        'school:Fee setup' => ['school_fee_heads', 'tag', 'education.school.fee.manage', 'panel.school_fee_heads.index'],
        'school:Fee collection' => ['school_fees', 'cash', 'education.school.fee.view', 'panel.school_fees.index'],
        'school:Guardian SMS' => ['school_messages', 'chat', 'education.school.message.send', 'panel.school_messages.index'],
        'school:Teacher pay' => ['school_pay', 'users', 'education.school.pay.view', 'panel.school_pay.index'],
        'coaching:Batches' => ['coaching_batches', 'grid', 'education.coaching.batch.view', 'panel.coaching_batches.index'],
        'coaching:Students' => ['coaching_students', 'users', 'education.coaching.student.view', 'panel.coaching_students.index'],
        'coaching:Class schedule' => ['coaching_week', 'calendar', 'education.coaching.batch.view', 'panel.coaching_batches.week'],
        'coaching:Fees' => ['coaching_fees', 'cash', 'education.coaching.fee.view', 'panel.coaching_fees.index'],
        // Batch 44: attendance of a coaching centre (M74.03), a private tutor (M75), a doctor's chamber (M76).
        'coaching:Attendance' => ['coaching_days', 'check', 'education.coaching.presence.view', 'panel.coaching_days.index'],
        'tutor:Students' => ['tutor_students', 'users', 'education.tutor.student.view', 'panel.tutor_students.index'],
        'tutor:Sessions' => ['tutor_days', 'calendar', 'education.tutor.lesson.view', 'panel.tutor_days.index'],
        'tutor:Monthly fees' => ['tutor_fees', 'cash', 'education.tutor.fee.view', 'panel.tutor_fees.index'],
        'tutor:Payment tracking' => ['tutor_dues', 'doc', 'education.tutor.fee.view', 'panel.tutor_fees.dues'],
        'doctor:Appointments' => ['chamber_book', 'calendar', 'health.chamber.serial.view', 'panel.chamber_serials.book'],
        'doctor:Patient queue' => ['chamber_serials', 'users', 'health.chamber.serial.view', 'panel.chamber_serials.index'],
        'doctor:Visit billing' => ['chamber_fees', 'cash', 'health.chamber.fee.view', 'panel.chamber_fees.index'],
        'doctor:Follow-up' => ['chamber_coming', 'calendar', 'health.chamber.serial.view', 'panel.chamber_serials.coming'],
        // Batch 45: a diagnostic centre (M77) and a vet clinic (M78).
        'diagnostic:Tests' => ['diag_tests', 'tag', 'health.diagnostic.test.view', 'panel.diag_tests.index'],
        'diagnostic:Report handover' => ['diag_ready', 'check', 'health.diagnostic.bill.view', 'panel.diag_ready.index'],
        'diagnostic:Reports' => ['diag_ready', 'check', 'health.diagnostic.bill.view', 'panel.diag_ready.index'],
        'diagnostic:Billing' => ['diag_bills', 'cash', 'health.diagnostic.bill.view', 'panel.diag_bills.index'],
        'diagnostic:Referring doctors' => ['diag_referrers', 'users', 'health.diagnostic.referrer.view', 'panel.diag_referrers.index'],
        'diagnostic:Reagents and kits' => ['diag_reagents', 'box', 'health.diagnostic.reagent.view', 'panel.diag_reagents.index'],
        'vet:Animal patients' => ['vet_animals', 'heart', 'health.vet.animal.view', 'panel.vet_animals.index'],
        'vet:Visits' => ['vet_visits', 'calendar', 'health.vet.visit.view', 'panel.vet_visits.index'],
        'vet:Vaccination' => ['vet_vaccines', 'shield', 'health.vet.vaccine.view', 'panel.vet_vaccines.index'],
        'vet:Medicines' => ['feed_goods', 'bag', 'core.inventory.item.view', 'panel.feed_goods.index'],
        'vet:Billing' => ['vet_bills', 'cash', 'health.vet.visit.view', 'panel.vet_visits.bills'],
        // Batch 46: a restaurant or food hotel (M82) and a pharmacy (M83).
        'restaurant:Menu' => ['rest_menu', 'tag', 'service.restaurant.menu.view', 'panel.rest_menu.index'],
        'restaurant:Tables and orders' => ['rest_orders', 'bag', 'service.restaurant.order.view', 'panel.rest_orders.index'],
        'restaurant:Kitchen slips' => ['rest_kitchen', 'check', 'service.restaurant.kitchen.record', 'panel.rest_kitchen.index'],
        'restaurant:Recipes' => ['rest_recipes', 'doc', 'service.restaurant.recipe.view', 'panel.rest_recipes.index'],
        'restaurant:Daily market and waste' => ['rest_market', 'box', 'service.restaurant.market.view', 'panel.rest_market.index'],
        'restaurant:Day close' => ['rest_day', 'chart', 'service.restaurant.report.view', 'panel.rest_day.index'],
        'pharmacy:Medicines' => ['med_goods', 'bag', 'core.inventory.item.view', 'panel.med_goods.index'],
        'pharmacy:Generic search' => ['med_search', 'tag', 'core.inventory.item.view', 'panel.med_goods.search'],
        'pharmacy:Batch and expiry' => ['expiry_watch', 'bell', 'core.inventory.lot.view', 'panel.expiry_watch.index'],
        'pharmacy:Company dues' => ['company_dues', 'cash', 'commerce.pharmacy.company.view', 'panel.company_dues.index'],
        'pharmacy:Licences' => ['licences', 'shield', 'core.document.document.view', 'panel.licences.index'],
        // Batch 47: a garage (M84) and a fish farm with its hatchery (M85). "Cycle profit" (M85.06) came with batch 48.
        'garage:Customer vehicles' => ['garage_vehicles', 'arrow', 'service.garage.vehicle.view', 'panel.garage_vehicles.index'],
        'garage:Job cards' => ['garage_jobs', 'doc', 'service.garage.job.view', 'panel.garage_jobs.index'],
        'garage:Parts and labour bill' => ['garage_bills', 'cash', 'service.garage.bill.record', 'panel.garage_bills.index'],
        'garage:Mechanics' => ['garage_mechanics', 'users', 'service.garage.wage.view', 'panel.garage_mechanics.index'],
        'garage:Service reminders' => ['garage_reminders', 'bell', 'service.garage.reminder.view', 'panel.garage_reminders.index'],
        'fish:Ponds' => ['fish_ponds', 'home', 'agri.livestock.unit.view', 'panel.fish_ponds.index'],
        'fish:Culture cycles' => ['fish_cycles', 'calendar', 'agri.livestock.unit.view', 'panel.fish_cycles.index'],
        'fish:Feed and treatment' => ['fish_daily', 'check', 'agri.livestock.record.create', 'panel.fish_daily.index'],
        'fish:Harvest and sales' => ['fish_sales', 'cash', 'agri.livestock.money.create', 'panel.fish_sales.index'],
        'fish:Hatchery' => ['hatchery', 'sparkle', 'agri.fishery.hatchery.view', 'panel.hatchery.index'],
        'fish:Cycle profit' => ['fish_profit', 'chart', 'agri.livestock.profit.view', 'panel.fish_profit.index'], // batch 48 (M85.06)
        'POS counter' => ['pos', 'cash', 'commerce.pos.sale.create', 'panel.pos.index'],
        // Batch 51: lines of a shop, a supplier, a transport and a repair business whose pages stood only in the common groups.
        'Purchases and suppliers' => ['purchases', 'bag', 'core.purchase.purchase.view', 'panel.purchases.index'],
        'Sales and invoices' => ['sales', 'cash', 'core.sales.sale.view', 'panel.sales.index'],
        'Dues' => ['dues', 'users', 'core.ledger.dues.view', 'panel.dues.index'],
        'Shift close' => ['pos_shifts', 'check', 'commerce.pos.shift.view', 'panel.pos_shifts.index'],
        'Quotations and orders' => ['quotations', 'doc', 'core.sales.quotation.view', 'panel.quotations.index'],
        'Invoices and challans' => ['sales', 'cash', 'core.sales.sale.view', 'panel.sales.index'],
        'Price lists' => ['price_lists', 'tag', 'core.sales.price_list.view', 'panel.price_lists.index'],
        'supplier:Collections' => ['collections', 'tag', 'core.sales.collection.view', 'panel.collections.index'],
        'transport:Arrears' => ['daily_arrears', 'cash', 'transport.collection.deposit.view', 'panel.daily_arrears.index'],
        'transport:Driver settlement' => ['driver_ledger', 'doc', 'transport.collection.deposit.view', 'panel.driver_ledger.index'],
        'repair:Job cards' => ['service_jobs', 'doc', 'commerce.service.money.view', 'panel.service_jobs.index'],
        'repair:Quotations' => ['quotations', 'doc', 'core.sales.quotation.view', 'panel.quotations.index'],
        'repair:Warranty' => ['service_warranty', 'shield', 'commerce.service.booking.view', 'panel.service_warranty.index'],
    ];

    /**
     * The pages of vehicles and drivers (M37, M38), shown when the business
     * has those modules on (batch 21).
     *
     * @return list<array|null>
     */
    private static function transportItems(Business $business): array
    {
        $on = CustomFields::modulesOn($business);
        $items = [];

        if (in_array('M38', $on, true)) {
            $items[] = self::item('daily_deposits', __('panel.menu.daily_deposits'), 'cash', 'transport.collection.deposit.view', route: 'panel.daily_deposits.index');
            // Batch 22: what is carried from day to day (M38.03, M38.04), entries written later than their day (M38.05).
            $items[] = self::item('daily_arrears', __('panel.menu.daily_arrears'), 'cash', 'transport.collection.deposit.view', route: 'panel.daily_arrears.index');
            // Batch 24: the account of each driver and who owes for how long (M38.06).
            $items[] = self::item('driver_ledger', __('panel.menu.driver_ledger'), 'doc', 'transport.collection.deposit.view', route: 'panel.driver_ledger.index');
            $items[] = self::item('daily_backdated', __('panel.menu.daily_backdated'), 'doc', 'transport.collection.backdated.view', route: 'panel.daily_backdated.index');
            $items[] = self::item('daily_targets', __('panel.menu.daily_targets'), 'check', 'transport.collection.target.view', route: 'panel.daily_targets.index');
        }
        if (in_array('M37', $on, true)) {
            $items[] = self::item('vehicles', __('panel.menu.vehicles'), 'truck', 'transport.vehicle.vehicle.view', route: 'panel.vehicles.index');
            $items[] = self::item('drivers', __('panel.menu.drivers'), 'users', 'transport.vehicle.driver.view', route: 'panel.drivers.index');
            $items[] = self::item('vehicle_duties', __('panel.menu.vehicle_duties'), 'calendar', 'transport.vehicle.duty.view', route: 'panel.vehicle_duties.index');
            $items[] = self::item('vehicle_papers', __('panel.menu.vehicle_papers'), 'doc', 'transport.vehicle.vehicle.view', route: 'panel.vehicle_papers.index');
            // Batch 24: parts and repairs (M37.05), accidents and fines (M37.06).
            $items[] = self::item('vehicle_costs', __('panel.menu.vehicle_costs'), 'cog', 'transport.vehicle.cost.view', route: 'panel.vehicle_costs.index');
            $items[] = self::item('vehicle_incidents', __('panel.menu.vehicle_incidents'), 'shield', 'transport.vehicle.incident.view', route: 'panel.vehicle_incidents.index');
        }
        // Batch 24: the own parts in stock (M37.05); other types have these entries behind the stock menu of their type.
        if ($business->type === 'transport' && in_array('M09', $on, true)) {
            $items[] = self::item('items', __('panel.menu.parts_stock'), 'box', 'core.inventory.item.view', route: 'panel.items.index');
            $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
        }
        // Batch 24: vehicles rented out (M39.01 to M39.03), trips of trucks and buses (M39.04).
        if (in_array('M39', $on, true)) {
            $items[] = self::item('rentals', __('panel.menu.rentals'), 'calendar', 'transport.rental.booking.view', route: 'panel.rentals.index');
            $items[] = self::item('trips', __('panel.menu.trips'), 'truck', 'transport.trip.trip.view', route: 'panel.trips.index');
        }
        // Batch 25: fuel and mileage (M40.02).
        if (in_array('M40', $on, true)) {
            // Batch 26: a city bus and its owners (M40.03), a garage that charges batteries (M40.04).
            $items[] = self::item('bus_sheets', __('panel.menu.bus_sheets'), 'truck', 'transport.city_bus.sheet.view', route: 'panel.bus_sheets.index');
            $items[] = self::item('charging', __('panel.menu.charging'), 'cash', 'transport.charging.log.view', route: 'panel.charging.index');
            $items[] = self::item('fuel_logs', __('panel.menu.fuel_logs'), 'cash', 'transport.fleet.fuel.view', route: 'panel.fuel_logs.index');
        }

        return $items;
    }

    /**
     * The farm's other pages (M05 to M08, M41), shown when the business has
     * those modules on: farm profile, today's tasks, plans and reminders,
     * attendance, wage register, machines, and the stock of a farm.
     *
     * @return list<array|null>
     */
    private static function farmItems(Business $business): array
    {
        $on = CustomFields::modulesOn($business);
        $has = fn (string $code) => in_array($code, $on, true);
        $items = [];

        if ($has('M05')) {
            $items[] = self::item('farm', __('panel.menu.farm'), 'home', 'agri.farm.farm.view', route: 'panel.farm.show');
        }
        if ($has('M06')) {
            $items[] = self::item('tasks', __('panel.menu.tasks'), 'check', null, route: 'panel.tasks.index');
            $items[] = self::item('schedules', __('panel.menu.schedules'), 'clock', 'agri.crop_cycle.schedule.view', route: 'panel.schedules.index');
            $items[] = self::item('input_uses', __('input_uses.title'), 'box', 'agri.crop_cycle.activity.view', route: 'panel.input_uses.index');
        }
        if ($has('M07')) {
            $items[] = self::item('attendance', __('panel.menu.attendance'), 'calendar', 'agri.labor.attendance.view', route: 'panel.attendance.index');
            $items[] = self::item('wage_register', __('panel.menu.wage_register'), 'cash', 'agri.labor.wage.view', route: 'panel.wage_register.index');
            $items[] = self::item('wage_advances', __('wage_advances.title'), 'cash', 'agri.labor.wage.view', route: 'panel.wage_advances.index'); // batch 50 (M07.03)
            $items[] = self::item('machines', __('panel.menu.machines'), 'cog', 'agri.labor.machine.view', route: 'panel.machines.index');
        }
        if ($has('M05') || $has('M08')) {
            $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            $items[] = self::item('stores', __('panel.menu.stores'), 'shop', 'core.inventory.stock.view', route: 'panel.stores.index');
            $items[] = self::item('online_stock', __('online_stock.menu'), 'bag', 'core.inventory.online.view', route: 'panel.online_allotments.index');
            $items[] = self::item('lots', __('lots.title'), 'tag', 'core.inventory.lot.view', route: 'panel.lots.index');
        }
        if ($has('M08')) {
            $items[] = self::item('crop_uses', __('crop_uses.title'), 'heart', 'agri.harvest.other_use.view', route: 'panel.crop_uses.index');
        }
        // Batch 25: weather and alerts (M28), prices of the markets (M29), advice on crops (M27), animals and fish (M30).
        if ($has('M28')) {
            $items[] = self::item('weather', __('panel.menu.weather'), 'calendar', 'agri.weather.forecast.view', route: 'panel.weather.index');
        }
        if ($has('M29')) {
            $items[] = self::item('market_prices', __('panel.menu.market_prices'), 'chart', 'agri.market.price.view', route: 'panel.market_prices.index');
        }
        if ($has('M27')) {
            $items[] = self::item('crop_photos', __('panel.menu.crop_photos'), 'sparkle', 'agri.advice.photo.create', route: 'panel.crop_photos.index');
            $items[] = self::item('farm_knowledge', __('panel.menu.farm_knowledge'), 'doc', 'agri.advice.knowledge.view', route: 'panel.farm_knowledge.index');
            $items[] = self::item('farm_cases', __('panel.menu.farm_cases'), 'chat', 'agri.advice.case.view', route: 'panel.farm_cases.index');
        }
        if ($has('M30')) {
            $items[] = self::item('livestock', __('panel.menu.livestock'), 'heart', 'agri.livestock.unit.view', route: 'panel.livestock.index');
            $items[] = self::item('livestock_books', __('panel.menu.livestock_books'), 'cash', 'agri.livestock.profit.view', route: 'panel.livestock_books.index');
        }

        return $items;
    }

    /** "Products and stock", "Stock", "Parts stock", "Cosmetics stock" and the like. */
    public static function isStockMenu(string $english): bool
    {
        return $english === 'Products and stock' || preg_match('/(^|\s)stock$/i', $english) === 1;
    }

    /** Label of a menu that is not built yet, for the "next step" page. */
    public static function find(Business $business, string $key): ?string
    {
        foreach (self::groups($business) as $group) {
            foreach ($group['items'] as $item) {
                if ($item['key'] === $key) {
                    return $item['label'];
                }
            }
        }

        return null;
    }

    /**
     * The menu lines of the type (batch 49). A type an admin made has no page
     * of its own, so with the stock module on it always gets a line for goods.
     *
     * @return list<array{bn: string, en: string, key?: string, added?: bool}>
     */
    private static function typeLines(Business $business, array $type): array
    {
        $lines = BusinessTypeCatalog::panelMenus((string) $business->type);
        $goods = in_array('M09', CustomFields::modulesOn($business), true);
        $isStock = fn (array $line) => self::isStockMenu($line['key'] ?? $line['en']);
        // A stock line that an admin added needs the stock module.
        $lines = array_values(array_filter($lines, fn (array $line) => $goods || ! ($line['added'] ?? false) || ! $isStock($line)));

        if ($type['made'] && $goods && array_filter($lines, $isStock) === []) {
            $lines[] = ['bn' => (string) __('business_types.made.goods', [], 'bn'), 'en' => (string) __('business_types.made.goods', [], 'en'), 'key' => 'Products and stock'];
        }

        return $lines;
    }

    /** Is a page of the panel open for this business: one of the modules its route asks for is on. */
    private static function opens(string $route, Business $business): bool
    {
        foreach ((array) Route::getRoutes()->getByName($route)?->middleware() as $name) {
            if (is_string($name) && preg_match('/(?:^module|\\\\RequireModule):(.+)$/', $name, $m) === 1 && array_filter(explode(',', $m[1]), fn (string $key) => \App\Modules\Sync\Support\SyncGate::moduleOn($business, $key)) === []) {
                return false;
            }
        }

        return true;
    }

    private static function item(string $key, string $label, string $icon, ?string $permission, ?string $route = null): ?array
    {
        if ($permission !== null && (! Access::allows($permission) || ! OldPapers::inMenu(CurrentBusiness::get(), $key, $permission))) {
            return null;
        }

        $built = $route !== null && Route::has($route);

        // Batch 51: no line to a page that only says that its part of the software is off ("module:" on the route); 22 types had one to the depreciation of assets.
        if ($built && ($business = CurrentBusiness::get()) !== null && ! self::opens($route, $business)) {
            return null;
        }

        $base = $built ? preg_replace('/\.index$/', '', $route) : null;

        return [
            'key' => $key,
            'label' => $label,
            'icon' => $icon,
            'url' => $built ? route($route) : route('panel.soon', $key),
            'active' => $built ? request()->routeIs($route, $base.'.*') : request()->routeIs('panel.soon') && request()->route('menu') === $key,
            'soon' => ! $built,
        ];
    }
}
