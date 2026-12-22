<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Link } from '@inertiajs/vue3';



const props = defineProps({
    stats: Object,
    recent_orders: Array,
    analytics: {
        type: Object,
        default: () => ({}),
    },
    mobileApp: {
        type: Object,
        default: () => ({}),
    },
});
</script>

<template>
    <AdminLayout title="Dashboard">
        <!-- Stats Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-8 mb-12">
            <div class="bg-charcoal-light border border-white/5 p-8 rounded-[2rem] hover:border-red/50 transition">
                <div class="w-12 h-12 bg-red/20 text-red rounded-xl flex items-center justify-center mb-6">
                    <i class="fas fa-shopping-bag"></i>
                </div>
                <div class="text-4xl font-black mb-2">{{ stats.total_orders }}</div>
                <div class="text-white/40 text-sm font-bold uppercase tracking-widest">Total Orders</div>
            </div>
            <div class="bg-charcoal-light border border-white/5 p-8 rounded-[2rem] hover:border-red/50 transition">
                <div class="w-12 h-12 bg-red/20 text-red rounded-xl flex items-center justify-center mb-6">
                    <i class="fas fa-file-invoice-dollar"></i>
                </div>
                <div class="text-4xl font-black mb-2">{{ stats.total_quotes }}</div>
                <div class="text-white/40 text-sm font-bold uppercase tracking-widest">Quote Requests</div>
            </div>
            <div class="bg-charcoal-light border border-white/5 p-8 rounded-[2rem] hover:border-red/50 transition">
                <div class="w-12 h-12 bg-red/20 text-red rounded-xl flex items-center justify-center mb-6">
                    <i class="fas fa-box"></i>
                </div>
                <div class="text-4xl font-black mb-2">{{ stats.total_products }}</div>
                <div class="text-white/40 text-sm font-bold uppercase tracking-widest">Active Products</div>
            </div>
            <div class="bg-charcoal-light border border-white/5 p-8 rounded-[2rem] hover:border-red/50 transition">
                <div class="w-12 h-12 bg-red/20 text-red rounded-xl flex items-center justify-center mb-6">
                    <i class="fas fa-feather"></i>
                </div>
                <div class="text-4xl font-black mb-2">{{ stats.total_blog_posts }}</div>
                <div class="text-white/40 text-sm font-bold uppercase tracking-widest">Blog Posts</div>
            </div>
            <div class="bg-charcoal-light border border-white/5 p-8 rounded-[2rem] hover:border-red/50 transition">
                <div class="w-12 h-12 bg-red/20 text-red rounded-xl flex items-center justify-center mb-6">
                    <i class="fas fa-wallet"></i>
                </div>
                <div class="text-3xl font-black mb-2 font-heading">{{ $currency(stats.revenue) }}</div>
                <div class="text-white/40 text-sm font-bold uppercase tracking-widest">Total Revenue</div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="grid lg:grid-cols-2 gap-12">
            <section class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-10">
                <div class="flex items-center justify-between mb-8">
                    <h3 class="text-2xl font-heading font-black">Recent <span class="text-red">Orders</span></h3>
                    <Link :href="route('admin.orders.index')" class="text-red text-sm font-bold hover:underline">View All</Link>
                </div>
                <div class="space-y-4">
                    <div v-for="order in recent_orders" :key="order.id" class="flex items-center justify-between p-6 bg-white/5 rounded-2xl hover:bg-white/10 transition">
                        <div class="flex items-center gap-4">
                            <div class="w-10 h-10 bg-red/20 rounded-lg flex items-center justify-center text-red">
                                <i class="fas fa-shopping-cart"></i>
                            </div>
                            <div>
                                <div class="font-bold">#{{ order.id.toString().slice(-6) }}</div>
                                <div class="text-xs text-white/40">{{ order.shipping_address.name }}</div>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="font-black text-red font-heading">{{ $currency(order.total) }}</div>
                            <div class="text-[10px] uppercase font-bold tracking-widest px-2 py-1 bg-white/10 rounded-full inline-block mt-1">
                                {{ order.status }}
                            </div>
                        </div>
                    </div>
                    <div v-if="recent_orders.length === 0" class="text-center py-12 text-white/20 font-bold">No orders yet</div>
                </div>
            </section>

            <section class="bg-charcoal-light border border-white/5 rounded-[2.5rem] p-10">
                <div class="flex items-center justify-between mb-6">
                    <div>
                        <h3 class="text-2xl font-heading font-black">Platform <span class="text-red">Insights</span></h3>
                        <p class="text-xs text-white/40 mt-1">Last 7 days storefront traffic &amp; top referrers</p>
                    </div>
                    <Link :href="route('admin.analytics.index')" class="text-red text-sm font-bold hover:underline flex items-center gap-1.5">
                        Full Analytics <i class="fas fa-arrow-right text-xs"></i>
                    </Link>
                </div>

                <div class="grid grid-cols-3 gap-3 mb-6">
                    <div class="bg-charcoal border border-white/5 rounded-2xl p-4">
                        <div class="text-[10px] font-bold uppercase tracking-widest text-white/40">Today Views</div>
                        <div class="text-2xl font-black mt-1">{{ analytics.today_views ?? 0 }}</div>
                    </div>
                    <div class="bg-charcoal border border-white/5 rounded-2xl p-4">
                        <div class="text-[10px] font-bold uppercase tracking-widest text-white/40">7-Day Views</div>
                        <div class="text-2xl font-black mt-1">{{ analytics.views_7d ?? 0 }}</div>
                    </div>
                    <div class="bg-charcoal border border-white/5 rounded-2xl p-4">
                        <div class="text-[10px] font-bold uppercase tracking-widest text-white/40">Unique Visitors</div>
                        <div class="text-2xl font-black mt-1">{{ analytics.unique_7d ?? 0 }}</div>
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 gap-4">
                    <div class="bg-white/5 rounded-2xl p-4 space-y-2.5">
                        <div class="text-[11px] font-bold uppercase tracking-widest text-white/40">Top Pages</div>
                        <div v-for="p in (analytics.top_pages || [])" :key="p.path" class="flex items-center justify-between text-xs gap-2">
                            <span class="font-mono text-white/80 truncate">{{ p.path }}</span>
                            <span class="font-bold text-red shrink-0">{{ p.views }}</span>
                        </div>
                        <div v-if="!analytics.top_pages || analytics.top_pages.length === 0" class="text-xs text-white/30">No views recorded yet.</div>
                    </div>

                    <div class="bg-white/5 rounded-2xl p-4 space-y-2.5">
                        <div class="text-[11px] font-bold uppercase tracking-widest text-white/40">Top Referrers</div>
                        <div v-for="r in (analytics.top_referrers || [])" :key="r.referrer_host" class="flex items-center justify-between text-xs gap-2">
                            <span class="text-white/80 truncate">{{ r.referrer_host }}</span>
                            <span class="font-bold text-emerald-400 shrink-0">{{ r.views }}</span>
                        </div>
                        <div v-if="!analytics.top_referrers || analytics.top_referrers.length === 0" class="text-xs text-white/30">No referrers recorded yet.</div>
                    </div>
                </div>

                <!-- Admin Android APK quick banner -->
                <div class="mt-5 pt-5 border-t border-white/10 flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <span class="w-10 h-10 rounded-xl bg-emerald-500/15 text-emerald-400 flex items-center justify-center shrink-0">
                            <i class="fab fa-android text-lg"></i>
                        </span>
                        <div>
                            <div class="text-sm font-bold">Laptech Admin Android App</div>
                            <div class="text-xs text-white/45">
                                {{ mobileApp.available ? `${mobileApp.filename} · ${mobileApp.size_mb} MB` : 'Direct APK package' }}
                            </div>
                        </div>
                    </div>
                    <a
                        :href="route('admin.mobile-app.download')"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition shadow-sm"
                    >
                        <i class="fas fa-download"></i>
                        Download APK
                    </a>
                </div>
            </section>
        </div>
    </AdminLayout>
</template>
