<?php

namespace App\Modules\Sync\Support;

use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Harvests\Support\HarvestException;
use App\Modules\Ledger\Support\PostingException;
use App\Modules\Meters\Support\MeterException;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Parties\Support\PartyRoleException;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Stock\Support\StockException;
use App\Modules\Vouchers\Support\VoucherException;
use App\Support\Sync\ClientIdConflict;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * A change a writer could not apply, with its §3.0.3 code, the person's
 * text and the field errors. rule() turns the owning modules' own rule
 * exceptions into it, so SyncInbox (Agent D) gets one shape:
 *
 *     catch (SyncWriteException $e) { $e->code(); $e->getMessage(); $e->fields; }
 *
 * Until SyncInbox catches it by name, its public userMessage() makes
 * SyncInbox::ruleMessage() answer it as a rejected change with this text.
 *
 * Added by hand.
 */
class SyncWriteException extends RuntimeException
{
    /** @param  array<string, string>  $fields */
    public function __construct(public readonly string $errorCode, string $message = '', public readonly array $fields = [], ?Throwable $previous = null)
    {
        parent::__construct($message !== '' ? $message : SyncErrors::message($errorCode), 0, $previous);
    }

    public function code(): string
    {
        return $this->errorCode;
    }

    /** The person's text (SyncInbox::ruleMessage() reads it). */
    public function userMessage(): string
    {
        return $this->getMessage();
    }

    /** ['code' => …, 'message' => …, 'fields' => […]] for a result row. @return array<string, mixed> */
    public function toError(): array
    {
        return array_filter(['code' => $this->errorCode, 'message' => $this->getMessage(), 'fields' => $this->fields ?: null], fn ($v) => $v !== null);
    }

    public static function notFound(): self
    {
        return new self(SyncErrors::NOT_FOUND);
    }

    public static function invalid(array $fields, string $message = ''): self
    {
        return new self(SyncErrors::VALIDATION_FAILED, $message !== '' ? $message : (string) (reset($fields) ?: ''), $fields);
    }

    /** Any exception of the owning services → one sync error (SERVER_ERROR when it is no known rule). */
    public static function from(Throwable $e): self
    {
        return self::rule($e) ?? new self(SyncErrors::SERVER_ERROR, SyncErrors::message(SyncErrors::SERVER_ERROR), [], $e);
    }

    /** A module rule exception → its sync error; null for anything else (a bug, a lost connection: SERVER_ERROR, retried). */
    public static function rule(Throwable $e): ?self
    {
        if ($e instanceof self) {
            return $e;
        }

        return match (true) {
            $e instanceof ValidationException => self::invalid(array_map(fn ($m) => (string) ($m[0] ?? ''), $e->errors())),
            $e instanceof ModelNotFoundException => self::notFound(),
            $e instanceof ClientIdConflict => new self(SyncErrors::ID_CONFLICT, $e->getMessage(), [], $e),
            $e instanceof OperationException => new self(
                in_array($e->errorCode, [SyncErrors::INVALID_TRANSITION, SyncErrors::FORBIDDEN], true) ? $e->errorCode : SyncErrors::VALIDATION_FAILED,
                $e->text(), [$e->field => $e->text()], $e),
            $e instanceof PostingException => new self(match ($e->reason ?? null) {
                PostingException::PERIOD_LOCKED => SyncErrors::PERIOD_LOCKED,
                PostingException::BUSINESS_SUSPENDED => SyncErrors::BUSINESS_SUSPENDED,
                PostingException::ALREADY_REVERSED => SyncErrors::INVALID_TRANSITION,
                default => SyncErrors::VALIDATION_FAILED,
            }, $e->message(), [], $e),
            $e instanceof StockException => new self(match ($e->reason) {
                StockException::INSUFFICIENT_STOCK => SyncErrors::INSUFFICIENT_STOCK,
                StockException::ALREADY_REVERSED => SyncErrors::INVALID_TRANSITION,
                StockException::FOREIGN => SyncErrors::NOT_FOUND,
                default => SyncErrors::VALIDATION_FAILED,
            }, $e->userMessage(), [], $e),
            $e instanceof VoucherException => new self(
                $e->codeKey === 'already_reversed' ? SyncErrors::INVALID_TRANSITION : SyncErrors::VALIDATION_FAILED,
                $e->getMessage(), $e->field() ? [$e->field() => $e->getMessage()] : [], $e),
            $e instanceof SalesException => new self(
                $e->reason === 'already_reversed' ? SyncErrors::INVALID_TRANSITION : SyncErrors::VALIDATION_FAILED,
                $e->userMessage(), [$e->field => $e->userMessage()], $e),
            // A role that cannot be closed now: last role, open balance, still in use (MSG-M10.04-03, -04, -07).
            $e instanceof PartyRoleException => new self(SyncErrors::VALIDATION_FAILED, $e->getMessage(), ['roles' => $e->getMessage()], $e),
            $e instanceof HarvestException => new self(
                $e->reason === HarvestException::ALREADY_REVERSED ? SyncErrors::INVALID_TRANSITION : SyncErrors::VALIDATION_FAILED,
                $e->userMessage(), [$e->field() => $e->userMessage()], $e),
            // An asset in use cannot be archived or deleted (MSG-M33.01-05).
            $e instanceof AssetRuleException => new self(SyncErrors::INVALID_TRANSITION, $e->getMessage(), [], $e),
            $e instanceof MeterException => new self(SyncErrors::VALIDATION_FAILED, $e->userMessage(), [$e->field() => $e->userMessage()], $e),
            default => null,
        };
    }
}
