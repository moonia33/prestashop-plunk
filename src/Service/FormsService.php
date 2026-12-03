<?php

/**
 * Plunk signup forms: prints the embed script and the visitor context it
 * needs (`window.PlunkForms`) into the page head. Forms, their texts and
 * display rules are managed in Plunk; nothing is stored in PrestaShop.
 */

namespace PlunkConnect\Service;

use PlunkConnect\Config;
use PlunkConnect\Mapper\LocaleMapper;

final class FormsService
{
    private const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;

    /**
     * `displayHeader` output: empty unless forms are enabled and the shop is connected.
     */
    public static function headerHtml(): string
    {
        if (!Config::getBool(Config::FEAT_FORMS) || IdentityService::isBot()) {
            return '';
        }
        $apiUrl = (string) Config::get(Config::API_URL);
        $publicKey = (string) Config::get(Config::PUBLIC_KEY);
        if ('' === $apiUrl || '' === $publicKey) {
            return '';
        }

        $context = \Context::getContext();
        $idLang = (int) ($context->language->id ?? 0);
        $customer = $context->customer ?? null;
        $loggedIn = $customer instanceof \Customer && $customer->id && $customer->isLogged();
        $known = self::knownSubscriber($context, $loggedIn ? $customer : null);

        $config = [
            'key' => $publicKey,
            'locale' => LocaleMapper::forLang($idLang),
            'subscribed' => $known || self::arrivedFromEmail($_GET),
            'customer' => $loggedIn && self::hasValidOrder((int) $customer->id),
        ];
        $email = IdentityService::verifiedEmail($context);
        $idShop = (int) ($context->shop->id ?? 0);
        if (null !== $email && ConsentService::marketingAllowed() && self::emailSubscribed($email, $idShop)) {
            if ('' !== (string) Config::get(Config::SECRET_KEY)) {
                $config['survey'] = ['url' => $context->link->getModuleLink('plunkconnect', 'survey'), 'token' => IdentityService::ensureIdentifyNonce()];
            }
            if (Config::getBool(Config::FEAT_COUPONS) && !in_array(self::page($context), self::NO_COUPON_PAGES, true)) {
                $coupon = CouponService::liveForEmail($email, $idShop);
                if (null !== $coupon) {
                    $config['coupon'] = [
                        'code' => $coupon['code'],
                        'value' => self::couponLabel($coupon['type'], $coupon['value'], (string) ($context->currency->sign ?? '€')),
                        'until' => $coupon['validUntil'],
                    ];
                }
            }
        }

        return self::render($apiUrl, $config, self::identifyConfig($context));
    }

    private const NO_COUPON_PAGES = ['order', 'order-confirmation', 'orderconfirmation'];

    private static function page(\Context $context): string
    {
        $controller = $context->controller ?? null;

        return is_object($controller) ? (string) ($controller->php_self ?? '') : '';
    }

    public static function couponLabel(string $type, float $value, string $currencySign): string
    {
        $number = rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ',');

        return 'percent' === $type ? $number . ' %' : $number . ' ' . $currencySign;
    }

    /**
     * Answer posted by the embed: `{key: [option, ...]}` with at most 3 keys
     * and 30 options each. Plunk keeps only the form's own options.
     *
     * @return array<string, array<int, string>>
     */
    public static function parseAnswer(string $json): array
    {
        $raw = json_decode($json, true);
        if (!is_array($raw)) {
            return [];
        }
        $fields = [];
        foreach ($raw as $key => $values) {
            if (count($fields) >= 3 || !is_string($key) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/D', $key) || !is_array($values)) {
                continue;
            }
            $clean = [];
            foreach ($values as $value) {
                if (is_string($value) && preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/D', $value)) {
                    $clean[$value] = true;
                }
            }
            $fields[$key] = array_slice(array_keys($clean), 0, 30);
        }

        return $fields;
    }

    /**
     * Anonymous visitor with buffered views: after a form signup the page
     * posts the email to `identify`, which flushes the views to that contact.
     *
     * @return array{url: string, token: string}|null
     */
    private static function identifyConfig(\Context $context): ?array
    {
        if (!Config::getBool(Config::FEAT_VIEWS) || !ConsentService::marketingAllowed()
            || null !== IdentityService::email($context) || !IdentityService::anonymousViews()) {
            return null;
        }

        return ['url' => $context->link->getModuleLink('plunkconnect', 'identify'), 'token' => IdentityService::ensureIdentifyNonce()];
    }

    /**
     * @param array{key: string, locale: string, subscribed: bool, customer: bool} $config
     * @param array{url: string, token: string}|null $identify
     */
    public static function render(string $apiUrl, array $config, ?array $identify = null): string
    {
        $src = rtrim($apiUrl, '/') . '/forms/embed.js';
        if (!preg_match('#^https?://#i', $src)) {
            return '';
        }
        $json = json_encode($config, self::JSON_FLAGS);
        if (false === $json) {
            return '';
        }

        return '<script>window.PlunkForms=' . $json . ';</script>'
            . self::identifyScript($identify)
            . '<script src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" async></script>';
    }

    /**
     * @param array{url: string, token: string}|null $identify
     */
    private static function identifyScript(?array $identify): string
    {
        if (null === $identify || !preg_match('#^https?://#i', $identify['url'])) {
            return '';
        }
        $json = json_encode($identify, self::JSON_FLAGS);
        if (false === $json) {
            return '';
        }

        return '<script>(function(c){document.addEventListener("plunk:form-submitted",function(e){'
            . 'var d=e.detail||{};if(!d.email)return;var b=new FormData();b.append("email",d.email);b.append("token",c.token);'
            . 'fetch(c.url,{method:"POST",body:b,credentials:"same-origin",keepalive:true}).catch(function(){});'
            . '},{once:true});})(' . $json . ');</script>';
    }

    /**
     * Landing from a Plunk email link: the visitor already is a subscriber.
     */
    public static function arrivedFromEmail(array $query): bool
    {
        $source = $query['utm_source'] ?? '';

        return (is_string($source) && 'plunk' === strtolower($source)) || isset($query['pk_e']);
    }

    /**
     * Visitor known to the shop (logged in, guest checkout, or a `plunk_id`
     * cookie from an earlier email click) whose address is subscribed.
     */
    private static function knownSubscriber(\Context $context, ?\Customer $customer): bool
    {
        if ($customer && $customer->newsletter) {
            return true;
        }
        $email = IdentityService::email($context);

        return null !== $email && self::emailSubscribed($email, (int) ($context->shop->id ?? 0));
    }

    private static function emailSubscribed(string $email, int $idShop): bool
    {
        $db = \Db::getInstance();
        $shopFilter = $idShop ? ' AND `id_shop` = ' . $idShop : '';
        if ($db->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'customer` WHERE `email` = \'' . pSQL($email) . '\' AND `newsletter` = 1 AND `deleted` = 0' . $shopFilter)) {
            return true;
        }

        return $db->executeS('SHOW TABLES LIKE \'' . _DB_PREFIX_ . 'emailsubscription\'')
            && $db->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'emailsubscription` WHERE `email` = \'' . pSQL($email) . '\' AND `active` = 1' . $shopFilter);
    }

    private static function hasValidOrder(int $idCustomer): bool
    {
        return (bool) \Db::getInstance()->getValue(
            'SELECT `id_order` FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_customer` = ' . $idCustomer . ' AND `valid` = 1'
        );
    }
}
