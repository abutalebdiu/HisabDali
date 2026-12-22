<?php

namespace App\Modules\Sellers\Support;

/**
 * M24.05 The answer of ListingPolicy::check for one product. The strictest
 * rule wins: blocked, then licence, then review, else ok. Added by hand
 * (batch 10).
 */
final class ListingVerdict
{
    public const OK = 'ok';

    /** Needs a licence; only when no business was given (the admin's try box). */
    public const LICENCE = 'licence';

    public const REVIEW = 'review';

    public const BLOCKED = 'blocked';

    private const RANK = [self::OK => 0, self::REVIEW => 1, self::LICENCE => 2, self::BLOCKED => 3];

    public string $status = self::OK;

    /** @var list<array{code: string, text_bn: string, text_en: string, rule_id: ?string, licence_type: ?string, term: ?string}> */
    public array $reasons = [];

    public function add(string $status, string $code, string $bn, string $en, ?string $ruleId = null, ?string $licenceType = null, ?string $term = null): void
    {
        if (self::RANK[$status] > self::RANK[$this->status]) {
            $this->status = $status;
        }

        $this->reasons[] = ['code' => $code, 'text_bn' => $bn, 'text_en' => $en, 'rule_id' => $ruleId, 'licence_type' => $licenceType, 'term' => $term];
    }

    /** May the listing go live now? */
    public function allowed(): bool
    {
        return $this->status === self::OK;
    }

    /** The seller may keep it, but the admin looks first (M15.12 "in review"). */
    public function needsReview(): bool
    {
        return $this->status === self::REVIEW;
    }

    public function isBlocked(): bool
    {
        return in_array($this->status, [self::BLOCKED, self::LICENCE], true);
    }

    /** What to show the seller, in the page language. @return list<string> */
    public function messages(?string $locale = null): array
    {
        $key = ($locale ?? app()->getLocale()) === 'en' ? 'text_en' : 'text_bn';

        return array_values(array_unique(array_column($this->reasons, $key)));
    }
}
