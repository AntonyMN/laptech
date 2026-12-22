<script setup>
import { ref, watch } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminPagination from '@/Components/AdminPagination.vue';
import { useForm, router } from '@inertiajs/vue3';
import { formatCurrency } from '@/composables/useCurrency';

const props = defineProps({
    quotes: Object,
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
        route('admin.quotes.index'),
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
    router.patch(route('admin.quotes.update-status', id), { status }, {
        preserveScroll: true,
        onSuccess: () => {
            if (window.toastr) {
                window.toastr.success('Quote status updated.');
            }
        },
    });
};

// Details Modal State
const activeQuote = ref(null);
const showDetailsModal = ref(false);
const copiedField = ref(null);

const detailsForm = useForm({
    status: 'contacted',
    response_notes: '',
    estimated_amount: '',
});

const openDetailsModal = (quote) => {
    activeQuote.value = quote;
    detailsForm.status = quote.status === 'pending' ? 'contacted' : quote.status;
    detailsForm.response_notes = quote.response_notes || '';
    detailsForm.estimated_amount = quote.estimated_amount || '';
    showDetailsModal.value = true;
};

const copyToClipboard = (text, fieldName) => {
    if (!text) return;
    navigator.clipboard.writeText(text);
    copiedField.value = fieldName;
    setTimeout(() => {
        if (copiedField.value === fieldName) {
            copiedField.value = null;
        }
    }, 2000);
};

const formatPhoneForWhatsApp = (phone) => {
    if (!phone) return '';
    // Strip non-numeric characters except leading +
    let cleaned = phone.replace(/[^\d]/g, '');
    if (cleaned.startsWith('0') && cleaned.length === 10) {
        cleaned = '254' + cleaned.substring(1);
    }
    return cleaned;
};

const saveQuoteStatus = () => {
    if (!activeQuote.value) return;

    detailsForm.post(route('admin.quotes.respond', activeQuote.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showDetailsModal.value = false;
            activeQuote.value = null;
            if (window.toastr) {
                window.toastr.success('Quote details updated.');
            }
        },
    });
};
</script>

<template>
    <AdminLayout title="Quote Requests">
        <div class="bg-charcoal-light border border-white/5 rounded-[2.5rem] overflow-hidden">
            <div class="p-8 border-b border-white/5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div>
                    <h3 class="text-xl font-bold">Client Inquiries &amp; Quotes</h3>
                    <p class="text-xs text-white/40 mt-1">
                        View client requests, contact details, and requirements. Follow-up is handled directly with the client via phone, WhatsApp, or email.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <div class="relative flex-1 sm:flex-none">
                        <i class="fas fa-search absolute left-4 top-1/2 -translate-y-1/2 text-white/30 text-xs"></i>
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Search client, service, details..."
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
                        <option value="contacted">Contacted</option>
                        <option value="closed">Closed</option>
                    </select>
                    <span class="text-xs font-bold uppercase tracking-widest px-3 py-2 bg-white/5 text-white/60 rounded-xl">
                        {{ quotes.total ?? (quotes.data || []).length }} Total
                    </span>
                </div>
            </div>
            
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr class="bg-white/5 text-xs uppercase tracking-widest text-white/40 font-bold">
                            <th class="px-8 py-5">Service / Subject</th>
                            <th class="px-8 py-5">Client &amp; Contacts</th>
                            <th class="px-8 py-5">Message Snippet</th>
                            <th class="px-8 py-5">Status</th>
                            <th class="px-8 py-5">Date</th>
                            <th class="px-8 py-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5 text-sm">
                        <tr v-for="quote in (quotes.data || [])" :key="quote.id" class="hover:bg-white/[0.03] transition group">
                            <!-- Service attachment -->
                            <td class="px-8 py-5">
                                <div v-if="quote.service" class="flex items-center gap-2">
                                    <span class="w-7 h-7 rounded-lg bg-red/10 text-red flex items-center justify-center text-xs shrink-0">
                                        <i :class="quote.service.icon || 'fas fa-tools'"></i>
                                    </span>
                                    <div>
                                        <div class="font-extrabold text-white">{{ quote.service.name }}</div>
                                        <div class="text-[10px] text-white/40 uppercase tracking-wider font-semibold">Service Request</div>
                                    </div>
                                </div>
                                <div v-else class="flex items-center gap-2">
                                    <span class="w-7 h-7 rounded-lg bg-white/5 text-white/40 flex items-center justify-center text-xs shrink-0">
                                        <i class="fas fa-question-circle"></i>
                                    </span>
                                    <div>
                                        <div class="font-bold text-white/80 italic">General Inquiry</div>
                                        <div class="text-[10px] text-white/30 uppercase tracking-wider font-semibold">No specific service</div>
                                    </div>
                                </div>
                            </td>

                            <!-- Client info -->
                            <td class="px-8 py-5">
                                <div class="font-bold text-white flex items-center gap-1.5">
                                    <span>{{ quote.name }}</span>
                                    <span v-if="quote.user_id" class="text-[9px] font-bold px-1.5 py-0.2 bg-emerald-500/10 text-emerald-400 rounded">User #{{ quote.user_id }}</span>
                                </div>
                                <div class="text-xs text-white/60 flex items-center gap-2 mt-0.5">
                                    <a :href="`mailto:${quote.email}`" class="hover:text-red transition font-mono">{{ quote.email }}</a>
                                </div>
                                <div v-if="quote.phone" class="text-xs text-white/40 font-mono mt-0.5">
                                    <a :href="`tel:${quote.phone}`" class="hover:text-red transition">{{ quote.phone }}</a>
                                </div>
                            </td>

                            <!-- Message details -->
                            <td class="px-8 py-5 max-w-xs">
                                <p class="text-xs text-white/70 line-clamp-2 leading-relaxed font-sans">
                                    {{ quote.details }}
                                </p>
                            </td>

                            <!-- Status dropdown -->
                            <td class="px-8 py-5">
                                <select 
                                    @change="updateStatus(quote.id, $event.target.value)"
                                    :class="{
                                        'bg-orange-500/10 text-orange-400': quote.status === 'pending',
                                        'bg-emerald-500/10 text-emerald-400': quote.status === 'contacted' || quote.status === 'responded',
                                        'bg-white/10 text-white/40': quote.status === 'closed'
                                    }" 
                                    class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider border-none focus:ring-0 cursor-pointer"
                                    :value="quote.status"
                                >
                                    <option value="pending" class="bg-charcoal text-white">Pending</option>
                                    <option value="contacted" class="bg-charcoal text-white">Contacted</option>
                                    <option value="closed" class="bg-charcoal text-white">Closed</option>
                                </select>
                            </td>

                            <!-- Date -->
                            <td class="px-8 py-5 text-white/40 text-xs">
                                <div>{{ new Date(quote.created_at).toLocaleDateString() }}</div>
                                <div class="text-[10px] text-white/20">{{ new Date(quote.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }}</div>
                            </td>

                            <!-- Actions -->
                            <td class="px-8 py-5 text-right">
                                <button
                                    @click="openDetailsModal(quote)"
                                    class="inline-flex items-center gap-1.5 bg-white/5 hover:bg-red text-white px-4 py-2 rounded-xl font-bold transition text-xs shadow-sm hover:shadow-red/20"
                                >
                                    <i class="fas fa-eye text-[11px]"></i>
                                    <span>View Details</span>
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!quotes.data || quotes.data.length === 0">
                            <td colspan="6" class="px-8 py-20 text-center text-white/20 font-bold">
                                No quote inquiries found
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <AdminPagination :paginator="quotes" />
        </div>

        <!-- Full Quote Details & Direct Contact Modal -->
        <div
            v-if="showDetailsModal && activeQuote"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm"
        >
            <div class="bg-charcoal-light border border-white/10 rounded-3xl p-8 max-w-2xl w-full space-y-6 shadow-2xl animate-in fade-in zoom-in-95 duration-200 max-h-[92vh] overflow-y-auto">
                <!-- Modal Header -->
                <div class="flex items-start justify-between border-b border-white/5 pb-4">
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <span class="text-xs font-mono font-bold text-red">INQUIRY #{{ activeQuote.id }}</span>
                            <span
                                :class="{
                                    'bg-orange-500/10 text-orange-400 border-orange-500/20': activeQuote.status === 'pending',
                                    'bg-emerald-500/10 text-emerald-400 border-emerald-500/20': activeQuote.status === 'contacted' || activeQuote.status === 'responded',
                                    'bg-white/10 text-white/50 border-white/10': activeQuote.status === 'closed'
                                }"
                                class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider border"
                            >
                                {{ activeQuote.status }}
                            </span>
                        </div>
                        <h3 class="text-xl font-bold text-white">Quote Request Details</h3>
                        <p class="text-xs text-white/40">Submitted on {{ new Date(activeQuote.created_at).toLocaleString() }}</p>
                    </div>
                    <button
                        @click="showDetailsModal = false"
                        class="text-white/40 hover:text-white transition p-2"
                    >
                        <i class="fas fa-times text-lg"></i>
                    </button>
                </div>

                <!-- 1. Client Contact Details Card -->
                <div class="bg-white/5 border border-white/10 rounded-2xl p-6 space-y-4">
                    <div class="flex items-center justify-between border-b border-white/5 pb-3">
                        <span class="text-xs font-bold uppercase tracking-wider text-white/40 flex items-center gap-2">
                            <i class="fas fa-address-card text-red"></i>
                            Client Contact Details
                        </span>
                        <span v-if="activeQuote.user" class="text-xs text-emerald-400 flex items-center gap-1 font-bold">
                            <i class="fas fa-user-check"></i> Registered Account (#{{ activeQuote.user_id }})
                        </span>
                    </div>

                    <div class="grid sm:grid-cols-2 gap-4">
                        <!-- Client Name -->
                        <div>
                            <span class="text-[10px] uppercase font-bold text-white/40 block mb-1">Full Name</span>
                            <div class="font-extrabold text-white text-base">{{ activeQuote.name }}</div>
                        </div>

                        <!-- Phone -->
                        <div>
                            <span class="text-[10px] uppercase font-bold text-white/40 block mb-1">Phone Number</span>
                            <div class="font-mono text-sm font-bold text-white flex items-center gap-2">
                                <span>{{ activeQuote.phone || 'No phone provided' }}</span>
                                <button
                                    v-if="activeQuote.phone"
                                    type="button"
                                    @click="copyToClipboard(activeQuote.phone, 'phone')"
                                    class="text-xs text-white/40 hover:text-white transition"
                                    title="Copy phone"
                                >
                                    <i :class="copiedField === 'phone' ? 'fas fa-check text-emerald-400' : 'far fa-copy'"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Email -->
                        <div class="sm:col-span-2">
                            <span class="text-[10px] uppercase font-bold text-white/40 block mb-1">Email Address</span>
                            <div class="font-mono text-sm font-bold text-white flex items-center gap-2">
                                <span>{{ activeQuote.email }}</span>
                                <button
                                    type="button"
                                    @click="copyToClipboard(activeQuote.email, 'email')"
                                    class="text-xs text-white/40 hover:text-white transition"
                                    title="Copy email"
                                >
                                    <i :class="copiedField === 'email' ? 'fas fa-check text-emerald-400' : 'far fa-copy'"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Direct Contact Action Buttons -->
                    <div class="pt-3 border-t border-white/5 flex flex-wrap items-center gap-2.5">
                        <a
                            v-if="activeQuote.phone"
                            :href="`tel:${activeQuote.phone}`"
                            class="px-4 py-2 bg-white/10 hover:bg-emerald-600 text-white rounded-xl font-bold text-xs transition flex items-center gap-2"
                        >
                            <i class="fas fa-phone-alt"></i> Call Client
                        </a>

                        <a
                            v-if="activeQuote.phone"
                            :href="`https://wa.me/${formatPhoneForWhatsApp(activeQuote.phone)}`"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="px-4 py-2 bg-emerald-500/20 hover:bg-emerald-600 text-emerald-400 hover:text-white rounded-xl font-bold text-xs transition flex items-center gap-2"
                        >
                            <i class="fab fa-whatsapp text-sm"></i> WhatsApp
                        </a>

                        <a
                            :href="`mailto:${activeQuote.email}?subject=Laptech%20Solutions%20-%20Quote%20Inquiry%20%23${activeQuote.id}`"
                            class="px-4 py-2 bg-white/10 hover:bg-red text-white rounded-xl font-bold text-xs transition flex items-center gap-2"
                        >
                            <i class="fas fa-envelope"></i> Send Email
                        </a>
                    </div>
                </div>

                <!-- 2. Service Attachment Card -->
                <div class="bg-white/5 border border-white/10 rounded-2xl p-5 space-y-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-white/40 flex items-center gap-2">
                        <i class="fas fa-cogs text-red"></i>
                        Attached Service
                    </span>

                    <div v-if="activeQuote.service" class="flex items-center gap-4 pt-1">
                        <div class="w-12 h-12 rounded-xl bg-red/10 text-red flex items-center justify-center text-xl shrink-0">
                            <i :class="activeQuote.service.icon || 'fas fa-tools'"></i>
                        </div>
                        <div>
                            <div class="font-extrabold text-white text-base">{{ activeQuote.service.name }}</div>
                            <div class="text-xs text-white/50">{{ activeQuote.service.description }}</div>
                        </div>
                    </div>
                    <div v-else class="p-3 bg-white/[0.02] border border-white/5 rounded-xl text-xs text-white/60">
                        <span class="font-bold text-white/90">General Technical Inquiry / Direct Quote</span> — This inquiry was submitted without selecting a specific catalog service.
                    </div>
                </div>

                <!-- 3. Client Message & Specifications -->
                <div class="space-y-2">
                    <label class="text-xs font-bold uppercase tracking-wider text-white/40 flex items-center gap-2">
                        <i class="fas fa-comment-alt text-red"></i>
                        Client's Message &amp; Requirements
                    </label>
                    <div class="bg-black/30 border border-white/10 rounded-2xl p-5 text-sm leading-relaxed text-white whitespace-pre-wrap font-sans">
                        {{ activeQuote.details }}
                    </div>
                </div>

                <!-- Direct communication reminder -->
                <div class="p-4 bg-blue-500/10 border border-blue-500/20 rounded-2xl text-xs text-blue-300 leading-relaxed flex items-center gap-3">
                    <i class="fas fa-info-circle text-lg shrink-0"></i>
                    <span>
                        <strong>Direct Client Follow-up:</strong> Responses are conducted directly via Phone, WhatsApp, or Email. Use the form below to track internal notes and update inquiry progress.
                    </span>
                </div>

                <!-- 4. Admin Internal Tracking & Status Form -->
                <form @submit.prevent="saveQuoteStatus" class="space-y-4 pt-2 border-t border-white/5">
                    <div class="grid sm:grid-cols-2 gap-4">
                        <!-- Status selection -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-white/40 mb-1.5">
                                Inquiry Progress Status
                            </label>
                            <select
                                v-model="detailsForm.status"
                                required
                                class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 font-bold text-white text-sm focus:border-red focus:ring-0 cursor-pointer"
                            >
                                <option value="pending" class="bg-charcoal text-white">Pending (New / Under Review)</option>
                                <option value="contacted" class="bg-charcoal text-white">Contacted (Called / Emailed Client)</option>
                                <option value="closed" class="bg-charcoal text-white">Closed (Completed / Resolved)</option>
                            </select>
                        </div>

                        <!-- Optional Quoted Price -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-white/40 mb-1.5">
                                Agreed / Quoted Price (Optional)
                            </label>
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                v-model="detailsForm.estimated_amount"
                                placeholder="e.g. 15000"
                                class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 font-bold text-white text-sm focus:border-red focus:ring-0"
                            />
                        </div>
                    </div>

                    <!-- Internal Notes -->
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-white/40 mb-1.5">
                            Internal Admin Notes / Follow-up Remarks
                        </label>
                        <textarea
                            v-model="detailsForm.response_notes"
                            rows="3"
                            placeholder="e.g. Spoke to client on phone. Agreed on motherboard diagnostic for Monday 10am..."
                            class="w-full bg-white/5 border border-white/10 rounded-xl px-4 py-3 text-white text-sm focus:border-red focus:ring-0 leading-relaxed"
                        ></textarea>
                    </div>

                    <!-- Actions -->
                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-white/5">
                        <button
                            type="button"
                            @click="showDetailsModal = false"
                            class="px-5 py-3 rounded-xl text-white/40 hover:text-white font-bold text-xs transition"
                        >
                            Close
                        </button>
                        <button
                            type="submit"
                            :disabled="detailsForm.processing"
                            class="px-6 py-3 bg-red hover:bg-red/90 text-white rounded-xl font-bold text-xs transition flex items-center gap-2 shadow-lg shadow-red/20 disabled:opacity-50"
                        >
                            <i v-if="detailsForm.processing" class="fas fa-spinner fa-spin"></i>
                            <i v-else class="fas fa-save"></i>
                            <span>{{ detailsForm.processing ? 'Saving...' : 'Save Inquiry Status' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
