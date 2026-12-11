<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Firebase Service Account Credentials (for FCM HTTP v1 API)
    |--------------------------------------------------------------------------
    |
    | Path to your Firebase service account JSON file downloaded from:
    | Firebase Console -> Project Settings -> Service Accounts -> Generate new private key
    |
    */
    'credentials' => env('FIREBASE_CREDENTIALS', storage_path('app/firebase/service-account.json')),

    /*
    |--------------------------------------------------------------------------
    | Firebase Web SDK Configuration (for Admin Panel Push Notifications)
    |--------------------------------------------------------------------------
    |
    | Found in Firebase Console -> Project Settings -> General -> Your apps (Web)
    | VAPID Key is in Project Settings -> Cloud Messaging -> Web Push certificates
    |
    */
    'project_id' => env('FIREBASE_PROJECT_ID', ''),
    'api_key' => env('FIREBASE_API_KEY', ''),
    'auth_domain' => env('FIREBASE_AUTH_DOMAIN', ''),
    'storage_bucket' => env('FIREBASE_STORAGE_BUCKET', ''),
    'messaging_sender_id' => env('FIREBASE_MESSAGING_SENDER_ID', ''),
    'app_id' => env('FIREBASE_APP_ID', ''),
    'vapid_key' => env('FIREBASE_VAPID_KEY', ''),
];
