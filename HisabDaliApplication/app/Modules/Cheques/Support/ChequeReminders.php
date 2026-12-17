<?php

namespace App\Modules\Cheques\Support;

use App\Models\Business;
use App\Modules\Cheques\Models\Cheque;
use App\Modules\Ledger\Support\Money;
use App\Modules\Notifications\Support\Notify;
use App\Support\Display;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * M13.15 Daily cheque reminders (plan: "জমার তারিখের আগে reminder"). Added
 * by hand (batch 9). Run once a day (routes/console.php, 07:15 Dhaka):
 *
 *  - remind_days_before days before the cheque date: "চেক জমার সময় আসছে"
 *    (received) / "ব্যাংকে টাকা রাখুন" (issued), type cheques.due_soon;
 *  - on the cheque date: type cheques.due_today.
 *
 * Only open cheques (pending, deposited). Each cheque is reminded once per
 * cheque date and kind (reminded_before_on / reminded_due_on), and Notify's
 * dedupe key (cheque id + kind + date) stops a second run from writing
 * again. A missed day is not caught up; overdue cheques show on the PDC
 * list (filter "overdue").
 */
final class ChequeReminders
{
    /** @return array{before: int, due: int} */
    public static function run(?string $today = null): array
    {
        $today ??= ChequeSettings::today();
        $days = max(0, (int) ChequeSettings::get('remind_days_before'));
        $soon = Carbon::parse($today)->addDays($days)->toDateString();
        $counts = ['before' => 0, 'due' => 0];

        $dates = $days > 0 ? ['before' => $soon, 'due' => $today] : ['due' => $today];

        foreach ($dates as $kind => $date) {
            $column = $kind === 'before' ? 'reminded_before_on' : 'reminded_due_on';

            Cheque::withoutGlobalScope('business')
                ->whereIn('status', Cheque::OPEN)
                ->whereDate('cheque_date', $date)
                ->where(fn ($q) => $q->whereNull($column)->orWhereDate($column, '<>', $date))
                ->orderBy('business_id')->orderBy('id')
                ->chunkById(200, function ($cheques) use ($kind, $column, $date, &$counts) {
                    foreach ($cheques as $cheque) {
                        try {
                            self::notify($cheque, $kind, $date);
                            $cheque->forceFill([$column => $date])->save();
                            $counts[$kind]++;
                        } catch (\Throwable $e) {
                            Log::warning('cheques.reminder failed', ['cheque_id' => $cheque->getKey(), 'error' => $e->getMessage()]);
                        }
                    }
                });
        }

        return $counts;
    }

    private static function notify(Cheque $cheque, string $kind, string $date): void
    {
        $business = Business::query()->find($cheque->business_id);

        if (! $business || ! class_exists(Notify::class)) {
            return;
        }

        $party = $cheque->party()->value('name');
        $values = [
            'no' => $cheque->cheque_no,
            'bank' => $cheque->bank_name,
            'party' => (string) $party,
            'amount' => Money::show((int) $cheque->amount_paisa),
            'date' => Display::date(Carbon::parse($date)),
        ];
        $key = 'cheques.reminder.'.$kind.'_'.$cheque->direction;

        Notify::send($business, null, $kind === 'before' ? 'cheques.due_soon' : 'cheques.due_today', $values + [
            'title' => __('cheques.reminder.title_'.$kind, $values, 'bn'),
            'body' => __($key, $values, 'bn'),
            '_dedupe' => substr($cheque->getKey().':'.$kind.':'.$date, 0, 80),
            '_push_dedupe' => substr($cheque->business_id.':cheques:'.$date, 0, 80),
            '_subject_type' => 'cheque',
            '_subject_id' => (string) $cheque->getKey(),
        ], route('panel.cheques.show', $cheque->getKey(), absolute: false));
    }
}
