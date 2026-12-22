<script setup>
import { Head, useForm, Link, router } from '@inertiajs/vue3';
import { ref, computed, onMounted, onUnmounted } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import QuillEditor from '@/Components/QuillEditor.vue';
import AiBlogStudio from '@/Components/AiBlogStudio.vue';

const props = defineProps({
    post: Object,
    categories: Array,
    aiTier: { type: String, default: 'free' },
    rssFeedsCount: { type: Number, default: 0 },
    aiDefaults: { type: Object, default: () => ({}) },
    calendarContext: { type: Object, default: () => ({}) },
});

const contentMode = ref('wysiwyg'); // 'wysiwyg' | 'html' | 'preview'
const refetchingImage = ref(false);
const regeneratingContent = ref(false);
const imageRefetchQuery = ref(props.post?.generation_meta?.image_query || '');
const nowMs = ref(Date.now());
let timer = null;
onMounted(() => { timer = setInterval(() => { nowMs.value = Date.now(); }, 1000); });
onUnmounted(() => clearInterval(timer));

const hasPendingCountdown = computed(() =>
    Boolean(props.post?.auto_publish_at && !props.post?.is_published && !props.post?.auto_publish_cancelled)
);
const countdownFormatted = computed(() => {
    if (!hasPendingCountdown.value) return '';
    const diff = Math.max(0, Math.floor((new Date(props.post.auto_publish_at).getTime() - nowMs.value) / 1000));
    const m = Math.floor(diff / 60);
    const s = diff % 60;
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
});

const stopCountdown = async () => {
    try {
        await window.axios.post(route('admin.blog-posts.cancel-countdown', props.post.id));
        window.toastr?.success('Auto-publish countdown stopped. Saved as draft.');
        router.reload({ only: ['post'] });
    } catch (e) {
        window.toastr?.error('Could not stop countdown.');
    }
};

const publishNow = async () => {
    try {
        await window.axios.post(route('admin.blog-posts.publish-now', props.post.id));
        window.toastr?.success('Article published!');
        router.reload({ only: ['post'] });
    } catch (e) {
        window.toastr?.error('Could not publish article.');
    }
};

const refetchFeaturedImage = async () => {
    refetchingImage.value = true;
    try {
        const res = await window.axios.post(route('admin.blog-posts.generate-image'), {
            title: form.title || props.post.title,
            query: imageRefetchQuery.value || form.title || props.post.title,
            mode: 'auto',
            refetch: true,
        });
        if (res.data?.featured_image) {
            onImageResolved(res.data.featured_image);
            window.toastr?.success('Loaded a fresh featured image. Click Update Article to save.');
        }
    } catch (e) {
        window.toastr?.error(e.response?.data?.message || 'Could not fetch another image.');
    } finally {
        refetchingImage.value = false;
    }
};

const regenerateContentQuick = async () => {
    regeneratingContent.value = true;
    try {
        const res = await window.axios.post(route('admin.blog-posts.regenerate-content', props.post.id), {
            guidance: '',
        });
        if (res.data?.post) {
            form.title = res.data.post.title || form.title;
            form.excerpt = res.data.post.excerpt || form.excerpt;
            form.content = res.data.post.content || form.content;
            contentMode.value = 'preview';
            window.toastr?.success('Article content regenerated!');
        }
    } catch (e) {
        window.toastr?.error(e.response?.data?.message || 'Failed to regenerate content.');
    } finally {
        regeneratingContent.value = false;
    }
};

const form = useForm({
    blog_category_id: props.post.blog_category_id,
    title: props.post.title,
    slug: props.post.slug,
    excerpt: props.post.excerpt,
    content: props.post.content,
    image_file: null,
    featured_image: props.post.featured_image || '',
    is_published: Boolean(props.post.is_published),
    ai_generated: Boolean(props.post.ai_generated),
    source_url: props.post.source_url || '',
    generation_meta: props.post.generation_meta || null,
    _method: 'PATCH',
});

const localFilePreview = ref(null);
const previewUrl = computed(() => localFilePreview.value || form.featured_image || null);

const onFileSelected = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    form.image_file = file;
    if (localFilePreview.value) URL.revokeObjectURL(localFilePreview.value);
    localFilePreview.value = URL.createObjectURL(file);
};

const onImageResolved = (path) => {
    form.featured_image = path;
    form.image_file = null;
    if (localFilePreview.value) {
        URL.revokeObjectURL(localFilePreview.value);
        localFilePreview.value = null;
    }
};

const generateSlug = () => {
    form.slug = form.title.toLowerCase().trim().replace(/[^\w\s-]/g, '').replace(/[\s_-]+/g, '-');
};

const handleAiGenerated = (payload) => {
    if (payload.title) form.title = payload.title;
    if (payload.excerpt) form.excerpt = payload.excerpt;
    if (payload.content) form.content = payload.content;
    if (payload.featured_image) onImageResolved(payload.featured_image);
    form.ai_generated = true;
    form.source_url = payload.source_url || form.source_url;
    form.generation_meta = payload.meta || form.generation_meta;
};

const submit = () => {
    form.post(route('admin.blog-posts.update', props.post.id));
};
</script>

<template>
    <Head title="Edit Blog Post - Admin" />

    <AdminLayout :title="'Edit: ' + post.title">
        <div class="flex items-center gap-6 mb-10">
            <Link :href="route('admin.blog-posts.index')" class="w-12 h-12 bg-white/5 hover:bg-white/10 rounded-2xl flex items-center justify-center transition">
                <i class="fas fa-arrow-left"></i>
            </Link>
            <div>
                <h1 class="text-4xl font-black italic tracking-tighter">Edit <span class="text-red">Article.</span></h1>
                <p class="text-xs text-white/40 mt-1">Refine manually or regenerate sections &amp; featured artwork using AI Blog Studio.</p>
            </div>
        </div>

        <div class="space-y-8">
            <div v-if="hasPendingCountdown" class="bg-amber-500/10 border border-amber-500/30 rounded-3xl px-6 py-4 flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-center gap-3 text-amber-300 text-sm">
                    <i class="fas fa-hourglass-half text-lg"></i>
                    <div>
                        <div class="font-bold">Soft HITL Countdown Active — Auto-publishes in {{ countdownFormatted }}</div>
                        <div class="text-xs text-amber-200/70">Review the AI draft below. Stop the countdown to keep editing privately, or publish now.</div>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="stopCountdown" class="px-4 py-2 bg-amber-500/20 hover:bg-amber-500/30 text-amber-200 rounded-xl text-xs font-bold transition">
                        Stop Countdown
                    </button>
                    <button type="button" @click="publishNow" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-bold transition">
                        Publish Now
                    </button>
                </div>
            </div>

            <AiBlogStudio
                :ai-tier="aiTier"
                :initial-title="form.title"
                :ai-defaults="aiDefaults"
                :rss-feeds-count="rssFeedsCount"
                :calendar-context="calendarContext"
                :default-expanded="false"
                @generated="handleAiGenerated"
                @image-selected="onImageResolved"
            />

            <form @submit.prevent="submit" class="grid lg:grid-cols-3 gap-10">
                <div class="lg:col-span-2 space-y-8">
                    <div class="bg-charcoal-light border border-white/5 rounded-[3rem] p-10 space-y-8">
                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Title</label>
                            <input v-model="form.title" @input="generateSlug" type="text" placeholder="Title" class="w-full bg-charcoal border border-white/5 rounded-2xl p-5 text-xl font-bold focus:border-red focus:ring-red transition" required />
                        </div>

                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Slug</label>
                            <input v-model="form.slug" type="text" placeholder="slug" class="w-full bg-charcoal border border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition" required />
                        </div>

                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Excerpt</label>
                            <textarea v-model="form.excerpt" rows="3" placeholder="summary" class="w-full bg-charcoal border border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition"></textarea>
                        </div>

                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="text-xs font-bold uppercase tracking-widest text-white/30">Content</label>
                                <div class="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        @click="regenerateContentQuick"
                                        :disabled="regeneratingContent"
                                        class="px-3 py-1.5 rounded-xl bg-red/15 hover:bg-red/25 border border-red/30 text-red-light text-xs font-bold transition disabled:opacity-40 flex items-center gap-1.5"
                                    >
                                        <i :class="regeneratingContent ? 'fas fa-spinner fa-spin' : 'fas fa-wand-magic-sparkles'"></i>
                                        {{ regeneratingContent ? 'Regenerating...' : 'Regenerate Content' }}
                                    </button>
                                    <div class="flex items-center gap-1 bg-charcoal border border-white/10 rounded-xl p-1 text-xs">
                                        <button type="button" @click="contentMode = 'wysiwyg'" :class="contentMode === 'wysiwyg' ? 'bg-red text-white' : 'text-white/50 hover:text-white'" class="px-3 py-1 rounded-lg font-bold transition">
                                            Editor
                                        </button>
                                        <button type="button" @click="contentMode = 'preview'" :class="contentMode === 'preview' ? 'bg-red text-white' : 'text-white/50 hover:text-white'" class="px-3 py-1 rounded-lg font-bold transition">
                                            Read View
                                        </button>
                                        <button type="button" @click="contentMode = 'html'" :class="contentMode === 'html' ? 'bg-red text-white' : 'text-white/50 hover:text-white'" class="px-3 py-1 rounded-lg font-bold transition">
                                            HTML Source
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <QuillEditor v-if="contentMode === 'wysiwyg'" v-model="form.content" />
                            <div
                                v-else-if="contentMode === 'preview'"
                                class="laptech-prose laptech-prose-dark bg-charcoal border border-white/10 rounded-2xl p-6 min-h-[280px]"
                                v-html="form.content"
                            ></div>
                            <textarea
                                v-else
                                v-model="form.content"
                                rows="14"
                                class="w-full bg-charcoal border border-white/10 rounded-2xl p-4 font-mono text-xs text-white focus:border-red focus:ring-0"
                            ></textarea>
                        </div>
                    </div>
                </div>

                <div class="space-y-8">
                    <div class="bg-charcoal-light border border-white/5 rounded-[3rem] p-8 space-y-6">
                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Category</label>
                            <select v-model="form.blog_category_id" class="w-full bg-charcoal border border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition" required>
                                <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                            </select>
                        </div>

                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Featured Image</label>
                            <div v-if="previewUrl" class="mb-3 rounded-2xl overflow-hidden h-40 relative group border border-white/10">
                                <img :src="previewUrl" class="w-full h-full object-cover" />
                            </div>
                            <div class="relative h-24 bg-charcoal border border-dashed border-white/10 hover:border-red/40 rounded-2xl flex items-center justify-center overflow-hidden transition">
                                <input @input="onFileSelected" type="file" accept="image/*" class="absolute inset-0 opacity-0 cursor-pointer z-10" />
                                <div class="text-center">
                                    <i class="fas fa-cloud-upload-alt text-xl text-white/20 mb-1"></i>
                                    <p class="text-[9px] font-bold text-white/30 uppercase tracking-widest">Upload Replacement</p>
                                </div>
                            </div>
                            <input
                                v-model="form.featured_image"
                                type="text"
                                placeholder="/storage/blog/... or https://..."
                                class="w-full bg-charcoal border border-white/5 rounded-xl px-3 py-2 text-xs text-white/70 focus:border-red focus:ring-0"
                            />
                            <div class="pt-2 space-y-2">
                                <input
                                    v-model="imageRefetchQuery"
                                    type="text"
                                    placeholder="Optional search query for new image..."
                                    class="w-full bg-charcoal border border-white/10 rounded-xl px-3 py-2 text-xs text-white focus:border-sky-400 focus:ring-0"
                                />
                                <button
                                    type="button"
                                    @click="refetchFeaturedImage"
                                    :disabled="refetchingImage"
                                    class="w-full py-2.5 bg-sky-600/20 hover:bg-sky-600/30 border border-sky-500/30 text-sky-300 rounded-xl text-xs font-bold transition flex items-center justify-center gap-2 disabled:opacity-40"
                                >
                                    <i :class="refetchingImage ? 'fas fa-spinner fa-spin' : 'fas fa-sync-alt'"></i>
                                    {{ refetchingImage ? 'Fetching New Image...' : 'Refetch Another Image' }}
                                </button>
                            </div>
                        </div>

                        <div class="flex items-center justify-between p-4 bg-white/5 rounded-2xl">
                            <span class="text-sm font-bold">Published</span>
                            <button type="button" @click="form.is_published = !form.is_published" :class="form.is_published ? 'bg-red' : 'bg-white/10'" class="w-12 h-6 rounded-full relative transition duration-300">
                                <div :class="form.is_published ? 'translate-x-6' : 'translate-x-1'" class="absolute top-1 w-4 h-4 bg-white rounded-full transition-transform duration-300"></div>
                            </button>
                        </div>

                        <button type="submit" class="w-full bg-red hover:bg-red-light text-white font-black py-5 rounded-2xl transition shadow-xl shadow-red/20 uppercase tracking-widest text-sm" :disabled="form.processing">
                            {{ form.processing ? 'Updating...' : 'Update Article' }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </AdminLayout>
</template>
