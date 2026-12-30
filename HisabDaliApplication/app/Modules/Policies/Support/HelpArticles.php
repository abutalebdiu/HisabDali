<?php

namespace App\Modules\Policies\Support;

use App\Modules\Policies\Models\HelpArticle;

/**
 * Read side of the help articles for the public help centre (PG-P04,
 * resources/views/site/help.blade.php). Only published articles.
 *
 * The help page shows topics as ['title' => ..., 'articles' => [titles]],
 * taken from the language file today. topics() gives the same shape from
 * the database, or [] while nothing is published, so the site can switch
 * with a fallback:
 *
 *     $topics = HelpArticles::topics() ?: __('site.help.topics');
 */
class HelpArticles
{
    /** @return list<array{key: string, title: string, articles: list<string>, items: list<HelpArticle>}> */
    public static function topics(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        // Rows with a page of the app are the help inside HisabDali (M01.07, same table), not the website's.
        $articles = HelpArticle::query()->published()->whereNull('screen_key')->orderBy('sort')->get()->groupBy('category');
        $topics = [];

        foreach (HelpArticle::CATEGORIES as $category) {
            $items = $articles->get($category);

            if ($items === null || $items->isEmpty()) {
                continue;
            }

            $topics[] = [
                'key' => $category,
                'title' => __('help_articles.options.category.'.$category, [], $locale),
                'articles' => $items->map(fn (HelpArticle $a) => $a->title($locale))->values()->all(),
                'items' => $items->values()->all(),
            ];
        }

        return $topics;
    }

    /** One published article, or null. */
    public static function find(string $id): ?HelpArticle
    {
        return HelpArticle::query()->published()->find($id);
    }
}
