<?php

namespace App\Modules\AiQuestions\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\AiDrafts\Support\AiDraftSettings;
use App\Modules\AiDrafts\Support\NameMatch;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Support\Audit\Mask;

/**
 * M36.04 Whom, which product or which heading of this business a question
 * means. Only this business's own rows are looked at. When the words fit
 * several, all of them are given to pick from; nothing is guessed. Added by
 * hand (batch 16).
 */
final class QuestionNames
{
    /**
     * @param  string  $kind  party, item or heading
     * @return array{id: ?string, choices: list<string>} one id, some to pick from, or neither
     */
    public static function find(Business $b, string $kind, string $words): array
    {
        $words = (string) preg_replace('/[\'’]s\b/u', '', $words);
        $ranked = NameMatch::rank($words, self::names($b, $kind), (float) AiDraftSettings::get('match_candidate'));
        $found = NameMatch::decide($ranked, 'none');

        return [
            'id' => $found['id'],
            'choices' => $found['state'] === 'choose' ? array_column(array_slice($ranked, 0, (int) AiQuestionSettings::get('choices')), 'id') : [],
        ];
    }

    /** The one name that stands in the question in full, or null; for a name the AI left out. */
    public static function named(Business $b, string $kind, string $question): ?string
    {
        $ranked = NameMatch::findIn($question, self::names($b, $kind))['ranked'];

        return count($ranked) === 1 && $ranked[0]['score'] >= 1.0 ? $ranked[0]['id'] : null;
    }

    /** Is it a row of this business? */
    public static function belongs(Business $b, string $kind, string $id): bool
    {
        return isset(self::names($b, $kind)[$id]);
    }

    /** What to show of the ones to pick from. @param list<string> $ids @return array<string, string> */
    public static function labels(Business $b, string $kind, array $ids): array
    {
        if ($kind !== 'party') {
            return array_map(fn (string $n) => self::shown($n), array_replace(array_flip($ids), array_intersect_key(self::names($b, $kind), array_flip($ids))));
        }

        $rows = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->whereIn('id', $ids)->get(['id', 'name', 'mobile'])->keyBy(fn (Party $p) => (string) $p->id);
        $out = [];

        foreach ($ids as $id) {
            if (($p = $rows->get($id)) !== null) {
                // Two of one name: the end of the mobile tells them apart.
                $out[$id] = $p->name.($p->mobile ? ' · '.Mask::mobile($p->mobile) : '');
            }
        }

        return $out;
    }

    public static function label(Business $b, string $kind, string $id): string
    {
        return self::shown(self::names($b, $kind)[$id] ?? '—');
    }

    /** Names of both languages of a heading stand as "বিদ্যুৎ|Electricity". @return array<string, string> */
    private static function names(Business $b, string $kind): array
    {
        return match ($kind) {
            // Batch 30: no name of a donor or member to who may not see that list.
            'party' => Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->shown()->orderBy('name')->pluck('name', 'id')->all(),
            'item' => Item::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->orderBy('name')->pluck('name', 'id')->all(),
            'heading' => Account::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('account_type', 'expense')->orderBy('code')->get(['id', 'name_bn', 'name_en'])
                ->mapWithKeys(fn (Account $a) => [(string) $a->id => implode('|', array_filter([$a->name_bn, $a->name_en]))])->all(),
        };
    }

    private static function shown(string $names): string
    {
        $both = explode('|', $names);

        return app()->getLocale() === 'en' ? (string) end($both) : $both[0];
    }
}
