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

        return self::render($apiUrl, [
            'key' => $publicKey,
            'locale' => LocaleMapper::forLang($idLang),
            'subscribed' => self::arrivedFromEmail($_GET) || self::knownSubscriber($context, $loggedIn ? $customer : null),
            'customer' => $loggedIn && self::hasValidOrder((int) $customer->id),
        ], self::identifyConfig($context));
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
        if (null !== IdentityService::emailFromCookie()) {
            return true;
        }
        $email = IdentityService::email($context);
        if (null === $email) {
            return false;
        }
        $db = \Db::getInstance();
        $idShop = (int) ($context->shop->id ?? 0);
        $shopFilter = $idShop ? ' AND `id_shop` = ' . $idShop : '';
        if ($db->getValue('SELECT 1 FROM `' . _DB_PREFIX_ . 'customer` WHERE `email` = \'' . pSQL($email) . '\' AND `newsletter` = 1' . $shopFilter)) {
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
