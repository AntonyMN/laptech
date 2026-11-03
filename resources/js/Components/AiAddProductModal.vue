<script setup>
import { ref, computed, onUnmounted, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import QuillEditor from '@/Components/QuillEditor.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    categories: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'success']);

const currentStep = ref(1);

// Step 1 State: Uploaded images
const uploadedFiles = ref([]); // [{ file, previewUrl, modifyImage, name }]
const fileInput = ref(null);

const triggerFileSelect = () => fileInput.value?.click();

const onFilesPicked = (e) => {
    const files = Array.from(e.target.files || []);
    for (const f of files) {
        uploadedFiles.value.push({
            file: f,
            previewUrl: URL.createObjectURL(f),
            modifyImage: true, // Default to AI enhancement/clean background
            name: f.name,
        });
    }
    if (fileInput.value) fileInput.value.value = '';
};

const removeFile = (index) => {
    if (uploadedFiles.value[index]?.previewUrl) {
        URL.revokeObjectURL(uploadedFiles.value[index].previewUrl);
    }
    uploadedFiles.value.splice(index, 1);
};

// Step 2 State: WYSIWYG Notes & Category
const promptText = ref('');
const selectedCategoryId = ref('');

const applySamplePrompt = (sample) => {
    promptText.value = sample;
};

// Step 3 State: Background Task & Realtime Progress
const taskId = ref(null);
const taskStatus = ref('pending');
const progressPercent = ref(0);
const progressMessage = ref('Submitting request to AI queue...');
const isSubmitting = ref(false);
let echoChannel = null;
let pollTimer = null;

const startGeneration = async () => {
    isSubmitting.value = true;
    currentStep.value = 3;
    progressPercent.value = 5;
    progressMessage.value = 'Uploading assets and dispatching background job...';

    const formData = new FormData();
    formData.append('prompt', promptText.value || '');
    if (selectedCategoryId.value) {
        formData.append('category_id', selectedCategoryId.value);
    }

    const flags = uploadedFiles.value.map(f => f.modifyImage);
    formData.append('image_flags', JSON.stringify(flags));

    uploadedFiles.value.forEach((item, index) => {
        formData.append(`images[${index}]`, item.file);
    });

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
    // 1. Listen via Laravel Echo (Reverb WebSocket)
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

    // 2. Safety Fallback: Polling every 2.5 seconds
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

// Step 4 State: Review & Editing
const generatedProducts = ref([]);
const committing = ref(false);
const regeneratingIndex = ref(null);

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
    try {
        const res = await window.axios.post(route('admin.products.ai.regenerate-image'), {
            product_name: product.name,
            prompt: `Clean high resolution studio render of ${product.name} on white background`,
        });
        const task = res.data;
        if (task?.task_id) {
            // Poll for single image completion
            const interval = setInterval(async () => {
                const check = await window.axios.get(route('admin.products.ai.task-status', task.task_id));
                if (check.data?.status === 'completed') {
                    clearInterval(interval);
                    product.image = check.data.result?.image || product.image;
                    regeneratingIndex.value = null;
                    window.toastr?.success('Image regenerated!');
                } else if (check.data?.status === 'failed') {
                    clearInterval(interval);
                    regeneratingIndex.value = null;
                    window.toastr?.error('Could not regenerate image.');
                }
            }, 2000);
        }
    } catch (e) {
        regeneratingIndex.value = null;
        window.toastr?.error('Failed to trigger image regeneration.');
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
    uploadedFiles.value.forEach((f) => {
        if (f.previewUrl) URL.revokeObjectURL(f.previewUrl);
    });
    uploadedFiles.value = [];
    promptText.value = '';
    selectedCategoryId.value = '';
    taskId.value = null;
    taskStatus.value = 'pending';
    progressPercent.value = 0;
    progressMessage.value = '';
    isSubmitting.value = false;
    generatedProducts.value = [];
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
                <div class="px-8 py-6 border-b border-white/10 flex items-center justify-between bg-charcoal/50">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-red/10 border border-red/20 flex items-center justify-center text-red">
                            <i class="fas fa-magic text-lg"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold font-heading">Add Products with AI</h3>
                            <p class="text-xs text-white/40">Automated inventory cataloguer powered by Google Gemini</p>
                        </div>
                    </div>

                    <!-- Steps Ribbon -->
                    <div class="hidden sm:flex items-center gap-2">
                        <div
                            v-for="s in [
                                { step: 1, label: 'Upload Images' },
                                { step: 2, label: 'Details' },
                                { step: 3, label: 'Generation' },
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

                    <!-- STEP 1: Upload Images & Modification Toggles -->
                    <div v-if="currentStep === 1" class="space-y-6">
                        <div>
                            <h4 class="text-lg font-bold">Step 1: Upload Product Imagery</h4>
                            <p class="text-xs text-white/40 mt-1 leading-relaxed">
                                Upload photos of your hardware or packaging. For each image, you can choose whether the AI should modify it (clean background, remove clutter, enhance clarity) or keep it untouched.
                            </p>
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
                            class="border-2 border-dashed border-white/10 hover:border-red/40 bg-white/5 hover:bg-white/[0.07] rounded-3xl p-10 text-center cursor-pointer transition group"
                        >
                            <div class="w-14 h-14 rounded-2xl bg-white/5 border border-white/10 flex items-center justify-center mx-auto mb-3 text-white/30 group-hover:text-red transition">
                                <i class="fas fa-images text-2xl"></i>
                            </div>
                            <div class="font-bold text-white group-hover:text-red transition text-sm">
                                Click or drag product photos here
                            </div>
                            <p class="text-xs text-white/40 mt-1">
                                Supports PNG, JPG, or WebP. You can select single or multiple products at once.
                            </p>
                        </div>

                        <!-- Uploaded Image Cards Grid -->
                        <div v-if="uploadedFiles.length > 0" class="space-y-3">
                            <div class="flex items-center justify-between text-xs text-white/40 font-bold uppercase tracking-widest">
                                <span>Uploaded Images ({{ uploadedFiles.length }})</span>
                                <span>AI Image Processing Option</span>
                            </div>

                            <div class="grid sm:grid-cols-2 gap-4">
                                <div
                                    v-for="(item, idx) in uploadedFiles"
                                    :key="idx"
                                    class="bg-white/5 border border-white/10 rounded-2xl p-4 flex items-center justify-between gap-4"
                                >
                                    <div class="flex items-center gap-3 min-w-0">
                                        <img
                                            :src="item.previewUrl"
                                            alt="Preview"
                                            class="w-14 h-14 rounded-xl object-cover bg-black/40 border border-white/10 shrink-0"
                                        />
                                        <div class="min-w-0">
                                            <div class="text-xs font-bold text-white truncate max-w-[140px]">{{ item.name }}</div>
                                            <div class="text-[10px] text-white/40">Image #{{ idx + 1 }}</div>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-4">
                                        <label class="flex items-center gap-2 cursor-pointer select-none">
                                            <input
                                                type="checkbox"
                                                v-model="item.modifyImage"
                                                class="rounded border-white/20 bg-charcoal text-red focus:ring-0 focus:ring-offset-0"
                                            />
                                            <span class="text-xs font-medium" :class="item.modifyImage ? 'text-red font-bold' : 'text-white/40'">
                                                {{ item.modifyImage ? 'Enhance (Clean Studio)' : 'Leave as is' }}
                                            </span>
                                        </label>

                                        <button
                                            type="button"
                                            @click="removeFile(idx)"
                                            class="text-white/30 hover:text-red transition p-1"
                                            title="Remove"
                                        >
                                            <i class="fas fa-trash-alt text-xs"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 2: WYSIWYG Details & Raw Description -->
                    <div v-if="currentStep === 2" class="space-y-6">
                        <div>
                            <h4 class="text-lg font-bold">Step 2: Provide Product Details or Notes</h4>
                            <p class="text-xs text-white/40 mt-1 leading-relaxed">
                                Enter minimal specifications, pricing, model numbers, or paste supplier notes. Gemini will extract, structure, and categorize each product automatically.
                            </p>
                        </div>

                        <!-- Optional Category -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-widest text-white/40 mb-2">
                                Target Category (Optional)
                            </label>
                            <select
                                v-model="selectedCategoryId"
                                class="w-full bg-white/5 border border-white/10 rounded-2xl px-4 py-3 text-sm text-white focus:border-red focus:ring-0"
                            >
                                <option value="" class="bg-charcoal text-white">Auto-detect from existing store categories</option>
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

                        <!-- Quick Template Chips -->
                        <div class="space-y-2">
                            <span class="text-xs text-white/40">Quick examples:</span>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    @click="applySamplePrompt('Dell Latitude 5420 i7 11th Gen 16GB RAM 512GB SSD KES 58,000 Ex-UK with charger and 6 months warranty.')"
                                    class="text-xs bg-white/5 hover:bg-white/10 border border-white/10 rounded-xl px-3 py-1.5 text-white/70 hover:text-white transition"
                                >
                                    Laptop Sample
                                </button>
                                <button
                                    type="button"
                                    @click="applySamplePrompt('HPE ProLiant DL380 Gen10 2U Rack Server, 2x Intel Xeon Silver 4210, 64GB DDR4, 8-Bay SFF, 2x 800W PSU. Price: KES 340,000. Certified Refurbished.')"
                                    class="text-xs bg-white/5 hover:bg-white/10 border border-white/10 rounded-xl px-3 py-1.5 text-white/70 hover:text-white transition"
                                >
                                    Server Sample
                                </button>
                                <button
                                    type="button"
                                    @click="applySamplePrompt('Batch shipment: 1. Lenovo ThinkPad T14 Gen 2 i5 16GB 256GB SSD KES 48,000 Ex-UK. 2. HP EliteBook 840 G7 i7 16GB 512GB SSD KES 55,000 Ex-UK.')"
                                    class="text-xs bg-white/5 hover:bg-white/10 border border-white/10 rounded-xl px-3 py-1.5 text-white/70 hover:text-white transition"
                                >
                                    Multi-Product Batch
                                </button>
                            </div>
                        </div>

                        <!-- WYSIWYG Editor -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-widest text-white/40 mb-2">
                                Product Details & Specifications
                            </label>
                            <QuillEditor
                                v-model="promptText"
                                placeholder="Paste supplier specifications, write brief notes, or list multiple products here…"
                            />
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
                                {{ taskStatus === 'failed' ? 'Generation Stopped' : 'Gemini AI is Generating Products' }}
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
                                ← Go Back & Edit Prompt
                            </button>
                        </div>
                    </div>

                    <!-- STEP 4: Review and Interactive Approval -->
                    <div v-if="currentStep === 4" class="space-y-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <h4 class="text-lg font-bold">Step 4: Review Generated Products</h4>
                                <p class="text-xs text-white/40 mt-1">
                                    {{ generatedProducts.length }} product(s) detected. Make any edits, regenerate images, or adjust specs before approving.
                                </p>
                            </div>
                            <span class="text-xs font-bold px-3 py-1 bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 rounded-full">
                                Ready for Commit
                            </span>
                        </div>

                        <!-- Products List Cards -->
                        <div class="space-y-6">
                            <div
                                v-for="(prod, pIdx) in generatedProducts"
                                :key="prod.id || pIdx"
                                :class="prod.approved ? 'border-white/10 bg-white/5' : 'border-white/5 bg-white/[0.02] opacity-60'"
                                class="border rounded-3xl p-6 space-y-6 transition"
                            >
                                <!-- Top Bar: Checkbox Approval & Header -->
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
                                    <!-- Left: Image Preview & Regenerate Image Button -->
                                    <div class="space-y-3 text-center">
                                        <div class="relative group rounded-2xl overflow-hidden border border-white/10 bg-black/40 aspect-square flex items-center justify-center">
                                            <img
                                                :src="prod.image"
                                                alt="Product"
                                                class="w-full h-full object-contain p-2"
                                            />
                                            <div
                                                v-if="regeneratingIndex === pIdx"
                                                class="absolute inset-0 bg-black/70 flex flex-col items-center justify-center gap-2 text-xs font-bold text-white"
                                            >
                                                <i class="fas fa-spinner fa-spin text-red text-xl"></i>
                                                <span>Enhancing...</span>
                                            </div>
                                        </div>

                                        <button
                                            type="button"
                                            @click="regenerateProductImage(prod, pIdx)"
                                            :disabled="regeneratingIndex === pIdx"
                                            class="w-full py-2 bg-white/10 hover:bg-white/20 text-white rounded-xl text-xs font-bold transition flex items-center justify-center gap-2 disabled:opacity-40"
                                        >
                                            <i class="fas fa-magic text-red"></i>
                                            <span>Regenerate Image with AI</span>
                                        </button>
                                    </div>

                                    <!-- Right: Editable Details -->
                                    <div class="md:col-span-2 space-y-4">
                                        <!-- Title -->
                                        <div>
                                            <label class="block text-[11px] font-bold uppercase tracking-widest text-white/40 mb-1">Product Title</label>
                                            <input
                                                type="text"
                                                v-model="prod.name"
                                                class="w-full bg-charcoal border border-white/10 rounded-xl px-4 py-2.5 text-sm text-white focus:border-red focus:ring-0"
                                            />
                                        </div>

                                        <!-- Price, Category, Status -->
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
                                                    <option
                                                        v-for="c in categories"
                                                        :key="c.id"
                                                        :value="c.id"
                                                    >
                                                        {{ c.name }}
                                                    </option>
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

                                        <!-- Specifications Key-Value Editor -->
                                        <div>
                                            <div class="flex items-center justify-between mb-1.5">
                                                <label class="text-[11px] font-bold uppercase tracking-widest text-white/40">Technical Specs</label>
                                                <button
                                                    type="button"
                                                    @click="addSpecRow(prod)"
                                                    class="text-[11px] text-red hover:underline font-bold"
                                                >
                                                    + Add Spec
                                                </button>
                                            </div>
                                            <div class="space-y-2 max-h-40 overflow-y-auto pr-1">
                                                <div
                                                    v-for="(row, rIdx) in prod.specList"
                                                    :key="rIdx"
                                                    class="flex items-center gap-2"
                                                >
                                                    <input
                                                        type="text"
                                                        v-model="row.key"
                                                        placeholder="Spec name"
                                                        class="w-1/3 bg-charcoal border border-white/10 rounded-lg px-2.5 py-1.5 text-xs text-white"
                                                    />
                                                    <input
                                                        type="text"
                                                        v-model="row.value"
                                                        placeholder="Spec value"
                                                        class="flex-1 bg-charcoal border border-white/10 rounded-lg px-2.5 py-1.5 text-xs text-white"
                                                    />
                                                    <button
                                                        type="button"
                                                        @click="removeSpecRow(prod, rIdx)"
                                                        class="text-white/20 hover:text-red p-1"
                                                    >
                                                        <i class="fas fa-times text-xs"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- HTML Description -->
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
                            ← Edit Input Notes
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
                            @click="currentStep = 2"
                            class="px-6 py-2.5 bg-red hover:bg-red/90 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-lg shadow-red/20"
                        >
                            <span>Next: Product Details</span>
                            <i class="fas fa-arrow-right text-[10px]"></i>
                        </button>

                        <button
                            v-if="currentStep === 2"
                            type="button"
                            @click="startGeneration"
                            class="px-8 py-2.5 bg-red hover:bg-red/90 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-lg shadow-red/20"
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

