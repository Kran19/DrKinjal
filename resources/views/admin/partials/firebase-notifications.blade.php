@if (request()->is('admin/*') && !request()->is('admin/login') && Auth::guard('admin')->check())
@php
    $firebaseWebConfig = [
        'apiKey' => config('firebase.api_key'),
        'authDomain' => config('firebase.auth_domain'),
        'projectId' => config('firebase.project_id'),
        'storageBucket' => config('firebase.storage_bucket'),
        'messagingSenderId' => config('firebase.messaging_sender_id'),
        'appId' => config('firebase.app_id'),
    ];
@endphp
<script src="https://www.gstatic.com/firebasejs/10.12.2/firebase-app-compat.js"></script>
<script src="https://www.gstatic.com/firebasejs/10.12.2/firebase-messaging-compat.js"></script>
<script>
(function () {
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const LIST_URL = @json(route('admin.notifications.list'));
    const SAVE_TOKEN_URL = @json(route('admin.notifications.fcm-token'));
    const MARK_ALL_URL = @json(route('admin.notifications.mark-all-read'));
    const READ_URL_TEMPLATE = @json(url('/admin/notifications/__ID__/read'));
    const SW_URL = @json(route('firebase.sw'));
    const VAPID_KEY = @json(config('firebase.vapid_key'));
    const FIREBASE_CONFIG = @json($firebaseWebConfig);

    const isFirebaseConfigured = Boolean(
        FIREBASE_CONFIG.apiKey &&
        FIREBASE_CONFIG.projectId &&
        FIREBASE_CONFIG.messagingSenderId &&
        FIREBASE_CONFIG.appId &&
        VAPID_KEY
    );

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text ?? '';
        return div.innerHTML;
    }

    function updateBadge(count) {
        const badge = document.getElementById('adminNotifBadge');
        if (!badge) return;
        if (count > 0) {
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.classList.remove('hidden');
        } else {
            badge.textContent = '0';
            badge.classList.add('hidden');
        }
    }

    function renderDropdown(notifications, unreadCount) {
        updateBadge(unreadCount);
        const listEl = document.getElementById('adminNotifDropdownList');
        if (!listEl) return;

        if (!notifications || notifications.length === 0) {
            listEl.innerHTML = `
                <div class="px-4 py-8 text-center text-stone-400 text-sm">
                    <i class="far fa-bell-slash text-2xl mb-2 block"></i>
                    No notifications yet
                </div>
            `;
            return;
        }

        listEl.innerHTML = notifications.map(function (item) {
            const unreadClass = item.is_read ? 'bg-white' : 'bg-sky-50/70';
            const dot = item.is_read ? '' : '<span class="w-2 h-2 rounded-full bg-sky-500 flex-shrink-0 mt-1.5"></span>';
            const iconClass = item.category === 'orders'
                ? 'fa-shopping-bag text-emerald-600 bg-emerald-100'
                : 'fa-bell text-sky-600 bg-sky-100';

            return `
                <a href="${escapeHtml(item.url)}"
                   data-notif-id="${item.id}"
                   data-is-read="${item.is_read ? '1' : '0'}"
                   class="admin-notif-dropdown-item flex items-start gap-3 px-4 py-3 border-b border-stone-100 hover:bg-stone-50 transition-colors ${unreadClass}">
                    <div class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 ${iconClass}">
                        <i class="fas ${iconClass.split(' ')[0]} text-xs"></i>
                    </div>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-start justify-between gap-2">
                            <p class="text-sm font-semibold text-stone-800 truncate">${escapeHtml(item.subject)}</p>
                            ${dot}
                        </div>
                        <p class="text-xs text-stone-600 mt-0.5 line-clamp-2">${escapeHtml(item.content)}</p>
                        <span class="text-[11px] text-stone-400 mt-1 block">${escapeHtml(item.time_ago)}</span>
                    </div>
                </a>
            `;
        }).join('');
    }

    async function fetchAdminNotifications() {
        try {
            const res = await fetch(LIST_URL + '?limit=15', {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) return;
            const data = await res.json();
            if (data.success) {
                renderDropdown(data.notifications, data.unread_count);
            }
        } catch (err) {
            console.warn('Failed to load admin notifications:', err);
        }
    }

    window.refreshAdminNotifications = fetchAdminNotifications;

    async function registerFcmToken(requestPermissionIfDefault) {
        if (!isFirebaseConfigured) return;
        if (!('Notification' in window) || !('serviceWorker' in navigator)) return;

        let permission = Notification.permission;
        if (permission === 'default' && requestPermissionIfDefault) {
            permission = await Notification.requestPermission();
        }

        const enableBtn = document.getElementById('enableFirebasePushBtn');
        if (enableBtn) {
            if (permission === 'granted') {
                enableBtn.classList.add('hidden');
            } else if (permission === 'default') {
                enableBtn.classList.remove('hidden');
            }
        }

        if (permission !== 'granted') return;

        try {
            if (!firebase.apps.length) {
                firebase.initializeApp(FIREBASE_CONFIG);
            }
            const messaging = firebase.messaging();
            const registration = await navigator.serviceWorker.register(SW_URL, { scope: '/' });

            const token = await messaging.getToken({
                vapidKey: VAPID_KEY,
                serviceWorkerRegistration: registration,
            });

            if (token) {
                await fetch(SAVE_TOKEN_URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': CSRF_TOKEN,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        token: token,
                        device_info: navigator.userAgent.substring(0, 250),
                    }),
                });
            }

            if (!window.__adminFirebaseListenerBound) {
                window.__adminFirebaseListenerBound = true;
                messaging.onMessage(function (payload) {
                    const title = payload.notification?.title || payload.data?.title || 'New Order Notification';
                    const body = payload.notification?.body || payload.data?.body || '';
                    const url = payload.data?.url || '';

                    if (typeof toastr !== 'undefined') {
                        toastr.info(escapeHtml(body), escapeHtml(title), {
                            timeOut: 8000,
                            closeButton: true,
                            progressBar: true,
                            onclick: function () {
                                if (url) window.location.href = url;
                            },
                        });
                    }

                    fetchAdminNotifications();
                    window.dispatchEvent(new CustomEvent('admin:notification-received', { detail: payload }));
                });
            }
        } catch (err) {
            console.warn('Firebase messaging setup failed:', err);
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        // 1. Immediately load all notifications whenever admin panel is opened
        fetchAdminNotifications();

        // 2. Toggle bell dropdown
        const toggleBtn = document.getElementById('adminNotifToggle');
        const dropdown = document.getElementById('adminNotifDropdown');
        if (toggleBtn && dropdown) {
            toggleBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                dropdown.classList.toggle('hidden');
                if (!dropdown.classList.contains('hidden')) {
                    fetchAdminNotifications();
                }
            });

            document.addEventListener('click', function (e) {
                if (!dropdown.contains(e.target) && !toggleBtn.contains(e.target)) {
                    dropdown.classList.add('hidden');
                }
            });
        }

        // 3. Mark single notification read when clicked from dropdown
        document.addEventListener('click', function (e) {
            const link = e.target.closest('.admin-notif-dropdown-item');
            if (!link) return;
            const id = link.getAttribute('data-notif-id');
            const isRead = link.getAttribute('data-is-read') === '1';
            if (id && !isRead) {
                fetch(READ_URL_TEMPLATE.replace('__ID__', id), {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': CSRF_TOKEN,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    keepalive: true,
                }).catch(function () {});
            }
        });

        // 4. Mark all read from dropdown
        const markAllBtn = document.getElementById('adminNotifMarkAllBtn');
        if (markAllBtn) {
            markAllBtn.addEventListener('click', async function (e) {
                e.preventDefault();
                e.stopPropagation();
                try {
                    await fetch(MARK_ALL_URL, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': CSRF_TOKEN,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        credentials: 'same-origin',
                    });
                    fetchAdminNotifications();
                } catch (err) {
                    console.warn(err);
                }
            });
        }

        // 5. Enable browser push button
        const enableBtn = document.getElementById('enableFirebasePushBtn');
        if (enableBtn) {
            enableBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                registerFcmToken(true);
            });
        }

        // 6. Auto-initialize Firebase Messaging (auto-registers if permission already granted, or shows Enable button)
        registerFcmToken(false);

        // 7. Periodic fallback refresh every 60s
        setInterval(fetchAdminNotifications, 60000);
    });
})();
</script>
@endif
