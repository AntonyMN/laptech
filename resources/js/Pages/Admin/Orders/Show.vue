<script setup>
import { ref } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Link, useForm, router } from '@inertiajs/vue3';
import { formatCurrency } from '@/composables/useCurrency';

const props = defineProps({
    order: {
        type: Object,
        required: true,
    },
});

// Status update form
const updatingStatus = ref(false);
const updateOrderStatus = (newStatus) => {
    updatingStatus.value = true;
    router.patch(route('admin.orders.update-status', props.order.id), {
        status: newStatus,
    }, {
        preserveScroll: true,
        onFinish: () => {
            updatingStatus.value = false;
        },
    });
};

// Payment modal state
const showPaymentModal = ref(false);
const paymentForm = useForm({
    amount: props.order.balance_due > 0 ? props.order.balance_due : '',
    payment_method: 'mpesa',
    reference: '',
    notes: '',
    paid_at: new Date().toISOString().slice(0, 16),
});

const openPaymentModal = () => {
    paymentForm.amount = props.order.balance_due > 0 ? props.order.balance_due : '';
    paymentForm.payment_method = 'mpesa';
    paymentForm.reference = '';
    paymentForm.notes = '';
    paymentForm.paid_at = new Date().toISOString().slice(0, 16);
    showPaymentModal.value = true;
};

const submitPayment = () => {
    paymentForm.post(route('admin.orders.payments.store', props.order.id), {
        preserveScroll: true,
        onSuccess: () => {
            showPaymentModal.value = false;
            paymentForm.reset();
            if (window.toastr) {
                window.toastr.success('Payment recorded successfully.');
            }
        },
    });
};

const deletePayment = (paymentId) => {
    if (!confirm('Are you sure you want to delete this payment record? This action cannot be undone.')) {
        return;
    }
    router.delete(route('admin.orders.payments.destroy', [props.order.id, paymentId]), {
        preserveScroll: true,
        onSuccess: () => {
            if (window.toastr) {
                window.toastr.success('Payment record removed.');
            }
        },
    });
};

const getMethodIcon = (method) => {
    switch (method) {
        case 'mpesa': return 'fas fa-mobile-alt text-emerald-400';
        case 'cash': return 'fas fa-money-bill-wave text-green-400';
        case 'bank_transfer': return 'fas fa-university text-blue-400';
        case 'card': return 'fas fa-credit-card text-purple-400';
        default: return 'fas fa-receipt text-amber-400';
    }
};

const getMethodLabel = (method) => {
    switch (method) {
        case 'mpesa': return 'M-Pesa';
        case 'cash': return 'Cash';
        case 'bank_transfer': return 'Bank Transfer';
        case 'card': return 'Card Payment';
        default: return 'Other';
    }
};
</script>

<template>
    <AdminLayout :title="`Order #${order.id.toString().slice(-8).toUpperCase()}`">
        <div class="space-y-8 max-w-6xl">
            <!-- Back & Header Bar -->
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                <Link
                    :href="route('admin.orders.index')"
                    class="text-xs font-bold text-white/50 hover:text-white transition flex items-center gap-2"
                >
                    <i class="fas fa-arrow-left"></i>
                    Back to All Orders
                </Link>

                <div class="flex items-center gap-3">
                    <span class="text-xs font-bold uppercase tracking-wider text-white/40">Status:</span>
                    <select
                        :value="order.status"
                        @change="updateOrderStatus($event.target.value)"
                        :disabled="updatingStatus"
                        class="bg-white/10 border border-white/10 rounded-xl px-4 py-2 font-bold text-xs uppercase tracking-wider text-white focus:border-red focus:ring-0 cursor-pointer disabled:opacity-50"
                    >
                        <option value="pending" class="bg-charcoal text-white">Pending</option>
                        <option value="paid" class="bg-charcoal text-white">Paid</option>
                        <option value="shipped" class="bg-charcoal text-white">Shipped</option>
                        <option value="delivered" class="bg-charcoal text-white">Delivered</option>
                        <option value="cancelled" class="bg-charcoal text-white">Cancelled</option>
                    </select>
                </div>
            </div>

            <!-- Financial Summary Cards -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                <!-- Total Amount -->
                <div class="bg-charcoal-light border border-white/5 rounded-3xl p-6">
                    <div class="text-xs font-bold uppercase tracking-widest text-white/40 mb-2">Order Total</div>
                    <div class="text-2xl font-black text-white font-heading">{{ formatCurrency(order.total) }}</div>
                    <div class="text-[11px] text-white/30 mt-1">Invoice gross value</div>
                </div>

                <!-- Total Paid -->
                <div class="bg-charcoal-light border border-white/5 rounded-3xl p-6">
                    <div class="text-xs font-bold uppercase tracking-widest text-emerald-400 mb-2">Total Paid</div>
                    <div class="text-2xl font-black text-emerald-400 font-heading">{{ formatCurrency(order.total_paid) }}</div>
                    <div class="text-[11px] text-white/30 mt-1">{{ order.payments?.length || 0 }} transaction(s) recorded</div>
                </div>

                <!-- Balance Due -->
                <div class="bg-charcoal-light border border-white/5 rounded-3xl p-6">
                    <div class="text-xs font-bold uppercase tracking-widest text-white/40 mb-2">Balance Remaining</div>
                    <div :class="order.balance_due > 0 ? 'text-red' : 'text-emerald-400'" class="text-2xl font-black font-heading">
                        {{ formatCurrency(order.balance_due) }}
                    </div>
                    <div class="text-[11px] text-white/30 mt-1">
                        {{ order.balance_due > 0 ? 'Payment outstanding' : 'Fully settled' }}
                    </div>
                </div>

                <!-- Payment Status Action Card -->
                <div class="bg-charcoal-light border border-white/5 rounded-3xl p-6 flex flex-col justify-between">
                    <div>
                        <div class="text-xs font-bold uppercase tracking-widest text-white/40 mb-2">Payment Status</div>
                        <div>
                            <span
                                v-if="order.payment_status === 'paid'"
                                class="px-3 py-1 rounded-full text-xs font-extrabold uppercase tracking-wider bg-emerald-500/10 text-emerald-400 border border-emerald-500/20"
                            >
                                <i class="fas fa-check-circle mr-1"></i> Paid in Full
                            </span>
                            <span
                                v-else-if="order.payment_status === 'partially_paid'"
                                class="px-3 py-1 rounded-full text-xs font-extrabold uppercase tracking-wider bg-orange-500/10 text-orange-400 border border-orange-500/20"
                            >
                                <i class="fas fa-adjust mr-1"></i> Partially Paid
                            </span>
                            <span
                                v-else
                                class="px-3 py-1 rounded-full text-xs font-extrabold uppercase tracking-wider bg-red/10 text-red border border-red/20"
                            >
                                <i class="fas fa-clock mr-1"></i> Unpaid
                            </span>
                        </div>
                    </div>
                    <button
                        @click="openPaymentModal"
                        class="mt-4 w-full py-2.5 px-4 bg-red hover:bg-red/90 text-white rounded-xl font-bold text-xs transition flex items-center justify-center gap-2 shadow-lg shadow-red/20"
                    >
                        <i class="fas fa-plus"></i>
                        Record Payment
                    </button>
                </div>
            </div>

            <!-- Order Details & Shipping Info Grid -->
            <div class="grid lg:grid-cols-3 gap-8">
                <!-- Left 2 Cols: Order Items Table -->
                <div class="lg:col-span-2 bg-charcoal-light border border-white/5 rounded-[2.5rem] p-8 space-y-6">
                    <div class="flex items-center justify-between border-b border-white/5 pb-4">
                        <h3 class="text-lg font-bold flex items-center gap-2">
                            <i class="fas fa-boxes text-red"></i>
                            Order Items ({{ order.items?.length || 0 }})
                        </h3>
                        <span class="text-xs text-white/40 font-semibold">
                            Ordered on {{ new Date(order.created_at).toLocaleString() }}
                        </span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left">
                            <thead>
                                <tr class="text-[10px] uppercase tracking-widest text-white/40 font-bold border-b border-white/5">
                                    <th class="pb-3">Product</th>
                                    <th class="pb-3 text-center">Qty</th>
                                    <th class="pb-3 text-right">Unit Price</th>
                                    <th class="pb-3 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/5 text-sm">
                                <tr v-for="item in order.items" :key="item.id" class="hover:bg-white/[0.02]">
                                    <td class="py-4 font-bold text-white">{{ item.name }}</td>
                                    <td class="py-4 text-center text-white/60 font-medium">{{ item.quantity }}</td>
                                    <td class="py-4 text-right text-white/60">{{ formatCurrency(item.price) }}</td>
                                    <td class="py-4 text-right font-extrabold text-white">{{ formatCurrency(item.price * item.quantity) }}</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="border-t border-white/10 text-base font-bold">
                                    <td colspan="3" class="pt-4 text-right text-white/60">Grand Total:</td>
                                    <td class="pt-4 text-right font-black text-red font-heading text-lg">
                                        {{ formatCurrency(order.total) }}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <!-- Right 1 Col: Customer & Shipping Card -->
                <div class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-8 space-y-6">
                    <div class="border-b border-white/5 pb-4">
                        <h3 class="text-lg font-bold flex items-center gap-2">
                            <i class="fas fa-user-circle text-red"></i>
                            Customer Details
                        </h3>
                    </div>

                    <div class="space-y-4 text-sm">
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-white/40 mb-1">Recipient Name</div>
                            <div class="font-bold text-white text-base">{{ order.shipping_address?.name || 'N/A' }}</div>
                        </div>

                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-white/40 mb-1">Email Address</div>
                            <a :href="`mailto:${order.shipping_address?.email}`" class="text-white/80 hover:text-red transition font-medium">
                                {{ order.shipping_address?.email || 'N/A' }}
                            </a>
                        </div>

                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-white/40 mb-1">Phone Number</div>
                            <a :href="`tel:${order.shipping_address?.phone}`" class="text-white/80 hover:text-red transition font-medium">
                                {{ order.shipping_address?.phone || 'N/A' }}
                            </a>
                        </div>

                        <div class="pt-4 border-t border-white/5">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-white/40 mb-1">Destination City</div>
                            <div class="font-bold text-red">{{ order.shipping_address?.city || 'N/A' }}</div>
                        </div>

                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider text-white/40 mb-1">Delivery Address</div>
                            <div class="text-white/70 text-xs leading-relaxed">{{ order.shipping_address?.address || 'N/A' }}</div>
                        </div>

                        <div v-if="order.user" class="pt-4 border-t border-white/5">
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold bg-white/5 text-white/60">
                                <i class="fas fa-shield-alt text-emerald-400"></i> Registered Account ID #{{ order.user_id }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payment Records Section -->
            <section class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-8 space-y-6">
                <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 border-b border-white/5 pb-4">
                    <div>
                        <h3 class="text-lg font-bold flex items-center gap-2">
                            <i class="fas fa-file-invoice-dollar text-red"></i>
                            Recorded Payments &amp; Transactions
                        </h3>
                        <p class="text-xs text-white/40 mt-1">Audit trail of all payments logged against this order.</p>
                    </div>
                    <button
                        @click="openPaymentModal"
                        class="px-5 py-2.5 bg-white/10 hover:bg-red text-white rounded-xl font-bold text-xs transition flex items-center gap-2"
                    >
                        <i class="fas fa-plus"></i> Record New Payment
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="text-[10px] uppercase tracking-widest text-white/40 font-bold border-b border-white/5">
                                <th class="pb-3">Date</th>
                                <th class="pb-3">Method</th>
                                <th class="pb-3">Reference / Code</th>
                                <th class="pb-3">Notes</th>
                                <th class="pb-3">Recorded By</th>
                                <th class="pb-3 text-right">Amount</th>
                                <th class="pb-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5 text-sm">
                            <tr v-for="payment in order.payments" :key="payment.id" class="hover:bg-white/[0.02] transition">
                                <td class="py-4 text-white/60 text-xs">
                                    {{ payment.paid_at ? new Date(payment.paid_at).toLocaleString() : new Date(payment.created_at).toLocaleString() }}
                                </td>
                                <td class="py-4">
                                    <span class="inline-flex items-center gap-2 font-bold text-white text-xs">
                                        <i :class="getMethodIcon(payment.payment_method)"></i>
                                        {{ getMethodLabel(payment.payment_method) }}
                                    </span>
                                </td>
                                <td class="py-4 font-mono text-xs text-white/80">
                                    {{ payment.reference || '—' }}
                                </td>
                                <td class="py-4 text-xs text-white/50 max-w-xs truncate">
                                    {{ payment.notes || '—' }}
                                </td>
                                <td class="py-4 text-xs text-white/60">
                                    {{ payment.recorded_by?.name || 'Staff' }}
                                </td>
                                <td class="py-4 text-right font-extrabold text-emerald-400 font-heading">
                                    {{ formatCurrency(payment.amount) }}
                                </td>
                                <td class="py-4 text-right">
                                    <button
                                        @click="deletePayment(payment.id)"
                                        title="Delete payment entry"
                                        class="p-2 text-white/20 hover:text-red transition text-xs"
                                    >
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="!order.payments || order.payments.length === 0">
                                <td colspan="7" class="py-12 text-center text-white/30 font-bold">
                                    <i class="fas fa-receipt text-3xl mb-3 block text-white/10"></i>
                                    No payment records found for this order yet.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <!-- Record Payment Modal -->
        <div
            v-if="showPaymentModal"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm"
        >
            <div class="bg-charcoal-light border border-white/10 rounded-3xl p-8 max-w-md w-full space-y-6 shadow-2xl animate-in fade-in zoom-in-95 duration-200">
                <div class="flex items-center justify-between border-b border-white/5 pb-4">
                    <h3 class="text-xl font-bold flex items-center gap-2.5">
                        <i class="fas fa-cash-register text-red"></i>
                        Record Payment
                    </h3>
                    <button
                        @click="showPaymentModal = false"
                        class="text-white/40 hover:text-white transition"
                    >
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <form @submit.prevent="submitPayment" class="space-y-4">
                    <!-- Amount -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-white/40 mb-1.5">
                            Payment Amount
                        </label>
                        <input
                            type="number"
                            step="0.01"
                            min="0.01"
                            v-model="paymentForm.amount"
                            required
                            placeholder="0.00"
                            class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 font-bold text-white text-lg focus:border-red focus:ring-0"
                        />
                        <span v-if="order.balance_due > 0" class="text-[11px] text-white/40 mt-1 block">
                            Outstanding Balance: <strong class="text-red">{{ formatCurrency(order.balance_due) }}</strong>
                        </span>
                    </div>

                    <!-- Payment Method -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-white/40 mb-1.5">
                            Payment Method
                        </label>
                        <select
                            v-model="paymentForm.payment_method"
                            required
                            class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 font-bold text-white focus:border-red focus:ring-0 cursor-pointer"
                        >
                            <option value="mpesa" class="bg-charcoal text-white">M-Pesa</option>
                            <option value="cash" class="bg-charcoal text-white">Cash</option>
                            <option value="bank_transfer" class="bg-charcoal text-white">Bank Transfer (EFT/RTGS)</option>
                            <option value="card" class="bg-charcoal text-white">Credit / Debit Card</option>
                            <option value="other" class="bg-charcoal text-white">Other</option>
                        </select>
                    </div>

                    <!-- Reference Code -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-white/40 mb-1.5">
                            Transaction Reference / Code
                        </label>
                        <input
                            type="text"
                            v-model="paymentForm.reference"
                            placeholder="e.g. QKH8329XYZ or Receipt #1042"
                            class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white text-sm focus:border-red focus:ring-0"
                        />
                    </div>

                    <!-- Paid At -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-white/40 mb-1.5">
                            Payment Date &amp; Time
                        </label>
                        <input
                            type="datetime-local"
                            v-model="paymentForm.paid_at"
                            class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white text-sm focus:border-red focus:ring-0 cursor-pointer"
                        />
                    </div>

                    <!-- Notes -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-white/40 mb-1.5">
                            Notes / Memo (Optional)
                        </label>
                        <textarea
                            v-model="paymentForm.notes"
                            rows="2"
                            placeholder="Any remarks, teller details or confirmation note..."
                            class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white text-sm focus:border-red focus:ring-0"
                        ></textarea>
                    </div>

                    <!-- Actions -->
                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-white/5">
                        <button
                            type="button"
                            @click="showPaymentModal = false"
                            class="px-5 py-3 rounded-xl text-white/40 hover:text-white font-bold text-xs transition"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="paymentForm.processing"
                            class="px-6 py-3 bg-red hover:bg-red/90 text-white rounded-xl font-bold text-xs transition flex items-center gap-2 shadow-lg shadow-red/20 disabled:opacity-50"
                        >
                            <i v-if="paymentForm.processing" class="fas fa-spinner fa-spin"></i>
                            <i v-else class="fas fa-check"></i>
                            <span>{{ paymentForm.processing ? 'Saving...' : 'Save Payment' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>

<style scoped>
.font-heading {
    font-family: 'Montserrat', sans-serif;
}
</style>
