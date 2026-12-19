
<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import api from '../services/api';
import TaskList from './TaskList.vue';

interface Project {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    status: string;
    owner_id: number;
}

interface ProjectMember {
    id: number;
    name: string;
    email: string;
    role: string;
    joined_at: string | null;
}

const props = defineProps<{
    projectId: number;
}>();

// Project details
const project = ref<Project | null>(null);
const owner = ref<ProjectMember | null>(null);
const members = ref<ProjectMember[]>([]);

// Resolve the authenticated user's project role.
const currentUserId = ref<number | null>(null);
const globalRole = ref('');
const isAdmin = computed(() => globalRole.value === 'admin');

const isProjectOwner = computed(() =>
    !!project.value &&
    currentUserId.value !== null &&
    Number(project.value.owner_id) === currentUserId.value
);

const currentProjectRole = computed(() => {
    if (isProjectOwner.value || isAdmin.value) {
        return 'owner';
    }

    return members.value.find(
        member => member.id === currentUserId.value
    )?.role ?? null;
});

const canManageMembers = computed(() =>
    isAdmin.value || isProjectOwner.value
);

const canManageAllTasks = computed(() =>
    isAdmin.value ||
    isProjectOwner.value ||
    currentProjectRole.value === 'manager'
);

const canUpdateAssignedTasks = computed(() =>
    currentProjectRole.value === 'developer'
);

const loading = ref(false);
const error = ref('');

// Add member states
const showAddMemberForm = ref(false);
const addingMember = ref(false);
const memberError = ref('');
const memberSuccess = ref('');

const newMemberUserId = ref<number | null>(null);
const newMemberRole = ref('developer');

// Update and remove member states
const updatingMemberId = ref<number | null>(null);
const removingMemberId = ref<number | null>(null);

const memberActionError = ref('');
const memberActionSuccess = ref('');

// Fetch project and member details
const fetchProjectDetails = async () => {
    loading.value = true;
    error.value = '';

    try {
        const [projectResponse, membersResponse] = await Promise.all([
            api.get(`/projects/${props.projectId}`),
            api.get(`/projects/${props.projectId}/members`),
        ]);

        project.value = projectResponse.data.project;
        owner.value = membersResponse.data.owner;
        members.value = membersResponse.data.members || [];

    } catch (err: any) {
        error.value =
            err.response?.data?.message ||
            'Unable to load project details.';
    } finally {
        loading.value = false;
    }
};

// Add project member
const addMember = async () => {
    memberError.value = '';
    memberSuccess.value = '';

    const userId = newMemberUserId.value;

    if (
        userId === null ||
        !Number.isInteger(userId) ||
        userId <= 0
    ) {
        memberError.value = 'Please enter a valid User ID.';
        return;
    }

    addingMember.value = true;

    try {
        await api.post(`/projects/${props.projectId}/members`, {
            user_id: userId,
            role: newMemberRole.value,
        });

        memberSuccess.value = 'Member added successfully.';

        newMemberUserId.value = null;
        newMemberRole.value = 'developer';
        showAddMemberForm.value = false;

        await fetchProjectDetails();

    } catch (err: any) {
        memberError.value =
            err.response?.data?.errors?.user_id?.[0] ||
            err.response?.data?.errors?.role?.[0] ||
            err.response?.data?.message ||
            'Unable to add project member.';
    } finally {
        addingMember.value = false;
    }
};

// Update member role
const updateMemberRole = async (member: ProjectMember) => {
    memberActionError.value = '';
    memberActionSuccess.value = '';

    updatingMemberId.value = member.id;

    try {
        await api.patch(
            `/projects/${props.projectId}/members/${member.id}`,
            { role: member.role }
        );

        memberActionSuccess.value =
            `${member.name}'s role updated successfully.`;

        await fetchProjectDetails();

    } catch (err: any) {
        memberActionError.value =
            err.response?.data?.errors?.role?.[0] ||
            err.response?.data?.message ||
            'Unable to update member role.';

        await fetchProjectDetails();

    } finally {
        updatingMemberId.value = null;
    }
};

// Remove project member
const removeMember = async (member: ProjectMember) => {
    const confirmed = window.confirm(
        `Are you sure you want to remove ${member.name} from this project?`
    );

    if (!confirmed) {
        return;
    }

    memberActionError.value = '';
    memberActionSuccess.value = '';

    removingMemberId.value = member.id;

    try {
        await api.delete(
            `/projects/${props.projectId}/members/${member.id}`
        );

        memberActionSuccess.value =
            `${member.name} removed successfully.`;

        await fetchProjectDetails();

    } catch (err: any) {
        memberActionError.value =
            err.response?.data?.message ||
            'Unable to remove project member.';
    } finally {
        removingMemberId.value = null;
    }
};

onMounted(() => {
    try {
        const storedUser = sessionStorage.getItem('teamflow_user');
        const user = storedUser ? JSON.parse(storedUser) : null;

        currentUserId.value = user?.id ? Number(user.id) : null;
        globalRole.value = user?.role || '';
    } catch {
        currentUserId.value = null;
        globalRole.value = '';
    }

    fetchProjectDetails();
});
</script>

<template>
    <div>
        <!-- Page Header -->
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-slate-800">
                Project Details
            </h1>

            <p class="mt-2 text-sm text-slate-500">
                View project information and role-based project access.
            </p>
        </div>

        <!-- Initial loading state -->
        <div
            v-if="loading && !project"
            class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm"
            role="status"
            aria-live="polite"
            aria-busy="true"
        >
            <div class="flex items-center gap-3 text-sm font-medium text-slate-600">
                <span class="h-5 w-5 animate-spin rounded-full border-2 border-indigo-600 border-t-transparent"></span>
                Loading project details...
            </div>
            <div class="mt-5 space-y-3">
                <div class="h-5 w-2/5 animate-pulse rounded bg-slate-100"></div>
                <div class="h-4 w-4/5 animate-pulse rounded bg-slate-100"></div>
                <div class="h-4 w-3/5 animate-pulse rounded bg-slate-100"></div>
            </div>
        </div>

        <!-- Initial load error with retry -->
        <div
            v-else-if="error && !project"
            class="rounded-xl border border-red-200 bg-red-50 p-5"
            role="alert"
            aria-live="assertive"
        >
            <p class="text-sm font-medium text-red-700">
                {{ error }}
            </p>
            <button
                type="button"
                @click="fetchProjectDetails"
                :disabled="loading"
                class="mt-3 rounded-lg border border-red-300 bg-white px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-100 disabled:cursor-not-allowed disabled:opacity-50"
            >
                {{ loading ? 'Retrying...' : 'Retry' }}
            </button>
        </div>

        <template v-else-if="project">

            <!-- Background refresh feedback; existing project content remains visible -->
            <div
                v-if="loading || error"
                class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg p-3 text-sm"
                :class="error ? 'border border-red-200 bg-red-50 text-red-700' : 'border border-indigo-100 bg-indigo-50 text-indigo-700'"
                :role="error ? 'alert' : 'status'"
                aria-live="polite"
            >
                <span v-if="loading" class="flex items-center gap-2">
                    <span class="h-4 w-4 animate-spin rounded-full border-2 border-indigo-600 border-t-transparent"></span>
                    Refreshing project information...
                </span>
                <span v-else>{{ error }}</span>
                <button
                    v-if="error && !loading"
                    type="button"
                    @click="fetchProjectDetails"
                    class="rounded-md border border-red-300 bg-white px-3 py-1.5 font-medium hover:bg-red-100"
                >
                    Retry
                </button>
            </div>

            <!-- Project Information -->
            <div class="mb-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">

                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-xl font-semibold text-slate-800">
                        {{ project.name }}
                    </h2>

                    <span class="rounded-full bg-green-100 px-3 py-1 text-xs text-green-700">
                        {{ project.status }}
                    </span>
                </div>

                <p class="mb-4 text-sm text-slate-600">
                    {{ project.description || 'No description available.' }}
                </p>

                <div class="text-sm text-slate-500">
                    Project Slug: {{ project.slug }}
                </div>
            </div>

            <!-- Project Owner -->
            <div class="mb-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">

                <h2 class="mb-4 text-lg font-semibold text-slate-800">
                    Project Owner
                </h2>

                <div v-if="owner">
                    <p class="font-medium text-slate-800">
                        {{ owner.name }}
                    </p>

                    <p class="text-sm text-slate-500">
                        {{ owner.email }}
                    </p>
                </div>

                <p v-else class="text-sm text-slate-500">
                    Owner information unavailable.
                </p>
            </div>

            <!-- Project Members -->
            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">

                <!-- Members Header -->
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">

                    <div>
                        <h2 class="text-lg font-semibold text-slate-800">
                            Project Members
                        </h2>

                        <p class="mt-1 text-sm text-slate-500">
                            Manage project members and their roles.
                        </p>
                    </div>

                    <div class="flex items-center gap-3">

                        <span class="text-sm text-slate-500">
                            {{ members.length }} members
                        </span>

                        <button
                            v-if="canManageMembers"
                            @click="showAddMemberForm = !showAddMemberForm"
                            class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700"
                        >
                            {{ showAddMemberForm ? 'Cancel' : '+ Add Member' }}
                        </button>

                    </div>
                </div>

                <!-- Add Member Form -->
                <div
                    v-if="showAddMemberForm && canManageMembers"
                    class="mb-5 rounded-lg bg-slate-50 p-4"
                >
                    <form @submit.prevent="addMember">

                        <div class="mb-3">
                            <label class="mb-1 block text-sm font-medium text-slate-700">
                                User ID
                            </label>

                            <input
                                v-model.number="newMemberUserId"
                                type="number"
                                min="1"
                                step="1"
                                required
                                placeholder="Enter existing user ID"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>

                        <div class="mb-3">
                            <label class="mb-1 block text-sm font-medium text-slate-700">
                                Project Role
                            </label>

                            <select
                                v-model="newMemberRole"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option value="manager">Manager</option>
                                <option value="developer">Developer</option>
                                <option value="viewer">Viewer</option>
                            </select>
                        </div>

                        <p
                            v-if="memberError"
                            class="mb-3 text-sm text-red-600"
                        >
                            {{ memberError }}
                        </p>

                        <button
                            type="submit"
                            :disabled="addingMember"
                            class="rounded-lg bg-indigo-600 px-4 py-2 text-sm text-white disabled:opacity-50"
                        >
                            {{ addingMember ? 'Adding...' : 'Add Member' }}
                        </button>

                    </form>
                </div>

                <!-- Add Member Success -->
                <p
                    v-if="memberSuccess"
                    class="mb-3 text-sm text-green-600"
                >
                    {{ memberSuccess }}
                </p>

                <!-- Update / Remove Messages -->
                <p
                    v-if="memberActionError"
                    class="mb-3 text-sm text-red-600"
                >
                    {{ memberActionError }}
                </p>

                <p
                    v-if="memberActionSuccess"
                    class="mb-3 text-sm text-green-600"
                >
                    {{ memberActionSuccess }}
                </p>

                <!-- Empty Members -->
                <div
                    v-if="members.length === 0"
                    class="py-6 text-center text-sm text-slate-500"
                >
                    No members added yet.
                </div>

                <!-- Members Table -->
                <div v-else class="overflow-x-auto">

                    <table class="w-full text-left text-sm">

                        <thead>
                            <tr class="border-b text-slate-500">
                                <th class="px-3 py-3">Name</th>
                                <th class="px-3 py-3">Email</th>
                                <th class="px-3 py-3">Role</th>
                                <th v-if="canManageMembers" class="px-3 py-3">Action</th>
                            </tr>
                        </thead>

                        <tbody>
                            <tr
                                v-for="member in members"
                                :key="member.id"
                                class="border-b last:border-0"
                            >

                                <!-- Name -->
                                <td class="px-3 py-3 font-medium text-slate-800">
                                    {{ member.name }}
                                </td>

                                <!-- Email -->
                                <td class="px-3 py-3 text-slate-500">
                                    {{ member.email }}
                                </td>

                                <!-- Role -->
                                <td class="px-3 py-3">
                                    <select
                                        v-if="canManageMembers"
                                        v-model="member.role"
                                        class="rounded-lg border border-slate-300 px-2 py-1 text-sm"
                                    >
                                        <option value="manager">Manager</option>
                                        <option value="developer">Developer</option>
                                        <option value="viewer">Viewer</option>
                                    </select>
                                    <span v-else class="capitalize text-slate-600">
                                        {{ member.role }}
                                    </span>
                                </td>

                                <!-- Actions -->
                                <td v-if="canManageMembers" class="px-3 py-3">
                                    <div class="flex items-center gap-2">

                                        <button
                                            @click="updateMemberRole(member)"
                                            :disabled="
                                                updatingMemberId !== null ||
                                                removingMemberId !== null
                                            "
                                            class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs text-white disabled:opacity-50"
                                        >
                                            {{
                                                updatingMemberId === member.id
                                                    ? 'Saving...'
                                                    : 'Save Role'
                                            }}
                                        </button>

                                        <button
                                            @click="removeMember(member)"
                                            :disabled="
                                                updatingMemberId !== null ||
                                                removingMemberId !== null
                                            "
                                            class="rounded-lg bg-red-600 px-3 py-1.5 text-xs text-white disabled:opacity-50"
                                        >
                                            {{
                                                removingMemberId === member.id
                                                    ? 'Removing...'
                                                    : 'Remove'
                                            }}
                                        </button>

                                    </div>
                                </td>

                            </tr>
                        </tbody>

                    </table>
                </div>

            </div>

            <!-- Project Tasks -->
            <TaskList
                :project-id="props.projectId"
                :can-create-tasks="canManageAllTasks"
                :can-manage-all-tasks="canManageAllTasks"
                :can-update-assigned-tasks="canUpdateAssignedTasks"
                :current-user-id="currentUserId"
            />

        </template>
    </div>
</template>
