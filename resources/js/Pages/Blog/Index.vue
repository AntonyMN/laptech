<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Navbar from '@/Components/Navbar.vue';
import Footer from '@/Components/Footer.vue';

const page = usePage();

const props = defineProps({
    posts: Object,
    categories: {
        type: Array,
        default: () => [],
    },
    archives: {
        type: Array,
        default: () => [],
    },
    totalPublishedCount: {
        type: Number,
        default: 0,
    },
    currentCategory: String,
    filters: {
        type: Object,
        default: () => ({}),
    },
    seo: Object,
});

const search = ref(props.filters?.search || '');
const activeCategory = ref(props.filters?.category ?? props.currentCategory ?? '');
const activeArchive = ref(props.filters?.archive || '');

watch(
    () => [props.filters, props.currentCategory],
    ([nextFilters, nextCurrentCategory]) => {
        search.value = nextFilters?.search || '';
        activeCategory.value = nextFilters?.category ?? nextCurrentCategory ?? '';
        activeArchive.value = nextFilters?.archive || '';
    },
    { deep: true }
);

const seo = computed(() => {
    if (props.seo) {
        return {
            ...props.seo,
            url: props.seo.canonical,
        };
    }
    const baseUrl = page.props.appUrl || '';
    return {
        title: 'Blog — Tech Tips, Guides & News | Laptech Solutions',
        description: 'Buying guides, tips and tech news to help you choose the right laptop, desktop and accessories. Expert insights from Laptech Solutions, Nairobi.',
        url: `${baseUrl}/blog`,
        image: `${baseUrl}/images/og-cover.jpg`,
    };
});

const hasActiveFilters = computed(() => Boolean(search.value.trim() || activeCategory.value || activeArchive.value));

const activeArchiveLabel = computed(() => {
    if (!activeArchive.value) return '';
    return props.archives.find((item) => item.key === activeArchive.value)?.label || activeArchive.value;
});

const activeCategoryName = computed(() => {
    if (!activeCategory.value) return '';
    return props.categories.find((cat) => cat.slug === activeCategory.value)?.name || activeCategory.value;
});

const applyFilters = () => {
    const params = {};
    if (search.value.trim()) params.search = search.value.trim();
    if (activeCategory.value) params.category = activeCategory.value;
    if (activeArchive.value) params.archive = activeArchive.value;

    router.get(route('blog.index'), params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const filterByCategory = (slug) => {
    activeCategory.value = slug || '';
    applyFilters();
};

const filterByArchive = (key) => {
    activeArchive.value = activeArchive.value === key ? '' : key;
    applyFilters();
};

const clearFilters = () => {
    search.value = '';
    activeCategory.value = '';
    activeArchive.value = '';
    applyFilters();
};

const formatDate = (post) => {
    const dateVal = post.published_at || post.created_at;
    if (!dateVal) return '';
    return new Date(dateVal).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
};

const estimateReadTime = (html) => {
    const text = (html || '').replace(/<[^>]*>/g, ' ').trim();
    const words = text ? text.split(/\s+/).length : 0;
    return `${Math.max(1, Math.round(words / 220))} min read`;
};

const isFeaturedOddLead = (index) => props.posts.data.length % 2 === 1 && index === 0;
</script>

<template>
    <Head :title="seo.title">
        <meta head-key="description" name="description" :content="seo.description" />
        <meta head-key="robots" name="robots" content="index, follow" />
        <link head-key="canonical" rel="canonical" :href="seo.url" />
        <meta head-key="og:title" property="og:title" :content="seo.title" />
        <meta head-key="og:description" property="og:description" :content="seo.description" />
        <meta head-key="og:url" property="og:url" :content="seo.url" />
        <meta head-key="og:image" property="og:image" :content="seo.image" />
        <meta head-key="og:type" property="og:type" content="website" />
        <meta head-key="twitter:card" name="twitter:card" content="summary_large_image" />
        <meta head-key="twitter:title" name="twitter:title" :content="seo.title" />
        <meta head-key="twitter:description" name="twitter:description" :content="seo.description" />
        <meta head-key="twitter:image" name="twitter:image" :content="seo.image" />
    </Head>

    <div class="min-h-screen bg-page text-ink font-sans selection:bg-red selection:text-white">
        <Navbar />

        <!-- Page Header -->
        <header class="bg-surface border-b border-line">
            <div class="max-w-7xl mx-auto px-6 py-8 md:py-10 flex flex-col md:flex-row md:items-end md:justify-between gap-4">
                <div>
                    <nav class="text-xs text-muted mb-3">
                        <Link :href="route('welcome')" class="hover:text-red transition">Home</Link>
                        <span class="mx-2">/</span>
                        <span class="text-ink font-semibold">Blog</span>
                    </nav>
                    <h1 class="text-3xl md:text-4xl font-heading font-extrabold tracking-tight">
                        Laptech <span class="text-red">Journal</span>
                    </h1>
                    <p class="text-muted text-sm md:text-base mt-1.5 max-w-2xl">
                        Buying guides, enterprise insights, practical tech tips, and Nairobi market updates.
                    </p>
                </div>
                <div class="flex items-center gap-3 text-xs font-semibold text-muted shrink-0">
                    <span class="px-3.5 py-2 rounded-full bg-surface-muted border border-line text-ink">
                        <i class="far fa-newspaper text-red mr-1.5"></i>
                        {{ posts.total ?? posts.data.length }} {{ (posts.total ?? posts.data.length) === 1 ? 'Article' : 'Articles' }}
                    </span>
                </div>
            </div>
        </header>

        <!-- Main Container -->
        <main class="max-w-7xl mx-auto px-6 py-10">
            <div class="flex flex-col lg:flex-row gap-8 items-start">
                <!-- Left Sidebar: Search, Categories, Archives -->
                <aside class="w-full lg:w-72 shrink-0 space-y-6 lg:sticky lg:top-28">
                    <!-- 1. Search -->
                    <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm">
                        <h2 class="text-xs font-bold uppercase tracking-widest text-muted mb-3.5 flex items-center gap-2">
                            <i class="fas fa-search text-red"></i>
                            Search Articles
                        </h2>
                        <form @submit.prevent="applyFilters" class="space-y-2.5">
                            <div class="relative">
                                <input
                                    v-model="search"
                                    type="text"
                                    placeholder="Search topics, keywords…"
                                    class="w-full bg-surface-muted border border-line rounded-xl pl-3.5 pr-9 py-2.5 text-sm text-ink placeholder:text-muted focus:border-red focus:ring-0 transition"
                                />
                                <button
                                    v-if="search"
                                    type="button"
                                    @click="search = ''; applyFilters()"
                                    title="Clear search"
                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted hover:text-ink transition px-1"
                                >
                                    <i class="fas fa-times text-xs"></i>
                                </button>
                            </div>
                            <button
                                type="submit"
                                class="w-full bg-red hover:bg-red-dark text-white py-2.5 rounded-xl text-xs font-bold uppercase tracking-widest transition"
                            >
                                Search Blog
                            </button>
                        </form>
                    </div>

                    <!-- 2. Filter per Category -->
                    <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm">
                        <h2 class="text-xs font-bold uppercase tracking-widest text-muted mb-3.5 flex items-center gap-2">
                            <i class="fas fa-folder-open text-red"></i>
                            Categories
                        </h2>
                        <div class="space-y-1">
                            <button
                                type="button"
                                @click="filterByCategory('')"
                                :class="!activeCategory ? 'bg-red text-white shadow-sm' : 'text-muted hover:bg-surface-muted hover:text-ink'"
                                class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl transition font-semibold text-sm text-left"
                            >
                                <span>All Articles</span>
                                <span
                                    :class="!activeCategory ? 'bg-white/20 text-white' : 'bg-surface-muted text-muted border border-line'"
                                    class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                                >
                                    {{ totalPublishedCount || posts.total || posts.data.length }}
                                </span>
                            </button>
                            <button
                                v-for="cat in categories"
                                :key="cat.id"
                                type="button"
                                @click="filterByCategory(cat.slug)"
                                :class="activeCategory === cat.slug ? 'bg-red text-white shadow-sm' : 'text-muted hover:bg-surface-muted hover:text-ink'"
                                class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl transition font-semibold text-sm text-left"
                            >
                                <span class="truncate pr-2">{{ cat.name }}</span>
                                <span
                                    :class="activeCategory === cat.slug ? 'bg-white/20 text-white' : 'bg-surface-muted text-muted border border-line'"
                                    class="px-2 py-0.5 rounded-full text-[11px] font-bold shrink-0"
                                >
                                    {{ cat.posts_count ?? 0 }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- 3. Archives -->
                    <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm">
                        <div class="flex items-center justify-between mb-3.5">
                            <h2 class="text-xs font-bold uppercase tracking-widest text-muted flex items-center gap-2">
                                <i class="far fa-calendar-alt text-red"></i>
                                Archives
                            </h2>
                            <button
                                v-if="activeArchive"
                                type="button"
                                @click="filterByArchive('')"
                                class="text-[11px] font-bold text-red hover:underline"
                            >
                                All
                            </button>
                        </div>
                        <div v-if="archives.length > 0" class="space-y-1">
                            <button
                                v-for="archive in archives"
                                :key="archive.key"
                                type="button"
                                @click="filterByArchive(archive.key)"
                                :class="activeArchive === archive.key ? 'bg-red text-white shadow-sm' : 'text-muted hover:bg-surface-muted hover:text-ink'"
                                class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-xl transition font-semibold text-sm text-left"
                            >
                                <span>{{ archive.label }}</span>
                                <span
                                    :class="activeArchive === archive.key ? 'bg-white/20 text-white' : 'bg-surface-muted text-muted border border-line'"
                                    class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                                >
                                    {{ archive.count }}
                                </span>
                            </button>
                        </div>
                        <p v-else class="text-xs text-muted">No archive months available yet.</p>
                    </div>

                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        @click="clearFilters"
                        class="w-full py-3 border border-line bg-surface rounded-xl text-xs font-bold text-muted hover:text-red hover:border-red/40 transition uppercase tracking-widest"
                    >
                        <i class="fas fa-rotate-left mr-1.5"></i> Reset Filters
                    </button>

                    <!-- Quick Storefront CTA -->
                    <div class="bg-charcoal text-white rounded-2xl p-5 border border-white/10 shadow-sm space-y-3">
                        <span class="inline-block text-[10px] font-bold uppercase tracking-widest text-red">Laptech Hardware</span>
                        <h3 class="text-base font-heading font-bold leading-snug">Looking for the right machine?</h3>
                        <p class="text-xs text-white/75 leading-relaxed">
                            Explore vetted laptops, enterprise servers, or request a tailored quote for your team.
                        </p>
                        <div class="grid grid-cols-2 gap-2 pt-1">
                            <Link
                                :href="route('products.index')"
                                class="text-center bg-red hover:bg-red-dark text-white px-3 py-2.5 rounded-xl text-xs font-bold transition"
                            >
                                Shop Now
                            </Link>
                            <Link
                                :href="route('quotes.create')"
                                class="text-center bg-white/10 hover:bg-white hover:text-charcoal text-white px-3 py-2.5 rounded-xl text-xs font-bold transition border border-white/15"
                            >
                                Get Quote
                            </Link>
                        </div>
                    </div>
                </aside>

                <!-- Articles Feed -->
                <section class="flex-1 min-w-0 w-full">
                    <!-- Active Filter Summary Bar -->
                    <div class="flex flex-wrap items-center justify-between gap-3 mb-6 pb-4 border-b border-line">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="font-bold text-ink text-sm">
                                {{ activeCategoryName || 'All Articles' }}
                            </span>
                            <span class="text-muted">({{ posts.total ?? posts.data.length }})</span>

                            <span
                                v-if="activeArchiveLabel"
                                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-red/10 text-red font-bold"
                            >
                                <i class="far fa-calendar-alt text-[10px]"></i>
                                {{ activeArchiveLabel }}
                                <button type="button" @click="filterByArchive('')" class="hover:text-ink ml-0.5">
                                    <i class="fas fa-times text-[10px]"></i>
                                </button>
                            </span>

                            <span
                                v-if="filters?.search"
                                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-surface border border-line text-ink font-semibold"
                            >
                                “{{ filters.search }}”
                                <button type="button" @click="search = ''; applyFilters()" class="text-muted hover:text-red ml-0.5">
                                    <i class="fas fa-times text-[10px]"></i>
                                </button>
                            </span>
                        </div>

                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            @click="clearFilters"
                            class="text-xs font-bold text-red hover:underline"
                        >
                            Clear all
                        </button>
                    </div>

                    <!-- Responsive Balanced Editorial Grid -->
                    <div v-if="posts.data.length > 0" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <Link
                            v-for="(post, index) in posts.data"
                            :key="post.id"
                            :href="route('blog.show', post.slug)"
                            :class="[
                                'group bg-surface border border-line rounded-2xl overflow-hidden hover:border-red/40 hover:shadow-lg transition flex flex-col',
                                isFeaturedOddLead(index) ? 'md:col-span-2 md:grid md:grid-cols-12' : ''
                            ]"
                        >
                            <div
                                :class="[
                                    'bg-surface-muted relative overflow-hidden',
                                    isFeaturedOddLead(index) ? 'h-60 md:h-full md:min-h-[280px] md:col-span-6' : 'h-56'
                                ]"
                            >
                                <img
                                    :src="post.featured_image || 'https://images.unsplash.com/photo-1550751827-4bd374c3f58b?auto=format&fit=crop&q=80&w=1000'"
                                    :alt="post.title"
                                    class="w-full h-full object-cover group-hover:scale-105 transition duration-500"
                                />
                                <div class="absolute top-4 left-4">
                                    <span class="px-3 py-1 bg-surface/95 backdrop-blur border border-line rounded-full text-[10px] font-bold text-red uppercase tracking-widest">
                                        {{ post.category?.name }}
                                    </span>
                                </div>
                            </div>

                            <div
                                :class="[
                                    'p-6 flex flex-col justify-between flex-1',
                                    isFeaturedOddLead(index) ? 'md:col-span-6 md:p-8' : ''
                                ]"
                            >
                                <div>
                                    <div class="flex items-center gap-3 text-[11px] font-semibold text-muted mb-2.5">
                                        <span>{{ formatDate(post) }}</span>
                                        <span class="w-1 h-1 rounded-full bg-red"></span>
                                        <span>{{ estimateReadTime(post.content) }}</span>
                                    </div>
                                    <h2
                                        :class="[
                                            'font-heading font-bold mb-2.5 group-hover:text-red transition leading-snug line-clamp-2',
                                            isFeaturedOddLead(index) ? 'text-xl md:text-2xl' : 'text-lg'
                                        ]"
                                    >
                                        {{ post.title }}
                                    </h2>
                                    <p class="text-muted text-sm mb-5 line-clamp-3 leading-relaxed">
                                        {{ post.excerpt }}
                                    </p>
                                </div>

                                <div class="flex items-center justify-between pt-4 border-t border-line mt-auto">
                                    <span class="text-xs font-semibold text-muted">Laptech Editorial</span>
                                    <span class="text-red font-bold text-xs flex items-center gap-2 group-hover:gap-3 transition-all">
                                        Read Article <i class="fas fa-arrow-right"></i>
                                    </span>
                                </div>
                            </div>
                        </Link>
                    </div>

                    <!-- Empty State -->
                    <div v-else class="py-20 px-6 text-center bg-surface border border-line rounded-2xl">
                        <i class="fas fa-newspaper text-5xl text-line mb-5"></i>
                        <h2 class="text-xl font-bold mb-2">No matching articles found</h2>
                        <p class="text-muted text-sm mb-5">
                            {{ hasActiveFilters ? 'Try clearing one or more filters to browse all articles.' : "We're drafting new content. Check back soon." }}
                        </p>
                        <button
                            v-if="hasActiveFilters"
                            type="button"
                            @click="clearFilters"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-red text-white text-xs font-bold uppercase tracking-widest hover:bg-red-dark transition"
                        >
                            View All Articles
                        </button>
                    </div>

                    <!-- Pagination -->
                    <div v-if="posts.links && posts.links.length > 3" class="mt-12 flex flex-wrap justify-center gap-2">
                        <template v-for="(link, k) in posts.links" :key="k">
                            <span v-if="link.url === null" class="px-4 py-2 text-muted text-sm font-bold opacity-50" v-html="link.label" />
                            <Link
                                v-else
                                :href="link.url"
                                class="px-4 py-2 rounded-lg text-sm font-bold transition border"
                                :class="link.active ? 'bg-red border-red text-white' : 'bg-surface border-line text-muted hover:text-ink hover:border-red/40'"
                                v-html="link.label"
                            />
                        </template>
                    </div>
                </section>
            </div>
        </main>

        <Footer />
    </div>
</template>
