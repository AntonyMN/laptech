<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Navbar from '@/Components/Navbar.vue';
import Footer from '@/Components/Footer.vue';

const page = usePage();

const props = defineProps({
    post: Object,
    relatedPosts: {
        type: Array,
        default: () => [],
    },
    recentPosts: {
        type: Array,
        default: () => [],
    },
    categories: {
        type: Array,
        default: () => [],
    },
    archives: {
        type: Array,
        default: () => [],
    },
    seo: Object,
});

const copied = ref(false);

const seo = computed(() => {
    if (props.seo) {
        return {
            ...props.seo,
            url: props.seo.canonical,
        };
    }
    let baseUrl = page.props.appUrl || 'https://laptech.co.ke';
    if (baseUrl.includes('localhost') && typeof window !== 'undefined') {
        baseUrl = window.location.origin;
    } else if (baseUrl.includes('localhost')) {
        baseUrl = 'https://laptech.co.ke';
    }
    if (baseUrl.endsWith('/')) {
        baseUrl = baseUrl.slice(0, -1);
    }

    const imagePath = props.post.featured_image
        ? (props.post.featured_image.startsWith('/') ? props.post.featured_image : `/${props.post.featured_image}`)
        : '/images/og-cover.jpg';

    const postImage = imagePath.startsWith('http') ? imagePath : `${baseUrl}${imagePath}`;

    return {
        title: `${props.post.title} — Laptech Solutions Blog`,
        description: props.post.excerpt?.substring(0, 160) || props.post.title,
        url: `${baseUrl}/blog/${props.post.slug}`,
        image: postImage,
    };
});

const readingTime = computed(() => {
    const text = (props.post?.content || '').replace(/<[^>]*>/g, ' ').trim();
    const words = text ? text.split(/\s+/).length : 0;
    return `${Math.max(1, Math.round(words / 220))} min read`;
});

const formatDate = (item, monthFormat = 'long') => {
    const dateVal = item?.published_at || item?.created_at;
    if (!dateVal) return '';
    return new Date(dateVal).toLocaleDateString('en-US', {
        month: monthFormat,
        day: 'numeric',
        year: 'numeric',
    });
};

const copyShareLink = async () => {
    if (typeof window === 'undefined' || !navigator?.clipboard) return;
    try {
        await navigator.clipboard.writeText(window.location.href);
        copied.value = true;
        setTimeout(() => {
            copied.value = false;
        }, 2000);
    } catch {
        // Ignore clipboard errors on unsupported origins
    }
};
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
        <meta head-key="og:type" property="og:type" content="article" />
        <meta head-key="twitter:card" name="twitter:card" content="summary_large_image" />
        <meta head-key="twitter:title" name="twitter:title" :content="seo.title" />
        <meta head-key="twitter:description" name="twitter:description" :content="seo.description" />
        <meta head-key="twitter:image" name="twitter:image" :content="seo.image" />
    </Head>

    <div class="min-h-screen bg-page text-ink font-sans selection:bg-red selection:text-white">
        <Navbar />

        <!-- Full-Width Container Hero Strip -->
        <header class="bg-surface border-b border-line">
            <div class="max-w-7xl mx-auto px-6 py-8 md:py-10">
                <nav class="text-xs text-muted mb-4 flex flex-wrap items-center gap-2">
                    <Link :href="route('welcome')" class="hover:text-red transition">Home</Link>
                    <span>/</span>
                    <Link :href="route('blog.index')" class="hover:text-red transition">Blog</Link>
                    <template v-if="post.category">
                        <span>/</span>
                        <Link :href="route('blog.index', { category: post.category.slug })" class="text-ink font-semibold hover:text-red transition">
                            {{ post.category.name }}
                        </Link>
                    </template>
                </nav>

                <div class="flex flex-wrap items-center gap-3 mb-4">
                    <Link
                        v-if="post.category"
                        :href="route('blog.index', { category: post.category.slug })"
                        class="inline-block px-3.5 py-1 bg-red/10 rounded-full text-xs font-bold text-red uppercase tracking-widest hover:bg-red hover:text-white transition"
                    >
                        {{ post.category.name }}
                    </Link>
                    <span class="text-xs font-semibold text-muted">
                        {{ formatDate(post) }}
                    </span>
                    <span class="w-1.5 h-1.5 rounded-full bg-red"></span>
                    <span class="text-xs font-semibold text-muted">{{ readingTime }}</span>
                    <span class="w-1.5 h-1.5 rounded-full bg-line"></span>
                    <span class="text-xs font-semibold text-muted">Laptech Solutions</span>
                </div>

                <h1 class="text-3xl md:text-4xl lg:text-5xl font-heading font-extrabold leading-tight tracking-tight max-w-5xl">
                    {{ post.title }}
                </h1>

                <p v-if="post.excerpt" class="mt-4 text-base md:text-lg text-muted leading-relaxed max-w-4xl">
                    {{ post.excerpt }}
                </p>
            </div>
        </header>

        <!-- Main Full-Container 2-Column Reading Layout -->
        <main class="max-w-7xl mx-auto px-6 py-10">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 xl:gap-10 items-start">
                <!-- Primary Article Column -->
                <article class="lg:col-span-8 min-w-0 space-y-8">
                    <div v-if="post.featured_image" class="overflow-hidden rounded-2xl border border-line bg-surface shadow-sm">
                        <img
                            :src="post.featured_image"
                            :alt="post.title"
                            class="w-full max-h-[500px] object-cover"
                        />
                    </div>

                    <div class="bg-surface border border-line rounded-2xl p-6 sm:p-8 lg:p-10 shadow-sm">
                        <div class="laptech-prose max-w-none" v-html="post.content"></div>

                        <!-- Article Footer Strip -->
                        <div class="mt-10 pt-6 border-t border-line flex flex-wrap items-center justify-between gap-4">
                            <div class="flex flex-wrap items-center gap-2">
                                <Link
                                    :href="route('blog.index')"
                                    class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-surface-muted border border-line text-xs font-bold text-ink hover:border-red hover:text-red transition"
                                >
                                    <i class="fas fa-arrow-left text-[10px]"></i> All Articles
                                </Link>
                                <Link
                                    v-if="post.category"
                                    :href="route('blog.index', { category: post.category.slug })"
                                    class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-red/10 text-xs font-bold text-red hover:bg-red hover:text-white transition"
                                >
                                    More in {{ post.category.name }}
                                </Link>
                            </div>

                            <button
                                type="button"
                                @click="copyShareLink"
                                class="inline-flex items-center gap-2 px-4 py-2 rounded-full border border-line text-xs font-bold text-muted hover:text-ink hover:border-red/40 transition"
                            >
                                <i class="fas" :class="copied ? 'fa-check text-emerald-500' : 'fa-link'"></i>
                                {{ copied ? 'Link Copied' : 'Share Article' }}
                            </button>
                        </div>
                    </div>
                </article>

                <!-- Right Sidebar: CTAs, Archives, Categories, Recent Posts -->
                <aside class="lg:col-span-4 space-y-6 lg:sticky lg:top-28">
                    <!-- Shop & Request Quote CTA Card -->
                    <div class="bg-charcoal text-white rounded-2xl p-6 border border-white/10 shadow-lg space-y-4">
                        <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-red/20 text-red text-[11px] font-bold uppercase tracking-widest">
                            <i class="fas fa-laptop"></i> Laptech Solutions
                        </span>
                        <h2 class="text-xl font-heading font-extrabold leading-snug">
                            Ready to upgrade your hardware?
                        </h2>
                        <p class="text-sm text-white/75 leading-relaxed">
                            Browse vetted laptops, enterprise servers, and accessories with free Nairobi delivery — or request a tailored quote for your team.
                        </p>
                        <div class="space-y-2.5 pt-1">
                            <Link
                                :href="route('products.index')"
                                class="w-full inline-flex items-center justify-center gap-2 bg-red hover:bg-red-dark text-white px-5 py-3 rounded-xl text-sm font-bold transition shadow-sm"
                            >
                                <i class="fas fa-shopping-bag"></i>
                                Shop Products
                            </Link>
                            <Link
                                :href="route('quotes.create')"
                                class="w-full inline-flex items-center justify-center gap-2 bg-white/10 hover:bg-white hover:text-charcoal text-white px-5 py-3 rounded-xl text-sm font-bold transition border border-white/15"
                            >
                                <i class="fas fa-file-invoice"></i>
                                Request a Quote
                            </Link>
                        </div>
                    </div>

                    <!-- Archives Browser -->
                    <div class="bg-surface border border-line rounded-2xl p-5 shadow-sm">
                        <div class="flex items-center justify-between mb-3.5">
                            <h2 class="text-xs font-bold uppercase tracking-widest text-muted flex items-center gap-2">
                                <i class="far fa-calendar-alt text-red"></i>
                                Blog Archives
                            </h2>
                            <Link :href="route('blog.index')" class="text-[11px] font-bold text-red hover:underline">
                                View All
                            </Link>
                        </div>
                        <div v-if="archives.length > 0" class="space-y-1">
                            <Link
                                v-for="archive in archives"
                                :key="archive.key"
                                :href="route('blog.index', { archive: archive.key })"
                                class="flex items-center justify-between px-3.5 py-2.5 rounded-xl text-sm font-semibold text-muted hover:bg-surface-muted hover:text-ink transition group"
                            >
                                <span class="group-hover:text-red transition">{{ archive.label }}</span>
                                <span class="px-2 py-0.5 rounded-full bg-surface-muted border border-line text-[11px] font-bold text-muted group-hover:border-red/30 group-hover:text-ink">
                                    {{ archive.count }}
                                </span>
                            </Link>
                        </div>
                        <p v-else class="text-xs text-muted">No archive months available yet.</p>
                    </div>

                    <!-- Categories -->
                    <div v-if="categories.length > 0" class="bg-surface border border-line rounded-2xl p-5 shadow-sm">
                        <h2 class="text-xs font-bold uppercase tracking-widest text-muted mb-3.5 flex items-center gap-2">
                            <i class="fas fa-folder-open text-red"></i>
                            Categories
                        </h2>
                        <div class="space-y-1">
                            <Link
                                v-for="cat in categories"
                                :key="cat.id"
                                :href="route('blog.index', { category: cat.slug })"
                                :class="post.blog_category_id === cat.id ? 'bg-red/10 text-red' : 'text-muted hover:bg-surface-muted hover:text-ink'"
                                class="flex items-center justify-between px-3.5 py-2.5 rounded-xl text-sm font-semibold transition"
                            >
                                <span>{{ cat.name }}</span>
                                <span
                                    :class="post.blog_category_id === cat.id ? 'bg-red text-white' : 'bg-surface-muted border border-line text-muted'"
                                    class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                                >
                                    {{ cat.posts_count ?? 0 }}
                                </span>
                            </Link>
                        </div>
                    </div>

                    <!-- Recent Articles -->
                    <div v-if="recentPosts.length > 0" class="bg-surface border border-line rounded-2xl p-5 shadow-sm">
                        <h2 class="text-xs font-bold uppercase tracking-widest text-muted mb-3.5 flex items-center gap-2">
                            <i class="fas fa-bolt text-red"></i>
                            Latest Reads
                        </h2>
                        <div class="space-y-3">
                            <Link
                                v-for="item in recentPosts"
                                :key="item.id"
                                :href="route('blog.show', item.slug)"
                                class="flex items-start gap-3 group"
                            >
                                <img
                                    :src="item.featured_image || 'https://images.unsplash.com/photo-1550751827-4bd374c3f58b?auto=format&fit=crop&q=80&w=400'"
                                    :alt="item.title"
                                    class="w-16 h-12 rounded-lg object-cover border border-line shrink-0 bg-surface-muted"
                                />
                                <div class="min-w-0">
                                    <h3 class="text-xs font-bold leading-snug text-ink group-hover:text-red transition line-clamp-2">
                                        {{ item.title }}
                                    </h3>
                                    <p class="text-[11px] text-muted mt-1">{{ formatDate(item, 'short') }}</p>
                                </div>
                            </Link>
                        </div>
                    </div>
                </aside>
            </div>
        </main>

        <!-- Related Articles -->
        <section v-if="relatedPosts.length > 0" class="py-12 px-6 bg-surface border-t border-line">
            <div class="max-w-7xl mx-auto">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-2xl font-heading font-extrabold">Related Articles</h2>
                    <Link :href="route('blog.index')" class="text-xs font-bold text-red hover:underline flex items-center gap-1.5">
                        View All <i class="fas fa-arrow-right text-[10px]"></i>
                    </Link>
                </div>
                <div
                    :class="[
                        'grid gap-6',
                        relatedPosts.length === 1 ? 'grid-cols-1 md:grid-cols-2' : relatedPosts.length === 2 ? 'grid-cols-1 md:grid-cols-2' : 'grid-cols-1 md:grid-cols-3'
                    ]"
                >
                    <Link
                        v-for="rp in relatedPosts"
                        :key="rp.id"
                        :href="route('blog.show', rp.slug)"
                        class="group block bg-page border border-line rounded-2xl overflow-hidden hover:border-red/40 hover:shadow-md transition"
                    >
                        <div class="h-44 bg-surface-muted overflow-hidden">
                            <img v-if="rp.featured_image" :src="rp.featured_image" :alt="rp.title" class="w-full h-full object-cover group-hover:scale-105 transition duration-500" />
                        </div>
                        <div class="p-5">
                            <span v-if="rp.category?.name" class="text-[10px] font-bold uppercase tracking-widest text-red">
                                {{ rp.category.name }}
                            </span>
                            <h3 class="font-heading font-bold mt-1 mb-1.5 group-hover:text-red transition leading-snug line-clamp-2">{{ rp.title }}</h3>
                            <p class="text-muted text-xs">{{ formatDate(rp, 'short') }}</p>
                        </div>
                    </Link>
                </div>
            </div>
        </section>

        <!-- Full-Container Bottom CTA -->
        <section class="px-6 py-12">
            <div class="max-w-7xl mx-auto bg-gradient-to-br from-red to-red-dark rounded-3xl p-8 md:p-12 text-white shadow-xl flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
                <div class="max-w-2xl">
                    <h2 class="text-2xl md:text-3xl font-heading font-extrabold mb-2">Equip your office or workspace with confidence.</h2>
                    <p class="text-base text-white/85">Shop brand-new and certified refurbished machines or request a bulk enterprise quotation from our Nairobi team.</p>
                </div>
                <div class="flex flex-wrap items-center gap-3 shrink-0">
                    <Link :href="route('products.index')" class="inline-flex items-center gap-2 bg-white text-red hover:bg-charcoal hover:text-white px-7 py-3.5 rounded-full font-bold transition text-sm">
                        <i class="fas fa-shopping-bag"></i> Shop Now
                    </Link>
                    <Link :href="route('quotes.create')" class="inline-flex items-center gap-2 bg-charcoal/90 text-white hover:bg-charcoal px-7 py-3.5 rounded-full font-bold transition text-sm border border-white/20">
                        <i class="fas fa-file-invoice"></i> Request a Quote
                    </Link>
                </div>
            </div>
        </section>

        <Footer />
    </div>
</template>
