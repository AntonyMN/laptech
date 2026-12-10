<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { formatCurrency } from '@/composables/useCurrency';

const props = defineProps({
    order: Object,
});

const getMethodLabel = (method) => {
    switch (method) {
        case 'mpesa': return 'M-Pesa';
        case 'cash': return 'Cash';
        case 'bank_transfer': return 'Bank Transfer';
        case 'card': return 'Card Payment';
        default: return 'Electronic Payment';
    }
};
</script>

<template>
    <Head title="Order Details — Laptech Solutions">
        <meta head-key="robots" name="robots" content="noindex, nofollow" />
    </Head>

    <AuthenticatedLayout>
        <template #header>
            Order <span class="text-red">Details</span>
        </template>

        <div class="max-w-4xl mx-auto space-y-8">
            <!-- Order Header Card -->
            <div class="bg-surface border border-line rounded-2xl p-6 md:p-8 flex flex-col md:flex-row justify-between items-start md:items-center gap-6">
                <div>
                    <div class="flex items-center gap-3 mb-3">
                        <div class="px-3 py-1 bg-red/10 border border-red/20 rounded-full text-xs font-bold text-red uppercase tracking-widest">
                            {{ order.status }}
                        </div>
                        <span class="text-muted text-xs font-semibold">{{ new Date(order.created_at).toLocaleString() }}</span>
                    </div>
                    <h2 class="text-2xl font-heading font-extrabold mb-1">#{{ order.id.toString().slice(-8).toUpperCase() }}</h2>
                    <p class="text-muted font-semibold">Total: <span class="text-red text-lg ml-2">{{ formatCurrency(order.total) }}</span></p>
                </div>
                <Link :href="route('dashboard')" class="block text-center px-6 py-3 bg-surface-muted hover:bg-line rounded-xl font-bold transition text-sm">
                    <i class="fas fa-arrow-left mr-2"></i> Back to Dashboard
                </Link>
            </div>

            <!-- Payment Summary Card -->
            <section class="bg-surface border border-line rounded-2xl p-6 space-y-4">
                <div class="flex items-center justify-between border-b border-line pb-3">
                    <h3 class="text-sm font-heading font-bold uppercase tracking-wider text-muted flex items-center gap-2">
                        <i class="fas fa-receipt text-red"></i> Payment Overview
                    </h3>
                    <span
                        v-if="order.payment_status === 'paid'"
                        class="px-3 py-0.5 rounded-full text-xs font-extrabold uppercase bg-emerald-500/10 text-emerald-600 border border-emerald-500/20"
                    >
                        <i class="fas fa-check-circle mr-1"></i> Paid in Full
                    </span>
                    <span
                        v-else-if="order.payment_status === 'partially_paid'"
                        class="px-3 py-0.5 rounded-full text-xs font-extrabold uppercase bg-orange-500/10 text-orange-600 border border-orange-500/20"
                    >
                        Partially Paid
                    </span>
                    <span
                        v-else
                        class="px-3 py-0.5 rounded-full text-xs font-extrabold uppercase bg-red/10 text-red border border-red/20"
                    >
                        Payment on Delivery / Pending
                    </span>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-4 text-sm">
                    <div>
                        <div class="text-xs text-muted font-bold uppercase">Order Total</div>
                        <div class="font-extrabold text-ink text-base font-heading">{{ formatCurrency(order.total) }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-muted font-bold uppercase">Amount Paid</div>
                        <div class="font-extrabold text-emerald-600 text-base font-heading">{{ formatCurrency(order.total_paid) }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-muted font-bold uppercase">Balance Due</div>
                        <div :class="order.balance_due > 0 ? 'text-red' : 'text-emerald-600'" class="font-extrabold text-base font-heading">
                            {{ formatCurrency(order.balance_due) }}
                        </div>
                    </div>
                </div>

                <!-- Payment Receipts if available -->
                <div v-if="order.payments && order.payments.length > 0" class="pt-3 border-t border-line space-y-2">
                    <div class="text-xs font-bold text-muted uppercase tracking-wider">Payment Transactions:</div>
                    <div v-for="p in order.payments" :key="p.id" class="flex items-center justify-between text-xs bg-surface-muted p-3 rounded-xl">
                        <div class="flex items-center gap-2">
                            <span class="font-bold text-ink">{{ getMethodLabel(p.payment_method) }}</span>
                            <span v-if="p.reference" class="font-mono text-muted bg-surface px-2 py-0.5 rounded border border-line">
                                Ref: {{ p.reference }}
                            </span>
                        </div>
                        <div class="text-right">
                            <span class="font-black text-emerald-600 font-heading mr-3">{{ formatCurrency(p.amount) }}</span>
                            <span class="text-muted text-[11px]">{{ new Date(p.paid_at || p.created_at).toLocaleDateString() }}</span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Timeline -->
            <section class="space-y-5">
                <h3 class="text-lg font-heading font-bold flex items-center gap-3">
                    <i class="fas fa-stream text-red text-sm"></i>
                    Status Timeline
                </h3>
                <div class="relative pl-12 space-y-8 before:absolute before:left-5 before:top-0 before:bottom-0 before:w-0.5 before:bg-line">
                    <div class="relative">
                        <div class="absolute -left-12 w-10 h-10 rounded-xl bg-red flex items-center justify-center z-10 shadow-lg shadow-red/20">
                            <i class="fas fa-check text-xs text-white"></i>
                        </div>
                        <div class="bg-surface border border-line rounded-2xl p-5">
                            <h4 class="font-bold mb-1">Order Placed &amp; Confirmed</h4>
                            <p class="text-sm text-muted">Your order has been recorded on our systems.</p>
                        </div>
                    </div>

                    <div :class="order.status === 'shipped' || order.status === 'delivered' ? 'opacity-100' : 'opacity-40'" class="relative transition">
                        <div :class="order.status === 'shipped' || order.status === 'delivered' ? 'bg-red text-white' : 'bg-surface text-muted border border-line'" class="absolute -left-12 w-10 h-10 rounded-xl flex items-center justify-center z-10">
                            <i class="fas fa-truck text-xs"></i>
                        </div>
                        <div class="bg-surface border border-line rounded-2xl p-5">
                            <h4 class="font-bold mb-1">Out for Dispatch / Delivery</h4>
                            <p class="text-sm text-muted">Dispatched through our delivery rider or courier network.</p>
                        </div>
                    </div>

                    <div :class="order.status === 'delivered' ? 'opacity-100' : 'opacity-40'" class="relative transition">
                        <div :class="order.status === 'delivered' ? 'bg-emerald-600 text-white' : 'bg-surface text-muted border border-line'" class="absolute -left-12 w-10 h-10 rounded-xl flex items-center justify-center z-10">
                            <i class="fas fa-box-check text-xs"></i>
                        </div>
                        <div class="bg-surface border border-line rounded-2xl p-5">
                            <h4 class="font-bold mb-1">Delivered &amp; Complete</h4>
                            <p class="text-sm text-muted">Order received by recipient.</p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Order Items -->
            <section class="space-y-5">
                <h3 class="text-lg font-heading font-bold flex items-center gap-3">
                    <i class="fas fa-box text-red text-sm"></i>
                    Items
                </h3>
                <div class="bg-surface border border-line rounded-2xl overflow-hidden">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="bg-surface-muted text-[10px] uppercase tracking-widest text-muted font-bold">
                                <th class="px-6 py-4">Product</th>
                                <th class="px-6 py-4">Qty</th>
                                <th class="px-6 py-4 text-right">Price</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr v-for="item in order.items" :key="item.id" class="hover:bg-surface-muted transition">
                                <td class="px-6 py-4 font-bold">{{ item.name }}</td>
                                <td class="px-6 py-4 text-muted text-sm">{{ item.quantity }}</td>
                                <td class="px-6 py-4 text-right font-extrabold text-ink font-heading">{{ formatCurrency(item.price) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Shipping -->
            <section class="space-y-5">
                <h3 class="text-lg font-heading font-bold flex items-center gap-3">
                    <i class="fas fa-map-marker-alt text-red text-sm"></i>
                    Delivery Details
                </h3>
                <div class="grid md:grid-cols-2 gap-6">
                    <div class="bg-surface border border-line rounded-2xl p-6 space-y-2">
                        <div class="text-xs font-bold uppercase tracking-widest text-muted">Recipient</div>
                        <div class="font-bold text-lg">{{ order.shipping_address?.name }}</div>
                        <div class="text-sm text-muted">{{ order.shipping_address?.email }}</div>
                        <div class="text-sm text-muted">{{ order.shipping_address?.phone }}</div>
                    </div>
                    <div class="bg-surface border border-line rounded-2xl p-6 space-y-2">
                        <div class="text-xs font-bold uppercase tracking-widest text-muted">Address</div>
                        <div class="font-bold text-lg text-red">{{ order.shipping_address?.city }}</div>
                        <div class="text-sm text-muted leading-relaxed">{{ order.shipping_address?.address }}</div>
                    </div>
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
