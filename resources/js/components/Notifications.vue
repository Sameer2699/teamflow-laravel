<script setup lang="ts">
import { onMounted, ref } from 'vue';
import api from '../services/api';

interface NotificationItem {
    id: string;
    type: string;
    data: {
        task_id?: number;
        task_title?: string;
        project_id?: number;
        assigned_by?: number;
        [key: string]: any;
    };
    read_at: string | null;
    created_at: string;
}

const notifications = ref<NotificationItem[]>([]);
const unreadCount = ref(0);
const currentPage = ref(1);
const lastPage = ref(1);

const loading = ref(false);
const error = ref('');
const failedPage = ref(1);

const actionError = ref('');
const actionSuccess = ref('');
const actionLoading = ref(false);
const updatingNotificationIds = ref<string[]>([]);

const isUpdatingNotification = (notificationId: string) =>
    updatingNotificationIds.value.includes(notificationId);

const fetchNotifications = async (page = currentPage.value) => {
    loading.value = true;
    error.value = '';
    failedPage.value = page;

    try {
        const response = await api.get('/notifications', {
            params: { page }
        });

        const result = response.data.notifications;

        notifications.value = result.data || [];
        currentPage.value = result.current_page || 1;
        lastPage.value = result.last_page || 1;
        unreadCount.value = response.data.unread_count || 0;
    } catch (err: any) {
        error.value =
            err.response?.data?.message ||
            'Unable to load notifications. Please check your connection and try again.';
    } finally {
        loading.value = false;
    }
};

const retryNotifications = () => fetchNotifications(failedPage.value);

const markAsRead = async (notification: NotificationItem) => {
    if (notification.read_at || isUpdatingNotification(notification.id)) {
        return;
    }

    actionError.value = '';
    actionSuccess.value = '';
    updatingNotificationIds.value = [
        ...updatingNotificationIds.value,
        notification.id
    ];

    try {
        await api.patch(`/notifications/${notification.id}/read`);

        notification.read_at = new Date().toISOString();
        unreadCount.value = Math.max(0, unreadCount.value - 1);
        actionSuccess.value = 'Notification marked as read.';
    } catch (err: any) {
        actionError.value =
            err.response?.data?.message ||
            'Unable to update this notification. Please try again.';
    } finally {
        updatingNotificationIds.value =
            updatingNotificationIds.value.filter(id => id !== notification.id);
    }
};

const markAllAsRead = async () => {
    if (unreadCount.value === 0 || actionLoading.value) {
        return;
    }

    actionLoading.value = true;
    actionError.value = '';
    actionSuccess.value = '';

    try {
        await api.patch('/notifications/read-all');

        const now = new Date().toISOString();

        notifications.value.forEach(notification => {
            if (!notification.read_at) {
                notification.read_at = now;
            }
        });

        unreadCount.value = 0;
        actionSuccess.value = 'All notifications marked as read.';
    } catch (err: any) {
        actionError.value =
            err.response?.data?.message ||
            'Unable to mark all notifications as read. Please try again.';
    } finally {
        actionLoading.value = false;
    }
};

const formatDate = (date: string) => {
    return new Date(date).toLocaleString();
};

onMounted(() => fetchNotifications());
</script>

<template>
    <section class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h3 class="text-lg font-semibold text-slate-800">
                    Your Notifications
                </h3>
                <p class="mt-1 text-sm text-slate-500">
                    Stay updated on your assigned tasks and workspace activity.
                </p>
            </div>

            <button
                @click="markAllAsRead"
                :disabled="unreadCount === 0 || actionLoading"
                class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50"
            >
                {{ actionLoading ? 'Updating...' : 'Mark all as read' }}
            </button>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-600">
                    Notifications on this page:
                    <span class="font-semibold">{{ notifications.length }}</span>
                </p>

                <span class="rounded-full bg-indigo-100 px-3 py-1 text-xs font-semibold text-indigo-700">
                    {{ unreadCount }} unread
                </span>
            </div>

            <!-- Action feedback is independent from list-fetch errors. -->
            <p
                v-if="actionError"
                role="alert"
                class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700"
            >
                {{ actionError }}
            </p>

            <p
                v-if="actionSuccess"
                role="status"
                class="mb-4 rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-700"
            >
                {{ actionSuccess }}
            </p>

            <!-- Retryable fetch error. Existing rows remain visible on refresh/page errors. -->
            <div
                v-if="error"
                role="alert"
                class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 p-3"
            >
                <p class="text-sm text-red-700">{{ error }}</p>
                <button
                    @click="retryNotifications"
                    :disabled="loading"
                    class="rounded-lg border border-red-300 bg-white px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-100 disabled:opacity-50"
                >
                    {{ loading ? 'Retrying...' : 'Retry' }}
                </button>
            </div>

            <!-- Initial loading skeleton -->
            <div
                v-if="loading && notifications.length === 0"
                class="space-y-4 py-3"
                aria-label="Loading notifications"
                aria-live="polite"
            >
                <div
                    v-for="item in 3"
                    :key="item"
                    class="flex animate-pulse items-start gap-3 border-b border-slate-100 pb-4 last:border-0"
                >
                    <span class="mt-1 h-2.5 w-2.5 rounded-full bg-slate-200"></span>
                    <div class="min-w-0 flex-1 space-y-2">
                        <div class="h-4 w-2/5 rounded bg-slate-200"></div>
                        <div class="h-3 w-3/5 rounded bg-slate-100"></div>
                        <div class="h-3 w-1/4 rounded bg-slate-100"></div>
                    </div>
                </div>
            </div>

            <!-- Empty state only appears after a successful, non-loading fetch. -->
            <div
                v-else-if="notifications.length === 0 && !loading && !error"
                class="py-12 text-center"
            >
                <p class="text-3xl">♧</p>
                <p class="mt-3 font-medium text-slate-700">
                    No notifications yet
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    New task notifications will appear here.
                </p>
            </div>

            <template v-else-if="notifications.length > 0">
                <p
                    v-if="loading"
                    class="mb-3 text-xs text-slate-500"
                    role="status"
                    aria-live="polite"
                >
                    Updating notifications...
                </p>

                <div class="divide-y divide-slate-100">
                    <article
                        v-for="notification in notifications"
                        :key="notification.id"
                        class="flex flex-wrap items-start justify-between gap-4 py-5 first:pt-2"
                        :class="{ 'bg-indigo-50/40': !notification.read_at }"
                    >
                        <div class="flex min-w-0 flex-1 gap-3">
                            <span
                                class="mt-1 h-2.5 w-2.5 shrink-0 rounded-full"
                                :class="notification.read_at
                                    ? 'bg-slate-300'
                                    : 'bg-indigo-600'"
                            ></span>

                            <div class="min-w-0">
                                <p class="font-medium text-slate-800">
                                    Task assigned to you
                                </p>

                                <p class="mt-1 break-words text-sm text-slate-600">
                                    {{ notification.data.task_title || 'A task' }}
                                </p>

                                <p class="mt-2 text-xs text-slate-400">
                                    {{ formatDate(notification.created_at) }}
                                </p>
                            </div>
                        </div>

                        <button
                            v-if="!notification.read_at"
                            @click="markAsRead(notification)"
                            :disabled="isUpdatingNotification(notification.id) || actionLoading"
                            class="shrink-0 text-sm font-medium text-indigo-600 hover:text-indigo-800 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {{ isUpdatingNotification(notification.id) ? 'Updating...' : 'Mark as read' }}
                        </button>

                        <span
                            v-else
                            class="shrink-0 text-xs text-slate-400"
                        >
                            Read
                        </span>
                    </article>
                </div>
            </template>

            <!-- Pagination -->
            <div
                v-if="lastPage > 1"
                class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4"
            >
                <button
                    @click="fetchNotifications(currentPage - 1)"
                    :disabled="currentPage <= 1 || loading"
                    class="rounded-lg border border-slate-200 px-3 py-2 text-sm disabled:cursor-not-allowed disabled:opacity-40"
                >
                    Previous
                </button>

                <span class="text-sm text-slate-500">
                    Page {{ currentPage }} of {{ lastPage }}
                </span>

                <button
                    @click="fetchNotifications(currentPage + 1)"
                    :disabled="currentPage >= lastPage || loading"
                    class="rounded-lg border border-slate-200 px-3 py-2 text-sm disabled:cursor-not-allowed disabled:opacity-40"
                >
                    Next
                </button>
            </div>
        </div>
    </section>
</template>
