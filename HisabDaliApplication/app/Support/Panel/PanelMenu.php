<?php

namespace App\Support\Panel;

use App\Models\Business;
use App\Support\Access\Access;
use App\Support\Fields\CustomFields;
use App\Support\Site\BusinessGuide;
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
        $type = BusinessGuide::find($business->type);
        $groups = [];

        $groups[] = ['key' => 'main', 'label' => '', 'items' => [
            self::item('home', __('panel.menu.dashboard'), 'home', 'core.report.dashboard.view', route: 'panel.home'),
        ]];

        if ($type) {
            $items = [];

            foreach ($type['menus'] as $i => $menu) {
                // A type's own stock menu ("Products and stock", "Parts stock" ...) opens the product list (M09).
                if (self::isStockMenu($menu['en'])) {
                    $items[] = self::item('items', $en ? $menu['en'] : $menu['bn'], 'box', 'core.inventory.item.view', route: 'panel.items.index');
                    $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
                    $items[] = self::item('stores', __('panel.menu.stores'), 'shop', 'core.inventory.stock.view', route: 'panel.stores.index');

                    continue;
                }
                // A built page for this menu (batch 3: the farm menus open their own lists).
                if (isset(self::BUILT[$menu['en']])) {
                    [$key, $icon, $permission, $route] = self::BUILT[$menu['en']];
                    $items[] = self::item($key, $en ? $menu['en'] : $menu['bn'], $icon, $permission, route: $route);

                    continue;
                }
                $items[] = self::item('type-'.$i, $en ? $menu['en'] : $menu['bn'], 'grid', null);
            }

            $groups[] = ['key' => 'type', 'label' => $en ? $type['en'] : $type['bn'], 'items' => $items];
        }

        $groups[] = ['key' => 'farm', 'label' => __('panel.menu.farm_work'), 'items' => self::farmItems($business)];

        $groups[] = ['key' => 'accounts', 'label' => __('panel.menu.accounts'), 'items' => [
            self::item('parties', __('panel.menu.parties'), 'users', 'core.party.party.view', route: 'panel.parties.index'),
            self::item('cash', __('panel.menu.cash'), 'cash', 'core.ledger.account.view', route: 'panel.accounts.index'),
            self::item('heads', __('panel.menu.heads'), 'tag', 'core.ledger.expense.view', route: 'panel.heads.index'),
            self::item('assets', __('panel.menu.assets'), 'truck', 'core.asset.asset.view', route: 'panel.assets.index'),
            self::item('documents', __('panel.menu.documents'), 'doc', 'core.document.document.view', route: 'panel.documents.index'),
            self::item('expenses', __('panel.menu.expenses'), 'doc', 'core.ledger.expense.view'),
            self::item('reports', __('panel.menu.reports'), 'chart', 'core.report.money.view'),
        ]];

        $groups[] = ['key' => 'settings', 'label' => __('panel.menu.settings'), 'items' => [
            self::item('business', __('panel.menu.business'), 'shop', 'core.business.profile.view', route: 'panel.business.show'),
            self::item('villages', __('villages.panel_title'), 'pin', 'core.business.profile.view', route: 'panel.village_proposals.index'),
            self::item('staff', __('panel.menu.staff'), 'users', 'core.business.member.view', route: 'panel.staff.index'),
            self::item('roles', __('panel.menu.roles'), 'key', 'core.business.role.view', route: 'panel.roles.index'),
            self::item('audit', __('panel.menu.audit'), 'shield', 'core.business.audit_log.view', route: 'panel.audit_log.index'),
            self::item('modules', __('panel.menu.modules'), 'grid', 'core.registry.module.update'),
        ]];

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
    ];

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
        }
        if ($has('M07')) {
            $items[] = self::item('attendance', __('panel.menu.attendance'), 'calendar', 'agri.labor.attendance.view', route: 'panel.attendance.index');
            $items[] = self::item('wage_register', __('panel.menu.wage_register'), 'cash', 'agri.labor.wage.view', route: 'panel.wage_register.index');
            $items[] = self::item('machines', __('panel.menu.machines'), 'cog', 'agri.labor.machine.view', route: 'panel.machines.index');
        }
        if ($has('M05') || $has('M08')) {
            $items[] = self::item('stock', __('panel.menu.stock'), 'bag', 'core.inventory.stock.view', route: 'panel.stock.index');
            $items[] = self::item('stores', __('panel.menu.stores'), 'shop', 'core.inventory.stock.view', route: 'panel.stores.index');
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

    private static function item(string $key, string $label, string $icon, ?string $permission, ?string $route = null): ?array
    {
        if ($permission !== null && ! Access::allows($permission)) {
            return null;
        }

        $built = $route !== null && Route::has($route);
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
