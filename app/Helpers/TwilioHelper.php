<?php
namespace App\Helpers;

/**
 * Kept for older callers and plugins. SMS now goes through App\Helpers\SmsHelper and whichever gateway is active in
 * Settings > SMS Settings (Twilio, MSG91, Fast2SMS or 2Factor), not only Twilio.
 */
class TwilioHelper
{
    /** Sends now through the active gateway. */
    public static function sendSms($to, $message)
    {
        return SmsHelper::send((string) $to, (string) $message);
    }
}
