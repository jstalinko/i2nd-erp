<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import NavIcon from '../../Components/NavIcon.vue';
import { buildPortalSections, CATEGORY_STYLES } from '../../config/portalMenus';

const page = usePage();
const searchQuery = ref('');
const selectedCategory = ref('all');
const searchInputRef = ref(null);
const switchingContext = ref(false);

const user = computed(() => page.props.auth?.user ?? null);
const permissions = computed(() => page.props.auth?.permissions ?? []);
const activeContext = computed(() => page.props.activeContext ?? null);
const flashSuccess = computed(() => page.props.flash?.success ?? null);
const flashError = computed(() => page.props.flash?.error ?? null);

const userInitials = computed(() => {
    const name = (user.value?.name ?? '').trim();
    if (!name) {
        return 'U';
    }
    const parts = name.split(/\s+/).filter(Boolean);
    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
});

const greeting = computed(() => {
    const hour = new Date().getHours();
    if (hour < 11) {
        return 'Selamat Pagi';
    }
    if (hour < 15) {
        return 'Selamat Siang';
    }
    if (hour < 18) {
        return 'Selamat Sore';
    }
    return 'Selamat Malam';
});

// Active Branch & Warehouse switcher (compact, for multi-branch/multi-warehouse staff)
const selectedBranchId = ref(activeContext.value?.branch?.id ?? '');
const selectedWarehouseId = ref(activeContext.value?.warehouse?.id ?? '');

watch(
    () => activeContext.value,
    (ctx) => {
        selectedBranchId.value = ctx?.branch?.id ?? '';
        selectedWarehouseId.value = ctx?.warehouse?.id ?? '';
    },
    { deep: true }
);

const accessibleBranches = computed(() => activeContext.value?.accessible_branches ?? []);
const activeSelectableBranches = computed(() =>
    accessibleBranches.value.filter((branch) => branch.is_active)
);
const selectedBranchObj = computed(
    () => accessibleBranches.value.find((branch) => Number(branch.id) === Number(selectedBranchId.value)) ?? null
);
const warehousesForSelectedBranch = computed(() =>
    (selectedBranchObj.value?.warehouses ?? []).filter((wh) => wh.is_active)
);
const canSwitchBranchOrWarehouse = computed(
    () => activeSelectableBranches.value.length > 1 || warehousesForSelectedBranch.value.length > 1
);

function handleBranchChange() {
    const firstActiveWarehouse = warehousesForSelectedBranch.value[0] ?? null;
    selectedWarehouseId.value = firstActiveWarehouse ? firstActiveWarehouse.id : '';
    submitContextSwitch();
}

function submitContextSwitch() {
    if (!selectedBranchId.value) {
        return;
    }

    switchingContext.value = true;
    router.post(
        '/context/switch',
        {
            branch_id: Number(selectedBranchId.value),
            warehouse_id: selectedWarehouseId.value ? Number(selectedWarehouseId.value) : null,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                switchingContext.value = false;
            },
        }
    );
}

const allSections = computed(() =>
    buildPortalSections({
        permissions: permissions.value,
        user: user.value,
    })
);

const totalMenuCount = computed(() =>
    allSections.value.reduce((sum, section) => sum + section.items.length, 0)
);

const filteredSections = computed(() => {
    const query = searchQuery.value.trim().toLowerCase();

    return allSections.value
        .filter((section) => selectedCategory.value === 'all' || section.key === selectedCategory.value)
        .map((section) => {
            if (query === '') {
                return section;
            }

            const sectionMatches =
                section.title.toLowerCase().includes(query) ||
                section.description.toLowerCase().includes(query);

            const matchedItems = sectionMatches
                ? section.items
                : section.items.filter(
                      (item) =>
                          item.label.toLowerCase().includes(query) ||
                          item.subtitle.toLowerCase().includes(query) ||
                          (item.keywords && item.keywords.toLowerCase().includes(query))
                  );

            return {
                ...section,
                items: matchedItems,
            };
        })
        .filter((section) => section.items.length > 0);
});

const visibleMenuCount = computed(() =>
    filteredSections.value.reduce((sum, section) => sum + section.items.length, 0)
);

function styleFor(sectionKey) {
    return CATEGORY_STYLES[sectionKey] ?? CATEGORY_STYLES.settings;
}

function resetFilters() {
    searchQuery.value = '';
    selectedCategory.value = 'all';
}

function logout() {
    router.post('/logout');
}

function handleKeydown(event) {
    if (event.key === '/' && document.activeElement?.tagName !== 'INPUT' && document.activeElement?.tagName !== 'TEXTAREA') {
        event.preventDefault();
        searchInputRef.value?.focus();
    } else if (event.key === 'Escape' && searchQuery.value !== '') {
        searchQuery.value = '';
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <Head title="Portal Menu" />

    <div class="min-h-screen bg-slate-50 text-slate-900">
        <!-- Top Portal Header -->
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
                <!-- Brand -->
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-900 text-indigo-400 shadow-xs">
                        <NavIcon name="logo" size-class="h-6 w-6" />
                    </div>
                    <div>
                        <div class="text-base font-bold tracking-tight text-slate-900">i2ndstore ERP</div>
                        <div class="text-xs text-slate-500">
                            {{ activeContext?.company?.name ?? 'Portal Kerja Staff' }}
                        </div>
                    </div>
                </div>

                <!-- Active User Info & Logout -->
                <div v-if="user" class="flex flex-wrap items-center gap-3">
                    <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50/80 px-3.5 py-2">
                        <div class="relative flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-slate-900 text-xs font-bold text-white">
                            {{ userInitials }}
                            <span
                                :class="[
                                    'absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full border-2 border-white',
                                    user.is_active ? 'bg-emerald-500' : 'bg-rose-500',
                                ]"
                                :title="user.is_active ? 'Status Aktif' : 'Status Nonaktif'"
                            />
                        </div>

                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="truncate text-sm font-semibold text-slate-900">
                                    {{ user.name }}
                                </span>
                                <span
                                    v-if="user.is_active"
                                    class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-800"
                                >
                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500" />
                                    Aktif
                                </span>
                            </div>
                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-slate-600">
                                <span class="rounded bg-indigo-100 px-1.5 py-0.5 text-[11px] font-semibold text-indigo-800">
                                    {{ user.role_name || 'Staff' }}
                                </span>
                                <span v-if="user.username" class="text-slate-500">@{{ user.username }}</span>
                                <span v-else class="truncate text-slate-400">{{ user.email }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <Link
                            href="/account/sessions"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs font-medium text-slate-700 transition-colors hover:bg-slate-50"
                            title="Atur username & ganti password"
                        >
                            <NavIcon name="security" size-class="h-4 w-4 text-slate-500" />
                            <span class="hidden sm:inline">Akun</span>
                        </Link>

                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700 transition-colors hover:bg-rose-100"
                            @click="logout"
                        >
                            <NavIcon name="logout" size-class="h-4 w-4" />
                            <span>Logout</span>
                        </button>
                    </div>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <!-- Flash messages -->
            <div
                v-if="flashSuccess"
                class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800"
            >
                {{ flashSuccess }}
            </div>
            <div
                v-if="flashError"
                class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800"
            >
                {{ flashError }}
            </div>

            <!-- Greeting, Branch Context & Search Hero -->
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs sm:p-6">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h1 class="text-xl font-bold text-slate-900 sm:text-2xl">
                            {{ greeting }}, {{ user?.name }}
                        </h1>
                        <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-600">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="font-medium text-slate-500">Posisi:</span>
                                <span class="font-semibold text-slate-800">{{ user?.role_name }}</span>
                                <span class="text-slate-400">({{ user?.scope_label }})</span>
                            </span>
                            <span class="text-slate-300">•</span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="font-medium text-slate-500">Cabang:</span>
                                <span class="font-semibold text-slate-800">
                                    {{ activeContext?.branch ? `${activeContext.branch.code} — ${activeContext.branch.name}` : 'Belum dipilih' }}
                                </span>
                            </span>
                            <template v-if="activeContext?.warehouse">
                                <span class="text-slate-300">•</span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="font-medium text-slate-500">Gudang:</span>
                                    <span class="font-semibold text-slate-800">
                                        {{ activeContext.warehouse.code }} — {{ activeContext.warehouse.name }}
                                    </span>
                                </span>
                            </template>
                        </div>
                    </div>

                    <!-- Optional multi-branch / multi-warehouse switcher -->
                    <div
                        v-if="canSwitchBranchOrWarehouse"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <select
                            v-model="selectedBranchId"
                            :disabled="switchingContext"
                            aria-label="Pilih cabang aktif"
                            class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-800 focus:border-indigo-500 focus:outline-none"
                            @change="handleBranchChange"
                        >
                            <option
                                v-for="branch in activeSelectableBranches"
                                :key="branch.id"
                                :value="branch.id"
                            >
                                {{ branch.code }} — {{ branch.name }}
                            </option>
                        </select>

                        <select
                            v-if="warehousesForSelectedBranch.length > 0"
                            v-model="selectedWarehouseId"
                            :disabled="switchingContext"
                            aria-label="Pilih gudang aktif"
                            class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-800 focus:border-indigo-500 focus:outline-none"
                            @change="submitContextSwitch"
                        >
                            <option
                                v-for="wh in warehousesForSelectedBranch"
                                :key="wh.id"
                                :value="wh.id"
                            >
                                {{ wh.code }} — {{ wh.name }} ({{ wh.type }})
                            </option>
                        </select>
                    </div>
                </div>

                <!-- Search Bar -->
                <div class="mt-5">
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 text-slate-400">
                            <NavIcon name="search" size-class="h-4 w-4" />
                        </span>
                        <input
                            ref="searchInputRef"
                            v-model="searchQuery"
                            type="text"
                            aria-label="Cari menu portal"
                            placeholder="Cari menu atau fitur... (contoh: kasir, pos, imei, service, transfer, password)"
                            class="w-full rounded-xl border border-slate-300 bg-slate-50/70 py-3 pl-11 pr-24 text-sm text-slate-900 placeholder-slate-400 transition-colors focus:border-indigo-500 focus:bg-white focus:outline-none"
                        />
                        <div class="absolute inset-y-0 right-0 flex items-center gap-2 pr-3">
                            <button
                                v-if="searchQuery"
                                type="button"
                                class="rounded-lg px-2 py-1 text-xs font-medium text-slate-500 hover:bg-slate-200/70 hover:text-slate-800"
                                @click="searchQuery = ''"
                            >
                                Hapus
                            </button>
                            <kbd
                                v-else
                                class="hidden rounded-md border border-slate-200 bg-white px-2 py-0.5 text-[11px] font-medium text-slate-400 sm:inline-block"
                            >
                                /
                            </kbd>
                        </div>
                    </div>

                    <!-- Category Filter Pills -->
                    <div class="mt-3.5 flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            :class="[
                                'rounded-full px-3 py-1.5 text-xs font-medium transition-colors',
                                selectedCategory === 'all'
                                    ? 'bg-slate-900 text-white'
                                    : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-100',
                            ]"
                            @click="selectedCategory = 'all'"
                        >
                            Semua ({{ totalMenuCount }})
                        </button>

                        <button
                            v-for="section in allSections"
                            :key="section.key"
                            type="button"
                            :class="[
                                'inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-medium transition-colors',
                                selectedCategory === section.key
                                    ? 'bg-slate-900 text-white'
                                    : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-100',
                            ]"
                            @click="selectedCategory = section.key"
                        >
                            <span :class="['h-1.5 w-1.5 rounded-full', styleFor(section.key).dot]" />
                            <span>{{ section.title }}</span>
                            <span
                                :class="[
                                    'text-[11px]',
                                    selectedCategory === section.key ? 'text-slate-300' : 'text-slate-400',
                                ]"
                            >
                                {{ section.items.length }}
                            </span>
                        </button>
                    </div>

                    <div
                        v-if="searchQuery.trim() !== ''"
                        class="mt-3 text-xs text-slate-500"
                    >
                        Menampilkan <span class="font-semibold text-slate-800">{{ visibleMenuCount }}</span> dari {{ totalMenuCount }} menu untuk kata kunci
                        "<span class="font-medium text-slate-800">{{ searchQuery }}</span>".
                    </div>
                </div>
            </section>

            <!-- Categorized Square Portal Menu Grid -->
            <div class="space-y-8">
                <section
                    v-for="section in filteredSections"
                    :key="section.key"
                    class="space-y-3.5"
                >
                    <div class="flex flex-wrap items-end justify-between gap-2">
                        <div class="flex items-center gap-2.5">
                            <span :class="['h-2.5 w-2.5 rounded-full', styleFor(section.key).dot]" />
                            <div>
                                <h2 class="text-base font-bold text-slate-900">{{ section.title }}</h2>
                                <p class="text-xs text-slate-500">{{ section.description }}</p>
                            </div>
                        </div>
                        <span class="rounded-full bg-slate-200/70 px-2.5 py-0.5 text-xs font-medium text-slate-600">
                            {{ section.items.length }} menu
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-3.5 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6">
                        <Link
                            v-for="item in section.items"
                            :key="item.href"
                            :href="item.href"
                            :class="[
                                'group flex aspect-square flex-col items-center justify-center rounded-2xl border border-slate-200/90 bg-white p-4 text-center shadow-xs transition-all duration-150 hover:-translate-y-0.5 hover:shadow-md',
                                styleFor(section.key).borderHover,
                            ]"
                        >
                            <div
                                :class="[
                                    'flex h-14 w-14 items-center justify-center rounded-2xl transition-colors duration-150',
                                    styleFor(section.key).iconBg,
                                ]"
                            >
                                <NavIcon :name="item.icon" size-class="h-7 w-7" />
                            </div>
                            <div class="mt-3 text-sm font-semibold leading-snug text-slate-900">
                                {{ item.label }}
                            </div>
                            <div class="mt-1 line-clamp-2 text-[11px] leading-relaxed text-slate-500">
                                {{ item.subtitle }}
                            </div>
                        </Link>
                    </div>
                </section>

                <!-- Empty Search State -->
                <div
                    v-if="filteredSections.length === 0"
                    class="rounded-2xl border border-slate-200 bg-white px-6 py-12 text-center"
                >
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                        <NavIcon name="search" size-class="h-6 w-6" />
                    </div>
                    <h3 class="mt-3 text-sm font-semibold text-slate-900">Menu tidak ditemukan</h3>
                    <p class="mt-1 text-xs text-slate-500">
                        Tidak ada menu yang cocok dengan pencarian "{{ searchQuery }}".
                    </p>
                    <button
                        type="button"
                        class="mt-4 rounded-xl bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800"
                        @click="resetFilters"
                    >
                        Reset Pencarian
                    </button>
                </div>
            </div>
        </main>
    </div>
</template>
