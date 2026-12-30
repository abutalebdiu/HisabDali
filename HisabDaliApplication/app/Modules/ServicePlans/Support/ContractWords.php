<?php

namespace App\Modules\ServicePlans\Support;

use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBookings\Support\BookingWords;
use App\Modules\ServicePlans\Models\ServiceContract;
use App\Support\Display;

/** M81.16 How the terms of a yearly contract are written on pages and on paper. Added by hand (batch 48). */
final class ContractWords
{
    /** The terms people read, in their order: key => words (work and not_included: lines). @param array<string, mixed> $terms @return array<string, string|list<string>> */
    public static function terms(array $terms): array
    {
        return array_map(fn (string $key) => self::value($key, $terms[$key] ?? null), ['work' => 'work', 'not_included' => 'not_included', 'visits' => 'visits', 'months' => 'months', 'callouts' => 'callouts', 'labour_bp' => 'labour_bp', 'parts_bp' => 'parts_bp', 'pay_parts' => 'pay_parts']);
    }

    /** One term in words. @return string|list<string> */
    public static function value(string $key, mixed $value): string|array
    {
        $t = fn (string $word, array $fill = []) => (string) __('service_contracts.terms.'.$word, $fill);
        $n = Display::number((int) (is_array($value) ? 0 : $value));

        return match ($key) {
            'price' => Money::show((int) $value),
            'work' => array_values((array) $value),
            'months' => $t('months_n', ['n' => $n]),
            'visits' => $t('visits_n', ['n' => $n]),
            'callouts' => (int) $value > 0 ? $t('callouts_n', ['n' => $n]) : $t('callouts_none'),
            'pay_parts' => (int) $value > 1 ? $t('parts_n', ['n' => $n]) : $t('at_once'),
            'labour_bp', 'parts_bp' => (int) $value > 0 ? Display::number(round((int) $value / 100, 2)).'%' : $t('none'),
            default => blank($value) ? $t('none') : (string) $value,
        };
    }

    /** The state, where a request that never began has words of its own. */
    public static function state(ServiceContract $c): string
    {
        return (string) __('service_contracts.states.'.($c->state === ServiceContract::CANCELLED && ! $c->ran() ? 'refused' : $c->state));
    }

    /** What happened, in one line; null while it simply runs. */
    public static function now(ServiceContract $c, bool $buyer): ?string
    {
        $time = BookingWords::time($c->answer_by);

        return match (true) {
            $c->state === ServiceContract::ASKED => __('service_contracts.show.'.($buyer ? 'waiting_buyer' : 'waiting_provider'), ['time' => $time]),
            $c->state === ServiceContract::ENDED => __('service_contracts.show.ended', ['date' => Display::date($c->ends_on)]),
            $c->state !== ServiceContract::CANCELLED => null,
            $c->ran() => __('service_contracts.show.ended_early.'.($c->closed_by === 'provider' ? 'provider' : 'buyer'), ['why' => (string) $c->close_reason]),
            default => __('service_contracts.show.'.(['provider' => 'refused', 'buyer' => 'taken_back'][(string) $c->closed_by] ?? 'late'), ['why' => (string) $c->close_reason]),
        };
    }

    /** What other work is less by, for the page of a visit; null when nothing was agreed. */
    public static function less(ServiceContract $c): ?string
    {
        $parts = [];

        foreach (['labour' => 'labour_bp', 'parts' => 'parts_bp'] as $word => $key) {
            (int) $c->term($key, 0) > 0 && $parts[] = __('service_contracts.job.less_'.$word, ['n' => Display::number(round((int) $c->term($key) / 100, 2))]);
        }

        return $parts === [] ? null : (string) __('service_contracts.job.less', ['what' => implode(', ', $parts)]);
    }
}
