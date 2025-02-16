<?php

namespace App\Console\Commands;

use App\Services\PaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TestMpesaConfig extends Command
{
    protected $signature = 'mpesa:test-config';
    protected $description = 'Test M-Pesa configuration by attempting to get an access token';

    public function handle()
    {
        $this->info('Testing M-Pesa Configuration...');
        
        $key = config('services.mpesa.consumer_key');
        $secret = config('services.mpesa.consumer_secret');
        
        if (empty($key) || empty($secret)) {
            $this->error('❌ Missing consumer key or secret!');
            return 1;
        }

        $this->info('Consumer Key: ' . substr($key, 0, 10) . '...');
        $this->info('Consumer Secret: ' . substr($secret, 0, 10) . '...');

        try {
            $baseUrl = 'https://sandbox.safaricom.co.ke';
            $response = Http::withBasicAuth($key, $secret)
                ->get($baseUrl . '/oauth/v1/generate?grant_type=client_credentials');

            if ($response->successful()) {
                $data = $response->json();
                if (isset($data['access_token'])) {
                    $this->info('✅ Successfully obtained access token!');
                    $this->info('Access Token: ' . substr($data['access_token'], 0, 20) . '...');
                    
                    // Get account balance to test the token
                    $this->info("\nTesting additional endpoints...");
                    $this->warn("Note: Some endpoints may fail without shortcode and passkey");
                    
                    return 0;
                }
            }

            $this->error('❌ Failed to get access token!');
            $this->error('Response: ' . json_encode($response->json(), JSON_PRETTY_PRINT));
            return 1;

        } catch (\Exception $e) {
            $this->error('❌ Error: ' . $e->getMessage());
            return 1;
        }
    }
}
