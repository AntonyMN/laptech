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
});

const form = useForm({
    currency: props.settings.currency || 'KES',
    logo_file: null,
    reset_logo: false,
    gemini_api_key: props.settings.gemini_api_key || '',
    gemini_model: props.settings.gemini_model || 'gemini-1.5-flash',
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
            logoPreview.value = null;
            if (window.toastr) {
                window.toastr.success('Settings updated successfully.');
            }
        },
    });
};
</script>

<template>
    <AdminLayout title="System Settings">
        <div class="max-w-5xl space-y-10">
            <!-- Header banner -->
            <div class="bg-gradient-to-r from-red/20 via-charcoal-light to-charcoal-light border border-white/5 rounded-3xl p-8 flex flex-col md:flex-row justify-between items-start md:items-center gap-6">
                <div>
                    <h2 class="text-2xl font-black mb-2 flex items-center gap-3">
                        <i class="fas fa-sliders-h text-red"></i>
                        Application Preferences
                    </h2>
                    <p class="text-white/50 text-sm max-w-xl">
                        Manage global platform behavior, storefront currency localization, corporate branding assets, and Gemini AI integration.
                    </p>
                </div>
                <button
                    @click="saveSettings"
                    :disabled="form.processing"
                    class="px-8 py-3.5 bg-red hover:bg-red/90 text-white rounded-2xl font-bold transition flex items-center gap-3 shadow-lg shadow-red/20 disabled:opacity-50 shrink-0"
                >
                    <i v-if="form.processing" class="fas fa-spinner fa-spin"></i>
                    <i v-else class="fas fa-save"></i>
                    <span>{{ form.processing ? 'Saving Changes...' : 'Save Settings' }}</span>
                </button>
            </div>

            <!-- 1. Currency Display & Formatting -->
            <section class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-8 md:p-10 space-y-8">
                <div class="flex items-start justify-between border-b border-white/5 pb-6">
                    <div>
                        <div class="flex items-center gap-3 mb-1">
                            <span class="w-8 h-8 rounded-lg bg-red/10 text-red flex items-center justify-center font-bold text-sm">
                                <i class="fas fa-coins"></i>
                            </span>
                            <h3 class="text-xl font-bold">Currency &amp; Localization</h3>
                        </div>
                        <p class="text-sm text-white/40">
                            Configure standard store currency. All prices across storefront, orders, invoices, and checkout format automatically using Javascript's native <code class="text-red font-mono text-xs">Intl.NumberFormat</code>.
                        </p>
                    </div>
                </div>

                <div class="grid md:grid-cols-2 gap-8 items-start">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-widest text-white/40 mb-3">
                            Active Store Currency
                        </label>
                        <select
                            v-model="form.currency"
                            class="w-full bg-white/5 border border-white/10 rounded-2xl px-5 py-4 font-bold text-white focus:border-red focus:ring-1 focus:ring-red transition cursor-pointer"
                        >
                            <option
                                v-for="c in currencies"
                                :key="c.code"
                                :value="c.code"
                                class="bg-charcoal text-white py-2"
                            >
                                {{ c.code }} — {{ c.name }} ({{ c.symbol }})
                            </option>
                        </select>
                        <p class="text-xs text-white/30 mt-2">
                            Selecting a currency immediately updates all formatting rules without code changes.
                        </p>
                    </div>

                    <!-- Live Preview Card -->
                    <div class="bg-white/5 border border-white/10 rounded-2xl p-6">
                        <div class="text-xs uppercase tracking-widest text-white/40 font-bold mb-3 flex items-center justify-between">
                            <span>Live Formatted Preview</span>
                            <span class="text-emerald-400 text-[10px] font-bold px-2 py-0.5 bg-emerald-500/10 rounded-full border border-emerald-500/20">
                                Intl.NumberFormat Active
                            </span>
                        </div>
                        <div class="space-y-4">
                            <div class="flex items-center justify-between py-2 border-b border-white/5">
                                <span class="text-sm text-white/60">Sample Laptop Price (145,000)</span>
                                <span class="text-xl font-extrabold text-red font-heading">{{ formattedSample }}</span>
                            </div>
                            <div class="flex items-center justify-between py-2 border-b border-white/5">
                                <span class="text-sm text-white/60">Accessory Price (4,500)</span>
                                <span class="text-base font-bold text-white font-heading">{{ formatCurrency(4500, form.currency) }}</span>
                            </div>
                            <div class="flex items-center justify-between py-2">
                                <span class="text-sm text-white/60">Server Price (1,250,000)</span>
                                <span class="text-base font-bold text-white font-heading">{{ formatCurrency(1250000, form.currency) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 2. Branding & Logo Customization -->
            <section class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-8 md:p-10 space-y-8">
                <div class="flex items-start justify-between border-b border-white/5 pb-6">
                    <div>
                        <div class="flex items-center gap-3 mb-1">
                            <span class="w-8 h-8 rounded-lg bg-red/10 text-red flex items-center justify-center font-bold text-sm">
                                <i class="fas fa-image"></i>
                            </span>
                            <h3 class="text-xl font-bold">Brand Logo</h3>
                        </div>
                        <p class="text-sm text-white/40">
                            Upload and change your store's logo dynamically without touching source code. Reflected on navbar, footer, auth, and admin screens.
                        </p>
                    </div>
                </div>

                <div class="grid md:grid-cols-2 gap-8 items-start">
                    <!-- Preview Box -->
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/40">
                                Logo Preview
                            </label>
                            <div class="flex items-center gap-1 bg-white/5 p-1 rounded-lg text-xs">
                                <button
                                    type="button"
                                    @click="previewBackground = 'dark'"
                                    :class="previewBackground === 'dark' ? 'bg-red text-white' : 'text-white/40 hover:text-white'"
                                    class="px-2 py-0.5 rounded font-bold transition text-[11px]"
                                >
                                    Dark BG
                                </button>
                                <button
                                    type="button"
                                    @click="previewBackground = 'light'"
                                    :class="previewBackground === 'light' ? 'bg-white text-charcoal' : 'text-white/40 hover:text-white'"
                                    class="px-2 py-0.5 rounded font-bold transition text-[11px]"
                                >
                                    Light BG
                                </button>
                            </div>
                        </div>

                        <div
                            :class="previewBackground === 'dark' ? 'bg-charcoal-dark border-white/10' : 'bg-white border-line'"
                            class="border rounded-2xl p-8 flex items-center justify-center min-h-[140px] transition-colors duration-300 relative overflow-hidden group"
                        >
                            <img
                                :src="currentLogoSrc"
                                alt="Store Logo Preview"
                                class="max-h-16 w-auto object-contain transition duration-300 group-hover:scale-105"
                            />
                        </div>

                        <div v-if="form.logo_file" class="mt-2 text-xs text-emerald-400 font-bold flex items-center gap-1.5">
                            <i class="fas fa-check-circle"></i> New file selected: {{ form.logo_file.name }}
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
                            Connect your Google Gemini API key and select the active generative AI model for autonomous blog generation and smart technical recommendations.
                        </p>
                    </div>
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

                    <!-- Model Selection -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-widest text-white/40 mb-3">
                            Select Gemini Model
                        </label>
                        <div class="grid sm:grid-cols-2 gap-4">
                            <div
                                v-for="m in gemini_models"
                                :key="m.id"
                                @click="form.gemini_model = m.id"
                                :class="form.gemini_model === m.id ? 'border-red bg-red/10 ring-1 ring-red' : 'border-white/10 bg-white/5 hover:border-white/20'"
                                class="border rounded-2xl p-5 cursor-pointer transition flex flex-col justify-between"
                            >
                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <div class="font-bold text-white text-sm flex items-center gap-2">
                                            {{ m.name }}
                                            <span v-if="m.is_recommended" class="text-[10px] font-extrabold uppercase px-2 py-0.5 bg-red text-white rounded-full">
                                                Recommended
                                            </span>
                                        </div>
                                        <div :class="form.gemini_model === m.id ? 'text-red' : 'text-white/20'">
                                            <i class="fas fa-check-circle"></i>
                                        </div>
                                    </div>
                                    <p class="text-xs text-white/50 leading-relaxed">{{ m.description }}</p>
                                </div>
                                <div class="text-[11px] font-mono text-white/30 mt-3">{{ m.id }}</div>
                            </div>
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
