<?php

namespace App\Helpers\Sms;

/**
 * One SMS gateway. Implementations read their own credentials from the settings table and never throw: a
 * misconfigured gateway returns false and logs, so it can never break an order, a payment callback or a login.
 */
interface SmsDriverInterface
{
    /**
     * @param string $to      Recipient with country code, e.g. +919876543210.
     * @param string $message Rendered text (used by plain-text gateways).
     * @param array  $context ['template_id' => ?string, 'vars' => array] for DLT gateways (MSG91, Fast2SMS, 2Factor).
     */
    public function send(string $to, string $message, array $context = []): bool;
}
