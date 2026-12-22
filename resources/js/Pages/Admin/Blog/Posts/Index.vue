<script setup>
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { ref, onMounted, onUnmounted } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';

const props = defineProps({
    posts: Array,
    aiTier: { type: String, default: 'free' },
    autoBlogStatus: { type: Object, default: () => ({}) },
});

const form = useForm({});
const runningDaily = ref(false);
const nowMs = ref(Date.now());
let tickTimer = null;

onMounted(() => {
    tickTimer = setInterval(() => {
        nowMs.value = Date.now();
    }, 1000);
});

onUnmounted(() => {
    clearInterval(tickTimer);
});

const remainingSeconds = (post) => {
    if (!post?.auto_publish_at || post.is_published || post.auto_publish_cancelled) {
        return 0;
    }
    const diff = Math.floor((new Date(post.auto_publish_at).getTime() - nowMs.value) / 1000);
    return Math.max(0, diff);
};

const formatCountdown = (seconds) => {
    const mins = Math.floor(seconds / 60);
    const secs = seconds % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
};

const stopCountdown = async (post) => {
    try {
        await window.axios.post(route('admin.blog-posts.cancel-countdown', post.id));
        window.toastr?.success('Auto-publish countdown stopped. Kept as draft.');
        router.reload({ only: ['posts'] });
    } catch (e) {
        window.toastr?.error('Failed to stop auto-publish countdown.');
    }
};

const publishNow = async (post) => {
    try {
        await window.axios.post(route('admin.blog-posts.publish-now', post.id));
        window.toastr?.success('Article published immediately.');
        router.reload({ only: ['posts'] });
    } catch (e) {
        window.toastr?.error('Failed to publish article.');
    }
};

const deletePost = (id) => {
    if (confirm('Are you sure you want to delete this post?')) {
        form.delete(route('admin.blog-posts.delete', id));
    }
};

const runAutoBlogNow = async () => {
    runningDaily.value = true;
    try {
        const res = await window.axios.post(route('admin.blog-posts.run-daily'));
        window.toastr?.success(res.data?.message || 'Daily AI blog post generated!');
        router.reload({ only: ['posts', 'autoBlogStatus'] });
    } catch (e) {
        window.toastr?.error(e.response?.data?.message || 'Could not generate daily blog post.');
    } finally {
        runningDaily.value = false;
    }
};
</script>

<template>
    <Head title="Blog Posts - Admin" />

    <AdminLayout>
        <div class="flex flex-wrap items-center justify-between gap-4 mb-8">
            <h1 class="text-4xl font-black italic tracking-tighter">Editorial <span class="text-red">Archive.</span></h1>
            <div class="flex flex-wrap items-center gap-3">
                <button
                    type="button"
                    @click="runAutoBlogNow"
                    :disabled="runningDaily"
                    class="bg-white/5 hover:bg-white/10 border border-white/10 text-white px-6 py-4 rounded-2xl font-bold transition uppercase tracking-widest text-xs flex items-center gap-2.5 disabled:opacity-50"
                >
                    <i :class="runningDaily ? 'fas fa-spinner fa-spin text-red' : 'fas fa-robot text-red'"></i>
                    {{ runningDaily ? 'Generating Post...' : 'Run Auto-Blog Now' }}
                </button>
                <Link :href="route('admin.blog-posts.create')" class="bg-red hover:bg-red-light text-white px-8 py-4 rounded-2xl font-black transition shadow-xl shadow-red/20 uppercase tracking-widest text-xs flex items-center gap-3">
                    <i class="fas fa-plus"></i> New Article
                </Link>
            </div>
        </div>

        <!-- Daily Auto-Blog Status Banner -->
        <div class="mb-8 bg-charcoal-light border border-white/5 rounded-3xl px-6 py-4 flex flex-wrap items-center justify-between gap-4 text-xs">
            <div class="flex flex-wrap items-center gap-3">
                <span
                    :class="autoBlogStatus?.enabled ? 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30' : 'bg-white/5 text-white/40 border-white/10'"
                    class="px-3 py-1 rounded-full border font-black uppercase tracking-widest text-[10px]"
                >
                    Daily Auto-Blog: {{ autoBlogStatus?.enabled ? `Active @ ${autoBlogStatus.time}` : 'Paused' }}
                </span>
                <span
                    :class="aiTier === 'pro' ? 'text-amber-400' : 'text-sky-400'"
                    class="font-bold"
                >
                    {{ aiTier === 'pro' ? 'Pro Tier (Search Grounding + Imagen)' : 'Free Tier (RSS Feeds + Unsplash/Wikimedia)' }}
                </span>
                <span v-if="autoBlogStatus?.last_run?.post_title" class="text-white/50">
                    Last run ({{ autoBlogStatus.last_run.date }}): <strong class="text-white/80">{{ autoBlogStatus.last_run.post_title }}</strong>
                </span>
            </div>
            <Link :href="route('admin.settings.index')" class="text-red hover:underline font-bold">
                Configure Scheduler in Settings →
            </Link>
        </div>

        <div class="grid gap-6">
            <div v-for="post in posts" :key="post.id" class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-6 flex flex-col md:flex-row gap-8 items-center group hover:border-red/30 transition">
                <div class="w-full md:w-48 h-32 rounded-2xl overflow-hidden shrink-0 bg-charcoal relative">
                    <img v-if="post.featured_image" :src="post.featured_image" class="w-full h-full object-cover group-hover:scale-110 transition duration-500" />
                    <div v-else class="w-full h-full flex items-center justify-center text-white/10">
                        <i class="fas fa-image text-4xl"></i>
                    </div>
                    <div v-if="!post.is_published" class="absolute inset-0 bg-charcoal/60 backdrop-blur-sm flex items-center justify-center">
                        <span class="text-[10px] font-black uppercase tracking-widest bg-white/10 px-3 py-1 rounded-full text-white">Draft</span>
                    </div>
                </div>

                <div class="flex-1">
                    <div class="flex flex-wrap items-center gap-3 mb-2">
                        <span class="text-[10px] font-black uppercase tracking-widest text-red bg-red/10 px-3 py-1 rounded-full">
                            {{ post.category?.name }}
                        </span>
                        <span v-if="post.ai_generated" class="text-[10px] font-black uppercase tracking-widest text-amber-400 bg-amber-500/10 border border-amber-500/20 px-2.5 py-0.5 rounded-full">
                            <i class="fas fa-robot mr-1"></i>AI Assisted
                        </span>
                        <span
                            v-if="post.auto_publish_at && !post.is_published && !post.auto_publish_cancelled"
                            class="text-[10px] font-black uppercase tracking-widest text-amber-300 bg-amber-500/15 border border-amber-500/30 px-3 py-1 rounded-full flex items-center gap-1.5"
                        >
                            <i class="fas fa-hourglass-half"></i>
                            Auto-publishes in {{ formatCountdown(remainingSeconds(post)) }}
                        </span>
                        <span
                            v-else-if="post.auto_publish_cancelled && !post.is_published"
                            class="text-[10px] font-bold uppercase tracking-widest text-white/40 bg-white/5 border border-white/10 px-2.5 py-0.5 rounded-full"
                        >
                            Countdown stopped (Manual Draft)
                        </span>
                        <span class="text-[10px] font-bold text-white/20 uppercase tracking-widest">
                            {{ post.published_at ? new Date(post.published_at).toLocaleDateString() : 'Unpublished' }}
                        </span>
                    </div>
                    <h3 class="text-2xl font-bold mb-2">{{ post.title }}</h3>
                    <p class="text-white/40 text-sm line-clamp-1 italic">{{ post.excerpt }}</p>

                    <div v-if="post.auto_publish_at && !post.is_published && !post.auto_publish_cancelled" class="mt-3 flex flex-wrap gap-2">
                        <button
                            type="button"
                            @click="stopCountdown(post)"
                            class="px-3.5 py-1.5 bg-amber-500/15 hover:bg-amber-500/25 border border-amber-500/30 text-amber-300 rounded-xl text-[11px] font-bold transition"
                        >
                            <i class="fas fa-hand-paper mr-1"></i>Stop Auto-Publish
                        </button>
                        <button
                            type="button"
                            @click="publishNow(post)"
                            class="px-3.5 py-1.5 bg-emerald-500/15 hover:bg-emerald-500/25 border border-emerald-500/30 text-emerald-300 rounded-xl text-[11px] font-bold transition"
                        >
                            <i class="fas fa-check mr-1"></i>Publish Now
                        </button>
                    </div>
                </div>

                <div class="flex gap-2 shrink-0">
                    <Link :href="route('admin.blog-posts.edit', post.id)" class="w-12 h-12 bg-white/5 hover:bg-red rounded-2xl flex items-center justify-center transition">
                        <i class="fas fa-edit"></i>
                    </Link>
                    <button @click="deletePost(post.id)" class="w-12 h-12 bg-white/5 hover:bg-red rounded-2xl flex items-center justify-center transition">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </div>

            <div v-if="posts.length === 0" class="py-32 text-center bg-white/5 rounded-[3rem] border border-dashed border-white/10">
                <i class="fas fa-feather text-6xl text-white/5 mb-6"></i>
                <p class="text-white/20 font-bold uppercase tracking-widest italic text-xl">The editorial archive is empty</p>
            </div>
        </div>
    </AdminLayout>
</template>
