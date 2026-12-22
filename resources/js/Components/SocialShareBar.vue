<script setup>
import { computed, ref } from 'vue';

const props = defineProps({
    url: {
        type: String,
        default: '',
    },
    title: {
        type: String,
        default: '',
    },
    description: {
        type: String,
        default: '',
    },
    label: {
        type: String,
        default: 'Share',
    },
});

const copied = ref(false);

const shareUrl = computed(() => {
    if (props.url && !props.url.includes('localhost')) {
        return props.url;
    }
    if (typeof window !== 'undefined') {
        return window.location.href;
    }
    return props.url || 'https://laptech.co.ke';
});

const shareLinks = computed(() => {
    const encodedUrl = encodeURIComponent(shareUrl.value);
    const encodedTitle = encodeURIComponent(props.title || 'Laptech Solutions');
    const encodedWhatsApp = encodeURIComponent(`${props.title ? props.title + ' — ' : ''}${shareUrl.value}`);

    return [
        {
            name: 'Facebook',
            icon: 'fab fa-facebook-f',
            href: `https://www.facebook.com/sharer/sharer.php?u=${encodedUrl}`,
            hoverClass: 'hover:bg-[#1877F2] hover:border-[#1877F2] hover:text-white',
        },
        {
            name: 'X',
            icon: 'fab fa-x-twitter',
            href: `https://twitter.com/intent/tweet?url=${encodedUrl}&text=${encodedTitle}`,
            hoverClass: 'hover:bg-black hover:border-black dark:hover:bg-white dark:hover:text-black hover:text-white',
        },
        {
            name: 'LinkedIn',
            icon: 'fab fa-linkedin-in',
            href: `https://www.linkedin.com/sharing/share-offsite/?url=${encodedUrl}`,
            hoverClass: 'hover:bg-[#0A66C2] hover:border-[#0A66C2] hover:text-white',
        },
        {
            name: 'WhatsApp',
            icon: 'fab fa-whatsapp',
            href: `https://wa.me/?text=${encodedWhatsApp}`,
            hoverClass: 'hover:bg-[#25D366] hover:border-[#25D366] hover:text-white',
        },
    ];
});

const copyLink = async () => {
    if (typeof navigator === 'undefined' || !navigator.clipboard) return;
    try {
        await navigator.clipboard.writeText(shareUrl.value);
        copied.value = true;
        setTimeout(() => {
            copied.value = false;
        }, 2000);
    } catch {
        // Ignore clipboard errors in restricted contexts
    }
};
</script>

<template>
    <div class="flex flex-wrap items-center gap-2.5">
        <span class="text-xs font-bold uppercase tracking-widest text-muted mr-1">{{ label }}:</span>

        <a
            v-for="item in shareLinks"
            :key="item.name"
            :href="item.href"
            target="_blank"
            rel="noopener noreferrer"
            :aria-label="`Share on ${item.name}`"
            :title="`Share on ${item.name}`"
            :class="item.hoverClass"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-surface-muted border border-line text-xs font-semibold text-ink transition"
        >
            <i :class="item.icon"></i>
            <span class="hidden sm:inline">{{ item.name }}</span>
        </a>

        <button
            type="button"
            @click="copyLink"
            aria-label="Copy link"
            title="Copy link"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-surface-muted border border-line text-xs font-semibold text-ink hover:border-red/40 hover:text-red transition"
        >
            <i class="fas" :class="copied ? 'fa-check text-emerald-500' : 'fa-link'"></i>
            <span>{{ copied ? 'Copied' : 'Copy' }}</span>
        </button>
    </div>
</template>
