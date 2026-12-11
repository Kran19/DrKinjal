<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminFcmToken;
use App\Models\Notification;
use App\Services\FirebaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function __construct(
        protected FirebaseService $firebaseService
    ) {
    }

    /**
     * Full Notifications page in Admin Panel
     */
    public function index()
    {
        $admin = Auth::guard('admin')->user();

        $notifications = Notification::where('notifiable_type', Admin::class)
            ->where('notifiable_id', $admin->id)
            ->latest()
            ->limit(100)
            ->get();

        $unreadCount = $notifications->whereNull('read_at')->count();

        return view('admin.notifications.index', [
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
            'firebaseWebConfigured' => $this->firebaseService->isWebConfigured(),
            'firebaseServerConfigured' => $this->firebaseService->isServerConfigured(),
            'deviceTokenCount' => AdminFcmToken::where('admin_id', $admin->id)->count(),
        ]);
    }

    /**
     * JSON endpoint for Admin Header bell dropdown & live refresh
     */
    public function list(Request $request): JsonResponse
    {
        $admin = Auth::guard('admin')->user();
        $limit = min((int) $request->query('limit', 15), 50);

        $query = Notification::where('notifiable_type', Admin::class)
            ->where('notifiable_id', $admin->id);

        $unreadCount = (clone $query)->whereNull('read_at')->count();

        $items = $query->latest()
            ->limit($limit)
            ->get()
            ->map(function (Notification $n) {
                $data = is_array($n->data) ? $n->data : [];
                return [
                    'id' => $n->id,
                    'subject' => $n->subject,
                    'content' => $n->content,
                    'category' => $data['category'] ?? 'orders',
                    'order_id' => $data['order_id'] ?? null,
                    'order_number' => $data['order_number'] ?? null,
                    'url' => $data['url'] ?? route('admin.notifications.index'),
                    'is_read' => !is_null($n->read_at),
                    'read_at' => $n->read_at?->toIso8601String(),
                    'created_at' => $n->created_at?->toIso8601String(),
                    'time_ago' => $n->created_at?->diffForHumans() ?? 'Just now',
                ];
            });

        return response()->json([
            'success' => true,
            'unread_count' => $unreadCount,
            'notifications' => $items,
        ]);
    }

    /**
     * Save or refresh the logged-in admin's Firebase browser FCM token
     */
    public function saveToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => 'required|string|max:500',
            'device_info' => 'nullable|string|max:255',
        ]);

        $admin = Auth::guard('admin')->user();

        AdminFcmToken::updateOrCreate(
            ['token' => $validated['token']],
            [
                'admin_id' => $admin->id,
                'device_info' => $validated['device_info'] ?? substr((string) $request->userAgent(), 0, 250),
                'last_used_at' => now(),
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Firebase notification token registered.',
        ]);
    }

    /**
     * Mark a single notification as read
     */
    public function markAsRead(int $id): JsonResponse
    {
        $admin = Auth::guard('admin')->user();

        $notification = Notification::where('notifiable_type', Admin::class)
            ->where('notifiable_id', $admin->id)
            ->findOrFail($id);

        if (is_null($notification->read_at)) {
            $notification->update([
                'read_at' => now(),
                'status' => 'read',
            ]);
        }

        return response()->json([
            'success' => true,
            'unread_count' => Notification::where('notifiable_type', Admin::class)
                ->where('notifiable_id', $admin->id)
                ->whereNull('read_at')
                ->count(),
        ]);
    }

    /**
     * Mark all notifications as read for current admin
     */
    public function markAllRead(): JsonResponse
    {
        $admin = Auth::guard('admin')->user();

        Notification::where('notifiable_type', Admin::class)
            ->where('notifiable_id', $admin->id)
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
                'status' => 'read',
            ]);

        return response()->json([
            'success' => true,
            'unread_count' => 0,
        ]);
    }

    /**
     * Delete a single notification
     */
    public function destroy(int $id): JsonResponse
    {
        $admin = Auth::guard('admin')->user();

        Notification::where('notifiable_type', Admin::class)
            ->where('notifiable_id', $admin->id)
            ->where('id', $id)
            ->delete();

        return response()->json([
            'success' => true,
            'unread_count' => Notification::where('notifiable_type', Admin::class)
                ->where('notifiable_id', $admin->id)
                ->whereNull('read_at')
                ->count(),
        ]);
    }

    /**
     * Clear all notifications for current admin
     */
    public function clearAll(): JsonResponse
    {
        $admin = Auth::guard('admin')->user();

        Notification::where('notifiable_type', Admin::class)
            ->where('notifiable_id', $admin->id)
            ->delete();

        return response()->json([
            'success' => true,
            'unread_count' => 0,
        ]);
    }

    /**
     * Send a test notification (in-app + Firebase push)
     */
    public function sendTest(): JsonResponse
    {
        $admin = Auth::guard('admin')->user();
        $result = $this->firebaseService->sendTestNotification($admin);

        return response()->json([
            'success' => true,
            'message' => $result['push']['message'] ?? 'Test notification sent.',
            'push' => $result['push'],
        ]);
    }

    /**
     * Serve the Firebase Cloud Messaging Service Worker dynamically with .env config
     */
    public function serviceWorker(): Response
    {
        $firebaseConfig = json_encode([
            'apiKey' => config('firebase.api_key'),
            'authDomain' => config('firebase.auth_domain'),
            'projectId' => config('firebase.project_id'),
            'storageBucket' => config('firebase.storage_bucket'),
            'messagingSenderId' => config('firebase.messaging_sender_id'),
            'appId' => config('firebase.app_id'),
        ]);

        $defaultUrl = url('/admin/notifications');
        $iconUrl = asset('storage/assets/images/logo.png');

        $js = <<<JS
importScripts('https://www.gstatic.com/firebasejs/10.12.2/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.12.2/firebase-messaging-compat.js');

const firebaseConfig = {$firebaseConfig};

if (firebaseConfig.apiKey && firebaseConfig.projectId && firebaseConfig.messagingSenderId && firebaseConfig.appId) {
    firebase.initializeApp(firebaseConfig);
    const messaging = firebase.messaging();

    messaging.onBackgroundMessage(function (payload) {
        const title = payload.notification?.title || payload.data?.title || 'New Order Notification';
        const body = payload.notification?.body || payload.data?.body || 'You have a new notification in Dr Kinjal Admin.';
        const url = payload.data?.url || '{$defaultUrl}';

        self.registration.showNotification(title, {
            body: body,
            icon: '{$iconUrl}',
            data: { url: url },
        });
    });
}

self.addEventListener('notificationclick', function (event) {
    event.notification.close();
    const targetUrl = event.notification.data?.url || '{$defaultUrl}';

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clientList) {
            for (const client of clientList) {
                if (client.url === targetUrl && 'focus' in client) {
                    return client.focus();
                }
            }
            if (clients.openWindow) {
                return clients.openWindow(targetUrl);
            }
        })
    );
});
JS;

        return response($js, 200)
            ->header('Content-Type', 'application/javascript; charset=utf-8')
            ->header('Service-Worker-Allowed', '/')
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate');
    }
}
