<?php

namespace Tests\Unit;

use App\Support\Auth\Totp;
use PHPUnit\Framework\TestCase;

/** RFC 6238 authenticator codes (FR-M24.01-02). */
class TotpTest extends TestCase
{
    /** RFC 6238 appendix B, SHA-1, secret "12345678901234567890". */
    public function test_matches_the_rfc_examples(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');

        $this->assertSame('287082', Totp::code($secret, intdiv(59, 30)));
        $this->assertSame('081804', Totp::code($secret, intdiv(1111111109, 30)));
        $this->assertSame('005924', Totp::code($secret, intdiv(1234567890, 30)));
    }

    public function test_accepts_one_step_either_side_and_refuses_a_reused_code(): void
    {
        $secret = Totp::newSecret();
        $now = 1_800_000_000;
        $step = Totp::step($now);

        $this->assertSame($step, Totp::verify($secret, Totp::code($secret, $step), null, $now));
        $this->assertSame($step - 1, Totp::verify($secret, Totp::code($secret, $step - 1), null, $now));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step - 3), null, $now));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step), $step, $now));
        $this->assertNull(Totp::verify($secret, 'abcdef', null, $now));
    }

    public function test_secret_round_trips_through_base32(): void
    {
        $bytes = random_bytes(20);

        $this->assertSame($bytes, Totp::base32Decode(Totp::base32Encode($bytes)));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', Totp::newSecret());
    }
}
