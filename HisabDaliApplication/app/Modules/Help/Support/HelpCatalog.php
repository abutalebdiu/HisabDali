<?php

namespace App\Modules\Help\Support;

use App\Models\Business;
use App\Modules\Help\Models\AppHelpArticle;
use App\Modules\Help\Models\Feedback;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Throwable;

/**
 * M01.07 Read side of the in-app help: what a person sees (BR-M01.07-01),
 * the bundle the phone downloads (GET /help/bundle, FR-M01.07-01..03), the
 * tour steps and the vote counts. Added by hand.
 *
 * Visibility: published; kind article for "?" and the help page, tour_step
 * only in a tour; the page (with the pages a web page stands for); module
 * off for the business → hidden; min_app_build above the app build →
 * hidden (the web panel has no build and sees every article).
 */
final class HelpCatalog
{
    /** Published rows of one kind, in page and sort order. */
    public static function published(string $kind = AppHelpArticle::ARTICLE, ?int $build = null): Builder
    {
        return AppHelpArticle::query()
            ->published()
            ->where('kind', $kind)
            ->when($build !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('min_app_build')->orWhere('min_app_build', '<=', $build)))
            ->orderBy('screen_key')
            ->orderBy('sort')
            ->orderBy('key');
    }

    /** Is the article's module on for this business? NULL module: shown everywhere. */
    public static function moduleOn(?Business $business, ?string $moduleKey): bool
    {
        if ($moduleKey === null || $moduleKey === '' || $business === null) {
            return true;
        }

        if (class_exists(ModuleSwitch::class)) {
            try {
                return ModuleSwitch::on($business, $moduleKey);
            } catch (Throwable) {
                // Fall through: a module that cannot be checked is shown.
            }
        }

        return true;
    }

    /** @param Collection<int, AppHelpArticle> $articles @return Collection<int, AppHelpArticle> */
    public static function forBusiness(Collection $articles, ?Business $business): Collection
    {
        return $articles->filter(fn (AppHelpArticle $a) => self::moduleOn($business, $a->module_key))->values();
    }

    /** Articles for one page (and the pages it stands for), visible to this business. */
    public static function forScreen(?Business $business, string $screen, ?int $build = null): Collection
    {
        $articles = self::published(AppHelpArticle::ARTICLE, $build)
            ->whereIn('screen_key', Screens::screensFor($screen))
            ->get();

        return self::forBusiness($articles, $business);
    }

    /** Does this page show "?" (at least one visible article, BR-M01.07-01)? Cached per request. */
    public static function hasHelp(?Business $business, string $screen): bool
    {
        $key = ($business?->getKey() ?? '-').'|'.$screen;
        $attributes = request()->attributes;
        $cache = (array) $attributes->get('help.has_help', []);

        if (! array_key_exists($key, $cache)) {
            $cache[$key] = self::forScreen($business, $screen)->isNotEmpty();
            $attributes->set('help.has_help', $cache);
        }

        return $cache[$key];
    }

    /** Every visible article, with an optional search, for the help page. */
    public static function articles(?Business $business, ?string $search = null): Collection
    {
        return self::forBusiness(self::published()->search($search)->get(), $business);
    }

    /** Steps of a tour in sort order (FR-M01.07-07). */
    public static function tour(?Business $business, string $tourKey, ?int $build = null): Collection
    {
        $steps = self::published(AppHelpArticle::TOUR_STEP, $build)
            ->reorder()
            ->where('tour_key', $tourKey)
            ->orderBy('sort')
            ->get();

        return self::forBusiness($steps, $business);
    }

    /** module key => label in the page language, from the permission catalogue. @return array<string, string> */
    public static function moduleOptions(?string $locale = null): array
    {
        try {
            $options = array_map(fn (array $g) => $g['label'], Permissions::catalogue($locale));
        } catch (Throwable) {
            $options = [];
        }

        $options['core.account'] ??= __('app_help.account_module', [], $locale);
        ksort($options);

        return $options;
    }

    public static function moduleLabel(?string $key, ?string $locale = null): string
    {
        if ($key === null || $key === '') {
            return __('app_help.all_modules', [], $locale);
        }

        return self::moduleOptions($locale)[$key] ?? $key;
    }

    /**
     * Yes and no votes per article (BR-M01.07-06).
     *
     * @param  list<string>  $ids
     * @return array<string, array{yes: int, no: int, share: float|null}>
     */
    public static function votes(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = Feedback::query()->votes()->whereIn('help_article_id', $ids)
            ->selectRaw('help_article_id, sum(case when helpful then 1 else 0 end) as yes, sum(case when helpful then 0 else 1 end) as no')
            ->groupBy('help_article_id')
            ->get();

        $min = (int) HelpSettings::get('help.min_votes_for_share');
        $votes = [];

        foreach ($rows as $row) {
            $yes = (int) $row->yes;
            $no = (int) $row->no;
            $votes[(string) $row->help_article_id] = ['yes' => $yes, 'no' => $no, 'share' => AppHelpArticle::helpfulShare($yes, $no, $min)];
        }

        return $votes;
    }

    /**
     * GET /help/bundle (SRS §10): every published article and tour step of
     * both languages, in pages of help.bundle_page_size, read in one go with
     * its help_version. A phone already at the current version gets empty
     * lists. Stand-in: removed_ids lists every article taken down since it
     * was published (no per-version history is kept); the phone replaces its
     * whole copy after the last page anyway (FR-M01.07-03).
     *
     * @return array{help_version: int, articles: list<array<string, mixed>>, removed_ids: list<string>, next_cursor: string|null}
     */
    public static function bundle(int $sinceVersion = 0, ?string $cursor = null, bool $publicOnly = false): array
    {
        $version = HelpVersion::current();

        if ($sinceVersion >= $version && $version > 0) {
            return ['help_version' => $version, 'articles' => [], 'removed_ids' => [], 'next_cursor' => null];
        }

        $size = max(1, (int) HelpSettings::get('help.bundle_page_size'));
        $offset = ctype_digit((string) $cursor) ? (int) $cursor : 0;

        $query = AppHelpArticle::query()->published()
            ->when($publicOnly, fn (Builder $q) => $q->where('kind', AppHelpArticle::ARTICLE)->whereIn('screen_key', Screens::PUBLIC))
            ->orderBy('screen_key')->orderBy('sort')->orderBy('id');

        $rows = (clone $query)->skip($offset)->take($size + 1)->get();
        $more = $rows->count() > $size;

        $removed = [];

        if ($offset === 0) {
            $removed = AppHelpArticle::query()->where('status', AppHelpArticle::DRAFT)->whereNotNull('first_published_at')
                ->when($publicOnly, fn (Builder $q) => $q->whereIn('screen_key', Screens::PUBLIC))
                ->pluck('id')->map(fn ($id) => (string) $id)->all();
        }

        return [
            'help_version' => $version,
            'articles' => $rows->take($size)->map(fn (AppHelpArticle $a) => self::forPhone($a))->values()->all(),
            'removed_ids' => $removed,
            'next_cursor' => $more ? (string) ($offset + $size) : null,
        ];
    }

    /** One article as the phone keeps it. @return array<string, mixed> */
    public static function forPhone(AppHelpArticle $a): array
    {
        return [
            'id' => (string) $a->id,
            'key' => $a->key,
            'kind' => $a->kind,
            'screen_key' => $a->screen_key,
            'module_key' => $a->module_key,
            'tour_key' => $a->tour_key,
            'anchor_key' => $a->anchor_key,
            'min_app_build' => $a->min_app_build,
            'sort' => $a->sort,
            'title_bn' => $a->title_bn,
            'title_en' => $a->title_en,
            'body_bn' => $a->body_bn,
            'body_en' => $a->body_en,
            'video_url' => $a->video_url,
            'video_seconds' => $a->video_seconds,
        ];
    }

    public static function flush(): void
    {
        request()->attributes->remove('help.has_help');
    }
}
