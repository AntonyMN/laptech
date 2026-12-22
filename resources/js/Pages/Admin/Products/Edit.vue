<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { useForm, Link } from '@inertiajs/vue3';
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';

const props = defineProps({
    product: Object,
    categories: Array,
    aiTier: { type: String, default: 'free' },
});

const isPro = computed(() => props.aiTier === 'pro');

const form = useForm({
    name: props.product.name,
    slug: props.product.slug,
    description: props.product.description,
    price: props.product.price,
    stock: props.product.stock ?? '',
    category_id: props.product.category_id,
    image: props.product.image,
    image_file: null,
    is_featured: props.product.is_featured,
    is_out_of_market: props.product.is_out_of_market ?? false,
    specifications: [],
    status: props.product.status || 'Brand new',
    _method: 'PATCH',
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

const cleanupAi = () => {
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
    cleanupAi();
});

onMounted(() => {
    if (props.product.specifications) {
        form.specifications = Object.entries(props.product.specifications).map(([key, value]) => ({
            key,
            value
        }));
    }
});

const addSpec = () => {
    form.specifications.push({ key: '', value: '' });
};

const removeSpec = (index) => {
    form.specifications.splice(index, 1);
};

const submit = () => {
    form.post(route('admin.products.update', props.product.id));
};

const listenForAiTask = (taskId, onComplete, onError) => {
    cleanupAi();

    window.ensureEcho?.();
    if (window.Echo) {
        try {
            echoChannel = window.Echo.channel(`ai-tasks.${taskId}`);
            echoChannel.listen('.progress.updated', (e) => {
                aiStatusMessage.value = e.status_message || 'Processing with Gemini...';
            });
            echoChannel.listen('.task.completed', (e) => {
                cleanupAi();
                if (e.status === 'completed') {
                    onComplete(e.result);
                } else {
                    onError(e.error || 'AI processing encountered an error.');
                }
            });
        } catch (e) {}
    }

    pollTimer = setInterval(async () => {
        try {
            const res = await window.axios.get(route('admin.products.ai.task-status', taskId));
            const data = res.data;
            if (data) {
                aiStatusMessage.value = data.status_message || aiStatusMessage.value;
                if (data.status === 'completed') {
                    cleanupAi();
                    onComplete(data.result);
                } else if (data.status === 'failed') {
                    cleanupAi();
                    onError(data.error || 'AI processing failed.');
                }
            }
        } catch (e) {}
    }, 2000);
};

const triggerRegenerateContent = async () => {
    aiContentBusy.value = true;
    aiStatusMessage.value = 'Contacting Gemini model for content generation...';

    try {
        const payload = {
            product_id: props.product.id,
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

const stockQuery = ref(props.product.name || '');
const stockResults = ref([]);
const stockLoading = ref(false);

const openAiImageModal = () => {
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
            product_id: props.product.id,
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
</script>

<template>
    <AdminLayout :title="'Edit ' + product.name">
        <div class="max-w-4xl">
            <form @submit.prevent="submit" class="space-y-12">
                <div class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-12">
                    <h3 class="text-xl font-bold mb-8">Basic Information</h3>
                    <div class="grid md:grid-cols-2 gap-8">
                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Product Name</label>
                            <input v-model="form.name" type="text" class="w-full bg-charcoal border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition" required />
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Slug</label>
                            <input v-model="form.slug" type="text" class="w-full bg-charcoal border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition" required />
                        </div>
                    </div>

                    <div class="mt-8 space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Description</label>
                            <button
                                type="button"
                                @click="showAiContentDialog = true"
                                :disabled="aiContentBusy"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-red/10 hover:bg-red/20 text-red text-xs font-bold transition disabled:opacity-50"
                            >
                                <i v-if="aiContentBusy" class="fas fa-circle-notch fa-spin text-xs"></i>
                                <i v-else class="fas fa-wand-magic-sparkles text-xs"></i>
                                {{ aiContentBusy ? 'Regenerating...' : 'Regenerate Content with AI' }}
                            </button>
                        </div>
                        <textarea v-model="form.description" rows="5" class="w-full bg-charcoal border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition" required></textarea>
                    </div>

                    <div class="grid md:grid-cols-4 gap-8 mt-8">
                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Price ({{ $page.props.settings?.currency || 'KES' }})</label>
                            <input v-model="form.price" type="number" class="w-full bg-charcoal border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition" required />
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Stock Level <span class="text-white/20 normal-case">(Optional)</span></label>
                            <input v-model="form.stock" type="number" placeholder="Untracked" class="w-full bg-charcoal border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition" />
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Category</label>
                            <select v-model="form.category_id" class="w-full bg-charcoal border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition" required>
                                <option value="">Select Category</option>
                                <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Status / Condition</label>
                            <select v-model="form.status" class="w-full bg-charcoal border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition" required>
                                <option value="Brand new">Brand new</option>
                                <option value="Ex-UK">Ex-UK</option>
                                <option value="Certified Refurbished">Certified Refurbished</option>
                            </select>
                        </div>
                    </div>

                    <div class="mt-8 space-y-4">
                        <div class="flex items-center justify-between">
                            <label class="text-xs font-bold uppercase tracking-widest text-white/30">Product Image</label>
                            <button
                                type="button"
                                @click="openAiImageModal"
                                :disabled="aiImageBusy"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-red/10 hover:bg-red/20 text-red text-xs font-bold transition disabled:opacity-50"
                            >
                                <i v-if="aiImageBusy" class="fas fa-circle-notch fa-spin text-xs"></i>
                                <i v-else :class="isPro ? 'fas fa-wand-magic-sparkles text-xs' : 'fas fa-images text-xs'"></i>
                                {{ aiImageBusy ? 'Working...' : (isPro ? 'Regenerate Image with AI' : 'Find Free Stock Image') }}
                            </button>
                        </div>
                        <div class="grid md:grid-cols-2 gap-8">
                            <div class="space-y-2">
                                <label class="text-xs font-bold uppercase tracking-widest text-white/30">Upload New Image</label>
                                <input @input="form.image_file = $event.target.files[0]" type="file" class="w-full bg-charcoal border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition" />
                            </div>
                            <div class="space-y-2">
                                <label class="text-xs font-bold uppercase tracking-widest text-white/30">Or Image URL</label>
                                <input v-model="form.image" type="text" placeholder="https://..." class="w-full bg-charcoal border-white/5 rounded-2xl p-4 focus:border-red focus:ring-red transition" />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Specifications -->
                <div class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-12">
                    <div class="flex items-center justify-between mb-8">
                        <div>
                            <h3 class="text-xl font-bold">Specifications</h3>
                            <p class="text-white/40 text-sm">Add technical details as key-value pairs.</p>
                        </div>
                        <button type="button" @click="addSpec" class="px-4 py-2 bg-red/10 text-red rounded-xl font-bold hover:bg-red/20 transition flex items-center gap-2">
                            <i class="fas fa-plus text-xs"></i> Add Spec
                        </button>
                    </div>
                    
                    <div class="space-y-4">
                        <div v-for="(spec, index) in form.specifications" :key="index" class="flex gap-4 items-start">
                            <input v-model="spec.key" type="text" placeholder="Key (e.g. CPU)" class="flex-1 bg-charcoal border-white/5 rounded-xl p-3 focus:border-red transition" />
                            <input v-model="spec.value" type="text" placeholder="Value (e.g. Core i7)" class="flex-1 bg-charcoal border-white/5 rounded-xl p-3 focus:border-red transition" />
                            <button @click="removeSpec(index)" type="button" class="w-12 h-12 rounded-xl bg-white/5 text-white/30 hover:text-red transition flex items-center justify-center">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <div v-if="form.specifications.length === 0" class="text-center py-8 text-white/10 italic">
                            No specifications added yet.
                        </div>
                    </div>
                </div>

                <div class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-12 space-y-6">
                    <div class="flex items-center gap-4">
                        <input v-model="form.is_featured" type="checkbox" id="is_featured" class="w-6 h-6 bg-charcoal border-white/5 rounded text-red focus:ring-red" />
                        <label for="is_featured" class="text-sm font-bold text-white/70">Feature this product on homepage</label>
                    </div>
                    <div class="flex items-start gap-4 pt-6 border-t border-white/5">
                        <input v-model="form.is_out_of_market" type="checkbox" id="is_out_of_market" class="w-6 h-6 mt-0.5 bg-charcoal border-amber-500/30 rounded text-amber-500 focus:ring-amber-500" />
                        <div>
                            <label for="is_out_of_market" class="text-sm font-bold text-amber-400">Flag as Out of Market</label>
                            <p class="text-xs text-white/40">Product is no longer available in the market. It will be completely hidden from public storefront and catalog search.</p>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-4 pt-8">
                    <Link :href="route('admin.products.index')" class="px-8 py-4 rounded-2xl font-bold text-white/40 hover:text-white transition">Cancel</Link>
                    <button type="submit" class="bg-red hover:bg-red-light text-white px-12 py-4 rounded-2xl font-black transition shadow-xl shadow-red/20" :disabled="form.processing">
                        Update Product
                    </button>
                </div>
            </form>

            <!-- Sub-dialog for Content -->
            <div v-if="showAiContentDialog" class="fixed inset-0 z-[80] flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/80 backdrop-blur-sm" @click="!aiContentBusy && (showAiContentDialog = false)"></div>
                <div class="relative w-full max-w-lg bg-charcoal-light border border-white/15 rounded-3xl shadow-2xl p-8 text-white space-y-5">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <span class="w-10 h-10 rounded-xl bg-red/15 flex items-center justify-center text-red">
                                <i class="fas fa-wand-magic-sparkles"></i>
                            </span>
                            <div>
                                <h4 class="font-bold text-lg">Regenerate Content with AI</h4>
                                <p class="text-xs text-white/40">Powered by Gemini for {{ form.name }}</p>
                            </div>
                        </div>
                        <button v-if="!aiContentBusy" type="button" @click="showAiContentDialog = false" class="text-white/40 hover:text-white">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>

                    <div class="space-y-2">
                        <label class="text-xs font-bold uppercase tracking-widest text-white/40">Optional Guidance</label>
                        <textarea v-model="aiContentGuidance" :disabled="aiContentBusy" rows="3" placeholder="e.g. Focus on battery performance, high-load CAD capability, and enterprise warranty..." class="w-full bg-charcoal border border-white/10 rounded-xl p-3 text-sm focus:border-red focus:ring-0 transition"></textarea>
                    </div>

                    <div v-if="aiContentBusy" class="p-4 bg-red/10 border border-red/20 rounded-xl flex items-center gap-3 text-red text-sm">
                        <i class="fas fa-circle-notch fa-spin text-lg shrink-0"></i>
                        <div>
                            <div class="font-bold text-xs uppercase tracking-wider">Generating in Background</div>
                            <div class="text-xs opacity-80">{{ aiStatusMessage }}</div>
                        </div>
                    </div>

                    <div class="flex justify-end gap-3 pt-2">
                        <button type="button" @click="showAiContentDialog = false" :disabled="aiContentBusy" class="px-5 py-2.5 rounded-xl text-sm text-white/60 hover:text-white">Cancel</button>
                        <button type="button" @click="triggerRegenerateContent" :disabled="aiContentBusy" class="inline-flex items-center gap-2 bg-red hover:bg-red-light text-white px-6 py-2.5 rounded-xl font-bold text-sm transition">
                            <i v-if="aiContentBusy" class="fas fa-circle-notch fa-spin"></i>
                            <i v-else class="fas fa-bolt"></i>
                            {{ aiContentBusy ? 'Working...' : 'Generate Now' }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Sub-dialog for Image -->
            <div v-if="showAiImageDialog" class="fixed inset-0 z-[80] flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/80 backdrop-blur-sm" @click="!aiImageBusy && (showAiImageDialog = false)"></div>
                <div class="relative w-full max-w-xl bg-charcoal-light border border-white/15 rounded-3xl shadow-2xl p-8 text-white space-y-5">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <span class="w-10 h-10 rounded-xl bg-red/15 flex items-center justify-center text-red">
                                <i :class="isPro ? 'fas fa-image' : 'fas fa-search'"></i>
                            </span>
                            <div>
                                <div class="flex items-center gap-2">
                                    <h4 class="font-bold text-lg">{{ isPro ? 'Regenerate Image with AI' : 'Look Up Free Stock Image' }}</h4>
                                    <span :class="isPro ? 'text-amber-400 bg-amber-500/10 border-amber-500/30' : 'text-sky-400 bg-sky-500/10 border-sky-500/30'" class="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full border">
                                        {{ isPro ? 'Pro Tier' : 'Free Tier' }}
                                    </span>
                                </div>
                                <p class="text-xs text-white/40">{{ isPro ? `Studio render or free stock photo for ${form.name}` : `Search Unsplash / Wikimedia for ${form.name}` }}</p>
                            </div>
                        </div>
                        <button v-if="!aiImageBusy" type="button" @click="showAiImageDialog = false" class="text-white/40 hover:text-white">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>

                    <div class="space-y-3 bg-charcoal/70 border border-white/10 rounded-2xl p-4">
                        <label class="text-xs font-bold uppercase tracking-widest text-white/40 block">Search Free Stock Photos (Unsplash / Wikimedia)</label>
                        <div class="flex gap-2">
                            <input
                                v-model="stockQuery"
                                @keyup.enter="searchStockImages"
                                type="text"
                                placeholder="e.g. HP EliteBook laptop"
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
                        <div v-if="stockResults.length > 0" class="grid grid-cols-3 gap-3 pt-1">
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
                        <label class="text-xs font-bold uppercase tracking-widest text-white/40">Or Studio Rendering Prompt (Pro Tier)</label>
                        <textarea v-model="aiImagePrompt" :disabled="aiImageBusy" rows="2" placeholder="e.g. Crisp white studio background, subtle ground reflection, angled view..." class="w-full bg-charcoal border border-white/10 rounded-xl p-3 text-sm focus:border-red focus:ring-0 transition"></textarea>
                    </div>

                    <div v-if="aiImageBusy" class="p-4 bg-red/10 border border-red/20 rounded-xl flex items-center gap-3 text-red text-sm">
                        <i class="fas fa-circle-notch fa-spin text-lg shrink-0"></i>
                        <div>
                            <div class="font-bold text-xs uppercase tracking-wider">{{ isPro ? 'Rendering Imagery' : 'Fetching Image' }}</div>
                            <div class="text-xs opacity-80">{{ aiStatusMessage }}</div>
                        </div>
                    </div>

                    <div class="flex justify-end gap-3 pt-2">
                        <button type="button" @click="showAiImageDialog = false" :disabled="aiImageBusy" class="px-5 py-2.5 rounded-xl text-sm text-white/60 hover:text-white">Cancel</button>
                        <button type="button" @click="triggerRegenerateImage" :disabled="aiImageBusy" class="inline-flex items-center gap-2 bg-red hover:bg-red-light text-white px-6 py-2.5 rounded-xl font-bold text-sm transition">
                            <i v-if="aiImageBusy" class="fas fa-circle-notch fa-spin"></i>
                            <i v-else class="fas fa-sparkles"></i>
                            {{ aiImageBusy ? 'Working...' : (isPro ? 'Render AI Image' : 'Auto-Match Stock Image') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
