<script setup lang="ts">
import { ref, watch } from "vue";
import { router } from "@inertiajs/vue3";

const props = defineProps<{
    employmentUuid: string;
    firstName: string;
    lastName?: string | null;
    hasPhoto: boolean;
}>();

const photoVersion = ref(Date.now());
const fileInput = ref<HTMLInputElement | null>(null);
const busy = ref(false);

watch(
    () => props.hasPhoto,
    () => {
        photoVersion.value = Date.now();
    },
);

const uploadAvatar = (e: Event): void => {
    const input = e.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;

    busy.value = true;
    router.post(
        `/employees/${props.employmentUuid}/photo`,
        { photo: file },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                photoVersion.value = Date.now();
            },
            onFinish: () => {
                busy.value = false;
                if (fileInput.value) {
                    fileInput.value.value = "";
                }
            },
        },
    );
};

const removeAvatar = (): void => {
    if (!confirm("Remove this employee's profile photo?")) return;

    busy.value = true;
    router.delete(`/employees/${props.employmentUuid}/photo`, {
        preserveScroll: true,
        onSuccess: () => {
            photoVersion.value = Date.now();
        },
        onFinish: () => {
            busy.value = false;
        },
    });
};
</script>

<template>
    <div class="relative shrink-0 flex flex-col items-center">
        <img
            v-if="hasPhoto"
            :src="`/employees/${employmentUuid}/photo?v=${photoVersion}`"
            alt="Profile Photo"
            class="h-16 w-16 rounded-full object-cover border"
        />
        <div
            v-else
            class="h-16 w-16 rounded-full bg-slate-900 text-white flex items-center justify-center font-bold text-lg"
        >
            {{ (firstName || "E")[0] }}{{ lastName?.[0] ?? "" }}
        </div>

        <div class="mt-1.5 flex flex-col items-center gap-0.5">
            <label
                class="text-[11px] text-emerald-700 font-medium cursor-pointer hover:underline text-center"
                :class="{ 'opacity-50 pointer-events-none': busy }"
            >
                {{ hasPhoto ? "Change Photo" : "Upload Photo" }}
                <input
                    ref="fileInput"
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    class="hidden"
                    :disabled="busy"
                    @change="uploadAvatar"
                />
            </label>
            <button
                v-if="hasPhoto"
                type="button"
                class="text-[11px] text-red-600 font-medium hover:underline disabled:opacity-50"
                :disabled="busy"
                @click="removeAvatar"
            >
                Remove Photo
            </button>
        </div>
    </div>
</template>
