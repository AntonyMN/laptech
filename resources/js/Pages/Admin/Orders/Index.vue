<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminPagination from '@/Components/AdminPagination.vue';
import { Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { formatCurrency } from '@/composables/useCurrency';

const props = defineProps({
    orders: Object,
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const search = ref(props.filters?.search ?? '');
const statusFilter = ref(props.filters?.status ?? 'all');

let searchTimer = null;
const applyFilters = () => {
    router.get(
        route('admin.orders.index'),
        {
            search: search.value || undefined,
            status: statusFilter.value !== 'all' ? statusFilter.value : undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyFilters, 300);
});

const updateStatus = (id, status) => {
    router.patch(route('admin.orders.update-status', id), { status }, {
        preserveScroll: true,
        onSuccess: () => {
            if (window.toastr) {
                window.toastr.success('Order status updated.');
            }
        },
    });
};
</script>

<template>
    <AdminLayout title="Order Management">
        <div class="bg-charcoal-light border border-white/5 rounded-[2.5rem] overflow-hidden">
            <div class="p-8 border-b border-white/5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div>
                    <h3 class="text-xl font-bold">All Orders</h3>
                    <p class="text-xs text-white/40 mt-1">Review customer orders, update tracking status, and record transaction payments.</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <div class="relative flex-1 sm:flex-none">
                        <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-white/30 text-xs"></i>
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Search order #, customer..."
                            class="bg-charcoal border border-white/10 rounded-xl pl-10 pr-4 py-2.5 text-sm w-full sm:w-56 text-white placeholder-white/30 focus:outline-none focus:border-red transition"
                        />
                    </div>
                    <select
                        v-model="statusFilter"
                        @change="applyFilters"
                        class="bg-charcoal border border-white/10 rounded-xl px-4 py-2.5 text-sm text-white focus:outline-none focus:border-red transition"
                    >
                        <option value="all">All Statuses</option>
                        <option value="pending">Pending</option>
                        <option value="paid">Paid</option>
                        <option value="shipped">Shipped</option>
                        <option value="delivered">Delivered</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                    <span class="text-xs font-bold uppercase tracking-widest px-3 py-2 bg-white/5 text-white/60 rounded-xl">
                        {{ orders.total ?? (orders.data || []).length }} Total
                    </span>
                </div>
            </div>
            
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr class="bg-white/5 text-xs uppercase tracking-widest text-white/40 font-bold">
                            <th class="px-8 py-5">Order ID</th>
                            <th class="px-8 py-5">Customer</th>
                            <th class="px-8 py-5">Total</th>
                            <th class="px-8 py-5">Payment</th>
                            <th class="px-8 py-5">Order Status</th>
                            <th class="px-8 py-5">Date</th>
                            <th class="px-8 py-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5 text-sm">
                        <tr v-for="order in (orders.data || [])" :key="order.id" class="hover:bg-white/[0.03] transition group">
                            <!-- Order ID -->
                            <td class="px-8 py-5 font-bold">
                                <Link
                                    :href="route('admin.orders.show', order.id)"
                                    class="text-white hover:text-red transition font-mono"
                                >
                                    #{{ order.id.toString().slice(-8).toUpperCase() }}
                                </Link>
                            </td>

                            <!-- Customer -->
                            <td class="px-8 py-5">
                                <div class="font-bold text-white">{{ order.shipping_address?.name || 'Customer' }}</div>
                                <div class="text-xs text-white/40">{{ order.shipping_address?.email || order.shipping_address?.phone || 'No email' }}</div>
                            </td>

                            <!-- Total -->
                            <td class="px-8 py-5 font-black text-white font-heading">
                                {{ formatCurrency(order.total) }}
                            </td>

                            <!-- Payment status -->
                            <td class="px-8 py-5">
                                <span
                                    v-if="order.payment_status === 'paid'"
                                    class="px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-emerald-500/10 text-emerald-400 border border-emerald-500/20"
                                >
                                    Paid
                                </span>
                                <span
                                    v-else-if="order.payment_status === 'partially_paid'"
                                    class="px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-orange-500/10 text-orange-400 border border-orange-500/20"
                                >
                                    Partial
                                </span>
                                <span
                                    v-else
                                    class="px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-red/10 text-red border border-red/20"
                                >
                                    Unpaid
                                </span>
                            </td>

                            <!-- Order status select -->
                            <td class="px-8 py-5">
                                <select 
                                    @change="updateStatus(order.id, $event.target.value)"
                                    :class="{
                                        'bg-orange-500/10 text-orange-400': order.status === 'pending',
                                        'bg-green-500/10 text-green-400': order.status === 'paid' || order.status === 'delivered',
                                        'bg-blue-500/10 text-blue-400': order.status === 'shipped',
                                        'bg-red/10 text-red': order.status === 'cancelled'
                                    }" 
                                    class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider border-none focus:ring-0 cursor-pointer"
                                    :value="order.status"
                                >
                                    <option value="pending" class="bg-charcoal text-white">Pending</option>
                                    <option value="paid" class="bg-charcoal text-white">Paid</option>
                                    <option value="shipped" class="bg-charcoal text-white">Shipped</option>
                                    <option value="delivered" class="bg-charcoal text-white">Delivered</option>
                                    <option value="cancelled" class="bg-charcoal text-white">Cancelled</option>
                                </select>
                            </td>

                            <!-- Date -->
                            <td class="px-8 py-5 text-white/40 text-xs">
                                {{ new Date(order.created_at).toLocaleDateString() }}
                            </td>

                            <!-- Actions -->
                            <td class="px-8 py-5 text-right">
                                <Link
                                    :href="route('admin.orders.show', order.id)"
                                    class="inline-flex items-center gap-1.5 bg-white/5 hover:bg-red text-white px-4 py-2 rounded-xl font-bold transition text-xs shadow-sm hover:shadow-red/20"
                                >
                                    <span>View Details</span>
                                    <i class="fas fa-arrow-right text-[10px]"></i>
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="!orders.data || orders.data.length === 0">
                            <td colspan="7" class="px-8 py-20 text-center text-white/20 font-bold">
                                No orders found
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <AdminPagination :paginator="orders" />
        </div>
    </AdminLayout>
</template>

<style scoped>
.font-heading {
    font-family: 'Montserrat', sans-serif;
}
</style>
