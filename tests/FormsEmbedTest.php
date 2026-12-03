<?php

namespace PlunkConnect\Tests;

use PHPUnit\Framework\TestCase;
use PlunkConnect\Service\FormsService;

class FormsEmbedTest extends TestCase
{
    private const CONFIG = ['key' => 'pk_test', 'locale' => 'lt', 'subscribed' => false, 'customer' => true];

    public function testRendersConfigBeforeScript(): void
    {
        $html = FormsService::render('https://api.example.com/', self::CONFIG);

        $this->assertSame(
            '<script>window.PlunkForms={"key":"pk_test","locale":"lt","subscribed":false,"customer":true};</script>'
            . '<script src="https://api.example.com/forms/embed.js" async></script>',
            $html
        );
    }

    public function testValuesCannotBreakOutOfTheScriptTag(): void
    {
        $html = FormsService::render('https://api.example.com', ['key' => '</script><script>alert(1)</script>'] + self::CONFIG);

        $this->assertSame(2, substr_count($html, '</script>'));
        $this->assertStringNotContainsString('<script>alert', $html);
    }

    public function testRejectsNonHttpApiUrl(): void
    {
        $this->assertSame('', FormsService::render('javascript:alert(1)//', self::CONFIG));
        $this->assertSame('', FormsService::render('', self::CONFIG));
    }

    public function testEscapesScriptSrcAttribute(): void
    {
        $html = FormsService::render('https://api.example.com/"onload="x', self::CONFIG);

        $this->assertStringNotContainsString('"onload="', $html);
        $this->assertStringContainsString('&quot;onload=&quot;', $html);
    }

    public function testIdentifyListenerRendersBeforeEmbedScript(): void
    {
        $html = FormsService::render('https://api.example.com', self::CONFIG, ['url' => 'https://shop.example.com/module/plunkconnect/identify', 'token' => 'abc123']);

        $this->assertStringContainsString('plunk:form-submitted', $html);
        $this->assertStringContainsString('"token":"abc123"', $html);
        $this->assertLessThan(strpos($html, 'embed.js'), strpos($html, 'plunk:form-submitted'));
        $this->assertSame(3, substr_count($html, '</script>'));
    }

    public function testIdentifyListenerSkippedWithoutConfigOrForNonHttpUrl(): void
    {
        $this->assertStringNotContainsString('plunk:form-submitted', FormsService::render('https://api.example.com', self::CONFIG));
        $html = FormsService::render('https://api.example.com', self::CONFIG, ['url' => 'javascript:alert(1)', 'token' => 'x']);
        $this->assertStringNotContainsString('plunk:form-submitted', $html);
    }

    public function testIdentifyTokenCannotBreakOutOfTheScriptTag(): void
    {
        $html = FormsService::render('https://api.example.com', self::CONFIG, ['url' => 'https://shop.example.com/i', 'token' => '</script><script>alert(1)</script>']);

        $this->assertSame(3, substr_count($html, '</script>'));
        $this->assertStringNotContainsString('<script>alert', $html);
    }

    public function testArrivedFromEmail(): void
    {
        $this->assertTrue(FormsService::arrivedFromEmail(['utm_source' => 'plunk', 'utm_medium' => 'email']));
        $this->assertTrue(FormsService::arrivedFromEmail(['utm_source' => 'Plunk']));
        $this->assertTrue(FormsService::arrivedFromEmail(['pk_e' => 'token']));
        $this->assertFalse(FormsService::arrivedFromEmail(['utm_source' => 'fb', 'utm_medium' => 'paid']));
        $this->assertFalse(FormsService::arrivedFromEmail(['utm_source' => ['plunk']]));
        $this->assertFalse(FormsService::arrivedFromEmail([]));
    }

    public function testParseAnswerKeepsOnlyValidKeysAndSlugs(): void
    {
        $json = json_encode([
            'interests' => ['pizamos', 'pizamos', 'Bad Value', 1, 'maudymukai'],
            'bad key' => ['x'],
            'size' => 'xl',
        ]);

        $this->assertSame(['interests' => ['pizamos', 'maudymukai']], FormsService::parseAnswer((string) $json));
        $this->assertSame([], FormsService::parseAnswer('not json'));
    }

    public function testParseAnswerLimitsFieldCount(): void
    {
        $json = json_encode(['a' => ['x'], 'b' => ['x'], 'c' => ['x'], 'd' => ['x']]);

        $this->assertSame(['a', 'b', 'c'], array_keys(FormsService::parseAnswer((string) $json)));
    }

    public function testCouponLabel(): void
    {
        $this->assertSame('10 %', FormsService::couponLabel('percent', 10.0, '€'));
        $this->assertSame('7,5 €', FormsService::couponLabel('amount', 7.5, '€'));
    }
}
