<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminPagination from '@/Components/AdminPagination.vue';
import { Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    summary: {
        type: Object,
        default: () => ({}),
    },
    topPages: {
        type: Array,
        default: () => [],
    },
    topReferrers: {
        type: Array,
        default: () => [],
    },
    dailyTrend: {
        type: Array,
        default: () => [],
    },
    deviceBreakdown: {
        type: Object,
        default: () => ({}),
    },
    views: {
        type: Object,
        default: () => ({ data: [] }),
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const period = ref(props.filters?.period ?? '7d');
const search = ref(props.filters?.search ?? '');
const device = ref(props.filters?.device ?? 'all');
const includeBots = ref(Boolean(props.filters?.include_bots ?? false));

let searchTimer = null;
const applyFilters = () => {
    router.get(
        route('admin.analytics.index'),
        {
            period: period.value,
            search: search.value || undefined,
            device: device.value !== 'all' ? device.value : undefined,
            include_bots: includeBots.value ? 1 : undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyFilters, 300);
});

const setPeriod = (val) => {
    period.value = val;
    applyFilters();
};

const maxTrendViews = computed(() => {
    const vals = props.dailyTrend.map((d) => d.views || 0);
    return Math.max(1, ...vals);
});

const totalDevices = computed(() => {
    const d = props.deviceBreakdown || {};
    return Math.max(1, (d.desktop || 0) + (d.mobile || 0) + (d.tablet || 0) + (d.bot || 0));
});

const deviceBadge = (type) => ({
    desktop: 'bg-sky-500/15 text-sky-300 border-sky-500/30',
    mobile: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
    tablet: 'bg-purple-500/15 text-purple-300 border-purple-500/30',
    bot: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
}[type] || 'bg-white/5 text-white/50 border-white/10');
</script>

<template>
    <AdminLayout title="Page Views & Referrers">
        <div class="space-y-8">
            <!-- Filter Toolbar -->
            <div class="bg-charcoal-light border border-white/5 rounded-3xl p-5 flex flex-wrap items-center justify-between gap-4">
                <div class="flex flex-wrap items-center gap-1.5 bg-charcoal border border-white/10 rounded-xl p-1">
                    <button
                        v-for="opt in [
                            { key: 'today', label: 'Today' },
                            { key: '7d', label: '7 Days' },
                            { key: '30d', label: '30 Days' },
                            { key: 'all', label: 'All Time' },
                        ]"
                        :key="opt.key"
                        type="button"
                        @click="setPeriod(opt.key)"
                        :class="period === opt.key ? 'bg-red text-white shadow' : 'text-white/50 hover:text-white'"
                        class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition"
                    >
                        {{ opt.label }}
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-3 flex-1 justify-end">
                    <div class="relative flex-1 sm:flex-none">
                        <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-white/30 text-xs"></i>
                        <input
                            v-model="search"
                            type="text"
                            placeholder="Filter path, referrer, IP..."
                            class="bg-charcoal border border-white/10 rounded-xl pl-9 pr-4 py-2 text-sm w-full sm:w-64 text-white placeholder-white/30 focus:outline-none focus:border-red transition"
                        />
                    </div>

                    <select
                        v-model="device"
                        @change="applyFilters"
                        class="bg-charcoal border border-white/10 rounded-xl px-3.5 py-2 text-sm text-white focus:outline-none focus:border-red transition"
                    >
                        <option value="all">All Devices</option>
                        <option value="desktop">Desktop</option>
                        <option value="mobile">Mobile</option>
                        <option value="tablet">Tablet</option>
                        <option value="bot">Bots / Crawlers</option>
                    </select>

                    <label class="inline-flex items-center gap-2 px-3 py-2 rounded-xl bg-charcoal border border-white/10 text-xs font-semibold text-white/70 cursor-pointer select-none">
                        <input
                            v-model="includeBots"
                            @change="applyFilters"
                            type="checkbox"
                            class="rounded bg-charcoal-light border-white/20 text-red focus:ring-red"
                        />
                        Include Bots
                    </label>
                </div>
            </div>

            <!-- KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-6">
                <div class="bg-charcoal-light border border-white/5 rounded-3xl p-6">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-bold uppercase tracking-widest text-white/40">Views (Selected)</span>
                        <span class="w-9 h-9 rounded-xl bg-red/15 text-red flex items-center justify-center"><i class="fas fa-eye"></i></span>
                    </div>
                    <div class="text-3xl font-black">{{ summary.total_views ?? 0 }}</div>
                </div>

                <div class="bg-charcoal-light border border-white/5 rounded-3xl p-6">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-bold uppercase tracking-widest text-white/40">Views Today</span>
                        <span class="w-9 h-9 rounded-xl bg-emerald-500/15 text-emerald-400 flex items-center justify-center"><i class="fas fa-bolt"></i></span>
                    </div>
                    <div class="text-3xl font-black">{{ summary.today_views ?? 0 }}</div>
                </div>

                <div class="bg-charcoal-light border border-white/5 rounded-3xl p-6">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-bold uppercase tracking-widest text-white/40">Unique Visitors</span>
                        <span class="w-9 h-9 rounded-xl bg-sky-500/15 text-sky-400 flex items-center justify-center"><i class="fas fa-users"></i></span>
                    </div>
                    <div class="text-3xl font-black">{{ summary.unique_visitors ?? 0 }}</div>
                </div>

                <div class="bg-charcoal-light border border-white/5 rounded-3xl p-6">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-bold uppercase tracking-widest text-white/40">External Referrals</span>
                        <span class="w-9 h-9 rounded-xl bg-amber-500/15 text-amber-400 flex items-center justify-center"><i class="fas fa-share-nodes"></i></span>
                    </div>
                    <div class="text-3xl font-black">{{ summary.external_referrer_views ?? 0 }}</div>
                </div>
            </div>

            <!-- 14-Day Traffic Trend & Device Share -->
            <div class="grid lg:grid-cols-3 gap-6">
                <div class="lg:col-span-2 bg-charcoal-light border border-white/5 rounded-3xl p-6 space-y-5">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-lg font-bold">14-Day Traffic Trend</h3>
                            <p class="text-xs text-white/40">Daily page views across storefront routes</p>
                        </div>
                        <span class="text-xs text-white/40 font-semibold">Last 14 Days</span>
                    </div>

                    <div class="h-44 flex items-end gap-2 pt-4">
                        <div
                            v-for="day in dailyTrend"
                            :key="day.date"
                            class="flex-1 flex flex-col items-center gap-2 group"
                            :title="`${day.label}: ${day.views} views`"
                        >
                            <span class="text-[10px] font-bold text-white/50 opacity-0 group-hover:opacity-100 transition">
                                {{ day.views }}
                            </span>
                            <div class="w-full bg-charcoal rounded-t-lg h-32 flex items-end overflow-hidden border border-white/5">
                                <div
                                    class="w-full bg-gradient-to-t from-red to-orange-400 rounded-t-lg transition-all duration-300"
                                    :style="{ height: `${Math.max(day.views > 0 ? 6 : 2, Math.round((day.views / maxTrendViews) * 100))}%` }"
                                ></div>
                            </div>
                            <span class="text-[10px] font-semibold text-white/40 truncate max-w-full">{{ day.label }}</span>
                        </div>
                    </div>
                </div>

                <div class="bg-charcoal-light border border-white/5 rounded-3xl p-6 space-y-4">
                    <div>
                        <h3 class="text-lg font-bold">Device Breakdown</h3>
                        <p class="text-xs text-white/40">Visitor platforms in selected range</p>
                    </div>
                    <div class="space-y-3 pt-2">
                        <div
                            v-for="row in [
                                { key: 'desktop', label: 'Desktop', count: deviceBreakdown.desktop || 0, color: 'bg-sky-400' },
                                { key: 'mobile', label: 'Mobile', count: deviceBreakdown.mobile || 0, color: 'bg-emerald-400' },
                                { key: 'tablet', label: 'Tablet', count: deviceBreakdown.tablet || 0, color: 'bg-purple-400' },
                                { key: 'bot', label: 'Bots / Crawlers', count: deviceBreakdown.bot || 0, color: 'bg-amber-400' },
                            ]"
                            :key="row.key"
                            class="space-y-1"
                        >
                            <div class="flex items-center justify-between text-xs font-semibold">
                                <span class="text-white/75">{{ row.label }}</span>
                                <span class="text-white/50">{{ row.count }} ({{ Math.round((row.count / totalDevices) * 100) }}%)</span>
                            </div>
                            <div class="h-2 bg-charcoal rounded-full overflow-hidden">
                                <div
                                    :class="row.color"
                                    class="h-full rounded-full transition-all duration-300"
                                    :style="{ width: `${Math.round((row.count / totalDevices) * 100)}%` }"
                                ></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Top Pages & Top Referrers -->
            <div class="grid lg:grid-cols-2 gap-6">
                <div class="bg-charcoal-light border border-white/5 rounded-3xl overflow-hidden">
                    <div class="px-6 py-5 border-b border-white/5 flex items-center justify-between">
                        <h3 class="text-lg font-bold">Most Viewed Pages</h3>
                        <span class="text-xs text-white/40 font-semibold">Top 10</span>
                    </div>
                    <div class="divide-y divide-white/5">
                        <div v-for="p in topPages" :key="p.path" class="px-6 py-3.5 flex items-center justify-between gap-4 hover:bg-white/[0.03] transition">
                            <div class="min-w-0">
                                <a :href="p.path" target="_blank" rel="noopener" class="font-mono text-sm font-bold text-white hover:text-red transition truncate block">
                                    {{ p.path }}
                                </a>
                                <div v-if="p.route_name" class="text-[11px] text-white/40">{{ p.route_name }}</div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="text-sm font-black text-white">{{ p.views }} views</div>
                                <div class="text-[11px] text-white/40">{{ p.unique_visitors }} unique</div>
                            </div>
                        </div>
                        <div v-if="topPages.length === 0" class="px-6 py-12 text-center text-white/30 text-sm">
                            No page views recorded for this filter yet.
                        </div>
                    </div>
                </div>

                <div class="bg-charcoal-light border border-white/5 rounded-3xl overflow-hidden">
                    <div class="px-6 py-5 border-b border-white/5 flex items-center justify-between">
                        <h3 class="text-lg font-bold">Top Referrers</h3>
                        <span class="text-xs text-white/40 font-semibold">Traffic Sources</span>
                    </div>
                    <div class="divide-y divide-white/5">
                        <div v-for="r in topReferrers" :key="r.referrer_host" class="px-6 py-3.5 flex items-center justify-between gap-4 hover:bg-white/[0.03] transition">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="text-sm font-bold text-white truncate">{{ r.referrer_host }}</span>
                                    <span
                                        v-if="r.is_external"
                                        class="px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-300 text-[10px] font-bold uppercase"
                                    >
                                        External
                                    </span>
                                </div>
                                <div v-if="r.sample_referrer" class="text-[11px] text-white/40 truncate max-w-md">
                                    {{ r.sample_referrer }}
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="text-sm font-black text-white">{{ r.views }} hits</div>
                                <div class="text-[11px] text-white/40">{{ r.unique_visitors }} unique</div>
                            </div>
                        </div>
                        <div v-if="topReferrers.length === 0" class="px-6 py-12 text-center text-white/30 text-sm">
                            No referrer data recorded yet.
                        </div>
                    </div>
                </div>
            </div>

            <!-- Detailed Page Views Stream -->
            <div class="bg-charcoal-light border border-white/5 rounded-3xl overflow-hidden">
                <div class="px-6 py-5 border-b border-white/5 flex items-center justify-between">
                    <div>
                        <h3 class="text-lg font-bold">Recent Page Views Log</h3>
                        <p class="text-xs text-white/40">Every tracked hit including source referrer and device</p>
                    </div>
                    <span class="text-xs font-bold text-white/40">{{ views.total ?? 0 }} Total</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead>
                            <tr class="bg-white/5 text-[11px] uppercase tracking-widest text-white/40 font-bold">
                                <th class="px-6 py-4">Page</th>
                                <th class="px-6 py-4">Referrer</th>
                                <th class="px-6 py-4">Device</th>
                                <th class="px-6 py-4">Visitor / IP</th>
                                <th class="px-6 py-4 text-right">Time</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5 text-sm">
                            <tr v-for="v in (views.data || [])" :key="v.id" class="hover:bg-white/[0.03] transition">
                                <td class="px-6 py-3.5">
                                    <div class="font-mono font-bold text-white text-xs">{{ v.path }}</div>
                                    <div v-if="v.route_name" class="text-[11px] text-white/35">{{ v.route_name }}</div>
                                </td>
                                <td class="px-6 py-3.5 max-w-xs">
                                    <div class="font-semibold text-white/80 text-xs">{{ v.referrer_host }}</div>
                                    <div v-if="v.referrer" class="text-[11px] text-white/35 truncate" :title="v.referrer">{{ v.referrer }}</div>
                                </td>
                                <td class="px-6 py-3.5">
                                    <span :class="deviceBadge(v.device_type)" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase border">
                                        {{ v.device_type }}
                                    </span>
                                </td>
                                <td class="px-6 py-3.5">
                                    <div v-if="v.user_name" class="text-xs font-bold text-emerald-300">{{ v.user_name }}</div>
                                    <div class="font-mono text-xs text-white/50">{{ v.ip_address || '—' }}</div>
                                </td>
                                <td class="px-6 py-3.5 text-right text-xs text-white/40" :title="v.created_at_full">
                                    {{ v.created_at_human }}
                                </td>
                            </tr>
                            <tr v-if="!views.data || views.data.length === 0">
                                <td colspan="5" class="px-6 py-16 text-center text-white/30 font-semibold">
                                    No page view events recorded yet. Visit any public storefront page to populate analytics.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <AdminPagination :paginator="views" />
            </div>
        </div>
    </AdminLayout>
</template>
