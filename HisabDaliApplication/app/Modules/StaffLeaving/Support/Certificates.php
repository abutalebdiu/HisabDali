<?php

namespace App\Modules\StaffLeaving\Support;

use App\Models\Business;
use App\Modules\AssetCare\Support\Holders;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\Ledger\Support\Money;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\StaffLeaving\Models\StaffCertificate;
use App\Modules\StaffMoney\Support\StaffBook;
use App\Modules\StaffMoney\Support\StaffHold;
use App\Support\Audit\Audit;
use App\Support\Display;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * M79.11 The only writer of staff_certificates. A draft is changed as often
 * as wanted; given out it keeps its words and the name and address of the
 * business as they were, and can only be cancelled with a reason. The words
 * use the name, never "he" or "she". There is no public page to look a
 * paper up: it would tell strangers who worked where. Added by hand (batch 26).
 */
final class Certificates
{
    /**
     * @param  array<string, mixed>  $data  as CertificateRequest::details()
     *
     * @throws LeavingException own, not_left_yet, left_already
     */
    public static function create(Employee $employee, string $kind, array $data, string $userId): StaffCertificate
    {
        return DB::transaction(function () use ($employee, $kind, $data, $userId) {
            $person = StaffHold::people((string) $employee->business_id, [(string) $employee->getKey()])->sole();
            Settlements::notOwn($person, $userId);
            self::mustFit($person, $kind);
            $row = new StaffCertificate;
            $row->forceFill(['business_id' => $person->business_id, 'employee_id' => $person->getKey(), 'number' => StaffHold::nextNumber((string) $person->business_id, 'staff_certificates', (string) LeavingSettings::get('certificate_prefix')), 'kind' => $kind, 'created_by' => $userId] + self::cleaned($kind, $data))->save();
            $row->setRelation('employee', $person);
            self::audit($row, 'made');

            return $row;
        });
    }

    /** @param array<string, mixed> $data @throws LeavingException certificate_state, own */
    public static function change(StaffCertificate $certificate, array $data, string $userId): StaffCertificate
    {
        return self::under($certificate, $userId, function (StaffCertificate $row) use ($data) {
            $row->isDraft() || throw new LeavingException('certificate_state');
            $row->forceFill(self::cleaned((string) $row->kind, $data))->save();
            self::audit($row, 'changed', ['parts' => array_keys(array_diff_key($row->getChanges(), ['updated_at' => 1]))]);
        });
    }

    /** It is printed and handed over: from now on the words stay. @throws LeavingException certificate_state, own, not_left_yet, left_already, still_owes, still_has */
    public static function give(StaffCertificate $certificate, string $day, string $userId): StaffCertificate
    {
        return self::under($certificate, $userId, function (StaffCertificate $row) use ($day, $userId) {
            $row->isDraft() || throw new LeavingException('certificate_state');
            self::mustFit($row->employee, (string) $row->kind);
            $row->kind === StaffCertificate::NO_DUES && self::mustOweNothing($row->employee);
            $row->forceFill(['given_on' => $day]);
            $row->forceFill(['state' => StaffCertificate::GIVEN, 'given_by' => $userId, 'texts' => self::texts($row)])->save();
            self::audit($row, 'given');
        });
    }

    /** @throws LeavingException certificate_state, own */
    public static function cancel(StaffCertificate $certificate, string $reason, string $userId): StaffCertificate
    {
        return self::under($certificate, $userId, function (StaffCertificate $row) use ($reason, $userId) {
            $row->state !== StaffCertificate::CANCELLED || throw new LeavingException('certificate_state');
            $row->forceFill(['state' => StaffCertificate::CANCELLED, 'cancelled_by' => $userId, 'cancelled_at' => now(), 'cancel_reason' => $reason])->save();
            self::audit($row, 'cancelled', ['reason' => $reason]);
        });
    }

    /** What a new one starts with. @return array<string, mixed> */
    public static function start(Employee $employee, string $kind): array
    {
        return [
            'language' => 'bn', 'name' => $employee->displayName(), 'post' => $employee->post?->name, 'from_day' => $employee->joined_on->toDateString(), 'to_day' => $kind === StaffCertificate::WORKING ? null : $employee->left_on?->toDateString(),
            'work' => null, 'conduct' => null, 'signer_name' => null, 'signer_post' => null,
        ];
    }

    /**
     * The words of the paper in its own language: kept when it is given
     * out, worked out while it is a draft.
     *
     * @return array{title: string, paragraphs: list<string>, business_name: string, address: string, phone: string}
     */
    public static function texts(StaffCertificate $row): array
    {
        if (! $row->isDraft() && $row->texts !== [] && $row->texts !== null) {
            return $row->texts;
        }

        $lang = (string) $row->language;
        $layout = self::layout($row);
        $say = fn (string $key, array $fill = []) => (string) __('staff_certificates.paper.'.$key, $fill, $lang);
        $fill = [
            'name' => $row->name, 'post' => $row->post, 'number' => PrintLayout::num($layout, (string) $row->employee->number), 'business' => $layout['business_name'],
            'from' => PrintLayout::date($layout, $row->from_day), 'to' => PrintLayout::date($layout, $row->to_day), 'day' => PrintLayout::date($layout, $row->given_on ?? Employees::today()),
        ];
        $as = blank($row->post) ? '' : '_as';
        $paragraphs = array_values(array_filter([
            $say($row->kind.$as, $fill),
            filled($row->work) ? $say('work', ['work' => rtrim((string) $row->work, " .\u{0964}")]) : null,
            filled($row->conduct) ? (string) __('staff_certificates.conduct_texts.'.$row->conduct, $fill, $lang) : null,
            $say('end_'.$row->kind, $fill),
        ]));

        return ['title' => $say('title_'.$row->kind), 'paragraphs' => $paragraphs] + array_intersect_key($layout, array_flip(['business_name', 'address', 'phone']));
    }

    /** The head of the business in the language of the paper; the lines for signing are the paper's own. @return array<string, mixed> */
    public static function layout(StaffCertificate $row): array
    {
        $layout = ['language' => (string) $row->language, 'show_signature' => false, 'footer_text' => ''] + PrintLayout::for(Business::query()->findOrFail($row->business_id), 'certificate', paper: 'a4');

        return $row->isDraft() || ! isset($row->texts['business_name']) ? $layout : array_intersect_key($row->texts, array_flip(['business_name', 'address', 'phone'])) + $layout;
    }

    /** What the person still owes or has, for the page and for giving out the no-dues paper. @return array{owes: int, owed: int, things: int} */
    public static function open(Employee $employee): array
    {
        return ['owes' => max(0, StaffBook::outOf($employee), -StaffBook::owedTo($employee)), 'owed' => max(0, StaffBook::owedTo($employee)), 'things' => Holders::heldBy((string) $employee->business_id, (string) $employee->party_id, $employee->membership_id === null ? null : (string) $employee->membership_id)->count()];
    }

    // ------------------------------------------------------------------ steps

    /** @throws LeavingException still_owes, still_has */
    private static function mustOweNothing(Employee $employee): void
    {
        $open = self::open($employee);

        if ($open['owes'] > 0) {
            throw new LeavingException('still_owes', ['name' => $employee->displayName(), 'amount' => Money::show($open['owes'])], 'certificate');
        }

        if ($open['things'] > 0) {
            throw new LeavingException('still_has', ['name' => $employee->displayName(), 'count' => Display::number($open['things'])], 'certificate');
        }
    }

    /** @throws LeavingException not_left_yet, left_already */
    private static function mustFit(Employee $employee, string $kind): void
    {
        if ($kind === StaffCertificate::WORKING && $employee->isLeft()) {
            throw new LeavingException('left_already', ['name' => $employee->displayName()], 'kind');
        }

        if ($kind !== StaffCertificate::WORKING && ! $employee->isLeft()) {
            throw new LeavingException('not_left_yet', ['name' => $employee->displayName()], 'kind');
        }
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private static function cleaned(string $kind, array $data): array
    {
        $data = array_intersect_key($data, array_flip(['language', 'name', 'post', 'from_day', 'to_day', 'work', 'conduct', 'signer_name', 'signer_post']));

        return array_replace($data, $kind === StaffCertificate::WORKING ? ['to_day' => null] : [], $kind === StaffCertificate::NO_DUES ? ['work' => null, 'conduct' => null] : []);
    }

    /** @param Closure(StaffCertificate): mixed $do */
    private static function under(StaffCertificate $certificate, string $userId, Closure $do): StaffCertificate
    {
        return DB::transaction(function () use ($certificate, $userId, $do) {
            $person = StaffHold::people((string) $certificate->business_id, [(string) $certificate->employee_id])->sole();
            Settlements::notOwn($person, $userId);
            $row = StaffCertificate::query()->withoutGlobalScope('business')->whereKey($certificate->getKey())->lockForUpdate()->firstOrFail();
            $row->setRelation('employee', $person);
            $do($row);

            return $certificate->setRawAttributes($row->getAttributes(), true)->setRelations($row->getRelations());
        });
    }

    /** @param array<string, mixed> $more */
    private static function audit(StaffCertificate $row, string $key, array $more = []): void
    {
        Audit::record('hr.certificate.'.$key, $row, summary: __('staff_certificates.audit.'.$key, ['number' => $row->number, 'name' => $row->employee->auditLabel()], 'bn'), meta: $more, business: (string) $row->business_id);
    }
}
