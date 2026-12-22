<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminSectionTabs from '@/Components/AdminSectionTabs.vue';
import AdminPagination from '@/Components/AdminPagination.vue';
import { Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

const props = defineProps({
    services: Object,
    categories: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const search = ref(props.filters?.search ?? '');
const categoryId = ref(props.filters?.category ?? '');

const serviceTabs = [
    { label: 'Service Offerings', href: route('admin.services.index'), icon: 'fas fa-tools', active: true },
    { label: 'Service Categories', href: route('admin.service-categories.index'), icon: 'fas fa-network-wired', active: false },
];

let searchTimer = null;
const applyFilters = () => {
    router.get(
        route('admin.services.index'),
        {
            search: search.value || undefined,
            category: categoryId.value || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyFilters, 300);
});

const deleteService = (id) => {
    if (confirm('Are you sure?')) {
        router.delete(route('admin.services.delete', id));
    }
};
</script>

<template>
    <AdminLayout title="Service Management">
        <AdminSectionTabs :tabs="serviceTabs" />

        <div class="bg-charcoal-light border border-white/5 rounded-[2.5rem] overflow-hidden">
            <div class="p-8 border-b border-white/5 flex flex-col lg:flex-row lg:justify-between lg:items-center gap-4">
                <div>
                    <h3 class="text-xl font-bold">Offerings List</h3>
                    <p class="text-xs text-white/40 mt-1">Manage IT repair, networking, and enterprise support services.</p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <div class="relative flex-1 sm:flex-none">
                        <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-white/30 text-xs"></i>
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Search services..."
                            class="bg-charcoal border border-white/10 rounded-xl pl-10 pr-4 py-2.5 text-sm w-full sm:w-56 text-white placeholder-white/30 focus:outline-none focus:border-red transition"
                        />
                    </div>
                    <select
                        v-model="categoryId"
                        @change="applyFilters"
                        class="bg-charcoal border border-white/10 rounded-xl px-4 py-2.5 text-sm text-white focus:outline-none focus:border-red transition"
                    >
                        <option value="">All Categories</option>
                        <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                    </select>
                    <Link :href="route('admin.services.create')" class="bg-red hover:bg-red-light text-white px-5 py-2.5 rounded-xl font-bold text-sm transition flex items-center gap-2">
                        <i class="fas fa-plus"></i> Add Service
                    </Link>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr class="bg-white/5 text-xs uppercase tracking-widest text-white/40 font-bold">
                            <th class="px-8 py-5">Service</th>
                            <th class="px-8 py-5">Category</th>
                            <th class="px-8 py-5">Status</th>
                            <th class="px-8 py-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        <tr v-for="service in (services.data || [])" :key="service.id" class="hover:bg-white/5 transition group">
                            <td class="px-8 py-5">
                                <div class="flex items-center gap-4">
                                    <div class="w-10 h-10 bg-red/20 rounded-lg flex items-center justify-center text-red shrink-0">
                                        <i :class="service.icon"></i>
                                    </div>
                                    <span class="font-bold">{{ service.name }}</span>
                                </div>
                            </td>
                            <td class="px-8 py-5 text-white/50 text-sm">{{ service.category?.name }}</td>
                            <td class="px-8 py-5">
                                <span v-if="service.is_featured" class="px-3 py-1 bg-red/10 text-red rounded-full text-[10px] font-bold uppercase tracking-tighter">Featured</span>
                                <span v-else class="px-3 py-1 bg-white/5 text-white/40 rounded-full text-[10px] font-bold uppercase tracking-tighter">Standard</span>
                            </td>
                            <td class="px-8 py-5 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <Link :href="route('admin.services.edit', service.id)" class="w-9 h-9 rounded-xl bg-white/5 hover:bg-red transition flex items-center justify-center">
                                        <i class="fas fa-edit text-xs"></i>
                                    </Link>
                                    <button @click="deleteService(service.id)" class="w-9 h-9 rounded-xl bg-white/5 hover:bg-red-500 transition flex items-center justify-center">
                                        <i class="fas fa-trash-alt text-xs"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!services.data || services.data.length === 0">
                            <td colspan="4" class="px-8 py-16 text-center text-white/30 font-semibold">
                                No services match your search.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <AdminPagination :paginator="services" />
        </div>
    </AdminLayout>
</template>
