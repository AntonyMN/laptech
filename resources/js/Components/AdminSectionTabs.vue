<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    tabs: {
        type: Array,
        required: true,
    },
    modelValue: {
        type: String,
        default: null,
    },
});

const emit = defineEmits(['update:modelValue']);
</script>

<template>
    <div class="mb-6 flex flex-wrap items-center gap-2 border-b border-line pb-3">
        <template v-for="tab in tabs" :key="tab.key || tab.label">
            <Link
                v-if="tab.href"
                :href="tab.href"
                :class="tab.active
                    ? 'bg-brand-gradient text-white shadow-md shadow-red/20 border border-transparent'
                    : 'bg-surface text-muted hover:text-ink hover:bg-surface-muted border border-line'"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition"
            >
                <i v-if="tab.icon" :class="tab.icon"></i>
                <span>{{ tab.label }}</span>
                <span
                    v-if="tab.badge !== undefined && tab.badge !== null"
                    :class="tab.active ? 'bg-white/20 text-white' : 'bg-surface-muted text-muted border border-line'"
                    class="px-2 py-0.5 rounded-full text-[10px] font-black"
                >
                    {{ tab.badge }}
                </span>
            </Link>

            <button
                v-else
                type="button"
                @click="emit('update:modelValue', tab.key)"
                :class="(modelValue === tab.key || tab.active)
                    ? 'bg-brand-gradient text-white shadow-md shadow-red/20 border border-transparent'
                    : 'bg-surface text-muted hover:text-ink hover:bg-surface-muted border border-line'"
                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold transition"
            >
                <i v-if="tab.icon" :class="tab.icon"></i>
                <span>{{ tab.label }}</span>
                <span
                    v-if="tab.badge !== undefined && tab.badge !== null"
                    :class="(modelValue === tab.key || tab.active) ? 'bg-white/20 text-white' : 'bg-surface-muted text-muted border border-line'"
                    class="px-2 py-0.5 rounded-full text-[10px] font-black"
                >
                    {{ tab.badge }}
                </span>
            </button>
        </template>
    </div>
</template>
