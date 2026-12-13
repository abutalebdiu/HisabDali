<?php

namespace App\Support\Panel;

use App\Models\Business;
use App\Support\Access\Access;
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

                    continue;
                }
                $items[] = self::item('type-'.$i, $en ? $menu['en'] : $menu['bn'], 'grid', null);
            }

            $groups[] = ['key' => 'type', 'label' => $en ? $type['en'] : $type['bn'], 'items' => $items];
        }

        $groups[] = ['key' => 'accounts', 'label' => __('panel.menu.accounts'), 'items' => [
            self::item('parties', __('panel.menu.parties'), 'users', 'core.party.party.view', route: 'panel.parties.index'),
            self::item('cash', __('panel.menu.cash'), 'cash', 'core.ledger.account.view', route: 'panel.accounts.index'),
            self::item('heads', __('panel.menu.heads'), 'tag', 'core.ledger.expense.view', route: 'panel.heads.index'),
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

        foreach ($groups as $i => $group) {
            $groups[$i]['items'] = array_values(array_filter($group['items']));
        }

        return array_values(array_filter($groups, fn ($g) => $g['items'] !== []));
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
