<?php

namespace App\Modules\AiDrafts\Support;

use App\Models\Business;
use App\Modules\Home\Support\HomeAi;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\Access;

/**
 * The six R1 draft kinds (SRS M36.02 "R1 draft types") and which of them a
 * user may use now (FR-M36.02-03): the platform list ∩ the kinds whose
 * module is on for the business ∩ the kinds for which the user holds both
 * the type's create key and its confirm_ai key (§7).
 */
final class DraftKinds
{
    /**
     * kind => module key, create key, confirm_ai key, manual form route, kind of lines.
     *
     * @var array<string, array{module: string, create: string, confirm: string, form: string, lines: string}>
     */
    public const KINDS = [
        'sale' => ['module' => 'core.sales', 'create' => 'core.sales.sale.create', 'confirm' => 'core.sales.sale.confirm_ai', 'form' => 'panel.sales.create', 'lines' => 'item'],
        'purchase' => ['module' => 'core.purchase', 'create' => 'core.purchase.purchase.create', 'confirm' => 'core.purchase.purchase.confirm_ai', 'form' => 'panel.purchases.create', 'lines' => 'item'],
        'expense' => ['module' => 'core.ledger', 'create' => 'core.ledger.expense.create', 'confirm' => 'core.ledger.expense.confirm_ai', 'form' => 'panel.expenses.create', 'lines' => 'category'],
        'income' => ['module' => 'core.ledger', 'create' => 'core.ledger.income.create', 'confirm' => 'core.ledger.income.confirm_ai', 'form' => 'panel.incomes.create', 'lines' => 'category'],
        'collection' => ['module' => 'core.sales', 'create' => 'core.sales.collection.create', 'confirm' => 'core.sales.collection.confirm_ai', 'form' => 'panel.collections.create', 'lines' => 'none'],
        'supplier_payment' => ['module' => 'core.purchase', 'create' => 'core.purchase.supplier_payment.create', 'confirm' => 'core.purchase.supplier_payment.confirm_ai', 'form' => 'panel.supplier_payments.create', 'lines' => 'none'],
    ];

    /** Kinds the model may recognise but that are not drafted in R1 (FR-M36.02-25). */
    public const UNSUPPORTED = ['harvest', 'activity', 'attendance', 'wage', 'return', 'loan', 'transfer', 'other'];

    /** Module of the AI assistant (switchable, off by default). */
    public const MODULE = 'ai.assistant';

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::KINDS);
    }

    public static function exists(?string $kind): bool
    {
        return $kind !== null && isset(self::KINDS[$kind]);
    }

    /** item, category or none. */
    public static function lineKind(string $kind): string
    {
        return self::KINDS[$kind]['lines'] ?? 'none';
    }

    /**
     * FR-M36.02-03 the kinds this user may draft now, in the platform's order.
     *
     * @return list<string>
     */
    public static function allowed(Business $business): array
    {
        $platform = AiDraftSettings::list('draft_types');

        return array_values(array_filter(self::all(), fn (string $kind) => in_array($kind, $platform, true)
            && ModuleSwitch::on($business, self::KINDS[$kind]['module'])
            && self::userMay($kind)));
    }

    /** FR-M36.02-20 the type's create key and its confirm_ai key. */
    public static function userMay(string $kind): bool
    {
        $info = self::KINDS[$kind] ?? null;

        return $info !== null && Access::allows($info['create']) && Access::allows($info['confirm']);
    }

    /** The AI module is on for the business (M31.03). */
    public static function moduleOn(Business $business): bool
    {
        return ModuleSwitch::on($business, self::MODULE);
    }

    /** FR-M36.02-01 the way in from a kind's own form: shown only where a draft of this kind can be made. Added by hand (batch 50). */
    public static function offered(?Business $business, string $kind): bool
    {
        return $business !== null && Access::allows(AiDraftKeys::ENTRY_CREATE) && self::moduleOn($business) && HomeAi::allowed($business) && in_array($kind, self::allowed($business), true);
    }

    /** The manual form of a kind (also of an unsupported kind the model named), when it exists and the user may open it. */
    public static function manualForm(?string $kind): ?string
    {
        $map = [
            'return' => ['panel.sale_returns.index', 'core.sales.sale_return.create'],
            'loan' => ['panel.loans.index', 'core.ledger.loan.create'],
            'transfer' => ['panel.transfers.create', 'core.ledger.transfer.create'],
            'harvest' => ['panel.harvests.index', 'agri.harvest.harvest.create'],
        ];

        if ($kind !== null && isset(self::KINDS[$kind])) {
            $route = self::KINDS[$kind]['form'];
            $key = self::KINDS[$kind]['create'];
        } elseif ($kind !== null && isset($map[$kind])) {
            [$route, $key] = $map[$kind];
        } else {
            return null;
        }

        return \Illuminate\Support\Facades\Route::has($route) && Access::allows($key) ? $route : null;
    }
}
