<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    paginator: {
        type: Object,
        required: true,
    },
    preserveState: {
        type: Boolean,
        default: true,
    },
});
</script>

<template>
    <div v-if="paginator && paginator.last_page > 1" class="px-6 py-4 border-t border-line flex flex-col sm:flex-row items-center justify-between gap-4">
        <span class="text-xs font-semibold text-muted">
            Showing {{ paginator.from ?? 0 }}–{{ paginator.to ?? 0 }} of {{ paginator.total ?? 0 }}
        </span>
        <div class="flex items-center gap-1 flex-wrap justify-center">
            <template v-for="(link, i) in paginator.links" :key="i">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    :preserve-state="preserveState"
                    :class="link.active ? 'bg-brand-gradient text-white shadow-sm shadow-red/20 border-transparent' : 'bg-surface-muted text-muted hover:bg-surface hover:text-ink border-line'"
                    class="min-w-8 h-8 px-3 rounded-lg border text-xs font-bold flex items-center justify-center transition"
                    v-html="link.label"
                />
                <span
                    v-else
                    class="min-w-8 h-8 px-3 rounded-lg text-xs text-muted/40 flex items-center justify-center"
                    v-html="link.label"
                />
            </template>
        </div>
    </div>
</template>
