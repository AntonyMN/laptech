<script setup>
import { ref, computed, onUnmounted, watch } from 'vue';
import { router } from '@inertiajs/vue3';

const props = defineProps({
    show: { type: Boolean, default: false },
    categories: { type: Array, default: () => [] },
    aiTier: { type: String, default: 'free' },
});

const emit = defineEmits(['close', 'success']);

const isPro = computed(() => props.aiTier === 'pro');
const currentStep = ref(1);

// Step 1 & Step 2 Paired Slots: [{ file, previewUrl, name, imageAction, description, categoryId }]
const productSlots = ref([]);
const fileInput = ref(null);
const selectedCategoryId = ref('');

const triggerFileSelect = () => fileInput.value?.click();

const onFilesPicked = (e) => {
    const files = Array.from(e.target.files || []);
    for (const f of files) {
        productSlots.value.push({
            file: f,
            previewUrl: URL.createObjectURL(f),
            name: f.name,
            imageAction: 'keep', // Default safely to keep original upload; user can opt into lookup/ai_generate
            description: '',
            categoryId: '',
        });
    }
    if (fileInput.value) fileInput.value.value = '';
};

const addTextOnlySlot = () => {
    productSlots.value.push({
        file: null,
        previewUrl: null,
        name: `Product #${productSlots.value.length + 1} (No Upload)`,
        imageAction: isPro.value ? 'ai_generate' : 'lookup',
        description: '',
        categoryId: '',
    });
};

const attachSlotFile = (slot, e) => {
    const f = e.target.files?.[0];
    if (!f) return;
    if (slot.previewUrl) URL.revokeObjectURL(slot.previewUrl);
    slot.file = f;
    slot.previewUrl = URL.createObjectURL(f);
    slot.name = f.name;
    slot.imageAction = 'keep';
    e.target.value = '';
};

const removeSlot = (index) => {
    if (productSlots.value[index]?.previewUrl) {
        URL.revokeObjectURL(productSlots.value[index].previewUrl);
    }
    productSlots.value.splice(index, 1);
};

const goToStep2 = () => {
    if (productSlots.value.length === 0) {
        addTextOnlySlot();
    }
    currentStep.value = 2;
};

const applySampleToSlot = (index, sample) => {
    if (productSlots.value[index]) {
        productSlots.value[index].description = sample;
    }
};

// Step 3 State: Background Task & Realtime Progress
const taskId = ref(null);
const taskStatus = ref('pending');
const progressPercent = ref(0);
const progressMessage = ref('Submitting request to AI queue...');
const isSubmitting = ref(false);
let echoChannel = null;
let pollTimer = null;

const hasValidDescriptions = computed(() =>
    productSlots.value.some((s) => (s.description || '').trim().length > 0 || s.file !== null)
);

const startGeneration = async () => {
    isSubmitting.value = true;
    currentStep.value = 3;
    taskStatus.value = 'pending';
    progressPercent.value = 5;
    progressMessage.value = isPro.value
        ? 'Uploading assets and queuing Gemini Pro + Google Search Grounding...'
        : 'Uploading assets and queuing Gemini Free Tier extraction...';

    const formData = new FormData();
    if (selectedCategoryId.value) {
        formData.append('category_id', selectedCategoryId.value);
    }

    let imgCounter = 0;
    const itemsPayload = [];
    const flags = [];
    const summaryLines = [];

    productSlots.value.forEach((slot, idx) => {
        let imgIdx = null;
        if (slot.file) {
            imgIdx = imgCounter;
            formData.append(`images[${imgCounter}]`, slot.file);
            flags[imgCounter] = slot.imageAction !== 'keep';
            imgCounter++;
        }

        const action = !isPro.value && slot.imageAction === 'ai_generate' ? 'lookup' : slot.imageAction;
        itemsPayload.push({
            image_index: imgIdx,
            description: (slot.description || '').trim(),
            image_action: action,
            category_id: slot.categoryId || selectedCategoryId.value || null,
        });

        if ((slot.description || '').trim()) {
            summaryLines.push(`Product ${idx + 1}: ${slot.description.trim()}`);
        }
    });

    formData.append('items', JSON.stringify(itemsPayload));
    formData.append('image_flags', JSON.stringify(flags));
    formData.append('prompt', summaryLines.join('\n'));

    try {
        const response = await window.axios.post(route('admin.products.ai.generate-batch'), formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });

        if (response.data?.task_id) {
            taskId.value = response.data.task_id;
            listenForTaskUpdates(taskId.value);
        } else {
            throw new Error('No task ID returned.');
        }
    } catch (err) {
        taskStatus.value = 'failed';
        progressMessage.value = err.response?.data?.message || err.message || 'Generation failed to dispatch.';
        isSubmitting.value = false;
    }
};

const listenForTaskUpdates = (id) => {
    window.ensureEcho?.();
    if (window.Echo) {
        try {
            echoChannel = window.Echo.channel(`ai-tasks.${id}`);
            echoChannel.listen('.progress.updated', (e) => {
                progressPercent.value = e.progress;
                progressMessage.value = e.status_message;
                taskStatus.value = e.status;
            });
            echoChannel.listen('.task.completed', (e) => {
                progressPercent.value = 100;
                taskStatus.value = e.status;
                if (e.status === 'completed') {
                    onTaskCompleted(e.result);
                } else {
                    progressMessage.value = e.error || 'AI generation failed.';
                }
            });
        } catch (e) {
            console.warn('Echo subscription warning:', e);
        }
    }

    clearInterval(pollTimer);
    pollTimer = setInterval(async () => {
        try {
            const res = await window.axios.get(route('admin.products.ai.task-status', id));
            const data = res.data;
            if (data) {
                progressPercent.value = data.progress ?? progressPercent.value;
                progressMessage.value = data.status_message ?? progressMessage.value;
                taskStatus.value = data.status ?? taskStatus.value;

                if (data.status === 'completed') {
                    clearInterval(pollTimer);
                    onTaskCompleted(data.result);
                } else if (data.status === 'failed') {
                    clearInterval(pollTimer);
                    progressMessage.value = data.error || 'AI generation failed.';
                }
            }
        } catch (err) {
            console.warn('Polling check error:', err);
        }
    }, 2500);
};

const cleanupRealtime = () => {
    clearInterval(pollTimer);
    if (echoChannel && taskId.value && window.Echo) {
        window.Echo.leave(`ai-tasks.${taskId.value}`);
        echoChannel = null;
    }
};

// Step 4 State: Review, Image Replace & Stock Picker
const generatedProducts = ref([]);
const committing = ref(false);
const regeneratingIndex = ref(null);
const stockPickerIndex = ref(null);
const stockQuery = ref('');
const stockResults = ref([]);
const stockLoading = ref(false);

const onTaskCompleted = (result) => {
    cleanupRealtime();
    isSubmitting.value = false;
    const items = result?.products || [];
    generatedProducts.value = items.map((p) => ({
        ...p,
        approved: true,
        specList: Object.entries(p.specifications || {}).map(([key, value]) => ({ key, value })),
    }));
    currentStep.value = 4;
};

const addSpecRow = (product) => {
    product.specList.push({ key: '', value: '' });
};

const removeSpecRow = (product, idx) => {
    product.specList.splice(idx, 1);
};

const regenerateProductImage = async (product, index) => {
    regeneratingIndex.value = index;
    const action = isPro.value ? 'ai_generate' : 'lookup';
    try {
        const res = await window.axios.post(route('admin.products.ai.regenerate-image'), {
            product_name: product.name,
            prompt: isPro.value
                ? `Clean high resolution commercial studio render of ${product.name} on crisp white background`
                : (product.image_search_query || product.name),
            action,
        });
        const task = res.data;
        if (task?.task_id) {
            const interval = setInterval(async () => {
                const check = await window.axios.get(route('admin.products.ai.task-status', task.task_id));
                if (check.data?.status === 'completed') {
                    clearInterval(interval);
                    product.image = check.data.result?.image || product.image;
                    regeneratingIndex.value = null;
                    window.toastr?.success(isPro.value ? 'AI Studio image regenerated!' : 'Found a new stock image!');
                } else if (check.data?.status === 'failed') {
                    clearInterval(interval);
                    regeneratingIndex.value = null;
                    window.toastr?.error('Could not update image.');
                }
            }, 2000);
        }
    } catch (e) {
        regeneratingIndex.value = null;
        window.toastr?.error('Failed to trigger image update.');
    }
};

const openStockPicker = async (product, index) => {
    stockPickerIndex.value = index;
    stockQuery.value = product.image_search_query || product.name || '';
    await searchStockForReview();
};

const searchStockForReview = async () => {
    if (!stockQuery.value.trim()) return;
    stockLoading.value = true;
    stockResults.value = [];
    try {
        const res = await window.axios.post(route('admin.products.ai.stock-images'), {
            query: stockQuery.value.trim(),
            limit: 6,
        });
        stockResults.value = res.data?.images || [];
    } catch (e) {
        window.toastr?.error('Could not search free stock images.');
    } finally {
        stockLoading.value = false;
    }
};

const applyStockImageToReview = async (img) => {
    if (stockPickerIndex.value === null) return;
    const pIdx = stockPickerIndex.value;
    const product = generatedProducts.value[pIdx];
    regeneratingIndex.value = pIdx;
    stockPickerIndex.value = null;

    try {
        const res = await window.axios.post(route('admin.products.ai.select-stock-image'), {
            remote_url: img.url,
            product_name: product.name,
        });
        if (res.data?.image) {
            product.image = res.data.image;
            window.toastr?.success('Stock photo applied.');
        }
    } catch (e) {
        window.toastr?.error('Could not download selected stock image.');
    } finally {
        regeneratingIndex.value = null;
    }
};

const commitApprovedProducts = async () => {
    committing.value = true;
    try {
        const payload = generatedProducts.value.map((p) => {
            const specs = {};
            (p.specList || []).forEach((row) => {
                if (row.key && row.key.trim()) {
                    specs[row.key.trim()] = row.value || '';
                }
            });

            return {
                name: p.name,
                category_id: p.category_id,
                price: p.price,
                status: p.status,
                description: p.description,
                image: p.image,
                specifications: specs,
                approved: p.approved,
            };
        });

        const res = await window.axios.post(route('admin.products.ai.commit-batch'), {
            products: payload,
        });

        window.toastr?.success(res.data.message || 'Products created successfully.');
        emit('success');
        close();
        router.reload({ only: ['products'] });
    } catch (err) {
        window.toastr?.error(err.response?.data?.message || 'Failed to commit products.');
    } finally {
        committing.value = false;
    }
};

const resetModal = () => {
    cleanupRealtime();
    productSlots.value.forEach((f) => {
        if (f.previewUrl) URL.revokeObjectURL(f.previewUrl);
    });
    productSlots.value = [];
    selectedCategoryId.value = '';
    taskId.value = null;
    taskStatus.value = 'pending';
    progressPercent.value = 0;
    progressMessage.value = '';
    isSubmitting.value = false;
    generatedProducts.value = [];
    stockPickerIndex.value = null;
    stockResults.value = [];
    currentStep.value = 1;
};

const close = () => {
    resetModal();
    emit('close');
};

watch(() => props.show, (newVal) => {
    if (!newVal) {
        cleanupRealtime();
    }
});

onUnmounted(() => {
    cleanupRealtime();
});
</script>

<template>
    <Teleport to="body">
        <div v-if="show" class="fixed inset-0 z-[70] flex items-center justify-center p-4 sm:p-6 overflow-y-auto">
            <!-- Backdrop -->
            <div class="fixed inset-0 bg-black/80 backdrop-blur-sm transition-opacity" @click="close"></div>

            <!-- Modal Window -->
            <div class="relative w-full max-w-4xl bg-charcoal-light border border-white/10 rounded-[2rem] shadow-2xl text-white overflow-hidden my-8 z-10 flex flex-col max-h-[90vh]">
                <!-- Modal Header & Step Indicator -->
                <div class="px-8 py-6 border-b border-white/10 flex flex-wrap items-center justify-between gap-4 bg-charcoal/50">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-red/10 border border-red/20 flex items-center justify-center text-red">
                            <i class="fas fa-magic text-lg"></i>
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h3 class="text-xl font-bold font-heading">Add Products with AI</h3>
                                <span
                                    :class="isPro ? 'bg-amber-500/15 text-amber-400 border-amber-500/30' : 'bg-sky-500/15 text-sky-400 border-sky-500/30'"
                                    class="text-[10px] font-black uppercase tracking-widest px-2.5 py-0.5 rounded-full border"
                                >
                                    {{ isPro ? 'Pro Tier' : 'Free Tier' }}
                                </span>
                            </div>
                            <p class="text-xs text-white/40">
                                {{ isPro ? 'Gemini + Search Grounding & AI Studio Image Generation' : 'Gemini Extraction + Royalty-Free Stock Lookup (Unsplash / Wikimedia)' }}
                            </p>
                        </div>
                    </div>

                    <!-- Steps Ribbon -->
                    <div class="hidden sm:flex items-center gap-2">
                        <div
                            v-for="s in [
                                { step: 1, label: 'Upload Images' },
                                { step: 2, label: 'Describe' },
                                { step: 3, label: 'Generate' },
                                { step: 4, label: 'Review' }
                            ]"
                            :key="s.step"
                            class="flex items-center gap-2 text-xs font-bold"
                        >
                            <span
                                :class="[
                                    currentStep === s.step
                                        ? 'bg-red text-white ring-2 ring-red/30'
                                        : currentStep > s.step
                                        ? 'bg-emerald-500/20 text-emerald-400 border border-emerald-500/30'
                                        : 'bg-white/5 text-white/30 border border-white/10'
                                ]"
                                class="w-6 h-6 rounded-full flex items-center justify-center text-[11px]"
                            >
                                <i v-if="currentStep > s.step" class="fas fa-check text-[9px]"></i>
                                <span v-else>{{ s.step }}</span>
                            </span>
                            <span :class="currentStep === s.step ? 'text-white' : 'text-white/30'">{{ s.label }}</span>
                            <span v-if="s.step < 4" class="text-white/10 mx-1">›</span>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="close"
                        class="w-9 h-9 rounded-xl bg-white/5 hover:bg-white/10 border border-white/10 flex items-center justify-center text-white/40 hover:text-white transition"
                    >
                        <i class="fas fa-times text-sm"></i>
                    </button>
                </div>

                <!-- Modal Body Area -->
                <div class="p-8 overflow-y-auto flex-1 space-y-6">

                    <!-- STEP 1: Upload Images & Per-Image Handling -->
                    <div v-if="currentStep === 1" class="space-y-6">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <h4 class="text-lg font-bold">Step 1: Upload Images &amp; Choose Handling</h4>
                                <p class="text-xs text-white/40 mt-1 leading-relaxed max-w-xl">
                                    Upload one image per product, or add text-only product slots. For each image, choose whether to keep it untouched or
                                    {{ isPro ? 'enhance/regenerate it with AI.' : 'look up a clean replacement photo from free sites (Unsplash / Wikimedia).' }}
                                </p>
                            </div>
                            <button
                                type="button"
                                @click="addTextOnlySlot"
                                class="px-4 py-2 bg-white/5 hover:bg-white/10 border border-white/10 rounded-xl text-xs font-bold text-white/80 transition flex items-center gap-2"
                            >
                                <i class="fas fa-plus text-red"></i>
                                <span>Add Product Without Photo</span>
                            </button>
                        </div>

                        <!-- Dropzone -->
                        <input
                            ref="fileInput"
                            type="file"
                            multiple
                            accept="image/png,image/jpeg,image/webp"
                            @change="onFilesPicked"
                            class="hidden"
                        />
                        <div
                            @click="triggerFileSelect"
                            class="border-2 border-dashed border-white/10 hover:border-red/40 bg-white/5 hover:bg-white/[0.07] rounded-3xl p-8 text-center cursor-pointer transition group"
                        >
                            <div class="w-14 h-14 rounded-2xl bg-white/5 border border-white/10 flex items-center justify-center mx-auto mb-3 text-white/30 group-hover:text-red transition">
                                <i class="fas fa-images text-2xl"></i>
                            </div>
                            <div class="font-bold text-white group-hover:text-red transition text-sm">
                                Click to upload product photos
                            </div>
                            <p class="text-xs text-white/40 mt-1">
                                Each uploaded photo becomes one product row in Step 2 (PNG, JPG, WebP).
                            </p>
                        </div>

                        <!-- Product Image Cards -->
                        <div v-if="productSlots.length > 0" class="space-y-3">
                            <div class="flex items-center justify-between text-xs text-white/40 font-bold uppercase tracking-widest">
                                <span>Product Slots ({{ productSlots.length }})</span>
                                <span>Per-Image Action ({{ isPro ? 'Pro Tier' : 'Free Tier' }})</span>
                            </div>

                            <div class="space-y-3">
                                <div
                                    v-for="(slot, idx) in productSlots"
                                    :key="idx"
                                    class="bg-white/5 border border-white/10 rounded-2xl p-4 flex flex-wrap sm:flex-nowrap items-center justify-between gap-4"
                                >
                                    <div class="flex items-center gap-3 min-w-0">
                                        <div class="w-14 h-14 rounded-xl bg-black/40 border border-white/10 overflow-hidden flex items-center justify-center shrink-0">
                                            <img v-if="slot.previewUrl" :src="slot.previewUrl" alt="Preview" class="w-full h-full object-cover" />
                                            <i v-else class="fas fa-box-open text-white/25 text-lg"></i>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-xs font-bold text-white truncate max-w-[180px]">Product #{{ idx + 1 }}</div>
                                            <div class="text-[11px] text-white/40 truncate max-w-[200px]">{{ slot.file ? slot.name : 'No file uploaded — auto-sourced' }}</div>
                                            <label v-if="!slot.file" class="inline-block mt-1 text-[10px] text-red hover:underline cursor-pointer font-bold">
                                                Upload Photo
                                                <input type="file" accept="image/*" class="hidden" @change="(e) => attachSlotFile(slot, e)" />
                                            </label>
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2">
                                        <button
                                            v-if="slot.file"
                                            type="button"
                                            @click="slot.imageAction = 'keep'"
                                            :class="slot.imageAction === 'keep' ? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40' : 'bg-charcoal text-white/50 border-white/10 hover:text-white'"
                                            class="px-3 py-1.5 rounded-xl border text-xs font-bold transition"
                                        >
                                            <i class="fas fa-check mr-1.5"></i>Keep Original
                                        </button>

                                        <button
                                            v-if="!isPro"
                                            type="button"
                                            @click="slot.imageAction = 'lookup'"
                                            :class="slot.imageAction === 'lookup' ? 'bg-sky-500/20 text-sky-300 border-sky-500/40' : 'bg-charcoal text-white/50 border-white/10 hover:text-white'"
                                            class="px-3 py-1.5 rounded-xl border text-xs font-bold transition"
                                        >
                                            <i class="fas fa-search mr-1.5"></i>Look Up Free Image
                                        </button>

                                        <button
                                            v-if="isPro"
                                            type="button"
                                            @click="slot.imageAction = 'ai_generate'"
                                            :class="slot.imageAction === 'ai_generate' ? 'bg-red/20 text-red border-red/40' : 'bg-charcoal text-white/50 border-white/10 hover:text-white'"
                                            class="px-3 py-1.5 rounded-xl border text-xs font-bold transition"
                                        >
                                            <i class="fas fa-wand-magic-sparkles mr-1.5"></i>Generate / Enhance with AI
                                        </button>

                                        <button
                                            type="button"
                                            @click="removeSlot(idx)"
                                            class="text-white/30 hover:text-red transition p-2 ml-1"
                                            title="Remove product slot"
                                        >
                                            <i class="fas fa-trash-alt text-xs"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 2: Per-Product Descriptions (Dedicated Textareas) -->
                    <div v-if="currentStep === 2" class="space-y-6">
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <h4 class="text-lg font-bold">Step 2: Describe Each Product</h4>
                                <p class="text-xs text-white/40 mt-1 leading-relaxed">
                                    Add quick notes, model numbers, pricing (KES), and condition per product below.
                                    {{ isPro ? 'Pro Tier automatically checks live web search for verified hardware specs.' : 'Gemini extracts structured specs and clean HTML from your notes.' }}
                                </p>
                            </div>
                            <button
                                type="button"
                                @click="addTextOnlySlot"
                                class="px-4 py-2 bg-white/5 hover:bg-white/10 border border-white/10 rounded-xl text-xs font-bold text-white/80 transition flex items-center gap-2"
                            >
                                <i class="fas fa-plus text-red"></i>
                                <span>Add Another Product</span>
                            </button>
                        </div>

                        <!-- Default Batch Category -->
                        <div class="max-w-md">
                            <label class="block text-xs font-bold uppercase tracking-widest text-white/40 mb-2">
                                Default Category (Optional)
                            </label>
                            <select
                                v-model="selectedCategoryId"
                                class="w-full bg-white/5 border border-white/10 rounded-2xl px-4 py-3 text-sm text-white focus:border-red focus:ring-0"
                            >
                                <option value="" class="bg-charcoal text-white">Auto-detect from store categories</option>
                                <option
                                    v-for="c in categories"
                                    :key="c.id"
                                    :value="c.id"
                                    class="bg-charcoal text-white"
                                >
                                    {{ c.name }}
                                </option>
                            </select>
                        </div>

                        <!-- Per-Product Textarea Cards -->
                        <div class="space-y-4">
                            <div
                                v-for="(slot, idx) in productSlots"
                                :key="idx"
                                class="bg-white/5 border border-white/10 rounded-2xl p-5 space-y-4"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div class="flex items-center gap-3">
                                        <div class="w-12 h-12 rounded-xl bg-black/40 border border-white/10 overflow-hidden flex items-center justify-center shrink-0">
                                            <img v-if="slot.previewUrl" :src="slot.previewUrl" alt="Preview" class="w-full h-full object-cover" />
                                            <i v-else class="fas fa-microchip text-white/25"></i>
                                        </div>
                                        <div>
                                            <div class="text-sm font-bold text-white">Product #{{ idx + 1 }}</div>
                                            <div class="text-[11px] text-white/40 flex items-center gap-2">
                                                <span>Image mode:</span>
                                                <span class="font-bold text-white/70">
                                                    {{ slot.imageAction === 'keep' ? 'Keep Uploaded Photo' : (slot.imageAction === 'lookup' ? 'Free Stock Lookup' : 'Pro AI Studio Generate') }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-2">
                                        <button
                                            type="button"
                                            @click="applySampleToSlot(idx, 'Dell Latitude 5420 i7 11th Gen, 16GB RAM, 512GB NVMe SSD, KES 58,000 Ex-UK Grade A with charger.')"
                                            class="text-[11px] bg-charcoal hover:bg-white/10 border border-white/10 rounded-lg px-2.5 py-1 text-white/60 hover:text-white transition"
                                        >
                                            Fill Sample
                                        </button>
                                        <select
                                            v-model="slot.categoryId"
                                            class="bg-charcoal border border-white/10 rounded-xl px-3 py-1.5 text-xs text-white focus:border-red focus:ring-0"
                                        >
                                            <option value="">Use Default Category</option>
                                            <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                                        </select>
                                        <button
                                            v-if="productSlots.length > 1"
                                            type="button"
                                            @click="removeSlot(idx)"
                                            class="text-white/30 hover:text-red p-1.5"
                                        >
                                            <i class="fas fa-times text-xs"></i>
                                        </button>
                                    </div>
                                </div>

                                <textarea
                                    v-model="slot.description"
                                    rows="3"
                                    :placeholder="`Describe Product #${idx + 1} (e.g., Model name, CPU/RAM/Storage or Wattage, Condition: Ex-UK / Brand new, Price in KES)...`"
                                    class="w-full bg-charcoal border border-white/10 rounded-2xl p-4 text-sm text-white placeholder:text-white/25 focus:border-red focus:ring-0 transition leading-relaxed"
                                ></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 3: Realtime Background Generation via Reverb -->
                    <div v-if="currentStep === 3" class="py-12 px-4 text-center space-y-6">
                        <div class="relative w-24 h-24 mx-auto">
                            <div class="absolute inset-0 rounded-3xl bg-red/20 blur-xl animate-pulse"></div>
                            <div class="relative w-24 h-24 rounded-3xl bg-charcoal border border-red/30 flex items-center justify-center text-red text-3xl">
                                <i :class="taskStatus === 'failed' ? 'fas fa-exclamation-triangle text-red' : 'fas fa-brain fa-bounce'"></i>
                            </div>
                        </div>

                        <div class="max-w-md mx-auto space-y-2">
                            <h4 class="text-xl font-bold font-heading">
                                {{ taskStatus === 'failed' ? 'Generation Stopped' : (isPro ? 'Gemini Pro Pipeline Running' : 'Gemini Free Tier Pipeline Running') }}
                            </h4>
                            <p class="text-sm text-white/50 leading-relaxed">
                                {{ progressMessage }}
                            </p>
                        </div>

                        <!-- Progress Bar -->
                        <div class="max-w-md mx-auto space-y-2">
                            <div class="w-full bg-white/10 h-3 rounded-full overflow-hidden p-0.5 border border-white/5">
                                <div
                                    class="h-full bg-gradient-to-r from-red via-orange-500 to-red rounded-full transition-all duration-500 shadow-lg shadow-red/50"
                                    :style="{ width: `${progressPercent}%` }"
                                ></div>
                            </div>
                            <div class="flex items-center justify-between text-xs font-mono text-white/40">
                                <span>{{ taskStatus === 'failed' ? 'Error' : 'Real-time WebSocket Sync' }}</span>
                                <span class="font-bold text-white">{{ progressPercent }}%</span>
                            </div>
                        </div>

                        <div v-if="taskStatus === 'failed'" class="pt-4">
                            <button
                                type="button"
                                @click="currentStep = 2"
                                class="px-6 py-2.5 bg-white/10 hover:bg-white/20 text-white rounded-xl text-xs font-bold transition"
                            >
                                ← Go Back &amp; Edit Descriptions
                            </button>
                        </div>
                    </div>

                    <!-- STEP 4: Review and Interactive Approval -->
                    <div v-if="currentStep === 4" class="space-y-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <h4 class="text-lg font-bold">Step 4: Review Generated Products</h4>
                                <p class="text-xs text-white/40 mt-1">
                                    {{ generatedProducts.length }} product(s) generated. Edit details, pick another free stock photo, or regenerate imagery before importing.
                                </p>
                            </div>
                            <span class="text-xs font-bold px-3 py-1 bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 rounded-full">
                                Ready for Commit
                            </span>
                        </div>

                        <!-- Stock Image Picker Sub-panel when active -->
                        <div v-if="stockPickerIndex !== null" class="bg-charcoal border border-sky-500/30 rounded-3xl p-6 space-y-4">
                            <div class="flex items-center justify-between">
                                <h5 class="text-sm font-bold text-sky-300 flex items-center gap-2">
                                    <i class="fas fa-images"></i>
                                    Choose Royalty-Free Photo for Product #{{ stockPickerIndex + 1 }}
                                </h5>
                                <button type="button" @click="stockPickerIndex = null" class="text-white/40 hover:text-white text-xs">
                                    <i class="fas fa-times"></i> Close
                                </button>
                            </div>
                            <div class="flex gap-2">
                                <input
                                    v-model="stockQuery"
                                    @keyup.enter="searchStockForReview"
                                    type="text"
                                    placeholder="Search Unsplash / Wikimedia..."
                                    class="flex-1 bg-charcoal-light border border-white/10 rounded-xl px-4 py-2 text-sm text-white focus:border-sky-400 focus:ring-0"
                                />
                                <button
                                    type="button"
                                    @click="searchStockForReview"
                                    :disabled="stockLoading"
                                    class="px-4 py-2 bg-sky-600 hover:bg-sky-500 text-white rounded-xl text-xs font-bold transition"
                                >
                                    {{ stockLoading ? 'Searching...' : 'Search' }}
                                </button>
                            </div>
                            <div v-if="stockResults.length > 0" class="grid grid-cols-3 sm:grid-cols-6 gap-3">
                                <button
                                    v-for="img in stockResults"
                                    :key="img.id"
                                    type="button"
                                    @click="applyStockImageToReview(img)"
                                    class="group relative aspect-square rounded-xl overflow-hidden border border-white/10 hover:border-sky-400 transition"
                                >
                                    <img :src="img.thumb" :alt="img.alt" class="w-full h-full object-cover" />
                                    <div class="absolute inset-x-0 bottom-0 bg-black/70 text-[9px] text-white/80 px-1.5 py-0.5 truncate opacity-0 group-hover:opacity-100 transition">
                                        {{ img.credit }}
                                    </div>
                                </button>
                            </div>
                            <p v-else-if="!stockLoading" class="text-xs text-white/40">No images found yet — try a broader hardware term like "silver laptop" or "tower server".</p>
                        </div>

                        <!-- Products List Cards -->
                        <div class="space-y-6">
                            <div
                                v-for="(prod, pIdx) in generatedProducts"
                                :key="prod.id || pIdx"
                                :class="prod.approved ? 'border-white/10 bg-white/5' : 'border-white/5 bg-white/[0.02] opacity-60'"
                                class="border rounded-3xl p-6 space-y-6 transition"
                            >
                                <!-- Top Bar -->
                                <div class="flex items-center justify-between border-b border-white/5 pb-4">
                                    <label class="flex items-center gap-3 cursor-pointer select-none">
                                        <input
                                            type="checkbox"
                                            v-model="prod.approved"
                                            class="rounded border-white/20 bg-charcoal text-red focus:ring-0 focus:ring-offset-0 w-5 h-5"
                                        />
                                        <span class="text-sm font-bold" :class="prod.approved ? 'text-white' : 'text-white/40'">
                                            {{ prod.approved ? 'Approved for catalog import' : 'Skipped (Do not import)' }}
                                        </span>
                                    </label>
                                    <span class="text-xs text-white/30 font-mono">Product #{{ pIdx + 1 }}</span>
                                </div>

                                <div class="grid md:grid-cols-3 gap-6 items-start">
                                    <!-- Left: Image Preview & Tier-aware Actions -->
                                    <div class="space-y-2.5 text-center">
                                        <div class="relative group rounded-2xl overflow-hidden border border-white/10 bg-black/40 aspect-square flex items-center justify-center">
                                            <img :src="prod.image" alt="Product" class="w-full h-full object-contain p-2" />
                                            <div
                                                v-if="regeneratingIndex === pIdx"
                                                class="absolute inset-0 bg-black/70 flex flex-col items-center justify-center gap-2 text-xs font-bold text-white"
                                            >
                                                <i class="fas fa-spinner fa-spin text-red text-xl"></i>
                                                <span>Updating Image...</span>
                                            </div>
                                        </div>

                                        <button
                                            type="button"
                                            @click="regenerateProductImage(prod, pIdx)"
                                            :disabled="regeneratingIndex === pIdx"
                                            class="w-full py-2 bg-white/10 hover:bg-white/20 text-white rounded-xl text-xs font-bold transition flex items-center justify-center gap-2 disabled:opacity-40"
                                        >
                                            <i :class="isPro ? 'fas fa-magic text-red' : 'fas fa-search text-sky-400'"></i>
                                            <span>{{ isPro ? 'Regenerate Image with AI' : 'Auto-Find Free Image' }}</span>
                                        </button>

                                        <button
                                            type="button"
                                            @click="openStockPicker(prod, pIdx)"
                                            class="w-full py-2 bg-sky-500/10 hover:bg-sky-500/20 border border-sky-500/20 text-sky-300 rounded-xl text-xs font-bold transition flex items-center justify-center gap-2"
                                        >
                                            <i class="fas fa-images"></i>
                                            <span>Browse Free Stock Photos</span>
                                        </button>
                                    </div>

                                    <!-- Right: Editable Details -->
                                    <div class="md:col-span-2 space-y-4">
                                        <div>
                                            <label class="block text-[11px] font-bold uppercase tracking-widest text-white/40 mb-1">Product Title</label>
                                            <input
                                                type="text"
                                                v-model="prod.name"
                                                class="w-full bg-charcoal border border-white/10 rounded-xl px-4 py-2.5 text-sm text-white focus:border-red focus:ring-0"
                                            />
                                        </div>

                                        <div class="grid sm:grid-cols-3 gap-3">
                                            <div>
                                                <label class="block text-[11px] font-bold uppercase tracking-widest text-white/40 mb-1">Price (KES)</label>
                                                <input
                                                    type="number"
                                                    v-model="prod.price"
                                                    class="w-full bg-charcoal border border-white/10 rounded-xl px-4 py-2.5 text-sm text-white font-mono focus:border-red focus:ring-0"
                                                />
                                            </div>

                                            <div>
                                                <label class="block text-[11px] font-bold uppercase tracking-widest text-white/40 mb-1">Category</label>
                                                <select
                                                    v-model="prod.category_id"
                                                    class="w-full bg-charcoal border border-white/10 rounded-xl px-3 py-2.5 text-sm text-white focus:border-red focus:ring-0"
                                                >
                                                    <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                                                </select>
                                            </div>

                                            <div>
                                                <label class="block text-[11px] font-bold uppercase tracking-widest text-white/40 mb-1">Condition</label>
                                                <select
                                                    v-model="prod.status"
                                                    class="w-full bg-charcoal border border-white/10 rounded-xl px-3 py-2.5 text-sm text-white focus:border-red focus:ring-0"
                                                >
                                                    <option value="Brand new">Brand new</option>
                                                    <option value="Ex-UK">Ex-UK</option>
                                                    <option value="Certified Refurbished">Certified Refurbished</option>
                                                </select>
                                            </div>
                                        </div>

                                        <div>
                                            <div class="flex items-center justify-between mb-1.5">
                                                <label class="text-[11px] font-bold uppercase tracking-widest text-white/40">Technical Specs</label>
                                                <button type="button" @click="addSpecRow(prod)" class="text-[11px] text-red hover:underline font-bold">+ Add Spec</button>
                                            </div>
                                            <div class="space-y-2 max-h-40 overflow-y-auto pr-1">
                                                <div v-for="(row, rIdx) in prod.specList" :key="rIdx" class="flex items-center gap-2">
                                                    <input type="text" v-model="row.key" placeholder="Spec name" class="w-1/3 bg-charcoal border border-white/10 rounded-lg px-2.5 py-1.5 text-xs text-white" />
                                                    <input type="text" v-model="row.value" placeholder="Spec value" class="flex-1 bg-charcoal border border-white/10 rounded-lg px-2.5 py-1.5 text-xs text-white" />
                                                    <button type="button" @click="removeSpecRow(prod, rIdx)" class="text-white/20 hover:text-red p-1">
                                                        <i class="fas fa-times text-xs"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>

                                        <div>
                                            <label class="block text-[11px] font-bold uppercase tracking-widest text-white/40 mb-1">Description (HTML)</label>
                                            <textarea
                                                v-model="prod.description"
                                                rows="3"
                                                class="w-full bg-charcoal border border-white/10 rounded-xl p-3 text-xs text-white font-mono leading-relaxed focus:border-red focus:ring-0"
                                            ></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Modal Footer Navigation -->
                <div class="px-8 py-5 border-t border-white/10 bg-charcoal/50 flex items-center justify-between">
                    <div>
                        <button
                            v-if="currentStep === 2"
                            type="button"
                            @click="currentStep = 1"
                            class="px-5 py-2.5 rounded-xl text-xs font-bold text-white/60 hover:text-white transition"
                        >
                            ← Back to Images
                        </button>
                        <button
                            v-if="currentStep === 4"
                            type="button"
                            @click="currentStep = 2"
                            class="px-5 py-2.5 rounded-xl text-xs font-bold text-white/60 hover:text-white transition"
                        >
                            ← Edit Descriptions
                        </button>
                    </div>

                    <div class="flex items-center gap-3">
                        <button
                            type="button"
                            @click="close"
                            class="px-5 py-2.5 rounded-xl text-xs font-bold text-white/60 hover:text-white transition"
                        >
                            Cancel
                        </button>

                        <button
                            v-if="currentStep === 1"
                            type="button"
                            @click="goToStep2"
                            class="px-6 py-2.5 bg-red hover:bg-red/90 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-lg shadow-red/20"
                        >
                            <span>Next: Describe Products</span>
                            <i class="fas fa-arrow-right text-[10px]"></i>
                        </button>

                        <button
                            v-if="currentStep === 2"
                            type="button"
                            :disabled="!hasValidDescriptions"
                            @click="startGeneration"
                            class="px-8 py-2.5 bg-red hover:bg-red/90 disabled:opacity-40 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-lg shadow-red/20"
                        >
                            <i class="fas fa-magic"></i>
                            <span>Generate with Gemini AI</span>
                        </button>

                        <button
                            v-if="currentStep === 4"
                            type="button"
                            @click="commitApprovedProducts"
                            :disabled="committing || !generatedProducts.some(p => p.approved)"
                            class="px-8 py-3 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-lg shadow-emerald-600/30 disabled:opacity-40"
                        >
                            <i v-if="committing" class="fas fa-spinner fa-spin"></i>
                            <i v-else class="fas fa-check-circle"></i>
                            <span>{{ committing ? 'Importing Products...' : `Import ${generatedProducts.filter(p => p.approved).length} Approved Product(s)` }}</span>
                        </button>
                    </div>
                </div>

            </div>
        </div>
    </Teleport>
</template>
