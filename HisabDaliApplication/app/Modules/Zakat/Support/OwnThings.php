<?php

namespace App\Modules\Zakat\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Zakat\Models\ZakatSheet;

/**
 * M13.19 The lines of a person's own sheet: all typed by the person; gold
 * and silver are worked out from the weights and the price the person
 * wrote. The own businesses stand there with what is left in their finished
 * sheets, unticked: ticking one brings it in, and then it must not be given
 * a second time on the sheet of the business. Added by hand (batch 26).
 */
final class OwnThings
{
    private const THINGS = ['cash' => 'money', 'bank' => 'money', 'savings' => 'saving', 'shares' => 'saving', 'fund' => 'saving', 'lent' => 'dues', 'lent_old' => 'dues', 'goods' => 'sale', 'property' => 'sale'];

    private const DEBTS = ['debt_now' => 'now', 'debt_instalment' => 'now', 'debt_later' => 'later'];

    /** @param array<string, mixed> $content choices, prices, metals @return list<array<string, mixed>> */
    public static function lines(User $user, array $content): array
    {
        $choices = $content['choices'];
        $lines = [];

        foreach (['gold', 'silver'] as $metal) {
            $price = (int) ($content['prices'][$metal]['paisa'] ?? 0);
            $carat = (int) ($content['prices'][$metal]['carat'] ?? 0) ?: null;
            $rows = array_values(array_filter((array) ($content['metals'][$metal] ?? []), fn (array $r) => ! Weights::isEmpty($r)));

            if ($rows !== []) {
                $lines[] = Lines::make('metal:'.$metal, 'asset', 'metal', array_sum(array_map(fn (array $r) => Weights::worth($r, $price, $carat), $rows)), true,
                    ['key' => $metal, 'note' => $price > 0 ? 'metal' : 'no_price']);
            }
        }

        foreach (self::THINGS as $key => $group) {
            $use = match ($key) {
                'lent' => $choices['dues'] !== 'none', 'lent_old' => $choices['dues'] === 'all', default => true
            };
            $lines[] = Lines::make($key, 'asset', $group, null, $use, ['key' => $key, 'note' => $key]);
        }

        foreach (self::businesses($user) as $sheet) {
            $lines[] = Lines::make('biz:'.$sheet->business_id, 'asset', 'business', ZakatMath::of($sheet->content())['net'], false,
                ['name' => (string) $sheet->business?->name, 'note' => 'business', 'note_values' => ['day' => $sheet->on_day->toDateString()]]);
        }

        foreach (self::DEBTS as $key => $group) {
            $lines[] = Lines::make($key, 'debt', $group, null, $choices['debts'] === 'all' || ($choices['debts'] === 'now' && $group === 'now'), ['key' => $key, 'note' => $key]);
        }

        return $lines;
    }

    /** The newest finished sheet of each business this person owns. @return list<ZakatSheet> */
    public static function businesses(User $user): array
    {
        return ZakatSheet::query()->with('business')->where('kind', ZakatSheet::BUSINESS)->where('state', ZakatSheet::FINAL)
            ->whereIn('business_id', Business::query()->where('owner_id', $user->getKey())->where('status', '!=', 'closed')->select('id'))
            ->orderByDesc('on_day')->orderByDesc('finished_at')->get()->unique('business_id')->values()->all();
    }
}
