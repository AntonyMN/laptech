<script setup>
import { ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { formatCurrency } from '@/composables/useCurrency';

const props = defineProps({
    orders: Array,
    quotes: Array,
});

// Quote Details Modal
const selectedQuote = ref(null);
const showQuoteModal = ref(false);

const openQuoteDetails = (quote) => {
    selectedQuote.value = quote;
    showQuoteModal.value = true;
};
</script>

<template>
    <Head title="Dashboard — Laptech Solutions">
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <AuthenticatedLayout>
        <template #header>
            My <span class="text-red">Dashboard</span>
        </template>

        <div class="space-y-10">
            <!-- Welcome Section -->
            <section class="bg-surface border border-line rounded-2xl p-8 flex items-center justify-between overflow-hidden relative">
                <div class="relative z-10">
                    <h3 class="text-2xl font-heading font-extrabold mb-2">Welcome back, <span class="text-red">{{ $page.props.auth.user.name }}</span></h3>
                    <p class="text-muted max-w-md">Track your orders, view quotes, and follow up on technical service inquiries.</p>
                </div>
                <i class="fas fa-laptop text-7xl text-red/10 absolute right-8 top-1/2 -translate-y-1/2 rotate-6"></i>
            </section>

            <div class="grid lg:grid-cols-2 gap-8">
                <!-- Orders Section -->
                <section>
                    <div class="flex items-center justify-between mb-5">
                        <h4 class="text-lg font-heading font-bold flex items-center gap-3">
                            <i class="fas fa-shopping-bag text-red"></i>
                            My Orders
                        </h4>
                        <span class="text-xs font-bold uppercase tracking-widest text-muted">{{ orders.length }} Total</span>
                    </div>

                    <div class="space-y-4">
                        <div v-for="order in orders" :key="order.id" class="bg-surface border border-line rounded-2xl p-5 hover:border-red/30 transition group">
                            <div class="flex justify-between items-start mb-4">
                                <div>
                                    <div class="text-xs text-muted uppercase font-bold mb-1">Order ID</div>
                                    <div class="font-bold font-mono">#{{ order.id.toString().slice(-8).toUpperCase() }}</div>
                                </div>
                                <div class="text-right flex flex-col items-end gap-1">
                                    <div :class="{
                                        'bg-orange-100 text-orange-700': order.status === 'pending',
                                        'bg-green-100 text-green-700': order.status === 'paid' || order.status === 'delivered',
                                        'bg-blue-100 text-blue-700': order.status === 'shipped',
                                        'bg-red-100 text-red-700': order.status === 'cancelled'
                                    }" class="px-3 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-widest">
                                        {{ order.status }}
                                    </div>
                                    <span v-if="order.payment_status === 'paid'" class="text-[9px] font-extrabold uppercase text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded-full">
                                        Paid in Full
                                    </span>
                                    <div class="text-[10px] text-muted font-semibold">{{ new Date(order.created_at).toLocaleDateString() }}</div>
                                </div>
                            </div>
                            <div class="flex items-center justify-between pt-4 border-t border-line">
                                <div class="text-red font-extrabold font-heading text-base">{{ formatCurrency(order.total) }}</div>
                                <Link :href="route('orders.show', order.id)" class="text-xs font-bold text-muted group-hover:text-red transition flex items-center gap-1">
                                    <span>View details</span>
                                    <i class="fas fa-chevron-right text-[10px]"></i>
                                </Link>
                            </div>
                        </div>

                        <div v-if="orders.length === 0" class="bg-surface border border-dashed border-line rounded-2xl p-10 text-center text-muted">
                            <i class="fas fa-box-open text-4xl mb-4"></i>
                            <p class="font-bold">No orders yet.</p>
                            <Link :href="route('products.index')" class="text-red text-xs mt-3 inline-block hover:underline font-bold">Browse Products</Link>
                        </div>
                    </div>
                </section>

                <!-- Quotes Section -->
                <section>
                    <div class="flex items-center justify-between mb-5">
                        <h4 class="text-lg font-heading font-bold flex items-center gap-3">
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
                            class="bg-surface border border-line rounded-2xl p-5 hover:border-red/40 transition group cursor-pointer"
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
                                        :class="{
                                            'bg-orange-100 text-orange-700': quote.status === 'pending',
                                            'bg-blue-100 text-blue-700': quote.status === 'contacted',
                                            'bg-emerald-100 text-emerald-700': quote.status === 'responded',
                                            'bg-gray-100 text-gray-700': quote.status === 'closed'
                                        }"
                                        class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-widest"
                                    >
                                        {{ quote.status }}
                                    </div>
                                    <div class="text-[10px] text-muted mt-1 font-semibold">{{ new Date(quote.created_at).toLocaleDateString() }}</div>
                                </div>
                            </div>

                            <div class="flex items-center justify-between pt-3 border-t border-line text-xs">
                                <div>
                                    <span v-if="quote.estimated_amount" class="text-emerald-600 font-extrabold font-heading">
                                        Quote: {{ formatCurrency(quote.estimated_amount) }}
                                    </span>
                                    <span v-else class="text-muted">Awaiting estimation</span>
                                </div>
                                <span class="font-bold text-red group-hover:translate-x-1 transition flex items-center gap-1">
                                    <span>View details &amp; proposal</span>
                                    <i class="fas fa-arrow-right text-[10px]"></i>
                                </span>
                            </div>
                        </div>

                        <div v-if="quotes.length === 0" class="bg-surface border border-dashed border-line rounded-2xl p-10 text-center text-muted">
                            <i class="fas fa-file-contract text-4xl mb-4"></i>
                            <p class="font-bold">No service inquiries yet.</p>
                            <Link :href="route('quotes.create')" class="text-red text-xs mt-3 inline-block hover:underline font-bold">Request a Quote</Link>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <!-- Customer Quote Details Modal -->
        <div
            v-if="showQuoteModal && selectedQuote"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm"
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
                <div class="flex items-center justify-between bg-surface-muted p-4 rounded-2xl">
                    <span class="text-xs font-bold uppercase tracking-wider text-muted">Inquiry Status:</span>
                    <span
                        :class="{
                            'bg-orange-100 text-orange-700': selectedQuote.status === 'pending',
                            'bg-blue-100 text-blue-700': selectedQuote.status === 'contacted',
                            'bg-emerald-100 text-emerald-700': selectedQuote.status === 'responded',
                            'bg-gray-100 text-gray-700': selectedQuote.status === 'closed'
                        }"
                        class="px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider"
                    >
                        {{ selectedQuote.status }}
                    </span>
                </div>

                <!-- Quotation Estimate if provided -->
                <div v-if="selectedQuote.estimated_amount" class="bg-emerald-50 border border-emerald-200 rounded-2xl p-5 text-center">
                    <span class="text-xs uppercase font-bold tracking-wider text-emerald-700">Estimated Cost Quotation</span>
                    <div class="text-3xl font-extrabold text-emerald-800 font-heading mt-1">
                        {{ formatCurrency(selectedQuote.estimated_amount) }}
                    </div>
                </div>

                <!-- Contact Info Submitted -->
                <div class="bg-surface-muted p-4 rounded-xl space-y-2 text-xs">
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
                    <p class="text-sm bg-surface-muted p-4 rounded-xl text-ink leading-relaxed whitespace-pre-wrap">
                        {{ selectedQuote.details }}
                    </p>
                </div>

                <!-- Technical Team Direct Follow-up Notice -->
                <div class="p-4 bg-blue-50/70 border border-blue-200/60 rounded-xl text-xs text-blue-900 leading-relaxed flex items-start gap-3">
                    <i class="fas fa-info-circle text-blue-500 mt-0.5 shrink-0 text-base"></i>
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
                    <div class="p-4 bg-red/5 border border-red/20 rounded-xl text-sm leading-relaxed text-ink whitespace-pre-wrap">
                        {{ selectedQuote.response_notes }}
                    </div>
                </div>

                <div class="flex justify-end pt-2 border-t border-line">
                    <button
                        @click="showQuoteModal = false"
                        class="px-6 py-2.5 bg-ink text-surface rounded-xl font-bold text-xs hover:opacity-90 transition"
                    >
                        Close
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
