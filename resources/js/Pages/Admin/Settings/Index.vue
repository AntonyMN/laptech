<script setup>
import { ref, computed } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { useForm, router } from '@inertiajs/vue3';
import { formatCurrency } from '@/composables/useCurrency';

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
    gemini_api_key: props.settings.gemini_api_key || '',
    gemini_model: props.settings.gemini_model || 'gemini-2.0-flash',
    gemini_fallback_model: props.settings.gemini_fallback_model || 'gemini-1.5-flash',
    gemini_image_model: props.settings.gemini_image_model || 'imagen-3.0-generate-002',
});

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
        <div class="max-w-5xl space-y-10 pb-12">
            <!-- Header -->
            <div>
                <h2 class="text-3xl font-black font-heading tracking-tight">System Settings</h2>
                <p class="text-sm text-white/40 mt-1">
                    Manage store currency, visual branding logo, and generative AI parameters.
                </p>
            </div>

            <!-- 1. General & Storefront Currency Settings -->
            <section class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-8 md:p-10 space-y-8">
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
            <section class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-8 md:p-10 space-y-8">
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
                    </div>
                </div>
            </section>

            <!-- 3. Google Gemini AI Integration -->
            <section class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-8 md:p-10 space-y-8">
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
                                Powers studio background enhancement and product image generation.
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

                        <div v-if="testResult" class="flex-1 max-w-lg">
                            <div
                                :class="testResult.success ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-400' : 'bg-red/10 border-red/30 text-red'"
                                class="border rounded-xl p-3.5 text-xs flex items-center gap-3 animate-in fade-in"
                            >
                                <i :class="testResult.success ? 'fas fa-check-circle' : 'fas fa-exclamation-circle'" class="text-base shrink-0"></i>
                                <span class="font-medium leading-snug">{{ testResult.message }}</span>
                            </div>
                        </div>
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
