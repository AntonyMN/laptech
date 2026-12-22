<script setup>
import { Head, useForm, Link } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import QuillEditor from '@/Components/QuillEditor.vue';
import AiBlogStudio from '@/Components/AiBlogStudio.vue';

const props = defineProps({
    categories: Array,
    aiTier: { type: String, default: 'free' },
    rssFeedsCount: { type: Number, default: 0 },
    aiDefaults: { type: Object, default: () => ({}) },
    calendarContext: { type: Object, default: () => ({}) },
});

const form = useForm({
    blog_category_id: props.categories?.[0]?.id || '',
    title: '',
    slug: '',
    excerpt: '',
    content: '',
    image_file: null,
    featured_image: '',
    is_published: false,
    ai_generated: false,
    source_url: '',
    generation_meta: null,
});

const localFilePreview = ref(null);
const previewUrl = computed(() => localFilePreview.value || form.featured_image || null);

const onFileSelected = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    form.image_file = file;
    form.featured_image = '';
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
    if (payload.slug) {
        form.slug = payload.slug;
    } else if (payload.title) {
        generateSlug();
    }
    if (payload.excerpt) form.excerpt = payload.excerpt;
    if (payload.content) form.content = payload.content;
    if (payload.featured_image) onImageResolved(payload.featured_image);
    form.ai_generated = true;
    form.source_url = payload.source_url || '';
    form.generation_meta = payload.meta || null;
};

const submitAs = (publishNow) => {
    form.is_published = publishNow;
    form.post(route('admin.blog-posts.store'));
};
</script>

<template>
    <Head title="Create Blog Post - Admin" />

    <AdminLayout>
        <div class="flex items-center gap-6 mb-10">
            <Link :href="route('admin.blog-posts.index')" class="w-12 h-12 bg-white/5 hover:bg-white/10 rounded-2xl flex items-center justify-center transition">
                <i class="fas fa-arrow-left"></i>
            </Link>
            <div>
                <h1 class="text-4xl font-black italic tracking-tighter">New <span class="text-red">Article.</span></h1>
                <p class="text-xs text-white/40 mt-1">Generate an AI draft tuned to your target audience &amp; market, review in the editor, then save draft or publish.</p>
            </div>
        </div>

        <div class="space-y-8">
            <AiBlogStudio
                :ai-tier="aiTier"
                :initial-title="form.title"
                :ai-defaults="aiDefaults"
                :rss-feeds-count="rssFeedsCount"
                :calendar-context="calendarContext"
                @generated="handleAiGenerated"
                @image-selected="onImageResolved"
            />

            <form @submit.prevent="submitAs(form.is_published)" class="grid lg:grid-cols-3 gap-10">
                <div class="lg:col-span-2 space-y-8">
                    <div class="bg-charcoal-light border border-white/5 rounded-[3rem] p-10 space-y-8">
                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Title</label>
                            <input v-model="form.title" @input="generateSlug" type="text" placeholder="The Future of Enterprise Infrastructure..." class="w-full bg-charcoal border border-white/5 rounded-2xl p-5 text-xl font-bold focus:border-red focus:ring-red transition" required />
                        </div>

                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Slug</label>
                            <input v-model="form.slug" type="text" placeholder="future-of-enterprise-infrastructure" class="w-full bg-charcoal border border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition" required />
                        </div>

                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Excerpt</label>
                            <textarea v-model="form.excerpt" rows="3" placeholder="Brief summary for listings..." class="w-full bg-charcoal border border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition"></textarea>
                        </div>

                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Article Body (WYSIWYG Review)</label>
                            <QuillEditor v-model="form.content" placeholder="Write or generate article content above, then review and refine here..." />
                        </div>
                    </div>
                </div>

                <div class="space-y-8">
                    <div class="bg-charcoal-light border border-white/5 rounded-[3rem] p-8 space-y-6">
                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Category</label>
                            <select v-model="form.blog_category_id" class="w-full bg-charcoal border border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition" required>
                                <option value="">Select Category</option>
                                <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                            </select>
                        </div>

                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Featured Image</label>
                            <div v-if="previewUrl" class="rounded-2xl overflow-hidden h-44 bg-charcoal border border-white/10 mb-2">
                                <img :src="previewUrl" alt="Featured preview" class="w-full h-full object-cover" />
                            </div>
                            <div class="relative group h-28 bg-charcoal border border-dashed border-white/10 hover:border-red/40 rounded-2xl flex items-center justify-center overflow-hidden transition">
                                <input @input="onFileSelected" type="file" accept="image/*" class="absolute inset-0 opacity-0 cursor-pointer z-10" />
                                <div class="text-center">
                                    <i class="fas fa-cloud-upload-alt text-2xl text-white/20 mb-1 group-hover:text-red transition"></i>
                                    <p class="text-[10px] font-bold text-white/40 uppercase tracking-widest">
                                        {{ previewUrl ? 'Upload Custom Replacement' : 'Click to Upload Image' }}
                                    </p>
                                </div>
                            </div>
                            <input
                                v-model="form.featured_image"
                                type="text"
                                placeholder="/storage/blog/... or https://..."
                                class="w-full bg-charcoal border border-white/5 rounded-xl px-3 py-2 text-xs text-white/70 focus:border-red focus:ring-0"
                            />
                        </div>

                        <div v-if="form.ai_generated" class="p-3 bg-white/5 border border-white/10 rounded-xl text-[11px] text-white/60 flex items-center gap-2">
                            <i class="fas fa-robot text-red"></i>
                            <span>AI-assisted draft ready for review</span>
                        </div>

                        <div class="space-y-3 pt-2">
                            <button
                                type="button"
                                @click="submitAs(true)"
                                :disabled="form.processing"
                                class="w-full bg-red hover:bg-red-light text-white font-black py-4 rounded-2xl transition shadow-xl shadow-red/20 uppercase tracking-widest text-xs"
                            >
                                {{ form.processing && form.is_published ? 'Publishing...' : 'Publish Article Now' }}
                            </button>
                            <button
                                type="button"
                                @click="submitAs(false)"
                                :disabled="form.processing"
                                class="w-full bg-white/5 hover:bg-white/10 border border-white/10 text-white font-bold py-3.5 rounded-2xl transition uppercase tracking-widest text-xs"
                            >
                                {{ form.processing && !form.is_published ? 'Saving Draft...' : 'Save as Draft' }}
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </AdminLayout>
</template>
