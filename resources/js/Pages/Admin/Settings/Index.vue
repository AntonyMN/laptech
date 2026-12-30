<script setup>
import { ref, computed } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminSectionTabs from '@/Components/AdminSectionTabs.vue';
import { useForm, router } from '@inertiajs/vue3';
import { formatCurrency } from '@/composables/useCurrency';

const initialTab = (() => {
    if (typeof window === 'undefined') return 'general';
    const param = new URLSearchParams(window.location.search).get('tab');
    return ['general', 'ai', 'blog'].includes(param) ? param : 'general';
})();

const activeTab = ref(initialTab);

const settingsTabs = [
    { key: 'general', label: 'General & Branding', icon: 'fas fa-palette' },
    { key: 'ai', label: 'Gemini AI & Models', icon: 'fas fa-brain' },
    { key: 'blog', label: 'Blog Automation & Feeds', icon: 'fas fa-calendar-check' },
];

const props = defineProps({
    settings: {
        type: Object,
        required: true,
    },
    currencies: {
        type: Array,
        default: () => [],
    },
    gemini_models: {
        type: Array,
        default: () => [],
    },
    gemini_content_models: {
        type: Array,
        default: () => [],
    },
    gemini_image_models: {
        type: Array,
        default: () => [],
    },
    blogCategories: {
        type: Array,
        default: () => [],
    },
    defaultRssFeeds: {
        type: Array,
        default: () => [],
    },
    mobileApp: {
        type: Object,
        default: () => ({}),
    },
});

const contentModels = ref(
    props.gemini_content_models?.length ? props.gemini_content_models : (props.gemini_models?.length ? props.gemini_models : [
        { id: 'gemini-2.0-flash', name: 'Gemini 2.0 Flash', description: 'Next generation multimodal workhorse with low latency (Recommended)', is_recommended: true },
        { id: 'gemini-1.5-flash', name: 'Gemini 1.5 Flash', description: 'Fast, lightweight and cost-efficient for high frequency tasks', is_recommended: false },
        { id: 'gemini-1.5-pro', name: 'Gemini 1.5 Pro', description: 'Advanced reasoning, long context window and complex tasks', is_recommended: false },
        { id: 'gemini-2.5-flash', name: 'Gemini 2.5 Flash', description: 'Latest experimental model for cutting edge generation', is_recommended: false },
    ])
);

const imageModels = ref(
    props.gemini_image_models?.length ? props.gemini_image_models : [
        { id: 'imagen-3.0-generate-002', name: 'Imagen 3 (Dedicated Image Gen)', description: 'Highest quality photorealistic hardware and studio renders', is_recommended: true },
        { id: 'gemini-2.0-flash', name: 'Gemini 2.0 Flash (Multimodal Enhancement)', description: 'Multimodal vision and clean studio product enhancements', is_recommended: false },
    ]
);

const form = useForm({
    currency: props.settings.currency || 'KES',
    logo_file: null,
    reset_logo: false,
    watermark_enabled: Boolean(props.settings.watermark_enabled),
    gemini_api_key: props.settings.gemini_api_key || '',
    gemini_tier: props.settings.gemini_tier || 'free',
    gemini_model: props.settings.gemini_model || 'gemini-2.0-flash',
    gemini_fallback_model: props.settings.gemini_fallback_model || 'gemini-1.5-flash',
    gemini_image_model: props.settings.gemini_image_model || 'imagen-3.0-generate-002',
    unsplash_access_key: props.settings.unsplash_access_key || '',
    ai_rss_feeds: props.settings.ai_rss_feeds || (props.defaultRssFeeds || []).join('\n'),
    blog_auto_enabled: Boolean(props.settings.blog_auto_enabled),
    blog_auto_time: props.settings.blog_auto_time || '08:00',
    blog_auto_publish: Boolean(props.settings.blog_auto_publish),
    blog_auto_hitl_minutes: props.settings.blog_auto_hitl_minutes ?? 60,
    blog_auto_category_id: props.settings.blog_auto_category_id || '',
    blog_auto_length: props.settings.blog_auto_length || 'medium',
    blog_auto_tone: props.settings.blog_auto_tone || 'professional',
    blog_auto_target_market: props.settings.blog_auto_target_market || 'SMEs & Startups',
    blog_auto_location: props.settings.blog_auto_location || 'Nairobi, Kenya',
    blog_auto_expertise: props.settings.blog_auto_expertise || 'intermediate',
});

const resetDefaultFeeds = () => {
    form.ai_rss_feeds = (props.defaultRssFeeds || []).join('\n');
};

const runningDailyNow = ref(false);
const runDailyBlogFromSettings = async () => {
    runningDailyNow.value = true;
    try {
        const res = await window.axios.post(route('admin.blog-posts.run-daily'));
        window.toastr?.success(res.data?.message || 'Daily AI blog post created!');
        router.reload({ only: ['settings'] });
    } catch (e) {
        window.toastr?.error(e.response?.data?.message || 'Failed to generate daily blog post.');
    } finally {
        runningDailyNow.value = false;
    }
};

// Logo preview
const logoPreview = ref(null);
const fileInput = ref(null);
const previewBackground = ref('dark'); // 'dark' | 'light'

const onLogoSelected = (e) => {
    const file = e.target.files?.[0];
    if (file) {
        form.logo_file = file;
        form.reset_logo = false;
        const reader = new FileReader();
        reader.onload = (event) => {
            logoPreview.value = event.target.result;
        };
        reader.readAsDataURL(file);
    }
};

const triggerFileInput = () => {
    fileInput.value?.click();
};

const resetToDefaultLogo = () => {
    form.logo_file = null;
    form.reset_logo = true;
    logoPreview.value = '/images/logo.png';
};

// API Key visibility toggle
const showApiKey = ref(false);

// Gemini Refresh Models state
const refreshingModels = ref(false);

const refreshModels = async () => {
    refreshingModels.value = true;
    try {
        const response = await window.axios.post(route('admin.settings.refresh-gemini-models'), {
            api_key: form.gemini_api_key,
        });
        if (response.data.success) {
            contentModels.value = response.data.content_models;
            imageModels.value = response.data.image_models;
            window.toastr?.success(response.data.message || 'Models refreshed from Google.');
        }
    } catch (err) {
        window.toastr?.error(err.response?.data?.message || 'Failed to refresh models from Google.');
    } finally {
        refreshingModels.value = false;
    }
};

// Gemini Test connection state
const testingGemini = ref(false);
const testResult = ref(null);

const testGeminiConnection = async () => {
    testingGemini.value = true;
    testResult.value = null;

    try {
        const response = await window.axios.post(route('admin.settings.test-gemini'), {
            api_key: form.gemini_api_key,
            model: form.gemini_model,
        });
        testResult.value = response.data;
    } catch (err) {
        testResult.value = {
            success: false,
            message: err.response?.data?.message || err.message || 'Connection failed.',
        };
    } finally {
        testingGemini.value = false;
    }
};

// Currency sample preview
const samplePrice = 145000;
const formattedSample = computed(() => {
    return formatCurrency(samplePrice, form.currency);
});

const currentLogoSrc = computed(() => {
    if (logoPreview.value) return logoPreview.value;
    return props.settings.logo_url || '/images/logo.png';
});

const saveSettings = () => {
    form.post(route('admin.settings.update'), {
        preserveScroll: true,
        onSuccess: () => {
            form.logo_file = null;
            form.reset_logo = false;
            window.toastr?.success('Settings saved successfully.');
        },
    });
};
</script>

<template>
    <AdminLayout title="System Settings">
        <div class="max-w-5xl space-y-8 pb-12">
            <!-- Settings Section Tabs -->
            <AdminSectionTabs v-model="activeTab" :tabs="settingsTabs" />

            <!-- 1. General & Storefront Currency Settings -->
            <section v-show="activeTab === 'general'" class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-8 md:p-10 space-y-8">
                <div class="border-b border-white/5 pb-6">
                    <div class="flex items-center gap-3 mb-1">
                        <span class="w-8 h-8 rounded-lg bg-red/10 text-red flex items-center justify-center font-bold text-sm">
                            <i class="fas fa-coins"></i>
                        </span>
                        <h3 class="text-xl font-bold">Storefront Currency</h3>
                    </div>
                    <p class="text-sm text-white/40">
                        Select the primary display currency across products, cart, checkout, quotes, and invoice summaries.
                    </p>
                </div>

                <div class="grid md:grid-cols-2 gap-8 items-start">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-widest text-white/40 mb-3">
                            Active Currency
                        </label>
                        <select
                            v-model="form.currency"
                            class="w-full bg-white/5 border border-white/10 rounded-2xl px-5 py-4 text-white focus:border-red focus:ring-1 focus:ring-red transition font-medium"
                        >
                            <option
                                v-for="c in currencies"
                                :key="c.code"
                                :value="c.code"
                                class="bg-charcoal text-white"
                            >
                                {{ c.code }} — {{ c.name }} ({{ c.symbol }})
                            </option>
                        </select>
                        <p class="text-xs text-white/30 mt-2">
                            Prices in the database remain numeric values and are automatically formatted using the selected currency locale.
                        </p>
                    </div>

                    <!-- Live Preview Box -->
                    <div class="bg-white/5 border border-white/10 rounded-2xl p-6 space-y-3">
                        <div class="flex items-center justify-between text-xs text-white/40 font-bold uppercase tracking-widest">
                            <span>Live Preview</span>
                            <span class="text-emerald-400 flex items-center gap-1">
                                <i class="fas fa-check-circle"></i> Active
                            </span>
                        </div>
                        <div class="pt-2">
                            <div class="text-xs text-white/50 mb-1">Sample Product Price:</div>
                            <div class="text-3xl font-extrabold text-white font-mono tracking-tight">
                                {{ formattedSample }}
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 2. Visual Branding & Logo Settings -->
            <section v-show="activeTab === 'general'" class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-8 md:p-10 space-y-8">
                <div class="border-b border-white/5 pb-6">
                    <div class="flex items-center gap-3 mb-1">
                        <span class="w-8 h-8 rounded-lg bg-red/10 text-red flex items-center justify-center font-bold text-sm">
                            <i class="fas fa-image"></i>
                        </span>
                        <h3 class="text-xl font-bold">Branding & Logo</h3>
                    </div>
                    <p class="text-sm text-white/40">
                        Upload your custom company logo. It will replace the default header and footer logos across all storefront and admin pages.
                    </p>
                </div>

                <div class="grid md:grid-cols-2 gap-8 items-center">
                    <!-- Preview Area with background toggle -->
                    <div class="space-y-4">
                        <div class="flex items-center justify-between">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/40">
                                Current Logo Preview
                            </label>
                            <div class="flex items-center gap-1 bg-white/5 p-1 rounded-lg border border-white/10 text-xs">
                                <button
                                    type="button"
                                    @click="previewBackground = 'dark'"
                                    :class="previewBackground === 'dark' ? 'bg-red text-white' : 'text-white/40 hover:text-white'"
                                    class="px-2.5 py-1 rounded transition font-bold"
                                >
                                    Dark
                                </button>
                                <button
                                    type="button"
                                    @click="previewBackground = 'light'"
                                    :class="previewBackground === 'light' ? 'bg-white text-black' : 'text-white/40 hover:text-white'"
                                    class="px-2.5 py-1 rounded transition font-bold"
                                >
                                    Light
                                </button>
                            </div>
                        </div>

                        <div
                            :class="previewBackground === 'dark' ? 'bg-charcoal border-white/10' : 'bg-slate-100 border-slate-300'"
                            class="border rounded-2xl p-8 flex items-center justify-center min-h-[160px] transition"
                        >
                            <img
                                :src="currentLogoSrc"
                                alt="Logo Preview"
                                class="max-h-20 max-w-full object-contain"
                            />
                        </div>
                    </div>

                    <!-- Upload Controls -->
                    <div class="space-y-4">
                        <label class="block text-xs font-bold uppercase tracking-widest text-white/40">
                            Upload New Logo
                        </label>
                        <input
                            ref="fileInput"
                            type="file"
                            accept="image/png,image/jpeg,image/svg+xml,image/webp"
                            @change="onLogoSelected"
                            class="hidden"
                        />
                        <div
                            @click="triggerFileInput"
                            class="border-2 border-dashed border-white/10 hover:border-red/50 bg-white/5 rounded-2xl p-8 text-center cursor-pointer transition hover:bg-white/[0.07] group"
                        >
                            <i class="fas fa-cloud-upload-alt text-3xl text-white/30 group-hover:text-red transition mb-2"></i>
                            <div class="font-bold text-sm text-white group-hover:text-red transition">
                                Click or drop image to upload
                            </div>
                            <div class="text-xs text-white/30 mt-1">
                                PNG, SVG, JPG, or WebP (Max 4MB, recommended transparent background)
                            </div>
                        </div>

                        <div class="flex items-center justify-between pt-2">
                            <button
                                type="button"
                                @click="resetToDefaultLogo"
                                class="text-xs font-bold text-white/40 hover:text-red transition flex items-center gap-2"
                            >
                                <i class="fas fa-undo"></i>
                                Revert to Default Laptech Logo
                            </button>
                            <span v-if="form.reset_logo" class="text-xs text-orange-400 font-bold">
                                Will revert to default upon saving
                            </span>
                        </div>

                        <div class="mt-4 pt-4 border-t border-white/5 flex items-center justify-between gap-4">
                            <div>
                                <div class="text-xs font-bold text-white">Watermark New Uploads (laptech.co.ke)</div>
                                <div class="text-[11px] text-white/40">Stamps a subtle corner badge on newly uploaded or AI-generated images.</div>
                            </div>
                            <button
                                type="button"
                                @click="form.watermark_enabled = !form.watermark_enabled"
                                :class="form.watermark_enabled ? 'bg-red' : 'bg-white/10'"
                                class="w-12 h-6 rounded-full relative transition duration-300 shrink-0"
                            >
                                <div :class="form.watermark_enabled ? 'translate-x-6' : 'translate-x-1'" class="absolute top-1 w-4 h-4 bg-white rounded-full transition-transform"></div>
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 2b. Admin Mobile App (Android APK) -->
            <section v-show="activeTab === 'general'" class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-8 md:p-10 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-6">
                <div class="flex items-start gap-4">
                    <span class="w-12 h-12 rounded-2xl bg-emerald-500/15 text-emerald-400 flex items-center justify-center shrink-0">
                        <i class="fab fa-android text-2xl"></i>
                    </span>
                    <div>
                        <h3 class="text-xl font-bold">Laptech Admin Android App</h3>
                        <p class="text-sm text-white/40 mt-1">
                            Install the Flutter admin app on Android to receive daily HITL blog notifications, manage products, and view orders.
                        </p>
                        <div class="mt-2 text-xs text-white/50 font-mono">
                            <span v-if="mobileApp.available">
                                Package: {{ mobileApp.filename }} · {{ mobileApp.size_mb }} MB · Updated {{ mobileApp.updated_at }}
                            </span>
                            <span v-else>Direct APK download endpoint: /admin/mobile-app/download</span>
                        </div>
                    </div>
                </div>

                <a
                    :href="route('admin.mobile-app.download')"
                    class="inline-flex items-center justify-center gap-2 px-6 py-3.5 rounded-2xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-sm transition shadow-lg shrink-0"
                >
                    <i class="fas fa-download"></i>
                    <span>Download APK</span>
                </a>
            </section>

            <!-- 3. Google Gemini AI Integration -->
            <section v-show="activeTab === 'ai'" class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-8 md:p-10 space-y-8">
                <div class="flex items-start justify-between border-b border-white/5 pb-6">
                    <div>
                        <div class="flex items-center gap-3 mb-1">
                            <span class="w-8 h-8 rounded-lg bg-red/10 text-red flex items-center justify-center font-bold text-sm">
                                <i class="fas fa-brain"></i>
                            </span>
                            <h3 class="text-xl font-bold">Google Gemini AI Engine</h3>
                        </div>
                        <p class="text-sm text-white/40">
                            Configure your Google Gemini API key and select active models for automated product generation, bulk catalog updates, image enhancements, and content writing.
                        </p>
                    </div>
                    <div class="flex items-center gap-4">
                        <button
                            type="button"
                            @click="refreshModels"
                            :disabled="refreshingModels || !form.gemini_api_key"
                            class="px-4 py-2 bg-white/10 hover:bg-white/20 text-white rounded-xl font-bold text-xs transition flex items-center gap-2 disabled:opacity-40"
                            title="Fetch available models from Google API"
                        >
                            <i :class="refreshingModels ? 'fas fa-spinner fa-spin text-red' : 'fas fa-sync-alt text-red'"></i>
                            <span>{{ refreshingModels ? 'Refreshing...' : 'Refresh Models' }}</span>
                        </button>
                        <a
                            href="https://aistudio.google.com/app/apikey"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="hidden sm:inline-flex items-center gap-2 text-xs font-bold text-red hover:underline shrink-0"
                        >
                            <span>Get API Key</span>
                            <i class="fas fa-external-link-alt text-[10px]"></i>
                        </a>
                    </div>
                </div>

                <div class="space-y-6">
                    <!-- Gemini Key Tier Selector -->
                    <div class="space-y-3">
                        <label class="block text-xs font-bold uppercase tracking-widest text-white/40">
                            Gemini API Key Tier
                        </label>
                        <div class="grid md:grid-cols-2 gap-4">
                            <button
                                type="button"
                                @click="form.gemini_tier = 'free'"
                                :class="form.gemini_tier === 'free' ? 'border-sky-400 bg-sky-500/10 ring-1 ring-sky-400/30' : 'border-white/10 bg-white/[0.03] hover:bg-white/[0.06]'"
                                class="text-left border rounded-2xl p-5 transition space-y-2"
                            >
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-sm text-white flex items-center gap-2">
                                        <i class="fas fa-seedling text-sky-400"></i>
                                        Free Tier
                                    </span>
                                    <span
                                        v-if="form.gemini_tier === 'free'"
                                        class="text-[10px] font-black uppercase tracking-widest bg-sky-500/20 text-sky-300 px-2.5 py-0.5 rounded-full"
                                    >
                                        Active
                                    </span>
                                </div>
                                <p class="text-xs text-white/50 leading-relaxed">
                                    No image generation or Google Search grounding costs. Sources imagery from uploads &amp; Unsplash / Wikimedia, and pulls fresh tech news from RSS feeds.
                                </p>
                            </button>

                            <button
                                type="button"
                                @click="form.gemini_tier = 'pro'"
                                :class="form.gemini_tier === 'pro' ? 'border-amber-400 bg-amber-500/10 ring-1 ring-amber-400/30' : 'border-white/10 bg-white/[0.03] hover:bg-white/[0.06]'"
                                class="text-left border rounded-2xl p-5 transition space-y-2"
                            >
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-sm text-white flex items-center gap-2">
                                        <i class="fas fa-bolt text-amber-400"></i>
                                        Pro Tier (Pay-As-You-Go)
                                    </span>
                                    <span
                                        v-if="form.gemini_tier === 'pro'"
                                        class="text-[10px] font-black uppercase tracking-widest bg-amber-500/20 text-amber-300 px-2.5 py-0.5 rounded-full"
                                    >
                                        Active
                                    </span>
                                </div>
                                <p class="text-xs text-white/50 leading-relaxed">
                                    Unlocks Imagen studio image generation/enhancement and live Google Search Grounding for hardware specs and timely blog articles.
                                </p>
                            </button>
                        </div>
                    </div>

                    <!-- API Key Input -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/40">
                                Gemini API Key
                            </label>
                            <span class="text-xs text-white/30">Stored securely in system settings</span>
                        </div>
                        <div class="relative">
                            <input
                                :type="showApiKey ? 'text' : 'password'"
                                v-model="form.gemini_api_key"
                                placeholder="AIzaSy..."
                                class="w-full bg-white/5 border border-white/10 rounded-2xl px-5 py-4 font-mono text-sm text-white focus:border-red focus:ring-1 focus:ring-red pr-14 transition"
                            />
                            <button
                                type="button"
                                @click="showApiKey = !showApiKey"
                                class="absolute right-4 top-1/2 -translate-y-1/2 text-white/40 hover:text-white transition p-2"
                                :title="showApiKey ? 'Hide Key' : 'Show Key'"
                            >
                                <i :class="showApiKey ? 'fas fa-eye-slash' : 'fas fa-eye'"></i>
                            </button>
                        </div>
                    </div>

                    <!-- 3 Model Selection Dropdowns -->
                    <div class="grid md:grid-cols-3 gap-6 pt-2">
                        <!-- 1. Primary Content Model -->
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <label class="text-xs font-bold uppercase tracking-widest text-white/40">
                                    Primary Content Model
                                </label>
                                <span class="text-[10px] text-red font-bold uppercase">Main</span>
                            </div>
                            <select
                                v-model="form.gemini_model"
                                class="w-full bg-white/5 border border-white/10 rounded-2xl px-4 py-3.5 text-white focus:border-red focus:ring-1 focus:ring-red transition font-medium text-sm"
                            >
                                <option
                                    v-for="m in contentModels"
                                    :key="m.id"
                                    :value="m.id"
                                    class="bg-charcoal text-white"
                                >
                                    {{ m.name }} ({{ m.id }})
                                </option>
                            </select>
                            <p class="text-[11px] text-white/40 mt-2 leading-relaxed">
                                Used for product extraction, catalog tagging, and specifications parsing.
                            </p>
                        </div>

                        <!-- 2. Fallback Model -->
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <label class="text-xs font-bold uppercase tracking-widest text-white/40">
                                    Fallback Model
                                </label>
                                <span class="text-[10px] text-orange-400 font-bold uppercase">Backup</span>
                            </div>
                            <select
                                v-model="form.gemini_fallback_model"
                                class="w-full bg-white/5 border border-white/10 rounded-2xl px-4 py-3.5 text-white focus:border-red focus:ring-1 focus:ring-red transition font-medium text-sm"
                            >
                                <option
                                    v-for="m in contentModels"
                                    :key="'fb-' + m.id"
                                    :value="m.id"
                                    class="bg-charcoal text-white"
                                >
                                    {{ m.name }} ({{ m.id }})
                                </option>
                            </select>
                            <p class="text-[11px] text-white/40 mt-2 leading-relaxed">
                                Automatically invoked if the primary model is throttled or errors out.
                            </p>
                        </div>

                        <!-- 3. Image Generation Model -->
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <label class="text-xs font-bold uppercase tracking-widest text-white/40">
                                    Image Generation Model
                                </label>
                                <span class="text-[10px] text-emerald-400 font-bold uppercase">Vision</span>
                            </div>
                            <select
                                v-model="form.gemini_image_model"
                                class="w-full bg-white/5 border border-white/10 rounded-2xl px-4 py-3.5 text-white focus:border-red focus:ring-1 focus:ring-red transition font-medium text-sm"
                            >
                                <option
                                    v-for="m in imageModels"
                                    :key="'img-' + m.id"
                                    :value="m.id"
                                    class="bg-charcoal text-white"
                                >
                                    {{ m.name }} ({{ m.id }})
                                </option>
                            </select>
                            <p class="text-[11px] text-white/40 mt-2 leading-relaxed">
                                <span v-if="form.gemini_tier === 'free'" class="text-sky-400 font-bold">Pro Tier only — Free Tier automatically looks up Unsplash / Wikimedia stock photos.</span>
                                <span v-else>Powers studio background enhancement and product/blog image generation.</span>
                            </p>
                        </div>
                    </div>

                    <!-- Test Connection Button & Status -->
                    <div class="pt-4 border-t border-white/5 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                        <button
                            type="button"
                            @click="testGeminiConnection"
                            :disabled="testingGemini || !form.gemini_api_key"
                            class="px-6 py-3 bg-white/10 hover:bg-white/20 text-white rounded-xl font-bold text-xs transition flex items-center gap-2 disabled:opacity-40"
                        >
                            <i v-if="testingGemini" class="fas fa-spinner fa-spin text-red"></i>
                            <i v-else class="fas fa-plug text-red"></i>
                            <span>{{ testingGemini ? 'Testing Gemini Connection...' : 'Test API Connection' }}</span>
                        </button>

                        <div v-if="testResult" class="flex-1 max-w-xl">
                            <div
                                :class="testResult.success ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-400' : 'bg-red/10 border-red/30 text-red'"
                                class="border rounded-xl p-3.5 text-xs flex flex-wrap items-center justify-between gap-3 animate-in fade-in"
                            >
                                <div class="flex items-center gap-3">
                                    <i :class="testResult.success ? 'fas fa-check-circle' : 'fas fa-exclamation-circle'" class="text-base shrink-0"></i>
                                    <span class="font-medium leading-snug">{{ testResult.message }}</span>
                                </div>
                                <button
                                    v-if="testResult.detected_tier && testResult.detected_tier !== form.gemini_tier"
                                    type="button"
                                    @click="form.gemini_tier = testResult.detected_tier"
                                    class="px-3 py-1 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold text-[11px] shrink-0"
                                >
                                    Switch to {{ testResult.detected_tier === 'pro' ? 'Pro' : 'Free' }} Tier
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 4. Free Tier Image Sources & RSS Feeds -->
            <section v-show="activeTab === 'blog'" class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-8 md:p-10 space-y-8">
                <div class="border-b border-white/5 pb-6 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-3 mb-1">
                            <span class="w-8 h-8 rounded-lg bg-sky-500/10 text-sky-400 flex items-center justify-center font-bold text-sm">
                                <i class="fas fa-rss"></i>
                            </span>
                            <h3 class="text-xl font-bold">Free Stock Imagery &amp; RSS Feeds</h3>
                        </div>
                        <p class="text-sm text-white/40">
                            Used on Free Tier (and as fallback on Pro Tier) for product/blog photos and fresh tech journalism context.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="resetDefaultFeeds"
                        class="text-xs font-bold text-white/50 hover:text-white bg-white/5 hover:bg-white/10 px-4 py-2 rounded-xl transition"
                    >
                        <i class="fas fa-undo mr-1.5"></i>Restore Default Feeds
                    </button>
                </div>

                <div class="grid md:grid-cols-2 gap-8">
                    <div class="space-y-2">
                        <label class="block text-xs font-bold uppercase tracking-widest text-white/40">
                            Unsplash Access Key <span class="text-white/25 normal-case">(Optional — Wikimedia keyless fallback always enabled)</span>
                        </label>
                        <input
                            v-model="form.unsplash_access_key"
                            type="text"
                            placeholder="Unsplash API Client-ID / Access Key"
                            class="w-full bg-white/5 border border-white/10 rounded-2xl px-4 py-3.5 text-sm font-mono text-white focus:border-red focus:ring-0"
                        />
                        <p class="text-[11px] text-white/35 leading-relaxed">
                            Free developer apps on unsplash.com get 50 requests/hr. Leave blank to automatically fall back to Wikimedia Commons stock photos.
                        </p>
                    </div>

                    <div class="space-y-2">
                        <label class="block text-xs font-bold uppercase tracking-widest text-white/40">
                            Tech &amp; Hardware RSS Feed URLs (one per line)
                        </label>
                        <textarea
                            v-model="form.ai_rss_feeds"
                            rows="4"
                            placeholder="https://techcrunch.com/feed/&#10;https://www.theverge.com/rss/index.xml"
                            class="w-full bg-white/5 border border-white/10 rounded-2xl p-4 text-xs font-mono text-white focus:border-red focus:ring-0"
                        ></textarea>
                    </div>
                </div>
            </section>

            <!-- 5. Daily Auto-Blog Scheduler -->
            <section v-show="activeTab === 'blog'" class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-8 md:p-10 space-y-8">
                <div class="border-b border-white/5 pb-6 flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-3 mb-1">
                            <span class="w-8 h-8 rounded-lg bg-emerald-500/10 text-emerald-400 flex items-center justify-center font-bold text-sm">
                                <i class="fas fa-calendar-check"></i>
                            </span>
                            <h3 class="text-xl font-bold">Daily AI Auto-Blog Scheduler</h3>
                        </div>
                        <p class="text-sm text-white/40">
                            Automatically research, write, illustrate, and save or publish one fresh article every day using your active Gemini tier.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="runDailyBlogFromSettings"
                        :disabled="runningDailyNow || !form.gemini_api_key"
                        class="px-4 py-2.5 bg-white/10 hover:bg-white/20 text-white rounded-xl font-bold text-xs transition flex items-center gap-2 disabled:opacity-40"
                    >
                        <i :class="runningDailyNow ? 'fas fa-spinner fa-spin text-emerald-400' : 'fas fa-play text-emerald-400'"></i>
                        <span>{{ runningDailyNow ? 'Generating Post...' : 'Run Daily Blog Now' }}</span>
                    </button>
                </div>

                <div v-if="settings.blog_auto_last_run?.post_title" class="bg-white/[0.03] border border-white/10 rounded-2xl px-5 py-3.5 text-xs flex flex-wrap items-center justify-between gap-2">
                    <span class="text-white/50">
                        Last automated run ({{ settings.blog_auto_last_run.date }} • {{ settings.blog_auto_last_run.tier }} tier):
                        <strong class="text-white ml-1">{{ settings.blog_auto_last_run.post_title }}</strong>
                    </span>
                    <span :class="settings.blog_auto_last_run.published ? 'text-emerald-400' : 'text-amber-300'" class="font-bold uppercase text-[10px]">
                        {{ settings.blog_auto_last_run.published ? 'Published' : 'Saved as Draft' }}
                    </span>
                </div>

                <div class="grid md:grid-cols-2 lg:grid-cols-4 gap-5">
                    <div class="flex items-center justify-between bg-white/5 border border-white/10 rounded-2xl p-4">
                        <div>
                            <div class="text-sm font-bold text-white">Enable Daily Auto-Blog</div>
                            <div class="text-[11px] text-white/40">Generates 1 post/day</div>
                        </div>
                        <button
                            type="button"
                            @click="form.blog_auto_enabled = !form.blog_auto_enabled"
                            :class="form.blog_auto_enabled ? 'bg-emerald-600' : 'bg-white/10'"
                            class="w-12 h-6 rounded-full relative transition duration-300 shrink-0"
                        >
                            <div :class="form.blog_auto_enabled ? 'translate-x-6' : 'translate-x-1'" class="absolute top-1 w-4 h-4 bg-white rounded-full transition-transform"></div>
                        </button>
                    </div>

                    <div class="flex items-center justify-between bg-white/5 border border-white/10 rounded-2xl p-4">
                        <div>
                            <div class="text-sm font-bold text-white">Auto-Publish Immediately</div>
                            <div class="text-[11px] text-white/40">{{ form.blog_auto_publish ? 'Skips draft countdown' : 'Saves as Draft + countdown' }}</div>
                        </div>
                        <button
                            type="button"
                            @click="form.blog_auto_publish = !form.blog_auto_publish"
                            :class="form.blog_auto_publish ? 'bg-red' : 'bg-white/10'"
                            class="w-12 h-6 rounded-full relative transition duration-300 shrink-0"
                        >
                            <div :class="form.blog_auto_publish ? 'translate-x-6' : 'translate-x-1'" class="absolute top-1 w-4 h-4 bg-white rounded-full transition-transform"></div>
                        </button>
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-xs font-bold uppercase tracking-widest text-white/40">HITL Countdown (Mins)</label>
                        <input
                            v-model.number="form.blog_auto_hitl_minutes"
                            type="number"
                            min="0"
                            max="1440"
                            class="w-full bg-white/5 border border-white/10 rounded-2xl px-4 py-3 text-sm text-white focus:border-red focus:ring-0"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-xs font-bold uppercase tracking-widest text-white/40">Daily Run Time (EAT)</label>
                        <input
                            v-model="form.blog_auto_time"
                            type="time"
                            class="w-full bg-white/5 border border-white/10 rounded-2xl px-4 py-3 text-sm text-white focus:border-red focus:ring-0"
                        />
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
                    <div class="space-y-1.5">
                        <label class="text-xs font-bold uppercase tracking-widest text-white/40">Default Blog Category</label>
                        <select v-model="form.blog_auto_category_id" class="w-full bg-white/5 border border-white/10 rounded-2xl px-4 py-3 text-sm text-white focus:border-red focus:ring-0">
                            <option value="" class="bg-charcoal">Auto-select best matching category</option>
                            <option v-for="c in blogCategories" :key="c.id" :value="c.id" class="bg-charcoal">{{ c.name }}</option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-xs font-bold uppercase tracking-widest text-white/40">Default Length</label>
                        <select v-model="form.blog_auto_length" class="w-full bg-white/5 border border-white/10 rounded-2xl px-4 py-3 text-sm text-white focus:border-red focus:ring-0">
                            <option value="short" class="bg-charcoal">Short (~500 words)</option>
                            <option value="medium" class="bg-charcoal">Medium (~1,000 words)</option>
                            <option value="long" class="bg-charcoal">Long (~1,800 words)</option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-xs font-bold uppercase tracking-widest text-white/40">Default Tone</label>
                        <select v-model="form.blog_auto_tone" class="w-full bg-white/5 border border-white/10 rounded-2xl px-4 py-3 text-sm text-white focus:border-red focus:ring-0">
                            <option value="professional" class="bg-charcoal">Professional</option>
                            <option value="conversational" class="bg-charcoal">Conversational</option>
                            <option value="technical" class="bg-charcoal">Technical</option>
                            <option value="buyers_guide" class="bg-charcoal">Buyer's Guide</option>
                            <option value="editorial" class="bg-charcoal">Editorial</option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-xs font-bold uppercase tracking-widest text-white/40">Default Target Market</label>
                        <input
                            v-model="form.blog_auto_target_market"
                            type="text"
                            placeholder="SMEs & Startups"
                            class="w-full bg-white/5 border border-white/10 rounded-2xl px-4 py-3 text-sm text-white focus:border-red focus:ring-0"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-xs font-bold uppercase tracking-widest text-white/40">Default Location</label>
                        <input
                            v-model="form.blog_auto_location"
                            type="text"
                            placeholder="Nairobi, Kenya"
                            class="w-full bg-white/5 border border-white/10 rounded-2xl px-4 py-3 text-sm text-white focus:border-red focus:ring-0"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-xs font-bold uppercase tracking-widest text-white/40">Default Reader Expertise</label>
                        <select v-model="form.blog_auto_expertise" class="w-full bg-white/5 border border-white/10 rounded-2xl px-4 py-3 text-sm text-white focus:border-red focus:ring-0">
                            <option value="beginner" class="bg-charcoal">Beginner</option>
                            <option value="intermediate" class="bg-charcoal">Intermediate</option>
                            <option value="expert" class="bg-charcoal">Expert</option>
                        </select>
                    </div>
                </div>
            </section>

            <!-- Bottom Save Bar -->
            <div class="flex justify-end pt-4">
                <button
                    @click="saveSettings"
                    :disabled="form.processing"
                    class="px-10 py-4 bg-red hover:bg-red/90 text-white rounded-2xl font-bold transition flex items-center gap-3 shadow-xl shadow-red/20 disabled:opacity-50 text-base"
                >
                    <i v-if="form.processing" class="fas fa-spinner fa-spin"></i>
                    <i v-else class="fas fa-save"></i>
                    <span>{{ form.processing ? 'Saving...' : 'Save Settings' }}</span>
                </button>
            </div>
        </div>
    </AdminLayout>
</template>

<style scoped>
.font-heading {
    font-family: 'Montserrat', sans-serif;
}
</style>
