<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import {
    Database,
    Download,
    UploadCloud,
    FolderArchive,
    FileCode,
    RefreshCw,
    PlusCircle,
    AlertTriangle,
    HardDrive,
    Users,
    BookOpen,
    Image as ImageIcon,
    Layers,
    Sparkles,
    FileWarning,
    ChevronDown,
    X,
    Check,
} from '@lucide/vue';
import AuthenticatedLayout from '@/layouts/AuthenticatedLayout.vue';
import BaseButton from '@/components/base/BaseButton.vue';
import BaseBadge from '@/components/base/BaseBadge.vue';
import BaseAlert from '@/components/base/BaseAlert.vue';
import BaseConfirmModal from '@/components/base/BaseConfirmModal.vue';
import { useConfirmModal } from '@/composables/useConfirmModal';

defineOptions({ layout: AuthenticatedLayout });

interface TableSummaryItem {
    table: string;
    label: string;
    count: number;
    category: string;
}

interface BackupStats {
    total_siswa: number;
    total_nilai_akademik: number;
    total_nilai_ekskul: number;
    total_rekap_semester: number;
    total_master_records: number;
    total_db_records: number;
    total_pasfoto: number;
    total_pasfoto_size_bytes: number;
    tables_summary: TableSummaryItem[];
}

const props = defineProps<{
    stats: BackupStats;
}>();

const page = usePage();
const flash = computed(() => (page.props as any).flash || {});

const formatBytes = (bytes: number): string => {
    if (!bytes || bytes <= 0) return '0 KB';
    if (bytes < 1024) return `${bytes} B`;
    const kb = bytes / 1024;
    if (kb < 1024) return `${kb.toFixed(1)} KB`;
    const mb = kb / 1024;
    return `${mb.toFixed(2)} MB`;
};

// State untuk rincian tabel (collapsible agar tampilan tetap ringkas)
const showTablesDetail = ref(false);

// State untuk Backup Download
const isDownloadingBackup = ref(false);

const triggerBackupDownload = () => {
    isDownloadingBackup.value = true;
    window.location.href = '/backup/download';
    setTimeout(() => {
        isDownloadingBackup.value = false;
    }, 2500);
};

// State untuk Form Import Database (.SQL)
const importForm = useForm({
    sql_file: null as File | null,
    import_mode: 'append' as 'append' | 'replace',
});

const sqlFileRef = ref<HTMLInputElement | null>(null);
const sqlFileName = ref<string>('');
const sqlFileSize = ref<number>(0);
const sqlFileError = ref<string>('');
const isDraggingSql = ref(false);

interface SqlClientPreview {
    totalInsertRows: number;
    detectedTables: { table: string; count: number }[];
    backupTimestamp: string | null;
}

const sqlPreview = ref<SqlClientPreview | null>(null);

const inspectSqlContentClientSide = async (file: File) => {
    try {
        const text = await file.text();
        const tableCounts: Record<string, number> = {};
        let totalRows = 0;

        const tsMatch = text.match(/Generated at:\s*([^\r\n]+)/i);
        const backupTimestamp = tsMatch ? tsMatch[1].trim() : null;

        const regex =
            /INSERT\s+(?:IGNORE\s+)?INTO\s+[`"']?([a-zA-Z0-9_]+)[`"']?\s*\(/gi;
        let match: RegExpExecArray | null;
        while ((match = regex.exec(text)) !== null) {
            const tbl = match[1].toLowerCase();
            tableCounts[tbl] = (tableCounts[tbl] || 0) + 1;
            totalRows++;
        }

        const detectedTables = Object.entries(tableCounts).map(
            ([table, count]) => ({
                table,
                count,
            }),
        );

        sqlPreview.value = {
            totalInsertRows: totalRows,
            detectedTables,
            backupTimestamp,
        };

        if (totalRows === 0) {
            sqlFileError.value =
                'Berkas .SQL ini tidak memuat perintah INSERT INTO data Buku Induk. Pastikan berkas berasal dari hasil Backup SI KARANJI.';
        }
    } catch {
        sqlPreview.value = null;
    }
};

const processSelectedSqlFile = async (file: File) => {
    sqlFileError.value = '';
    sqlPreview.value = null;

    const ext = file.name.split('.').pop()?.toLowerCase() || '';
    if (ext !== 'sql') {
        importForm.sql_file = null;
        sqlFileName.value = '';
        sqlFileSize.value = 0;
        if (sqlFileRef.value) sqlFileRef.value.value = '';

        if (ext === 'zip') {
            sqlFileError.value = `Berkas "${file.name}" masih berformat .ZIP. Ekstrak terlebih dahulu lalu unggah berkas .SQL di dalamnya.`;
        } else {
            sqlFileError.value = `Format .${ext.toUpperCase()} tidak didukung. Pilih berkas database berekstensi .SQL.`;
        }
        return;
    }

    importForm.sql_file = file;
    sqlFileName.value = file.name;
    sqlFileSize.value = file.size;

    await inspectSqlContentClientSide(file);
};

const handleSqlFileChange = async (e: Event) => {
    const input = e.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;
    await processSelectedSqlFile(file);
};

const handleSqlDrop = async (e: DragEvent) => {
    isDraggingSql.value = false;
    const file = e.dataTransfer?.files?.[0];
    if (!file) return;
    await processSelectedSqlFile(file);
};

const clearSelectedSqlFile = () => {
    importForm.sql_file = null;
    sqlFileName.value = '';
    sqlFileSize.value = 0;
    sqlFileError.value = '';
    sqlPreview.value = null;
    if (sqlFileRef.value) sqlFileRef.value.value = '';
};

const {
    isOpen: isConfirmOpen,
    isLoading: isConfirmLoading,
    options: confirmOptions,
    openConfirm,
    closeConfirm,
    handleConfirm,
} = useConfirmModal();

const executeImportDatabase = () => {
    if (!importForm.sql_file) return;

    importForm.post('/backup/import', {
        forceFormData: true,
        onSuccess: () => {
            clearSelectedSqlFile();
        },
    });
};

const promptImportDatabase = () => {
    if (!importForm.sql_file) {
        sqlFileError.value = 'Pilih berkas database (.SQL) terlebih dahulu.';
        return;
    }

    const isReplace = importForm.import_mode === 'replace';
    const rowInfo = sqlPreview.value?.totalInsertRows
        ? ` (${sqlPreview.value.totalInsertRows} baris terdeteksi)`
        : '';

    openConfirm({
        title: isReplace
            ? 'Ganti Seluruh Data Database?'
            : 'Gabungkan Data ke Database?',
        message: isReplace
            ? 'Seluruh data Siswa, Nilai, Ekskul, Absensi, dan Data Master saat ini akan dihapus dan digantikan isi berkas .SQL ini. Akun pengguna tetap aman.'
            : 'Data baru dari berkas .SQL akan ditambahkan dan digabungkan tanpa menghapus data yang sudah ada.',
        itemInfo: `${sqlFileName.value}${rowInfo}`,
        subInfo: isReplace
            ? 'Mode: Ganti Semua Data'
            : 'Mode: Gabungkan / Tambahkan Data',
        confirmText: isReplace ? 'Ya, Ganti Data' : 'Ya, Gabungkan Data',
        variant: isReplace ? 'danger' : 'primary',
        onConfirm: () => {
            executeImportDatabase();
        },
    });
};
</script>

<template>
    <Head title="Backup & Import Data - SI KARANJI" />

    <div class="mx-auto max-w-6xl space-y-5">
        <!-- Header Ringkas -->
        <div
            class="flex flex-col justify-between gap-4 rounded-xl border border-[#E2E8F0] bg-white px-5 py-4 shadow-2xs sm:flex-row sm:items-center dark:border-[#223354] dark:bg-[#131F37]"
        >
            <div>
                <h1
                    class="text-lg font-bold tracking-tight text-[#0F3A5F] sm:text-xl dark:text-[#F1F5F9]"
                >
                    Backup & Import Data
                </h1>
                <p class="mt-0.5 text-xs text-[#64748B] dark:text-[#94A3B8]">
                    Unduh arsip cadangan (.ZIP) atau pulihkan database dari
                    berkas (.SQL).
                </p>
            </div>

            <div class="flex shrink-0 flex-wrap items-center gap-2">
                <div
                    class="inline-flex items-center gap-2 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-1.5 text-xs dark:border-[#223354] dark:bg-[#0E1726]"
                >
                    <Database
                        class="h-3.5 w-3.5 text-[#2B7CC2] dark:text-[#38BDF8]"
                    />
                    <span
                        class="font-bold text-[#0F3A5F] dark:text-[#F1F5F9]"
                        >{{
                            stats.total_db_records.toLocaleString('id-ID')
                        }}</span
                    >
                    <span class="text-[#64748B] dark:text-[#94A3B8]"
                        >baris</span
                    >
                </div>

                <div
                    class="inline-flex items-center gap-2 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-1.5 text-xs dark:border-[#223354] dark:bg-[#0E1726]"
                >
                    <ImageIcon
                        class="h-3.5 w-3.5 text-[#2B7CC2] dark:text-[#38BDF8]"
                    />
                    <span
                        class="font-bold text-[#0F3A5F] dark:text-[#F1F5F9]"
                        >{{ stats.total_pasfoto }}</span
                    >
                    <span class="text-[#64748B] dark:text-[#94A3B8]"
                        >foto ({{
                            formatBytes(stats.total_pasfoto_size_bytes)
                        }})</span
                    >
                </div>
            </div>
        </div>

        <!-- 4 Kartu Metrik Ringkas -->
        <div class="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
            <div
                class="flex items-center justify-between gap-3 rounded-xl border border-[#E2E8F0] bg-white p-4 shadow-2xs dark:border-[#223354] dark:bg-[#131F37]"
            >
                <div>
                    <span
                        class="text-[11px] font-medium text-[#64748B] dark:text-[#94A3B8]"
                        >Siswa</span
                    >
                    <div
                        class="mt-0.5 text-xl font-black text-[#0F3A5F] dark:text-[#F1F5F9]"
                    >
                        {{ stats.total_siswa.toLocaleString('id-ID') }}
                    </div>
                </div>
                <div
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#EAF4FC] text-[#2B7CC2] dark:bg-[#1E3A5F]/50 dark:text-[#38BDF8]"
                >
                    <Users class="h-4 w-4" />
                </div>
            </div>

            <div
                class="flex items-center justify-between gap-3 rounded-xl border border-[#E2E8F0] bg-white p-4 shadow-2xs dark:border-[#223354] dark:bg-[#131F37]"
            >
                <div>
                    <span
                        class="text-[11px] font-medium text-[#64748B] dark:text-[#94A3B8]"
                        >Nilai Mapel & Ekskul</span
                    >
                    <div
                        class="mt-0.5 text-xl font-black text-[#0F3A5F] dark:text-[#F1F5F9]"
                    >
                        {{
                            (
                                stats.total_nilai_akademik +
                                stats.total_nilai_ekskul
                            ).toLocaleString('id-ID')
                        }}
                    </div>
                </div>
                <div
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#EAF4FC] text-[#2B7CC2] dark:bg-[#1E3A5F]/50 dark:text-[#38BDF8]"
                >
                    <BookOpen class="h-4 w-4" />
                </div>
            </div>

            <div
                class="flex items-center justify-between gap-3 rounded-xl border border-[#E2E8F0] bg-white p-4 shadow-2xs dark:border-[#223354] dark:bg-[#131F37]"
            >
                <div>
                    <span
                        class="text-[11px] font-medium text-[#64748B] dark:text-[#94A3B8]"
                        >Rekap Semester</span
                    >
                    <div
                        class="mt-0.5 text-xl font-black text-[#0F3A5F] dark:text-[#F1F5F9]"
                    >
                        {{ stats.total_rekap_semester.toLocaleString('id-ID') }}
                    </div>
                </div>
                <div
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#EAF4FC] text-[#2B7CC2] dark:bg-[#1E3A5F]/50 dark:text-[#38BDF8]"
                >
                    <Layers class="h-4 w-4" />
                </div>
            </div>

            <div
                class="flex items-center justify-between gap-3 rounded-xl border border-[#E2E8F0] bg-white p-4 shadow-2xs dark:border-[#223354] dark:bg-[#131F37]"
            >
                <div>
                    <span
                        class="text-[11px] font-medium text-[#64748B] dark:text-[#94A3B8]"
                        >Data Master</span
                    >
                    <div
                        class="mt-0.5 text-xl font-black text-[#0F3A5F] dark:text-[#F1F5F9]"
                    >
                        {{ stats.total_master_records.toLocaleString('id-ID') }}
                    </div>
                </div>
                <div
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#EAF4FC] text-[#2B7CC2] dark:bg-[#1E3A5F]/50 dark:text-[#38BDF8]"
                >
                    <HardDrive class="h-4 w-4" />
                </div>
            </div>
        </div>

        <!-- Notifikasi Flash -->
        <BaseAlert v-if="flash.success" type="success" title="Operasi Berhasil">
            {{ flash.success }}
        </BaseAlert>

        <BaseAlert v-if="flash.error" type="error" title="Terjadi Kesalahan">
            {{ flash.error }}
        </BaseAlert>

        <!-- Grid Utama 2 Kolom -->
        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-12">
            <!-- Panel Kiri: Backup (.ZIP) -->
            <div
                class="overflow-hidden rounded-xl border border-[#E2E8F0] bg-white shadow-2xs lg:col-span-5 dark:border-[#223354] dark:bg-[#131F37]"
            >
                <div
                    class="flex items-center justify-between gap-3 border-b border-[#E2E8F0] px-5 py-4 dark:border-[#223354]"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#EAF4FC] text-[#2B7CC2] dark:bg-[#1E3A5F]/60 dark:text-[#38BDF8]"
                        >
                            <FolderArchive class="h-4 w-4" />
                        </div>
                        <div>
                            <h2
                                class="text-sm font-bold text-[#0F3A5F] dark:text-[#F1F5F9]"
                            >
                                Backup Sistem
                            </h2>
                            <p
                                class="text-[11px] text-[#64748B] dark:text-[#94A3B8]"
                            >
                                Paket arsip .ZIP (SQL + Pasfoto)
                            </p>
                        </div>
                    </div>
                    <BaseBadge variant="primary" size="sm">.ZIP</BaseBadge>
                </div>

                <div class="space-y-4 p-5">
                    <!-- Isi Paket Ringkas -->
                    <div
                        class="divide-y divide-[#E2E8F0] rounded-lg border border-[#E2E8F0] bg-[#F8FAFC]/60 text-xs dark:divide-[#223354] dark:border-[#223354] dark:bg-[#0E1726]/60"
                    >
                        <div
                            class="flex items-center justify-between gap-3 px-3.5 py-2.5"
                        >
                            <div
                                class="flex items-center gap-2.5 font-medium text-[#0F3A5F] dark:text-[#F1F5F9]"
                            >
                                <FileCode
                                    class="h-4 w-4 shrink-0 text-[#2B7CC2] dark:text-[#38BDF8]"
                                />
                                <span
                                    >Database SQL
                                    <span
                                        class="font-normal text-[#64748B] dark:text-[#94A3B8]"
                                        >(10 tabel)</span
                                    ></span
                                >
                            </div>
                            <span
                                class="font-bold text-[#0F3A5F] dark:text-[#F1F5F9]"
                            >
                                {{
                                    stats.total_db_records.toLocaleString(
                                        'id-ID',
                                    )
                                }}
                                baris
                            </span>
                        </div>

                        <div
                            class="flex items-center justify-between gap-3 px-3.5 py-2.5"
                        >
                            <div
                                class="flex items-center gap-2.5 font-medium text-[#0F3A5F] dark:text-[#F1F5F9]"
                            >
                                <ImageIcon
                                    class="h-4 w-4 shrink-0 text-[#2B7CC2] dark:text-[#38BDF8]"
                                />
                                <span>Folder Pasfoto</span>
                            </div>
                            <span
                                class="font-bold text-[#0F3A5F] dark:text-[#F1F5F9]"
                            >
                                {{ stats.total_pasfoto }} foto
                                <span
                                    class="font-normal text-[#64748B] dark:text-[#94A3B8]"
                                    >({{
                                        formatBytes(
                                            stats.total_pasfoto_size_bytes,
                                        )
                                    }})</span
                                >
                            </span>
                        </div>
                    </div>

                    <!-- Rincian Tabel (Collapsible) -->
                    <div
                        class="overflow-hidden rounded-lg border border-[#E2E8F0] dark:border-[#223354]"
                    >
                        <button
                            type="button"
                            class="flex w-full cursor-pointer items-center justify-between bg-white px-3.5 py-2.5 text-xs font-semibold text-[#0F3A5F] transition-colors hover:bg-[#F8FAFC] dark:bg-[#131F37] dark:text-[#F1F5F9] dark:hover:bg-[#1E293B]/60"
                            @click="showTablesDetail = !showTablesDetail"
                        >
                            <span>Rincian tabel yang dicadangkan</span>
                            <ChevronDown
                                class="h-4 w-4 text-[#64748B] transition-transform duration-200"
                                :class="{ 'rotate-180': showTablesDetail }"
                            />
                        </button>

                        <div
                            v-if="showTablesDetail"
                            class="max-h-56 divide-y divide-[#E2E8F0] overflow-y-auto border-t border-[#E2E8F0] text-xs dark:divide-[#223354] dark:border-[#223354]"
                        >
                            <div
                                v-for="item in stats.tables_summary"
                                :key="item.table"
                                class="flex items-center justify-between gap-2 bg-[#F8FAFC]/40 px-3.5 py-2 dark:bg-[#0E1726]/40"
                            >
                                <span
                                    class="truncate text-[#0F3A5F] dark:text-[#E2E8F0]"
                                    >{{ item.label }}</span
                                >
                                <span
                                    class="shrink-0 text-[11px] font-semibold text-[#2B7CC2] dark:text-[#38BDF8]"
                                >
                                    {{ item.count }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <BaseButton
                        type="button"
                        variant="primary"
                        size="md"
                        class="w-full justify-center py-2.5"
                        :loading="isDownloadingBackup"
                        @click="triggerBackupDownload"
                    >
                        <Download class="h-4 w-4" />
                        <span>Unduh Backup (.ZIP)</span>
                    </BaseButton>
                </div>
            </div>

            <!-- Panel Kanan: Import / Restore (.SQL) -->
            <div
                class="overflow-hidden rounded-xl border border-[#E2E8F0] bg-white shadow-2xs lg:col-span-7 dark:border-[#223354] dark:bg-[#131F37]"
            >
                <div
                    class="flex items-center justify-between gap-3 border-b border-[#E2E8F0] px-5 py-4 dark:border-[#223354]"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#EAF4FC] text-[#2B7CC2] dark:bg-[#1E3A5F]/60 dark:text-[#38BDF8]"
                        >
                            <UploadCloud class="h-4 w-4" />
                        </div>
                        <div>
                            <h2
                                class="text-sm font-bold text-[#0F3A5F] dark:text-[#F1F5F9]"
                            >
                                Import Database
                            </h2>
                            <p
                                class="text-[11px] text-[#64748B] dark:text-[#94A3B8]"
                            >
                                Ekstrak file .ZIP backup, lalu unggah berkas
                                .SQL di sini
                            </p>
                        </div>
                    </div>
                    <BaseBadge variant="neutral" size="sm">.SQL</BaseBadge>
                </div>

                <form
                    @submit.prevent="promptImportDatabase"
                    class="space-y-4 p-5"
                >
                    <!-- Pilihan Mode Ringkas -->
                    <div class="space-y-2">
                        <span
                            class="block text-xs font-semibold text-[#0F3A5F] dark:text-[#F1F5F9]"
                        >
                            Mode Import
                        </span>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <button
                                type="button"
                                class="flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 text-left transition-all"
                                :class="
                                    importForm.import_mode === 'append'
                                        ? 'border-[#2B7CC2] bg-[#EAF4FC]/60 dark:border-[#38BDF8] dark:bg-[#1E3A5F]/40'
                                        : 'border-[#E2E8F0] bg-[#F8FAFC]/60 hover:border-[#BFE3FA] dark:border-[#223354] dark:bg-[#0E1726]/60'
                                "
                                @click="importForm.import_mode = 'append'"
                            >
                                <div
                                    class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-md"
                                    :class="
                                        importForm.import_mode === 'append'
                                            ? 'bg-[#2B7CC2] text-white'
                                            : 'bg-[#E2E8F0] text-[#64748B] dark:bg-[#223354] dark:text-[#94A3B8]'
                                    "
                                >
                                    <PlusCircle class="h-4 w-4" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div
                                        class="flex items-center justify-between gap-2"
                                    >
                                        <span
                                            class="text-xs font-bold text-[#0F3A5F] dark:text-[#F1F5F9]"
                                        >
                                            Gabungkan Data
                                        </span>
                                        <Check
                                            v-if="
                                                importForm.import_mode ===
                                                'append'
                                            "
                                            class="h-3.5 w-3.5 shrink-0 text-[#2B7CC2] dark:text-[#38BDF8]"
                                        />
                                    </div>
                                    <p
                                        class="mt-0.5 text-[11px] text-[#64748B] dark:text-[#94A3B8]"
                                    >
                                        Tambah data baru tanpa menghapus data
                                        lama.
                                    </p>
                                </div>
                            </button>

                            <button
                                type="button"
                                class="flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 text-left transition-all"
                                :class="
                                    importForm.import_mode === 'replace'
                                        ? 'border-amber-500 bg-amber-50/70 dark:border-amber-500/80 dark:bg-amber-950/30'
                                        : 'border-[#E2E8F0] bg-[#F8FAFC]/60 hover:border-amber-300 dark:border-[#223354] dark:bg-[#0E1726]/60'
                                "
                                @click="importForm.import_mode = 'replace'"
                            >
                                <div
                                    class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-md"
                                    :class="
                                        importForm.import_mode === 'replace'
                                            ? 'bg-amber-600 text-white'
                                            : 'bg-amber-100 text-amber-700 dark:bg-amber-950/60 dark:text-amber-400'
                                    "
                                >
                                    <RefreshCw class="h-4 w-4" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div
                                        class="flex items-center justify-between gap-2"
                                    >
                                        <span
                                            class="text-xs font-bold text-[#0F3A5F] dark:text-[#F1F5F9]"
                                        >
                                            Ganti Semua
                                        </span>
                                        <AlertTriangle
                                            v-if="
                                                importForm.import_mode ===
                                                'replace'
                                            "
                                            class="h-3.5 w-3.5 shrink-0 text-amber-600 dark:text-amber-400"
                                        />
                                    </div>
                                    <p
                                        class="mt-0.5 text-[11px] text-[#64748B] dark:text-[#94A3B8]"
                                    >
                                        Hapus data lama, ganti isi .SQL (akun
                                        tetap aman).
                                    </p>
                                </div>
                            </button>
                        </div>
                    </div>

                    <!-- Dropzone Upload .SQL -->
                    <div
                        class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed p-6 text-center transition-all"
                        :class="
                            isDraggingSql
                                ? 'border-[#2B7CC2] bg-[#EAF4FC]/60 dark:bg-[#1E3A5F]/40'
                                : 'border-[#CBD5E1] bg-[#F8FAFC]/70 hover:border-[#2B7CC2] hover:bg-[#EAF4FC]/30 dark:border-[#334155] dark:bg-[#0E1726]/50'
                        "
                        @click="sqlFileRef?.click()"
                        @dragover.prevent="isDraggingSql = true"
                        @dragleave.prevent="isDraggingSql = false"
                        @drop.prevent="handleSqlDrop"
                    >
                        <input
                            ref="sqlFileRef"
                            type="file"
                            accept=".sql"
                            class="hidden"
                            @change="handleSqlFileChange"
                        />

                        <div
                            class="mb-2 flex h-10 w-10 items-center justify-center rounded-lg bg-[#EAF4FC] text-[#2B7CC2] dark:bg-[#1E3A5F]/60 dark:text-[#38BDF8]"
                        >
                            <FileCode class="h-5 w-5" />
                        </div>

                        <div
                            v-if="sqlFileName"
                            class="flex flex-col items-center gap-1.5"
                        >
                            <div
                                class="inline-flex items-center gap-2 rounded-lg border border-[#BFE3FA] bg-white px-3 py-1.5 text-xs font-semibold text-[#0F3A5F] shadow-2xs dark:border-[#2B7CC2]/50 dark:bg-[#131F37] dark:text-[#F1F5F9]"
                            >
                                <span class="max-w-[240px] truncate">{{
                                    sqlFileName
                                }}</span>
                                <span
                                    class="text-[11px] font-normal text-[#64748B] dark:text-[#94A3B8]"
                                >
                                    {{ formatBytes(sqlFileSize) }}
                                </span>
                                <button
                                    type="button"
                                    class="cursor-pointer rounded p-0.5 text-[#64748B] hover:bg-slate-100 dark:hover:bg-[#1E293B]"
                                    title="Hapus pilihan file"
                                    @click.stop="clearSelectedSqlFile"
                                >
                                    <X class="h-3.5 w-3.5" />
                                </button>
                            </div>
                            <span
                                class="text-[11px] text-[#64748B] dark:text-[#94A3B8]"
                            >
                                Klik area ini untuk mengganti berkas
                            </span>
                        </div>

                        <div v-else class="space-y-1">
                            <p
                                class="text-xs font-semibold text-[#0F3A5F] sm:text-sm dark:text-[#F1F5F9]"
                            >
                                Tarik berkas
                                <span class="text-[#2B7CC2] dark:text-[#38BDF8]"
                                    >.SQL</span
                                >
                                ke sini atau
                                <span
                                    class="text-[#2B7CC2] underline dark:text-[#38BDF8]"
                                    >pilih file</span
                                >
                            </p>
                            <p
                                class="text-[11px] text-[#64748B] dark:text-[#94A3B8]"
                            >
                                Format .SQL • Maksimal 50 MB
                            </p>
                        </div>
                    </div>

                    <!-- Error Validasi File -->
                    <div
                        v-if="sqlFileError || importForm.errors.sql_file"
                        class="flex items-start gap-2.5 rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-200"
                    >
                        <FileWarning
                            class="mt-0.5 h-4 w-4 shrink-0 text-rose-600 dark:text-rose-400"
                        />
                        <span>{{
                            sqlFileError || importForm.errors.sql_file
                        }}</span>
                    </div>

                    <!-- Pratinjau Isi .SQL (Hanya muncul setelah memilih file) -->
                    <div
                        v-if="sqlPreview && sqlPreview.totalInsertRows > 0"
                        class="space-y-2.5 rounded-lg border border-[#BFE3FA] bg-[#EAF4FC]/50 p-3.5 dark:border-[#2B7CC2]/40 dark:bg-[#1E3A5F]/30"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2 text-xs"
                        >
                            <span
                                class="inline-flex items-center gap-1.5 font-bold text-[#0F3A5F] dark:text-[#F1F5F9]"
                            >
                                <Sparkles
                                    class="h-3.5 w-3.5 text-[#2B7CC2] dark:text-[#38BDF8]"
                                />
                                {{ sqlPreview.totalInsertRows }} baris siap
                                diimpor
                            </span>
                            <span
                                v-if="sqlPreview.backupTimestamp"
                                class="text-[11px] text-[#64748B] dark:text-[#94A3B8]"
                            >
                                {{ sqlPreview.backupTimestamp }}
                            </span>
                        </div>

                        <div class="flex flex-wrap gap-1.5">
                            <span
                                v-for="tbl in sqlPreview.detectedTables"
                                :key="tbl.table"
                                class="inline-flex items-center gap-1 rounded border border-[#E2E8F0] bg-white px-2 py-0.5 text-[11px] text-[#0F3A5F] dark:border-[#223354] dark:bg-[#131F37] dark:text-[#E2E8F0]"
                            >
                                <span
                                    class="font-mono text-[#64748B] dark:text-[#94A3B8]"
                                    >{{ tbl.table }}</span
                                >
                                <strong
                                    class="text-[#2B7CC2] dark:text-[#38BDF8]"
                                    >{{ tbl.count }}</strong
                                >
                            </span>
                        </div>
                    </div>

                    <!-- Footer Tombol -->
                    <div
                        class="flex items-center justify-end gap-2 border-t border-[#E2E8F0] pt-2 dark:border-[#223354]"
                    >
                        <BaseButton
                            v-if="sqlFileName"
                            type="button"
                            variant="secondary"
                            size="md"
                            @click="clearSelectedSqlFile"
                        >
                            Batal
                        </BaseButton>

                        <BaseButton
                            type="submit"
                            :variant="
                                importForm.import_mode === 'replace'
                                    ? 'danger'
                                    : 'primary'
                            "
                            size="md"
                            :disabled="
                                !importForm.sql_file ||
                                importForm.processing ||
                                !!sqlFileError ||
                                (sqlPreview !== null &&
                                    sqlPreview.totalInsertRows === 0)
                            "
                            :loading="importForm.processing"
                        >
                            <UploadCloud class="h-4 w-4" />
                            <span>
                                {{
                                    importForm.import_mode === 'replace'
                                        ? 'Ganti & Import .SQL'
                                        : 'Import Database .SQL'
                                }}
                            </span>
                        </BaseButton>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Konfirmasi -->
        <BaseConfirmModal
            :open="isConfirmOpen"
            :title="confirmOptions.title"
            :message="confirmOptions.message"
            :item-info="confirmOptions.itemInfo"
            :sub-info="confirmOptions.subInfo"
            :confirm-text="confirmOptions.confirmText"
            :variant="confirmOptions.variant"
            :loading="isConfirmLoading || importForm.processing"
            @close="closeConfirm"
            @confirm="handleConfirm"
        />
    </div>
</template>
