<script setup>
import { ref } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { useForm, router } from '@inertiajs/vue3';
import { formatCurrency } from '@/composables/useCurrency';

const props = defineProps({
    quotes: Array,
});

const updateStatus = (id, status) => {
    router.patch(route('admin.quotes.update-status', id), { status }, {
        preserveScroll: true,
        onSuccess: () => {
            if (window.toastr) {
                window.toastr.success('Quote status updated.');
            }
        },
    });
};

// Response Modal State
const activeQuote = ref(null);
const showResponseModal = ref(false);

const responseForm = useForm({
    response_notes: '',
    estimated_amount: '',
    status: 'responded',
});

const openResponseModal = (quote) => {
    activeQuote.value = quote;
    responseForm.response_notes = quote.response_notes || '';
    responseForm.estimated_amount = quote.estimated_amount || '';
    responseForm.status = quote.status === 'pending' ? 'responded' : quote.status;
    showResponseModal.value = true;
};

const submitResponse = () => {
    if (!activeQuote.value) return;

    responseForm.post(route('admin.quotes.respond', activeQuote.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showResponseModal.value = false;
            activeQuote.value = null;
            if (window.toastr) {
                window.toastr.success('Response saved and quote updated.');
            }
        },
    });
};
</script>

<template>
    <AdminLayout title="Quote Requests">
        <div class="bg-charcoal-light border border-white/5 rounded-[2.5rem] overflow-hidden">
            <div class="p-8 md:p-10 border-b border-white/5 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                <div>
                    <h3 class="text-xl font-bold">Service Inquiries &amp; Quotes</h3>
                    <p class="text-xs text-white/40 mt-1">Review customer service requests, send pricing estimates, and respond with technical proposals.</p>
                </div>
                <span class="text-xs font-bold uppercase tracking-widest px-3 py-1 bg-white/5 text-white/60 rounded-full">
                    {{ quotes.length }} Inquiries
                </span>
            </div>
            
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr class="bg-white/5 text-xs uppercase tracking-widest text-white/40 font-bold">
                            <th class="px-8 py-5">Service</th>
                            <th class="px-8 py-5">Customer</th>
                            <th class="px-8 py-5">Inquiry Details</th>
                            <th class="px-8 py-5">Estimate</th>
                            <th class="px-8 py-5">Status</th>
                            <th class="px-8 py-5">Date</th>
                            <th class="px-8 py-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5 text-sm">
                        <tr v-for="quote in quotes" :key="quote.id" class="hover:bg-white/[0.03] transition group">
                            <!-- Service -->
                            <td class="px-8 py-5 font-bold text-red">
                                <div class="font-extrabold">{{ quote.service?.name || 'General Inquiry' }}</div>
                                <div v-if="quote.responded_at" class="text-[10px] text-emerald-400 mt-0.5 flex items-center gap-1">
                                    <i class="fas fa-reply text-[9px]"></i> Responded
                                </div>
                            </td>

                            <!-- Customer -->
                            <td class="px-8 py-5">
                                <div class="font-bold text-white">{{ quote.name }}</div>
                                <div class="text-xs text-white/40">{{ quote.email }}</div>
                                <div v-if="quote.phone" class="text-xs text-white/30">{{ quote.phone }}</div>
                            </td>

                            <!-- Details -->
                            <td class="px-8 py-5 max-w-xs">
                                <p class="text-sm text-white/70 line-clamp-2 leading-snug">
                                    {{ quote.details }}
                                </p>
                            </td>

                            <!-- Estimate -->
                            <td class="px-8 py-5 font-mono text-sm">
                                <span v-if="quote.estimated_amount" class="text-emerald-400 font-bold">
                                    {{ formatCurrency(quote.estimated_amount) }}
                                </span>
                                <span v-else class="text-white/20 italic">No quote</span>
                            </td>

                            <!-- Status -->
                            <td class="px-8 py-5">
                                <select 
                                    @change="updateStatus(quote.id, $event.target.value)"
                                    :class="{
                                        'bg-orange-500/10 text-orange-400': quote.status === 'pending',
                                        'bg-emerald-500/10 text-emerald-400': quote.status === 'responded',
                                        'bg-white/10 text-white/40': quote.status === 'closed'
                                    }" 
                                    class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider border-none focus:ring-0 cursor-pointer"
                                    :value="quote.status"
                                >
                                    <option value="pending" class="bg-charcoal text-white">Pending</option>
                                    <option value="responded" class="bg-charcoal text-white">Responded</option>
                                    <option value="closed" class="bg-charcoal text-white">Closed</option>
                                </select>
                            </td>

                            <!-- Date -->
                            <td class="px-8 py-5 text-white/40 text-xs">
                                {{ new Date(quote.created_at).toLocaleDateString() }}
                            </td>

                            <!-- Actions -->
                            <td class="px-8 py-5 text-right">
                                <button
                                    @click="openResponseModal(quote)"
                                    class="inline-flex items-center gap-1.5 bg-white/5 hover:bg-red text-white px-4 py-2 rounded-xl font-bold transition text-xs shadow-sm hover:shadow-red/20"
                                >
                                    <i class="fas fa-reply text-[10px]"></i>
                                    <span>{{ quote.response_notes ? 'View / Edit' : 'Respond' }}</span>
                                </button>
                            </td>
                        </tr>
                        <tr v-if="quotes.length === 0">
                            <td colspan="7" class="px-8 py-20 text-center text-white/20 font-bold">
                                No quote requests yet
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Respond / View Quote Details Modal -->
        <div
            v-if="showResponseModal && activeQuote"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm"
        >
            <div class="bg-charcoal-light border border-white/10 rounded-3xl p-8 max-w-2xl w-full space-y-6 shadow-2xl animate-in fade-in zoom-in-95 duration-200 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-white/5 pb-4">
                    <div>
                        <h3 class="text-xl font-bold flex items-center gap-2.5">
                            <i class="fas fa-file-invoice-dollar text-red"></i>
                            Quote Inquiry &amp; Response
                        </h3>
                        <p class="text-xs text-white/40 mt-1">Inquiry #{{ activeQuote.id }} • {{ activeQuote.service?.name }}</p>
                    </div>
                    <button
                        @click="showResponseModal = false"
                        class="text-white/40 hover:text-white transition"
                    >
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <!-- Customer Request Details Box -->
                <div class="bg-white/5 border border-white/10 rounded-2xl p-6 space-y-4">
                    <div class="grid sm:grid-cols-3 gap-4 text-xs">
                        <div>
                            <span class="text-white/40 block font-bold uppercase tracking-wider mb-1">Customer</span>
                            <span class="font-bold text-white text-sm">{{ activeQuote.name }}</span>
                        </div>
                        <div>
                            <span class="text-white/40 block font-bold uppercase tracking-wider mb-1">Email</span>
                            <a :href="`mailto:${activeQuote.email}`" class="text-red hover:underline font-medium">
                                {{ activeQuote.email }}
                            </a>
                        </div>
                        <div>
                            <span class="text-white/40 block font-bold uppercase tracking-wider mb-1">Phone</span>
                            <span class="text-white font-medium">{{ activeQuote.phone || 'N/A' }}</span>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-white/5">
                        <span class="text-white/40 text-xs block font-bold uppercase tracking-wider mb-1">Client Inquired Requirements</span>
                        <p class="text-sm text-white/90 leading-relaxed bg-black/20 p-4 rounded-xl border border-white/5 whitespace-pre-wrap">
                            {{ activeQuote.details }}
                        </p>
                    </div>

                    <div v-if="activeQuote.responded_at" class="text-xs text-emerald-400 flex items-center gap-2 pt-2">
                        <i class="fas fa-check-circle"></i>
                        <span>Last responded on {{ new Date(activeQuote.responded_at).toLocaleString() }} by {{ activeQuote.responded_by?.name || 'Staff' }}</span>
                    </div>
                </div>

                <!-- Response Form -->
                <form @submit.prevent="submitResponse" class="space-y-4">
                    <!-- Estimated Quote Price -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-white/40 mb-1.5">
                            Estimated Quotation Amount (Optional)
                        </label>
                        <input
                            type="number"
                            step="0.01"
                            min="0"
                            v-model="responseForm.estimated_amount"
                            placeholder="e.g. 25000"
                            class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 font-bold text-white text-base focus:border-red focus:ring-0"
                        />
                        <span class="text-[11px] text-white/40 mt-1 block">
                            Displayed to customer formatted with active store currency.
                        </span>
                    </div>

                    <!-- Status -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-white/40 mb-1.5">
                            Inquiry Status
                        </label>
                        <select
                            v-model="responseForm.status"
                            required
                            class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 font-bold text-white focus:border-red focus:ring-0 cursor-pointer"
                        >
                            <option value="responded" class="bg-charcoal text-white">Responded</option>
                            <option value="closed" class="bg-charcoal text-white">Closed</option>
                            <option value="pending" class="bg-charcoal text-white">Pending</option>
                        </select>
                    </div>

                    <!-- Response Note -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-white/40 mb-1.5">
                            Admin Response / Technical Proposal
                        </label>
                        <textarea
                            v-model="responseForm.response_notes"
                            required
                            rows="4"
                            placeholder="Write your quote breakdown, scope of work, warranty details, or instructions for the customer..."
                            class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white text-sm focus:border-red focus:ring-0 leading-relaxed"
                        ></textarea>
                    </div>

                    <!-- Actions -->
                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-white/5">
                        <button
                            type="button"
                            @click="showResponseModal = false"
                            class="px-5 py-3 rounded-xl text-white/40 hover:text-white font-bold text-xs transition"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="responseForm.processing"
                            class="px-6 py-3 bg-red hover:bg-red/90 text-white rounded-xl font-bold text-xs transition flex items-center gap-2 shadow-lg shadow-red/20 disabled:opacity-50"
                        >
                            <i v-if="responseForm.processing" class="fas fa-spinner fa-spin"></i>
                            <i v-else class="fas fa-paper-plane"></i>
                            <span>{{ responseForm.processing ? 'Saving...' : 'Save & Send Response' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
