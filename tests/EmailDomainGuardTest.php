<?php

namespace PlunkConnect\Tests;

use PHPUnit\Framework\TestCase;
use PlunkConnect\Service\EmailDomainGuardService;

class EmailDomainGuardTest extends TestCase
{
    public function testBundledListBlocksKnownDisposableDomains(): void
    {
        foreach (['jt-951a33e95e@mailinator.com', 'a@guerrillamail.com', 'a@YOPMAIL.com', 'a@yopmail.com.'] as $email) {
            $this->assertTrue(EmailDomainGuardService::isBlocked($email), $email);
        }
    }

    public function testRegularAndPrivacyProvidersStayAllowed(): void
    {
        foreach (['a@gmail.com', 'a@proton.me', 'a@protonmail.com', 'a@pm.me', 'a@tutanota.com', 'a@inbox.lt',
            'a@outlook.com', 'a@icloud.com', 'info@baltijoszvynas.lt'] as $email) {
            $this->assertFalse(EmailDomainGuardService::isBlocked($email), $email);
        }
    }

    public function testSubdomainsOfListedDomainsAreBlocked(): void
    {
        $listed = ['mailinator.com' => true];
        $this->assertTrue(EmailDomainGuardService::isBlocked('a@eu.mailinator.com', $listed));
        $this->assertFalse(EmailDomainGuardService::isBlocked('a@notmailinator.com', $listed));
        $this->assertFalse(EmailDomainGuardService::isBlocked('a@com', $listed));
    }

    public function testExtraBlockedAndAllowedDomains(): void
    {
        $listed = ['mailinator.com' => true];
        $this->assertTrue(EmailDomainGuardService::isBlocked('a@spam.example', $listed, ['spam.example']));
        $this->assertFalse(EmailDomainGuardService::isBlocked('a@mailinator.com', $listed, [], ['mailinator.com']));
        $this->assertFalse(EmailDomainGuardService::isBlocked('a@x.mailinator.com', $listed, [], ['x.mailinator.com']));
    }

    public function testParentAllowOverridesBlockedSubdomain(): void
    {
        $listed = ['x.example.com' => true];
        $this->assertTrue(EmailDomainGuardService::isBlocked('a@x.example.com', $listed));
        $this->assertFalse(EmailDomainGuardService::isBlocked('a@x.example.com', $listed, [], ['example.com']));
    }

    public function testUnicodeDomainsMatchPunycode(): void
    {
        $this->assertSame(['xn--vents-6wa.example'], EmailDomainGuardService::parseDomains('Ventąs.example'));
        $this->assertTrue(EmailDomainGuardService::isBlocked('a@VENTĄS.example', [], ['xn--vents-6wa.example']));
        $this->assertSame(['xn--strae-oqa.example', 'example.com'], EmailDomainGuardService::parseDomains("straße.example\nexample.com。"));
        $this->assertFalse(EmailDomainGuardService::isBlocked('a@' . str_repeat('a.', 200) . 'mailinator.com', ['mailinator.com' => true]));
    }

    public function testInvalidInputIsNotBlocked(): void
    {
        $this->assertFalse(EmailDomainGuardService::isBlocked('', ['mailinator.com' => true]));
        $this->assertFalse(EmailDomainGuardService::isBlocked('no-at-sign', ['mailinator.com' => true]));
        $this->assertFalse(EmailDomainGuardService::isBlocked('a@', ['mailinator.com' => true]));
    }

    public function testParsesDomainSettings(): void
    {
        $this->assertSame(
            ['spam.example', 'x.example.org'],
            EmailDomainGuardService::parseDomains(" Spam.Example,\n@x.example.org; user@spam.example bad_domain! com")
        );
    }

    public function testParsesUpstreamList(): void
    {
        $this->assertSame(
            ['a.example', 'b.example'],
            EmailDomainGuardService::parseList("# comment\nB.example\r\n\na.example\nnot a domain\na.example\n")
        );
    }
}
