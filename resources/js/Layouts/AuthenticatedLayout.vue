<script setup>
import { ref } from 'vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import NavLink from '@/Components/NavLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';

const showingNavigationDropdown = ref(false);
const showBuyModal = ref(false);

const buyForm = useForm({
    amount: 10,
});

const submitBuy = () => {
    buyForm.post(route('credits.buy'), {
        onSuccess: () => {
            showBuyModal.value = false;
        },
    });
};
</script>

<template>
    <div>
        <div class="min-h-screen bg-slate-950 text-slate-100 selection:bg-indigo-500 selection:text-white">
            <nav class="border-b border-slate-800 bg-slate-900/80 backdrop-blur sticky top-0 z-40">
                <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div class="flex h-16 justify-between items-center">
                        <div class="flex items-center space-x-6">
                            <!-- Logo / Brand -->
                            <Link :href="route('generations.index')" class="flex items-center space-x-2">
                                <div class="w-8 h-8 rounded-lg bg-gradient-to-tr from-indigo-500 to-violet-500 flex items-center justify-center font-bold text-white shadow-lg shadow-indigo-500/20">
                                    P
                                </div>
                                <span class="font-bold text-lg bg-clip-text text-transparent bg-gradient-to-r from-white to-slate-400">
                                    Pixelforge Studio
                                </span>
                            </Link>

                            <!-- Navigation Links -->
                            <div class="hidden sm:flex sm:space-x-4">
                                <NavLink
                                    :href="route('generations.index')"
                                    :active="route().current('generations.index')"
                                    class="text-sm font-medium text-slate-300 hover:text-white transition"
                                >
                                    Image Generator
                                </NavLink>
                                <NavLink
                                    :href="route('admin.report')"
                                    :active="route().current('admin.report')"
                                    class="text-sm font-medium text-slate-300 hover:text-white transition"
                                >
                                    Admin Report
                                </NavLink>
                            </div>
                        </div>

                        <!-- Right Side Actions: Balance & User Menu -->
                        <div class="hidden sm:flex sm:items-center sm:space-x-4">
                            <!-- Credit Balance Pill -->
                            <div class="flex items-center space-x-2 bg-slate-800/90 border border-slate-700 rounded-full px-3 py-1.5 shadow-inner">
                                <span class="text-xs uppercase tracking-wider text-slate-400 font-medium">Balance:</span>
                                <span class="font-mono font-semibold text-emerald-400 text-sm">
                                    ${{ Number($page.props.auth?.user?.credit_balance || 0).toFixed(4) }}
                                </span>
                                <button
                                    @click="showBuyModal = true"
                                    type="button"
                                    class="ml-1 text-xs bg-indigo-600 hover:bg-indigo-500 text-white rounded-full px-2 py-0.5 transition font-medium"
                                >
                                    + Add
                                </button>
                            </div>

                            <!-- Settings Dropdown -->
                            <div class="relative">
                                <Dropdown align="right" width="48">
                                    <template #trigger>
                                        <button
                                            type="button"
                                            class="inline-flex items-center rounded-lg border border-slate-800 bg-slate-800 px-3 py-1.5 text-sm font-medium text-slate-300 hover:text-white focus:outline-none transition"
                                        >
                                            {{ $page.props.auth.user.name }}
                                            <svg class="ml-2 h-4 w-4 text-slate-400" viewBox="0 0 20 20" fill="currentColor">
                                                <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                    </template>

                                    <template #content>
                                        <div class="bg-slate-800 border border-slate-700 rounded-md overflow-hidden">
                                            <DropdownLink :href="route('profile.edit')" class="text-slate-300 hover:bg-slate-700">
                                                Profile
                                            </DropdownLink>
                                            <DropdownLink :href="route('logout')" method="post" as="button" class="text-slate-300 hover:bg-slate-700">
                                                Log Out
                                            </DropdownLink>
                                        </div>
                                    </template>
                                </Dropdown>
                            </div>
                        </div>

                        <!-- Mobile Hamburger -->
                        <div class="flex items-center sm:hidden">
                            <button
                                @click="showingNavigationDropdown = !showingNavigationDropdown"
                                class="p-2 text-slate-400 hover:text-white"
                            >
                                <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                                    <path :class="{ hidden: showingNavigationDropdown, 'inline-flex': !showingNavigationDropdown }" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                                    <path :class="{ hidden: !showingNavigationDropdown, 'inline-flex': showingNavigationDropdown }" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Mobile Menu -->
                <div :class="{ block: showingNavigationDropdown, hidden: !showingNavigationDropdown }" class="sm:hidden border-t border-slate-800 bg-slate-900 px-4 py-3 space-y-2">
                    <ResponsiveNavLink :href="route('generations.index')" :active="route().current('generations.index')">
                        Image Generator
                    </ResponsiveNavLink>
                    <ResponsiveNavLink :href="route('admin.report')" :active="route().current('admin.report')">
                        Admin Report
                    </ResponsiveNavLink>
                    <div class="pt-3 border-t border-slate-800 flex justify-between items-center">
                        <span class="text-xs text-slate-400">Balance: ${{ Number($page.props.auth?.user?.credit_balance || 0).toFixed(4) }}</span>
                        <button @click="showBuyModal = true" class="text-xs bg-indigo-600 text-white px-2 py-1 rounded">Buy Credits</button>
                    </div>
                </div>
            </nav>

            <!-- Page Heading Slot -->
            <header v-if="$slots.header" class="border-b border-slate-800/60 bg-slate-900/40">
                <div class="mx-auto max-w-7xl px-4 py-4 sm:px-6 lg:px-8">
                    <slot name="header" />
                </div>
            </header>

            <!-- Page Content -->
            <main>
                <slot />
            </main>
        </div>

        <!-- Buy Credits Modal (Stretch Goal) -->
        <div v-if="showBuyModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 backdrop-blur-sm p-4">
            <div class="bg-slate-900 border border-slate-700 rounded-2xl max-w-md w-full p-6 shadow-2xl">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-lg font-bold text-white flex items-center space-x-2">
                        <span>💳</span>
                        <span>Add Credits (Mock Wallet)</span>
                    </h3>
                    <button @click="showBuyModal = false" class="text-slate-400 hover:text-white text-xl">✕</button>
                </div>
                <p class="text-xs text-slate-400 mb-6">
                    Credits are US dollars used to pay Pixelforge provider costs + 25% platform markup. Select an amount to instantly recharge your account.
                </p>

                <div class="grid grid-cols-2 gap-3 mb-6">
                    <button
                        v-for="amt in [5, 10, 25, 50]"
                        :key="amt"
                        @click="buyForm.amount = amt"
                        type="button"
                        :class="buyForm.amount === amt ? 'border-indigo-500 bg-indigo-600/20 text-white' : 'border-slate-700 bg-slate-800 text-slate-300'"
                        class="p-4 rounded-xl border text-center font-bold text-lg hover:border-slate-500 transition"
                    >
                        ${{ amt }}.00
                    </button>
                </div>

                <div class="flex justify-end space-x-3">
                    <button
                        @click="showBuyModal = false"
                        type="button"
                        class="px-4 py-2 text-sm text-slate-400 hover:text-white rounded-lg transition"
                    >
                        Cancel
                    </button>
                    <button
                        @click="submitBuy"
                        :disabled="buyForm.processing"
                        type="button"
                        class="px-5 py-2 text-sm bg-gradient-to-r from-indigo-500 to-violet-600 hover:from-indigo-600 hover:to-violet-700 text-white font-semibold rounded-lg shadow-lg shadow-indigo-500/25 transition disabled:opacity-50"
                    >
                        Recharge ${{ buyForm.amount }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
