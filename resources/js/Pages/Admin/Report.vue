<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    startDate: String,
    endDate: String,
    dailyRecords: Array,
    userBreakdown: Array,
    pixelforgeUsage: Object,
    summary: Object,
});

const start = ref(props.startDate);
const end = ref(props.endDate);

const filterDateRange = () => {
    router.get(route('admin.report'), {
        start_date: start.value,
        end_date: end.value,
    }, { preserveState: true });
};
</script>

<template>
    <Head title="Operator Reconciliation Report" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h2 class="text-xl font-bold tracking-tight text-white flex items-center space-x-2">
                        <span>📊</span>
                        <span>Operator Reconciliation & Financial Report</span>
                    </h2>
                    <p class="text-xs text-slate-400 mt-1">
                        Reconciles local user charges vs Pixelforge provider billing (`GET /v1/usage`) and monitors profit margins.
                    </p>
                </div>

                <!-- Date Range Filter -->
                <form @submit.prevent="filterDateRange" class="flex items-center gap-2 text-xs">
                    <input
                        v-model="start"
                        type="date"
                        class="bg-slate-900 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-white"
                    />
                    <span class="text-slate-500">to</span>
                    <input
                        v-model="end"
                        type="date"
                        class="bg-slate-900 border border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-white"
                    />
                    <button
                        type="submit"
                        class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg font-medium transition"
                    >
                        Filter
                    </button>
                </form>
            </div>
        </template>

        <div class="py-8">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 space-y-8">

                <!-- 4 SUMMARY CARDS -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-lg">
                        <div class="text-xs text-slate-400 uppercase tracking-wider font-medium">Total Generations</div>
                        <div class="text-2xl font-bold font-mono text-white mt-2">{{ summary.total_generations }}</div>
                        <div class="text-[11px] text-slate-500 mt-1">Requested across platform</div>
                    </div>

                    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-lg">
                        <div class="text-xs text-slate-400 uppercase tracking-wider font-medium">Provider Costs (Pixelforge)</div>
                        <div class="text-2xl font-bold font-mono text-rose-400 mt-2">${{ summary.total_provider_cost.toFixed(6) }}</div>
                        <div class="text-[11px] text-slate-500 mt-1">What Pixelforge charged us</div>
                    </div>

                    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-lg">
                        <div class="text-xs text-slate-400 uppercase tracking-wider font-medium">User Spend (Gross Billed)</div>
                        <div class="text-2xl font-bold font-mono text-indigo-400 mt-2">${{ summary.total_user_spend.toFixed(6) }}</div>
                        <div class="text-[11px] text-slate-500 mt-1">Cost + 25% markup charged</div>
                    </div>

                    <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-5 shadow-lg">
                        <div class="text-xs text-slate-400 uppercase tracking-wider font-medium">Net Profit Margin</div>
                        <div class="text-2xl font-bold font-mono text-emerald-400 mt-2">${{ summary.total_profit.toFixed(6) }}</div>
                        <div class="text-[11px] text-emerald-500/80 mt-1">Exact 20% margin on gross</div>
                    </div>
                </div>

                <!-- SECTION 1: DAILY RECONCILIATION TABLE -->
                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-6 shadow-xl backdrop-blur space-y-4">
                    <div class="flex justify-between items-center">
                        <h3 class="text-base font-semibold text-white">Daily Financial Breakdown</h3>
                        <span class="text-xs text-slate-500 font-mono">Timezone: UTC</span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-slate-800 text-slate-400 uppercase tracking-wider">
                                <tr>
                                    <th class="py-3 px-4">Date</th>
                                    <th class="py-3 px-4">Generations</th>
                                    <th class="py-3 px-4">Provider Cost</th>
                                    <th class="py-3 px-4">User Spend (+25%)</th>
                                    <th class="py-3 px-4">Platform Profit</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/60 font-mono">
                                <tr v-if="dailyRecords.length === 0">
                                    <td colspan="5" class="py-8 text-center text-slate-500 font-sans">
                                        No generations recorded in this date range.
                                    </td>
                                </tr>
                                <tr v-for="d in dailyRecords" :key="d.date" class="hover:bg-slate-800/30 transition">
                                    <td class="py-3 px-4 text-white font-medium">{{ d.date }}</td>
                                    <td class="py-3 px-4 text-slate-300">
                                        {{ d.total_generations }}
                                        <span class="text-[10px] text-slate-500 font-sans">({{ d.successful_generations }} succeeded, {{ d.failed_generations }} failed)</span>
                                    </td>
                                    <td class="py-3 px-4 text-rose-400">${{ Number(d.provider_cost).toFixed(6) }}</td>
                                    <td class="py-3 px-4 text-indigo-300 font-semibold">${{ Number(d.user_spend).toFixed(6) }}</td>
                                    <td class="py-3 px-4 text-emerald-400 font-bold">${{ Number(d.profit).toFixed(6) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- SECTION 2: PER-USER CREDIT SPEND BREAKDOWN -->
                <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-6 shadow-xl backdrop-blur space-y-4">
                    <h3 class="text-base font-semibold text-white">Per-User Usage & Margin Report</h3>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-slate-800 text-slate-400 uppercase tracking-wider">
                                <tr>
                                    <th class="py-3 px-4">User Name</th>
                                    <th class="py-3 px-4">Email</th>
                                    <th class="py-3 px-4">Generations</th>
                                    <th class="py-3 px-4">Provider Cost</th>
                                    <th class="py-3 px-4">Billed Spend</th>
                                    <th class="py-3 px-4">Profit</th>
                                    <th class="py-3 px-4">Remaining Balance</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/60 font-mono">
                                <tr v-for="u in userBreakdown" :key="u.id" class="hover:bg-slate-800/30 transition">
                                    <td class="py-3 px-4 font-sans text-white font-medium">{{ u.name }}</td>
                                    <td class="py-3 px-4 text-slate-400 font-sans">{{ u.email }}</td>
                                    <td class="py-3 px-4 text-slate-300">{{ u.generations_count }}</td>
                                    <td class="py-3 px-4 text-rose-400">${{ Number(u.provider_cost).toFixed(6) }}</td>
                                    <td class="py-3 px-4 text-indigo-300 font-semibold">${{ Number(u.user_spend).toFixed(6) }}</td>
                                    <td class="py-3 px-4 text-emerald-400 font-bold">${{ Number(u.profit).toFixed(6) }}</td>
                                    <td class="py-3 px-4 text-emerald-300 font-semibold">${{ Number(u.current_balance).toFixed(4) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- SECTION 3: OFFICIAL PIXELFORGE GET /v1/usage RECONCILIATION -->
                <div v-if="pixelforgeUsage && pixelforgeUsage.data" class="bg-slate-900/90 border border-slate-800 rounded-2xl p-6 shadow-xl backdrop-blur space-y-4">
                    <div class="flex justify-between items-center">
                        <div>
                            <h3 class="text-base font-semibold text-white flex items-center space-x-2">
                                <span>🔍</span>
                                <span>Live Pixelforge Provider Audit (GET /v1/usage)</span>
                            </h3>
                            <p class="text-xs text-slate-400">Direct source-of-truth records reported by Pixelforge API for comparison.</p>
                        </div>
                        <span class="text-xs font-mono bg-emerald-500/10 text-emerald-400 px-3 py-1 rounded-full border border-emerald-500/20">
                            Reconciled Live
                        </span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-slate-800 text-slate-400 uppercase tracking-wider">
                                <tr>
                                    <th class="py-3 px-4">Date</th>
                                    <th class="py-3 px-4">Generations</th>
                                    <th class="py-3 px-4">In-Text Tokens</th>
                                    <th class="py-3 px-4">In-Img Tokens</th>
                                    <th class="py-3 px-4">Output Tokens</th>
                                    <th class="py-3 px-4">Reasoning Tokens</th>
                                    <th class="py-3 px-4">Reported Cost (USD)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/60 font-mono">
                                <tr v-if="pixelforgeUsage.data.length === 0">
                                    <td colspan="7" class="py-6 text-center text-slate-500 font-sans">
                                        No provider records returned from Pixelforge API for this date window.
                                    </td>
                                </tr>
                                <tr v-for="row in pixelforgeUsage.data" :key="row.date" class="hover:bg-slate-800/30 transition">
                                    <td class="py-3 px-4 text-white font-medium">{{ row.date }}</td>
                                    <td class="py-3 px-4 text-slate-300">{{ row.generations }}</td>
                                    <td class="py-3 px-4 text-slate-400">{{ row.input_text_tokens }}</td>
                                    <td class="py-3 px-4 text-slate-400">{{ row.input_image_tokens }}</td>
                                    <td class="py-3 px-4 text-slate-400">{{ row.output_tokens }}</td>
                                    <td class="py-3 px-4 text-slate-400">{{ row.reasoning_tokens }}</td>
                                    <td class="py-3 px-4 text-rose-400 font-bold">${{ row.cost_usd }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>
    </AuthenticatedLayout>
</template>
