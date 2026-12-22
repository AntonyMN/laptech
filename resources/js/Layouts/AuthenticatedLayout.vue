<script setup>
import { computed, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useTheme } from '../composables/useTheme';

const sidebarOpen = ref(false);
const page = usePage();
const { isDark, initTheme, toggleTheme } = useTheme();

onMounted(initTheme);

const user = computed(() => page.props.auth?.user);
const initial = computed(() => (user.value?.name || 'U').charAt(0).toUpperCase());

const navItemClass = (active) => active
    ? 'bg-brand-gradient text-white shadow-md shadow-red/20'
    : 'text-muted hover:bg-surface-muted hover:text-ink';
</script>

<template>
    <div class="min-h-screen bg-page text-ink font-sans flex flex-col lg:flex-row">
        <!-- Mobile Top Bar -->
        <div class="lg:hidden sticky top-0 z-40 glass-nav border-b border-line px-4 py-3 flex items-center justify-between gap-2">
            <Link :href="route('welcome')" class="flex items-center gap-2.5">
                <img
                    :src="$page.props.settings?.logo_url || '/images/logo.png'"
                    alt="Laptech"
                    class="h-8 w-auto"
                    :class="isDark ? 'logo-dark-mode' : ''"
                />
                <span class="text-xs font-extrabold uppercase tracking-widest text-red">Account</span>
            </Link>
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    @click="toggleTheme"
                    :aria-label="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
                    class="w-9 h-9 rounded-xl bg-surface-muted border border-line flex items-center justify-center text-ink hover:text-red transition"
                >
                    <i class="fas" :class="isDark ? 'fa-sun text-amber-400' : 'fa-moon'"></i>
                </button>
                <button
                    type="button"
                    @click="sidebarOpen = !sidebarOpen"
                    class="w-9 h-9 rounded-xl bg-surface-muted border border-line flex items-center justify-center text-ink"
                    aria-label="Toggle navigation"
                >
                    <i class="fas" :class="sidebarOpen ? 'fa-times' : 'fa-bars'"></i>
                </button>
            </div>
        </div>

        <!-- Mobile Backdrop -->
        <div
            v-if="sidebarOpen"
            @click="sidebarOpen = false"
            class="fixed inset-0 z-40 bg-black/60 backdrop-blur-xs lg:hidden"
        ></div>

        <!-- Static Sticky Sidebar Navigation -->
        <aside
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
            class="fixed inset-y-0 left-0 z-50 w-60 bg-surface border-r border-line px-4 py-5 flex flex-col justify-between transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen shrink-0 shadow-sm lg:shadow-none"
        >
            <div class="space-y-5">
                <Link :href="route('welcome')" class="flex items-center gap-3 px-2 py-1 group">
                    <img
                        :src="$page.props.settings?.logo_url || '/images/logo.png'"
                        alt="Laptech"
                        class="h-9 w-auto transition group-hover:scale-105 duration-300"
                        :class="isDark ? 'logo-dark-mode' : ''"
                    />
                    <div class="min-w-0">
                        <div class="text-xs font-black text-red uppercase tracking-[0.18em] leading-tight">Account</div>
                        <div class="text-[10px] text-muted font-semibold truncate">Customer Portal</div>
                    </div>
                </Link>

                <nav class="space-y-1 text-[13px] font-semibold">
                    <Link
                        :href="route('dashboard')"
                        @click="sidebarOpen = false"
                        :class="navItemClass(route().current('dashboard') || route().current('orders.show'))"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition"
                    >
                        <i class="fas fa-th-large w-4 text-center text-xs"></i>
                        <span>Dashboard</span>
                    </Link>

                    <Link
                        :href="route('wishlist.index')"
                        @click="sidebarOpen = false"
                        :class="navItemClass(route().current('wishlist.index'))"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition"
                    >
                        <i class="far fa-heart w-4 text-center text-xs"></i>
                        <span>Wishlist</span>
                    </Link>

                    <Link
                        :href="route('profile.edit')"
                        @click="sidebarOpen = false"
                        :class="navItemClass(route().current('profile.edit'))"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl transition"
                    >
                        <i class="fas fa-user-cog w-4 text-center text-xs"></i>
                        <span>Profile &amp; Security</span>
                    </Link>

                    <div class="pt-2.5 mt-2 border-t border-line">
                        <span class="px-3.5 text-[10px] font-black uppercase tracking-[0.18em] text-muted">Storefront</span>
                    </div>

                    <Link
                        :href="route('products.index')"
                        @click="sidebarOpen = false"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl text-muted hover:bg-surface-muted hover:text-ink transition"
                    >
                        <i class="fas fa-shopping-bag w-4 text-center text-xs"></i>
                        <span>Shop Products</span>
                    </Link>

                    <Link
                        :href="route('services.index')"
                        @click="sidebarOpen = false"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl text-muted hover:bg-surface-muted hover:text-ink transition"
                    >
                        <i class="fas fa-tools w-4 text-center text-xs"></i>
                        <span>IT Services</span>
                    </Link>

                    <Link
                        :href="route('quotes.create')"
                        @click="sidebarOpen = false"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl text-muted hover:bg-surface-muted hover:text-ink transition"
                    >
                        <i class="fas fa-file-invoice-dollar w-4 text-center text-xs"></i>
                        <span>Request a Quote</span>
                    </Link>

                    <Link
                        :href="route('blog.index')"
                        @click="sidebarOpen = false"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl text-muted hover:bg-surface-muted hover:text-ink transition"
                    >
                        <i class="fas fa-feather w-4 text-center text-xs"></i>
                        <span>Laptech Journal</span>
                    </Link>

                    <Link
                        v-if="$page.props.auth?.user?.is_admin"
                        :href="route('admin.dashboard')"
                        @click="sidebarOpen = false"
                        class="flex items-center gap-3 px-3.5 py-2 rounded-xl text-red bg-red/10 hover:bg-red hover:text-white transition font-bold mt-2"
                    >
                        <i class="fas fa-user-shield w-4 text-center text-xs"></i>
                        <span>Admin Console</span>
                    </Link>
                </nav>
            </div>

            <div class="pt-3 border-t border-line space-y-1">
                <Link
                    :href="route('welcome')"
                    class="w-full flex items-center gap-3 px-3.5 py-2 text-xs font-semibold text-muted hover:text-ink hover:bg-surface-muted rounded-xl transition"
                >
                    <i class="fas fa-external-link-alt w-4 text-center text-[11px]"></i>
                    <span>Back to Store</span>
                </Link>
                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="w-full text-left flex items-center gap-3 px-3.5 py-2 text-xs font-bold text-red hover:bg-red/10 rounded-xl transition"
                >
                    <i class="fas fa-sign-out-alt w-4 text-center text-[11px]"></i>
                    <span>Log out</span>
                </Link>
            </div>
        </aside>

        <!-- Main Content Area -->
        <div class="flex-1 min-w-0 flex flex-col">
            <!-- Sticky Translucent Header -->
            <header class="hidden lg:flex sticky top-0 z-30 glass-nav border-b border-line px-8 py-4 items-center justify-between gap-4">
                <div>
                    <h2 class="text-2xl font-heading font-black tracking-tight text-ink">
                        <slot name="header" />
                    </h2>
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

                    <Link :href="route('profile.edit')" class="flex items-center gap-3 group">
                        <div class="text-right">
                            <span class="block text-sm font-bold text-ink group-hover:text-red transition">{{ user?.name }}</span>
                            <span class="block text-[10px] text-emerald-600 dark:text-emerald-400 font-bold uppercase tracking-widest">Active Member</span>
                        </div>
                        <div class="w-10 h-10 bg-brand-gradient rounded-xl flex items-center justify-center font-black text-white text-sm shadow-sm shadow-red/20">
                            {{ initial }}
                        </div>
                    </Link>
                </div>
            </header>

            <main class="flex-1 p-5 sm:p-6 lg:p-8 mesh-bg">
                <div class="lg:hidden mb-5">
                    <h2 class="text-2xl font-heading font-black tracking-tight text-ink">
                        <slot name="header" />
                    </h2>
                    <div class="h-0.5 w-12 bg-brand-gradient mt-1.5 rounded-full"></div>
                </div>

                <div class="max-w-6xl mx-auto">
                    <slot />
                </div>
            </main>
        </div>
    </div>
</template>
