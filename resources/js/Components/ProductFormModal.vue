<script setup>
import { ref, computed, watch, onBeforeUnmount } from 'vue';
import { useForm } from '@inertiajs/vue3';
import QuillEditor from '@/Components/QuillEditor.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    product: { type: Object, default: null },
    categories: { type: Array, default: () => [] },
    aiTier: { type: String, default: 'free' },
});
const emit = defineEmits(['close']);

const isPro = computed(() => props.aiTier === 'pro');
const isEdit = computed(() => !!props.product);
let slugTouched = false;

const form = useForm({
    name: '',
    slug: '',
    description: '',
    price: '',
    stock: '',
    category_id: '',
    image: '',
    image_file: null,
    is_featured: false,
    is_out_of_market: false,
    status: 'Brand new',
    specifications: [],
});

// AI Regeneration State
const aiContentBusy = ref(false);
const aiImageBusy = ref(false);
const showAiContentDialog = ref(false);
const showAiImageDialog = ref(false);
const aiContentGuidance = ref('');
const aiImagePrompt = ref('');
const aiStatusMessage = ref('');
let pollTimer = null;
let echoChannel = null;

const cleanupAiListeners = () => {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
    if (echoChannel && window.Echo) {
        try {
            window.Echo.leave(echoChannel.name);
        } catch (e) {}
        echoChannel = null;
    }
};

onBeforeUnmount(() => {
    cleanupAiListeners();
});

const slugify = (s) => (s || '')
    .toLowerCase().trim()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '');

// Populate whenever the modal is opened.
watch(() => props.show, (open) => {
    if (!open) {
        cleanupAiListeners();
        showAiContentDialog.value = false;
        showAiImageDialog.value = false;
        return;
    }
    form.clearErrors();
    const p = props.product;
    if (p) {
        form.name = p.name;
        form.slug = p.slug;
        form.description = p.description || '';
        form.price = p.price;
        form.stock = p.stock ?? '';
        form.category_id = p.category_id;
        form.image = p.image || '';
        form.image_file = null;
        form.is_featured = !!p.is_featured;
        form.is_out_of_market = !!p.is_out_of_market;
        form.status = p.status || 'Brand new';
        form.specifications = p.specifications
            ? Object.entries(p.specifications).map(([key, value]) => ({ key, value }))
            : [];
        slugTouched = true;
    } else {
        form.reset();
        form.specifications = [];
        slugTouched = false;
    }
});

// Auto-fill slug from name until the user edits it (create mode only).
watch(() => form.name, (name) => {
    if (!slugTouched) form.slug = slugify(name);
});

const imagePreview = computed(() => {
    if (form.image_file) return URL.createObjectURL(form.image_file);
    return form.image || '';
});

const onImageFile = (e) => {
    form.image_file = e.target.files?.[0] ?? null;
};

const addSpec = () => form.specifications.push({ key: '', value: '' });
const removeSpec = (i) => form.specifications.splice(i, 1);

const close = () => {
    cleanupAiListeners();
    emit('close');
};

const submit = () => {
    const options = {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            window.toastr?.success(isEdit.value ? 'Product updated.' : 'Product created.');
            close();
        },
    };

    if (isEdit.value) {
        form
            .transform((data) => ({ ...data, _method: 'PATCH' }))
            .post(route('admin.products.update', props.product.id), options);
    } else {
        form.post(route('admin.products.store'), options);
    }
};

// AI Content Regeneration
const openAiContentModal = () => {
    if (!form.name) {
        window.toastr?.warning('Please enter a product name first.');
        return;
    }
    aiContentGuidance.value = '';
    showAiContentDialog.value = true;
};

const triggerRegenerateContent = async () => {
    aiContentBusy.value = true;
    aiStatusMessage.value = 'Contacting Gemini model for content generation...';

    try {
        const payload = {
            product_id: props.product?.id || null,
            product_name: form.name,
            status: form.status,
            description: form.description,
            specifications: form.specifications.reduce((acc, curr) => {
                if (curr.key) acc[curr.key] = curr.value;
                return acc;
            }, {}),
            guidance: aiContentGuidance.value,
        };

        const res = await window.axios.post(route('admin.products.ai.regenerate-content'), payload);
        const taskId = res.data.task_id;

        listenForAiTask(taskId, (result) => {
            if (result.description) {
                form.description = result.description;
            }
            if (result.specifications) {
                if (Array.isArray(result.specifications)) {
                    form.specifications = result.specifications;
                } else if (typeof result.specifications === 'object') {
                    form.specifications = Object.entries(result.specifications).map(([key, value]) => ({ key, value }));
                }
            }
            window.toastr?.success('Content successfully regenerated with AI!');
            showAiContentDialog.value = false;
            aiContentBusy.value = false;
        }, (errMsg) => {
            window.toastr?.error(errMsg || 'AI generation failed.');
            aiContentBusy.value = false;
        });

    } catch (err) {
        window.toastr?.error(err.response?.data?.message || 'Failed to dispatch AI task.');
        aiContentBusy.value = false;
    }
};

// AI Image Regeneration / Stock Lookup
const stockQuery = ref('');
const stockResults = ref([]);
const stockLoading = ref(false);

const openAiImageModal = () => {
    if (!form.name) {
        window.toastr?.warning('Please enter a product name first.');
        return;
    }
    aiImagePrompt.value = '';
    stockQuery.value = form.name;
    stockResults.value = [];
    showAiImageDialog.value = true;
    if (!isPro.value) {
        searchStockImages();
    }
};

const searchStockImages = async () => {
    if (!stockQuery.value.trim()) return;
    stockLoading.value = true;
    try {
        const res = await window.axios.post(route('admin.products.ai.stock-images'), {
            query: stockQuery.value.trim(),
            limit: 6,
        });
        stockResults.value = res.data?.images || [];
    } catch (err) {
        window.toastr?.error('Failed to search free stock images.');
    } finally {
        stockLoading.value = false;
    }
};

const selectStockCandidate = async (img) => {
    aiImageBusy.value = true;
    aiStatusMessage.value = 'Downloading selected free stock photo...';
    try {
        const res = await window.axios.post(route('admin.products.ai.select-stock-image'), {
            remote_url: img.url,
            product_name: form.name,
        });
        if (res.data?.image) {
            form.image = res.data.image;
            form.image_file = null;
            window.toastr?.success('Stock photo applied!');
            showAiImageDialog.value = false;
        }
    } catch (err) {
        window.toastr?.error(err.response?.data?.message || 'Failed to save stock photo.');
    } finally {
        aiImageBusy.value = false;
    }
};

const triggerRegenerateImage = async () => {
    aiImageBusy.value = true;
    const action = isPro.value ? 'ai_generate' : 'lookup';
    aiStatusMessage.value = isPro.value
        ? 'Generating AI studio imagery (Pro Tier)...'
        : 'Auto-matching free stock photo (Free Tier)...';

    try {
        const payload = {
            product_id: props.product?.id || null,
            product_name: form.name,
            prompt: isPro.value ? aiImagePrompt.value : (stockQuery.value || form.name),
            action,
        };

        const res = await window.axios.post(route('admin.products.ai.regenerate-image'), payload);
        const taskId = res.data.task_id;

        listenForAiTask(taskId, (result) => {
            if (result.image) {
                form.image = result.image;
                form.image_file = null;
            }
            window.toastr?.success(isPro.value ? 'Product image regenerated with AI!' : 'Free stock photo applied!');
            showAiImageDialog.value = false;
            aiImageBusy.value = false;
        }, (errMsg) => {
            window.toastr?.error(errMsg || 'Image update failed.');
            aiImageBusy.value = false;
        });

    } catch (err) {
        window.toastr?.error(err.response?.data?.message || 'Failed to dispatch image task.');
        aiImageBusy.value = false;
    }
};

const listenForAiTask = (taskId, onComplete, onError) => {
    cleanupAiListeners();

    // 1. WebSocket via Laravel Echo (Reverb)
    window.ensureEcho?.();
    if (window.Echo) {
        try {
            echoChannel = window.Echo.channel(`ai-tasks.${taskId}`);
            echoChannel.listen('.progress.updated', (e) => {
                aiStatusMessage.value = e.status_message || 'Processing with Gemini...';
            });
            echoChannel.listen('.task.completed', (e) => {
                cleanupAiListeners();
                if (e.status === 'completed') {
                    onComplete(e.result);
                } else {
                    onError(e.error || 'AI processing encountered an error.');
                }
            });
        } catch (e) {
            console.warn('Echo listener warning:', e);
        }
    }

    // 2. Polling Fallback
    pollTimer = setInterval(async () => {
        try {
            const res = await window.axios.get(route('admin.products.ai.task-status', taskId));
            const data = res.data;
            if (data) {
                aiStatusMessage.value = data.status_message || aiStatusMessage.value;
                if (data.status === 'completed') {
                    cleanupAiListeners();
                    onComplete(data.result);
                } else if (data.status === 'failed') {
                    cleanupAiListeners();
                    onError(data.error || 'AI processing failed.');
                }
            }
        } catch (e) {
            console.warn('Polling error:', e);
        }
    }, 2000);
};
</script>

<template>
    <Teleport to="body">
        <div v-if="show" class="fixed inset-0 z-[70] flex items-start justify-center p-4 sm:p-6 overflow-y-auto">
                <div class="fixed inset-0 bg-black/75" @click="close"></div>

                <form
                    @submit.prevent="submit"
                    class="relative w-full max-w-3xl my-4 bg-charcoal-light border border-white/10 rounded-2xl shadow-2xl text-white flex flex-col max-h-[92vh]"
                >
                    <!-- Header -->
                    <div class="flex items-center justify-between px-6 py-5 border-b border-white/10 shrink-0">
                        <div class="flex items-center gap-3">
                            <span class="w-10 h-10 rounded-xl bg-red/15 flex items-center justify-center">
                                <i class="fas" :class="isEdit ? 'fa-pen' : 'fa-plus'" :style="{ color: '#F05423' }"></i>
                            </span>
                            <div>
                                <h3 class="font-bold leading-tight">{{ isEdit ? 'Edit Product' : 'Add Product' }}</h3>
                                <p class="text-xs text-white/40">{{ isEdit ? product.name : 'Create a new catalog item' }}</p>
                            </div>
                        </div>
                        <button type="button" @click="close" class="w-8 h-8 rounded-lg hover:bg-white/10 flex items-center justify-center text-white/50 hover:text-white transition">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>

                    <!-- Body -->
                    <div class="p-6 space-y-6 overflow-y-auto">
                        <!-- Name + slug -->
                        <div class="grid md:grid-cols-2 gap-5">
                            <div class="space-y-1.5">
                                <label class="text-xs font-bold uppercase tracking-widest text-white/40">Product Name</label>
                                <input v-model="form.name" type="text" class="w-full bg-charcoal border border-white/10 rounded-xl p-3 focus:border-red focus:ring-0 transition" required />
                                <p v-if="form.errors.name" class="text-xs text-red-light">{{ form.errors.name }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-xs font-bold uppercase tracking-widest text-white/40">Slug</label>
                                <input v-model="form.slug" @input="slugTouched = true" type="text" class="w-full bg-charcoal border border-white/10 rounded-xl p-3 focus:border-red focus:ring-0 transition" required />
                                <p v-if="form.errors.slug" class="text-xs text-red-light">{{ form.errors.slug }}</p>
                            </div>
                        </div>

                        <!-- Description (WYSIWYG) -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-bold uppercase tracking-widest text-white/40">Description</label>
                                <button
                                    type="button"
                                    @click="openAiContentModal"
                                    :disabled="aiContentBusy"
                                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-red/10 hover:bg-red/20 text-red text-xs font-bold transition disabled:opacity-50"
                                >
                                    <i v-if="aiContentBusy" class="fas fa-circle-notch fa-spin text-[10px]"></i>
                                    <i v-else class="fas fa-wand-magic-sparkles text-[10px]"></i>
                                    {{ aiContentBusy ? 'Regenerating...' : 'Regenerate Content with AI' }}
                                </button>
                            </div>
                            <QuillEditor v-model="form.description" placeholder="Describe the product — use bold, lists, headings…" />
                            <p v-if="form.errors.description" class="text-xs text-red-light">{{ form.errors.description }}</p>
                        </div>

                        <!-- Price / stock / category / status -->
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-5">
                            <div class="space-y-1.5">
                                <label class="text-xs font-bold uppercase tracking-widest text-white/40">Price ({{ $page.props.settings?.currency || 'KES' }})</label>
                                <input v-model="form.price" type="number" min="0" class="w-full bg-charcoal border border-white/10 rounded-xl p-3 focus:border-red focus:ring-0 transition" required />
                                <p v-if="form.errors.price" class="text-xs text-red-light">{{ form.errors.price }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-xs font-bold uppercase tracking-widest text-white/40">Stock <span class="text-white/20 normal-case">(Optional)</span></label>
                                <input v-model="form.stock" type="number" min="0" placeholder="Untracked" class="w-full bg-charcoal border border-white/10 rounded-xl p-3 focus:border-red focus:ring-0 transition" />
                                <p v-if="form.errors.stock" class="text-xs text-red-light">{{ form.errors.stock }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-xs font-bold uppercase tracking-widest text-white/40">Category</label>
                                <select v-model="form.category_id" class="w-full bg-charcoal border border-white/10 rounded-xl p-3 focus:border-red focus:ring-0 transition" required>
                                    <option value="">Select…</option>
                                    <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                                </select>
                                <p v-if="form.errors.category_id" class="text-xs text-red-light">{{ form.errors.category_id }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <label class="text-xs font-bold uppercase tracking-widest text-white/40">Condition</label>
                                <select v-model="form.status" class="w-full bg-charcoal border border-white/10 rounded-xl p-3 focus:border-red focus:ring-0 transition" required>
                                    <option value="Brand new">Brand new</option>
                                    <option value="Ex-UK">Ex-UK</option>
                                    <option value="Certified Refurbished">Certified Refurbished</option>
                                </select>
                            </div>
                        </div>

                        <!-- Image -->
                        <div class="space-y-2">
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-bold uppercase tracking-widest text-white/40">Product Image</label>
                                <button
                                    type="button"
                                    @click="openAiImageModal"
                                    :disabled="aiImageBusy"
                                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-red/10 hover:bg-red/20 text-red text-xs font-bold transition disabled:opacity-50"
                                >
                                    <i v-if="aiImageBusy" class="fas fa-circle-notch fa-spin text-[10px]"></i>
                                    <i v-else :class="isPro ? 'fas fa-wand-magic-sparkles text-[10px]' : 'fas fa-images text-[10px]'"></i>
                                    {{ aiImageBusy ? 'Working...' : (isPro ? 'Regenerate Image with AI' : 'Find Free Stock Image') }}
                                </button>
                            </div>
                            <div class="grid md:grid-cols-[auto_1fr] gap-5 items-start">
                                <div class="w-24 h-24 rounded-xl bg-charcoal border border-white/10 overflow-hidden flex items-center justify-center shrink-0">
                                    <img v-if="imagePreview" :src="imagePreview" alt="preview" class="w-full h-full object-cover" />
                                    <i v-else class="fas fa-image text-white/20 text-2xl"></i>
                                </div>
                                <div class="grid sm:grid-cols-2 gap-5 flex-1">
                                    <div class="space-y-1.5">
                                        <label class="text-xs font-bold uppercase tracking-widest text-white/40">Upload Image</label>
                                        <input @change="onImageFile" type="file" accept="image/*" class="w-full bg-charcoal border border-white/10 rounded-xl p-2.5 text-sm text-white/70 file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:bg-red file:text-white file:font-bold file:cursor-pointer" />
                                        <p v-if="form.errors.image_file" class="text-xs text-red-light">{{ form.errors.image_file }}</p>
                                    </div>
                                    <div class="space-y-1.5">
                                        <label class="text-xs font-bold uppercase tracking-widest text-white/40">Or Image URL</label>
                                        <input v-model="form.image" type="text" placeholder="https://…" class="w-full bg-charcoal border border-white/10 rounded-xl p-3 focus:border-red focus:ring-0 transition" />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Specifications -->
                        <div class="rounded-xl border border-white/10 bg-charcoal p-5">
                            <div class="flex items-center justify-between mb-4">
                                <div>
                                    <h4 class="font-bold text-sm">Specifications</h4>
                                    <p class="text-white/40 text-xs">Technical details as key–value pairs.</p>
                                </div>
                                <button type="button" @click="addSpec" class="px-3 py-1.5 bg-red/10 text-red rounded-lg font-bold text-xs hover:bg-red/20 transition flex items-center gap-2">
                                    <i class="fas fa-plus text-[10px]"></i> Add
                                </button>
                            </div>
                            <div class="space-y-3">
                                <div v-for="(spec, index) in form.specifications" :key="index" class="flex gap-3 items-center">
                                    <input v-model="spec.key" type="text" placeholder="Key (e.g. CPU)" class="flex-1 bg-charcoal-light border border-white/10 rounded-lg p-2.5 text-sm focus:border-red focus:ring-0 transition" />
                                    <input v-model="spec.value" type="text" placeholder="Value (e.g. Core i7)" class="flex-1 bg-charcoal-light border border-white/10 rounded-lg p-2.5 text-sm focus:border-red focus:ring-0 transition" />
                                    <button type="button" @click="removeSpec(index)" class="w-10 h-10 rounded-lg bg-white/5 text-white/30 hover:text-red transition flex items-center justify-center shrink-0">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                                <p v-if="form.specifications.length === 0" class="text-center py-3 text-white/20 italic text-sm">No specifications yet.</p>
                            </div>
                        </div>

                        <!-- Featured and Market Status -->
                        <div class="p-4 rounded-xl border border-white/10 bg-charcoal space-y-3">
                            <label class="flex items-center gap-3 cursor-pointer">
                                <input v-model="form.is_featured" type="checkbox" class="w-5 h-5 bg-charcoal-light border-white/20 rounded text-red focus:ring-red" />
                                <span class="text-sm font-bold text-white/80">Feature this product on homepage</span>
                            </label>
                            <label class="flex items-start gap-3 cursor-pointer pt-3 border-t border-white/5">
                                <input v-model="form.is_out_of_market" type="checkbox" class="w-5 h-5 mt-0.5 bg-charcoal-light border-amber-500/30 rounded text-amber-500 focus:ring-amber-500" />
                                <div>
                                    <div class="text-sm font-bold text-amber-400">Flag as Out of Market</div>
                                    <p class="text-xs text-white/40">Product is no longer available in the market. It will be completely hidden from the public storefront and search.</p>
                                </div>
                            </label>
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="px-6 py-4 border-t border-white/10 flex items-center justify-end gap-3 shrink-0">
                        <button type="button" @click="close" class="px-5 py-2.5 rounded-lg text-sm font-bold text-white/60 hover:text-white hover:bg-white/5 transition">
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="inline-flex items-center gap-2 bg-red hover:bg-red-light disabled:opacity-40 disabled:cursor-not-allowed text-white px-6 py-2.5 rounded-lg text-sm font-bold transition"
                        >
                            <i v-if="form.processing" class="fas fa-circle-notch fa-spin"></i>
                            <i v-else class="fas fa-check"></i>
                            {{ isEdit ? 'Save Changes' : 'Create Product' }}
                        </button>
                    </div>
                </form>

                <!-- AI Content Regeneration Sub-dialog -->
                <div v-if="showAiContentDialog" class="fixed inset-0 z-[80] flex items-center justify-center p-4">
                    <div class="fixed inset-0 bg-black/80 backdrop-blur-sm" @click="!aiContentBusy && (showAiContentDialog = false)"></div>
                    <div class="relative w-full max-w-lg bg-charcoal-light border border-white/15 rounded-2xl shadow-2xl p-6 text-white space-y-4">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <span class="w-9 h-9 rounded-xl bg-red/15 flex items-center justify-center text-red">
                                    <i class="fas fa-wand-magic-sparkles"></i>
                                </span>
                                <div>
                                    <h4 class="font-bold text-base">Regenerate Content with AI</h4>
                                    <p class="text-xs text-white/40">Powered by Gemini for {{ form.name || 'this product' }}</p>
                                </div>
                            </div>
                            <button
                                v-if="!aiContentBusy"
                                type="button"
                                @click="showAiContentDialog = false"
                                class="w-8 h-8 rounded-lg hover:bg-white/10 flex items-center justify-center text-white/40 hover:text-white"
                            >
                                <i class="fas fa-times"></i>
                            </button>
                        </div>

                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/40">Optional Guidance</label>
                            <textarea
                                v-model="aiContentGuidance"
                                :disabled="aiContentBusy"
                                rows="3"
                                placeholder="e.g. Focus on battery performance, high-load CAD capability, and enterprise security..."
                                class="w-full bg-charcoal border border-white/10 rounded-xl p-3 text-sm focus:border-red focus:ring-0 transition"
                            ></textarea>
                            <p class="text-xs text-white/30">
                                {{ isPro ? 'Pro Tier uses live Search Grounding + Gemini to enrich verified specs and copy.' : 'Free Tier uses Gemini to structure executive copy and hardware specifications.' }}
                            </p>
                        </div>

                        <!-- Live Status Banner -->
                        <div v-if="aiContentBusy" class="p-3.5 bg-red/10 border border-red/20 rounded-xl flex items-center gap-3 text-red text-sm">
                            <i class="fas fa-circle-notch fa-spin text-lg shrink-0"></i>
                            <div class="leading-tight">
                                <div class="font-bold text-xs uppercase tracking-wider">Generating in Background</div>
                                <div class="text-xs opacity-80">{{ aiStatusMessage }}</div>
                            </div>
                        </div>

                        <div class="flex justify-end gap-3 pt-2">
                            <button
                                type="button"
                                @click="showAiContentDialog = false"
                                :disabled="aiContentBusy"
                                class="px-4 py-2 rounded-lg text-sm text-white/60 hover:text-white hover:bg-white/5 transition disabled:opacity-30"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                @click="triggerRegenerateContent"
                                :disabled="aiContentBusy"
                                class="inline-flex items-center gap-2 bg-red hover:bg-red-light disabled:opacity-50 text-white px-5 py-2 rounded-lg text-sm font-bold transition shadow-lg shadow-red/20"
                            >
                                <i v-if="aiContentBusy" class="fas fa-circle-notch fa-spin"></i>
                                <i v-else class="fas fa-bolt"></i>
                                {{ aiContentBusy ? 'Working...' : 'Generate Now' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- AI Image Regeneration / Stock Lookup Sub-dialog -->
                <div v-if="showAiImageDialog" class="fixed inset-0 z-[80] flex items-center justify-center p-4">
                    <div class="fixed inset-0 bg-black/80 backdrop-blur-sm" @click="!aiImageBusy && (showAiImageDialog = false)"></div>
                    <div class="relative w-full max-w-xl bg-charcoal-light border border-white/15 rounded-2xl shadow-2xl p-6 text-white space-y-4">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-3">
                                <span class="w-9 h-9 rounded-xl bg-red/15 flex items-center justify-center text-red">
                                    <i :class="isPro ? 'fas fa-image' : 'fas fa-search'"></i>
                                </span>
                                <div>
                                    <div class="flex items-center gap-2">
                                        <h4 class="font-bold text-base">{{ isPro ? 'Regenerate Image with AI' : 'Look Up Free Stock Image' }}</h4>
                                        <span :class="isPro ? 'text-amber-400 bg-amber-500/10 border-amber-500/30' : 'text-sky-400 bg-sky-500/10 border-sky-500/30'" class="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full border">
                                            {{ isPro ? 'Pro Tier' : 'Free Tier' }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-white/40">{{ isPro ? `AI Studio render or stock lookup for ${form.name || 'this product'}` : `Unsplash / Wikimedia search for ${form.name || 'this product'}` }}</p>
                                </div>
                            </div>
                            <button
                                v-if="!aiImageBusy"
                                type="button"
                                @click="showAiImageDialog = false"
                                class="w-8 h-8 rounded-lg hover:bg-white/10 flex items-center justify-center text-white/40 hover:text-white"
                            >
                                <i class="fas fa-times"></i>
                            </button>
                        </div>

                        <!-- Free Stock Picker -->
                        <div class="space-y-3 bg-charcoal/70 border border-white/10 rounded-xl p-4">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/40 block">Search Free Stock Photos (Unsplash / Wikimedia)</label>
                            <div class="flex gap-2">
                                <input
                                    v-model="stockQuery"
                                    @keyup.enter="searchStockImages"
                                    type="text"
                                    placeholder="e.g. Dell Latitude silver laptop"
                                    class="flex-1 bg-charcoal border border-white/10 rounded-xl px-3 py-2 text-sm focus:border-sky-400 focus:ring-0"
                                />
                                <button
                                    type="button"
                                    @click="searchStockImages"
                                    :disabled="stockLoading"
                                    class="px-4 py-2 bg-sky-600 hover:bg-sky-500 text-white rounded-xl text-xs font-bold transition"
                                >
                                    {{ stockLoading ? 'Searching...' : 'Search' }}
                                </button>
                            </div>
                            <div v-if="stockResults.length > 0" class="grid grid-cols-3 gap-2.5 pt-1">
                                <button
                                    v-for="img in stockResults"
                                    :key="img.id"
                                    type="button"
                                    @click="selectStockCandidate(img)"
                                    :disabled="aiImageBusy"
                                    class="group relative aspect-[4/3] rounded-xl overflow-hidden border border-white/10 hover:border-sky-400 transition"
                                >
                                    <img :src="img.thumb" :alt="img.alt" class="w-full h-full object-cover" />
                                    <span class="absolute inset-x-0 bottom-0 bg-black/75 text-[10px] text-white px-2 py-0.5 truncate opacity-0 group-hover:opacity-100 transition">
                                        Use ({{ img.credit }})
                                    </span>
                                </button>
                            </div>
                        </div>

                        <div v-if="isPro" class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/40">Or AI Studio Prompt (Pro Tier)</label>
                            <textarea
                                v-model="aiImagePrompt"
                                :disabled="aiImageBusy"
                                rows="2"
                                placeholder="e.g. Crisp white studio background, angled view showcasing keyboard and display..."
                                class="w-full bg-charcoal border border-white/10 rounded-xl p-3 text-sm focus:border-red focus:ring-0 transition"
                            ></textarea>
                        </div>

                        <!-- Live Status Banner -->
                        <div v-if="aiImageBusy" class="p-3.5 bg-red/10 border border-red/20 rounded-xl flex items-center gap-3 text-red text-sm">
                            <i class="fas fa-circle-notch fa-spin text-lg shrink-0"></i>
                            <div class="leading-tight">
                                <div class="font-bold text-xs uppercase tracking-wider">{{ isPro ? 'Rendering Imagery' : 'Fetching Image' }}</div>
                                <div class="text-xs opacity-80">{{ aiStatusMessage }}</div>
                            </div>
                        </div>

                        <div class="flex justify-end gap-3 pt-2">
                            <button
                                type="button"
                                @click="showAiImageDialog = false"
                                :disabled="aiImageBusy"
                                class="px-4 py-2 rounded-lg text-sm text-white/60 hover:text-white hover:bg-white/5 transition disabled:opacity-30"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                @click="triggerRegenerateImage"
                                :disabled="aiImageBusy"
                                class="inline-flex items-center gap-2 bg-red hover:bg-red-light disabled:opacity-50 text-white px-5 py-2 rounded-lg text-sm font-bold transition shadow-lg shadow-red/20"
                            >
                                <i v-if="aiImageBusy" class="fas fa-circle-notch fa-spin"></i>
                                <i v-else class="fas fa-sparkles"></i>
                                {{ aiImageBusy ? 'Working...' : (isPro ? 'Render AI Image' : 'Auto-Match Stock Image') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
    </Teleport>
</template>
