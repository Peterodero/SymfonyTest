<?php

namespace App\Service;

use Twilio\Exceptions\TwilioException;
use Twilio\Rest\Client;

/**
 * TwilioService — Wrapper around Twilio SDK for SMS sending.
 * Equivalent to services/twilioService.js in the Node app.
 */
class TwilioService
{
    private Client $twilio;
    private string $fromNumber;

    public function __construct(string $twilioAccountSid, string $twilioAuthToken, string $fromNumber)
    {
        $this->twilio     = new Client($twilioAccountSid, $twilioAuthToken);
        $this->fromNumber = $fromNumber;
    }

    /**
     * Send an OTP via SMS.
     *
     * @param string $phoneNumber E164 format: +254712345678
     * @param string $code       6-digit OTP
     * @param string $purpose    'registration', 'password_reset', 'login'
     *
     * @return array{success: bool, messageId?: string, error?: string}
     */
    public function sendOtp(string $phoneNumber, string $code, string $purpose = 'registration'): array
    {
        try {
            $messageMap = [
                'registration'  => "Your AfyaBridge registration OTP is: {$code}. Valid for 5 minutes.",
                'password_reset'=> "Your password reset code is: {$code}. Valid for 5 minutes.",
                'login'         => "Your login OTP is: {$code}. Valid for 5 minutes.",
            ];

            $body = $messageMap[$purpose] ?? $messageMap['registration'];

            $message = $this->twilio->messages->create(
                $phoneNumber,
                ['from' => $this->fromNumber],
                $body
            );

            return [
                'success'   => true,
                'messageId' => $message->sid,
            ];
        } catch (TwilioException $e) {
            return [
                'success' => false,
                'error'   => 'Failed to send OTP: ' . $e->getMessage(),
            ];
        }
    }
}
