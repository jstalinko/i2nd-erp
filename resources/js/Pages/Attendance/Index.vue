<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import AppLayout from '../../Layouts/AppLayout.vue';

const props = defineProps({
    serverTime: {
        type: Object,
        required: true,
    },
    maxRadiusMeters: {
        type: Number,
        default: 100,
    },
    defaultBranchId: {
        type: [Number, String],
        default: null,
    },
    branches: {
        type: Array,
        default: () => [],
    },
    todayAttendance: {
        type: Object,
        default: null,
    },
    myAttendances: {
        type: Object,
        required: true,
    },
    teamAttendances: {
        type: Object,
        default: null,
    },
    teamSummary: {
        type: Object,
        default: null,
    },
    filters: {
        type: Object,
        required: true,
    },
    canViewAll: {
        type: Boolean,
        default: false,
    },
    canExport: {
        type: Boolean,
        default: false,
    },
    canManageBranches: {
        type: Boolean,
        default: false,
    },
});

const activeTab = ref(props.canViewAll && props.filters.tab === 'team' ? 'team' : 'self');

// Live clock synced to server time
const serverOffsetMs = new Date(props.serverTime.iso).getTime() - Date.now();
const nowTick = ref(Date.now());
let clockTimer = null;

const liveTimeText = computed(() => {
    const dt = new Date(nowTick.value + serverOffsetMs);
    try {
        return new Intl.DateTimeFormat('id-ID', {
            timeZone: props.serverTime.timezone || 'Asia/Jakarta',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false,
        }).format(dt);
    } catch {
        return dt.toTimeString().slice(0, 8);
    }
});

const liveDateText = computed(() => {
    const dt = new Date(nowTick.value + serverOffsetMs);
    try {
        return new Intl.DateTimeFormat('id-ID', {
            timeZone: props.serverTime.timezone || 'Asia/Jakarta',
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }).format(dt);
    } catch {
        return props.serverTime.today;
    }
});

// Selected branch (locked to clocked-in branch if waiting for clock-out)
const selectedBranchId = ref(
    props.todayAttendance?.branch_id ?? props.defaultBranchId ?? props.branches[0]?.id ?? ''
);

watch(
    () => props.todayAttendance?.branch_id,
    (branchId) => {
        if (branchId) {
            selectedBranchId.value = branchId;
        }
    }
);

const selectedBranch = computed(() =>
    props.branches.find((b) => Number(b.id) === Number(selectedBranchId.value)) ?? null
);

const attendancePhase = computed(() => {
    if (!props.todayAttendance) {
        return 'clock_in';
    }
    if (!props.todayAttendance.clock_out_at) {
        return 'clock_out';
    }
    return 'completed';
});

const effectiveRadius = computed(() => {
    const branchRadius = Number(selectedBranch.value?.attendance_radius_meters ?? props.maxRadiusMeters);
    return Math.min(props.maxRadiusMeters, Math.max(10, branchRadius));
});

// GPS Geolocation state
const gpsState = reactive({
    loading: false,
    latitude: null,
    longitude: null,
    accuracy: null,
    updatedAt: null,
    error: '',
});

function calculateDistanceMeters(lat1, lng1, lat2, lng2) {
    const R = 6371000;
    const toRad = (deg) => (deg * Math.PI) / 180;
    const dLat = toRad(lat2 - lat1);
    const dLng = toRad(lng2 - lng1);
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(Math.max(0, 1 - a)));
    return Math.round(R * c * 100) / 100;
}

const branchHasCoordinates = computed(
    () =>
        selectedBranch.value !== null &&
        selectedBranch.value.latitude !== null &&
        selectedBranch.value.longitude !== null
);

const distanceMeters = computed(() => {
    if (!branchHasCoordinates.value || gpsState.latitude === null || gpsState.longitude === null) {
        return null;
    }
    return calculateDistanceMeters(
        Number(gpsState.latitude),
        Number(gpsState.longitude),
        Number(selectedBranch.value.latitude),
        Number(selectedBranch.value.longitude)
    );
});

const isWithinRadius = computed(() => {
    if (distanceMeters.value === null) {
        return false;
    }
    return distanceMeters.value <= effectiveRadius.value;
});

function refreshLocation() {
    if (typeof navigator === 'undefined' || !navigator.geolocation) {
        gpsState.error = 'Browser atau perangkat Anda tidak mendukung akses lokasi GPS.';
        return;
    }

    gpsState.loading = true;
    gpsState.error = '';

    navigator.geolocation.getCurrentPosition(
        (position) => {
            gpsState.latitude = Number(position.coords.latitude.toFixed(7));
            gpsState.longitude = Number(position.coords.longitude.toFixed(7));
            gpsState.accuracy = Math.round(position.coords.accuracy);
            gpsState.updatedAt = new Date().toLocaleTimeString('id-ID', { hour12: false });
            gpsState.loading = false;
        },
        (err) => {
            gpsState.loading = false;
            if (err.code === err.PERMISSION_DENIED) {
                gpsState.error = 'Izin lokasi ditolak. Aktifkan izin lokasi (GPS) di browser/HP Anda lalu coba lagi.';
            } else if (err.code === err.POSITION_UNAVAILABLE) {
                gpsState.error = 'Sinyal GPS tidak tersedia. Pastikan GPS perangkat aktif dan coba di area terbuka.';
            } else if (err.code === err.TIMEOUT) {
                gpsState.error = 'Waktu pengambilan lokasi habis. Klik "Perbarui Lokasi GPS" untuk mencoba lagi.';
            } else {
                gpsState.error = 'Gagal mengambil lokasi GPS.';
            }
        },
        {
            enableHighAccuracy: true,
            timeout: 15000,
            maximumAge: 0,
        }
    );
}

// Selfie Camera state (live WebRTC front camera + native mobile capture="user" fallback)
const videoRef = ref(null);
const nativeCameraInputRef = ref(null);
const cameraStream = ref(null);
const cameraOpen = ref(false);
const cameraLoading = ref(false);
const cameraError = ref('');
const capturedPhotoFile = ref(null);
const capturedPhotoPreviewUrl = ref(null);

const supportsGetUserMedia = computed(
    () => typeof navigator !== 'undefined' && Boolean(navigator.mediaDevices?.getUserMedia)
);

function stopCameraStream() {
    if (cameraStream.value) {
        cameraStream.value.getTracks().forEach((track) => track.stop());
        cameraStream.value = null;
    }
    if (videoRef.value) {
        videoRef.value.srcObject = null;
    }
    cameraOpen.value = false;
}

function clearCapturedPhoto() {
    if (capturedPhotoPreviewUrl.value) {
        URL.revokeObjectURL(capturedPhotoPreviewUrl.value);
    }
    capturedPhotoPreviewUrl.value = null;
    capturedPhotoFile.value = null;
    if (nativeCameraInputRef.value) {
        nativeCameraInputRef.value.value = '';
    }
}

async function openLiveCamera() {
    cameraError.value = '';

    if (!supportsGetUserMedia.value) {
        cameraError.value = 'Kamera langsung browser tidak tersedia (pastikan akses via HTTPS) — gunakan tombol "Kamera HP" di sebelah kanan.';
        return;
    }

    stopCameraStream();
    clearCapturedPhoto();
    cameraLoading.value = true;

    try {
        const stream = await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: { ideal: 'user' },
                width: { ideal: 720 },
                height: { ideal: 960 },
            },
            audio: false,
        });

        cameraStream.value = stream;
        cameraOpen.value = true;
        await nextTick();

        if (videoRef.value) {
            videoRef.value.srcObject = stream;
            await videoRef.value.play();
        }
    } catch (err) {
        stopCameraStream();
        if (err?.name === 'NotAllowedError' || err?.name === 'PermissionDeniedError') {
            cameraError.value = 'Izin kamera ditolak. Berikan izin kamera di browser/HP Anda atau gunakan tombol "Kamera HP".';
        } else {
            cameraError.value = 'Tidak dapat membuka kamera langsung. Gunakan tombol "Kamera HP" untuk mengambil selfie.';
        }
    } finally {
        cameraLoading.value = false;
    }
}

function captureSelfieFromVideo() {
    const video = videoRef.value;
    if (!video || !video.videoWidth || !video.videoHeight) {
        cameraError.value = 'Kamera belum siap. Tunggu sebentar lalu coba lagi.';
        return;
    }

    const maxDim = 960;
    const scale = Math.min(1, maxDim / Math.max(video.videoWidth, video.videoHeight));
    const width = Math.round(video.videoWidth * scale);
    const height = Math.round(video.videoHeight * scale);

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    if (!ctx) {
        return;
    }

    // Mirror horizontally to match front selfie preview
    ctx.translate(width, 0);
    ctx.scale(-1, 1);
    ctx.drawImage(video, 0, 0, width, height);

    canvas.toBlob(
        (blob) => {
            if (!blob) {
                cameraError.value = 'Gagal menyimpan gambar selfie.';
                return;
            }
            const fileName = `selfie-${attendancePhase.value}-${Date.now()}.jpg`;
            const file = new File([blob], fileName, { type: 'image/jpeg' });
            capturedPhotoFile.value = file;
            capturedPhotoPreviewUrl.value = URL.createObjectURL(blob);
            stopCameraStream();
        },
        'image/jpeg',
        0.84
    );
}

function triggerNativeCamera() {
    cameraError.value = '';
    stopCameraStream();
    nativeCameraInputRef.value?.click();
}

function handleNativeCameraFile(event) {
    const file = event.target.files?.[0];
    if (!file) {
        return;
    }

    clearCapturedPhoto();
    capturedPhotoFile.value = file;
    capturedPhotoPreviewUrl.value = URL.createObjectURL(file);
}

// Attendance submission form
const attendanceForm = useForm({
    branch_id: '',
    latitude: null,
    longitude: null,
    photo: null,
    notes: '',
});

const canSubmitAttendance = computed(() => {
    if (attendancePhase.value === 'completed') {
        return false;
    }
    if (!selectedBranch.value || !branchHasCoordinates.value) {
        return false;
    }
    if (gpsState.latitude === null || gpsState.longitude === null || !isWithinRadius.value) {
        return false;
    }
    if (!capturedPhotoFile.value) {
        return false;
    }
    return !attendanceForm.processing;
});

function submitAttendance() {
    if (!canSubmitAttendance.value) {
        return;
    }

    attendanceForm.branch_id = Number(selectedBranchId.value);
    attendanceForm.latitude = gpsState.latitude;
    attendanceForm.longitude = gpsState.longitude;
    attendanceForm.photo = capturedPhotoFile.value;

    const endpoint = attendancePhase.value === 'clock_in' ? '/attendances/clock-in' : '/attendances/clock-out';

    attendanceForm.post(endpoint, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            clearCapturedPhoto();
            attendanceForm.notes = '';
            refreshLocation();
        },
    });
}

// Filters for personal history & team recap
const myFilterForm = reactive({
    my_from: props.filters.my_from ?? '',
    my_to: props.filters.my_to ?? '',
});

const teamFilterForm = reactive({
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
    branch_id: props.filters.branch_id ?? '',
    status: props.filters.status ?? 'all',
    search: props.filters.search ?? '',
});

function applyMyFilters() {
    router.get(
        '/attendances',
        {
            ...teamFilterForm,
            ...myFilterForm,
            tab: 'self',
        },
        { preserveState: true, replace: true }
    );
}

function applyTeamFilters() {
    router.get(
        '/attendances',
        {
            ...myFilterForm,
            ...teamFilterForm,
            tab: 'team',
        },
        { preserveState: true, replace: true }
    );
}

const exportUrl = computed(() => {
    const params = new URLSearchParams();
    if (teamFilterForm.date_from) params.set('date_from', teamFilterForm.date_from);
    if (teamFilterForm.date_to) params.set('date_to', teamFilterForm.date_to);
    if (teamFilterForm.branch_id) params.set('branch_id', teamFilterForm.branch_id);
    if (teamFilterForm.status) params.set('status', teamFilterForm.status);
    if (teamFilterForm.search) params.set('search', teamFilterForm.search);
    return `/attendances/export?${params.toString()}`;
});

// Lightbox modal for inspecting selfies
const photoModal = ref(null);

function openPhotoModal(title, url, subtitle, lat, lng) {
    photoModal.value = { title, url, subtitle, lat, lng };
}

function closePhotoModal() {
    photoModal.value = null;
}

function formatDuration(minutes) {
    if (minutes === null || minutes === undefined) {
        return '-';
    }
    const hrs = Math.floor(minutes / 60);
    const mins = minutes % 60;
    if (hrs === 0) {
        return `${mins} mnt`;
    }
    return `${hrs} jam ${mins} mnt`;
}

function formatDistance(meters) {
    if (meters === null || meters === undefined) {
        return '-';
    }
    return `${Number(meters).toLocaleString('id-ID', { maximumFractionDigits: 1 })} m`;
}

onMounted(() => {
    clockTimer = window.setInterval(() => {
        nowTick.value = Date.now();
    }, 1000);

    if (attendancePhase.value !== 'completed') {
        refreshLocation();
    }
});

onBeforeUnmount(() => {
    if (clockTimer) {
        clearInterval(clockTimer);
    }
    stopCameraStream();
    clearCapturedPhoto();
});
</script>

<template>
    <Head title="Absensi Karyawan" />

    <AppLayout>
        <div class="space-y-6">
            <!-- Header & Live Clock -->
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900">Absensi Karyawan</h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Absen masuk &amp; keluar dengan foto selfie dan validasi GPS maksimal {{ maxRadiusMeters }} meter dari cabang.
                    </p>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-right shadow-xs">
                    <div class="font-mono text-2xl font-bold tracking-tight text-slate-900">{{ liveTimeText }}</div>
                    <div class="text-xs text-slate-500">{{ liveDateText }}</div>
                </div>
            </div>

            <!-- Tabs (when manager/admin has team recap access) -->
            <div v-if="canViewAll" class="flex flex-wrap items-center gap-2 border-b border-slate-200 pb-3">
                <button
                    type="button"
                    :class="[
                        'rounded-lg px-4 py-2 text-sm font-medium transition-colors',
                        activeTab === 'self'
                            ? 'bg-slate-900 text-white'
                            : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50',
                    ]"
                    @click="activeTab = 'self'"
                >
                    Absensi Saya
                </button>
                <button
                    type="button"
                    :class="[
                        'rounded-lg px-4 py-2 text-sm font-medium transition-colors',
                        activeTab === 'team'
                            ? 'bg-slate-900 text-white'
                            : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50',
                    ]"
                    @click="activeTab = 'team'"
                >
                    Rekap Absensi Karyawan
                </button>
            </div>

            <!-- TAB 1: SELF ATTENDANCE -->
            <div v-if="activeTab === 'self'" class="space-y-6">
                <!-- Today's Attendance Status Banner / Completed Summary -->
                <div
                    v-if="todayAttendance"
                    class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-3"
                >
                    <div>
                        <div class="text-xs font-medium uppercase text-slate-500">Absen Masuk Hari Ini</div>
                        <div class="mt-1 flex items-center gap-2">
                            <span class="font-mono text-lg font-bold text-slate-900">
                                {{ todayAttendance.clock_in_time || '-' }}
                            </span>
                            <span
                                v-if="todayAttendance.clock_in_status === 'ON_TIME'"
                                class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                            >
                                Tepat Waktu
                            </span>
                            <span
                                v-else-if="todayAttendance.clock_in_status === 'LATE'"
                                class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
                            >
                                Terlambat {{ todayAttendance.late_minutes }} mnt
                            </span>
                        </div>
                        <div class="mt-1 text-xs text-slate-500">
                            {{ todayAttendance.branch?.name }} · Jarak {{ formatDistance(todayAttendance.clock_in_distance_meters) }}
                        </div>
                        <button
                            v-if="todayAttendance.clock_in_photo_url"
                            type="button"
                            class="mt-2 inline-flex items-center gap-1.5 text-xs font-medium text-blue-700 hover:underline"
                            @click="
                                openPhotoModal(
                                    'Foto Selfie Absen Masuk',
                                    todayAttendance.clock_in_photo_url,
                                    `${todayAttendance.attendance_date} · ${todayAttendance.clock_in_time} · Jarak ${formatDistance(todayAttendance.clock_in_distance_meters)}`,
                                    todayAttendance.clock_in_latitude,
                                    todayAttendance.clock_in_longitude
                                )
                            "
                        >
                            Lihat Foto Masuk
                        </button>
                    </div>

                    <div>
                        <div class="text-xs font-medium uppercase text-slate-500">Absen Keluar Hari Ini</div>
                        <div class="mt-1 flex items-center gap-2">
                            <span class="font-mono text-lg font-bold text-slate-900">
                                {{ todayAttendance.clock_out_time || 'Belum Absen Keluar' }}
                            </span>
                            <span
                                v-if="todayAttendance.clock_out_status === 'ON_TIME'"
                                class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                            >
                                Tepat Waktu
                            </span>
                            <span
                                v-else-if="todayAttendance.clock_out_status === 'EARLY_LEAVE'"
                                class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
                            >
                                Pulang Cepat {{ todayAttendance.early_leave_minutes }} mnt
                            </span>
                        </div>
                        <div v-if="todayAttendance.clock_out_at" class="mt-1 text-xs text-slate-500">
                            Jarak {{ formatDistance(todayAttendance.clock_out_distance_meters) }}
                        </div>
                        <button
                            v-if="todayAttendance.clock_out_photo_url"
                            type="button"
                            class="mt-2 inline-flex items-center gap-1.5 text-xs font-medium text-blue-700 hover:underline"
                            @click="
                                openPhotoModal(
                                    'Foto Selfie Absen Keluar',
                                    todayAttendance.clock_out_photo_url,
                                    `${todayAttendance.attendance_date} · ${todayAttendance.clock_out_time} · Jarak ${formatDistance(todayAttendance.clock_out_distance_meters)}`,
                                    todayAttendance.clock_out_latitude,
                                    todayAttendance.clock_out_longitude
                                )
                            "
                        >
                            Lihat Foto Keluar
                        </button>
                    </div>

                    <div>
                        <div class="text-xs font-medium uppercase text-slate-500">Jadwal &amp; Durasi Kerja</div>
                        <div class="mt-1 font-mono text-sm font-semibold text-slate-900">
                            {{ todayAttendance.scheduled_start_time || '09:00' }} – {{ todayAttendance.scheduled_end_time || '17:00' }}
                        </div>
                        <div class="mt-1 text-xs text-slate-600">
                            Durasi: <span class="font-medium text-slate-900">{{ formatDuration(todayAttendance.work_duration_minutes) }}</span>
                        </div>
                        <div
                            v-if="attendancePhase === 'completed'"
                            class="mt-2 inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800"
                        >
                            Absensi Hari Ini Selesai
                        </div>
                    </div>
                </div>

                <!-- Clock-In / Clock-Out Capture Panel -->
                <div
                    v-if="attendancePhase !== 'completed'"
                    class="rounded-xl border border-slate-200 bg-white p-5 sm:p-6"
                >
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-4">
                        <div>
                            <span
                                :class="[
                                    'inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                    attendancePhase === 'clock_in'
                                        ? 'bg-emerald-100 text-emerald-800'
                                        : 'bg-indigo-100 text-indigo-800',
                                ]"
                            >
                                {{ attendancePhase === 'clock_in' ? 'Absen Masuk Kerja' : 'Absen Keluar Kerja' }}
                            </span>
                            <h2 class="mt-1 text-lg font-bold text-slate-900">
                                {{
                                    attendancePhase === 'clock_in'
                                        ? 'Silakan Absen Masuk'
                                        : 'Silakan Absen Keluar'
                                }}
                            </h2>
                        </div>

                        <Link
                            v-if="canManageBranches && selectedBranch"
                            :href="`/branches/${selectedBranch.id}/edit`"
                            class="text-xs font-medium text-blue-700 hover:text-blue-900 hover:underline"
                        >
                            Atur Jam Kerja / Lokasi Cabang →
                        </Link>
                    </div>

                    <!-- Server validation errors -->
                    <div
                        v-if="
                            attendanceForm.errors.location ||
                            attendanceForm.errors.attendance ||
                            attendanceForm.errors.branch_id ||
                            attendanceForm.errors.photo ||
                            attendanceForm.errors.latitude ||
                            attendanceForm.errors.longitude
                        "
                        class="mt-4 space-y-1 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800"
                    >
                        <p v-if="attendanceForm.errors.location">{{ attendanceForm.errors.location }}</p>
                        <p v-if="attendanceForm.errors.attendance">{{ attendanceForm.errors.attendance }}</p>
                        <p v-if="attendanceForm.errors.branch_id">{{ attendanceForm.errors.branch_id }}</p>
                        <p v-if="attendanceForm.errors.photo">{{ attendanceForm.errors.photo }}</p>
                        <p v-if="attendanceForm.errors.latitude">{{ attendanceForm.errors.latitude }}</p>
                        <p v-if="attendanceForm.errors.longitude">{{ attendanceForm.errors.longitude }}</p>
                    </div>

                    <div class="mt-5 grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <!-- Left Column: Branch Schedule & GPS Radius Check -->
                        <div class="space-y-4">
                            <div>
                                <label for="attendance_branch" class="block text-sm font-medium text-slate-700">
                                    Cabang Bertugas
                                </label>
                                <select
                                    id="attendance_branch"
                                    v-model="selectedBranchId"
                                    :disabled="attendancePhase === 'clock_out' || branches.length === 0"
                                    class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm disabled:bg-slate-100"
                                >
                                    <option v-for="branch in branches" :key="branch.id" :value="branch.id">
                                        {{ branch.code }} — {{ branch.name }} ({{ branch.work_start_time }}–{{ branch.work_end_time }})
                                    </option>
                                </select>
                                <p v-if="attendancePhase === 'clock_out'" class="mt-1 text-xs text-slate-500">
                                    Absen keluar mengikuti cabang tempat Anda melakukan absen masuk.
                                </p>
                            </div>

                            <!-- Selected Branch Schedule Card -->
                            <div
                                v-if="selectedBranch"
                                class="rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="font-semibold text-slate-900">{{ selectedBranch.name }}</div>
                                    <a
                                        v-if="selectedBranch.google_maps_url"
                                        :href="selectedBranch.google_maps_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-xs font-medium text-blue-700 hover:underline"
                                    >
                                        Lihat Lokasi Cabang ↗
                                    </a>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-600">{{ selectedBranch.address }}</p>
                                <div class="mt-3 grid grid-cols-3 gap-2 border-t border-slate-200 pt-3 text-xs">
                                    <div>
                                        <div class="text-slate-500">Jam Masuk</div>
                                        <div class="font-mono font-semibold text-slate-900">
                                            {{ selectedBranch.work_start_time }}
                                        </div>
                                    </div>
                                    <div>
                                        <div class="text-slate-500">Jam Keluar</div>
                                        <div class="font-mono font-semibold text-slate-900">
                                            {{ selectedBranch.work_end_time }}
                                        </div>
                                    </div>
                                    <div>
                                        <div class="text-slate-500">Radius Maks.</div>
                                        <div class="font-mono font-semibold text-slate-900">
                                            {{ effectiveRadius }} m
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- GPS Verification Status Card -->
                            <div class="rounded-lg border border-slate-200 p-4">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="text-sm font-semibold text-slate-800">Verifikasi Lokasi GPS</div>
                                    <button
                                        type="button"
                                        :disabled="gpsState.loading"
                                        class="rounded-md border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-60"
                                        @click="refreshLocation"
                                    >
                                        {{ gpsState.loading ? 'Mencari GPS...' : 'Perbarui Lokasi GPS' }}
                                    </button>
                                </div>

                                <div
                                    v-if="!branchHasCoordinates"
                                    class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs text-amber-800"
                                >
                                    Koordinat latitude &amp; longitude cabang belum diatur. Admin wajib mengisi koordinat cabang di menu <strong>Cabang</strong> terlebih dahulu.
                                </div>

                                <div
                                    v-else-if="gpsState.error"
                                    class="mt-3 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2.5 text-xs text-rose-800"
                                >
                                    {{ gpsState.error }}
                                </div>

                                <div
                                    v-else-if="gpsState.loading"
                                    class="mt-3 text-xs text-slate-500"
                                >
                                    Sedang mengambil posisi GPS perangkat Anda...
                                </div>

                                <div v-else-if="distanceMeters !== null" class="mt-3 space-y-2">
                                    <div
                                        :class="[
                                            'rounded-lg border px-3 py-2.5 text-xs font-semibold',
                                            isWithinRadius
                                                ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                                                : 'border-rose-200 bg-rose-50 text-rose-800',
                                        ]"
                                    >
                                        <span v-if="isWithinRadius">
                                            Dalam Radius Cabang — Jarak {{ formatDistance(distanceMeters) }} (maks. {{ effectiveRadius }} m)
                                        </span>
                                        <span v-else>
                                            Di Luar Radius Cabang — Jarak {{ formatDistance(distanceMeters) }} (maks. {{ effectiveRadius }} m). Absensi tidak diperbolehkan.
                                        </span>
                                    </div>
                                    <div class="flex flex-wrap items-center justify-between gap-2 font-mono text-[11px] text-slate-500">
                                        <span>GPS: {{ gpsState.latitude }}, {{ gpsState.longitude }}</span>
                                        <span v-if="gpsState.accuracy">Akurasi ±{{ gpsState.accuracy }} m</span>
                                        <span v-if="gpsState.updatedAt">Update {{ gpsState.updatedAt }}</span>
                                    </div>
                                </div>

                                <div v-else class="mt-3 text-xs text-slate-500">
                                    Klik "Perbarui Lokasi GPS" untuk mengecek jarak Anda dari cabang.
                                </div>
                            </div>

                            <!-- Optional notes -->
                            <div>
                                <label for="attendance_notes" class="block text-sm font-medium text-slate-700">
                                    Catatan (Opsional)
                                </label>
                                <input
                                    id="attendance_notes"
                                    v-model="attendanceForm.notes"
                                    type="text"
                                    maxlength="500"
                                    placeholder="Contoh: Shift pagi / keterangan jika terlambat"
                                    class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>
                        </div>

                        <!-- Right Column: Selfie Camera Capture -->
                        <div class="space-y-4">
                            <div class="rounded-lg border border-slate-200 p-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <div class="text-sm font-semibold text-slate-800">Foto Selfie Absensi</div>
                                        <p class="text-xs text-slate-500">
                                            Wajib ambil foto selfie langsung menggunakan kamera HP / laptop.
                                        </p>
                                    </div>
                                </div>

                                <p v-if="cameraError" class="mt-2 rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                    {{ cameraError }}
                                </p>

                                <!-- Camera Viewport / Captured Preview -->
                                <div class="mt-3 overflow-hidden rounded-xl border border-slate-200 bg-slate-950">
                                    <div v-if="cameraOpen" class="relative aspect-[4/3] w-full">
                                        <video
                                            ref="videoRef"
                                            autoplay
                                            playsinline
                                            muted
                                            class="h-full w-full -scale-x-100 object-cover"
                                        />
                                    </div>

                                    <div v-else-if="capturedPhotoPreviewUrl" class="relative aspect-[4/3] w-full bg-slate-900">
                                        <img
                                            :src="capturedPhotoPreviewUrl"
                                            alt="Preview Selfie Absensi"
                                            class="h-full w-full object-cover"
                                        />
                                    </div>

                                    <div
                                        v-else
                                        class="flex aspect-[4/3] flex-col items-center justify-center gap-2 bg-slate-100 p-6 text-center text-slate-500"
                                    >
                                        <svg
                                            xmlns="http://www.w3.org/2000/svg"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.6"
                                            class="h-10 w-10 text-slate-400"
                                        >
                                            <path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3Z" />
                                            <circle cx="12" cy="13" r="3" />
                                        </svg>
                                        <div class="text-xs font-medium text-slate-600">Belum ada foto selfie</div>
                                        <div class="text-[11px] text-slate-500">
                                            Klik tombol di bawah untuk membuka kamera selfie.
                                        </div>
                                    </div>
                                </div>

                                <!-- Hidden native mobile camera input (supports iOS & Android front camera directly) -->
                                <input
                                    ref="nativeCameraInputRef"
                                    type="file"
                                    accept="image/*"
                                    capture="user"
                                    class="hidden"
                                    @change="handleNativeCameraFile"
                                />

                                <!-- Camera Controls -->
                                <div class="mt-3 flex flex-wrap items-center gap-2">
                                    <template v-if="cameraOpen">
                                        <button
                                            type="button"
                                            class="flex-1 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700"
                                            @click="captureSelfieFromVideo"
                                        >
                                            Ambil Foto Selfie
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                            @click="stopCameraStream"
                                        >
                                            Tutup Kamera
                                        </button>
                                    </template>

                                    <template v-else-if="capturedPhotoPreviewUrl">
                                        <button
                                            type="button"
                                            class="flex-1 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                            @click="openLiveCamera"
                                        >
                                            Ulangi (Kamera Langsung)
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                            @click="triggerNativeCamera"
                                        >
                                            Kamera HP
                                        </button>
                                    </template>

                                    <template v-else>
                                        <button
                                            type="button"
                                            :disabled="cameraLoading"
                                            class="flex-1 rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                                            @click="openLiveCamera"
                                        >
                                            {{ cameraLoading ? 'Membuka Kamera...' : 'Buka Kamera Selfie' }}
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                            @click="triggerNativeCamera"
                                        >
                                            Kamera HP
                                        </button>
                                    </template>
                                </div>
                            </div>

                            <!-- Submit CTA -->
                            <div class="space-y-2">
                                <button
                                    type="button"
                                    :disabled="!canSubmitAttendance"
                                    :class="[
                                        'w-full rounded-xl px-5 py-3 text-sm font-semibold text-white shadow-xs transition disabled:cursor-not-allowed disabled:opacity-50',
                                        attendancePhase === 'clock_in'
                                            ? 'bg-emerald-600 hover:bg-emerald-700'
                                            : 'bg-indigo-600 hover:bg-indigo-700',
                                    ]"
                                    @click="submitAttendance"
                                >
                                    <span v-if="attendanceForm.processing">Menyimpan Absensi...</span>
                                    <span v-else-if="attendancePhase === 'clock_in'">Absen Masuk Sekarang</span>
                                    <span v-else>Absen Keluar Sekarang</span>
                                </button>

                                <ul v-if="!canSubmitAttendance" class="space-y-0.5 text-xs text-slate-500">
                                    <li v-if="!branchHasCoordinates">• Koordinat lokasi cabang belum diatur admin.</li>
                                    <li v-else-if="gpsState.latitude === null">• Lokasi GPS belum didapatkan.</li>
                                    <li v-else-if="!isWithinRadius" class="font-medium text-rose-600">
                                        • Posisi Anda di luar radius maksimal {{ effectiveRadius }} meter dari cabang.
                                    </li>
                                    <li v-if="!capturedPhotoFile">• Foto selfie belum diambil.</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Personal Attendance History -->
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                        <h2 class="text-base font-semibold text-slate-900">Riwayat Absensi Saya</h2>
                        <form class="flex flex-wrap items-center gap-2" @submit.prevent="applyMyFilters">
                            <input
                                v-model="myFilterForm.my_from"
                                type="date"
                                aria-label="Dari tanggal"
                                class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"
                            />
                            <span class="text-xs text-slate-400">s/d</span>
                            <input
                                v-model="myFilterForm.my_to"
                                type="date"
                                aria-label="Sampai tanggal"
                                class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs"
                            />
                            <button
                                type="submit"
                                class="rounded-lg border border-slate-300 bg-slate-50 px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100"
                            >
                                Filter
                            </button>
                        </form>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                                <tr>
                                    <th class="px-5 py-3">Tanggal</th>
                                    <th class="px-5 py-3">Cabang &amp; Jadwal</th>
                                    <th class="px-5 py-3">Absen Masuk</th>
                                    <th class="px-5 py-3">Absen Keluar</th>
                                    <th class="px-5 py-3">Durasi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="row in myAttendances.data" :key="row.id" class="hover:bg-slate-50">
                                    <td class="whitespace-nowrap px-5 py-3 font-mono font-medium text-slate-900">
                                        {{ row.attendance_date }}
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="font-medium text-slate-900">{{ row.branch?.name || '-' }}</div>
                                        <div class="font-mono text-xs text-slate-500">
                                            {{ row.scheduled_start_time }} – {{ row.scheduled_end_time }}
                                        </div>
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="flex items-center gap-2">
                                            <span class="font-mono font-medium text-slate-900">{{ row.clock_in_time || '-' }}</span>
                                            <span
                                                v-if="row.clock_in_status === 'ON_TIME'"
                                                class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-800"
                                            >
                                                Tepat Waktu
                                            </span>
                                            <span
                                                v-else-if="row.clock_in_status === 'LATE'"
                                                class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800"
                                            >
                                                Terlambat {{ row.late_minutes }} mnt
                                            </span>
                                        </div>
                                        <div class="mt-0.5 flex items-center gap-2 text-xs text-slate-500">
                                            <span>Jarak {{ formatDistance(row.clock_in_distance_meters) }}</span>
                                            <button
                                                v-if="row.clock_in_photo_url"
                                                type="button"
                                                class="font-medium text-blue-700 hover:underline"
                                                @click="
                                                    openPhotoModal(
                                                        'Foto Selfie Absen Masuk',
                                                        row.clock_in_photo_url,
                                                        `${row.attendance_date} · ${row.clock_in_time} · ${row.branch?.name}`,
                                                        row.clock_in_latitude,
                                                        row.clock_in_longitude
                                                    )
                                                "
                                            >
                                                Selfie
                                            </button>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3">
                                        <template v-if="row.clock_out_at">
                                            <div class="flex items-center gap-2">
                                                <span class="font-mono font-medium text-slate-900">{{ row.clock_out_time }}</span>
                                                <span
                                                    v-if="row.clock_out_status === 'ON_TIME'"
                                                    class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-800"
                                                >
                                                    Tepat Waktu
                                                </span>
                                                <span
                                                    v-else-if="row.clock_out_status === 'EARLY_LEAVE'"
                                                    class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800"
                                                >
                                                    Pulang Cepat {{ row.early_leave_minutes }} mnt
                                                </span>
                                            </div>
                                            <div class="mt-0.5 flex items-center gap-2 text-xs text-slate-500">
                                                <span>Jarak {{ formatDistance(row.clock_out_distance_meters) }}</span>
                                                <button
                                                    v-if="row.clock_out_photo_url"
                                                    type="button"
                                                    class="font-medium text-blue-700 hover:underline"
                                                    @click="
                                                        openPhotoModal(
                                                            'Foto Selfie Absen Keluar',
                                                            row.clock_out_photo_url,
                                                            `${row.attendance_date} · ${row.clock_out_time} · ${row.branch?.name}`,
                                                            row.clock_out_latitude,
                                                            row.clock_out_longitude
                                                        )
                                                    "
                                                >
                                                    Selfie
                                                </button>
                                            </div>
                                        </template>
                                        <span v-else class="text-xs text-slate-400">Belum absen keluar</span>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3 text-slate-700">
                                        {{ formatDuration(row.work_duration_minutes) }}
                                    </td>
                                </tr>
                                <tr v-if="myAttendances.data.length === 0">
                                    <td colspan="5" class="px-5 py-8 text-center text-slate-500">
                                        Belum ada riwayat absensi pada rentang tanggal ini.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div
                        v-if="myAttendances.links && myAttendances.links.length > 3"
                        class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 px-5 py-3 text-xs text-slate-600"
                    >
                        <div>Menampilkan {{ myAttendances.from || 0 }}–{{ myAttendances.to || 0 }} dari {{ myAttendances.total }}</div>
                        <div class="flex flex-wrap gap-1">
                            <template v-for="(link, idx) in myAttendances.links" :key="idx">
                                <Link
                                    v-if="link.url"
                                    :href="link.url"
                                    :class="[
                                        'rounded border px-2.5 py-1',
                                        link.active
                                            ? 'border-slate-900 bg-slate-900 text-white'
                                            : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50',
                                    ]"
                                    v-html="link.label"
                                />
                                <span
                                    v-else
                                    class="rounded border border-slate-100 px-2.5 py-1 text-slate-400"
                                    v-html="link.label"
                                />
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 2: TEAM ATTENDANCE RECAP (MANAGERS / ADMINS) -->
            <div v-if="canViewAll && activeTab === 'team'" class="space-y-5">
                <!-- Summary Cards -->
                <div v-if="teamSummary" class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <div class="text-xs font-medium uppercase text-slate-500">Total Absensi</div>
                        <div class="mt-1 text-2xl font-bold text-slate-900">{{ teamSummary.total }}</div>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <div class="text-xs font-medium uppercase text-slate-500">Tepat Waktu</div>
                        <div class="mt-1 text-2xl font-bold text-emerald-700">{{ teamSummary.on_time }}</div>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <div class="text-xs font-medium uppercase text-slate-500">Terlambat</div>
                        <div class="mt-1 text-2xl font-bold text-amber-700">{{ teamSummary.late }}</div>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <div class="text-xs font-medium uppercase text-slate-500">Belum Keluar</div>
                        <div class="mt-1 text-2xl font-bold text-indigo-700">{{ teamSummary.not_clocked_out }}</div>
                    </div>
                </div>

                <!-- Team Filter Bar -->
                <form
                    class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4"
                    @submit.prevent="applyTeamFilters"
                >
                    <div>
                        <label class="block text-xs font-medium text-slate-600">Dari Tanggal</label>
                        <input
                            v-model="teamFilterForm.date_from"
                            type="date"
                            class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600">Sampai Tanggal</label>
                        <input
                            v-model="teamFilterForm.date_to"
                            type="date"
                            class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600">Cabang</label>
                        <select
                            v-model="teamFilterForm.branch_id"
                            class="mt-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        >
                            <option value="">Semua Cabang</option>
                            <option v-for="branch in branches" :key="branch.id" :value="String(branch.id)">
                                {{ branch.code }} — {{ branch.name }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600">Status</label>
                        <select
                            v-model="teamFilterForm.status"
                            class="mt-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm"
                        >
                            <option value="all">Semua Status</option>
                            <option value="on_time">Tepat Waktu</option>
                            <option value="late">Terlambat</option>
                            <option value="early_leave">Pulang Cepat</option>
                            <option value="not_clocked_out">Belum Absen Keluar</option>
                        </select>
                    </div>
                    <div class="min-w-[180px] flex-1">
                        <label class="block text-xs font-medium text-slate-600">Cari Karyawan</label>
                        <input
                            v-model="teamFilterForm.search"
                            type="text"
                            placeholder="Nama / email / username..."
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            type="submit"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                        >
                            Filter
                        </button>
                        <a
                            v-if="canExport"
                            :href="exportUrl"
                            class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >
                            Export CSV
                        </a>
                    </div>
                </form>

                <!-- Team Table -->
                <div v-if="teamAttendances" class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                                <tr>
                                    <th class="px-5 py-3">Tanggal</th>
                                    <th class="px-5 py-3">Karyawan</th>
                                    <th class="px-5 py-3">Cabang &amp; Jadwal</th>
                                    <th class="px-5 py-3">Absen Masuk</th>
                                    <th class="px-5 py-3">Absen Keluar</th>
                                    <th class="px-5 py-3">Durasi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="row in teamAttendances.data" :key="row.id" class="hover:bg-slate-50">
                                    <td class="whitespace-nowrap px-5 py-3 font-mono font-medium text-slate-900">
                                        {{ row.attendance_date }}
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="font-medium text-slate-900">{{ row.user?.name || '-' }}</div>
                                        <div class="text-xs text-slate-500">{{ row.user?.email }}</div>
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="font-medium text-slate-900">{{ row.branch?.name || '-' }}</div>
                                        <div class="font-mono text-xs text-slate-500">
                                            {{ row.scheduled_start_time }} – {{ row.scheduled_end_time }}
                                        </div>
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="flex items-center gap-2">
                                            <span class="font-mono font-medium text-slate-900">{{ row.clock_in_time || '-' }}</span>
                                            <span
                                                v-if="row.clock_in_status === 'ON_TIME'"
                                                class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-800"
                                            >
                                                Tepat Waktu
                                            </span>
                                            <span
                                                v-else-if="row.clock_in_status === 'LATE'"
                                                class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800"
                                            >
                                                Terlambat {{ row.late_minutes }} mnt
                                            </span>
                                        </div>
                                        <div class="mt-0.5 flex items-center gap-2 text-xs text-slate-500">
                                            <span>{{ formatDistance(row.clock_in_distance_meters) }}</span>
                                            <button
                                                v-if="row.clock_in_photo_url"
                                                type="button"
                                                class="font-medium text-blue-700 hover:underline"
                                                @click="
                                                    openPhotoModal(
                                                        `Selfie Masuk — ${row.user?.name}`,
                                                        row.clock_in_photo_url,
                                                        `${row.attendance_date} · ${row.clock_in_time} · ${row.branch?.name} (${formatDistance(row.clock_in_distance_meters)})`,
                                                        row.clock_in_latitude,
                                                        row.clock_in_longitude
                                                    )
                                                "
                                            >
                                                Selfie
                                            </button>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3">
                                        <template v-if="row.clock_out_at">
                                            <div class="flex items-center gap-2">
                                                <span class="font-mono font-medium text-slate-900">{{ row.clock_out_time }}</span>
                                                <span
                                                    v-if="row.clock_out_status === 'ON_TIME'"
                                                    class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-800"
                                                >
                                                    Tepat Waktu
                                                </span>
                                                <span
                                                    v-else-if="row.clock_out_status === 'EARLY_LEAVE'"
                                                    class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800"
                                                >
                                                    Pulang Cepat {{ row.early_leave_minutes }} mnt
                                                </span>
                                            </div>
                                            <div class="mt-0.5 flex items-center gap-2 text-xs text-slate-500">
                                                <span>{{ formatDistance(row.clock_out_distance_meters) }}</span>
                                                <button
                                                    v-if="row.clock_out_photo_url"
                                                    type="button"
                                                    class="font-medium text-blue-700 hover:underline"
                                                    @click="
                                                        openPhotoModal(
                                                            `Selfie Keluar — ${row.user?.name}`,
                                                            row.clock_out_photo_url,
                                                            `${row.attendance_date} · ${row.clock_out_time} · ${row.branch?.name} (${formatDistance(row.clock_out_distance_meters)})`,
                                                            row.clock_out_latitude,
                                                            row.clock_out_longitude
                                                        )
                                                    "
                                                >
                                                    Selfie
                                                </button>
                                            </div>
                                        </template>
                                        <span v-else class="text-xs text-slate-400">Belum absen keluar</span>
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3 text-slate-700">
                                        {{ formatDuration(row.work_duration_minutes) }}
                                    </td>
                                </tr>
                                <tr v-if="teamAttendances.data.length === 0">
                                    <td colspan="6" class="px-5 py-8 text-center text-slate-500">
                                        Tidak ada data absensi pada filter ini.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div
                        v-if="teamAttendances.links && teamAttendances.links.length > 3"
                        class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 px-5 py-3 text-xs text-slate-600"
                    >
                        <div>Menampilkan {{ teamAttendances.from || 0 }}–{{ teamAttendances.to || 0 }} dari {{ teamAttendances.total }}</div>
                        <div class="flex flex-wrap gap-1">
                            <template v-for="(link, idx) in teamAttendances.links" :key="idx">
                                <Link
                                    v-if="link.url"
                                    :href="link.url"
                                    :class="[
                                        'rounded border px-2.5 py-1',
                                        link.active
                                            ? 'border-slate-900 bg-slate-900 text-white'
                                            : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50',
                                    ]"
                                    v-html="link.label"
                                />
                                <span
                                    v-else
                                    class="rounded border border-slate-100 px-2.5 py-1 text-slate-400"
                                    v-html="link.label"
                                />
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Selfie Lightbox Modal -->
        <div
            v-if="photoModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4"
            @click.self="closePhotoModal"
        >
            <div class="w-full max-w-lg overflow-hidden rounded-2xl bg-white shadow-xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-5 py-3.5">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900">{{ photoModal.title }}</h3>
                        <p class="mt-0.5 text-xs text-slate-500">{{ photoModal.subtitle }}</p>
                    </div>
                    <button
                        type="button"
                        class="rounded-md px-2 py-1 text-xs font-medium text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                        @click="closePhotoModal"
                    >
                        Tutup
                    </button>
                </div>
                <div class="bg-slate-950">
                    <img
                        :src="photoModal.url"
                        :alt="photoModal.title"
                        class="max-h-[70vh] w-full object-contain"
                    />
                </div>
                <div
                    v-if="photoModal.lat !== null && photoModal.lng !== null"
                    class="flex items-center justify-between border-t border-slate-200 px-5 py-3 text-xs"
                >
                    <span class="font-mono text-slate-600">{{ photoModal.lat }}, {{ photoModal.lng }}</span>
                    <a
                        :href="`https://www.google.com/maps?q=${photoModal.lat},${photoModal.lng}`"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="font-medium text-blue-700 hover:underline"
                    >
                        Buka Koordinat di Google Maps ↗
                    </a>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
