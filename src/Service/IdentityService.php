<?php

/**
 * Resolves "who is this visitor" for behavioural events:
 *  1. logged-in / guest-checkout customer (customer->email)
 *  2. a `plunk_id` cookie left by a previous Plunk email click (?pk_e=...)
 *  3. anonymous - views accumulate in the session cookie and flush as a
 *     single event once the visitor becomes identified.
 */

namespace PlunkConnect\Service;

use PlunkConnect\Config;
use PlunkConnect\Security\HmacService;

final class IdentityService
{
    public const COOKIE_NAME = 'plunk_id';
    public const COOKIE_DAYS = 365;
    private const ANON_COOKIE = 'plunk_views';
    private const ANON_MAX = 20;
    private const IDENTIFY_NONCE = 'plunk_nonce';
    private const IDENTIFY_TTL = 172800;

    /**
     * Email address for the current visitor, or null when anonymous.
     */
    public static function email(?\Context $context = null): ?string
    {
        $context = $context ?: \Context::getContext();

        if ($context->customer && $context->customer->id && !empty($context->customer->email)
            && \Validate::isEmail($context->customer->email)) {
            return strtolower((string) $context->customer->email);
        }
        // Guest checkout: email lives on the customer row before login.
        if ($context->cart && $context->cart->id_customer) {
            $customer = new \Customer((int) $context->cart->id_customer);
            if (\Validate::isLoadedObject($customer) && \Validate::isEmail($customer->email)) {
                return strtolower((string) $customer->email);
            }
        }

        return self::emailFromCookie();
    }

    /**
     * Email the visitor has proven: a logged-in customer or a signed email-link
     * cookie. Unlike `email()`, never the unverified checkout guest address.
     */
    public static function verifiedEmail(?\Context $context = null): ?string
    {
        $context = $context ?: \Context::getContext();
        $customer = $context->customer ?? null;
        if ($customer instanceof \Customer && $customer->id && $customer->isLogged() && \Validate::isEmail($customer->email)) {
            return strtolower((string) $customer->email);
        }

        return self::emailFromCookie();
    }

    /**
     * Verified email from the `plunk_id` cookie (HMAC-signed token).
     */
    public static function emailFromCookie(): ?string
    {
        $token = $_COOKIE[self::COOKIE_NAME] ?? null;
        if (!$token) {
            return null;
        }

        return self::decodeEmailToken((string) $token);
    }

    /**
     * Email of a `pk_e` token signed by this shop (webhook secret) or by Plunk
     * at send time (key derived from the Plunk secret key).
     */
    public static function decodeEmailToken(string $token): ?string
    {
        $hmac = self::hmac();
        $email = $hmac ? $hmac->decodeEmailToken($token) : null;
        if (null !== $email) {
            return $email;
        }
        $secretKey = (string) Config::get(Config::SECRET_KEY);

        return '' !== $secretKey ? HmacService::forEmailLinks($secretKey)->decodeEmailToken($token) : null;
    }

    /**
     * Capture `?pk_e=<token>` from a Plunk email link and persist a
     * HttpOnly/Secure/SameSite=Lax cookie for a year.
     */
    public static function captureEmailToken(): void
    {
        if (!Config::getBool(Config::FEAT_PK_CAPTURE)) {
            return;
        }
        $token = \Tools::getValue('pk_e');
        if (!$token || !is_string($token)) {
            return;
        }
        if (null === self::decodeEmailToken($token) || headers_sent()) {
            return;
        }
        setcookie(self::COOKIE_NAME, $token, [
            'expires' => time() + self::COOKIE_DAYS * 86400,
            'path' => '/',
            'secure' => \Tools::usingSecureMode(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        // The token holds the address: drop it from the URL before analytics see it.
        if ('GET' === ($_SERVER['REQUEST_METHOD'] ?? '')) {
            header('Cache-Control: no-store');
            header('Location: ' . self::landingUri((string) ($_SERVER['REQUEST_URI'] ?? '/')), true, 302);
            exit;
        }
    }

    /**
     * Same-origin target of the redirect after `pk_e` capture: the request URI
     * without `pk_e`, marked as an email visit when the link had no UTM source.
     */
    public static function landingUri(string $uri): string
    {
        // `//host` or `/\host` would be a protocol-relative (off-site) redirect.
        if ('/' !== substr($uri, 0, 1) || preg_match('#^/[/\\\\]#', $uri)) {
            return '/';
        }
        $uri = self::withoutParam($uri, 'pk_e');
        if (!preg_match('/[?&]utm_source=/', $uri)) {
            [$path, $fragment] = array_pad(explode('#', $uri, 2), 2, null);
            $uri = $path . (false === strpos($path, '?') ? '?' : '&') . 'utm_source=plunk&utm_medium=email'
                . (null !== $fragment ? '#' . $fragment : '');
        }

        return $uri;
    }

    /**
     * Request URI without one query parameter; path, other parameters and order kept.
     */
    public static function withoutParam(string $uri, string $name): string
    {
        $parts = explode('?', $uri, 2);
        if (!isset($parts[1])) {
            return $uri;
        }
        $kept = array_filter(explode('&', $parts[1]), function (string $pair) use ($name) {
            return '' !== $pair && urldecode(explode('=', $pair, 2)[0]) !== $name;
        });

        return $parts[0] . ($kept ? '?' . implode('&', $kept) : '');
    }

    /**
     * Build an email token for templates (admin may paste into Plunk links).
     */
    public static function tokenFor(string $email): ?string
    {
        $hmac = self::hmac();

        return $hmac ? $hmac->encodeEmailToken($email) : null;
    }

    /**
     * Anonymous views: keep last N product ids ("PS-<id>[-<attr>]") in the
     * (encrypted) PS cookie.
     */
    public static function recordAnonymousView(string $plunkId): void
    {
        $context = \Context::getContext();
        $list = self::anonymousViews();
        $list = array_values(array_filter($list, fn ($id) => $id !== $plunkId));
        $list[] = $plunkId;
        $context->cookie->{self::ANON_COOKIE} = json_encode(array_slice($list, -self::ANON_MAX));
        self::ensureIdentifyNonce();
    }

    /**
     * Current nonce, re-issued when missing or expired (returning visitor).
     */
    public static function ensureIdentifyNonce(): string
    {
        $nonce = self::identifyNonce();
        if (!self::nonceFresh($nonce, time())) {
            $nonce = time() . '.' . bin2hex(random_bytes(16));
            \Context::getContext()->cookie->{self::IDENTIFY_NONCE} = $nonce;
        }

        return $nonce;
    }

    /**
     * Session nonce for the form-signup identify call; empty until the
     * visitor has buffered views.
     */
    public static function identifyNonce(): string
    {
        $context = \Context::getContext();

        return isset($context->cookie->{self::IDENTIFY_NONCE}) ? (string) $context->cookie->{self::IDENTIFY_NONCE} : '';
    }

    public static function verifyIdentifyNonce(string $token): bool
    {
        $nonce = self::identifyNonce();

        return '' !== $token && self::nonceFresh($nonce, time()) && hash_equals($nonce, $token);
    }

    /**
     * Nonces are "<issued unix time>.<random>" and expire after 48 h, well
     * inside the 7-day outbox retention that backs single use.
     */
    public static function nonceFresh(string $nonce, int $now): bool
    {
        if (!preg_match('/^(\d{10})\.[0-9a-f]{32}$/D', $nonce, $m)) {
            return false;
        }
        $age = $now - (int) $m[1];

        return $age >= 0 && $age <= self::IDENTIFY_TTL;
    }

    /**
     * Drain anonymous views; caller flushes them as one event for `email`.
     */
    public static function drainAnonymousViews(): array
    {
        $context = \Context::getContext();
        $views = self::anonymousViews();
        $context->cookie->{self::ANON_COOKIE} = '';
        $context->cookie->{self::IDENTIFY_NONCE} = '';

        return $views;
    }

    public static function anonymousViews(): array
    {
        $context = \Context::getContext();
        $raw = isset($context->cookie->{self::ANON_COOKIE}) ? (string) $context->cookie->{self::ANON_COOKIE} : '';
        $decoded = '' !== $raw ? json_decode($raw, true) : [];

        return is_array($decoded) ? array_values(array_map('strval', $decoded)) : [];
    }

    /**
     * Simple bot heuristic on User-Agent; admin employees excluded via
     * the employee cookie that PrestaShop sets on the back office session.
     */
    public static function isBot(): bool
    {
        $ua = strtolower((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if ('' === $ua) {
            return true;
        }

        return (bool) preg_match(
            '/bot|crawl|spider|slurp|facebookexternal|headless|phantom|curl\/|wget\/|python-requests|monitoring|uptime|pingdom/i',
            $ua
        );
    }

    private static function hmac(): ?HmacService
    {
        $secret = (string) Config::get(Config::WEBHOOK_SECRET);
        if ('' === $secret) {
            return null;
        }

        return new HmacService($secret);
    }
}
