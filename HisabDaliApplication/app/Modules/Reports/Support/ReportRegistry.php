<?php

namespace App\Modules\Reports\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Support\Access\Permissions;
use App\Support\Access\PlatformRoles;
use App\Support\Modules\Modules;
use App\Support\Site\BusinessGuide;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * M23.06 Report registry. Added by hand.
 *
 * Every module that offers reports or dashboard cards declares them in
 * app/Modules/<Folder>/reports.php (the R1 stand-in for the module manifest of
 * M31.01; the hub, the dashboard and the admin list hold no list of their own,
 * FR-M23.06-01):
 *
 *     return ['module' => 'core.report', 'reports' => [[...]], 'cards' => [[...]]];
 *
 * all()             every entry, with defaults filled in, 'module' (declaring module key),
 *                   'type' ('report' or 'card') and 'source' (file); read once per request.
 * reports($b, $u)   FR-M23.06-03 visible business 'report' entries, by group order → sort → key,
 *                   each with url, label, description, group_label, money_visible, export_formats.
 * cards($b, $u)     visible cards in registry order, each with url, label, money_visible, max_rows.
 * platformReports($u) platform entries the admin's keys open.
 * errors()          BR-M23.06-02 checks; an empty list means every declaration is fine
 *                   (ReportRegistryTest asserts it; the CI stand-in for modules:validate).
 */
final class ReportRegistry
{
    public const KINDS = ['report', 'document'];

    public const SCOPES = ['business', 'user', 'platform'];

    public const ALL_FORMATS = ['pdf', 'xlsx', 'csv', 'png', 'text'];

    public const WIDGETS = ['totals', 'amount_rows', 'list'];

    /** Three or more dot parts: module key (two parts) plus at least one more. */
    public const KEY_PATTERN = '/^[a-z]+\.[a-z_]+\.[a-z_]+(\.[a-z_]+)*$/';

    /** @return array{reports: list<array>, cards: list<array>} */
    public static function all(): array
    {
        if (app()->bound('reports.registry')) {
            return app('reports.registry')['entries'];
        }

        $loaded = self::load();
        app()->instance('reports.registry', $loaded);

        return $loaded['entries'];
    }

    public static function find(string $key): ?array
    {
        $all = self::all();

        foreach ([...$all['reports'], ...$all['cards']] as $entry) {
            if ($entry['key'] === $key) {
                return $entry;
            }
        }

        return null;
    }

    /** Forget the cached declarations (tests that add a file). */
    public static function flush(): void
    {
        app()->forgetInstance('reports.registry');
        ModuleSwitch::flush();
        ReportAccess::flush();
    }

    /** @return list<array> */
    public static function reports(Business $b, User $u): array
    {
        // 'when' (batch 45): a report that only makes sense for some businesses, as [class, method] asked with the business.
        $rows = array_filter(self::all()['reports'], fn (array $e) => $e['scope'] === 'business' && $e['kind'] === 'report' && ReportAccess::canView($b, $u, $e) && (! isset($e['when']) || ($e['when'])($b)));

        $rows = array_map(fn (array $e) => self::decorate($e) + [
            'money_visible' => ReportAccess::canSeeMoney($b, $u, $e),
            'export_formats' => ReportAccess::exportFormats($b, $u, $e),
        ], $rows);

        return self::ordered($rows);
    }

    /** @return list<array> */
    public static function cards(Business $b, User $u): array
    {
        $rows = array_filter(self::all()['cards'], fn (array $e) => $e['scope'] === 'business' && ReportAccess::canView($b, $u, $e));

        $rows = array_map(fn (array $e) => self::decorate($e) + [
            'money_visible' => ReportAccess::canSeeMoney($b, $u, $e),
        ], $rows);

        usort($rows, fn ($a, $b) => [$a['sort'], $a['key']] <=> [$b['sort'], $b['key']]);

        return array_values($rows);
    }

    /** @return list<array> */
    public static function platformReports(User $u): array
    {
        $rows = array_filter(self::all()['reports'], fn (array $e) => $e['scope'] === 'platform' && $e['kind'] === 'report'
            && ReportAccess::adminHolds($u, (string) ($e['permission'] ?? '')));

        $rows = array_map(fn (array $e) => self::decorate($e) + [
            'money_visible' => $e['money_permission'] === null || ReportAccess::adminHolds($u, (string) $e['money_permission']),
            'export_formats' => $e['export_permission'] !== null && ReportAccess::adminHolds($u, (string) $e['export_permission']) ? ReportAccess::formats($e) : [],
        ], $rows);

        return self::ordered($rows);
    }

    /**
     * Groups of a resolved list, in BR-M23.06-03 order, without empty groups.
     *
     * @return list<array{key: string, label: string, count: int}>
     */
    public static function groupsOf(array $entries): array
    {
        $counts = array_count_values(array_column($entries, 'group'));
        $out = [];

        foreach (ReportSettings::groups() as $key => $g) {
            if (($counts[$key] ?? 0) > 0) {
                $out[] = ['key' => $key, 'label' => ReportSettings::groupLabel($key), 'count' => $counts[$key]];
            }
        }

        return $out;
    }

    /** @return list<string> BR-M23.06-02 failures, each "rule · entry · detail" */
    public static function errors(): array
    {
        return self::validate(app()->bound('reports.registry') ? app('reports.registry') : self::load());
    }

    /** @param array{entries: array{reports: list<array>, cards: list<array>}, errors: list<string>} $loaded */
    private static function validate(array $loaded): array
    {
        $errors = $loaded['errors'];
        $all = $loaded['entries'];
        $seenKeys = [];
        $seenDocs = [];
        $seenRoutes = [];

        foreach ([...$all['reports'], ...$all['cards']] as $e) {
            $key = $e['key'];
            $fail = function (string $rule, string $detail = '') use (&$errors, $key) {
                $errors[] = trim("{$rule} · {$key}".($detail !== '' ? " · {$detail}" : ''));
            };

            // Key pattern, length and the declaring module's prefix.
            if (! preg_match(self::KEY_PATTERN, $key) || mb_strlen($key) < 5 || mb_strlen($key) > 80) {
                $fail('key_pattern');
            }

            if (! str_starts_with($key, $e['module'].'.')) {
                $fail('key_module', 'declared by '.$e['module']);
            }

            if (isset($seenKeys[$key])) {
                $fail('key_unique', 'also in '.$seenKeys[$key]);
            }
            $seenKeys[$key] = $e['source'];

            // Labels in both languages.
            [$min, $max] = (array) ReportSettings::get($e['type'] === 'card' ? 'report.card_label_length' : 'report.label_length');

            foreach (['label_bn', 'label_en'] as $field) {
                $len = mb_strlen(trim((string) ($e[$field] ?? '')));

                if ($len < $min || $len > $max) {
                    $fail('labels', $field);
                }
            }

            foreach (['description_bn', 'description_en'] as $field) {
                if (mb_strlen((string) ($e[$field] ?? '')) > (int) ReportSettings::get('report.description_max')) {
                    $fail('description_length', $field);
                }
            }

            if (! in_array($e['scope'], self::SCOPES, true)) {
                $fail('scope', (string) $e['scope']);
            }

            // Permissions exist; platform uses admin.* keys, business never does.
            $platform = $e['scope'] === 'platform';

            if ($e['type'] === 'report' && $e['scope'] !== 'user' && ($e['permission'] === null || $e['permission'] === '')) {
                $fail('permission_required');
            }

            foreach (['permission', 'money_permission', 'export_permission'] as $field) {
                $p = $e[$field];

                if ($p === null || $p === '') {
                    continue;
                }

                $isAdmin = str_starts_with((string) $p, 'admin.');

                if ($platform !== $isAdmin) {
                    $fail('permission_scope', "{$field} {$p}");
                } elseif (! self::permissionExists((string) $p)) {
                    $fail('permission_unknown', "{$field} {$p}");
                }
            }

            if (! is_int($e['sort']) || $e['sort'] < ReportSettings::get('report.sort_range')[0] || $e['sort'] > ReportSettings::get('report.sort_range')[1]) {
                $fail('sort_range');
            }

            // Layer rule on requires_modules (BR-M31.01-03).
            $layer = explode('.', $e['module'])[0];
            $known = ModuleSwitch::keys();

            foreach ((array) $e['requires_modules'] as $m) {
                $mLayer = explode('.', (string) $m)[0];

                if (! in_array($m, $known, true)) {
                    $fail('requires_unknown', (string) $m);
                } elseif ($mLayer !== 'core' && $mLayer !== $layer) {
                    $fail('layer_rule', (string) $m);
                }
            }

            $types = self::businessTypeKeys();

            foreach ((array) $e['business_types'] as $t) {
                if ($types !== [] && ! in_array($t, $types, true)) {
                    $fail('business_type_unknown', (string) $t);
                }
            }

            // Routes declared and unique per platform.
            foreach (['route_web', 'route_app'] as $field) {
                $r = $e[$field] ?? null;

                if ($r === null || $r === '') {
                    continue;
                }

                if ($field === 'route_web' && ! self::routeExists((string) $r)) {
                    $fail('route_unknown', (string) $r);
                }

                // Unique among reports; several cards may open the same list page.
                $slot = $field.':'.$r;

                if ($e['type'] === 'report' && isset($seenRoutes[$slot])) {
                    $fail('route_unique', "{$field} {$r} also on {$seenRoutes[$slot]}");
                }
                if ($e['type'] === 'report') {
                    $seenRoutes[$slot] = $key;
                }
            }

            if ($e['type'] === 'report') {
                self::checkReport($e, $fail, $seenDocs);
            } else {
                self::checkCard($e, $fail);
            }
        }

        return array_values($errors);
    }

    // ------------------------------------------------------------------

    private static function checkReport(array $e, callable $fail, array &$seenDocs): void
    {
        if (! in_array($e['kind'], self::KINDS, true)) {
            $fail('kind', (string) $e['kind']);
        }

        $groups = (array) (ReportSettings::get('report.scope_groups')[$e['scope']] ?? []);

        if (! in_array($e['group'], $groups, true)) {
            $fail('group_scope', "{$e['group']} for {$e['scope']}");
        }

        $formats = (array) $e['formats'];
        $hasExport = $e['export_permission'] !== null && $e['export_permission'] !== '';

        if ($hasExport !== ($formats !== [])) {
            $fail('formats_export', $hasExport ? 'export_permission without formats' : 'formats without export_permission');
        }

        foreach ($formats as $f) {
            if (! in_array($f, self::ALL_FORMATS, true)) {
                $fail('formats_unknown', (string) $f);
            } elseif (in_array($f, ['png', 'text'], true) && $e['kind'] !== 'document') {
                $fail('formats_document_only', (string) $f);
            }
        }

        $api = $e['api'] ?? null;
        $prefix = ['business' => '/businesses/{b}/', 'user' => '/me/', 'platform' => '/admin/'][$e['scope']] ?? null;

        if ($api !== null && $api !== '' && $prefix !== null && ! str_starts_with((string) $api, $prefix)) {
            $fail('api_prefix', (string) $api);
        }

        if (! in_array($e['offline'], ['local', 'last_copy', 'none'], true)) {
            $fail('offline', (string) $e['offline']);
        }

        $doc = $e['doc_id'] ?? null;

        if ($doc !== null && $doc !== '') {
            if (! preg_match('/^RPT-\d{2}$/', (string) $doc)) {
                $fail('doc_id_pattern', (string) $doc);
            } elseif (isset($seenDocs[$doc])) {
                $fail('doc_id_unique', "{$doc} also on {$seenDocs[$doc]}");
            }
            $seenDocs[$doc] = $e['key'];
        }
    }

    private static function checkCard(array $e, callable $fail): void
    {
        if (! in_array($e['widget'], self::WIDGETS, true)) {
            $fail('widget', (string) $e['widget']);
        }

        if (! is_bool($e['period_aware'])) {
            $fail('period_aware');
        }

        if (! is_int($e['max_rows']) || $e['max_rows'] < 1 || $e['max_rows'] > 10) {
            $fail('max_rows');
        }

        if (! in_array($e['empty'], ['hide', 'show'], true)) {
            $fail('empty', (string) $e['empty']);
        }

        if (! in_array($e['offline'], ['local', 'last_copy'], true)) {
            $fail('offline', (string) $e['offline']);
        }

        $provider = $e['provider'] ?? null;

        if (! is_string($provider) || ! class_exists($provider) || ! is_subclass_of($provider, CardProvider::class)) {
            $fail('provider', (string) (is_string($provider) ? $provider : 'missing'));
        }
    }

    /** @return array{entries: array{reports: list<array>, cards: list<array>}, errors: list<string>} */
    private static function load(): array
    {
        $declarations = [];
        $errors = [];

        foreach (Modules::all() as $folder => $path) {
            $file = $path.DIRECTORY_SEPARATOR.'reports.php';

            if (! is_file($file)) {
                continue;
            }

            try {
                $declarations[$folder] = (static fn (string $f) => require $f)($file);
            } catch (Throwable $e) {
                $errors[] = "file · {$folder}/reports.php · ".$e->getMessage();
            }
        }

        $built = self::build($declarations);

        return ['entries' => $built['entries'], 'errors' => [...$errors, ...$built['errors']]];
    }

    /**
     * Declarations (folder => what its reports.php returns) to entries.
     *
     * @return array{entries: array{reports: list<array>, cards: list<array>}, errors: list<string>}
     */
    private static function build(array $declarations): array
    {
        $reports = [];
        $cards = [];
        $errors = [];

        foreach ($declarations as $folder => $data) {
            $module = is_array($data) ? ($data['module'] ?? null) : null;

            if (! is_string($module) || ! preg_match('/^[a-z]+\.[a-z_]+$/', $module)) {
                $errors[] = "module_key · {$folder}/reports.php";

                continue;
            }

            foreach ((array) ($data['reports'] ?? []) as $i => $entry) {
                if (! is_array($entry) || ! is_string($entry['key'] ?? null)) {
                    $errors[] = "entry · {$folder}/reports.php · reports[{$i}]";

                    continue;
                }
                // One folder may serve several modules (batch 42, WorkWages): an entry then names its own.
                $own = $entry['module'] ?? $module;
                $reports[] = self::normalizeReport($entry, is_string($own) && preg_match('/^[a-z]+\.[a-z_]+$/', $own) ? $own : $module, (string) $folder);
            }

            foreach ((array) ($data['cards'] ?? []) as $i => $entry) {
                if (! is_array($entry) || ! is_string($entry['key'] ?? null)) {
                    $errors[] = "entry · {$folder}/reports.php · cards[{$i}]";

                    continue;
                }
                // A card too (batch 43, EduReports: a school and a coaching centre).
                $own = $entry['module'] ?? $module;
                $cards[] = self::normalizeCard($entry, is_string($own) && preg_match('/^[a-z]+\.[a-z_]+$/', $own) ? $own : $module, (string) $folder);
            }
        }

        return ['entries' => ['reports' => $reports, 'cards' => $cards], 'errors' => $errors];
    }

    /**
     * BR-M23.06-02 checks of the given declarations together with every
     * module's own (so a duplicate key is caught too). For tests and for a
     * module checking a declaration before it saves the file.
     *
     * @param  array<string, array>  $declarations  folder => ['module' => ..., 'reports' => [...], 'cards' => [...]]
     * @return list<string>
     */
    public static function check(array $declarations): array
    {
        $own = self::load();
        $extra = self::build($declarations);
        $merged = [
            'entries' => [
                'reports' => [...$own['entries']['reports'], ...$extra['entries']['reports']],
                'cards' => [...$own['entries']['cards'], ...$extra['entries']['cards']],
            ],
            'errors' => [...$own['errors'], ...$extra['errors']],
        ];

        return self::validate($merged);
    }

    /**
     * Add declarations for this request (tests: a fixture report next to the
     * real ones). Nothing is written to disk.
     *
     * @param  array<string, array>  $declarations  folder => declaration
     */
    public static function extend(array $declarations): void
    {
        $current = app()->bound('reports.registry') ? app('reports.registry') : self::load();
        $extra = self::build($declarations);

        app()->instance('reports.registry', [
            'entries' => [
                'reports' => [...$current['entries']['reports'], ...$extra['entries']['reports']],
                'cards' => [...$current['entries']['cards'], ...$extra['entries']['cards']],
            ],
            'errors' => [...$current['errors'], ...$extra['errors']],
        ]);
    }

    private static function normalizeReport(array $e, string $module, string $folder): array
    {
        return array_merge([
            'doc_id' => null, 'description_bn' => '', 'description_en' => '',
            'kind' => 'report', 'scope' => 'business', 'group' => null,
            'permission' => null, 'money_permission' => null, 'export_permission' => null,
            'formats' => [], 'requires_modules' => [], 'business_types' => [],
            'route_web' => null, 'route_app' => null, 'api' => null, 'offline' => 'none',
            'min_app_build' => 1, 'sort' => 500,
        ], $e, ['module' => $module, 'type' => 'report', 'source' => $folder.'/reports.php']);
    }

    private static function normalizeCard(array $e, string $module, string $folder): array
    {
        return array_merge([
            'label_bn' => '', 'label_en' => '', 'scope' => 'business',
            'permission' => null, 'money_permission' => null, 'export_permission' => null,
            'widget' => null, 'period_aware' => false, 'max_rows' => 3, 'empty' => 'show',
            'offline' => 'last_copy', 'route_web' => null, 'route_app' => null,
            'requires_modules' => [], 'business_types' => [], 'min_app_build' => 1, 'sort' => 500, 'provider' => null,
        ], $e, ['module' => $module, 'type' => 'card', 'source' => $folder.'/reports.php']);
    }

    /** Label, description, url and group label in the page language; the row count of a list card. */
    private static function decorate(array $e): array
    {
        $en = app()->getLocale() === 'en';
        $e['label'] = (string) ($en ? $e['label_en'] : $e['label_bn']);
        $e['description'] = (string) ($en ? ($e['description_en'] ?? '') : ($e['description_bn'] ?? ''));
        $e['url'] = self::url($e);

        if ($e['type'] === 'report') {
            $e['group_label'] = ReportSettings::groupLabel((string) $e['group']);
        } else {
            $setting = ReportSettings::get('dashboard.max_rows_setting')[$e['key']] ?? null;
            $e['max_rows'] = $setting ? (int) ReportSettings::get('dashboard.'.$setting) : (int) $e['max_rows'];
        }

        return $e;
    }

    private static function url(array $e): ?string
    {
        $r = $e['route_web'] ?? null;

        if (! is_string($r) || $r === '') {
            return null;
        }

        if (str_starts_with($r, '/')) {
            return url($r);
        }

        return Route::has($r) ? route($r) : null;
    }

    /** @param list<array> $rows */
    private static function ordered(array $rows): array
    {
        $order = array_map(fn ($g) => (int) $g['order'], ReportSettings::groups());

        usort($rows, fn ($a, $b) => [$order[$a['group']] ?? 999, $a['sort'], $a['key']] <=> [$order[$b['group']] ?? 999, $b['sort'], $b['key']]);

        return array_values($rows);
    }

    private static function permissionExists(string $key): bool
    {
        if (str_starts_with($key, 'admin.')) {
            return array_key_exists($key, PlatformRoles::keys('en'));
        }

        return Permissions::exists($key);
    }

    private static function routeExists(string $r): bool
    {
        if (str_starts_with($r, '/')) {
            return true;
        }

        try {
            return Route::has($r);
        } catch (Throwable) {
            return true; // no router (plain script): routes are checked by the test instead
        }
    }

    /** @return list<string> */
    private static function businessTypeKeys(): array
    {
        static $keys = null;

        if ($keys === null) {
            try {
                $keys = BusinessTypeCatalog::all()->keys()->all();
            } catch (Throwable) {
                $keys = [];
            }

            if ($keys === []) {
                try {
                    $keys = array_column(BusinessGuide::all(), 'code');
                } catch (Throwable) {
                    $keys = [];
                }
            }
        }

        return $keys;
    }
}
