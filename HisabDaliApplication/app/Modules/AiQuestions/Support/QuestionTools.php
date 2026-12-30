<?php

namespace App\Modules\AiQuestions\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;

/**
 * M36.04 The fixed list of what a question can become. The AI names one of
 * them; who may have it answered is decided here, with the same permission
 * and module as the page or report it comes from:
 *
 *  - any:     one of these permissions is enough;
 *  - report:  a report of the registry (its permission, its modules);
 *  - modules: must be on for the business;
 *  - names:   what must (true) or may (false) be named: party, item, heading;
 *  - days:    it is about a time.
 *
 * None of them writes anything. A new one also needs its line in the prompt
 * (AiPrompts::QUESTION_V1), a method in QuestionAnswers and its words. Added
 * by hand (batch 16).
 */
final class QuestionTools
{
    public const LIST = [
        'party_balance' => ['any' => ['core.ledger.dues.view', 'core.party.ledger.view'], 'names' => ['party' => true]],
        'receivables' => ['any' => ['core.ledger.dues.view']],
        'payables' => ['any' => ['core.ledger.dues.view']],
        'sales' => ['report' => 'core.report.sales', 'names' => ['party' => false, 'item' => false], 'days' => true],
        'purchases' => ['any' => ['core.purchase.purchase.view'], 'modules' => ['core.purchase'], 'names' => ['party' => false], 'days' => true],
        'expenses' => ['report' => 'core.report.expense', 'names' => ['heading' => false], 'days' => true],
        'profit' => ['any' => ['core.ledger.profit.view'], 'days' => true],
        'cash_bank' => ['any' => ['core.ledger.ledger.view']],
        'item_stock' => ['any' => ['core.inventory.stock.view'], 'modules' => ['core.inventory'], 'names' => ['item' => true]],
        'low_stock' => ['any' => ['core.inventory.stock.view'], 'modules' => ['core.inventory']],
        'best_sellers' => ['report' => 'core.report.sales', 'days' => true],
        'due_soon' => ['any' => ['core.ledger.bill.view', 'core.ledger.cheque.view']],
        'online_orders' => ['any' => ['commerce.seller.order.view'], 'modules' => ['commerce.seller']],
        'online_money' => ['any' => ['commerce.seller.dues.view'], 'modules' => ['commerce.seller']],
    ];

    /** The example questions a kind of business sees first; the rest follow in the order of the list. */
    private const FIRST = [
        'farm' => ['expenses', 'profit', 'party_balance', 'item_stock', 'receivables', 'cash_bank'],
        'service' => ['cash_bank', 'expenses', 'due_soon', 'profit', 'receivables', 'party_balance'],
        'shop' => ['sales', 'party_balance', 'item_stock', 'receivables', 'low_stock', 'best_sellers'],
    ];

    public static function exists(?string $tool): bool
    {
        return $tool !== null && isset(self::LIST[$tool]);
    }

    /** Why this person cannot have it answered here: module, forbidden or null. */
    public static function denial(Business $b, User $u, string $tool): ?string
    {
        $row = self::LIST[$tool];

        if (isset($row['report'])) {
            $entry = ReportRegistry::find($row['report']);

            return match ($entry === null ? 'module_disabled' : ReportAccess::denial($b, $u, $entry)) {
                'module_disabled' => 'module', null => null, default => 'forbidden',
            };
        }

        if (! ModuleSwitch::allOn($b, $row['modules'] ?? [])) {
            return 'module';
        }

        foreach ($row['any'] as $permission) {
            if (ReportAccess::holds($b, $u, $permission)) {
                return null;
            }
        }

        return 'forbidden';
    }

    /** @return array<string, bool> party, item, heading => must it be named */
    public static function names(string $tool): array
    {
        return self::LIST[$tool]['names'] ?? [];
    }

    public static function hasDays(string $tool): bool
    {
        return self::LIST[$tool]['days'] ?? false;
    }

    /**
     * Questions to try: only of what this person may see here, those of their
     * kind of business first.
     *
     * @return array<string, string> tool => question
     */
    public static function examples(Business $b, User $u): array
    {
        $kind = match (BusinessTypeCatalog::guide($b->type)['group'] ?? null) {
            'farm' => 'farm', 'shop', 'make' => 'shop', default => 'service'
        };
        $goods = (array) __('ai_questions.goods');
        $item = $goods[(string) $b->type] ?? $goods[$kind] ?? $goods['shop'];
        $out = [];

        foreach (array_unique([...self::FIRST[$kind], ...array_keys(self::LIST)]) as $tool) {
            if (count($out) < (int) AiQuestionSettings::get('examples') && self::denial($b, $u, $tool) === null) {
                $out[$tool] = (string) __('ai_questions.examples.'.$tool, ['item' => $item]);
            }
        }

        return $out;
    }
}
