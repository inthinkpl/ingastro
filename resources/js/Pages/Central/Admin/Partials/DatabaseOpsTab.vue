<script setup>
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import {
    Database, HardDrive, Download, Trash2, Archive,
    Search, RefreshCw, Server, CheckCircle2, FolderArchive,
    RotateCcw, AlertTriangle, X, Upload, FileUp
} from 'lucide-vue-next';

const props = defineProps({
    databaseOps: {
        type: Object,
        default: () => ({
            central_db_name: 'ingastro',
            central_db_size_mb: 0,
            total_db_size_mb: 0,
            total_storage_mb: 0,
            total_backups_size_mb: 0,
            tenants: [],
            backups: [],
        }),
    },
});

const searchQuery = ref('');
const processingKey = ref(null);

// Stan modala odtwarzania bazy (Restore)
const restoreModalBackup = ref(null);
const confirmTenantInput = ref('');

// Stan modala ręcznego wgrywania kopii (Upload)
const isUploadModalOpen = ref(false);
const uploadTenantId = ref('');
const uploadFile = ref(null);
const uploadClientError = ref('');

const knownTenantIds = computed(() => {
    const ids = (props.databaseOps?.tenants || []).map((t) => String(t.tenant_id));
    return new Set(ids);
});

const filteredTenants = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    const list = props.databaseOps?.tenants || [];
    if (!q) return list;

    return list.filter((t) =>
        String(t.tenant_id || '').toLowerCase().includes(q) ||
        String(t.company_name || '').toLowerCase().includes(q) ||
        String(t.db_name || '').toLowerCase().includes(q)
    );
});

const canRestoreBackup = (backup) => {
    return Boolean(backup?.tenant_id && knownTenantIds.value.has(String(backup.tenant_id)));
};

const createBackup = (tenantId) => {
    processingKey.value = `backup-${tenantId}`;
    router.post(route('central.admin.database.backup', tenantId), {}, {
        preserveScroll: true,
        onFinish: () => {
            processingKey.value = null;
        },
    });
};

const backupAllTenants = () => {
    if (!confirm('Czy na pewno chcesz teraz wykonać pełny skompresowany backup (.sql.gz) wszystkich baz lokali oraz uruchomić czyszczenie kopii starszych niż 14 dni?')) return;

    processingKey.value = 'backup-all';
    router.post(route('central.admin.database.backup_all'), {}, {
        preserveScroll: true,
        onFinish: () => {
            processingKey.value = null;
        },
    });
};

const openUploadModal = (preselectedTenantId = '') => {
    uploadTenantId.value = preselectedTenantId || (props.databaseOps?.tenants?.[0]?.tenant_id ?? '');
    uploadFile.value = null;
    uploadClientError.value = '';
    isUploadModalOpen.value = true;
};

const closeUploadModal = () => {
    if (processingKey.value === 'upload-backup') return;
    isUploadModalOpen.value = false;
    uploadFile.value = null;
    uploadClientError.value = '';
};

const handleFileChange = (event) => {
    uploadClientError.value = '';
    const file = event.target?.files?.[0] || null;
    if (!file) {
        uploadFile.value = null;
        return;
    }

    const lower = file.name.toLowerCase();
    if (!lower.endsWith('.sql.gz') && !lower.endsWith('.sql')) {
        uploadClientError.value = 'Nieprawidłowy format pliku. Wybierz archiwum .sql.gz lub plik .sql.';
        uploadFile.value = null;
        event.target.value = '';
        return;
    }

    uploadFile.value = file;
};

const submitUpload = () => {
    uploadClientError.value = '';

    if (!uploadTenantId.value) {
        uploadClientError.value = 'Wybierz docelowy lokal z listy.';
        return;
    }

    if (!uploadFile.value) {
        uploadClientError.value = 'Wybierz plik kopii zapasowej (.sql.gz lub .sql) z dysku.';
        return;
    }

    processingKey.value = 'upload-backup';
    router.post(
        route('central.admin.database.upload'),
        {
            tenant_id: uploadTenantId.value,
            backup_file: uploadFile.value,
        },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                isUploadModalOpen.value = false;
                uploadFile.value = null;
                uploadClientError.value = '';
            },
            onFinish: () => {
                processingKey.value = null;
            },
        }
    );
};

const openRestoreModal = (backup) => {
    if (!canRestoreBackup(backup)) return;
    restoreModalBackup.value = backup;
    confirmTenantInput.value = '';
};

const closeRestoreModal = () => {
    if (processingKey.value && String(processingKey.value).startsWith('restore-')) return;
    restoreModalBackup.value = null;
    confirmTenantInput.value = '';
};

const submitRestore = () => {
    const backup = restoreModalBackup.value;
    if (!backup) return;

    const targetTenantId = String(backup.tenant_id);
    if (confirmTenantInput.value.trim() !== targetTenantId) return;

    processingKey.value = `restore-${backup.filename}`;
    router.post(
        route('central.admin.database.restore'),
        {
            tenant_id: targetTenantId,
            filename: backup.filename,
            confirm_tenant_id: confirmTenantInput.value.trim(),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                restoreModalBackup.value = null;
                confirmTenantInput.value = '';
            },
            onFinish: () => {
                processingKey.value = null;
            },
        }
    );
};

const deleteBackup = (filename) => {
    if (!confirm(`Czy na pewno chcesz trwale usunąć archiwum kopii zapasowej ${filename}?`)) return;

    processingKey.value = `delete-${filename}`;
    router.delete(route('central.admin.database.destroy', filename), {
        preserveScroll: true,
        onFinish: () => {
            processingKey.value = null;
        },
    });
};

const runTenantsMigrate = () => {
    if (!confirm('Czy na pewno chcesz uruchomić migracje bazy danych (tenants:migrate --force) dla wszystkich lokali?')) return;

    processingKey.value = 'migrate-all';
    router.post(route('central.admin.database.migrate'), {}, {
        preserveScroll: true,
        onFinish: () => {
            processingKey.value = null;
        },
    });
};

const formatMb = (val) => {
    return Number(val || 0).toLocaleString('pl-PL', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
};

const formatFileSize = (bytes) => {
    if (!bytes) return '0.00 MB';
    return `${(bytes / 1024 / 1024).toFixed(2)} MB`;
};
</script>

<template>
    <div class="space-y-6">
        <!-- KARTY ZAJĘTOŚCI BAZ DANYCH I BACKUPÓW -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-3.5">
                <div class="p-3 bg-slate-900 text-amber-400 rounded-xl">
                    <Server class="w-5 h-5" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Baza Centralna</div>
                    <div class="text-lg font-black font-mono text-slate-900 mt-0.5">
                        {{ formatMb(databaseOps.central_db_size_mb) }} <span class="text-xs text-slate-500">MB</span>
                    </div>
                    <div class="text-[11px] text-slate-400 font-mono mt-0.5">
                        {{ databaseOps.central_db_name }}
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-3.5">
                <div class="p-3 bg-blue-50 text-blue-600 rounded-xl">
                    <Database class="w-5 h-5" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Bazy Lokali (SQL)</div>
                    <div class="text-lg font-black font-mono text-slate-900 mt-0.5">
                        {{ formatMb(databaseOps.total_db_size_mb) }} <span class="text-xs text-slate-500">MB</span>
                    </div>
                    <div class="text-[11px] text-slate-400 mt-0.5">
                        Łącznie dla {{ databaseOps.tenants?.length || 0 }} baz
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-3.5">
                <div class="p-3 bg-emerald-50 text-emerald-600 rounded-xl">
                    <HardDrive class="w-5 h-5" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Pliki Lokali (Storage)</div>
                    <div class="text-lg font-black font-mono text-slate-900 mt-0.5">
                        {{ formatMb(databaseOps.total_storage_mb) }} <span class="text-xs text-slate-500">MB</span>
                    </div>
                    <div class="text-[11px] text-slate-400 mt-0.5">
                        Zdjęcia menu i zasoby
                    </div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-3.5">
                <div class="p-3 bg-amber-50 text-amber-600 rounded-xl">
                    <FolderArchive class="w-5 h-5" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Archiwa GZIP (.sql.gz)</div>
                    <div class="text-lg font-black font-mono text-slate-900 mt-0.5">
                        {{ databaseOps.backups?.length || 0 }} <span class="text-xs text-slate-500">plików</span>
                    </div>
                    <div class="text-[11px] text-slate-400 font-mono mt-0.5">
                        Po kompresji: {{ formatMb(databaseOps.total_backups_size_mb) }} MB
                    </div>
                </div>
            </div>
        </div>

        <!-- PASEK OPERACJI SCHEMATU BAZY DANYCH I PEŁNEGO BACKUPU -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm flex flex-col xl:flex-row xl:items-center justify-between gap-4">
            <div class="flex items-center space-x-3.5">
                <div class="p-3 bg-amber-500/15 text-amber-600 rounded-xl shrink-0">
                    <Database class="w-6 h-6" />
                </div>
                <div>
                    <h2 class="text-base font-black uppercase tracking-wider text-slate-900">
                        Operacje Bazodanowe & Kompresowane Kopie Zapasowe
                    </h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Generuj lub wgrywaj archiwa <code class="font-mono bg-slate-100 px-1.5 py-0.5 rounded">.sql.gz</code>, odtwarzaj wybrane punkty w czasie i synchronizuj schematy
                    </p>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 flex-wrap">
                <div class="relative min-w-[210px]">
                    <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Szukaj lokalu lub nazwy bazy..."
                        class="w-full pl-9 pr-3 py-2 text-xs border-slate-200 rounded-xl focus:ring-amber-500 focus:border-amber-500"
                    />
                </div>

                <button
                    type="button"
                    @click="openUploadModal()"
                    :disabled="processingKey !== null"
                    class="inline-flex items-center justify-center space-x-1.5 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black uppercase tracking-wider transition cursor-pointer disabled:opacity-50 shrink-0"
                >
                    <Upload class="w-4 h-4" />
                    <span>Wgraj kopię (.sql.gz)</span>
                </button>

                <button
                    type="button"
                    @click="backupAllTenants"
                    :disabled="processingKey !== null"
                    class="inline-flex items-center justify-center space-x-1.5 px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-black uppercase tracking-wider transition cursor-pointer disabled:opacity-50 shrink-0"
                >
                    <FolderArchive class="w-4 h-4" :class="{ 'animate-pulse': processingKey === 'backup-all' }" />
                    <span>{{ processingKey === 'backup-all' ? 'Kompresowanie...' : 'Backup wszystkich (.sql.gz)' }}</span>
                </button>

                <button
                    type="button"
                    @click="runTenantsMigrate"
                    :disabled="processingKey !== null"
                    class="inline-flex items-center justify-center space-x-1.5 px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-black uppercase tracking-wider transition cursor-pointer disabled:opacity-50 shrink-0"
                >
                    <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': processingKey === 'migrate-all' }" />
                    <span>{{ processingKey === 'migrate-all' ? 'Migrowanie...' : 'Uruchom tenants:migrate' }}</span>
                </button>
            </div>
        </div>

        <!-- TABELA BAZ DANYCH PER LOKAL -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-black uppercase tracking-wider text-slate-900">
                        Bazy danych i zajętość dysku per lokal
                    </h3>
                    <p class="text-[11px] text-slate-500">
                        Rozmiary odczytywane bezpośrednio z <code class="font-mono">information_schema.TABLES</code>
                    </p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="py-3.5 px-5">Lokal (ID)</th>
                            <th class="py-3.5 px-4">Nazwa bazy MySQL</th>
                            <th class="py-3.5 px-4">Rozmiar Bazy</th>
                            <th class="py-3.5 px-4">Pliki Storage</th>
                            <th class="py-3.5 px-4">Zamówienia</th>
                            <th class="py-3.5 px-4">Ostatnia kopia</th>
                            <th class="py-3.5 px-5 text-right">Backup na żądanie</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        <tr
                            v-for="item in filteredTenants"
                            :key="item.tenant_id"
                            class="hover:bg-slate-50/80 transition"
                        >
                            <td class="py-3.5 px-5">
                                <div class="flex items-center space-x-2">
                                    <span class="font-mono font-bold text-slate-900">{{ item.tenant_id }}</span>
                                    <span
                                        v-if="item.is_archived"
                                        class="px-2 py-0.5 rounded bg-red-100 text-red-700 text-[10px] font-bold"
                                    >
                                        Archiwum
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-500 mt-0.5">{{ item.company_name }}</div>
                            </td>

                            <td class="py-3.5 px-4 font-mono text-slate-700">
                                {{ item.db_name }}
                            </td>

                            <td class="py-3.5 px-4 font-mono font-bold text-slate-900 whitespace-nowrap">
                                {{ formatMb(item.db_size_mb) }} MB
                            </td>

                            <td class="py-3.5 px-4 font-mono text-slate-600 whitespace-nowrap">
                                {{ formatMb(item.storage_mb) }} MB
                            </td>

                            <td class="py-3.5 px-4 font-mono text-slate-600 whitespace-nowrap">
                                {{ item.orders_total }}
                            </td>

                            <td class="py-3.5 px-4 whitespace-nowrap">
                                <div v-if="item.last_backup_at" class="font-mono text-[11px] text-emerald-700 font-bold">
                                    {{ item.last_backup_at }}
                                </div>
                                <div v-else class="text-[11px] text-slate-400">
                                    Brak kopii
                                </div>
                                <div v-if="item.backups_count > 0" class="text-[10px] text-slate-400">
                                    Zapisanych kopii: {{ item.backups_count }}
                                </div>
                            </td>

                            <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center space-x-2">
                                    <button
                                        type="button"
                                        @click="openUploadModal(item.tenant_id)"
                                        :disabled="processingKey !== null"
                                        class="inline-flex items-center p-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 transition cursor-pointer disabled:opacity-50"
                                        title="Wgraj plik kopii z dysku dla tego lokalu"
                                    >
                                        <Upload class="w-3.5 h-3.5" />
                                    </button>

                                    <button
                                        type="button"
                                        @click="createBackup(item.tenant_id)"
                                        :disabled="processingKey !== null"
                                        class="inline-flex items-center space-x-1.5 px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-[11px] font-black uppercase tracking-wider transition cursor-pointer disabled:opacity-50"
                                    >
                                        <Archive class="w-3.5 h-3.5" />
                                        <span>{{ processingKey === `backup-${item.tenant_id}` ? 'Kompresowanie...' : 'Utwórz .sql.gz' }}</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- REPOZYTORIUM PLIKÓW KOPII ZAPASOWYCH (.SQL.GZ / .SQL) -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-black uppercase tracking-wider text-slate-900">
                        Repozytorium archiwów GZIP (<code class="font-mono text-xs">storage/app/private/tenant-backups</code>)
                    </h3>
                    <p class="text-[11px] text-slate-500">
                        Pobierz archiwum lokalnie, wgraj plik z dysku lub przywróć wybraną kopię (przed nadpisaniem danych automatycznie tworzony jest aktualny backup bezpieczeństwa)
                    </p>
                </div>

                <button
                    type="button"
                    @click="openUploadModal()"
                    :disabled="processingKey !== null"
                    class="inline-flex items-center space-x-1.5 px-3.5 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-bold transition cursor-pointer disabled:opacity-50 self-start sm:self-auto shrink-0"
                >
                    <Upload class="w-3.5 h-3.5" />
                    <span>Wgraj plik z dysku</span>
                </button>
            </div>

            <div v-if="!databaseOps.backups || databaseOps.backups.length === 0" class="p-12 text-center">
                <CheckCircle2 class="w-10 h-10 text-slate-300 mx-auto mb-2.5" />
                <p class="text-sm font-bold text-slate-700">Brak zapisanych plików kopii zapasowych</p>
                <p class="text-xs text-slate-500 mt-1">
                    Kliknij „Utwórz .sql.gz” przy wybranym lokalu lub „Wgraj kopię (.sql.gz)”, aby dodać archiwum do repozytorium.
                </p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="py-3.5 px-5">Nazwa archiwum</th>
                            <th class="py-3.5 px-4">Lokal</th>
                            <th class="py-3.5 px-4">Rozmiar (GZIP)</th>
                            <th class="py-3.5 px-4">Data utworzenia</th>
                            <th class="py-3.5 px-5 text-right">Akcje</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        <tr
                            v-for="backup in databaseOps.backups"
                            :key="backup.filename"
                            class="hover:bg-slate-50/80 transition"
                        >
                            <td class="py-3.5 px-5">
                                <div class="flex items-center space-x-2 flex-wrap gap-y-1">
                                    <span class="font-mono font-bold text-slate-900">{{ backup.filename }}</span>
                                    <span
                                        v-if="backup.is_compressed"
                                        class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-mono text-[10px] font-bold"
                                    >
                                        GZIP
                                    </span>
                                    <span
                                        v-if="backup.is_uploaded"
                                        class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 font-mono text-[10px] font-bold"
                                    >
                                        UPLOAD
                                    </span>
                                </div>
                            </td>

                            <td class="py-3.5 px-4">
                                <span class="px-2.5 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[11px] font-bold">
                                    {{ backup.tenant_id }}
                                </span>
                            </td>

                            <td class="py-3.5 px-4 font-mono text-slate-700 whitespace-nowrap">
                                {{ formatMb(backup.size_mb) }} MB
                            </td>

                            <td class="py-3.5 px-4 font-mono text-[11px] text-slate-500 whitespace-nowrap">
                                {{ backup.created_at }}
                            </td>

                            <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center space-x-2">
                                    <button
                                        v-if="canRestoreBackup(backup)"
                                        type="button"
                                        @click="openRestoreModal(backup)"
                                        :disabled="processingKey !== null"
                                        class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-[11px] font-bold transition cursor-pointer disabled:opacity-50"
                                        title="Odtwórz bazę lokalu z tej kopii zapasowej"
                                    >
                                        <RotateCcw class="w-3.5 h-3.5" />
                                        <span>Przywróć bazę</span>
                                    </button>

                                    <a
                                        :href="route('central.admin.database.download', backup.filename)"
                                        class="inline-flex items-center space-x-1.5 px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-[11px] font-bold transition"
                                    >
                                        <Download class="w-3.5 h-3.5" />
                                        <span>{{ backup.is_compressed ? 'Pobierz .sql.gz' : 'Pobierz .sql' }}</span>
                                    </a>

                                    <button
                                        type="button"
                                        @click="deleteBackup(backup.filename)"
                                        :disabled="processingKey !== null"
                                        class="inline-flex items-center p-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-600 transition cursor-pointer disabled:opacity-50"
                                        title="Usuń plik kopii zapasowej"
                                    >
                                        <Trash2 class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- MODAL RĘCZNEGO WGRYWANIA KOPII ZAPASOWEJ (.SQL.GZ / .SQL) -->
        <div
            v-if="isUploadModalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 backdrop-blur-xs p-4"
            @click.self="closeUploadModal"
        >
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-lg w-full overflow-hidden">
                <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
                    <div class="flex items-center space-x-2.5">
                        <FileUp class="w-5 h-5 text-emerald-400 shrink-0" />
                        <h3 class="text-sm font-black uppercase tracking-wider">
                            Wgraj kopię zapasową do repozytorium
                        </h3>
                    </div>
                    <button
                        type="button"
                        @click="closeUploadModal"
                        :disabled="processingKey === 'upload-backup'"
                        class="text-slate-400 hover:text-white p-1 rounded-lg cursor-pointer disabled:opacity-50"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <form @submit.prevent="submitUpload" class="p-6 space-y-4 text-xs text-slate-600">
                    <div>
                        <label class="block text-[11px] font-black uppercase tracking-wider text-slate-700 mb-1.5">
                            1. Wybierz docelowy lokal (Tenant ID)
                        </label>
                        <select
                            v-model="uploadTenantId"
                            :disabled="processingKey === 'upload-backup'"
                            class="w-full px-3.5 py-2.5 text-xs font-mono border-slate-300 rounded-xl focus:ring-emerald-500 focus:border-emerald-500"
                        >
                            <option value="" disabled>-- Wybierz lokal --</option>
                            <option
                                v-for="tenant in databaseOps.tenants"
                                :key="tenant.tenant_id"
                                :value="tenant.tenant_id"
                            >
                                {{ tenant.tenant_id }} — {{ tenant.company_name }} ({{ tenant.db_name }})
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[11px] font-black uppercase tracking-wider text-slate-700 mb-1.5">
                            2. Wybierz plik archiwum (<code class="font-mono">.sql.gz</code> lub <code class="font-mono">.sql</code>)
                        </label>
                        <input
                            type="file"
                            accept=".sql,.gz,.sql.gz,application/gzip,application/sql,text/plain"
                            :disabled="processingKey === 'upload-backup'"
                            @change="handleFileChange"
                            class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-black file:uppercase file:tracking-wider file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 border border-slate-300 rounded-xl p-1.5 cursor-pointer"
                        />
                        <div v-if="uploadFile" class="mt-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200 font-mono text-[11px] text-slate-700 flex items-center justify-between">
                            <span class="truncate pr-2">{{ uploadFile.name }}</span>
                            <span class="font-bold text-slate-900 shrink-0">{{ formatFileSize(uploadFile.size) }}</span>
                        </div>
                    </div>

                    <div v-if="uploadClientError" class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-[11px] font-bold">
                        {{ uploadClientError }}
                    </div>

                    <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-[11px] leading-relaxed">
                        Plik zostanie zweryfikowany pod kątem nagłówka GZIP i składni SQL, a następnie zapisany pod ustandaryzowaną nazwą <code class="font-mono font-bold">backup_{{ uploadTenantId || 'lokal' }}_..._upload.sql.gz</code>. Samo wgranie nie modyfikuje jeszcze aktywnej bazy danych.
                    </div>

                    <div class="pt-2 flex items-center justify-end space-x-2.5 border-t border-slate-200">
                        <button
                            type="button"
                            @click="closeUploadModal"
                            :disabled="processingKey === 'upload-backup'"
                            class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold transition cursor-pointer disabled:opacity-50"
                        >
                            Anuluj
                        </button>

                        <button
                            type="submit"
                            :disabled="processingKey === 'upload-backup' || !uploadTenantId || !uploadFile"
                            class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-black uppercase tracking-wider transition cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                        >
                            <Upload class="w-3.5 h-3.5" :class="{ 'animate-bounce': processingKey === 'upload-backup' }" />
                            <span>{{ processingKey === 'upload-backup' ? 'Wgrywanie i weryfikacja...' : 'Zapisz w repozytorium' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL POTWIERDZENIA ODTWORZENIA BAZY DANYCH (RESTORE) -->
        <div
            v-if="restoreModalBackup"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 backdrop-blur-xs p-4"
            @click.self="closeRestoreModal"
        >
            <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-lg w-full overflow-hidden">
                <div class="px-6 py-4 bg-red-50 border-b border-red-100 flex items-center justify-between">
                    <div class="flex items-center space-x-2.5 text-red-800">
                        <AlertTriangle class="w-5 h-5 text-red-600 shrink-0" />
                        <h3 class="text-sm font-black uppercase tracking-wider">
                            Potwierdź odtworzenie bazy lokalu
                        </h3>
                    </div>
                    <button
                        type="button"
                        @click="closeRestoreModal"
                        :disabled="processingKey !== null"
                        class="text-slate-400 hover:text-slate-600 p-1 rounded-lg cursor-pointer disabled:opacity-50"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <div class="p-6 space-y-4 text-xs text-slate-600">
                    <p class="leading-relaxed">
                        Zamierzasz nadpisać aktualną bazę danych lokalu
                        <span class="font-mono font-black text-slate-900 bg-slate-100 px-1.5 py-0.5 rounded">{{ restoreModalBackup.tenant_id }}</span>
                        zawartością archiwum:
                    </p>

                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 font-mono text-[11px] space-y-1">
                        <div class="font-bold text-slate-900 break-all">{{ restoreModalBackup.filename }}</div>
                        <div class="text-slate-500">
                            Utworzono: {{ restoreModalBackup.created_at }} • Rozmiar: {{ formatMb(restoreModalBackup.size_mb) }} MB
                        </div>
                    </div>

                    <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-[11px] leading-relaxed">
                        <strong>Zabezpieczenie przed utratą danych:</strong> Bezpośrednio przed importem system automatycznie zapisze pełną kopię bezpieczeństwa bieżącego stanu bazy <span class="font-mono font-bold">{{ restoreModalBackup.tenant_id }}</span>.
                    </div>

                    <div>
                        <label class="block text-[11px] font-black uppercase tracking-wider text-slate-700 mb-1.5">
                            Aby kontynuować, wpisz identyfikator lokalu:
                            <span class="font-mono text-red-600 select-all">{{ restoreModalBackup.tenant_id }}</span>
                        </label>
                        <input
                            v-model="confirmTenantInput"
                            type="text"
                            :placeholder="restoreModalBackup.tenant_id"
                            :disabled="processingKey !== null"
                            @keyup.enter="submitRestore"
                            class="w-full px-3.5 py-2.5 text-xs font-mono border-slate-300 rounded-xl focus:ring-red-500 focus:border-red-500"
                        />
                    </div>
                </div>

                <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex items-center justify-end space-x-2.5">
                    <button
                        type="button"
                        @click="closeRestoreModal"
                        :disabled="processingKey !== null"
                        class="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold transition cursor-pointer disabled:opacity-50"
                    >
                        Anuluj
                    </button>

                    <button
                        type="button"
                        @click="submitRestore"
                        :disabled="processingKey !== null || confirmTenantInput.trim() !== String(restoreModalBackup.tenant_id)"
                        class="inline-flex items-center space-x-1.5 px-4 py-2 rounded-xl bg-red-600 hover:bg-red-500 text-white text-xs font-black uppercase tracking-wider transition cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        <RotateCcw class="w-3.5 h-3.5" :class="{ 'animate-spin': processingKey === `restore-${restoreModalBackup.filename}` }" />
                        <span>
                            {{ processingKey === `restore-${restoreModalBackup.filename}` ? 'Odtwarzanie bazy...' : 'Potwierdzam i przywracam bazę' }}
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>