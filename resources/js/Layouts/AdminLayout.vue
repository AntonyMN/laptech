<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { useTheme } from '@/composables/useTheme';

defineProps({
    title: String,
});

const page = usePage();
const sidebarOpen = ref(false);
const { isDark, initTheme, toggleTheme } = useTheme();

onMounted(() => {
    initTheme();
    document.body.classList.add('admin-theme-scope');
});

onBeforeUnmount(() => {
    document.body.classList.remove('admin-theme-scope');
});

const can = (permission) => !!page.props.auth?.can?.[permission];
const user = computed(() => page.props.auth?.user);
const role = computed(() => page.props.auth?.roles?.[0] || (user.value?.is_admin ? 'admin' : 'member'));
const initial = computed(() => (user.value?.name || 'A').charAt(0).toUpperCase());

const isCurrent = (patterns) => patterns.some((pattern) => route().current(pattern));

const navItemClass = (active) => active
    ? 'bg-brand-gradient text-white shadow-md shadow-red/20'
    : 'text-muted hover:text-ink hover:bg-surface-muted';
</script>

<template>
    <Head :title="(title || 'Admin') + ' - Admin Laptech'" />

    <div class="admin-shell min-h-screen bg-page text-ink font-sans flex flex-col lg:flex-row">
        <!-- Mobile top bar -->
        <div class="lg:hidden sticky top-0 z-40 glass-nav border-b border-line px-4 py-3 flex items-center justify-between gap-2">
            <Link :href="route('admin.dashboard')" class="flex items-center gap-2.5">
                <img
                    :src="$page.props.settings?.logo_url || '/images/logo.png'"
                    alt="Laptech"
                    class="h-8 w-auto"
                    :class="isDark ? 'logo-dark-mode' : ''"
                />
                <span class="text-xs font-black text-red uppercase tracking-widest">Admin</span>
            </Link>
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    @click="toggleTheme"
                    :aria-label="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
                    class="w-9 h-9 rounded-xl bg-surface-muted border border-line flex items-center justify-center text-ink hover:text-red transition"
                >
                    <i class="fas" :class="isDark ? 'fa-sun' : 'fa-moon'"></i>
                </button>
                <button
                    type="button"
                    @click="sidebarOpen = !sidebarOpen"
                    class="w-9 h-9 rounded-xl bg-surface-muted border border-line flex items-center justify-center text-ink"
                    aria-label="Toggle sidebar"
                >
                    <i class="fas" :class="sidebarOpen ? 'fa-times' : 'fa-bars'"></i>
                </button>
            </div>
        </div>

        <!-- Mobile backdrop -->
        <div
            v-if="sidebarOpen"
            @click="sidebarOpen = false"
            class="fixed inset-0 z-40 bg-black/60 backdrop-blur-xs lg:hidden"
        ></div>

        <!-- Static Sticky Sidebar (no internal scroll required on desktop) -->
        <aside
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
            class="fixed inset-y-0 left-0 z-50 w-60 bg-surface border-r border-line px-4 py-5 flex flex-col justify-between transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen shrink-0 shadow-sm lg:shadow-none"
        >
            <div class="space-y-4">
                <Link :href="route('welcome')" class="flex items-center gap-3 px-2 py-1 group">
                    <img
                        :src="$page.props.settings?.logo_url || '/images/logo.png'"
                        alt="Laptech Logo"
                        class="h-9 w-auto transition group-hover:scale-105 duration-300 shrink-0"
                        :class="isDark ? 'logo-dark-mode' : ''"
                    />
                    <div class="min-w-0">
                        <div class="text-xs font-black text-red uppercase tracking-[0.18em] leading-tight">Admin</div>
                        <div class="text-[10px] text-muted font-semibold truncate">Laptech Console</div>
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

                    <div v-if="can('manage users') || can('view audit') || can('manage settings')" class="pt-2.5 mt-2 border-t border-line">
                        <span class="px-3.5 text-[10px] font-black uppercase tracking-[0.18em] text-muted">System</span>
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

            <div class="pt-3 border-t border-line space-y-1">
                <a
                    :href="route('admin.mobile-app.download')"
                    class="w-full flex items-center gap-3 px-3.5 py-2 text-xs font-semibold text-emerald-600 dark:text-emerald-400 hover:bg-emerald-500/10 rounded-xl transition"
                >
                    <i class="fab fa-android w-4 text-center text-sm"></i>
                    <span>Download Admin APK</span>
                </a>
                <Link
                    :href="route('dashboard')"
                    class="w-full flex items-center gap-3 px-3.5 py-2 text-xs font-semibold text-muted hover:text-ink hover:bg-surface-muted rounded-xl transition"
                >
                    <i class="fas fa-user w-4 text-center text-[11px]"></i>
                    <span>My Account</span>
                </Link>
                <Link
                    :href="route('welcome')"
                    class="w-full flex items-center gap-3 px-3.5 py-2 text-xs font-semibold text-muted hover:text-ink hover:bg-surface-muted rounded-xl transition"
                >
                    <i class="fas fa-external-link-alt w-4 text-center text-[11px]"></i>
                    <span>View Storefront</span>
                </Link>
                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="w-full text-left flex items-center gap-3 px-3.5 py-2 text-xs font-bold text-red hover:bg-red/10 rounded-xl transition"
                >
                    <i class="fas fa-sign-out-alt w-4 text-center text-[11px]"></i>
                    <span>Logout</span>
                </Link>
            </div>
        </aside>

        <!-- Main Content -->
        <div class="flex-1 min-w-0 flex flex-col">
            <!-- Sticky Top Console Bar -->
            <header class="hidden lg:flex sticky top-0 z-30 glass-nav border-b border-line px-8 py-4 items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-heading font-black tracking-tight text-ink">{{ title }}</h1>
                    <div class="h-0.5 w-12 bg-brand-gradient mt-1.5 rounded-full"></div>
                </div>

                <div class="flex items-center gap-3 shrink-0">
                    <button
                        type="button"
                        @click="toggleTheme"
                        :title="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
                        :aria-label="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
                        class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-surface border border-line text-xs font-bold text-ink hover:border-red/40 hover:text-red transition shadow-xs"
                    >
                        <i class="fas" :class="isDark ? 'fa-sun text-amber-400' : 'fa-moon text-indigo-500'"></i>
                        <span>{{ isDark ? 'Light' : 'Dark' }}</span>
                    </button>

                    <div class="h-6 w-px bg-line"></div>

                    <div class="flex items-center gap-3">
                        <div class="text-right">
                            <div class="font-bold text-sm text-ink leading-tight">{{ user?.name }}</div>
                            <div class="text-[10px] text-red uppercase font-bold tracking-widest">{{ role }}</div>
                        </div>
                        <div class="w-10 h-10 bg-brand-gradient rounded-xl flex items-center justify-center font-black text-white text-sm shadow-sm shadow-red/20">
                            {{ initial }}
                        </div>
                    </div>
                </div>
            </header>

            <main class="flex-1 min-w-0 p-5 sm:p-6 lg:p-8 mesh-bg">
                <!-- Mobile Page Title -->
                <div class="lg:hidden mb-5">
                    <h1 class="text-2xl font-heading font-black tracking-tight text-ink">{{ title }}</h1>
                    <div class="h-0.5 w-12 bg-brand-gradient mt-1.5 rounded-full"></div>
                </div>

                <!-- Flash Messages -->
                <div v-if="$page.props.flash.success" class="mb-6 p-4 bg-emerald-500/10 border border-emerald-500/25 text-emerald-700 dark:text-emerald-300 rounded-2xl flex items-center gap-3 text-sm font-bold">
                    <i class="fas fa-check-circle text-lg"></i>
                    <span>{{ $page.props.flash.success }}</span>
                </div>
                <div v-if="$page.props.flash.error" class="mb-6 p-4 bg-red/10 border border-red/25 text-red-dark dark:text-red-light rounded-2xl flex items-center gap-3 text-sm font-bold">
                    <i class="fas fa-exclamation-circle text-lg"></i>
                    <span>{{ $page.props.flash.error }}</span>
                </div>

                <slot />
            </main>
        </div>
    </div>
</template>

<style scoped>
.font-heading {
    font-family: 'Montserrat', sans-serif;
}
</style>
