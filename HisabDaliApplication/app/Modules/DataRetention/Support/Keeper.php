<?php

namespace App\Modules\DataRetention\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M26.06 One line of the register (Keepers): what happens to the rows of one
 * table of a class when they are old. Nothing here writes. The kinds:
 *
 *   night    this job does it (RetentionJob)
 *   job      another job of the night does it, named in $by; counted here
 *            where it goes by one column, else it "goes by its own rule"
 *   with     goes with the rows of another table, named in $by
 *   record   stays as long as the record lives; $by is the reason
 *   law      books, consents, tax papers and money: never by a job
 *   guarded  the database itself refuses; only the server's admin can
 *   absent   the table is not made yet
 *   unknown  no line in the register: never touched, and the page says so
 *
 * Added by hand (batch 49).
 */
final class Keeper
{
    /** Rows that are looked at at all. */
    private ?Closure $only = null;

    /** @var null|Closure(): array{0: string, 1: int} the module's own period: days or months */
    private ?Closure $own = null;

    private ?string $business = null;

    /** @var list<string> */
    private array $people = [];

    /** @var array<string, string> */
    private array $numbers = [];

    /** @var null|Closure(list<string>): Closure looks up the files of these rows before they go, and gives back what removes them */
    public ?Closure $files = null;

    /** @var null|Closure(CarbonImmutable): int the module's own way to remove them, one by one */
    public ?Closure $way = null;

    /** delete, or clear: the row stays without its words, picture or name. */
    public string $what = 'delete';

    public function __construct(
        public readonly string $kind,
        public readonly string $class,
        public readonly string $table,
        /** The column, or an expression, with the day that counts; null: nothing to count here. */
        public readonly ?string $day = null,
        public readonly ?string $by = null,
        private readonly bool $isDate = false,
    ) {
    }

    public function only(Closure $only): self
    {
        $this->only = $only;

        return $this;
    }

    /** @param Closure(): array{0: string, 1: int} $own */
    public function own(Closure $own): self
    {
        $this->own = $own;

        return $this;
    }

    /** Whose rows they are, for the holds. */
    public function of(?string $business = null, array $people = [], array $numbers = []): self
    {
        [$this->business, $this->people, $this->numbers] = [$business, $people, $numbers];

        return $this;
    }

    public function clears(): self
    {
        $this->what = 'clear';

        return $this;
    }

    public function files(Closure $files): self
    {
        $this->files = $files;

        return $this;
    }

    public function way(Closure $way): self
    {
        $this->way = $way;

        return $this;
    }

    // ------------------------------------------------------------- the period

    /** The module's own period, or null. @return null|array{0: string, 1: int} */
    public function ownPeriod(): ?array
    {
        return $this->own === null ? null : ($this->own)();
    }

    /**
     * Rows older than this go. Null: none goes. The shorter of the period of the class and the module's own one;
     * a class without a period leaves the module's own. (Another job follows a shorter class only once the deleting is
     * switched on: Retention::before.)
     *
     * @param  ?int  $months  of the class, in force today (Periods)
     * @param  bool  $law  the class is kept for the law
     */
    public function cut(?int $months, bool $law, CarbonInterface $now): ?CarbonImmutable
    {
        if (! in_array($this->kind, ['night', 'job'], true) || $this->day === null || $law) {
            return null;
        }

        $own = $this->ownPeriod();
        $cuts = [];

        // A period of 0 or an empty one is a slip in the settings, never "delete all".
        if ($own !== null && $own[1] < 1) {
            return null;
        }

        if ($own !== null) {
            $local = CarbonImmutable::instance($now)->setTimezone('Asia/Dhaka');
            $cuts[] = $own[0] === 'days' ? $local->subDays($own[1]) : $local->subMonthsNoOverflow($own[1]);
        }

        if ($months !== null) {
            $cuts[] = Periods::cut($months, $now);
        }

        return $cuts === [] ? null : array_reduce($cuts, fn (?CarbonImmutable $a, CarbonImmutable $b) => $a === null || $b->gt($a) ? $b : $a);
    }

    /** Does the class say that these rows stay? "Anonymise" does not mean "delete": what this job cannot make nameless it leaves. */
    public function stays(string $endAction): bool
    {
        return $endAction === 'keep_for_law' || ($endAction === 'anonymise' && $this->kind === 'night' && $this->what === 'delete');
    }

    // --------------------------------------------------------------- the rows

    /** Rows past their day, on hold or not. */
    public function past(CarbonImmutable $cut): Builder
    {
        return $this->rows()->whereRaw($this->day.' < ?', [$this->value($cut)]);
    }

    /** Rows past their day that nobody holds. */
    public function due(CarbonImmutable $cut): Builder
    {
        return Holds::free($this->past($cut), $this->class, $this->business, $this->people, $this->numbers);
    }

    public function heldOf(CarbonImmutable $cut): Builder
    {
        return Holds::held($this->past($cut), $this->class, $this->business, $this->people, $this->numbers);
    }

    /** Rows whose day comes in the next days. */
    public function soon(CarbonImmutable $cut, int $days): Builder
    {
        return $this->rows()->whereRaw($this->day.' >= ?', [$this->value($cut)])->whereRaw($this->day.' < ?', [$this->value($cut->addDays($days))]);
    }

    public function rows(): Builder
    {
        $query = DB::table($this->table);
        $this->only === null || $query->where(fn (Builder $q) => ($this->only)($q));

        return $query;
    }

    /** Columns with a day are Dhaka's, columns with a moment are UTC. */
    private function value(CarbonImmutable $cut): string
    {
        return $this->isDate ? $cut->setTimezone('Asia/Dhaka')->toDateString() : $cut->utc()->toDateTimeString();
    }
}
