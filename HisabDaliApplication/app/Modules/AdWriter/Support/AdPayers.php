<?php

namespace App\Modules\AdWriter\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Models\User;
use App\Modules\Ai\Support\AiPersonUsage;
use App\Modules\Ai\Support\AiResult;
use App\Modules\Ai\Support\AiGateway;
use App\Modules\Ai\Support\AiUsage;
use App\Modules\AiCredits\Support\AiCreditSettings;
use App\Modules\AiCredits\Support\AiCreditWallet;
use App\Modules\Home\Support\HomeAi;
use App\Support\Display;
use Illuminate\Support\Collection;

/**
 * M80.17 Who pays when the AI helps with an ad: a business or book of the
 * person where AI is on and where they may use it (its free drafts, then its
 * credit), or, for a person without one, HisabDali within the numbers of the
 * admin. The person sees it before the press. Added by hand (batch 48).
 */
final class AdPayers
{
    public const PLATFORM = 'hisabdali';

    /** @return array<string, string> key of the form => "দোকান: এই মাসের ফ্রি খসড়া থেকে (বাকি ২৮)" */
    public static function choices(User $user, string $feature): array
    {
        $cost = AiCreditSettings::cost($feature);
        $books = self::businesses($user);

        if ($books->isNotEmpty()) {
            return $books->mapWithKeys(function (Business $b) use ($cost) {
                $free = AiUsage::remaining($b);
                $have = $free > 0 ? 0 : AiCreditWallet::balance($b);

                return [(string) $b->getKey() => (string) __('ad_writer.payer.'.match (true) {
                    $free > 0 => 'free', $have >= $cost => 'credit', default => 'short'
                }, ['name' => $b->name, 'left' => Display::number($free), 'cost' => Display::number($cost), 'have' => Display::number($have)])];
            })->all();
        }

        [$month] = $limits = AdWriterSettings::platformLimits();

        return min($limits) < 1 ? [] : [self::PLATFORM => (string) __('ad_writer.payer.platform', ['left' => Display::number(max(0, $month - AiPersonUsage::used($user)))])];
    }

    /**
     * The gateway, paid by the one the person picked.
     *
     * @param  Business|null  $payer  null = HisabDali
     * @param  array<string, mixed>  $vars
     * @param  array<string, mixed>  $opts
     */
    public static function ask(?Business $payer, User $user, string $feature, array $vars, array $opts): AiResult
    {
        return $payer === null
            ? AiGateway::completeForPerson($user, AdWriterSettings::platformLimits(), $feature, $feature, $vars, $opts)
            : AiGateway::complete($payer, $user, $feature, $feature, $vars, $opts + ['permission' => AdWriterSettings::PERMISSION]);
    }

    /** What was picked on the form; with a single choice nothing has to be picked. Null = HisabDali. @throws AdWriterException payer, nobody_pays */
    public static function pick(User $user, ?string $key): ?Business
    {
        $books = self::businesses($user);

        if ($books->isEmpty()) {
            return min(AdWriterSettings::platformLimits()) < 1 ? throw new AdWriterException('nobody_pays') : null;
        }

        return $key === null && $books->count() === 1 ? $books->first() : ($books->get((string) $key) ?? throw new AdWriterException('payer'));
    }

    /** @return Collection<string, Business> */
    private static function businesses(User $user): Collection
    {
        return Membership::query()->withoutGlobalScope('business')->where('user_id', $user->getKey())->where('status', Membership::ACTIVE)->with(['role', 'business'])->get()
            ->filter(fn (Membership $m) => $m->business !== null && $m->business->status !== 'closed' && $m->role !== null
                && ($m->role->isOwner() || in_array(AdWriterSettings::PERMISSION, $m->role->permissionKeys(), true))
                && AiUsage::moduleOn($m->business) && HomeAi::allowed($m->business))
            ->map(fn (Membership $m) => $m->business)->sortBy('name')->keyBy(fn (Business $b) => (string) $b->getKey());
    }
}
