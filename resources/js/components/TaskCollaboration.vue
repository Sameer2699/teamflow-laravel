
<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import api from '../services/api';

const props = defineProps<{
    projectId: number;
    taskId: number;
    currentUserId: number | null;
}>();

interface TaskComment {
    id: number;
    body: string;
    user: {
        id: number;
        name: string;
    } | null;
    created_at: string;
}

interface TaskActivity {
    id: number;
    event: string;
    details: Record<string, unknown> | string | null;
    user: {
        id: number;
        name: string;
    } | null;
    created_at: string;
}

const comments = ref<TaskComment[]>([]);
const activities = ref<TaskActivity[]>([]);

const loading = ref(false);
const error = ref('');

const newCommentBody = ref('');
const submittingComment = ref(false);
const commentError = ref('');
const commentSuccess = ref('');

const editingCommentId = ref<number | null>(null);
const editCommentBody = ref('');
const savingComment = ref(false);

const deletingCommentId = ref<number | null>(null);

// Load comments and task activities
const fetchCollaborationData = async () => {
    loading.value = true;
    error.value = '';

    comments.value = [];
    activities.value = [];

    try {
        const [commentsResponse, activitiesResponse] = await Promise.all([
            api.get(
                `/projects/${props.projectId}/tasks/${props.taskId}/comments`
            ),
            api.get(
                `/projects/${props.projectId}/tasks/${props.taskId}/activities`
            )
        ]);

        comments.value =
            commentsResponse.data.comments?.data ?? [];

        activities.value =
            activitiesResponse.data.activities?.data ?? [];

    } catch (err: any) {
        error.value =
            err.response?.data?.message ||
            'Unable to load comments and activity history.';
    } finally {
        loading.value = false;
    }
};

// Add comment
const addComment = async () => {
    commentError.value = '';
    commentSuccess.value = '';

    const body = newCommentBody.value.trim();

    if (!body) {
        commentError.value = 'Please enter a comment.';
        return;
    }

    submittingComment.value = true;

    try {
        const response = await api.post(
            `/projects/${props.projectId}/tasks/${props.taskId}/comments`,
            { body }
        );

        comments.value.unshift(response.data.comment);
        comments.value = comments.value.slice(0, 10);

        newCommentBody.value = '';
        commentSuccess.value = 'Comment added successfully.';

    } catch (err: any) {
        commentError.value =
            err.response?.data?.errors?.body?.[0] ||
            err.response?.data?.message ||
            'Unable to add comment.';
    } finally {
        submittingComment.value = false;
    }
};

// Start editing a comment
const startEditing = (comment: TaskComment) => {
    editingCommentId.value = comment.id;
    editCommentBody.value = comment.body;
    commentError.value = '';
    commentSuccess.value = '';
};

// Cancel editing
const cancelEditing = () => {
    editingCommentId.value = null;
    editCommentBody.value = '';
};

// Save edited comment
const saveComment = async (comment: TaskComment) => {
    commentError.value = '';

    const body = editCommentBody.value.trim();

    if (!body) {
        commentError.value = 'Comment cannot be empty.';
        return;
    }

    savingComment.value = true;

    try {
        const response = await api.put(
            `/projects/${props.projectId}/tasks/${props.taskId}/comments/${comment.id}`,
            { body }
        );

        const index = comments.value.findIndex(
            item => item.id === comment.id
        );

        if (index !== -1) {
            comments.value[index] = response.data.comment;
        }

        cancelEditing();
        commentSuccess.value = 'Comment updated successfully.';

    } catch (err: any) {
        commentError.value =
            err.response?.data?.errors?.body?.[0] ||
            err.response?.data?.message ||
            'Unable to update comment.';
    } finally {
        savingComment.value = false;
    }
};

// Delete comment
const deleteComment = async (comment: TaskComment) => {
    const confirmed = window.confirm(
        'Are you sure you want to delete this comment?'
    );

    if (!confirmed) {
        return;
    }

    commentError.value = '';
    deletingCommentId.value = comment.id;

    try {
        await api.delete(
            `/projects/${props.projectId}/tasks/${props.taskId}/comments/${comment.id}`
        );

        comments.value = comments.value.filter(
            item => item.id !== comment.id
        );

        commentSuccess.value = 'Comment deleted successfully.';

    } catch (err: any) {
        commentError.value =
            err.response?.data?.message ||
            'Unable to delete comment.';
    } finally {
        deletingCommentId.value = null;
    }
};

// Display formatting
const formatDate = (value: string) => {
    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return date.toLocaleString();
};

const formatEvent = (event: string) => {
    return event
        .replace(/_/g, ' ')
        .replace(/\b\w/g, character => character.toUpperCase());
};

const formatDetails = (
    details: TaskActivity['details']
): string => {
    if (!details) {
        return '';
    }

    if (typeof details === 'string') {
        return details;
    }

    return Object.entries(details)
        .map(([key, value]) => {
            const formattedKey = key.replace(/_/g, ' ');

            const formattedValue =
                typeof value === 'object'
                    ? JSON.stringify(value)
                    : String(value);

            return `${formattedKey}: ${formattedValue}`;
        })
        .join(' · ');
};

const canEditComment = (comment: TaskComment) => {
    return (
        props.currentUserId !== null &&
        comment.user?.id === props.currentUserId
    );
};

onMounted(fetchCollaborationData);

watch(
    () => [props.projectId, props.taskId],
    fetchCollaborationData
);
</script>

<template>
    <section class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-5">

        <div class="mb-5 flex items-center justify-between">
            <h3 class="text-base font-semibold text-slate-800">
                Task Discussion & Activity
            </h3>

            <button
                @click="fetchCollaborationData"
                :disabled="loading"
                class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-100 disabled:opacity-50"
            >
                {{ loading ? 'Loading...' : 'Refresh' }}
            </button>
        </div>

        <p
            v-if="error"
            class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-600"
        >
            {{ error }}
        </p>

        <p
            v-else-if="loading"
            class="py-6 text-center text-sm text-slate-500"
        >
            Loading task discussion...
        </p>

        <div v-else class="grid gap-6 lg:grid-cols-2">

            <!-- COMMENTS SECTION -->
            <div>

                <h4 class="mb-4 font-semibold text-slate-800">
                    Comments ({{ comments.length }})
                </h4>

                <!-- Add Comment -->
                <form @submit.prevent="addComment" class="mb-5">

                    <textarea
                        v-model="newCommentBody"
                        rows="3"
                        maxlength="5000"
                        placeholder="Write a comment..."
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none"
                    ></textarea>

                    <p
                        v-if="commentError"
                        class="mt-2 text-sm text-red-600"
                    >
                        {{ commentError }}
                    </p>

                    <p
                        v-if="commentSuccess"
                        class="mt-2 text-sm text-green-600"
                    >
                        {{ commentSuccess }}
                    </p>

                    <button
                        type="submit"
                        :disabled="submittingComment || !newCommentBody.trim()"
                        class="mt-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
                    >
                        {{
                            submittingComment
                                ? 'Posting...'
                                : 'Post Comment'
                        }}
                    </button>

                </form>

                <!-- Comment List -->
                <div v-if="comments.length" class="space-y-3">

                    <div
                        v-for="comment in comments"
                        :key="comment.id"
                        class="rounded-lg border border-slate-200 bg-white p-4"
                    >

                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">

                            <div>
                                <p class="text-sm font-semibold text-slate-800">
                                    {{ comment.user?.name || 'Former user' }}
                                </p>

                                <p class="text-xs text-slate-400">
                                    {{ formatDate(comment.created_at) }}
                                </p>
                            </div>

                            <div
                                v-if="canEditComment(comment) && editingCommentId !== comment.id"
                                class="flex gap-3"
                            >
                                <button
                                    @click="startEditing(comment)"
                                    class="text-xs font-medium text-indigo-600 hover:underline"
                                >
                                    Edit
                                </button>

                                <button
                                    @click="deleteComment(comment)"
                                    :disabled="deletingCommentId === comment.id"
                                    class="text-xs font-medium text-red-600 hover:underline disabled:opacity-50"
                                >
                                    {{
                                        deletingCommentId === comment.id
                                            ? 'Deleting...'
                                            : 'Delete'
                                    }}
                                </button>
                            </div>

                        </div>

                        <!-- Edit Mode -->
                        <div v-if="editingCommentId === comment.id">

                            <textarea
                                v-model="editCommentBody"
                                rows="3"
                                maxlength="5000"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            ></textarea>

                            <div class="mt-2 flex gap-2">

                                <button
                                    @click="saveComment(comment)"
                                    :disabled="savingComment"
                                    class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs text-white disabled:opacity-50"
                                >
                                    {{ savingComment ? 'Saving...' : 'Save' }}
                                </button>

                                <button
                                    @click="cancelEditing"
                                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs text-slate-700"
                                >
                                    Cancel
                                </button>

                            </div>
                        </div>

                        <!-- Normal Comment -->
                        <p
                            v-else
                            class="whitespace-pre-wrap text-sm text-slate-600"
                        >
                            {{ comment.body }}
                        </p>

                    </div>

                </div>

                <p
                    v-else
                    class="py-5 text-center text-sm text-slate-400"
                >
                    No comments yet.
                </p>

                <p class="mt-3 text-xs text-slate-400">
                    Showing the latest 10 comments.
                </p>

            </div>

            <!-- ACTIVITY SECTION -->
            <div>

                <h4 class="mb-4 font-semibold text-slate-800">
                    Activity Timeline ({{ activities.length }})
                </h4>

                <div
                    v-if="activities.length"
                    class="space-y-4"
                >

                    <div
                        v-for="activity in activities"
                        :key="activity.id"
                        class="relative border-l-2 border-indigo-200 pb-2 pl-5"
                    >

                        <div class="absolute -left-[6px] top-1 h-2.5 w-2.5 rounded-full bg-indigo-500"></div>

                        <p class="text-sm font-semibold text-slate-800">
                            {{ formatEvent(activity.event) }}
                        </p>

                        <p class="mt-1 text-xs text-slate-500">
                            By {{ activity.user?.name || 'System' }}
                        </p>

                        <p
                            v-if="formatDetails(activity.details)"
                            class="mt-1 break-words text-xs text-slate-600"
                        >
                            {{ formatDetails(activity.details) }}
                        </p>

                        <p class="mt-1 text-xs text-slate-400">
                            {{ formatDate(activity.created_at) }}
                        </p>

                    </div>

                </div>

                <p
                    v-else
                    class="py-5 text-center text-sm text-slate-400"
                >
                    No activity recorded yet.
                </p>

                <p class="mt-3 text-xs text-slate-400">
                    Showing the latest 10 activity records.
                </p>

            </div>

        </div>
    </section>
</template>
