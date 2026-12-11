<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\AdminFcmToken;
use App\Models\Notification;
use App\Models\Order;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FirebaseService
{
    /**
     * Check if the Web SDK config is filled in .env
     */
    public function isWebConfigured(): bool
    {
        return !empty(config('firebase.api_key'))
            && !empty(config('firebase.project_id'))
            && !empty(config('firebase.messaging_sender_id'))
            && !empty(config('firebase.app_id'))
            && !empty(config('firebase.vapid_key'));
    }

    /**
     * Resolve the service account JSON file path
     */
    public function getCredentialsPath(): string
    {
        $path = config('firebase.credentials', storage_path('app/firebase/service-account.json'));

        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
            return $path;
        }

        return base_path($path);
    }

    /**
     * Check if the server-side service account JSON exists and is valid
     */
    public function isServerConfigured(): bool
    {
        $path = $this->getCredentialsPath();
        return is_file($path) && is_readable($path);
    }

    /**
     * Save a new-order notification for all active admins and push via Firebase FCM v1.
     */
    public function notifyAdminsNewOrder(Order $order): void
    {
        try {
            $order->loadMissing('customer');

            $shippingAddress = is_array($order->shipping_address) ? $order->shipping_address : [];
            $customerName = $order->customer?->name
                ?? ($shippingAddress['name'] ?? ($shippingAddress['full_name'] ?? 'Customer'));

            $amount = number_format((float) $order->grand_total, 2);
            $paymentMethod = strtoupper((string) ($order->payment_method ?? 'COD'));

            $title = "New Order #{$order->order_number}";
            $body = "₹{$amount} from {$customerName} ({$paymentMethod})";
            $orderUrl = route('admin.orders.view', $order->id);

            $payloadData = [
                'category' => 'orders',
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'grand_total' => (float) $order->grand_total,
                'payment_method' => $paymentMethod,
                'customer_name' => $customerName,
                'url' => $orderUrl,
            ];

            // 1. Store notification in database for every active admin
            $admins = Admin::where('status', 1)->get();
            foreach ($admins as $admin) {
                Notification::create([
                    'notifiable_type' => Admin::class,
                    'notifiable_id' => $admin->id,
                    'subject' => $title,
                    'content' => $body,
                    'type' => 'push',
                    'status' => 'sent',
                    'data' => $payloadData,
                    'sent_at' => now(),
                ]);
            }

            // 2. Send Firebase push notification to all registered admin tokens
            $tokens = AdminFcmToken::whereIn('admin_id', $admins->pluck('id'))
                ->pluck('token')
                ->unique()
                ->values()
                ->all();

            if (!empty($tokens)) {
                $this->sendToTokens($tokens, $title, $body, $payloadData);
            }
        } catch (\Throwable $e) {
            Log::error('Failed to send admin new order notification', [
                'order_id' => $order->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Send a test notification (stored in DB + pushed via Firebase if configured).
     */
    public function sendTestNotification(Admin $admin): array
    {
        $title = 'Test Order Notification';
        $body = 'Firebase admin notifications are working properly!';
        $url = route('admin.notifications.index');

        $payloadData = [
            'category' => 'system',
            'url' => $url,
        ];

        $notification = Notification::create([
            'notifiable_type' => Admin::class,
            'notifiable_id' => $admin->id,
            'subject' => $title,
            'content' => $body,
            'type' => 'push',
            'status' => 'sent',
            'data' => $payloadData,
            'sent_at' => now(),
        ]);

        $tokens = AdminFcmToken::where('admin_id', $admin->id)
            ->pluck('token')
            ->unique()
            ->values()
            ->all();

        $pushResult = [
            'sent' => 0,
            'failed' => 0,
            'message' => 'Saved to admin panel.',
        ];

        if (!$this->isServerConfigured()) {
            $pushResult['message'] = 'Saved to admin panel. Add your Firebase service-account.json to enable browser push delivery.';
        } elseif (empty($tokens)) {
            $pushResult['message'] = 'Saved to admin panel. Allow browser notifications in the admin panel to register this device for Firebase push.';
        } else {
            $pushResult = $this->sendToTokens($tokens, $title, $body, $payloadData);
        }

        return [
            'notification' => $notification,
            'push' => $pushResult,
        ];
    }

    /**
     * Send an FCM HTTP v1 push message to one or more device tokens.
     */
    public function sendToTokens(array $tokens, string $title, string $body, array $data = []): array
    {
        $sent = 0;
        $failed = 0;

        if (!$this->isServerConfigured()) {
            Log::info('Firebase service account not configured; skipping FCM push.');
            return ['sent' => 0, 'failed' => 0, 'message' => 'Firebase credentials not configured'];
        }

        $credentials = $this->loadCredentials();
        if (!$credentials) {
            return ['sent' => 0, 'failed' => count($tokens), 'message' => 'Invalid Firebase service account JSON'];
        }

        $projectId = config('firebase.project_id') ?: ($credentials['project_id'] ?? '');
        if (empty($projectId)) {
            return ['sent' => 0, 'failed' => count($tokens), 'message' => 'Firebase project_id missing'];
        }

        $accessToken = $this->getAccessToken($credentials);
        if (!$accessToken) {
            return ['sent' => 0, 'failed' => count($tokens), 'message' => 'Failed to obtain Firebase OAuth2 access token'];
        }

        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        $stringData = [];
        foreach ($data as $key => $value) {
            $stringData[(string) $key] = is_scalar($value) ? (string) $value : json_encode($value);
        }
        $stringData['title'] = $title;
        $stringData['body'] = $body;

        $clickUrl = $stringData['url'] ?? url('/admin/notifications');

        foreach ($tokens as $token) {
            try {
                $response = Http::withToken($accessToken)
                    ->timeout(10)
                    ->post($endpoint, [
                        'message' => [
                            'token' => $token,
                            'notification' => [
                                'title' => $title,
                                'body' => $body,
                            ],
                            'data' => $stringData,
                            'webpush' => [
                                'notification' => [
                                    'title' => $title,
                                    'body' => $body,
                                    'icon' => asset('storage/assets/images/logo.png'),
                                ],
                                'fcm_options' => [
                                    'link' => $clickUrl,
                                ],
                            ],
                        ],
                    ]);

                if ($response->successful()) {
                    $sent++;
                    AdminFcmToken::where('token', $token)->update(['last_used_at' => now()]);
                } else {
                    $failed++;
                    $errorBody = $response->json();
                    $errorCode = $errorBody['error']['details'][0]['errorCode']
                        ?? $errorBody['error']['status']
                        ?? null;

                    Log::warning('FCM push failed for token', [
                        'status' => $response->status(),
                        'error' => $errorBody,
                    ]);

                    // Remove stale/unregistered tokens automatically
                    if (in_array($errorCode, ['UNREGISTERED', 'INVALID_ARGUMENT', 'NOT_FOUND'], true)) {
                        AdminFcmToken::where('token', $token)->delete();
                    }
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::error('FCM push exception', ['error' => $e->getMessage()]);
            }
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'message' => "Push sent to {$sent} device(s)" . ($failed > 0 ? ", {$failed} failed." : '.'),
        ];
    }

    /**
     * Load and decode the Firebase service account JSON file.
     */
    private function loadCredentials(): ?array
    {
        $path = $this->getCredentialsPath();
        if (!is_file($path)) {
            return null;
        }

        $decoded = json_decode(file_get_contents($path), true);
        if (!is_array($decoded) || empty($decoded['client_email']) || empty($decoded['private_key'])) {
            Log::error('Invalid Firebase service account JSON', ['path' => $path]);
            return null;
        }

        return $decoded;
    }

    /**
     * Generate a short-lived Google OAuth2 access token using the service account private key.
     */
    private function getAccessToken(array $credentials): ?string
    {
        $cacheKey = 'firebase_fcm_access_token_' . md5($credentials['client_email']);

        return Cache::remember($cacheKey, now()->addMinutes(50), function () use ($credentials) {
            $now = time();
            $header = $this->base64UrlEncode(json_encode([
                'alg' => 'RS256',
                'typ' => 'JWT',
            ]));

            $claims = $this->base64UrlEncode(json_encode([
                'iss' => $credentials['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => $credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            $signingInput = "{$header}.{$claims}";
            $signature = '';

            $signed = openssl_sign($signingInput, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256);
            if (!$signed) {
                Log::error('Failed to sign Firebase JWT with OpenSSL');
                return null;
            }

            $jwt = $signingInput . '.' . $this->base64UrlEncode($signature);

            $response = Http::asForm()
                ->timeout(10)
                ->post($credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);

            if (!$response->successful()) {
                Log::error('Failed to fetch Firebase OAuth2 token', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return null;
            }

            return $response->json('access_token');
        });
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
