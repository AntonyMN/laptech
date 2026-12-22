<script setup>
import { ref, computed, watch, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';
import QuillEditor from '@/Components/QuillEditor.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    selectedProducts: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'success']);

const currentStep = ref(1);

// Step 1: Selection items
const activeSelection = ref([]);

watch(() => props.show, (newVal) => {
    if (newVal) {
        activeSelection.value = [...props.selectedProducts];
        currentStep.value = 1;
    } else {
        cleanupRealtime();
    }
});

const removeProduct = (id) => {
    activeSelection.value = activeSelection.value.filter(p => p.id !== id);
};

// Step 2: Instructions
const instructions = ref('');

const applySampleInstruction = (sample) => {
    instructions.value = sample;
};

// Step 3: Background generation & progress
const taskId = ref(null);
const taskStatus = ref('pending');
const progressPercent = ref(0);
const progressMessage = ref('Preparing bulk update request...');
const isSubmitting = ref(false);
let echoChannel = null;
let pollTimer = null;

const startBulkEdit = async () => {
    if (!activeSelection.value.length) {
        window.toastr?.error('Please select at least one product.');
        return;
    }
    if (!instructions.value || !instructions.value.trim()) {
        window.toastr?.error('Please provide bulk editing instructions.');
        return;
    }

    isSubmitting.value = true;
    currentStep.value = 3;
    progressPercent.value = 10;
    progressMessage.value = 'Queuing bulk transformation task...';

    try {
        const response = await window.axios.post(route('admin.products.ai.bulk-edit'), {
            product_ids: activeSelection.value.map(p => p.id),
            instructions: instructions.value,
        });

        if (response.data?.task_id) {
            taskId.value = response.data.task_id;
            listenForTaskUpdates(taskId.value);
        } else {
            throw new Error('No task ID returned.');
        }
    } catch (err) {
        taskStatus.value = 'failed';
        progressMessage.value = err.response?.data?.message || err.message || 'Failed to dispatch task.';
        isSubmitting.value = false;
    }
};

const listenForTaskUpdates = (id) => {
    // 1. Echo WebSocket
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
                    progressMessage.value = e.error || 'Bulk generation failed.';
                }
            });
        } catch (e) {
            console.warn('Echo subscription warning:', e);
        }
    }

    // 2. Polling Fallback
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
                    progressMessage.value = data.error || 'Bulk generation failed.';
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

// Step 4: Diff review & commit
const diffItems = ref([]);
const committing = ref(false);

const onTaskCompleted = (result) => {
    cleanupRealtime();
    isSubmitting.value = false;
    const items = result?.items || [];
    diffItems.value = items.map(item => ({
        ...item,
        approved: true,
    }));
    currentStep.value = 4;
};

const commitBulkChanges = async () => {
    committing.value = true;
    try {
        const payload = diffItems.value.map(item => ({
            id: item.id,
            changes: item.changes,
            approved: item.approved,
        }));

        const res = await window.axios.post(route('admin.products.ai.commit-bulk-edit'), {
            items: payload,
        });

        window.toastr?.success(res.data.message || 'Bulk changes applied.');
        emit('success');
        close();
        router.reload({ only: ['products'] });
    } catch (err) {
        window.toastr?.error(err.response?.data?.message || 'Failed to apply bulk updates.');
    } finally {
        committing.value = false;
    }
};

const close = () => {
    cleanupRealtime();
    instructions.value = '';
    taskId.value = null;
    progressPercent.value = 0;
    progressMessage.value = '';
    diffItems.value = [];
    currentStep.value = 1;
    emit('close');
};

onUnmounted(() => {
    cleanupRealtime();
});
</script>

<template>
    <Teleport to="body">
        <div v-if="show" class="fixed inset-0 z-[70] flex items-center justify-center p-4 sm:p-6 overflow-y-auto">
            <!-- Backdrop -->
            <div class="fixed inset-0 bg-black/80 backdrop-blur-sm transition-opacity" @click="close"></div>

            <!-- Modal Content -->
            <div class="relative w-full max-w-4xl bg-charcoal-light border border-white/10 rounded-[2rem] shadow-2xl text-white overflow-hidden my-8 z-10 flex flex-col max-h-[90vh]">
                
                <!-- Header -->
                <div class="px-8 py-6 border-b border-white/10 flex items-center justify-between bg-charcoal/50">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-orange-500/10 border border-orange-500/20 flex items-center justify-center text-orange-400">
                            <i class="fas fa-layer-group text-lg"></i>
                        </div>
                        <div>
                            <h3 class="text-xl font-bold font-heading">AI Bulk Catalog Editor</h3>
                            <p class="text-xs text-white/40">Apply natural language transformations across selected products</p>
                        </div>
                    </div>

                    <!-- Steps Ribbon -->
                    <div class="hidden sm:flex items-center gap-2">
                        <div
                            v-for="s in [
                                { step: 1, label: 'Selected' },
                                { step: 2, label: 'Instructions' },
                                { step: 3, label: 'Processing' },
                                { step: 4, label: 'Review & Diff' }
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

                <!-- Body -->
                <div class="p-8 overflow-y-auto flex-1 space-y-6">

                    <!-- STEP 1: Review Selected Products -->
                    <div v-if="currentStep === 1" class="space-y-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <h4 class="text-lg font-bold">Step 1: Verify Selected Products</h4>
                                <p class="text-xs text-white/40 mt-1">
                                    You have selected {{ activeSelection.length }} product(s) to edit with AI. Remove any you don't wish to modify.
                                </p>
                            </div>
                            <span class="text-xs font-bold px-3 py-1 bg-white/5 border border-white/10 rounded-full text-white/70">
                                {{ activeSelection.length }} Items
                            </span>
                        </div>

                        <div v-if="activeSelection.length === 0" class="py-12 text-center text-white/40 text-sm">
                            No products currently selected.
                        </div>

                        <div v-else class="grid sm:grid-cols-2 gap-3 max-h-96 overflow-y-auto pr-1">
                            <div
                                v-for="p in activeSelection"
                                :key="p.id"
                                class="bg-white/5 border border-white/10 rounded-2xl p-4 flex items-center justify-between gap-3"
                            >
                                <div class="flex items-center gap-3 min-w-0">
                                    <img
                                        :src="p.image || '/images/cat_av.png'"
                                        alt=""
                                        class="w-12 h-12 rounded-xl object-contain bg-black/40 border border-white/10 shrink-0 p-1"
                                    />
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-white truncate max-w-[180px]">{{ p.name }}</div>
                                        <div class="text-[11px] font-mono text-emerald-400">KES {{ Number(p.price).toLocaleString() }}</div>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    @click="removeProduct(p.id)"
                                    class="text-white/30 hover:text-red p-1 transition"
                                    title="Exclude from bulk edit"
                                >
                                    <i class="fas fa-times text-xs"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- STEP 2: Instructions in WYSIWYG -->
                    <div v-if="currentStep === 2" class="space-y-6">
                        <div>
                            <h4 class="text-lg font-bold">Step 2: Specify Bulk Transformations</h4>
                            <p class="text-xs text-white/40 mt-1 leading-relaxed">
                                Describe the changes you want Gemini to apply across all {{ activeSelection.length }} selected products.
                            </p>
                        </div>

                        <!-- Template Chips -->
                        <div class="space-y-2">
                            <span class="text-xs text-white/40">Quick commands:</span>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    @click="applySampleInstruction('Apply a 10% promotional discount to all prices and round to the nearest 500 KES.')"
                                    class="text-xs bg-white/5 hover:bg-white/10 border border-white/10 rounded-xl px-3 py-1.5 text-white/70 hover:text-white transition"
                                >
                                    Apply 10% Discount
                                </button>
                                <button
                                    type="button"
                                    @click="applySampleInstruction('Change condition status to Certified Refurbished and append: \'Includes Laptech 6-Month Comprehensive Hardware Warranty\' to the end of each description.')"
                                    class="text-xs bg-white/5 hover:bg-white/10 border border-white/10 rounded-xl px-3 py-1.5 text-white/70 hover:text-white transition"
                                >
                                    Update Warranty & Status
                                </button>
                                <button
                                    type="button"
                                    @click="applySampleInstruction('Standardize technical specifications to clearly list Processor, RAM, and Storage keys.')"
                                    class="text-xs bg-white/5 hover:bg-white/10 border border-white/10 rounded-xl px-3 py-1.5 text-white/70 hover:text-white transition"
                                >
                                    Standardize Specs
                                </button>
                            </div>
                        </div>

                        <!-- WYSIWYG Editor -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-widest text-white/40 mb-2">
                                Modification Prompt (WYSIWYG)
                            </label>
                            <QuillEditor
                                v-model="instructions"
                                placeholder="E.g., Increase prices by 5%, change warranty text, or modify description tone…"
                            />
                        </div>
                    </div>

                    <!-- STEP 3: Background Generation & Progress via Reverb -->
                    <div v-if="currentStep === 3" class="py-12 px-4 text-center space-y-6">
                        <div class="relative w-24 h-24 mx-auto">
                            <div class="absolute inset-0 rounded-3xl bg-orange-500/20 blur-xl animate-pulse"></div>
                            <div class="relative w-24 h-24 rounded-3xl bg-charcoal border border-orange-500/30 flex items-center justify-center text-orange-400 text-3xl">
                                <i :class="taskStatus === 'failed' ? 'fas fa-exclamation-triangle text-red' : 'fas fa-cog fa-spin'"></i>
                            </div>
                        </div>

                        <div class="max-w-md mx-auto space-y-2">
                            <h4 class="text-xl font-bold font-heading">
                                {{ taskStatus === 'failed' ? 'Modification Failed' : 'Computing Bulk Transformations' }}
                            </h4>
                            <p class="text-sm text-white/50 leading-relaxed">
                                {{ progressMessage }}
                            </p>
                        </div>

                        <!-- Progress Bar -->
                        <div class="max-w-md mx-auto space-y-2">
                            <div class="w-full bg-white/10 h-3 rounded-full overflow-hidden p-0.5 border border-white/5">
                                <div
                                    class="h-full bg-gradient-to-r from-orange-500 via-red to-orange-500 rounded-full transition-all duration-500 shadow-lg shadow-orange-500/50"
                                    :style="{ width: `${progressPercent}%` }"
                                ></div>
                            </div>
                            <div class="flex items-center justify-between text-xs font-mono text-white/40">
                                <span>{{ taskStatus === 'failed' ? 'Error' : 'Reverb Realtime Stream' }}</span>
                                <span class="font-bold text-white">{{ progressPercent }}%</span>
                            </div>
                        </div>

                        <div v-if="taskStatus === 'failed'" class="pt-4">
                            <button
                                type="button"
                                @click="currentStep = 2"
                                class="px-6 py-2.5 bg-white/10 hover:bg-white/20 text-white rounded-xl text-xs font-bold transition"
                            >
                                ← Go Back & Adjust Instructions
                            </button>
                        </div>
                    </div>

                    <!-- STEP 4: Review Diff & Approve -->
                    <div v-if="currentStep === 4" class="space-y-6">
                        <div class="flex items-center justify-between">
                            <div>
                                <h4 class="text-lg font-bold">Step 4: Review Proposed Changes</h4>
                                <p class="text-xs text-white/40 mt-1">
                                    Review the computed diffs below before applying them to the live catalog.
                                </p>
                            </div>
                            <span class="text-xs font-bold px-3 py-1 bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 rounded-full">
                                {{ diffItems.length }} Diffs Computed
                            </span>
                        </div>

                        <div class="space-y-4 max-h-[50vh] overflow-y-auto pr-1">
                            <div
                                v-for="item in diffItems"
                                :key="item.id"
                                :class="item.approved ? 'border-white/10 bg-white/5' : 'border-white/5 bg-white/[0.02] opacity-50'"
                                class="border rounded-2xl p-5 space-y-4 transition"
                            >
                                <div class="flex items-center justify-between">
                                    <label class="flex items-center gap-3 cursor-pointer select-none">
                                        <input
                                            type="checkbox"
                                            v-model="item.approved"
                                            class="rounded border-white/20 bg-charcoal text-red focus:ring-0 focus:ring-offset-0 w-4 h-4"
                                        />
                                        <span class="text-sm font-bold text-white">{{ item.name }}</span>
                                    </label>
                                    <span class="text-xs text-white/40 italic">{{ item.summary }}</span>
                                </div>

                                <!-- Field Changes Diff Grid -->
                                <div class="grid sm:grid-cols-2 gap-3 pt-2 border-t border-white/5 text-xs">
                                    <div
                                        v-for="(val, field) in item.changes"
                                        :key="field"
                                        class="bg-black/30 rounded-xl p-3 space-y-1"
                                    >
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-white/40">{{ field }}</div>
                                        <div class="flex items-center gap-2">
                                            <span class="line-through text-red/70 font-mono">{{ typeof val.old === 'object' ? JSON.stringify(val.old) : val.old }}</span>
                                            <span class="text-white/30">→</span>
                                            <span class="text-emerald-400 font-bold font-mono">{{ typeof val.new === 'object' ? JSON.stringify(val.new) : val.new }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Footer -->
                <div class="px-8 py-5 border-t border-white/10 bg-charcoal/50 flex items-center justify-between">
                    <div>
                        <button
                            v-if="currentStep === 2"
                            type="button"
                            @click="currentStep = 1"
                            class="px-5 py-2.5 rounded-xl text-xs font-bold text-white/60 hover:text-white transition"
                        >
                            ← Back to Products
                        </button>
                        <button
                            v-if="currentStep === 4"
                            type="button"
                            @click="currentStep = 2"
                            class="px-5 py-2.5 rounded-xl text-xs font-bold text-white/60 hover:text-white transition"
                        >
                            ← Adjust Instructions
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
                            :disabled="activeSelection.length === 0"
                            class="px-6 py-2.5 bg-red hover:bg-red/90 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-lg shadow-red/20 disabled:opacity-40"
                        >
                            <span>Next: Set Instructions</span>
                            <i class="fas fa-arrow-right text-[10px]"></i>
                        </button>

                        <button
                            v-if="currentStep === 2"
                            type="button"
                            @click="startBulkEdit"
                            class="px-8 py-2.5 bg-red hover:bg-red/90 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-lg shadow-red/20"
                        >
                            <i class="fas fa-magic"></i>
                            <span>Compute Changes</span>
                        </button>

                        <button
                            v-if="currentStep === 4"
                            type="button"
                            @click="commitBulkChanges"
                            :disabled="committing || !diffItems.some(i => i.approved)"
                            class="px-8 py-3 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-lg shadow-emerald-600/30 disabled:opacity-40"
                        >
                            <i v-if="committing" class="fas fa-spinner fa-spin"></i>
                            <i v-else class="fas fa-check-circle"></i>
                            <span>{{ committing ? 'Applying Updates...' : `Apply Changes to ${diffItems.filter(i => i.approved).length} Product(s)` }}</span>
                        </button>
                    </div>
                </div>

            </div>
        </div>
    </Teleport>
</template>

