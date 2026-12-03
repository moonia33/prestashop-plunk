<?php

use PHPUnit\Framework\TestCase;
use PlunkConnect\Service\IdentityService;

final class IdentifyNonceTest extends TestCase
{
    private const RANDOM = '0123456789abcdef0123456789abcdef';

    public function testFreshNonceIsAccepted(): void
    {
        $now = 1794820000;
        $this->assertTrue(IdentityService::nonceFresh(($now - 3600) . '.' . self::RANDOM, $now));
        $this->assertTrue(IdentityService::nonceFresh(($now - 172800) . '.' . self::RANDOM, $now));
    }

    public function testExpiredFutureOrMalformedNonceIsRejected(): void
    {
        $now = 1794820000;
        $this->assertFalse(IdentityService::nonceFresh(($now - 172801) . '.' . self::RANDOM, $now));
        $this->assertFalse(IdentityService::nonceFresh(($now + 60) . '.' . self::RANDOM, $now));
        $this->assertFalse(IdentityService::nonceFresh(self::RANDOM, $now));
        $this->assertFalse(IdentityService::nonceFresh('', $now));
        $this->assertFalse(IdentityService::nonceFresh($now . '.' . self::RANDOM . "\n", $now));
    }

    public function testWithoutParamDropsOnlyThatParameter(): void
    {
        $this->assertSame('/p/1?utm_source=plunk&x=1', IdentityService::withoutParam('/p/1?pk_e=a.b&utm_source=plunk&x=1', 'pk_e'));
        $this->assertSame('/p/1', IdentityService::withoutParam('/p/1?pk_e=a.b', 'pk_e'));
        $this->assertSame('/p/1', IdentityService::withoutParam('/p/1', 'pk_e'));
        $this->assertSame('/?a=pk_e', IdentityService::withoutParam('/?a=pk_e&pk_e=x', 'pk_e'));
    }

    public function testLandingUriStaysOnSiteAndKeepsEmailMarker(): void
    {
        $this->assertSame('/p/1?utm_source=plunk&x=1', IdentityService::landingUri('/p/1?pk_e=a.b&utm_source=plunk&x=1'));
        $this->assertSame('/p/1?utm_source=plunk&utm_medium=email', IdentityService::landingUri('/p/1?pk_e=a.b'));
        $this->assertSame('/p?x=1&utm_source=plunk&utm_medium=email', IdentityService::landingUri('/p?pk_e=a&x=1'));
        $this->assertSame('/', IdentityService::landingUri('//evil.example/?pk_e=a'));
        $this->assertSame('/', IdentityService::landingUri('/\\evil.example/?pk_e=a'));
        $this->assertSame('/', IdentityService::landingUri('https://evil.example/?pk_e=a'));
    }
}
