<?php

/**
 * POST /module/plunkconnect/survey (token, form, fields)
 * Answer to a Plunk subscriber question form. The contact is the visitor the
 * shop has verified (logged-in customer or signed email-link cookie),
 * never an address from the request; one answer per form and contact.
 */
require_once dirname(__DIR__, 2) . '/autoload.php';

use PlunkConnect\Config;
use PlunkConnect\Outbox\Outbox;
use PlunkConnect\Service\ConsentService;
use PlunkConnect\Service\FormsService;
use PlunkConnect\Service\IdentityService;

class PlunkconnectSurveyModuleFrontController extends ModuleFrontController
{
    public function postProcess(): void
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '')) {
            $this->respond(405);
        }
        if (!Config::getBool(Config::FEAT_FORMS) || !Config::isConfigured() || '' === (string) Config::get(Config::SECRET_KEY)
            || IdentityService::isBot()
            || !ConsentService::marketingAllowed()) {
            $this->respond(204);
        }
        if (!IdentityService::verifyIdentifyNonce((string) Tools::getValue('token'))) {
            $this->respond(403);
        }
        $context = Context::getContext();
        $email = IdentityService::verifiedEmail($context);
        $formId = (string) Tools::getValue('form');
        if (null === $email || !preg_match('/^[0-9a-f-]{36}$/D', $formId)) {
            $this->respond(403);
        }
        $fields = FormsService::parseAnswer((string) Tools::getValue('fields'));
        if (!$fields) {
            $this->respond(400);
        }

        $dedupeKey = 'survey:' . $formId . ':' . hash('sha256', $email);
        if (Outbox::exists($dedupeKey, (int) $context->shop->id)) {
            $this->respond(204);
        }
        Outbox::enqueue('form.answer', ['form' => $formId, 'email' => $email, 'fields' => $fields], $dedupeKey);
        $this->respond(204);
    }

    private function respond(int $status): void
    {
        http_response_code($status);
        header('Cache-Control: no-store');
        exit;
    }
}
