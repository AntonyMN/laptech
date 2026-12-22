<script setup>
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { ref, watch, onMounted, onUnmounted } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminSectionTabs from '@/Components/AdminSectionTabs.vue';
import AdminPagination from '@/Components/AdminPagination.vue';

const props = defineProps({
    posts: Object,
    filters: {
        type: Object,
        default: () => ({}),
    },
    aiTier: { type: String, default: 'free' },
    autoBlogStatus: { type: Object, default: () => ({}) },
});

const blogTabs = [
    { label: 'Articles', href: route('admin.blog-posts.index'), icon: 'fas fa-feather', active: true },
    { label: 'Blog Categories', href: route('admin.blog-categories.index'), icon: 'fas fa-folder-open', active: false },
];

const search = ref(props.filters?.search ?? '');
const statusFilter = ref(props.filters?.status ?? 'all');

let searchTimer = null;
const applyFilters = () => {
    router.get(
        route('admin.blog-posts.index'),
        {
            search: search.value || undefined,
            status: statusFilter.value !== 'all' ? statusFilter.value : undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyFilters, 300);
});

const form = useForm({});
const runningDaily = ref(false);
const readingPost = ref(null);
const refetchingImageId = ref(null);
const regeneratingContentId = ref(null);
const imageSearchHint = ref('');
const contentGuidance = ref('');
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

const openReader = (post) => {
    readingPost.value = post;
    imageSearchHint.value = post?.generation_meta?.image_query || '';
    contentGuidance.value = '';
};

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

const refetchPostImage = async (post, customQuery = '') => {
    refetchingImageId.value = post.id;
    try {
        const res = await window.axios.post(route('admin.blog-posts.refetch-image', post.id), {
            query: customQuery || null,
        });
        if (res.data?.post && readingPost.value?.id === post.id) {
            readingPost.value = res.data.post;
        }
        window.toastr?.success(res.data?.message || 'Fetched a new featured image.');
        router.reload({ only: ['posts'] });
    } catch (e) {
        window.toastr?.error(e.response?.data?.message || 'Could not fetch a replacement image.');
    } finally {
        refetchingImageId.value = null;
    }
};

const regeneratePostContent = async (post, guidance = '') => {
    regeneratingContentId.value = post.id;
    try {
        const res = await window.axios.post(route('admin.blog-posts.regenerate-content', post.id), {
            guidance: guidance || null,
        });
        if (res.data?.post && readingPost.value?.id === post.id) {
            readingPost.value = res.data.post;
        }
        window.toastr?.success(res.data?.message || 'Article content regenerated.');
        router.reload({ only: ['posts'] });
    } catch (e) {
        window.toastr?.error(e.response?.data?.message || 'Failed to regenerate article content.');
    } finally {
        regeneratingContentId.value = null;
    }
};

const stopCountdown = async (post) => {
    try {
        await window.axios.post(route('admin.blog-posts.cancel-countdown', post.id));
        window.toastr?.success('Auto-publish countdown stopped. Kept as draft.');
        if (readingPost.value?.id === post.id) {
            readingPost.value = { ...post, auto_publish_cancelled: true, auto_publish_at: null };
        }
        router.reload({ only: ['posts'] });
    } catch (e) {
        window.toastr?.error('Failed to stop auto-publish countdown.');
    }
};

const publishNow = async (post) => {
    try {
        await window.axios.post(route('admin.blog-posts.publish-now', post.id));
        window.toastr?.success('Article published immediately.');
        if (readingPost.value?.id === post.id) {
            readingPost.value = { ...post, is_published: true, auto_publish_at: null };
        }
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

    <AdminLayout title="Blog Posts">
        <AdminSectionTabs :tabs="blogTabs" />

        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <h1 class="text-3xl font-black italic tracking-tighter">Editorial <span class="text-red">Archive.</span></h1>
            <div class="flex flex-wrap items-center gap-3">
                <div class="relative">
                    <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-white/30 text-xs"></i>
                    <input
                        v-model="search"
                        type="text"
                        placeholder="Search articles..."
                        class="bg-charcoal-light border border-white/10 rounded-xl pl-9 pr-4 py-2.5 text-sm w-52 text-white placeholder-white/30 focus:outline-none focus:border-red transition"
                    />
                </div>
                <select
                    v-model="statusFilter"
                    @change="applyFilters"
                    class="bg-charcoal-light border border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-white focus:outline-none focus:border-red transition"
                >
                    <option value="all">All Statuses</option>
                    <option value="published">Published</option>
                    <option value="draft">Drafts</option>
                </select>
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
            <Link :href="route('admin.settings.index', { tab: 'blog' })" class="text-red hover:underline font-bold">
                Configure Scheduler in Settings →
            </Link>
        </div>

        <div class="grid gap-6">
            <div v-for="post in (posts.data || [])" :key="post.id" class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-6 flex flex-col md:flex-row gap-8 items-center group hover:border-red/30 transition">
                <button
                    type="button"
                    @click="openReader(post)"
                    class="w-full md:w-48 h-32 rounded-2xl overflow-hidden shrink-0 bg-charcoal relative text-left cursor-pointer"
                    title="Read full article"
                >
                    <img v-if="post.featured_image" :src="post.featured_image" :alt="post.title" class="w-full h-full object-cover group-hover:scale-105 transition duration-500" />
                    <div v-else class="w-full h-full flex flex-col items-center justify-center text-white/15 gap-1">
                        <i class="fas fa-image text-3xl"></i>
                        <span class="text-[9px] uppercase tracking-widest">No Image</span>
                    </div>
                    <span
                        v-if="!post.is_published"
                        class="absolute top-2.5 left-2.5 text-[10px] font-black uppercase tracking-widest bg-black/75 border border-white/20 px-2.5 py-0.5 rounded-full text-amber-300 shadow"
                    >
                        Draft
                    </span>
                    <div
                        v-if="refetchingImageId === post.id"
                        class="absolute inset-0 bg-black/75 flex flex-col items-center justify-center gap-1.5 text-[11px] font-bold text-white"
                    >
                        <i class="fas fa-spinner fa-spin text-sky-400 text-base"></i>
                        <span>Fetching Image...</span>
                    </div>
                </button>

                <div class="flex-1 min-w-0">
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
                    <h3
                        @click="openReader(post)"
                        class="text-2xl font-bold mb-2 cursor-pointer hover:text-red transition"
                    >
                        {{ post.title }}
                    </h3>
                    <p class="text-white/40 text-sm line-clamp-1 italic">{{ post.excerpt }}</p>

                    <div class="mt-3 flex flex-wrap gap-2">
                        <button
                            type="button"
                            @click="openReader(post)"
                            class="px-3.5 py-1.5 bg-white/5 hover:bg-white/10 border border-white/10 text-white/80 rounded-xl text-[11px] font-bold transition"
                        >
                            <i class="fas fa-book-open mr-1.5 text-red"></i>Read Content
                        </button>
                        <button
                            type="button"
                            @click="refetchPostImage(post)"
                            :disabled="refetchingImageId === post.id"
                            class="px-3.5 py-1.5 bg-sky-500/10 hover:bg-sky-500/20 border border-sky-500/25 text-sky-300 rounded-xl text-[11px] font-bold transition disabled:opacity-40"
                        >
                            <i :class="refetchingImageId === post.id ? 'fas fa-spinner fa-spin mr-1.5' : 'fas fa-sync-alt mr-1.5'"></i>
                            Refetch Image
                        </button>
                        <button
                            type="button"
                            @click="regeneratePostContent(post)"
                            :disabled="regeneratingContentId === post.id"
                            class="px-3.5 py-1.5 bg-red/10 hover:bg-red/20 border border-red/25 text-red-light rounded-xl text-[11px] font-bold transition disabled:opacity-40"
                        >
                            <i :class="regeneratingContentId === post.id ? 'fas fa-spinner fa-spin mr-1.5' : 'fas fa-wand-magic-sparkles mr-1.5'"></i>
                            {{ regeneratingContentId === post.id ? 'Regenerating...' : 'Regenerate Content' }}
                        </button>
                        <button
                            v-if="post.auto_publish_at && !post.is_published && !post.auto_publish_cancelled"
                            type="button"
                            @click="stopCountdown(post)"
                            class="px-3.5 py-1.5 bg-amber-500/15 hover:bg-amber-500/25 border border-amber-500/30 text-amber-300 rounded-xl text-[11px] font-bold transition"
                        >
                            <i class="fas fa-hand-paper mr-1"></i>Stop Auto-Publish
                        </button>
                        <button
                            v-if="!post.is_published"
                            type="button"
                            @click="publishNow(post)"
                            class="px-3.5 py-1.5 bg-emerald-500/15 hover:bg-emerald-500/25 border border-emerald-500/30 text-emerald-300 rounded-xl text-[11px] font-bold transition"
                        >
                            <i class="fas fa-check mr-1"></i>Publish Now
                        </button>
                    </div>
                </div>

                <div class="flex gap-2 shrink-0">
                    <button @click="openReader(post)" title="Read Article" class="w-12 h-12 bg-white/5 hover:bg-white/10 rounded-2xl flex items-center justify-center transition">
                        <i class="fas fa-eye"></i>
                    </button>
                    <Link :href="route('admin.blog-posts.edit', post.id)" title="Edit Article" class="w-12 h-12 bg-white/5 hover:bg-red rounded-2xl flex items-center justify-center transition">
                        <i class="fas fa-edit"></i>
                    </Link>
                    <button @click="deletePost(post.id)" title="Delete Article" class="w-12 h-12 bg-white/5 hover:bg-red rounded-2xl flex items-center justify-center transition">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </div>

            <div v-if="!posts.data || posts.data.length === 0" class="py-24 text-center bg-white/5 rounded-[2.5rem] border border-dashed border-white/10">
                <i class="fas fa-feather text-5xl text-white/10 mb-4"></i>
                <p class="text-white/30 font-bold uppercase tracking-widest italic text-lg">No matching articles found</p>
            </div>
        </div>

        <div v-if="posts.last_page > 1" class="mt-6 bg-charcoal-light border border-white/5 rounded-2xl overflow-hidden">
            <AdminPagination :paginator="posts" />
        </div>

        <!-- Full Article Reader Modal -->
        <Teleport to="body">
            <div v-if="readingPost" class="fixed inset-0 z-[80] flex items-center justify-center p-4 sm:p-6 overflow-y-auto">
                <div class="fixed inset-0 bg-black/85 backdrop-blur-sm" @click="readingPost = null"></div>

                <div class="relative w-full max-w-4xl bg-charcoal-light border border-white/10 rounded-[2rem] shadow-2xl text-white overflow-hidden z-10 flex flex-col max-h-[90vh]">
                    <div class="px-8 py-5 border-b border-white/10 flex items-center justify-between gap-4 bg-charcoal/70">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <span class="text-[10px] font-black uppercase tracking-widest text-red bg-red/10 px-3 py-1 rounded-full">
                                {{ readingPost.category?.name || 'Blog' }}
                            </span>
                            <span
                                :class="readingPost.is_published ? 'text-emerald-400 bg-emerald-500/10 border-emerald-500/25' : 'text-amber-300 bg-amber-500/10 border-amber-500/25'"
                                class="text-[10px] font-black uppercase tracking-widest px-3 py-1 rounded-full border"
                            >
                                {{ readingPost.is_published ? 'Published' : 'Draft' }}
                            </span>
                            <span
                                v-if="readingPost.auto_publish_at && !readingPost.is_published && !readingPost.auto_publish_cancelled"
                                class="text-[10px] font-black uppercase tracking-widest text-amber-300 bg-amber-500/15 border border-amber-500/30 px-3 py-1 rounded-full"
                            >
                                Auto-publishes in {{ formatCountdown(remainingSeconds(readingPost)) }}
                            </span>
                        </div>

                        <button
                            type="button"
                            @click="readingPost = null"
                            class="w-9 h-9 rounded-xl bg-white/5 hover:bg-white/10 flex items-center justify-center text-white/50 hover:text-white transition"
                        >
                            <i class="fas fa-times"></i>
                        </button>
                    </div>

                    <div class="p-8 overflow-y-auto flex-1 space-y-6">
                        <!-- Image Preview + Quick Refetch Bar -->
                        <div class="space-y-3">
                            <div class="relative rounded-2xl overflow-hidden border border-white/10 bg-charcoal">
                                <img
                                    v-if="readingPost.featured_image"
                                    :src="readingPost.featured_image"
                                    :alt="readingPost.title"
                                    class="w-full max-h-80 object-cover"
                                />
                                <div v-else class="h-44 flex items-center justify-center text-white/25 text-xs">
                                    No featured image yet
                                </div>
                                <div v-if="refetchingImageId === readingPost.id" class="absolute inset-0 bg-black/75 flex items-center justify-center gap-2 text-sm font-bold">
                                    <i class="fas fa-spinner fa-spin text-sky-400"></i>
                                    Fetching new replacement photo...
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 bg-charcoal border border-white/10 rounded-2xl p-2.5">
                                <input
                                    v-model="imageSearchHint"
                                    type="text"
                                    placeholder="Image search keywords (e.g. modern office laptop setup)..."
                                    class="flex-1 min-w-[200px] bg-transparent border-0 text-xs text-white focus:ring-0 px-2"
                                />
                                <button
                                    type="button"
                                    @click="refetchPostImage(readingPost, imageSearchHint)"
                                    :disabled="refetchingImageId === readingPost.id"
                                    class="px-4 py-2 bg-sky-600 hover:bg-sky-500 text-white rounded-xl text-xs font-bold transition disabled:opacity-40 flex items-center gap-1.5"
                                >
                                    <i :class="refetchingImageId === readingPost.id ? 'fas fa-spinner fa-spin' : 'fas fa-sync-alt'"></i>
                                    {{ aiTier === 'pro' ? 'Regenerate / Refetch Image' : 'Refetch Unsplash Image' }}
                                </button>
                            </div>
                        </div>

                        <h2 class="text-2xl sm:text-3xl font-black leading-tight">{{ readingPost.title }}</h2>

                        <p v-if="readingPost.excerpt" class="text-sm text-white/60 italic border-l-2 border-red pl-4">
                            {{ readingPost.excerpt }}
                        </p>

                        <!-- Quick Regenerate Content Guidance Bar -->
                        <div class="flex flex-wrap items-center gap-2 bg-charcoal border border-white/10 rounded-2xl p-2.5">
                            <input
                                v-model="contentGuidance"
                                type="text"
                                placeholder="Optional rewrite instruction (e.g. focus more on SME servers, add buyer tips)..."
                                class="flex-1 min-w-[220px] bg-transparent border-0 text-xs text-white focus:ring-0 px-2"
                            />
                            <button
                                type="button"
                                @click="regeneratePostContent(readingPost, contentGuidance)"
                                :disabled="regeneratingContentId === readingPost.id"
                                class="px-4 py-2 bg-red/20 hover:bg-red/30 border border-red/30 text-red-light rounded-xl text-xs font-bold transition disabled:opacity-40 flex items-center gap-1.5"
                            >
                                <i :class="regeneratingContentId === readingPost.id ? 'fas fa-spinner fa-spin' : 'fas fa-wand-magic-sparkles'"></i>
                                {{ regeneratingContentId === readingPost.id ? 'Regenerating...' : 'Regenerate Content' }}
                            </button>
                        </div>

                        <div v-if="readingPost.source_url" class="text-xs text-white/40 flex items-center gap-2">
                            <i class="fas fa-link text-sky-400"></i>
                            <span>RSS Context:</span>
                            <a :href="readingPost.source_url" target="_blank" rel="noopener noreferrer" class="text-sky-400 hover:underline truncate">
                                {{ readingPost.source_url }}
                            </a>
                        </div>

                        <div
                            class="laptech-prose laptech-prose-dark pt-4 border-t border-white/10"
                            v-html="readingPost.content"
                        ></div>
                    </div>

                    <div class="px-8 py-4 border-t border-white/10 bg-charcoal/70 flex flex-wrap items-center justify-between gap-3">
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-if="readingPost.auto_publish_at && !readingPost.is_published && !readingPost.auto_publish_cancelled"
                                type="button"
                                @click="stopCountdown(readingPost)"
                                class="px-4 py-2 bg-amber-500/15 hover:bg-amber-500/25 border border-amber-500/30 text-amber-300 rounded-xl text-xs font-bold transition"
                            >
                                <i class="fas fa-hand-paper mr-1.5"></i>Stop Auto-Publish
                            </button>
                            <button
                                v-if="!readingPost.is_published"
                                type="button"
                                @click="publishNow(readingPost)"
                                class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-bold transition"
                            >
                                <i class="fas fa-check mr-1.5"></i>Publish Now
                            </button>
                        </div>

                        <div class="flex items-center gap-3">
                            <button
                                type="button"
                                @click="readingPost = null"
                                class="px-5 py-2.5 rounded-xl text-xs font-bold text-white/60 hover:text-white"
                            >
                                Close
                            </button>
                            <Link
                                :href="route('admin.blog-posts.edit', readingPost.id)"
                                class="px-6 py-2.5 bg-red hover:bg-red-light text-white rounded-xl text-xs font-bold transition flex items-center gap-2"
                            >
                                <i class="fas fa-edit"></i>
                                Edit / Update Article
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
    </AdminLayout>
</template>
