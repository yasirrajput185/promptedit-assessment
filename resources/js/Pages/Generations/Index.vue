<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import axios from 'axios';

const props = defineProps({
    generations: Object,
    rates: Object,
    userBalance: Number,
    tokensConfig: Object,
});

// Form state
const form = useForm({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [],
});

const newImageUrl = ref('');
const selectedImageModal = ref(null);

const addReferenceImage = () => {
    if (newImageUrl.value && form.reference_images.length < 4) {
        form.reference_images.push(newImageUrl.value.trim());
        newImageUrl.value = '';
    }
};

const removeReferenceImage = (index) => {
    form.reference_images.splice(index, 1);
};

const insertKeyword = (kw) => {
    if (!form.prompt.includes(kw)) {
        form.prompt = form.prompt ? `${form.prompt} ${kw}` : kw;
    }
};

// ==========================================
// LIVE PRICING & TOKEN ESTIMATOR ENGINE
// ==========================================
const estimate = computed(() => {
    const promptLen = form.prompt ? form.prompt.length : 0;
    const charsPerToken = props.tokensConfig?.charactersPerTextToken || 4;
    const variancePercent = props.tokensConfig?.textTokenVariancePercent || 15;
    const tokensPerImg = props.tokensConfig?.perReferenceImage || 765;

    // 1. Input text tokens with 15% variance
    const baseTextTokens = Math.ceil(promptLen / charsPerToken);
    const textTokens = Math.ceil(baseTextTokens * (100 + variancePercent) / 100);

    // 2. Input image tokens
    const imageTokens = form.reference_images.length * tokensPerImg;

    // 3. Output tokens
    const outputTokens = props.tokensConfig?.output?.[form.quality]?.[form.size] || 1100;

    // 4. Reasoning tokens (conservative maximum estimate)
    const reasoningTokens = props.tokensConfig?.reasoning?.[form.quality]?.[1] || 2000;

    const totalTokens = textTokens + imageTokens + outputTokens + reasoningTokens;

    const textRate = parseFloat(props.rates?.input_text_tokens || '5.00');
    const imageRate = parseFloat(props.rates?.input_image_tokens || '10.00');
    const outputRate = parseFloat(props.rates?.output_tokens || '40.00');
    const reasoningRate = parseFloat(props.rates?.reasoning_tokens || '12.50');

    const textCost = (textTokens * textRate) / 1000000;
    const imageCost = (imageTokens * imageRate) / 1000000;
    const outputCost = (outputTokens * outputRate) / 1000000;
    const reasoningCost = (reasoningTokens * reasoningRate) / 1000000;

    const providerCost = textCost + imageCost + outputCost + reasoningCost;
    const markupMultiplier = 1 + ((props.tokensConfig?.markupPercent || 25) / 100);
    const userCost = providerCost * markupMultiplier;

    return {
        textTokens,
        imageTokens,
        outputTokens,
        reasoningTokens,
        totalTokens,
        providerCost: providerCost.toFixed(6),
        userCost: userCost.toFixed(6),
    };
});

const canAfford = computed(() => {
    return props.userBalance >= parseFloat(estimate.value.userCost);
});

const submitGeneration = () => {
    form.post(route('generations.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('prompt', 'reference_images');
        },
    });
};

// ==========================================
// REAL-TIME AUTO-POLLING FOR ACTIVE ITEMS
// ==========================================
let pollTimer = null;

const pollActiveGenerations = async () => {
    const activeItems = (props.generations?.data || []).filter(
        (g) => g.status === 'queued' || g.status === 'processing'
    );

    if (activeItems.length === 0) return;

    for (const item of activeItems) {
        try {
            const res = await axios.get(route('generations.status', item.id));
            if (res.data.status !== item.status) {
                // Status changed, reload data smoothly via Inertia
                router.reload({ only: ['generations', 'userBalance'], preserveScroll: true });
                break;
            }
        } catch (e) {
            console.warn('Poll error:', e);
        }
    }
};

onMounted(() => {
    pollTimer = setInterval(pollActiveGenerations, 3500);
});

onUnmounted(() => {
    if (pollTimer) clearInterval(pollTimer);
});
</script>

<template>
    <Head title="AI Image Studio" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold tracking-tight text-white flex items-center space-x-2">
                        <span>✨</span>
                        <span>Pixelforge Image Generation Studio</span>
                    </h2>
                    <p class="text-xs text-slate-400 mt-1">
                        Token-priced asynchronous generation with live cost estimation and +25% platform markup.
                    </p>
                </div>

                <!-- Test Directive Shortcuts Pill Bar -->
                <div class="flex flex-wrap items-center gap-1.5 bg-slate-900 border border-slate-800 p-1.5 rounded-xl text-xs">
                    <span class="text-slate-400 px-2 font-medium">Test Directives:</span>
                    <button
                        @click="insertKeyword('[succeed]')"
                        type="button"
                        class="px-2 py-0.5 rounded bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 hover:bg-emerald-500/20 font-mono transition"
                    >
                        + [succeed]
                    </button>
                    <button
                        @click="insertKeyword('[fail]')"
                        type="button"
                        class="px-2 py-0.5 rounded bg-rose-500/10 text-rose-400 border border-rose-500/20 hover:bg-rose-500/20 font-mono transition"
                    >
                        + [fail]
                    </button>
                    <button
                        @click="insertKeyword('[duplicate]')"
                        type="button"
                        class="px-2 py-0.5 rounded bg-amber-500/10 text-amber-400 border border-amber-500/20 hover:bg-amber-500/20 font-mono transition"
                    >
                        + [duplicate]
                    </button>
                    <button
                        @click="insertKeyword('[slow]')"
                        type="button"
                        class="px-2 py-0.5 rounded bg-sky-500/10 text-sky-400 border border-sky-500/20 hover:bg-sky-500/20 font-mono transition"
                    >
                        + [slow]
                    </button>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 space-y-8">

                <!-- MAIN WORKSPACE: STUDIO FORM & HISTORY -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                    
                    <!-- LEFT COLUMN: CREATION FORM (5 cols) -->
                    <div class="lg:col-span-5 bg-slate-900/90 border border-slate-800 rounded-2xl p-6 shadow-xl backdrop-blur space-y-6">
                        <div class="border-b border-slate-800 pb-4">
                            <h3 class="text-base font-semibold text-white">Create New Generation</h3>
                            <p class="text-xs text-slate-400">Configure prompt, dimensions and quality.</p>
                        </div>

                        <form @submit.prevent="submitGeneration" class="space-y-5">
                            <!-- Prompt Input -->
                            <div>
                                <div class="flex justify-between items-center mb-1.5">
                                    <label class="text-xs font-semibold text-slate-300 uppercase tracking-wider">Prompt</label>
                                    <span class="text-xs font-mono" :class="form.prompt.length > 3800 ? 'text-amber-400' : 'text-slate-500'">
                                        {{ form.prompt.length }} / 4000
                                    </span>
                                </div>
                                <textarea
                                    v-model="form.prompt"
                                    rows="4"
                                    placeholder="e.g. A neon cyberpunk marketplace in Kyoto during monsoon rain, cinematic volumetric lighting, 8k resolution..."
                                    class="w-full rounded-xl bg-slate-950 border border-slate-800 px-4 py-3 text-sm text-slate-200 placeholder-slate-600 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 transition resize-none"
                                    required
                                ></textarea>
                                <div v-if="form.errors.prompt" class="text-xs text-rose-400 mt-1">
                                    {{ form.errors.prompt }}
                                </div>
                            </div>

                            <!-- Size Selector -->
                            <div>
                                <label class="text-xs font-semibold text-slate-300 uppercase tracking-wider block mb-2">Image Dimensions</label>
                                <div class="grid grid-cols-3 gap-2">
                                    <label
                                        v-for="s in [
                                            { id: '1024x1024', label: 'Square', ratio: '1:1', desc: '1024×1024' },
                                            { id: '1536x1024', label: 'Landscape', ratio: '3:2', desc: '1536×1024' },
                                            { id: '1024x1536', label: 'Portrait', ratio: '2:3', desc: '1024×1536' },
                                        ]"
                                        :key="s.id"
                                        class="cursor-pointer border rounded-xl p-3 text-center transition flex flex-col items-center justify-center space-y-1"
                                        :class="form.size === s.id ? 'border-indigo-500 bg-indigo-600/10 text-white shadow-sm' : 'border-slate-800 bg-slate-950/60 text-slate-400 hover:border-slate-700'"
                                    >
                                        <input type="radio" v-model="form.size" :value="s.id" class="sr-only" />
                                        <span class="text-xs font-semibold">{{ s.label }}</span>
                                        <span class="text-[10px] font-mono text-slate-500">{{ s.desc }}</span>
                                    </label>
                                </div>
                            </div>

                            <!-- Quality Selector -->
                            <div>
                                <label class="text-xs font-semibold text-slate-300 uppercase tracking-wider block mb-2">Generation Quality</label>
                                <div class="grid grid-cols-3 gap-2">
                                    <label
                                        v-for="q in [
                                            { id: 'low', label: 'Low', badge: 'Fastest' },
                                            { id: 'medium', label: 'Medium', badge: 'Balanced' },
                                            { id: 'high', label: 'High', badge: 'Detailed' },
                                        ]"
                                        :key="q.id"
                                        class="cursor-pointer border rounded-xl p-2.5 text-center transition"
                                        :class="form.quality === q.id ? 'border-indigo-500 bg-indigo-600/10 text-white' : 'border-slate-800 bg-slate-950/60 text-slate-400 hover:border-slate-700'"
                                    >
                                        <input type="radio" v-model="form.quality" :value="q.id" class="sr-only" />
                                        <div class="text-xs font-semibold capitalize">{{ q.label }}</div>
                                        <div class="text-[10px] text-slate-500">{{ q.badge }}</div>
                                    </label>
                                </div>
                            </div>

                            <!-- Reference Images (Optional, max 4) -->
                            <div>
                                <div class="flex justify-between items-center mb-1.5">
                                    <label class="text-xs font-semibold text-slate-300 uppercase tracking-wider">
                                        Reference Images ({{ form.reference_images.length }}/4)
                                    </label>
                                    <span class="text-[11px] text-slate-500">+765 tokens / img</span>
                                </div>

                                <div v-if="form.reference_images.length < 4" class="flex gap-2 mb-2">
                                    <input
                                        v-model="newImageUrl"
                                        type="url"
                                        placeholder="https://example.com/style.png"
                                        class="flex-1 rounded-lg bg-slate-950 border border-slate-800 px-3 py-1.5 text-xs text-slate-200 placeholder-slate-600 focus:border-indigo-500"
                                        @keydown.enter.prevent="addReferenceImage"
                                    />
                                    <button
                                        @click="addReferenceImage"
                                        type="button"
                                        class="px-3 py-1.5 bg-slate-800 hover:bg-slate-700 text-white rounded-lg text-xs font-medium transition"
                                    >
                                        Add
                                    </button>
                                </div>

                                <div v-if="form.reference_images.length > 0" class="space-y-1.5">
                                    <div
                                        v-for="(img, idx) in form.reference_images"
                                        :key="idx"
                                        class="flex items-center justify-between bg-slate-950 border border-slate-800/80 rounded-lg px-2.5 py-1.5 text-xs"
                                    >
                                        <span class="truncate max-w-[280px] font-mono text-slate-400 text-[11px]">{{ img }}</span>
                                        <button @click="removeReferenceImage(idx)" type="button" class="text-slate-500 hover:text-rose-400 text-xs px-1">✕</button>
                                    </div>
                                </div>
                            </div>

                            <!-- LIVE ESTIMATED COST BREAKDOWN BOX (KEY REQUIREMENT) -->
                            <div class="rounded-xl border border-indigo-500/30 bg-indigo-950/20 p-4 space-y-3">
                                <div class="flex justify-between items-center border-b border-indigo-500/20 pb-2">
                                    <div class="flex items-center space-x-1.5">
                                        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                                        <span class="text-xs font-bold text-slate-200 uppercase tracking-wider">Live Cost Estimator</span>
                                    </div>
                                    <span class="text-[11px] font-mono text-indigo-300">Markup: +25%</span>
                                </div>

                                <div class="grid grid-cols-2 gap-2 text-xs text-slate-400">
                                    <div>Text Tokens: <span class="font-mono text-slate-200">{{ estimate.textTokens }}</span></div>
                                    <div>Image Tokens: <span class="font-mono text-slate-200">{{ estimate.imageTokens }}</span></div>
                                    <div>Output Tokens: <span class="font-mono text-slate-200">{{ estimate.outputTokens }}</span></div>
                                    <div>Reasoning (Max): <span class="font-mono text-slate-200">{{ estimate.reasoningTokens }}</span></div>
                                </div>

                                <div class="pt-2 border-t border-indigo-500/20 flex justify-between items-baseline">
                                    <div class="text-xs text-slate-400">
                                        Provider: <span class="font-mono text-slate-300">${{ estimate.providerCost }}</span>
                                    </div>
                                    <div class="text-right">
                                        <div class="text-[10px] uppercase text-emerald-400 font-semibold tracking-wider">Estimated User Price</div>
                                        <div class="text-lg font-bold font-mono text-white text-emerald-300">
                                            ${{ estimate.userCost }}
                                        </div>
                                    </div>
                                </div>

                                <p class="text-[10px] text-slate-500 italic">
                                    * Upfront price is an estimate. Once completed, exact tokens used are billed. Failed generations cost strictly $0.00.
                                </p>
                            </div>

                            <!-- Submit Button -->
                            <button
                                type="submit"
                                :disabled="form.processing || !canAfford"
                                class="w-full py-3 px-4 rounded-xl font-bold text-sm text-white bg-gradient-to-r from-indigo-500 via-indigo-600 to-violet-600 hover:from-indigo-600 hover:to-violet-700 shadow-lg shadow-indigo-500/25 transition disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center space-x-2"
                            >
                                <svg v-if="form.processing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                </svg>
                                <span>{{ form.processing ? 'Submitting to Pixelforge...' : (canAfford ? 'Generate Image' : 'Insufficient Credits') }}</span>
                            </button>
                        </form>
                    </div>

                    <!-- RIGHT COLUMN: GENERATION HISTORY (7 cols) -->
                    <div class="lg:col-span-7 bg-slate-900/90 border border-slate-800 rounded-2xl p-6 shadow-xl backdrop-blur space-y-6">
                        <div class="flex justify-between items-center border-b border-slate-800 pb-4">
                            <div>
                                <h3 class="text-base font-semibold text-white">Generation History</h3>
                                <p class="text-xs text-slate-400">Live statuses, token accounting, and image outputs.</p>
                            </div>
                            <span class="text-xs bg-slate-800 text-slate-300 px-2.5 py-1 rounded-full font-mono">
                                Total: {{ generations.total || generations.data.length }}
                            </span>
                        </div>

                        <!-- Empty State -->
                        <div v-if="generations.data.length === 0" class="text-center py-16 text-slate-500 space-y-3">
                            <div class="text-4xl">🎨</div>
                            <div class="text-sm font-medium text-slate-400">No generations yet</div>
                            <p class="text-xs max-w-sm mx-auto text-slate-600">
                                Enter a prompt on the left and click "Generate Image" to create your first AI visual!
                            </p>
                        </div>

                        <!-- Generation Cards List -->
                        <div v-else class="space-y-4">
                            <div
                                v-for="gen in generations.data"
                                :key="gen.id"
                                class="bg-slate-950 border border-slate-800/80 rounded-xl p-4 space-y-3 hover:border-slate-700 transition"
                            >
                                <!-- Top Bar: Badges & Costs -->
                                <div class="flex justify-between items-start gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <!-- Status Badge -->
                                        <span
                                            v-if="gen.status === 'succeeded'"
                                            class="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-500/10 text-emerald-400 border border-emerald-500/20"
                                        >
                                            <span>✓</span>
                                            <span>Succeeded</span>
                                        </span>
                                        <span
                                            v-else-if="gen.status === 'processing'"
                                            class="inline-flex items-center space-x-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium bg-sky-500/10 text-sky-400 border border-sky-500/20"
                                        >
                                            <span class="w-1.5 h-1.5 rounded-full bg-sky-400 animate-ping"></span>
                                            <span>Processing</span>
                                        </span>
                                        <span
                                            v-else-if="gen.status === 'queued'"
                                            class="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-500/10 text-amber-400 border border-amber-500/20"
                                        >
                                            <span>⏳</span>
                                            <span>Queued</span>
                                        </span>
                                        <span
                                            v-else-if="gen.status === 'failed'"
                                            class="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-rose-500/10 text-rose-400 border border-rose-500/20"
                                        >
                                            <span>✕</span>
                                            <span>Failed</span>
                                        </span>

                                        <span class="text-[11px] font-mono text-slate-500">{{ gen.size }}</span>
                                        <span class="text-[11px] font-mono uppercase text-slate-500">{{ gen.quality }}</span>
                                        <span class="text-[11px] text-slate-600">{{ gen.created_at }}</span>
                                    </div>

                                    <!-- Price Tag -->
                                    <div class="text-right">
                                        <div v-if="gen.status === 'succeeded'" class="font-mono font-bold text-sm text-emerald-400">
                                            ${{ Number(gen.actual_cost_user).toFixed(6) }}
                                        </div>
                                        <div v-else-if="gen.status === 'failed'" class="font-mono font-bold text-sm text-slate-500 line-through">
                                            $0.000000
                                        </div>
                                        <div v-else class="font-mono text-xs text-indigo-400">
                                            Est: ${{ Number(gen.estimated_cost_user).toFixed(6) }}
                                        </div>
                                    </div>
                                </div>

                                <!-- Prompt Content & Thumbnail -->
                                <div class="flex gap-4 items-start">
                                    <div class="flex-1">
                                        <p class="text-xs text-slate-300 leading-relaxed font-sans">
                                            "{{ gen.prompt }}"
                                        </p>
                                        <p v-if="gen.error_message" class="text-xs text-rose-400 mt-2 font-mono bg-rose-950/30 p-2 rounded border border-rose-900/50">
                                            Error: {{ gen.error_message }}
                                        </p>
                                    </div>

                                    <!-- Image Preview Thumbnail -->
                                    <div v-if="gen.image_url" class="shrink-0">
                                        <img
                                            :src="gen.image_url"
                                            :alt="gen.prompt"
                                            @click="selectedImageModal = gen.image_url"
                                            class="w-20 h-20 rounded-lg object-cover border border-slate-700 cursor-pointer hover:opacity-80 transition shadow"
                                        />
                                    </div>
                                </div>

                                <!-- Token Breakdown Footer -->
                                <div v-if="gen.token_usage" class="pt-2 border-t border-slate-900 text-[10px] font-mono text-slate-500 flex flex-wrap gap-3">
                                    <span>In-Text: {{ gen.token_usage.input_text_tokens }}</span>
                                    <span>In-Img: {{ gen.token_usage.input_image_tokens }}</span>
                                    <span>Out: {{ gen.token_usage.output_tokens }}</span>
                                    <span>Reas: {{ gen.token_usage.reasoning_tokens }}</span>
                                    <span class="text-slate-400 font-semibold">Total: {{ gen.token_usage.total_tokens }} tokens</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <!-- Fullscreen Image Preview Modal -->
        <div
            v-if="selectedImageModal"
            @click="selectedImageModal = null"
            class="fixed inset-0 z-50 bg-black/90 backdrop-blur-md flex items-center justify-center p-4 cursor-pointer"
        >
            <div class="relative max-w-4xl max-h-[90vh]">
                <img :src="selectedImageModal" class="rounded-xl shadow-2xl max-h-[85vh] object-contain mx-auto" />
                <p class="text-center text-xs text-slate-400 mt-3">Click anywhere to close</p>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
