<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useCartStore } from '../Stores/cart';
import { useTheme } from '../composables/useTheme';
import CartSidebar from './CartSidebar.vue';
import WhatsAppFAB from './WhatsAppFAB.vue';

const cart = useCartStore();
const page = usePage();
const { isDark, initTheme, toggleTheme } = useTheme();
onMounted(initTheme);
const isMobileMenuOpen = ref(false);
const searchQuery = ref('');
const selectedCategory = ref('');

const props = defineProps({
    canLogin: {
        type: Boolean,
        default: () => usePage().props.canLogin
    },
    canRegister: {
        type: Boolean,
        default: () => usePage().props.canRegister
    },
});

const categories = computed(() => page.props.navCategories || []);
const serviceCategories = computed(() => page.props.navServiceCategories || []);
const blogCategories = computed(() => page.props.navBlogCategories || []);

const activeDropdown = ref(null);
const mobileSection = ref(null);
const navContainerRef = ref(null);

const openMenu = (name) => {
    activeDropdown.value = name;
};

const toggleMenu = (name) => {
    activeDropdown.value = activeDropdown.value === name ? null : name;
};

const closeMenus = () => {
    activeDropdown.value = null;
};

const toggleMobileSection = (name) => {
    mobileSection.value = mobileSection.value === name ? null : name;
};

const handleDocumentClick = (e) => {
    if (navContainerRef.value && !navContainerRef.value.contains(e.target)) {
        closeMenus();
    }
};

const handleEscapeKey = (e) => {
    if (e.key === 'Escape') {
        closeMenus();
    }
};

onMounted(() => {
    document.addEventListener('click', handleDocumentClick);
    document.addEventListener('keydown', handleEscapeKey);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleDocumentClick);
    document.removeEventListener('keydown', handleEscapeKey);
});

const toggleMobileMenu = () => {
    isMobileMenuOpen.value = !isMobileMenuOpen.value;
};

const submitSearch = () => {
    const params = {};
    if (searchQuery.value.trim()) {
        params.search = searchQuery.value;
    }
    const matchedCat = selectedCategory.value
        ? categories.value.find((c) => c.id == selectedCategory.value)
        : null;
    const targetUrl = matchedCat
        ? route('products.category', matchedCat.slug)
        : route('products.index');

    router.get(targetUrl, params);
    isMobileMenuOpen.value = false;
};

const filterByCategory = (id) => {
    selectedCategory.value = id;
    submitSearch();
};

// Sync search bar filters and close open menus when URL / Page changes
watch(() => page.url, (newUrl) => {
    closeMenus();
    isMobileMenuOpen.value = false;
    if (typeof window !== 'undefined') {
        const urlObj = new URL(newUrl, window.location.origin);
        searchQuery.value = urlObj.searchParams.get('search') || '';
        selectedCategory.value = urlObj.searchParams.get('category') || '';
    }
}, { immediate: true });

const phone = '+254 722 964566';
const whatsapp = 'https://wa.me/254722964566';
</script>

<template>
    <CartSidebar />
    <WhatsAppFAB />

    <!-- Flash Notifications -->
    <div v-if="page.props.flash?.success" class="fixed top-24 right-6 z-[60] p-4 bg-white border border-emerald-200 text-emerald-700 rounded-xl shadow-xl flex items-center gap-3 animate-in slide-in-from-right duration-500">
        <i class="fas fa-check-circle text-emerald-500"></i>
        <span class="font-semibold text-sm">{{ page.props.flash.success }}</span>
    </div>
    <div v-if="page.props.flash?.error" class="fixed top-24 right-6 z-[60] p-4 bg-white border border-red/30 text-red-dark rounded-xl shadow-xl flex items-center gap-3 animate-in slide-in-from-right duration-500">
        <i class="fas fa-exclamation-circle text-red"></i>
        <span class="font-semibold text-sm">{{ page.props.flash.error }}</span>
    </div>

    <header class="sticky top-0 z-50">
        <!-- Tier 1: Utility bar -->
        <div class="hidden md:block bg-charcoal text-white/80 text-xs">
            <div class="max-w-7xl mx-auto px-6 h-9 flex items-center justify-between">
                <div class="flex items-center gap-6">
                    <a :href="`tel:${phone.replace(/\s/g, '')}`" class="flex items-center gap-2 hover:text-white transition">
                        <i class="fas fa-phone-alt text-red"></i> {{ phone }}
                    </a>
                    <a :href="whatsapp" target="_blank" rel="noopener" class="flex items-center gap-2 hover:text-white transition">
                        <i class="fab fa-whatsapp text-green-400"></i> WhatsApp
                    </a>
                    <span class="flex items-center gap-2">
                        <i class="far fa-clock text-white/40"></i> Mon–Sat 9am–7pm
                    </span>
                </div>
                <div class="flex items-center gap-2 font-semibold text-white">
                    <i class="fas fa-truck text-red"></i> Free delivery within Nairobi
                </div>
            </div>
        </div>

        <!-- Tier 2: Main bar -->
        <div class="glass-nav border-b border-line">
            <div class="max-w-7xl mx-auto px-6 h-16 flex items-center gap-4">
                <!-- Logo -->
                <Link :href="route('welcome')" class="flex items-center shrink-0 group">
                    <img :src="$page.props.settings?.logo_url || '/images/logo.png'" alt="Laptech" class="h-10 w-auto transition group-hover:scale-105 duration-300" :class="isDark ? 'logo-dark-mode' : ''">
                </Link>

                <!-- Search -->
                <div class="hidden md:flex flex-1 max-w-2xl mx-auto">
                    <div class="flex w-full items-center bg-surface-muted border border-line rounded-full overflow-hidden focus-within:border-red transition">
                        
                        <!-- Categories Dropdown inside Search -->
                        <div class="relative shrink-0 border-r border-line bg-surface/50">
                            <select
                                v-model="selectedCategory"
                                @change="submitSearch"
                                class="bg-transparent border-none text-xs font-semibold text-muted focus:ring-0 pl-4 pr-9 py-2.5 cursor-pointer appearance-none outline-none"
                            >
                                <option value="">All Categories</option>
                                <option
                                    v-for="cat in categories"
                                    :key="cat.id"
                                    :value="cat.id"
                                >
                                    {{ cat.name }}
                                </option>
                            </select>
                            <i class="fas fa-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-muted text-[10px] pointer-events-none"></i>
                        </div>

                        <i class="fas fa-search ml-4 text-muted text-sm"></i>
                        <input
                            v-model="searchQuery"
                            @keyup.enter="submitSearch"
                            type="text"
                            placeholder="Search laptops, accessories, services…"
                            class="flex-1 bg-transparent border-none focus:ring-0 px-3 py-2 text-sm text-ink placeholder:text-muted"
                        />
                        <button @click="submitSearch" class="bg-red hover:bg-red-dark text-white text-sm font-bold px-5 py-2.5 transition">
                            Search
                        </button>
                    </div>
                </div>

                <!-- Actions -->
                <div class="flex items-center gap-1 sm:gap-2 ml-auto">
                    <button @click="toggleTheme" :title="isDark ? 'Switch to light mode' : 'Switch to dark mode'" :aria-label="isDark ? 'Switch to light mode' : 'Switch to dark mode'" class="w-10 h-10 flex items-center justify-center text-ink hover:text-red rounded-full hover:bg-surface-muted transition">
                        <i class="fas" :class="isDark ? 'fa-sun' : 'fa-moon'"></i>
                    </button>

                    <Link v-if="page.props.auth?.user" :href="route('wishlist.index')" class="hidden sm:flex w-10 h-10 items-center justify-center text-ink hover:text-red rounded-full hover:bg-surface-muted transition" title="Wishlist">
                        <i class="far fa-heart text-lg"></i>
                    </Link>

                    <button @click="cart.toggleCart" class="relative w-10 h-10 flex items-center justify-center text-ink hover:text-red rounded-full hover:bg-surface-muted transition" title="Cart">
                        <i class="fas fa-shopping-cart text-lg"></i>
                        <span v-if="cart.totalItems > 0" class="absolute top-0 right-0 bg-red text-white text-[10px] h-[18px] min-w-[18px] px-1 rounded-full flex items-center justify-center font-bold">
                            {{ cart.totalItems }}
                        </span>
                    </button>

                    <div v-if="canLogin" class="hidden sm:block ml-1">
                        <Link v-if="page.props.auth?.user" :href="route('dashboard')" class="flex items-center gap-2 bg-red hover:bg-red-dark text-white px-4 py-2 rounded-full text-sm font-bold transition">
                            <i class="fas fa-user-circle"></i> Account
                        </Link>
                        <template v-else>
                            <Link :href="route('login')" class="text-sm font-bold text-ink hover:text-red transition">Log in</Link>
                            <Link v-if="canRegister" :href="route('register')" class="ml-3 bg-red hover:bg-red-dark text-white px-4 py-2 rounded-full text-sm font-bold transition">
                                Register
                            </Link>
                        </template>
                    </div>

                    <button @click="toggleMobileMenu" class="md:hidden w-10 h-10 flex items-center justify-center text-ink text-xl">
                        <i class="fas" :class="isMobileMenuOpen ? 'fa-times' : 'fa-bars'"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- Tier 3: Category nav with dropdowns -->
        <div ref="navContainerRef" class="hidden md:block glass-nav border-b border-line relative z-40">
            <div class="max-w-7xl mx-auto px-6 h-11 flex items-center gap-1 text-sm font-semibold">
                <!-- Products Dropdown -->
                <div
                    class="relative"
                    @mouseenter="openMenu('products')"
                    @mouseleave="closeMenus"
                >
                    <div class="flex items-center">
                        <Link
                            :href="route('products.index')"
                            class="flex items-center gap-2 px-3 py-2 rounded-l-lg text-ink hover:text-red hover:bg-surface-muted transition whitespace-nowrap"
                        >
                            <i class="fas fa-th-large text-red"></i>
                            Products
                        </Link>
                        <button
                            v-if="categories.length > 0"
                            type="button"
                            @click.stop="toggleMenu('products')"
                            :aria-expanded="activeDropdown === 'products'"
                            aria-label="Toggle product categories"
                            class="px-2 py-2 rounded-r-lg text-muted hover:text-red hover:bg-surface-muted transition"
                        >
                            <i class="fas fa-chevron-down text-[10px] transition-transform duration-200" :class="{ 'rotate-180 text-red': activeDropdown === 'products' }"></i>
                        </button>
                    </div>

                    <div
                        v-if="activeDropdown === 'products' && categories.length > 0"
                        class="absolute left-0 top-full pt-1.5 z-50 w-64"
                    >
                        <div class="bg-surface border border-line rounded-2xl shadow-xl py-2 overflow-hidden">
                            <Link
                                :href="route('products.index')"
                                @click="closeMenus"
                                class="flex items-center justify-between px-4 py-2.5 text-xs font-bold uppercase tracking-wider text-red hover:bg-surface-muted transition border-b border-line mb-1"
                            >
                                <span>All Products</span>
                                <i class="fas fa-arrow-right text-[10px]"></i>
                            </Link>
                            <div class="max-h-72 overflow-y-auto py-0.5">
                                <Link
                                    v-for="cat in categories"
                                    :key="cat.id"
                                    :href="route('products.category', cat.slug)"
                                    @click="closeMenus"
                                    class="flex items-center justify-between px-4 py-2 text-sm text-ink hover:text-red hover:bg-surface-muted transition"
                                >
                                    <span class="truncate pr-2">{{ cat.name }}</span>
                                    <span v-if="cat.active_products_count !== undefined" class="text-[11px] font-bold text-muted bg-surface-muted border border-line px-2 py-0.5 rounded-full">
                                        {{ cat.active_products_count }}
                                    </span>
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>

                <span class="mx-1 h-4 w-px bg-line"></span>

                <!-- Services Dropdown -->
                <div
                    class="relative"
                    @mouseenter="openMenu('services')"
                    @mouseleave="closeMenus"
                >
                    <div class="flex items-center">
                        <Link
                            :href="route('services.index')"
                            class="px-3 py-2 rounded-l-lg text-muted hover:text-red hover:bg-surface-muted transition whitespace-nowrap"
                        >
                            Services
                        </Link>
                        <button
                            v-if="serviceCategories.length > 0"
                            type="button"
                            @click.stop="toggleMenu('services')"
                            :aria-expanded="activeDropdown === 'services'"
                            aria-label="Toggle service categories"
                            class="px-2 py-2 rounded-r-lg text-muted hover:text-red hover:bg-surface-muted transition"
                        >
                            <i class="fas fa-chevron-down text-[10px] transition-transform duration-200" :class="{ 'rotate-180 text-red': activeDropdown === 'services' }"></i>
                        </button>
                    </div>

                    <div
                        v-if="activeDropdown === 'services' && serviceCategories.length > 0"
                        class="absolute left-0 top-full pt-1.5 z-50 w-64"
                    >
                        <div class="bg-surface border border-line rounded-2xl shadow-xl py-2 overflow-hidden">
                            <Link
                                :href="route('services.index')"
                                @click="closeMenus"
                                class="flex items-center justify-between px-4 py-2.5 text-xs font-bold uppercase tracking-wider text-red hover:bg-surface-muted transition border-b border-line mb-1"
                            >
                                <span>All Services</span>
                                <i class="fas fa-arrow-right text-[10px]"></i>
                            </Link>
                            <div class="max-h-72 overflow-y-auto py-0.5">
                                <Link
                                    v-for="cat in serviceCategories"
                                    :key="cat.id"
                                    :href="route('services.index', { category: cat.id })"
                                    @click="closeMenus"
                                    class="flex items-center justify-between px-4 py-2 text-sm text-ink hover:text-red hover:bg-surface-muted transition"
                                >
                                    <span class="truncate pr-2">{{ cat.name }}</span>
                                    <span v-if="cat.services_count !== undefined" class="text-[11px] font-bold text-muted bg-surface-muted border border-line px-2 py-0.5 rounded-full">
                                        {{ cat.services_count }}
                                    </span>
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Blog Dropdown -->
                <div
                    class="relative"
                    @mouseenter="openMenu('blog')"
                    @mouseleave="closeMenus"
                >
                    <div class="flex items-center">
                        <Link
                            :href="route('blog.index')"
                            class="px-3 py-2 rounded-l-lg text-muted hover:text-red hover:bg-surface-muted transition whitespace-nowrap"
                        >
                            Blog
                        </Link>
                        <button
                            v-if="blogCategories.length > 0"
                            type="button"
                            @click.stop="toggleMenu('blog')"
                            :aria-expanded="activeDropdown === 'blog'"
                            aria-label="Toggle blog categories"
                            class="px-2 py-2 rounded-r-lg text-muted hover:text-red hover:bg-surface-muted transition"
                        >
                            <i class="fas fa-chevron-down text-[10px] transition-transform duration-200" :class="{ 'rotate-180 text-red': activeDropdown === 'blog' }"></i>
                        </button>
                    </div>

                    <div
                        v-if="activeDropdown === 'blog' && blogCategories.length > 0"
                        class="absolute left-0 top-full pt-1.5 z-50 w-60"
                    >
                        <div class="bg-surface border border-line rounded-2xl shadow-xl py-2 overflow-hidden">
                            <Link
                                :href="route('blog.index')"
                                @click="closeMenus"
                                class="flex items-center justify-between px-4 py-2.5 text-xs font-bold uppercase tracking-wider text-red hover:bg-surface-muted transition border-b border-line mb-1"
                            >
                                <span>All Articles</span>
                                <i class="fas fa-arrow-right text-[10px]"></i>
                            </Link>
                            <div class="max-h-72 overflow-y-auto py-0.5">
                                <Link
                                    v-for="cat in blogCategories"
                                    :key="cat.id"
                                    :href="route('blog.index', { category: cat.slug })"
                                    @click="closeMenus"
                                    class="flex items-center justify-between px-4 py-2 text-sm text-ink hover:text-red hover:bg-surface-muted transition"
                                >
                                    <span class="truncate pr-2">{{ cat.name }}</span>
                                    <span v-if="cat.posts_count !== undefined" class="text-[11px] font-bold text-muted bg-surface-muted border border-line px-2 py-0.5 rounded-full">
                                        {{ cat.posts_count }}
                                    </span>
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>

                <Link :href="route('compare.index')" class="px-3 py-2 rounded-lg text-muted hover:text-red hover:bg-surface-muted transition whitespace-nowrap">Compare</Link>
                <Link :href="route('quotes.create')" class="ml-auto px-4 py-2 rounded-lg text-red hover:bg-red/10 font-bold transition whitespace-nowrap">
                    Request a Quote <i class="fas fa-arrow-right ml-1 text-xs"></i>
                </Link>
            </div>
        </div>

        <!-- Mobile drawer -->
        <div v-if="isMobileMenuOpen" class="md:hidden bg-surface border-b border-line shadow-lg animate-in slide-in-from-top duration-300 max-h-[82vh] overflow-y-auto">
            <div class="p-5 space-y-5">
                <!-- Search -->
                <div class="flex items-center bg-surface-muted border border-line rounded-full overflow-hidden">
                    <i class="fas fa-search ml-4 text-muted text-sm"></i>
                    <input
                        v-model="searchQuery"
                        @keyup.enter="submitSearch"
                        type="text"
                        placeholder="Search products…"
                        class="flex-1 bg-transparent border-none focus:ring-0 px-3 py-2 text-sm text-ink placeholder:text-muted"
                    />
                    <button @click="submitSearch" class="bg-red text-white text-sm font-bold px-5 py-2.5">Go</button>
                </div>

                <div class="flex flex-col gap-1 text-sm font-semibold">
                    <!-- Mobile Products Accordion -->
                    <div class="border-b border-line/60 pb-1">
                        <div class="flex items-center justify-between">
                            <Link :href="route('products.index')" @click="isMobileMenuOpen = false" class="py-2 text-ink hover:text-red transition">All Products</Link>
                            <button
                                v-if="categories.length > 0"
                                type="button"
                                @click="toggleMobileSection('products')"
                                class="p-2 text-muted hover:text-red transition"
                            >
                                <i class="fas fa-chevron-down text-xs transition-transform" :class="{ 'rotate-180 text-red': mobileSection === 'products' }"></i>
                            </button>
                        </div>
                        <div v-if="mobileSection === 'products'" class="pl-3 pb-2 space-y-1">
                            <Link
                                v-for="cat in categories"
                                :key="cat.id"
                                :href="route('products.category', cat.slug)"
                                @click="isMobileMenuOpen = false"
                                class="flex items-center justify-between py-1.5 text-muted hover:text-red transition"
                            >
                                <span>{{ cat.name }}</span>
                                <span v-if="cat.active_products_count !== undefined" class="text-[11px]">({{ cat.active_products_count }})</span>
                            </Link>
                        </div>
                    </div>

                    <!-- Mobile Services Accordion -->
                    <div class="border-b border-line/60 pb-1">
                        <div class="flex items-center justify-between">
                            <Link :href="route('services.index')" @click="isMobileMenuOpen = false" class="py-2 text-ink hover:text-red transition">Services</Link>
                            <button
                                v-if="serviceCategories.length > 0"
                                type="button"
                                @click="toggleMobileSection('services')"
                                class="p-2 text-muted hover:text-red transition"
                            >
                                <i class="fas fa-chevron-down text-xs transition-transform" :class="{ 'rotate-180 text-red': mobileSection === 'services' }"></i>
                            </button>
                        </div>
                        <div v-if="mobileSection === 'services'" class="pl-3 pb-2 space-y-1">
                            <Link
                                v-for="cat in serviceCategories"
                                :key="cat.id"
                                :href="route('services.index', { category: cat.id })"
                                @click="isMobileMenuOpen = false"
                                class="flex items-center justify-between py-1.5 text-muted hover:text-red transition"
                            >
                                <span>{{ cat.name }}</span>
                                <span v-if="cat.services_count !== undefined" class="text-[11px]">({{ cat.services_count }})</span>
                            </Link>
                        </div>
                    </div>

                    <!-- Mobile Blog Accordion -->
                    <div class="border-b border-line/60 pb-1">
                        <div class="flex items-center justify-between">
                            <Link :href="route('blog.index')" @click="isMobileMenuOpen = false" class="py-2 text-ink hover:text-red transition">Blog</Link>
                            <button
                                v-if="blogCategories.length > 0"
                                type="button"
                                @click="toggleMobileSection('blog')"
                                class="p-2 text-muted hover:text-red transition"
                            >
                                <i class="fas fa-chevron-down text-xs transition-transform" :class="{ 'rotate-180 text-red': mobileSection === 'blog' }"></i>
                            </button>
                        </div>
                        <div v-if="mobileSection === 'blog'" class="pl-3 pb-2 space-y-1">
                            <Link
                                v-for="cat in blogCategories"
                                :key="cat.id"
                                :href="route('blog.index', { category: cat.slug })"
                                @click="isMobileMenuOpen = false"
                                class="flex items-center justify-between py-1.5 text-muted hover:text-red transition"
                            >
                                <span>{{ cat.name }}</span>
                                <span v-if="cat.posts_count !== undefined" class="text-[11px]">({{ cat.posts_count }})</span>
                            </Link>
                        </div>
                    </div>

                    <Link :href="route('compare.index')" @click="isMobileMenuOpen = false" class="py-2 text-ink hover:text-red transition">Compare</Link>
                    <Link v-if="page.props.auth?.user" :href="route('wishlist.index')" @click="isMobileMenuOpen = false" class="py-2 text-ink hover:text-red transition">Wishlist</Link>
                    <Link :href="route('quotes.create')" @click="isMobileMenuOpen = false" class="py-2 text-red font-bold transition">Request a Quote</Link>
                    <button @click="toggleTheme" class="flex items-center gap-3 py-2 text-ink hover:text-red transition text-left">
                        <i class="fas" :class="isDark ? 'fa-sun' : 'fa-moon'"></i>
                        {{ isDark ? 'Light mode' : 'Dark mode' }}
                    </button>
                </div>

                <div class="pt-4 border-t border-line">
                    <div v-if="page.props.auth?.user">
                        <Link :href="route('dashboard')" @click="isMobileMenuOpen = false" class="block bg-red hover:bg-red-dark text-white px-6 py-3 rounded-xl font-bold text-center transition">
                            My Account
                        </Link>
                    </div>
                    <div v-else class="flex gap-3">
                        <Link :href="route('login')" @click="isMobileMenuOpen = false" class="flex-1 py-3 rounded-xl border border-line text-ink text-center font-bold">Log in</Link>
                        <Link :href="route('register')" @click="isMobileMenuOpen = false" class="flex-1 py-3 rounded-xl bg-red text-white text-center font-bold">Register</Link>
                    </div>
                </div>

                <div class="pt-4 border-t border-line flex items-center justify-between text-xs text-muted">
                    <a :href="`tel:${phone.replace(/\s/g, '')}`" class="flex items-center gap-2"><i class="fas fa-phone-alt text-red"></i> {{ phone }}</a>
                    <a :href="whatsapp" target="_blank" rel="noopener" class="flex items-center gap-2"><i class="fab fa-whatsapp text-green-500"></i> WhatsApp</a>
                </div>
            </div>
        </div>
    </header>
</template>

<style scoped>
/*
 * Dark-mode logo treatment:
 * The original logo has BLACK text + ORANGE gear on a WHITE background.
 * invert(1) turns white→black, black→white, and hue-rotate restores orange.
 * mix-blend-mode: screen then drops the black (inverted bg) to transparent,
 * so the logo blends cleanly against any dark surface — no edge artifacts
 * and no color mismatch with the theme's charcoal/dark-blue background.
 */
.logo-dark-mode {
    filter: invert(1) hue-rotate(180deg);
    mix-blend-mode: screen;
}
</style>
