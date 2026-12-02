<?php

namespace PlunkConnect\Service;

/**
 * PS 9 Product::getPriceStatic() dies when the context has neither a cart
 * nor an employee, which is the case for console commands (outbox worker,
 * catalog sync). An empty cart is enough for catalog prices.
 *
 * Front office: FrontController::init() saves the visitor's cart (hooks
 * actionCartSave / actionObjectCartUpdateAfter) before it assigns the cart to
 * the context, so pricing that cart there needs forCart().
 */
final class PriceContext
{
    public static function ensure(): void
    {
        $context = \Context::getContext();
        /** @var \Cart|null $current */
        $current = $context->cart;
        if (null !== $current || isset($context->employee)) {
            return;
        }
        $cart = new \Cart();
        $cart->id_shop = (int) ($context->shop->id ?? 0);
        $cart->id_currency = (int) ($context->currency->id ?? \Configuration::get('PS_CURRENCY_DEFAULT'));
        $cart->id_lang = (int) ($context->language->id ?? \Configuration::get('PS_LANG_DEFAULT'));
        $context->cart = $cart;
    }

    public static function forCart(\Cart $cart): void
    {
        $context = \Context::getContext();
        if (null !== $context->cart || isset($context->employee)) {
            return;
        }
        $context->cart = $cart;
    }
}
