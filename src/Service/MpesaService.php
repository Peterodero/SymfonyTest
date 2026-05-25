<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * MpesaService — Integration with Safaricom M-Pesa STK Push.
 * Equivalent to services/mpesaService.js in the Node app.
 * For production, this would make actual API calls to M-Pesa.
 */
class MpesaService
{
    private string $consumerKey;
    private string $consumerSecret;
    private string $businessShortCode;
    private string $callbackUrl;
    private HttpClientInterface $httpClient;

    public function __construct(
        string $consumerKey,
        string $consumerSecret,
        string $businessShortCode,
        string $callbackUrl,
        HttpClientInterface $httpClient
    ) {
        $this->consumerKey       = $consumerKey;
        $this->consumerSecret    = $consumerSecret;
        $this->businessShortCode = $businessShortCode;
        $this->callbackUrl       = $callbackUrl;
        $this->httpClient        = $httpClient;
    }

    /**
     * Initiate STK Push for payment.
     *
     * @param string $phoneNumber  Phone in format 254712345678
     * @param float  $amount       Amount in KES
     * @param string $reference    Transaction reference
     * @param string $description  Payment description
     *
     * @return array{success: bool, checkoutRequestID?: string, error?: string}
     */
    public function initiateStk(string $phoneNumber, float $amount, string $reference, string $description): array
    {
        try {
            // Get access token
            $token = $this->getAccessToken();
            if (!$token) {
                return ['success' => false, 'error' => 'Failed to get M-Pesa access token'];
            }

            // Format timestamp
            $timestamp = date('YmdHis');
            $password  = base64_encode($this->businessShortCode . '51413b341e4f900434e1189f8ac625058474cd4287c53e18fbf50f75d5026b16' . $timestamp);

            // Prepare request
            $response = $this->httpClient->request('POST', 'https://api.safaricom.co.ke/mpesa/stkpush/v1/processrequest', [
                'headers' => [
                    'Authorization' => "Bearer {$token}",
                    'Content-Type'  => 'application/json',
                ],
                'json' => [
                    'BusinessShortCode' => $this->businessShortCode,
                    'Password'          => $password,
                    'Timestamp'         => $timestamp,
                    'TransactionType'   => 'CustomerPayBillOnline',
                    'Amount'            => (int) $amount,
                    'PartyA'            => $phoneNumber,
                    'PartyB'            => $this->businessShortCode,
                    'PhoneNumber'       => $phoneNumber,
                    'CallBackURL'       => $this->callbackUrl,
                    'AccountReference'  => $reference,
                    'TransactionDesc'   => $description,
                ],
            ]);

            $data = $response->toArray();

            if (($data['ResponseCode'] ?? null) === '0') {
                return [
                    'success'           => true,
                    'checkoutRequestID' => $data['CheckoutRequestID'] ?? null,
                ];
            }

            return [
                'success' => false,
                'error'   => $data['ResponseDescription'] ?? 'M-Pesa STK push failed',
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error'   => 'STK push error: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Validate M-Pesa callback signature.
     *
     * @param array $payload Webhook payload from M-Pesa
     *
     * @return bool
     */
    public function validateCallback(array $payload): bool
    {
        // M-Pesa sends a signature header for verification.
        // Implementation details depend on M-Pesa's exact signature method.
        // For now, basic validation:
        return isset($payload['Body']['stkCallback']['CheckoutRequestID'])
            && isset($payload['Body']['stkCallback']['ResultCode']);
    }

    /**
     * Get OAuth access token from M-Pesa.
     *
     * @return ?string
     */
    private function getAccessToken(): ?string
    {
        try {
            $auth = base64_encode("{$this->consumerKey}:{$this->consumerSecret}");
            $response = $this->httpClient->request('GET', 'https://api.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials', [
                'headers' => [
                    'Authorization' => "Basic {$auth}",
                ],
            ]);

            $data = $response->toArray();
            return $data['access_token'] ?? null;
        } catch (\Throwable) {
            return null;
        }
    }
}
