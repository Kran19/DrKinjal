@extends('admin.layouts.master')

@section('title', 'Notifications')

@section('content')
<div class="max-w-7xl mx-auto">
    <!-- Header -->
    <div class="flex flex-wrap justify-between items-center gap-4 mb-6">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Notifications</h2>
            <p class="text-gray-600 mt-1">Real-time Firebase order alerts &amp; admin notification history</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <button id="sendTestNotif" type="button"
                class="px-4 py-2 bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 transition-colors text-sm font-medium">
                <i class="fas fa-paper-plane mr-2"></i> Send Test Notification
            </button>
            <button id="markAllRead" type="button"
                class="px-4 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition-colors text-sm font-medium">
                <i class="fas fa-check-double mr-2"></i> Mark All as Read
            </button>
            <button id="clearAll" type="button"
                class="px-4 py-2 bg-rose-600 text-white rounded-lg hover:bg-rose-700 transition-colors text-sm font-medium">
                <i class="fas fa-trash-alt mr-2"></i> Clear All
            </button>
        </div>
    </div>

    <!-- Firebase Status Banner -->
    <div class="mb-6 p-4 rounded-xl border {{ ($firebaseWebConfigured && $firebaseServerConfigured) ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-amber-50 border-amber-200 text-amber-900' }}">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <i class="fas {{ ($firebaseWebConfigured && $firebaseServerConfigured) ? 'fa-fire text-emerald-600' : 'fa-exclamation-circle text-amber-600' }} text-lg"></i>
                <div class="text-sm">
                    @if($firebaseWebConfigured && $firebaseServerConfigured)
                        <span class="font-semibold">Firebase Push Notifications Ready</span>
                        <span class="text-emerald-700 ml-1">({{ $deviceTokenCount }} registered device{{ $deviceTokenCount === 1 ? '' : 's' }})</span>
                    @else
                        <span class="font-semibold">Firebase Push Setup Pending:</span>
                        <span>
                            @if(!$firebaseWebConfigured) Add your `FIREBASE_*` keys in `.env`. @endif
                            @if(!$firebaseServerConfigured) Place your Firebase service account JSON at `storage/app/firebase/service-account.json`. @endif
                            In-app order notifications are already active.
                        </span>
                    @endif
                </div>
            </div>
            @if($firebaseWebConfigured)
                <button id="pageEnablePushBtn" type="button"
                    class="px-3 py-1.5 bg-white border border-emerald-300 text-emerald-700 rounded-lg text-xs font-semibold hover:bg-emerald-100 transition-colors">
                    <i class="fas fa-bell mr-1"></i> Enable Browser Push
                </button>
            @endif
        </div>
    </div>

    <!-- Filter Tabs -->
    <div class="mb-6 border-b border-gray-200">
        <nav class="-mb-px flex space-x-8">
            <button type="button" class="notification-tab active py-3 px-1 border-b-2 border-indigo-500 text-sm font-medium text-indigo-600" data-filter="all">
                All Notifications
            </button>
            <button type="button" class="notification-tab py-3 px-1 border-b-2 border-transparent text-sm font-medium text-gray-500 hover:text-gray-700 hover:border-gray-300" data-filter="unread">
                Unread <span id="unread-count" class="ml-2 bg-rose-500 text-white rounded-full px-2 py-0.5 text-xs">{{ $unreadCount }}</span>
            </button>
            <button type="button" class="notification-tab py-3 px-1 border-b-2 border-transparent text-sm font-medium text-gray-500 hover:text-gray-700 hover:border-gray-300" data-filter="orders">
                Orders
            </button>
            <button type="button" class="notification-tab py-3 px-1 border-b-2 border-transparent text-sm font-medium text-gray-500 hover:text-gray-700 hover:border-gray-300" data-filter="system">
                System
            </button>
        </nav>
    </div>

    <!-- Notifications List -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div id="notificationsList" class="divide-y divide-gray-200">
            @foreach($notifications as $notification)
                @php
                    $data = is_array($notification->data) ? $notification->data : [];
                    $category = $data['category'] ?? 'orders';
                    $isRead = !is_null($notification->read_at);
                    $targetUrl = $data['url'] ?? null;
                @endphp
                <div class="notification-item p-5 hover:bg-gray-50 transition-colors {{ $isRead ? 'bg-white' : 'bg-sky-50/50' }}"
                     data-id="{{ $notification->id }}"
                     data-type="{{ $category }}"
                     data-read="{{ $isRead ? 'true' : 'false' }}">
                    <div class="flex items-start gap-4">
                        <div class="flex-shrink-0">
                            @if($category === 'orders')
                                <div class="w-10 h-10 bg-gradient-to-r from-emerald-500 to-green-400 rounded-full flex items-center justify-center">
                                    <i class="fas fa-shopping-cart text-white"></i>
                                </div>
                            @else
                                <div class="w-10 h-10 bg-gradient-to-r from-blue-500 to-cyan-400 rounded-full flex items-center justify-center">
                                    <i class="fas fa-bell text-white"></i>
                                </div>
                            @endif
                        </div>

                        <div class="flex-1 min-w-0">
                            <div class="flex justify-between items-start gap-4">
                                <div>
                                    <h4 class="text-sm font-semibold text-gray-900">{{ $notification->subject }}</h4>
                                    <p class="mt-1 text-sm text-gray-600">{{ $notification->content }}</p>
                                    <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-gray-500">
                                        <span>
                                            <i class="far fa-clock mr-1"></i>
                                            {{ $notification->created_at?->diffForHumans() }}
                                        </span>
                                        @if($targetUrl && $category === 'orders')
                                            <a href="{{ $targetUrl }}"
                                               class="open-order-link text-indigo-600 hover:text-indigo-800 font-semibold"
                                               data-id="{{ $notification->id }}">
                                                View Order <i class="fas fa-external-link-alt ml-1"></i>
                                            </a>
                                        @endif
                                    </div>
                                </div>

                                <div class="flex items-center space-x-2 flex-shrink-0">
                                    @if(!$isRead)
                                        <span class="unread-pill inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800">
                                            New
                                        </span>
                                    @endif
                                    <button type="button"
                                            class="mark-read-btn p-1.5 rounded-lg {{ $isRead ? 'text-indigo-600' : 'text-gray-400 hover:text-indigo-600' }}"
                                            title="{{ $isRead ? 'Read' : 'Mark as read' }}">
                                        <i class="{{ $isRead ? 'fas fa-check-circle' : 'far fa-circle' }}"></i>
                                    </button>
                                    <button type="button"
                                            class="delete-notif-btn p-1.5 rounded-lg text-gray-400 hover:text-rose-600"
                                            title="Delete">
                                        <i class="far fa-trash-alt"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <!-- Empty State -->
        <div id="empty-notifications" class="{{ $notifications->isEmpty() ? '' : 'hidden' }} p-12 text-center">
            <div class="mx-auto w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mb-4">
                <i class="fas fa-bell-slash text-gray-400 text-3xl"></i>
            </div>
            <h3 class="text-lg font-medium text-gray-900 mb-1">No notifications</h3>
            <p class="text-gray-500 text-sm">New customer orders and system alerts will appear here automatically.</p>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
    const CSRF_TOKEN = $('meta[name="csrf-token"]').attr('content');
    const READ_URL_TEMPLATE = @json(url('/admin/notifications/__ID__/read'));
    const DELETE_URL_TEMPLATE = @json(url('/admin/notifications/__ID__'));
    const MARK_ALL_URL = @json(route('admin.notifications.mark-all-read'));
    const CLEAR_ALL_URL = @json(route('admin.notifications.clear-all'));
    const TEST_URL = @json(route('admin.notifications.test'));

    let currentFilter = 'all';

    function updateEmptyAndCount() {
        const unreadCount = $('.notification-item[data-read="false"]').length;
        $('#unread-count').text(unreadCount);

        const visibleCount = $('.notification-item:visible').length;
        if (visibleCount === 0) {
            $('#empty-notifications').removeClass('hidden').show();
        } else {
            $('#empty-notifications').addClass('hidden').hide();
        }

        if (typeof window.refreshAdminNotifications === 'function') {
            window.refreshAdminNotifications();
        }
    }

    function filterNotifications() {
        $('.notification-item').each(function () {
            const type = $(this).data('type');
            const isRead = $(this).attr('data-read') === 'true';

            let show = true;
            if (currentFilter === 'unread') {
                show = !isRead;
            } else if (currentFilter === 'system' || currentFilter === 'orders') {
                show = type === currentFilter;
            }

            $(this).toggle(show);
        });

        updateEmptyAndCount();
    }

    $('.notification-tab').on('click', function () {
        currentFilter = $(this).data('filter');
        $('.notification-tab')
            .removeClass('active border-indigo-500 text-indigo-600')
            .addClass('border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300');
        $(this)
            .addClass('active border-indigo-500 text-indigo-600')
            .removeClass('border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300');

        filterNotifications();
    });

    // Mark single as read
    $(document).on('click', '.mark-read-btn', function (e) {
        e.stopPropagation();
        const item = $(this).closest('.notification-item');
        const id = item.data('id');
        if (item.attr('data-read') === 'true') return;

        $.ajax({
            url: READ_URL_TEMPLATE.replace('__ID__', id),
            type: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF_TOKEN },
            success: function () {
                item.attr('data-read', 'true').removeClass('bg-sky-50/50').addClass('bg-white');
                item.find('.unread-pill').remove();
                item.find('.mark-read-btn').html('<i class="fas fa-check-circle"></i>').addClass('text-indigo-600');
                filterNotifications();
            }
        });
    });

    // Also mark read when clicking View Order
    $(document).on('click', '.open-order-link', function () {
        const id = $(this).data('id');
        fetch(READ_URL_TEMPLATE.replace('__ID__', id), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' },
            keepalive: true
        }).catch(function () {});
    });

    // Delete single notification
    $(document).on('click', '.delete-notif-btn', function (e) {
        e.stopPropagation();
        const item = $(this).closest('.notification-item');
        const id = item.data('id');

        $.ajax({
            url: DELETE_URL_TEMPLATE.replace('__ID__', id),
            type: 'DELETE',
            headers: { 'X-CSRF-TOKEN': CSRF_TOKEN },
            success: function () {
                item.remove();
                updateEmptyAndCount();
                toastr.success('Notification deleted');
            }
        });
    });

    // Mark all as read
    $('#markAllRead').on('click', function () {
        $.ajax({
            url: MARK_ALL_URL,
            type: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF_TOKEN },
            success: function () {
                $('.notification-item').each(function () {
                    $(this).attr('data-read', 'true').removeClass('bg-sky-50/50').addClass('bg-white');
                    $(this).find('.unread-pill').remove();
                    $(this).find('.mark-read-btn').html('<i class="fas fa-check-circle"></i>').addClass('text-indigo-600');
                });
                filterNotifications();
                toastr.success('All notifications marked as read');
            }
        });
    });

    // Clear all notifications
    $('#clearAll').on('click', function () {
        Swal.fire({
            title: 'Clear all notifications?',
            text: 'This action cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#6b7280',
            confirmButtonText: 'Yes, clear all',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (result.isConfirmed) {
                $.ajax({
                    url: CLEAR_ALL_URL,
                    type: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': CSRF_TOKEN },
                    success: function () {
                        $('.notification-item').remove();
                        updateEmptyAndCount();
                        toastr.success('All notifications cleared');
                    }
                });
            }
        });
    });

    // Send test notification
    $('#sendTestNotif').on('click', function () {
        const btn = $(this);
        btn.prop('disabled', true);
        $.ajax({
            url: TEST_URL,
            type: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF_TOKEN },
            success: function (res) {
                toastr.success(res.message || 'Test notification sent!');
                setTimeout(function () { window.location.reload(); }, 800);
            },
            error: function () {
                toastr.error('Failed to send test notification');
            },
            complete: function () {
                btn.prop('disabled', false);
            }
        });
    });

    // Enable browser push from banner button
    $('#pageEnablePushBtn').on('click', function () {
        const headerEnableBtn = document.getElementById('enableFirebasePushBtn');
        if (headerEnableBtn) {
            headerEnableBtn.click();
        } else if ('Notification' in window) {
            Notification.requestPermission().then(function (perm) {
                if (perm === 'granted') {
                    toastr.success('Browser push notifications enabled!');
                    window.location.reload();
                } else {
                    toastr.warning('Please allow notifications in your browser settings.');
                }
            });
        }
    });

    // Live reload list when a foreground Firebase notification arrives
    window.addEventListener('admin:notification-received', function () {
        setTimeout(function () { window.location.reload(); }, 1000);
    });

    filterNotifications();
});
</script>
@endpush
