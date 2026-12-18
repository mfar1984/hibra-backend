<?php

namespace Tests\Unit;

use App\Support\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    public function test_matches_the_rfc_6238_sample(): void
    {
        // RFC 6238 appendix B, SHA-1, secret "12345678901234567890", T = 59 s.
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', Totp::code($secret, intdiv(59, 30)));
        $this->assertSame(1, Totp::verify($secret, '287 082', null, 59));
    }

    public function test_a_code_works_once(): void
    {
        $secret = Totp::newSecret();
        $now = 1_800_000_000;
        $code = Totp::code($secret, intdiv($now, 30));
        $step = Totp::verify($secret, $code, null, $now);
        $this->assertNotNull($step);
        $this->assertNull(Totp::verify($secret, $code, $step, $now));
        $this->assertNull(Totp::verify($secret, '12345', null, $now));
    }
}
