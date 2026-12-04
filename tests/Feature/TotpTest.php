<?php
namespace Tests\Feature;
use App\Services\Totp;
use Tests\TestCase;
class TotpTest extends TestCase
{
    public function test_rfc_vector_and_secret_format(): void
    {
        $this->assertSame('287082',Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ',1));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/D',Totp::secret());
        $secret=Totp::secret();$step=intdiv(time(),30);$code=Totp::code($secret,$step);
        $this->assertSame($step,Totp::match($secret,$code));
        $this->assertNull(Totp::match($secret,$code,$step+1));
    }
}
