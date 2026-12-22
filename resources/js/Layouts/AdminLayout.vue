<script setup>
import { computed, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';

defineProps({
    title: String,
});

const page = usePage();
const sidebarOpen = ref(false);

const can = (permission) => !!page.props.auth?.can?.[permission];
const user = computed(() => page.props.auth?.user);
const role = computed(() => page.props.auth?.roles?.[0] || (user.value?.is_admin ? 'admin' : 'member'));
const initial = computed(() => (user.value?.name || 'A').charAt(0).toUpperCase());

const isCurrent = (patterns) => patterns.some((pattern) => route().current(pattern));

const navItemClass = (active) => active
    ? 'bg-red text-white shadow-md shadow-red/20'
    : 'text-white/55 hover:text-white hover:bg-white/5';
</script>

<template>
    <Head :title="(title || 'Admin') + ' - Admin Laptech'" />

    <div class="min-h-screen bg-charcoal text-white font-sans flex flex-col lg:flex-row">
        <!-- Mobile top bar -->
        <div class="lg:hidden sticky top-0 z-40 bg-charcoal-dark/95 backdrop-blur border-b border-white/5 px-4 py-3 flex items-center justify-between">
            <Link :href="route('admin.dashboard')" class="flex items-center gap-2.5">
                <img :src="$page.props.settings?.logo_url || '/images/logo.png'" alt="Laptech" class="h-8 w-auto p-1 rounded-lg bg-white" />
                <span class="text-xs font-black text-red uppercase tracking-widest">Admin</span>
            </Link>
            <button
                type="button"
                @click="sidebarOpen = !sidebarOpen"
                class="w-9 h-9 rounded-xl bg-white/5 hover:bg-white/10 flex items-center justify-center text-white"
                aria-label="Toggle sidebar"
            >
                <i class="fas" :class="sidebarOpen ? 'fa-times' : 'fa-bars'"></i>
            </button>
        </div>

        <!-- Mobile backdrop -->
        <div
            v-if="sidebarOpen"
            @click="sidebarOpen = false"
            class="fixed inset-0 z-40 bg-black/70 lg:hidden"
        ></div>

        <!-- Static Sticky Sidebar (no internal scroll required on desktop) -->
        <aside
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
            class="fixed inset-y-0 left-0 z-50 w-60 bg-charcoal-dark border-r border-white/5 px-4 py-5 flex flex-col justify-between transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen shrink-0"
        >
            <div class="space-y-4">
                <Link :href="route('welcome')" class="flex items-center gap-3 px-2 py-1 group">
                    <img
                        :src="$page.props.settings?.logo_url || '/images/logo.png'"
                        alt="Laptech Logo"
                        class="h-9 w-auto p-1.5 rounded-lg bg-white transition group-hover:scale-105 duration-300 shrink-0"
                    />
                    <div class="min-w-0">
                        <div class="text-xs font-black text-red uppercase tracking-[0.18em] leading-tight">Admin</div>
                        <div class="text-[10px] text-white/35 font-semibold truncate">Laptech Console</div>
                    </div>
                </Link>

                <nav class="space-y-1 text-[13px] font-semibold">
                    <Link
                        :href="route('admin.dashboard')"
                        @click="sidebarOpen = false"
                        :class="navItemClass(isCurrent(['admin.dashboard']))"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition"
                    >
                        <i class="fas fa-th-large w-4 text-center text-xs"></i>
                        <span>Dashboard</span>
                    </Link>

                    <Link
                        v-if="can('manage products') || can('manage categories')"
                        :href="can('manage products') ? route('admin.products.index') : route('admin.categories.index')"
                        @click="sidebarOpen = false"
                        :class="navItemClass(isCurrent(['admin.products.*', 'admin.categories.*']))"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition"
                    >
                        <i class="fas fa-box w-4 text-center text-xs"></i>
                        <span>Products</span>
                    </Link>

                    <Link
                        v-if="can('manage services')"
                        :href="route('admin.services.index')"
                        @click="sidebarOpen = false"
                        :class="navItemClass(isCurrent(['admin.services.*', 'admin.service-categories.*']))"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition"
                    >
                        <i class="fas fa-tools w-4 text-center text-xs"></i>
                        <span>Services</span>
                    </Link>

                    <Link
                        v-if="can('manage blog')"
                        :href="route('admin.blog-posts.index')"
                        @click="sidebarOpen = false"
                        :class="navItemClass(isCurrent(['admin.blog-posts.*', 'admin.blog-categories.*']))"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition"
                    >
                        <i class="fas fa-feather w-4 text-center text-xs"></i>
                        <span>Blog</span>
                    </Link>

                    <Link
                        v-if="can('manage orders')"
                        :href="route('admin.orders.index')"
                        @click="sidebarOpen = false"
                        :class="navItemClass(isCurrent(['admin.orders.*']))"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition"
                    >
                        <i class="fas fa-shopping-bag w-4 text-center text-xs"></i>
                        <span>Orders</span>
                    </Link>

                    <Link
                        v-if="can('manage quotes')"
                        :href="route('admin.quotes.index')"
                        @click="sidebarOpen = false"
                        :class="navItemClass(isCurrent(['admin.quotes.*']))"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition"
                    >
                        <i class="fas fa-file-invoice-dollar w-4 text-center text-xs"></i>
                        <span>Quotes</span>
                    </Link>

                    <Link
                        :href="route('admin.analytics.index')"
                        @click="sidebarOpen = false"
                        :class="navItemClass(isCurrent(['admin.analytics.*']))"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition"
                    >
                        <i class="fas fa-chart-line w-4 text-center text-xs"></i>
                        <span>Page Views</span>
                    </Link>

                    <div v-if="can('manage users') || can('view audit') || can('manage settings')" class="pt-2.5 mt-2 border-t border-white/5">
                        <span class="px-3.5 text-[10px] font-black uppercase tracking-[0.18em] text-white/25">System</span>
                    </div>

                    <Link
                        v-if="can('manage users') || can('view audit')"
                        :href="can('manage users') ? route('admin.users.index') : route('admin.audit.index')"
                        @click="sidebarOpen = false"
                        :class="navItemClass(isCurrent(['admin.users.*', 'admin.audit.*']))"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition"
                    >
                        <i class="fas fa-users-cog w-4 text-center text-xs"></i>
                        <span>Users &amp; Audit</span>
                    </Link>

                    <Link
                        v-if="can('manage settings')"
                        :href="route('admin.settings.index')"
                        @click="sidebarOpen = false"
                        :class="navItemClass(isCurrent(['admin.settings.*']))"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition"
                    >
                        <i class="fas fa-sliders-h w-4 text-center text-xs"></i>
                        <span>Settings</span>
                    </Link>
                </nav>
            </div>

            <div class="pt-3 border-t border-white/5 space-y-1">
                <Link
                    :href="route('welcome')"
                    class="w-full flex items-center gap-3 px-3.5 py-2 text-xs font-semibold text-white/50 hover:text-white hover:bg-white/5 rounded-xl transition"
                >
                    <i class="fas fa-external-link-alt w-4 text-center text-[11px]"></i>
                    <span>View Storefront</span>
                </Link>
                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="w-full text-left flex items-center gap-3 px-3.5 py-2 text-xs font-bold text-red-400 hover:bg-red-400/10 rounded-xl transition"
                >
                    <i class="fas fa-sign-out-alt w-4 text-center text-[11px]"></i>
                    <span>Logout</span>
                </Link>
            </div>
        </aside>

        <!-- Main Content -->
        <main class="flex-1 min-w-0 p-6 lg:p-10">
            <header class="flex items-center justify-between gap-4 mb-8">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-heading font-black">{{ title }}</h1>
                    <div class="h-1 w-16 bg-red mt-2.5"></div>
                </div>
                <div class="flex items-center gap-3 shrink-0">
                    <div class="text-right hidden sm:block">
                        <div class="font-bold text-sm">{{ user?.name }}</div>
                        <div class="text-[11px] text-red uppercase font-bold tracking-widest">{{ role }}</div>
                    </div>
                    <div class="w-10 h-10 bg-red rounded-xl flex items-center justify-center font-black text-white text-sm">{{ initial }}</div>
                </div>
            </header>

            <!-- Flash Messages -->
            <div v-if="$page.props.flash.success" class="mb-6 p-4 bg-green-500/10 border border-green-500/20 text-green-400 rounded-2xl flex items-center gap-3 text-sm font-bold">
                <i class="fas fa-check-circle text-lg"></i>
                <span>{{ $page.props.flash.success }}</span>
            </div>
            <div v-if="$page.props.flash.error" class="mb-6 p-4 bg-red-500/10 border border-red-500/20 text-red-400 rounded-2xl flex items-center gap-3 text-sm font-bold">
                <i class="fas fa-exclamation-circle text-lg"></i>
                <span>{{ $page.props.flash.error }}</span>
            </div>

            <slot />
        </main>
    </div>
</template>

<style scoped>
.font-heading {
    font-family: 'Montserrat', sans-serif;
}
</style>
