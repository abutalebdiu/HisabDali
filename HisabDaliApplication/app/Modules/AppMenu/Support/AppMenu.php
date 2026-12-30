<?php

namespace App\Modules\AppMenu\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Support\Fields\CustomFields;
use App\Support\Panel\PanelMenu;

/**
 * M31.05 The menu and screen list the app downloads (FR-M31.05-01..10). Added by hand.
 *
 * A read-only adapter over App\Support\Panel\PanelMenu, so the web panel and
 * the app show the same menu: PanelMenu already leaves out entries the member
 * has no permission for. This class adds what the app needs on top:
 *
 *  - both languages for every label (FR-M31.05-07), by asking PanelMenu once
 *    in Bangla and once in English;
 *  - the plan module each entry belongs to (config hisabdali.app_menu.item_modules),
 *    and leaves out entries whose module is off for the business or does not
 *    reach its district (ModuleCatalog::reachesBusiness);
 *  - a flat screen list, the member's permission keys and the modules on;
 *  - menu_version, a short hash of all of the above, so the app can keep the
 *    menu and ask again with If-None-Match (FR-M31.05-10).
 *
 * PanelMenu has no module codes, so entries without a mapping (the business
 * type's own menus, "type-0", "type-1" ...) follow the panel: shown whenever
 * the panel shows them.
 */
class AppMenu
{
    /** Item key => plan module, when config has none. */
    public const ITEM_MODULES = [
        'home' => 'M23',
        'items' => 'M09',
        'parties' => 'M10',
        'cash' => 'M13',
        'expenses' => 'M13',
        'reports' => 'M23',
        'business' => 'M02',
        'villages' => 'M03',
        'staff' => 'M02',
        'roles' => 'M02',
        'audit' => 'M02',
        'modules' => 'M31',
    ];

    public const PLATFORMS = ['app', 'web'];

    /**
     * @return array{menu_version: string, business: array, platform: string, groups: list<array>, screens: list<array>, modules: list<string>, permissions: list<string>, messages: array}
     */
    public static function build(Business $business, ?Membership $membership, string $platform = 'app'): array
    {
        $modulesOn = CustomFields::modulesOn($business);
        sort($modulesOn);
        $map = (array) config('hisabdali.app_menu.item_modules', self::ITEM_MODULES);

        $bn = self::inLocale('bn', fn () => PanelMenu::groups($business));
        $en = self::inLocale('en', fn () => PanelMenu::groups($business));
        $enLabels = [];

        foreach ($en as $group) {
            $enLabels['group:'.$group['key']] = $group['label'];

            foreach ($group['items'] as $item) {
                $enLabels['item:'.$item['key']] = $item['label'];
            }
        }

        $groups = [];
        $screens = [];

        foreach ($bn as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                $module = $map[$item['key']] ?? null;

                if ($module !== null && ! in_array($module, $modulesOn, true)) {
                    continue;
                }

                $row = [
                    'key' => $item['key'],
                    'label_bn' => $item['label'],
                    'label_en' => $enLabels['item:'.$item['key']] ?? $item['label'],
                    'icon' => $item['icon'],
                    'path' => (string) (parse_url($item['url'], PHP_URL_PATH) ?: '/'),
                    'module' => $module,
                    'built' => ! $item['soon'],
                ];

                $items[] = $row;
                $screens[] = ['key' => $row['key'], 'group' => $group['key'], 'path' => $row['path'], 'module' => $module, 'built' => $row['built']];
            }

            if ($items === []) {
                continue;
            }

            $groups[] = [
                'key' => $group['key'],
                'label_bn' => $group['label'],
                'label_en' => $enLabels['group:'.$group['key']] ?? $group['label'],
                'items' => $items,
            ];
        }

        $permissions = $membership?->role?->permissionKeys() ?? [];
        sort($permissions);

        $payload = [
            'business' => ['id' => (string) $business->getKey(), 'name' => $business->name, 'type' => $business->type],
            'platform' => $platform,
            'groups' => $groups,
            'screens' => $screens,
            'modules' => $modulesOn,
            'permissions' => array_values(array_unique($permissions)),
            'messages' => self::messages(),
        ];

        return ['menu_version' => self::version($payload)] + $payload;
    }

    /** "m-" and 16 hex letters of the payload's hash; changes whenever anything in the menu changes. */
    public static function version(array $payload): string
    {
        return 'm-'.substr(hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), 0, 16);
    }

    /** MSG-M31.05-01..04 in both languages, for the app to show offline. */
    public static function messages(): array
    {
        $out = [];

        foreach (['not_loaded', 'online_only_mark', 'update_for_feature', 'refreshed'] as $key) {
            $out[$key] = [
                'bn' => __('app_menu.messages.'.$key, [], 'bn'),
                'en' => __('app_menu.messages.'.$key, [], 'en'),
            ];
        }

        return $out;
    }

    /** Run $build with the page language set to $locale, then put the old one back. */
    private static function inLocale(string $locale, \Closure $build): mixed
    {
        $before = app()->getLocale();
        app()->setLocale($locale);

        try {
            return $build();
        } finally {
            app()->setLocale($before);
        }
    }
}
