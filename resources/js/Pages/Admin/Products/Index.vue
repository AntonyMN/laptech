<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminSectionTabs from '@/Components/AdminSectionTabs.vue';
import BulkProductModal from '@/Components/BulkProductModal.vue';
import ProductFormModal from '@/Components/ProductFormModal.vue';
import AiAddProductModal from '@/Components/AiAddProductModal.vue';
import AiBulkEditModal from '@/Components/AiBulkEditModal.vue';

import { Link, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';

const props = defineProps({
    products: Object, // Laravel paginator: { data, links, from, to, total, last_page, ... }
    categories: Array,
    filters: Object,
    aiTier: { type: String, default: 'free' },
});

const showBulkModal = ref(false);
const showAiAddModal = ref(false);
const showAiBulkModal = ref(false);
const showForm = ref(false);
const editing = ref(null);

const openCreate = () => { editing.value = null; showForm.value = true; };
const openEdit = (product) => { editing.value = product; showForm.value = true; };

const search = ref(props.filters?.search ?? '');
const archiveFilter = ref(props.filters?.archived ?? 'active');

// Multi-selection state for AI bulk operations
const selectedIds = ref([]);

const allSelected = computed(() => {
    const list = props.products.data || [];
    return list.length > 0 && list.every(p => selectedIds.value.includes(p.id));
});

const toggleSelectAll = () => {
    const list = props.products.data || [];
    if (allSelected.value) {
        selectedIds.value = [];
    } else {
        selectedIds.value = list.map(p => p.id);
    }
};

const toggleSelectOne = (id) => {
    const idx = selectedIds.value.indexOf(id);
    if (idx > -1) {
        selectedIds.value.splice(idx, 1);
    } else {
        selectedIds.value.push(id);
    }
};

const selectedProductObjects = computed(() => {
    const list = props.products.data || [];
    return list.filter(p => selectedIds.value.includes(p.id));
});

// Debounced server-side search (preserves scroll + input focus)
let searchTimer = null;
watch(search, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        router.get(
            route('admin.products.index'),
            { search: value || undefined, archived: archiveFilter.value },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }, 300);
});

const switchTab = (tab) => {
    archiveFilter.value = tab;
    selectedIds.value = [];
    router.get(
        route('admin.products.index'),
        { search: search.value || undefined, archived: tab },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const deleteProduct = (id) => {
    if (confirm('Are you sure you want to delete this product?')) {
        router.delete(route('admin.products.delete', id));
    }
};

const archiveProduct = (id) => {
    if (confirm('Archive this product? It will be hidden from the storefront.')) {
        router.patch(route('admin.products.archive', id));
    }
};

const restoreProduct = (id) => {
    router.patch(route('admin.products.restore', id));
};

const toggleMarketStatus = (id) => {
    router.patch(route('admin.products.toggle-market', id));
};

const forceDeleteProduct = (id, name) => {
    if (confirm(`PERMANENTLY DELETE "${name}"?\n\nThis will delete the product and all its images from the server. This action cannot be undone.`)) {
        router.delete(route('admin.products.force-delete', id));
    }
};

const getStatusClasses = (status) => {
    switch (status) {
        case 'Brand new':
            return 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20';
        case 'Ex-UK':
            return 'bg-purple-500/10 text-purple-400 border border-purple-500/20';
        case 'Certified Refurbished':
            return 'bg-blue-500/10 text-blue-400 border border-blue-500/20';
        default:
            return 'bg-white/5 text-white/50 border border-white/10';
    }
};
const productTabs = [
    { label: 'Products Catalog', href: route('admin.products.index'), icon: 'fas fa-box', active: true },
    { label: 'Product Categories', href: route('admin.categories.index'), icon: 'fas fa-tags', active: false },
];
</script>

<template>
    <AdminLayout title="Product Management">
        <AdminSectionTabs :tabs="productTabs" />
        <div class="bg-charcoal-light border border-white/5 rounded-[2.5rem] overflow-hidden">
            <!-- Header Bar -->
            <div class="p-10 border-b border-white/5 flex flex-col md:flex-row md:justify-between md:items-center gap-4">
                <div>
                    <h3 class="text-xl font-bold font-heading">Inventory List</h3>
                    <p class="text-xs text-white/40 mt-1">Manage catalog hardware, AI batch additions, and market availability.</p>
                </div>

                <div class="flex items-center gap-3 w-full md:w-auto flex-wrap sm:flex-nowrap">
                    <!-- Search Input -->
                    <div class="relative flex-1 md:flex-none">
                        <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-white/30 text-sm"></i>
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Search products or category..."
                            class="bg-charcoal border border-white/10 rounded-xl pl-11 pr-4 py-3 text-sm w-full md:w-64 text-white placeholder-white/30 focus:outline-none focus:border-red transition"
                        />
                    </div>

                    <!-- Excel Bulk Modal Trigger -->
                    <button
                        @click="showBulkModal = true"
                        class="bg-white/5 hover:bg-white/10 border border-white/10 text-white px-4 py-3 rounded-xl font-bold transition flex items-center gap-2 whitespace-nowrap text-xs"
                    >
                        <i class="fas fa-file-excel text-emerald-400"></i> Excel Update
                    </button>

                    <!-- Add with AI Trigger Button -->
                    <button
                        @click="showAiAddModal = true"
                        class="bg-gradient-to-r from-red to-orange-500 hover:from-red/90 hover:to-orange-400 text-white px-5 py-3 rounded-xl font-bold transition flex items-center gap-2 whitespace-nowrap text-xs shadow-lg shadow-red/20"
                    >
                        <i class="fas fa-magic"></i> Add with AI
                    </button>

                    <!-- Standard Add Product -->
                    <button
                        @click="openCreate"
                        class="bg-white/10 hover:bg-white/20 border border-white/10 text-white px-5 py-3 rounded-xl font-bold transition flex items-center gap-2 whitespace-nowrap text-xs"
                    >
                        <i class="fas fa-plus"></i> Manual Add
                    </button>
                </div>
            </div>

            <!-- Active / Out of Market / Archived / All Tabs -->
            <div class="px-10 pt-6 flex items-center gap-1 border-b border-white/5 overflow-x-auto">
                <button
                    @click="switchTab('active')"
                    :class="archiveFilter === 'active' ? 'border-red text-white bg-red/10' : 'border-transparent text-white/40 hover:text-white/70'"
                    class="px-5 py-3 text-sm font-bold border-b-2 transition flex items-center gap-2 whitespace-nowrap"
                >
                    <i class="fas fa-box text-emerald-400"></i> Active Storefront
                </button>
                <button
                    @click="switchTab('out_of_market')"
                    :class="archiveFilter === 'out_of_market' ? 'border-orange-500 text-orange-400 bg-orange-500/10' : 'border-transparent text-white/40 hover:text-white/70'"
                    class="px-5 py-3 text-sm font-bold border-b-2 transition flex items-center gap-2 whitespace-nowrap"
                >
                    <i class="fas fa-store-slash"></i> Out of Market (Discontinued)
                </button>
                <button
                    @click="switchTab('archived')"
                    :class="archiveFilter === 'archived' ? 'border-amber-500 text-amber-400 bg-amber-500/10' : 'border-transparent text-white/40 hover:text-white/70'"
                    class="px-5 py-3 text-sm font-bold border-b-2 transition flex items-center gap-2 whitespace-nowrap"
                >
                    <i class="fas fa-archive"></i> Archived
                </button>
                <button
                    @click="switchTab('all')"
                    :class="archiveFilter === 'all' ? 'border-white/60 text-white bg-white/5' : 'border-transparent text-white/40 hover:text-white/70'"
                    class="px-5 py-3 text-sm font-bold border-b-2 transition flex items-center gap-2 whitespace-nowrap"
                >
                    <i class="fas fa-layer-group"></i> All Inventory
                </button>
            </div>

            <!-- Sticky Multi-Select Action Bar -->
            <div
                v-if="selectedIds.length > 0"
                class="px-10 py-3 bg-red/15 border-b border-red/30 flex items-center justify-between gap-4 animate-in fade-in"
            >
                <div class="flex items-center gap-3 text-sm font-bold text-white">
                    <span class="w-6 h-6 rounded-full bg-red flex items-center justify-center text-xs">
                        {{ selectedIds.length }}
                    </span>
                    <span>Product(s) selected</span>
                </div>

                <div class="flex items-center gap-3">
                    <button
                        @click="showAiBulkModal = true"
                        class="px-4 py-2 bg-red hover:bg-red/90 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-lg shadow-red/30"
                    >
                        <i class="fas fa-magic"></i> Bulk Edit with AI
                    </button>
                    <button
                        @click="selectedIds = []"
                        class="px-3 py-2 bg-white/10 hover:bg-white/20 text-white/70 hover:text-white rounded-xl text-xs font-bold transition"
                    >
                        Deselect All
                    </button>
                </div>
            </div>

            <!-- Inventory Table -->
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr class="bg-white/5 text-xs uppercase tracking-widest text-white/40 font-bold">
                            <th class="pl-10 pr-4 py-6 w-10">
                                <input
                                    type="checkbox"
                                    :checked="allSelected"
                                    @change="toggleSelectAll"
                                    class="rounded border-white/20 bg-charcoal text-red focus:ring-0 focus:ring-offset-0 w-4 h-4 cursor-pointer"
                                />
                            </th>
                            <th class="px-6 py-6">Product</th>
                            <th class="px-6 py-6">Category</th>
                            <th class="px-6 py-6">Price</th>
                            <th class="px-6 py-6">Condition</th>
                            <th class="px-6 py-6">Market Status</th>
                            <th class="px-10 py-6 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        <tr
                            v-for="product in products.data"
                            :key="product.id"
                            :class="[
                                product.is_archived ? 'opacity-60 bg-amber-950/10' : '',
                                product.is_out_of_market ? 'bg-orange-950/10' : '',
                                selectedIds.includes(product.id) ? 'bg-white/[0.08]' : 'hover:bg-white/5'
                            ]"
                            class="transition group"
                        >
                            <!-- Checkbox -->
                            <td class="pl-10 pr-4 py-6">
                                <input
                                    type="checkbox"
                                    :checked="selectedIds.includes(product.id)"
                                    @change="toggleSelectOne(product.id)"
                                    class="rounded border-white/20 bg-charcoal text-red focus:ring-0 focus:ring-offset-0 w-4 h-4 cursor-pointer"
                                />
                            </td>

                            <!-- Product Thumbnail & Title -->
                            <td class="px-6 py-6">
                                <div class="flex items-center gap-4">
                                    <div class="w-12 h-12 bg-charcoal rounded-xl overflow-hidden shrink-0 relative border border-white/10 p-1">
                                        <img
                                            :src="product.image || '/images/cat_av.png'"
                                            loading="lazy"
                                            decoding="async"
                                            width="48"
                                            height="48"
                                            class="w-full h-full object-contain"
                                        />
                                        <!-- Archived overlay -->
                                        <div v-if="product.is_archived" class="absolute inset-0 bg-amber-900/60 flex items-center justify-center">
                                            <i class="fas fa-archive text-amber-300 text-xs"></i>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="font-bold text-white text-sm">{{ product.name }}</div>
                                        <div class="flex items-center gap-2 mt-1">
                                            <span v-if="product.is_archived" class="px-2 py-0.5 rounded-full text-[9px] font-bold uppercase tracking-wider bg-amber-500/15 text-amber-400 border border-amber-500/20">
                                                Archived
                                            </span>
                                            <span v-if="product.is_out_of_market" class="px-2 py-0.5 rounded-full text-[9px] font-bold uppercase tracking-wider bg-orange-500/15 text-orange-400 border border-orange-500/20">
                                                Out of Market
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </td>

                            <td class="px-6 py-6 text-white/50 text-sm">{{ product.category?.name }}</td>
                            
                            <td class="px-6 py-6 font-bold text-red font-heading text-sm">{{ $currency(product.price) }}</td>

                            <!-- Condition Status -->
                            <td class="px-6 py-6">
                                <span :class="getStatusClasses(product.status)" class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-tighter">
                                    {{ product.status || 'Brand new' }}
                                </span>
                            </td>

                            <!-- Market Status Badge -->
                            <td class="px-6 py-6">
                                <span
                                    v-if="product.is_out_of_market"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-orange-500/10 text-orange-400 border border-orange-500/20"
                                >
                                    <i class="fas fa-store-slash text-[9px]"></i> Discontinued
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20"
                                >
                                    <i class="fas fa-check-circle text-[9px]"></i> In Market
                                </span>
                            </td>

                            <!-- Actions Column -->
                            <td class="px-10 py-6 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <!-- Edit Modal -->
                                    <button @click="openEdit(product)" class="w-8 h-8 rounded-lg bg-white/5 hover:bg-red transition flex items-center justify-center text-white/70 hover:text-white" title="Edit Product">
                                        <i class="fas fa-edit text-xs"></i>
                                    </button>

                                    <!-- Market Status Toggle -->
                                    <button
                                        @click="toggleMarketStatus(product.id)"
                                        :class="product.is_out_of_market ? 'bg-orange-500/15 text-orange-400 hover:bg-emerald-600 hover:text-white' : 'bg-white/5 text-white/50 hover:bg-orange-600 hover:text-white'"
                                        class="w-8 h-8 rounded-lg transition flex items-center justify-center"
                                        :title="product.is_out_of_market ? 'Return to Market' : 'Mark Out of Market (Discontinued)'"
                                    >
                                        <i :class="product.is_out_of_market ? 'fas fa-store-slash text-xs' : 'fas fa-ban text-xs'"></i>
                                    </button>

                                    <!-- Archive / Restore toggle -->
                                    <button
                                        v-if="!product.is_archived"
                                        @click="archiveProduct(product.id)"
                                        class="w-8 h-8 rounded-lg bg-white/5 hover:bg-amber-600 transition flex items-center justify-center text-white/50 hover:text-white"
                                        title="Archive — hide from storefront"
                                    >
                                        <i class="fas fa-archive text-xs"></i>
                                    </button>
                                    <button
                                        v-else
                                        @click="restoreProduct(product.id)"
                                        class="w-8 h-8 rounded-lg bg-amber-500/15 hover:bg-emerald-600 transition flex items-center justify-center text-amber-400 hover:text-white"
                                        title="Restore — make active"
                                    >
                                        <i class="fas fa-undo text-xs"></i>
                                    </button>

                                    <!-- Soft delete -->
                                    <button
                                        v-if="!product.is_archived"
                                        @click="deleteProduct(product.id)"
                                        class="w-8 h-8 rounded-lg bg-white/5 hover:bg-red-500 transition flex items-center justify-center text-white/50 hover:text-white"
                                        title="Delete"
                                    >
                                        <i class="fas fa-trash-alt text-xs"></i>
                                    </button>

                                    <!-- Force delete -->
                                    <button
                                        v-if="product.is_archived"
                                        @click="forceDeleteProduct(product.id, product.name)"
                                        class="w-8 h-8 rounded-lg bg-red-900/30 hover:bg-red-600 text-red-400 hover:text-white transition flex items-center justify-center"
                                        title="Permanently delete"
                                    >
                                        <i class="fas fa-skull-crossbones text-xs"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="products.data.length === 0">
                            <td colspan="7" class="px-10 py-16 text-center text-white/40">
                                <template v-if="archiveFilter === 'archived'">
                                    <i class="fas fa-archive text-3xl mb-3 block text-white/20"></i>
                                    No archived products.
                                </template>
                                <template v-else-if="archiveFilter === 'out_of_market'">
                                    <i class="fas fa-store-slash text-3xl mb-3 block text-white/20"></i>
                                    No products marked as out of market.
                                </template>
                                <template v-else>
                                    No products found<span v-if="search"> for "{{ search }}"</span>.
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div v-if="products.last_page > 1" class="p-6 border-t border-white/5 flex flex-col sm:flex-row items-center justify-between gap-4">
                <span class="text-sm text-white/40">Showing {{ products.from }}–{{ products.to }} of {{ products.total }}</span>
                <div class="flex items-center gap-1 flex-wrap justify-center">
                    <template v-for="(link, i) in products.links" :key="i">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            preserve-state
                            :class="link.active ? 'bg-red text-white' : 'bg-white/5 text-white/60 hover:bg-white/10'"
                            class="min-w-9 h-9 px-3 rounded-lg text-sm font-bold flex items-center justify-center transition"
                            v-html="link.label"
                        />
                        <span
                            v-else
                            class="min-w-9 h-9 px-3 rounded-lg text-sm text-white/20 flex items-center justify-center"
                            v-html="link.label"
                        />
                    </template>
                </div>
            </div>
        </div>

        <BulkProductModal :show="showBulkModal" @close="showBulkModal = false" />
        <AiAddProductModal :show="showAiAddModal" :categories="categories" :ai-tier="aiTier" @close="showAiAddModal = false" />
        <AiBulkEditModal :show="showAiBulkModal" :selected-products="selectedProductObjects" @close="showAiBulkModal = false" @success="selectedIds = []" />
        <ProductFormModal :show="showForm" :product="editing" :categories="categories" :ai-tier="aiTier" @close="showForm = false" />
    </AdminLayout>
</template>
