<script setup>
defineProps({
    name: {
        type: String,
        required: true,
    },
    sizeClass: {
        type: String,
        default: 'h-4 w-4 shrink-0',
    },
});
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round"
        :class="sizeClass"
        aria-hidden="true"
    >
        <!-- Portal / App Grid -->
        <template v-if="name === 'portal'">
            <rect x="3" y="3" width="7" height="7" rx="1.5" />
            <rect x="14" y="3" width="7" height="7" rx="1.5" />
            <rect x="3" y="14" width="7" height="7" rx="1.5" />
            <rect x="14" y="14" width="7" height="7" rx="1.5" />
        </template>

        <!-- Dashboard -->
        <template v-else-if="name === 'dashboard'">
            <rect x="3" y="3" width="7" height="9" rx="1.5" />
            <rect x="14" y="3" width="7" height="5" rx="1.5" />
            <rect x="14" y="12" width="7" height="9" rx="1.5" />
            <rect x="3" y="16" width="7" height="5" rx="1.5" />
        </template>

        <!-- Branches / Store -->
        <template v-else-if="name === 'branch'">
            <path d="M3 9.5 4.5 4h15L21 9.5" />
            <path d="M3 9.5a2.5 2.5 0 0 0 5 0 2.5 2.5 0 0 0 5 0 2.5 2.5 0 0 0 5 0 2.5 2.5 0 0 0 3 0" />
            <path d="M5 12v8h14v-8" />
            <path d="M10 20v-5h4v5" />
        </template>

        <!-- Warehouse -->
        <template v-else-if="name === 'warehouse'">
            <path d="M3 21V8l9-5 9 5v13" />
            <path d="M7 21v-8h10v8" />
            <path d="M10 17h4" />
            <path d="M10 13v4" />
        </template>

        <!-- Products / Smartphone -->
        <template v-else-if="name === 'product'">
            <rect x="6" y="2.5" width="12" height="19" rx="2" />
            <path d="M10.5 5.5h3" />
            <circle cx="12" cy="18" r="0.8" fill="currentColor" stroke="none" />
        </template>

        <!-- Categories / Folders -->
        <template v-else-if="name === 'category'">
            <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z" />
            <path d="M3 10h18" />
        </template>

        <!-- Brand / Tag -->
        <template v-else-if="name === 'brand'">
            <path d="M12.5 3H6a3 3 0 0 0-3 3v6.5a2 2 0 0 0 .59 1.41l6.5 6.5a2 2 0 0 0 2.82 0l6.5-6.5a2 2 0 0 0 0-2.82l-6.5-6.5A2 2 0 0 0 12.5 3Z" />
            <circle cx="8" cy="8" r="1.2" fill="currentColor" stroke="none" />
        </template>

        <!-- Unit / Scale -->
        <template v-else-if="name === 'unit'">
            <path d="M4 7h16v10H4z" />
            <path d="M8 7v3" />
            <path d="M12 7v5" />
            <path d="M16 7v3" />
        </template>

        <!-- Company / Building -->
        <template v-else-if="name === 'company'">
            <path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16" />
            <path d="M16 11h2a2 2 0 0 1 2 2v8" />
            <path d="M2 21h20" />
            <path d="M8 7h2" />
            <path d="M8 11h2" />
            <path d="M8 15h2" />
            <path d="M12 7h1" />
            <path d="M12 11h1" />
            <path d="M12 15h1" />
        </template>

        <!-- Users -->
        <template v-else-if="name === 'users'">
            <circle cx="9" cy="8" r="3.5" />
            <path d="M2.5 20a6.5 6.5 0 0 1 13 0" />
            <circle cx="17" cy="9" r="2.5" />
            <path d="M17 14a4.5 4.5 0 0 1 4.5 4.5V20" />
        </template>

        <!-- Roles / Shield -->
        <template v-else-if="name === 'roles'">
            <path d="M12 3 4.5 6v5.5c0 4.6 3.1 8.5 7.5 9.5 4.4-1 7.5-4.9 7.5-9.5V6L12 3Z" />
            <path d="m9.2 12.2 1.9 1.9 3.8-4.1" />
        </template>

        <!-- Sessions / Lock -->
        <template v-else-if="name === 'security'">
            <rect x="4" y="11" width="16" height="10" rx="2" />
            <path d="M8 11V7.5a4 4 0 0 1 8 0V11" />
            <circle cx="12" cy="16" r="1" fill="currentColor" stroke="none" />
        </template>

        <!-- Logout -->
        <template v-else-if="name === 'logout'">
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
            <path d="m16 17 5-5-5-5" />
            <path d="M21 12H9" />
        </template>

        <!-- Menu -->
        <template v-else-if="name === 'menu'">
            <path d="M4 6h16" />
            <path d="M4 12h16" />
            <path d="M4 18h16" />
        </template>

        <!-- Close -->
        <template v-else-if="name === 'close'">
            <path d="M18 6 6 18" />
            <path d="m6 6 12 12" />
        </template>

        <!-- Sidebar Collapse -->
        <template v-else-if="name === 'sidebar-collapse'">
            <rect x="3" y="4" width="18" height="16" rx="2" />
            <path d="M9 4v16" />
            <path d="m16 9-3 3 3 3" />
        </template>

        <!-- Sidebar Expand -->
        <template v-else-if="name === 'sidebar-expand'">
            <rect x="3" y="4" width="18" height="16" rx="2" />
            <path d="M9 4v16" />
            <path d="m14 9 3 3-3 3" />
        </template>

        <!-- Brand Mark -->
        <template v-else-if="name === 'logo'">
            <rect x="3" y="3" width="18" height="18" rx="4" />
            <path d="M8 15V9l4 3 4-3v6" />
        </template>

        <!-- Stock Balances / Boxes -->
        <template v-else-if="name === 'boxes'">
            <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" />
            <path d="m3.3 7 8.7 5 8.7-5" />
            <path d="M12 22V12" />
        </template>

        <!-- Serial / IMEI Scan -->
        <template v-else-if="name === 'barcode'">
            <path d="M3 7V5a2 2 0 0 1 2-2h2" />
            <path d="M17 3h2a2 2 0 0 1 2 2v2" />
            <path d="M21 17v2a2 2 0 0 1-2 2h-2" />
            <path d="M7 21H5a2 2 0 0 1-2-2v-2" />
            <path d="M7 8v8" />
            <path d="M11 8v8" />
            <path d="M15 8v8" />
            <path d="M17 8v8" />
        </template>

        <!-- Stock Movements / Ledger -->
        <template v-else-if="name === 'movements'">
            <path d="M7 16V4m0 0L3 8m4-4 4 4" />
            <path d="M17 8v12m0 0 4-4m-4 4-4-4" />
        </template>

        <!-- Reservations / Bookmark -->
        <template v-else-if="name === 'reservation'">
            <path d="M6 4h12a1 1 0 0 1 1 1v16l-7-4-7 4V5a1 1 0 0 1 1-1Z" />
        </template>

        <!-- Stock Opname / Clipboard -->
        <template v-else-if="name === 'opname'">
            <rect x="8" y="2" width="8" height="4" rx="1" />
            <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
            <path d="m9 14 2 2 4-4" />
        </template>

        <!-- Stock Adjustments / Sliders -->
        <template v-else-if="name === 'adjustment'">
            <path d="M4 21v-7" />
            <path d="M4 10V3" />
            <path d="M12 21v-9" />
            <path d="M12 8V3" />
            <path d="M20 21v-5" />
            <path d="M20 12V3" />
            <path d="M2 14h4" />
            <path d="M10 8h4" />
            <path d="M18 16h4" />
        </template>

        <!-- Search -->
        <template v-else-if="name === 'search'">
            <circle cx="11" cy="11" r="7" />
            <path d="m20 20-3.5-3.5" />
        </template>

        <!-- Chevron Down -->
        <template v-else-if="name === 'chevron'">
            <path d="m6 9 6 6 6-6" />
        </template>

        <!-- Supplier / Truck -->
        <template v-else-if="name === 'supplier'">
            <path d="M10 17h4V5H2v12h3" />
            <path d="M14 8h4l4 4v5h-3" />
            <circle cx="7.5" cy="17.5" r="2.5" />
            <circle cx="16.5" cy="17.5" r="2.5" />
        </template>

        <!-- Purchase Order / Document -->
        <template v-else-if="name === 'order'">
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
            <path d="M14 2v6h6" />
            <path d="M8 13h8" />
            <path d="M8 17h5" />
        </template>

        <!-- Goods Receipt / Package Check -->
        <template v-else-if="name === 'receipt'">
            <path d="M12 22V12" />
            <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4" />
            <path d="m3.3 7 8.7 5 8.7-5" />
            <path d="m15 17 2 2 4-4" />
        </template>

        <!-- Return / Undo -->
        <template v-else-if="name === 'return'">
            <path d="M9 14 4 9l5-5" />
            <path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11" />
        </template>

        <!-- Payable / Credit Card -->
        <template v-else-if="name === 'payable'">
            <rect x="2" y="5" width="20" height="14" rx="2" />
            <path d="M2 10h20" />
            <path d="M6 15h4" />
        </template>

        <!-- POS / Shopping Cart -->
        <template v-else-if="name === 'pos'">
            <circle cx="9" cy="20" r="1.5" />
            <circle cx="18" cy="20" r="1.5" />
            <path d="M2.5 3.5h2.5l2.2 11a1.5 1.5 0 0 0 1.5 1.2h8.8a1.5 1.5 0 0 0 1.46-1.15L20.5 7H6.2" />
        </template>

        <!-- Sales Invoice / Receipt -->
        <template v-else-if="name === 'invoice'">
            <path d="M5 3h14v18l-2.5-1.5L14 21l-2-1.5L10 21l-2.5-1.5L5 21V3Z" />
            <path d="M9 8h6" />
            <path d="M9 12h6" />
            <path d="M9 16h3" />
        </template>

        <!-- Customers / User Circle -->
        <template v-else-if="name === 'customers'">
            <circle cx="12" cy="8.5" r="3.5" />
            <path d="M5 19.5a7 7 0 0 1 14 0" />
        </template>

        <!-- Stock Transfer / Arrows Left-Right -->
        <template v-else-if="name === 'transfer'">
            <path d="M4 8h15m0 0-3.5-3.5M19 8l-3.5 3.5" />
            <path d="M20 16H5m0 0 3.5-3.5M5 16l3.5 3.5" />
        </template>

        <!-- Service / Wrench -->
        <template v-else-if="name === 'wrench'">
            <path d="M14.7 6.3a4 4 0 0 0-5.4 5.4l-5.6 5.6a2 2 0 1 0 2.8 2.8l5.6-5.6a4 4 0 0 0 5.4-5.4l-2.3 2.3-2.8-2.8 2.3-2.3Z" />
        </template>

        <!-- Reports / Bar Chart -->
        <template v-else-if="name === 'chart'">
            <path d="M3 20h18" />
            <rect x="5" y="11" width="3" height="9" rx="0.8" />
            <rect x="10.5" y="6" width="3" height="14" rx="0.8" />
            <rect x="16" y="9" width="3" height="11" rx="0.8" />
        </template>

        <!-- Journal / Book -->
        <template v-else-if="name === 'book'">
            <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" />
            <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z" />
            <path d="M8 7h8" />
            <path d="M8 11h6" />
        </template>

        <!-- Wallet / Expenses -->
        <template v-else-if="name === 'wallet'">
            <path d="M3 7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z" />
            <path d="M16 12h5" />
            <circle cx="16" cy="12" r="1" fill="currentColor" stroke="none" />
        </template>

        <!-- Attendance / Clock Check -->
        <template v-else-if="name === 'attendance'">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 7v5l3 2" />
        </template>
    </svg>
</template>
