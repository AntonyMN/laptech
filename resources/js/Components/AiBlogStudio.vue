<script setup>
import { ref, computed } from 'vue';

const props = defineProps({
    aiTier: { type: String, default: 'free' },
    initialTitle: { type: String, default: '' },
    aiDefaults: { type: Object, default: () => ({}) },
    rssFeedsCount: { type: Number, default: 0 },
    calendarContext: { type: Object, default: () => ({}) },
    defaultExpanded: { type: Boolean, default: true },
});

const emit = defineEmits(['generated', 'image-selected']);

const isPro = computed(() => props.aiTier === 'pro');
const expanded = ref(props.defaultExpanded);

// Content Generation Parameters
const topic = ref(props.initialTitle || '');
const notes = ref('');
const length = ref(props.aiDefaults?.length || 'medium');
const tone = ref(props.aiDefaults?.tone || 'professional');
const targetMarket = ref(props.aiDefaults?.target_market || 'SMEs & Startups');
const location = ref(props.aiDefaults?.location || 'Nairobi, Kenya');
const expertise = ref(props.aiDefaults?.expertise || 'intermediate');
const includeImage = ref(true);

// RSS Picker State (Free Tier context)
const showRssDrawer = ref(false);
const rssLoading = ref(false);
const rssItems = ref([]);
const selectedRssItem = ref(null);

// Stock Photo Picker State
const showStockDrawer = ref(false);
const stockQuery = ref('');
const stockLoading = ref(false);
const stockImages = ref([]);

const generatingArticle = ref(false);
const generatingImage = ref(false);

const marketPresets = [
    'SMEs & Startups',
    'Enterprise IT & Infrastructure Teams',
    'Students, Universities & Researchers',
    'Creative Studios, Architects & Engineers',
    'Retail, POS & Commercial Audio Venues',
    'Remote Professionals & Home Offices',
];

const loadRssHeadlines = async () => {
    showRssDrawer.value = true;
    if (rssItems.value.length > 0) return;
    rssLoading.value = true;
    try {
        const res = await window.axios.get(route('admin.blog-posts.rss-feeds'));
        rssItems.value = res.data?.items || [];
    } catch (e) {
        window.toastr?.error('Failed to fetch RSS feeds.');
    } finally {
        rssLoading.value = false;
    }
};

const pickRssItem = (item) => {
    selectedRssItem.value = item;
    topic.value = item.title;
    if (!notes.value.trim() && item.summary) {
        notes.value = `Industry report from ${item.source}: ${item.summary}`;
    }
    showRssDrawer.value = false;
    window.toastr?.success('RSS headline attached as Free Tier context.');
};

const clearRssItem = () => {
    selectedRssItem.value = null;
};

const searchStock = async () => {
    const q = (stockQuery.value || topic.value || props.initialTitle || 'enterprise technology laptop server').trim();
    stockQuery.value = q;
    showStockDrawer.value = true;
    stockLoading.value = true;
    try {
        const res = await window.axios.post(route('admin.blog-posts.stock-images'), {
            query: q,
            limit: 6,
        });
        stockImages.value = res.data?.images || [];
    } catch (e) {
        window.toastr?.error('Failed to search free stock images.');
    } finally {
        stockLoading.value = false;
    }
};

const chooseStockImage = async (img) => {
    generatingImage.value = true;
    try {
        const res = await window.axios.post(route('admin.blog-posts.select-stock-image'), {
            remote_url: img.url,
            title: topic.value || props.initialTitle || 'blog-article',
        });
        if (res.data?.featured_image) {
            emit('image-selected', res.data.featured_image);
            showStockDrawer.value = false;
            window.toastr?.success('Featured image selected from free stock!');
        }
    } catch (e) {
        window.toastr?.error('Could not download selected stock image.');
    } finally {
        generatingImage.value = false;
    }
};

const generateFeaturedImageOnly = async () => {
    const titleVal = (topic.value || props.initialTitle || 'Enterprise Technology').trim();
    generatingImage.value = true;
    try {
        const res = await window.axios.post(route('admin.blog-posts.generate-image'), {
            title: titleVal,
            query: stockQuery.value || titleVal,
            mode: isPro.value ? 'ai' : 'lookup',
        });
        if (res.data?.featured_image) {
            emit('image-selected', res.data.featured_image);
            window.toastr?.success(isPro.value ? 'AI Featured Image generated!' : 'Free stock featured image matched!');
        }
    } catch (e) {
        window.toastr?.error(e.response?.data?.message || 'Could not resolve featured image.');
    } finally {
        generatingImage.value = false;
    }
};

const generateArticle = async () => {
    generatingArticle.value = true;
    try {
        const res = await window.axios.post(route('admin.blog-posts.generate'), {
            topic: topic.value || props.initialTitle || '',
            notes: notes.value,
            length: length.value,
            tone: tone.value,
            target_market: targetMarket.value,
            location: location.value,
            expertise: expertise.value,
            rss_item: selectedRssItem.value,
            use_rss: !isPro.value && !topic.value && !notes.value,
            include_image: includeImage.value,
            image_mode: isPro.value ? 'ai' : 'lookup',
            image_query: stockQuery.value || null,
        });

        if (res.data?.success) {
            emit('generated', {
                title: res.data.title,
                slug: res.data.slug,
                excerpt: res.data.excerpt,
                content: res.data.content,
                featured_image: res.data.featured_image,
                source_url: res.data.source_url,
                image_query: res.data.image_query,
                meta: {
                    tier: res.data.tier,
                    length: length.value,
                    tone: tone.value,
                    target_market: targetMarket.value,
                    location: location.value,
                    expertise: expertise.value,
                },
            });
            if (res.data.image_query && !stockQuery.value) {
                stockQuery.value = res.data.image_query;
            }
            window.toastr?.success('Draft article generated into the WYSIWYG editor!');
        }
    } catch (err) {
        window.toastr?.error(err.response?.data?.message || 'Failed to generate blog post.');
    } finally {
        generatingArticle.value = false;
    }
};
</script>

<template>
    <div class="bg-charcoal-light border border-white/10 rounded-[2.5rem] overflow-hidden">
        <!-- Header Bar -->
        <div
            @click="expanded = !expanded"
            class="px-8 py-5 bg-white/[0.03] border-b border-white/5 flex flex-wrap items-center justify-between gap-4 cursor-pointer hover:bg-white/[0.05] transition"
        >
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-red/15 border border-red/25 flex items-center justify-center text-red">
                    <i class="fas fa-wand-magic-sparkles"></i>
                </div>
                <div>
                    <div class="flex items-center gap-2.5">
                        <h3 class="text-base font-bold text-white">AI Blog Studio</h3>
                        <span
                            :class="isPro ? 'bg-amber-500/15 text-amber-400 border-amber-500/30' : 'bg-sky-500/15 text-sky-400 border-sky-500/30'"
                            class="text-[10px] font-black uppercase tracking-widest px-2.5 py-0.5 rounded-full border"
                        >
                            {{ isPro ? 'Pro Tier • Grounded + Imagen' : 'Free Tier • RSS + Stock Lookup' }}
                        </span>
                    </div>
                    <p class="text-xs text-white/40">
                        {{ isPro ? 'Uses live Google Search Grounding & AI Featured Image Generation.' : `Uses your ${rssFeedsCount} configured RSS feed(s) & Unsplash / Wikimedia stock photos.` }}
                    </p>
                </div>
            </div>
            <i :class="expanded ? 'fa-chevron-up' : 'fa-chevron-down'" class="fas text-white/40 text-sm"></i>
        </div>

        <div v-if="expanded" class="p-8 space-y-6">
            <!-- Date & Kenya/Global Observance Banner -->
            <div v-if="calendarContext?.formatted_date" class="bg-charcoal border border-white/10 rounded-2xl px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs">
                <div class="flex items-center gap-2 text-white/60">
                    <i class="fas fa-calendar-day text-red"></i>
                    <span>{{ calendarContext.formatted_date }} (EAT)</span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        v-for="(ev, idx) in calendarContext.today || []"
                        :key="'t-' + idx"
                        class="px-2.5 py-0.5 rounded-full bg-red/15 text-red border border-red/30 font-bold text-[11px]"
                    >
                        Today: {{ ev.name }}
                    </span>
                    <span
                        v-for="(ev, idx) in calendarContext.upcoming || []"
                        :key="'u-' + idx"
                        class="px-2.5 py-0.5 rounded-full bg-amber-500/15 text-amber-300 border border-amber-500/30 font-bold text-[11px]"
                    >
                        Upcoming ({{ ev.days_away === 1 ? 'tomorrow' : `in ${ev.days_away}d` }}): {{ ev.name }}
                    </span>
                    <span v-if="!calendarContext.today?.length && !calendarContext.upcoming?.length" class="text-white/35">
                        Standard tech editorial day
                    </span>
                </div>
            </div>

            <!-- Topic + RSS Selector -->
            <div class="space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label class="text-xs font-bold uppercase tracking-widest text-white/40">Topic / Article Angle</label>
                    <button
                        v-if="!isPro"
                        type="button"
                        @click="loadRssHeadlines"
                        class="inline-flex items-center gap-1.5 text-xs font-bold text-sky-400 hover:text-sky-300 transition"
                    >
                        <i class="fas fa-rss"></i>
                        Pick from Live RSS Feeds ({{ rssFeedsCount }})
                    </button>
                </div>

                <input
                    v-model="topic"
                    type="text"
                    placeholder="e.g. Best Ex-UK Business Laptops for Architectural Firms in Kenya (2026)"
                    class="w-full bg-charcoal border border-white/10 rounded-2xl px-4 py-3 text-sm text-white focus:border-red focus:ring-0 transition"
                />

                <!-- Selected RSS Badge -->
                <div v-if="selectedRssItem" class="flex items-center justify-between bg-sky-500/10 border border-sky-500/20 rounded-xl px-4 py-2 text-xs text-sky-300">
                    <div class="truncate pr-3">
                        <span class="font-bold uppercase text-[10px] mr-2">RSS Context:</span>
                        <span>{{ selectedRssItem.title }}</span>
                        <span class="text-white/40 ml-2">({{ selectedRssItem.source }})</span>
                    </div>
                    <button type="button" @click="clearRssItem" class="text-white/40 hover:text-white shrink-0">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>

            <!-- RSS Headlines Drawer -->
            <div v-if="showRssDrawer" class="bg-charcoal border border-sky-500/30 rounded-2xl p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-sky-300 uppercase tracking-wider">Latest Unused RSS Tech Headlines</span>
                    <button type="button" @click="showRssDrawer = false" class="text-xs text-white/40 hover:text-white">
                        <i class="fas fa-times"></i> Close
                    </button>
                </div>
                <div v-if="rssLoading" class="py-6 text-center text-xs text-white/40">
                    <i class="fas fa-spinner fa-spin mr-2"></i>Fetching fresh headlines from RSS feeds...
                </div>
                <div v-else-if="rssItems.length === 0" class="py-4 text-xs text-white/40">
                    No new RSS headlines available. Check RSS URLs in Admin Settings or enter your own topic above.
                </div>
                <div v-else class="max-h-56 overflow-y-auto space-y-2 pr-1">
                    <button
                        v-for="(item, i) in rssItems"
                        :key="i"
                        type="button"
                        @click="pickRssItem(item)"
                        class="w-full text-left bg-white/[0.03] hover:bg-sky-500/10 border border-white/5 hover:border-sky-500/30 rounded-xl p-3 transition"
                    >
                        <div class="text-xs font-bold text-white">{{ item.title }}</div>
                        <div class="text-[11px] text-white/40 line-clamp-1 mt-0.5">{{ item.source }} • {{ item.summary }}</div>
                    </button>
                </div>
            </div>

            <!-- Brief Notes -->
            <div class="space-y-2">
                <label class="text-xs font-bold uppercase tracking-widest text-white/40">Content Brief / Key Points (Optional)</label>
                <textarea
                    v-model="notes"
                    rows="3"
                    placeholder="Key talking points, products to highlight, pricing insights, or customer questions to answer..."
                    class="w-full bg-charcoal border border-white/10 rounded-2xl p-4 text-sm text-white focus:border-red focus:ring-0 transition"
                ></textarea>
            </div>

            <!-- Editorial Controls Grid -->
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <div class="space-y-1.5">
                    <label class="text-[11px] font-bold uppercase tracking-widest text-white/40">Article Length</label>
                    <select v-model="length" class="w-full bg-charcoal border border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-white focus:border-red focus:ring-0">
                        <option value="short">Short (~500 words)</option>
                        <option value="medium">Medium (~1,000 words)</option>
                        <option value="long">Long Deep-Dive (~1,800 words)</option>
                    </select>
                </div>

                <div class="space-y-1.5">
                    <label class="text-[11px] font-bold uppercase tracking-widest text-white/40">Tone &amp; Style</label>
                    <select v-model="tone" class="w-full bg-charcoal border border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-white focus:border-red focus:ring-0">
                        <option value="professional">Professional &amp; Authoritative</option>
                        <option value="conversational">Conversational &amp; Friendly</option>
                        <option value="technical">Deeply Technical</option>
                        <option value="buyers_guide">Practical Buyer's Guide</option>
                        <option value="editorial">Editorial &amp; Analytical</option>
                    </select>
                </div>

                <div class="space-y-1.5">
                    <label class="text-[11px] font-bold uppercase tracking-widest text-white/40">Reader Expertise</label>
                    <select v-model="expertise" class="w-full bg-charcoal border border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-white focus:border-red focus:ring-0">
                        <option value="beginner">Beginner (Everyday Buyers)</option>
                        <option value="intermediate">Intermediate (Tech-Savvy)</option>
                        <option value="expert">Expert (IT Architects &amp; CTOs)</option>
                    </select>
                </div>

                <div class="space-y-1.5 sm:col-span-2">
                    <label class="text-[11px] font-bold uppercase tracking-widest text-white/40">Target Market / Audience</label>
                    <input
                        v-model="targetMarket"
                        list="target-market-presets"
                        type="text"
                        placeholder="e.g. SMEs & Startups, Creative Professionals"
                        class="w-full bg-charcoal border border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-white focus:border-red focus:ring-0"
                    />
                    <datalist id="target-market-presets">
                        <option v-for="m in marketPresets" :key="m" :value="m"></option>
                    </datalist>
                </div>

                <div class="space-y-1.5">
                    <label class="text-[11px] font-bold uppercase tracking-widest text-white/40">Geographic Location Focus</label>
                    <input
                        v-model="location"
                        type="text"
                        placeholder="e.g. Nairobi, Kenya"
                        class="w-full bg-charcoal border border-white/10 rounded-xl px-3.5 py-2.5 text-sm text-white focus:border-red focus:ring-0"
                    />
                </div>
            </div>

            <!-- Featured Image Resolution Controls -->
            <div class="pt-2 border-t border-white/5 flex flex-wrap items-center justify-between gap-4">
                <div class="flex flex-wrap items-center gap-4">
                    <label class="flex items-center gap-2.5 text-xs text-white/70 cursor-pointer select-none">
                        <input
                            type="checkbox"
                            v-model="includeImage"
                            class="rounded border-white/20 bg-charcoal text-red focus:ring-0"
                        />
                        <span>{{ isPro ? 'Auto-generate AI featured image' : 'Auto-match free stock featured image' }}</span>
                    </label>

                    <button
                        type="button"
                        @click="searchStock"
                        class="text-xs font-bold text-sky-400 hover:text-sky-300 flex items-center gap-1.5 transition"
                    >
                        <i class="fas fa-images"></i>
                        Pick Stock Photo (Unsplash / Wikimedia)
                    </button>

                    <button
                        type="button"
                        @click="generateFeaturedImageOnly"
                        :disabled="generatingImage"
                        class="text-xs font-bold text-amber-400 hover:text-amber-300 flex items-center gap-1.5 transition disabled:opacity-40"
                    >
                        <i :class="generatingImage ? 'fas fa-spinner fa-spin' : (isPro ? 'fas fa-sparkles' : 'fas fa-bolt')"></i>
                        {{ generatingImage ? 'Working...' : (isPro ? 'Generate AI Image Only' : 'Auto-Match Image Only') }}
                    </button>
                </div>

                <button
                    type="button"
                    @click="generateArticle"
                    :disabled="generatingArticle"
                    class="inline-flex items-center gap-2.5 bg-red hover:bg-red-light disabled:opacity-50 text-white px-7 py-3 rounded-2xl text-xs font-black uppercase tracking-widest transition shadow-lg shadow-red/25"
                >
                    <i :class="generatingArticle ? 'fas fa-spinner fa-spin' : 'fas fa-wand-magic-sparkles'"></i>
                    {{ generatingArticle ? 'Writing into Editor...' : 'Generate Blog Article' }}
                </button>
            </div>

            <!-- Inline Stock Picker Grid -->
            <div v-if="showStockDrawer" class="bg-charcoal border border-sky-500/30 rounded-2xl p-4 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex-1 flex gap-2">
                        <input
                            v-model="stockQuery"
                            @keyup.enter="searchStock"
                            type="text"
                            placeholder="Search stock image keywords..."
                            class="flex-1 bg-charcoal-light border border-white/10 rounded-xl px-3 py-2 text-xs text-white focus:border-sky-400 focus:ring-0"
                        />
                        <button
                            type="button"
                            @click="searchStock"
                            :disabled="stockLoading"
                            class="px-4 py-2 bg-sky-600 hover:bg-sky-500 text-white rounded-xl text-xs font-bold"
                        >
                            {{ stockLoading ? 'Searching...' : 'Search' }}
                        </button>
                    </div>
                    <button type="button" @click="showStockDrawer = false" class="text-xs text-white/40 hover:text-white px-2">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div v-if="stockImages.length > 0" class="grid grid-cols-3 sm:grid-cols-6 gap-2.5">
                    <button
                        v-for="img in stockImages"
                        :key="img.id"
                        type="button"
                        @click="chooseStockImage(img)"
                        :disabled="generatingImage"
                        class="group relative aspect-video rounded-xl overflow-hidden border border-white/10 hover:border-sky-400 transition"
                    >
                        <img :src="img.thumb" :alt="img.alt" class="w-full h-full object-cover" />
                        <span class="absolute inset-x-0 bottom-0 bg-black/75 text-[9px] text-white px-1.5 py-0.5 truncate opacity-0 group-hover:opacity-100 transition">
                            {{ img.credit }}
                        </span>
                    </button>
                </div>
                <p v-else-if="!stockLoading" class="text-xs text-white/40">No images matched — try broader keywords like "server rack", "laptop office", or "sound system".</p>
            </div>
        </div>
    </div>
</template>
