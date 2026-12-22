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
    <div v-if="paginator && paginator.last_page > 1" class="px-6 py-4 border-t border-white/5 flex flex-col sm:flex-row items-center justify-between gap-4">
        <span class="text-xs font-semibold text-white/40">
            Showing {{ paginator.from ?? 0 }}–{{ paginator.to ?? 0 }} of {{ paginator.total ?? 0 }}
        </span>
        <div class="flex items-center gap-1 flex-wrap justify-center">
            <template v-for="(link, i) in paginator.links" :key="i">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    :preserve-state="preserveState"
                    :class="link.active ? 'bg-red text-white shadow-sm shadow-red/20' : 'bg-white/5 text-white/60 hover:bg-white/10 hover:text-white'"
                    class="min-w-8 h-8 px-3 rounded-lg text-xs font-bold flex items-center justify-center transition"
                    v-html="link.label"
                />
                <span
                    v-else
                    class="min-w-8 h-8 px-3 rounded-lg text-xs text-white/20 flex items-center justify-center"
                    v-html="link.label"
                />
            </template>
        </div>
    </div>
</template>
