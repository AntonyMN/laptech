<script setup>
import { computed, ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { formatCurrency } from '@/composables/useCurrency';

const props = defineProps({
    orders: {
        type: Array,
        default: () => [],
    },
    quotes: {
        type: Array,
        default: () => [],
    },
});

// Quote Details Modal
const selectedQuote = ref(null);
const showQuoteModal = ref(false);

const openQuoteDetails = (quote) => {
    selectedQuote.value = quote;
    showQuoteModal.value = true;
};

const paidOrdersCount = computed(() => props.orders.filter((o) => o.payment_status === 'paid').length);
const totalSpent = computed(() => props.orders.reduce((sum, o) => sum + Number(o.total || 0), 0));

const orderStatusBadge = (status) => ({
    pending: 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/25',
    paid: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/25',
    delivered: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/25',
    shipped: 'bg-sky-500/15 text-sky-700 dark:text-sky-300 border border-sky-500/25',
    cancelled: 'bg-red/15 text-red-dark dark:text-red-light border border-red/25',
}[status] || 'bg-surface-muted text-muted border border-line');

const quoteStatusBadge = (status) => ({
    pending: 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/25',
    contacted: 'bg-sky-500/15 text-sky-700 dark:text-sky-300 border border-sky-500/25',
    responded: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/25',
    closed: 'bg-surface-muted text-muted border border-line',
}[status] || 'bg-surface-muted text-muted border border-line');
</script>

<template>
    <Head title="Dashboard — Laptech Solutions">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <AuthenticatedLayout>
        <template #header>
            My <span class="text-red">Dashboard</span>
        </template>

        <div class="space-y-8">
            <!-- Welcome Section -->
            <section class="relative gradient-ring bg-surface border border-line rounded-3xl p-6 sm:p-8 overflow-hidden shadow-sm">
                <div class="relative z-10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
                    <div>
                        <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-red/10 text-red text-[11px] font-bold uppercase tracking-widest mb-3">
                            <i class="fas fa-sparkles"></i> Customer Overview
                        </span>
                        <h3 class="text-2xl sm:text-3xl font-heading font-extrabold mb-2">
                            Welcome back, <span class="text-gradient">{{ $page.props.auth.user.name }}</span>
                        </h3>
                        <p class="text-muted text-sm sm:text-base max-w-xl">
                            Track your hardware orders, monitor payment statuses, and review technical service quotations in one place.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-3 shrink-0">
                        <Link
                            :href="route('products.index')"
                            class="inline-flex items-center gap-2 bg-brand-gradient text-white px-5 py-3 rounded-full text-xs font-bold shadow-lg shadow-red/20 hover:opacity-95 transition"
                        >
                            <i class="fas fa-shopping-bag"></i> Browse Store
                        </Link>
                        <Link
                            :href="route('quotes.create')"
                            class="inline-flex items-center gap-2 bg-surface-muted border border-line text-ink hover:border-red/40 hover:text-red px-5 py-3 rounded-full text-xs font-bold transition"
                        >
                            <i class="fas fa-file-invoice"></i> Request Quote
                        </Link>
                    </div>
                </div>

                <!-- Summary Stats Row -->
                <div class="relative z-10 grid grid-cols-1 sm:grid-cols-3 gap-4 mt-7 pt-6 border-t border-line">
                    <div class="bg-surface-muted/70 border border-line rounded-2xl p-4 flex items-center justify-between">
                        <div>
                            <div class="text-[11px] font-bold uppercase tracking-widest text-muted">Total Orders</div>
                            <div class="text-2xl font-heading font-extrabold mt-0.5">{{ orders.length }}</div>
                        </div>
                        <span class="w-10 h-10 rounded-xl bg-red/10 text-red flex items-center justify-center"><i class="fas fa-box"></i></span>
                    </div>

                    <div class="bg-surface-muted/70 border border-line rounded-2xl p-4 flex items-center justify-between">
                        <div>
                            <div class="text-[11px] font-bold uppercase tracking-widest text-muted">Total Spent</div>
                            <div class="text-2xl font-heading font-extrabold mt-0.5">{{ formatCurrency(totalSpent) }}</div>
                        </div>
                        <span class="w-10 h-10 rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center"><i class="fas fa-wallet"></i></span>
                    </div>

                    <div class="bg-surface-muted/70 border border-line rounded-2xl p-4 flex items-center justify-between">
                        <div>
                            <div class="text-[11px] font-bold uppercase tracking-widest text-muted">Quotes &amp; Paid</div>
                            <div class="text-2xl font-heading font-extrabold mt-0.5">{{ quotes.length }} <span class="text-xs font-semibold text-muted">/ {{ paidOrdersCount }} paid</span></div>
                        </div>
                        <span class="w-10 h-10 rounded-xl bg-sky-500/15 text-sky-600 dark:text-sky-400 flex items-center justify-center"><i class="fas fa-file-invoice-dollar"></i></span>
                    </div>
                </div>
            </section>

            <div class="grid lg:grid-cols-2 gap-8">
                <!-- Orders Section -->
                <section>
                    <div class="flex items-center justify-between mb-4">
                        <h4 class="text-lg font-heading font-bold flex items-center gap-2.5">
                            <i class="fas fa-shopping-bag text-red"></i>
                            My Orders
                        </h4>
                        <span class="text-xs font-bold uppercase tracking-widest text-muted">{{ orders.length }} Total</span>
                    </div>

                    <div class="space-y-4">
                        <div v-for="order in orders" :key="order.id" class="gradient-ring bg-surface border border-line rounded-2xl p-5 hover:border-red/35 hover:shadow-md transition group">
                            <div class="flex justify-between items-start mb-4">
                                <div>
                                    <div class="text-[11px] text-muted uppercase font-bold mb-1">Order ID</div>
                                    <div class="font-bold font-mono text-ink">#{{ order.id.toString().slice(-8).toUpperCase() }}</div>
                                </div>
                                <div class="text-right flex flex-col items-end gap-1.5">
                                    <div :class="orderStatusBadge(order.status)" class="px-3 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-widest">
                                        {{ order.status }}
                                    </div>
                                    <span v-if="order.payment_status === 'paid'" class="text-[10px] font-extrabold uppercase text-emerald-700 dark:text-emerald-300 bg-emerald-500/15 border border-emerald-500/25 px-2.5 py-0.5 rounded-full">
                                        Paid in Full
                                    </span>
                                    <div class="text-[11px] text-muted font-semibold">{{ new Date(order.created_at).toLocaleDateString() }}</div>
                                </div>
                            </div>
                            <div class="flex items-center justify-between pt-4 border-t border-line">
                                <div class="text-red font-extrabold font-heading text-base">{{ formatCurrency(order.total) }}</div>
                                <Link :href="route('orders.show', order.id)" class="text-xs font-bold text-muted group-hover:text-red transition flex items-center gap-1.5">
                                    <span>View details</span>
                                    <i class="fas fa-chevron-right text-[10px]"></i>
                                </Link>
                            </div>
                        </div>

                        <div v-if="orders.length === 0" class="bg-surface border border-dashed border-line rounded-2xl p-10 text-center text-muted">
                            <i class="fas fa-box-open text-4xl mb-4 opacity-40"></i>
                            <p class="font-bold text-ink">No orders yet.</p>
                            <Link :href="route('products.index')" class="text-red text-xs mt-3 inline-block hover:underline font-bold">Browse Products →</Link>
                        </div>
                    </div>
                </section>

                <!-- Quotes Section -->
                <section>
                    <div class="flex items-center justify-between mb-4">
                        <h4 class="text-lg font-heading font-bold flex items-center gap-2.5">
                            <i class="fas fa-file-invoice-dollar text-red"></i>
                            Service Inquiries &amp; Quotes
                        </h4>
                        <span class="text-xs font-bold uppercase tracking-widest text-muted">{{ quotes.length }} Active</span>
                    </div>

                    <div class="space-y-4">
                        <div
                            v-for="quote in quotes"
                            :key="quote.id"
                            @click="openQuoteDetails(quote)"
                            class="gradient-ring bg-surface border border-line rounded-2xl p-5 hover:border-red/40 hover:shadow-md transition group cursor-pointer"
                        >
                            <div class="flex justify-between items-start mb-3">
                                <div class="flex-1 min-w-0 pr-4">
                                    <div class="text-xs text-red uppercase font-bold mb-1">
                                        {{ quote.service?.name || 'General Inquiry' }}
                                    </div>
                                    <div class="font-bold truncate text-ink">{{ quote.details }}</div>
                                </div>
                                <div class="text-right shrink-0">
                                    <div
                                        :class="quoteStatusBadge(quote.status)"
                                        class="px-3 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-widest"
                                    >
                                        {{ quote.status }}
                                    </div>
                                    <div class="text-[11px] text-muted mt-1.5 font-semibold">{{ new Date(quote.created_at).toLocaleDateString() }}</div>
                                </div>
                            </div>

                            <div class="flex items-center justify-between pt-3 border-t border-line text-xs">
                                <div>
                                    <span v-if="quote.estimated_amount" class="text-emerald-700 dark:text-emerald-300 font-extrabold font-heading">
                                        Quote: {{ formatCurrency(quote.estimated_amount) }}
                                    </span>
                                    <span v-else class="text-muted">Awaiting estimation</span>
                                </div>
                                <span class="font-bold text-red group-hover:translate-x-1 transition flex items-center gap-1.5">
                                    <span>View details &amp; proposal</span>
                                    <i class="fas fa-arrow-right text-[10px]"></i>
                                </span>
                            </div>
                        </div>

                        <div v-if="quotes.length === 0" class="bg-surface border border-dashed border-line rounded-2xl p-10 text-center text-muted">
                            <i class="fas fa-file-contract text-4xl mb-4 opacity-40"></i>
                            <p class="font-bold text-ink">No service inquiries yet.</p>
                            <Link :href="route('quotes.create')" class="text-red text-xs mt-3 inline-block hover:underline font-bold">Request a Quote →</Link>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <!-- Customer Quote Details Modal -->
        <div
            v-if="showQuoteModal && selectedQuote"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm"
        >
            <div class="bg-surface border border-line rounded-3xl p-6 sm:p-8 max-w-lg w-full space-y-6 shadow-2xl animate-in fade-in zoom-in-95 duration-200 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-line pb-4">
                    <div>
                        <span class="text-xs uppercase font-bold text-red tracking-wider">
                            {{ selectedQuote.service ? selectedQuote.service.name : 'General Inquiry / Hardware Quote' }}
                        </span>
                        <h3 class="text-xl font-heading font-extrabold text-ink mt-0.5">Quote Request #{{ selectedQuote.id }}</h3>
                    </div>
                    <button
                        @click="showQuoteModal = false"
                        class="text-muted hover:text-ink transition p-2"
                    >
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <!-- Status Badge -->
                <div class="flex items-center justify-between bg-surface-muted border border-line p-4 rounded-2xl">
                    <span class="text-xs font-bold uppercase tracking-wider text-muted">Inquiry Status:</span>
                    <span
                        :class="quoteStatusBadge(selectedQuote.status)"
                        class="px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider"
                    >
                        {{ selectedQuote.status }}
                    </span>
                </div>

                <!-- Quotation Estimate if provided -->
                <div v-if="selectedQuote.estimated_amount" class="bg-emerald-500/10 border border-emerald-500/25 rounded-2xl p-5 text-center">
                    <span class="text-xs uppercase font-bold tracking-wider text-emerald-700 dark:text-emerald-300">Estimated Cost Quotation</span>
                    <div class="text-3xl font-extrabold text-emerald-700 dark:text-emerald-300 font-heading mt-1">
                        {{ formatCurrency(selectedQuote.estimated_amount) }}
                    </div>
                </div>

                <!-- Contact Info Submitted -->
                <div class="bg-surface-muted border border-line p-4 rounded-xl space-y-2 text-xs">
                    <div class="font-bold uppercase tracking-wider text-muted">Your Contact Details Provided</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-ink">
                        <div class="flex items-center gap-2">
                            <i class="fas fa-user text-muted w-4"></i>
                            <span class="font-semibold">{{ selectedQuote.name }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <i class="fas fa-envelope text-muted w-4"></i>
                            <span class="truncate">{{ selectedQuote.email }}</span>
                        </div>
                        <div v-if="selectedQuote.phone" class="flex items-center gap-2">
                            <i class="fas fa-phone text-muted w-4"></i>
                            <span>{{ selectedQuote.phone }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <i class="fas fa-wrench text-muted w-4"></i>
                            <span class="truncate">{{ selectedQuote.service?.name || 'General Inquiry' }}</span>
                        </div>
                    </div>
                </div>

                <!-- Customer's Request Message -->
                <div class="space-y-1.5">
                    <label class="text-xs font-bold uppercase tracking-wider text-muted">Your Submitted Message &amp; Requirements</label>
                    <p class="text-sm bg-surface-muted border border-line p-4 rounded-xl text-ink leading-relaxed whitespace-pre-wrap">
                        {{ selectedQuote.details }}
                    </p>
                </div>

                <!-- Technical Team Direct Follow-up Notice -->
                <div class="p-4 bg-sky-500/10 border border-sky-500/25 rounded-xl text-xs text-sky-800 dark:text-sky-200 leading-relaxed flex items-start gap-3">
                    <i class="fas fa-info-circle text-sky-500 mt-0.5 shrink-0 text-base"></i>
                    <div>
                        <div class="font-bold mb-0.5">Direct Follow-up Notice</div>
                        Our team at Laptech Solutions will contact you directly via phone, WhatsApp, or email to discuss technical specifications and pricing.
                    </div>
                </div>

                <!-- Technical Team Response Notes if any -->
                <div v-if="selectedQuote.response_notes" class="space-y-1.5">
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-bold uppercase tracking-wider text-red flex items-center gap-1.5">
                            <i class="fas fa-comment-dots"></i>
                            Notes From Laptech Solutions
                        </label>
                        <span v-if="selectedQuote.responded_at" class="text-[11px] text-muted">
                            {{ new Date(selectedQuote.responded_at).toLocaleDateString() }}
                        </span>
                    </div>
                    <div class="p-4 bg-red/10 border border-red/25 rounded-xl text-sm leading-relaxed text-ink whitespace-pre-wrap">
                        {{ selectedQuote.response_notes }}
                    </div>
                </div>

                <div class="flex justify-end pt-2 border-t border-line">
                    <button
                        @click="showQuoteModal = false"
                        class="px-6 py-2.5 bg-red text-white rounded-xl font-bold text-xs hover:bg-red-dark transition"
                    >
                        Close
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
