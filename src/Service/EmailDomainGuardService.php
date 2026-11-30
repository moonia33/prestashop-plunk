<?php

/**
 * Rejects disposable email domains (mailinator.com, yopmail.com, ...) in
 * PrestaShop registration, guest checkout, identity and newsletter forms.
 *
 * The bundled list comes from github.com/disposable-email-domains (refresh it
 * with `plunkconnect:email-domains:update`). Shop-level extra blocked and
 * allowed domains are kept in module settings; allowed wins. Address
 * patterns (`mail#@protonmail.com`) catch bot sign-ups on regular providers
 * and are not overridden by allowed domains.
 */

namespace PlunkConnect\Service;

use PlunkConnect\Config;

final class EmailDomainGuardService
{
    public const LIST_URL = 'https://raw.githubusercontent.com/disposable-email-domains/disposable-email-domains/main/disposable_email_blocklist.conf';

    private const MESSAGES = [
        'lt' => 'Vienkartiniai el. pašto adresai nepriimami. Įveskite savo nuolatinį el. pašto adresą.',
        'lv' => 'Vienreizējās e-pasta adreses netiek pieņemtas. Lūdzu, ievadiet savu pastāvīgo e-pasta adresi.',
        'et' => 'Ühekordseid e-posti aadresse ei aktsepteerita. Palun sisestage oma püsiv e-posti aadress.',
        'pl' => 'Jednorazowe adresy e-mail nie są akceptowane. Podaj swój stały adres e-mail.',
        'ru' => 'Одноразовые адреса электронной почты не принимаются. Укажите ваш постоянный адрес.',
        'en' => 'Disposable email addresses are not accepted. Please enter your regular email address.',
    ];

    /** Bot sign-ups seen on the MUZOS shops and BZ: mail + 7 digits on Proton. */
    public const DEFAULT_PATTERNS = ['mail#@protonmail.com', 'mail#@protonmail.ch', 'mail#@proton.me', 'mail#@pm.me'];

    /** @var array<string, true>|null */
    private static ?array $listed = null;

    private function __construct()
    {
    }

    public static function isActive(): bool
    {
        return Config::getBool(Config::FEAT_BLOCK_DISPOSABLE);
    }

    public static function listPath(): string
    {
        return dirname(__DIR__, 2) . '/data/disposable_domains.txt';
    }

    /**
     * True when the address's domain, or any parent domain, is listed or
     * blocked and not explicitly allowed.
     *
     * @param array<string, true>|null $listed defaults to the bundled list
     * @param string[] $blocked extra blocked domains
     * @param string[] $allowed domains never blocked
     */
    public static function isBlocked(string $email, ?array $listed = null, array $blocked = [], array $allowed = []): bool
    {
        $at = strrpos($email, '@');
        if (false === $at || strlen($email) > 320) {
            return false;
        }
        $domain = self::asciiDomain(substr($email, $at + 1));
        if ('' === $domain) {
            return false;
        }
        $listed ??= self::listed();
        $blocked = array_fill_keys($blocked, true);
        $allowed = array_fill_keys($allowed, true);

        $labels = explode('.', $domain);
        $candidates = [];
        for ($i = 0, $n = count($labels); $i < $n - 1; ++$i) {
            $candidates[] = implode('.', array_slice($labels, $i));
        }
        foreach ($candidates as $candidate) {
            if (isset($allowed[$candidate])) {
                return false;
            }
        }
        foreach ($candidates as $candidate) {
            if (isset($listed[$candidate]) || isset($blocked[$candidate])) {
                return true;
            }
        }

        return false;
    }

    /** Shop check: bundled list, the shop's extra blocked/allowed domains and address patterns. */
    public static function isBlockedForShop(string $email): bool
    {
        return self::matchesPattern($email, self::parsePatterns((string) Config::get(Config::BLOCKED_EMAIL_PATTERNS)))
            || self::isBlocked(
                $email,
                null,
                self::parseDomains((string) Config::get(Config::BLOCKED_EMAIL_DOMAINS)),
                self::parseDomains((string) Config::get(Config::ALLOWED_EMAIL_DOMAINS))
            );
    }

    /**
     * Whole-address match, case-insensitive: `*` is any run of characters,
     * `#` one or more digits; everything else is literal.
     *
     * @param string[] $patterns
     */
    public static function matchesPattern(string $email, array $patterns): bool
    {
        $email = strtolower(trim($email));
        if ('' === $email || strlen($email) > 320) {
            return false;
        }
        foreach ($patterns as $pattern) {
            $regex = '/^' . strtr(preg_quote($pattern, '/'), ['\\*' => '.*', '\\#' => '[0-9]+']) . '$/';
            if (preg_match($regex, $email)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalises a comma/space/newline separated pattern list; a pattern must
     * contain `@` and a literal domain part.
     *
     * @return string[]
     */
    public static function parsePatterns(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', strtolower($raw)) ?: [] as $item) {
            if (preg_match('/^[a-z0-9._%+\-*#]+@[a-z0-9.\-*#]*\.[a-z0-9\-]{2,63}$/', $item)) {
                $out[$item] = true;
            }
        }

        return array_keys($out);
    }

    /**
     * Normalises a comma/space/newline separated domain list (also accepts
     * `user@domain` and `@domain`).
     *
     * @return string[]
     */
    public static function parseDomains(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', strtolower($raw)) ?: [] as $item) {
            $at = strrpos($item, '@');
            $item = self::asciiDomain(false === $at ? $item : substr($item, $at + 1));
            if ('' !== $item && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $item)) {
                $out[$item] = true;
            }
        }

        return array_keys($out);
    }

    /**
     * Parses the upstream list format: one domain per line, `#` comments.
     *
     * @return string[]
     */
    public static function parseList(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', strtolower($text)) ?: [] as $line) {
            $line = trim($line);
            if ('' === $line || '#' === $line[0]) {
                continue;
            }
            if (preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $line)) {
                $out[$line] = true;
            }
        }
        $domains = array_keys($out);
        sort($domains);

        return $domains;
    }

    /** Lowercase, trailing-dot-free domain; Unicode (IDN) domains in punycode. */
    private static function asciiDomain(string $domain): string
    {
        $domain = rtrim(mb_strtolower(trim($domain)), '.');
        if ('' !== $domain && preg_match('/[^\x00-\x7f]/', $domain) && function_exists('idn_to_ascii')) {
            $ascii = idn_to_ascii($domain, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
            $domain = false === $ascii ? $domain : rtrim($ascii, '.');
        }

        return $domain;
    }

    public static function message(): string
    {
        $iso = (string) (\Context::getContext()->language->iso_code ?? 'en');

        return self::MESSAGES[$iso] ?? self::MESSAGES['en'];
    }

    /**
     * `actionFrontControllerInitAfter`: runs before CustomerForm (registration,
     * checkout personal information, identity) and ps_emailsubscription read
     * the POST. A rejected request has its submit flag removed, so nothing is
     * created; the visitor sees the error.
     */
    public static function guard(\FrontController $controller): void
    {
        if (!self::isActive()) {
            return;
        }
        $isCustomerForm = \Tools::isSubmit('submitCreate');
        $isNewsletter = \Tools::isSubmit('submitNewsletter') || self::isNewsletterController($controller);
        if (!$isCustomerForm && !$isNewsletter) {
            return;
        }
        if ($isNewsletter && !$isCustomerForm && '1' === (string) \Tools::getValue('action')) {
            return;
        }
        $email = (string) \Tools::getValue('email');
        if ('' === $email || !self::isBlockedForShop($email)) {
            return;
        }

        $message = self::message();
        if ($isNewsletter && !$isCustomerForm && self::isNewsletterController($controller) && ($controller->ajax || \Tools::getValue('ajax'))) {
            header('Content-Type: application/json');
            exit(json_encode(['nw_error' => true, 'msg' => $message]));
        }
        unset($_POST['submitCreate'], $_GET['submitCreate'], $_POST['submitNewsletter'], $_GET['submitNewsletter']);
        $controller->errors[] = $message;
    }

    /** @return array<string, true> */
    private static function listed(): array
    {
        if (null === self::$listed) {
            $lines = @file(self::listPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            self::$listed = is_array($lines) ? array_fill_keys(array_map('trim', $lines), true) : [];
        }

        return self::$listed;
    }

    private static function isNewsletterController(\FrontController $controller): bool
    {
        return 0 === strcasecmp(get_class($controller), 'Ps_EmailsubscriptionSubscriptionModuleFrontController');
    }
}
