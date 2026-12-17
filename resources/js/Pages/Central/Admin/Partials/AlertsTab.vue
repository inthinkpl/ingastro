<script setup>
import { ref, computed } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import {
    Bell, BellRing, Plus, Trash2, Send, Play, CheckCircle2,
    AlertTriangle, Ban, Save, Clock, Mail
} from 'lucide-vue-next';

const props = defineProps({
    alertRecipients: {
        type: Array,
        default: () => [],
    },
    alertLogs: {
        type: Array,
        default: () => [],
    },
    alertEventTypes: {
        type: Object,
        default: () => ({}),
    },
});

const eventEntries = computed(() => Object.entries(props.alertEventTypes || {}));
const allEventKeys = computed(() => Object.keys(props.alertEventTypes || {}));

const isRunningCheck = ref(false);
const busyRecipientId = ref(null);
const editingRecipientId = ref(null);

const createForm = useForm({
    name: '',
    email: '',
    subscribed_events: allEventKeys.value.length ? [...allEventKeys.value] : [],
});

const editForm = useForm({
    name: '',
    subscribed_events: [],
    is_active: true,
});

const summary = computed(() => {
    const all = props.alertRecipients || [];
    return {
        total: all.length,
        active: all.filter((r) => r.is_active).length,
        logsCount: (props.alertLogs || []).length,
        criticalLogs: (props.alertLogs || []).filter((l) => l.severity === 'critical').length,
    };
});

const toggleCreateEvent = (key) => {
    const idx = createForm.subscribed_events.indexOf(key);
    if (idx === -1) {
        createForm.subscribed_events.push(key);
    } else {
        createForm.subscribed_events.splice(idx, 1);
    }
};

const selectAllCreateEvents = () => {
    createForm.subscribed_events = [...allEventKeys.value];
};

const clearAllCreateEvents = () => {
    createForm.subscribed_events = [];
};

const submitCreate = () => {
    createForm.post(route('central.admin.alerts.store'), {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset();
            createForm.subscribed_events = [...allEventKeys.value];
        },
    });
};

const startEdit = (recipient) => {
    editingRecipientId.value = recipient.id;
    editForm.name = recipient.name;
    editForm.subscribed_events = [...(recipient.subscribed_events || [])];
    editForm.is_active = Boolean(recipient.is_active);
    editForm.clearErrors();
};

const cancelEdit = () => {
    editingRecipientId.value = null;
    editForm.clearErrors();
};

const toggleEditEvent = (key) => {
    const idx = editForm.subscribed_events.indexOf(key);
    if (idx === -1) {
        editForm.subscribed_events.push(key);
    } else {
        editForm.subscribed_events.splice(idx, 1);
    }
};

const saveEdit = (recipientId) => {
    editForm.put(route('central.admin.alerts.update', recipientId), {
        preserveScroll: true,
        onSuccess: () => {
            editingRecipientId.value = null;
        },
    });
};

const toggleRecipientEventDirect = (recipient, eventKey) => {
    const current = [...(recipient.subscribed_events || [])];
    const idx = current.indexOf(eventKey);
    if (idx === -1) {
        current.push(eventKey);
    } else {
        if (current.length === 1) {
            alert('Odbiorca musi mieć zaznaczony przynajmniej jeden typ powiadomienia (lub dezaktywuj / usuń odbiorcę).');
            return;
        }
        current.splice(idx, 1);
    }

    busyRecipientId.value = recipient.id;
    router.put(
        route('central.admin.alerts.update', recipient.id),
        {
            name: recipient.name,
            subscribed_events: current,
            is_active: Boolean(recipient.is_active),
        },
        {
            preserveScroll: true,
            onFinish: () => {
                busyRecipientId.value = null;
            },
        }
    );
};

const toggleActive = (recipient) => {
    busyRecipientId.value = recipient.id;
    router.put(
        route('central.admin.alerts.update', recipient.id),
        {
            name: recipient.name,
            subscribed_events: recipient.subscribed_events || [],
            is_active: !recipient.is_active,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                busyRecipientId.value = null;
            },
        }
    );
};

const sendTest = (recipient) => {
    busyRecipientId.value = recipient.id;
    router.post(
        route('central.admin.alerts.test', recipient.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                busyRecipientId.value = null;
            },
        }
    );
};

const deleteRecipient = (recipient) => {
    if (!confirm(`Usunąć odbiorcę alertów ${recipient.email}?`)) {
        return;
    }
    busyRecipientId.value = recipient.id;
    router.delete(route('central.admin.alerts.destroy', recipient.id), {
        preserveScroll: true,
        onFinish: () => {
            busyRecipientId.value = null;
        },
    });
};

const runAlertsCheckNow = () => {
    isRunningCheck.value = true;
    router.post(route('central.admin.alerts.run'), {}, {
        preserveScroll: true,
        onFinish: () => {
            isRunningCheck.value = false;
        },
    });
};

const getEventLabel = (key) => {
    if (key === 'test') return 'Wiadomość testowa';
    return props.alertEventTypes?.[key] || key;
};
</script>

<template>
    <div class="space-y-6">
        <!-- GÓRNE METRYKI ALERTÓW -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                <div class="p-3.5 bg-blue-50 text-blue-600 rounded-xl">
                    <Mail class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Odbiorcy e-mail</div>
                    <div class="text-2xl font-black font-mono text-slate-900">{{ summary.total }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Skonfigurowanych adresów</div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                <div class="p-3.5 bg-emerald-50 text-emerald-600 rounded-xl">
                    <BellRing class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Aktywne subskrypcje</div>
                    <div class="text-2xl font-black font-mono text-emerald-600">{{ summary.active }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Otrzymują alerty (anty-spam 24h)</div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                <div class="p-3.5 bg-amber-50 text-amber-600 rounded-xl">
                    <Clock class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Wysłane alerty</div>
                    <div class="text-2xl font-black font-mono text-slate-900">{{ summary.logsCount }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Ostatnie 50 wpisów</div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between gap-3">
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Skan CRON (15 min)</div>
                    <div class="text-xs text-slate-600 mt-1">
                        Krytyczne w logu: <strong class="font-mono text-red-600">{{ summary.criticalLogs }}</strong>
                    </div>
                </div>
                <button
                    type="button"
                    @click="runAlertsCheckNow"
                    :disabled="isRunningCheck"
                    class="inline-flex items-center space-x-1.5 px-3.5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-sm cursor-pointer disabled:opacity-50 shrink-0"
                >
                    <Play class="w-3.5 h-3.5" />
                    <span>{{ isRunningCheck ? 'Skan...' : 'Skanuj teraz' }}</span>
                </button>
            </div>
        </div>

        <!-- FORMULARZ DODAWANIA NOWEGO ADRESU E-MAIL Z CHECKBOXAMI -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-5">
            <div>
                <h2 class="text-base font-black text-slate-900 flex items-center space-x-2">
                    <Bell class="w-4 h-4 text-amber-500" />
                    <span>Dodaj odbiorcę powiadomień operacyjnych</span>
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Możesz dodać dowolną liczbę adresów e-mail i dla każdego niezależnie zaznaczyć, jakie rodzaje alertów ma otrzymywać.
                </p>
            </div>

            <form @submit.prevent="submitCreate" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                            Nazwa / rola odbiorcy
                        </label>
                        <input
                            v-model="createForm.name"
                            type="text"
                            placeholder="np. Jan Kowalski (DevOps / Serwis)"
                            class="w-full rounded-xl border-slate-200 bg-slate-50 text-sm text-slate-900 placeholder-slate-400 focus:border-amber-500 focus:ring-amber-500"
                            required
                        />
                        <p v-if="createForm.errors.name" class="text-xs text-red-600 font-semibold mt-1">
                            {{ createForm.errors.name }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                            Adres e-mail
                        </label>
                        <input
                            v-model="createForm.email"
                            type="email"
                            placeholder="alerty@ingastro.pl"
                            class="w-full rounded-xl border-slate-200 bg-slate-50 text-sm font-mono text-slate-900 placeholder-slate-400 focus:border-amber-500 focus:ring-amber-500"
                            required
                        />
                        <p v-if="createForm.errors.email" class="text-xs text-red-600 font-semibold mt-1">
                            {{ createForm.errors.email }}
                        </p>
                    </div>
                </div>

                <!-- Wybór typów zdarzeń (checkboxy) -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between flex-wrap gap-2">
                        <label class="text-[11px] font-bold uppercase tracking-wider text-slate-600">
                            Rodzaje powiadomień dla tego adresu:
                        </label>
                        <div class="flex items-center space-x-2 text-[11px] font-bold">
                            <button
                                type="button"
                                @click="selectAllCreateEvents"
                                class="text-amber-600 hover:text-amber-700 cursor-pointer"
                            >
                                Zaznacz wszystkie
                            </button>
                            <span class="text-slate-300">|</span>
                            <button
                                type="button"
                                @click="clearAllCreateEvents"
                                class="text-slate-500 hover:text-slate-700 cursor-pointer"
                            >
                                Wyczyść
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                        <label
                            v-for="[eventKey, eventLabel] in eventEntries"
                            :key="eventKey"
                            class="flex items-start space-x-2.5 p-3 rounded-xl border transition cursor-pointer select-none"
                            :class="createForm.subscribed_events.includes(eventKey)
                                ? 'bg-amber-50/70 border-amber-300 text-amber-950'
                                : 'bg-slate-50 border-slate-200 text-slate-600 hover:border-slate-300'"
                        >
                            <input
                                type="checkbox"
                                :checked="createForm.subscribed_events.includes(eventKey)"
                                @change="toggleCreateEvent(eventKey)"
                                class="mt-0.5 rounded border-slate-300 text-amber-500 focus:ring-amber-500"
                            />
                            <span class="text-xs font-semibold leading-snug">{{ eventLabel }}</span>
                        </label>
                    </div>
                    <p v-if="createForm.errors.subscribed_events" class="text-xs text-red-600 font-semibold">
                        {{ createForm.errors.subscribed_events }}
                    </p>
                </div>

                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="createForm.processing || !createForm.subscribed_events.length"
                        class="inline-flex items-center space-x-1.5 px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-sm cursor-pointer disabled:opacity-50"
                    >
                        <Plus class="w-4 h-4" />
                        <span>{{ createForm.processing ? 'Zapisywanie...' : 'Dodaj odbiorcę' }}</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- LISTA ODBIORCÓW Z CHECKBOXAMI PER ADRES -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h3 class="text-sm font-black text-slate-900">Subskrypcje per adres e-mail</h3>
                <span class="text-[11px] font-mono text-slate-400">Kliknij checkbox, aby od razu zmienić subskrypcję</span>
            </div>

            <div v-if="!alertRecipients.length" class="px-6 py-10 text-center text-xs text-slate-400 font-medium">
                Brak skonfigurowanych odbiorców alertów. Dodaj pierwszy adres powyżej.
            </div>

            <div v-else class="divide-y divide-slate-100">
                <div
                    v-for="recipient in alertRecipients"
                    :key="recipient.id"
                    class="p-5 transition"
                    :class="recipient.is_active ? 'hover:bg-slate-50/70' : 'bg-slate-50/60 opacity-70'"
                >
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div class="space-y-1 min-w-[220px]">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-bold text-sm text-slate-900">{{ recipient.name }}</span>
                                <span
                                    class="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold border"
                                    :class="recipient.is_active
                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                        : 'bg-red-50 text-red-700 border-red-200'"
                                >
                                    <CheckCircle2 v-if="recipient.is_active" class="w-3 h-3" />
                                    <Ban v-else class="w-3 h-3" />
                                    <span>{{ recipient.is_active ? 'Aktywny' : 'Wstrzymany' }}</span>
                                </span>
                            </div>
                            <div class="text-xs font-mono text-slate-500">{{ recipient.email }}</div>
                            <div class="text-[11px] text-slate-400">
                                Ostatni alert: <span class="font-mono">{{ recipient.last_notified_at }}</span>
                            </div>
                        </div>

                        <!-- Checkboxy typów powiadomień dla tego odbiorcy -->
                        <div class="flex-1">
                            <div v-if="editingRecipientId === recipient.id" class="space-y-2.5">
                                <input
                                    v-model="editForm.name"
                                    type="text"
                                    class="w-full max-w-xs rounded-lg border-slate-200 bg-white text-xs font-semibold"
                                />
                                <div class="flex flex-wrap gap-2">
                                    <label
                                        v-for="[eventKey, eventLabel] in eventEntries"
                                        :key="eventKey"
                                        class="inline-flex items-center space-x-1.5 px-2.5 py-1.5 rounded-lg border text-[11px] font-semibold cursor-pointer"
                                        :class="editForm.subscribed_events.includes(eventKey)
                                            ? 'bg-amber-50 border-amber-300 text-amber-900'
                                            : 'bg-white border-slate-200 text-slate-500'"
                                    >
                                        <input
                                            type="checkbox"
                                            :checked="editForm.subscribed_events.includes(eventKey)"
                                            @change="toggleEditEvent(eventKey)"
                                            class="rounded border-slate-300 text-amber-500 focus:ring-amber-500"
                                        />
                                        <span>{{ eventLabel }}</span>
                                    </label>
                                </div>
                            </div>

                            <div v-else class="flex flex-wrap gap-2">
                                <label
                                    v-for="[eventKey, eventLabel] in eventEntries"
                                    :key="eventKey"
                                    class="inline-flex items-center space-x-1.5 px-2.5 py-1.5 rounded-lg border text-[11px] font-semibold transition cursor-pointer select-none"
                                    :class="(recipient.subscribed_events || []).includes(eventKey)
                                        ? 'bg-amber-50 border-amber-300 text-amber-900'
                                        : 'bg-white border-slate-200 text-slate-400 hover:border-slate-300'"
                                    :title="eventLabel"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="(recipient.subscribed_events || []).includes(eventKey)"
                                        :disabled="busyRecipientId === recipient.id"
                                        @change="toggleRecipientEventDirect(recipient, eventKey)"
                                        class="rounded border-slate-300 text-amber-500 focus:ring-amber-500 disabled:opacity-50"
                                    />
                                    <span>{{ eventLabel }}</span>
                                </label>
                            </div>
                        </div>

                        <!-- Akcje -->
                        <div class="flex items-center gap-1.5 shrink-0 flex-wrap">
                            <template v-if="editingRecipientId === recipient.id">
                                <button
                                    type="button"
                                    @click="saveEdit(recipient.id)"
                                    :disabled="editForm.processing || !editForm.subscribed_events.length"
                                    class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition cursor-pointer disabled:opacity-50"
                                >
                                    <Save class="w-3.5 h-3.5" />
                                    <span>Zapisz</span>
                                </button>
                                <button
                                    type="button"
                                    @click="cancelEdit"
                                    class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition cursor-pointer"
                                >
                                    Anuluj
                                </button>
                            </template>

                            <template v-else>
                                <button
                                    type="button"
                                    @click="sendTest(recipient)"
                                    :disabled="busyRecipientId === recipient.id"
                                    class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-amber-100 text-slate-700 hover:text-amber-800 text-xs font-bold transition cursor-pointer disabled:opacity-50"
                                    title="Wyślij testowy alert na ten adres"
                                >
                                    <Send class="w-3.5 h-3.5" />
                                    <span>Test</span>
                                </button>

                                <button
                                    type="button"
                                    @click="startEdit(recipient)"
                                    class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition cursor-pointer"
                                >
                                    Edytuj
                                </button>

                                <button
                                    type="button"
                                    @click="toggleActive(recipient)"
                                    :disabled="busyRecipientId === recipient.id"
                                    class="px-2.5 py-1.5 rounded-lg text-xs font-bold border transition cursor-pointer disabled:opacity-50"
                                    :class="recipient.is_active
                                        ? 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-200'
                                        : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200'"
                                >
                                    {{ recipient.is_active ? 'Wstrzymaj' : 'Wznów' }}
                                </button>

                                <button
                                    type="button"
                                    @click="deleteRecipient(recipient)"
                                    :disabled="busyRecipientId === recipient.id"
                                    class="p-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-600 border border-red-200 transition cursor-pointer disabled:opacity-50"
                                    title="Usuń odbiorcę"
                                >
                                    <Trash2 class="w-3.5 h-3.5" />
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- HISTORIA WYSŁANYCH ALERTÓW -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h3 class="text-sm font-black text-slate-900">Historia wysłanych alertów</h3>
                <span class="text-[11px] font-mono text-slate-400">Ostatnie 50 zdarzeń</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3 text-left">Data</th>
                            <th class="px-5 py-3 text-left">Poziom</th>
                            <th class="px-5 py-3 text-left">Typ zdarzenia</th>
                            <th class="px-5 py-3 text-left">Odbiorca</th>
                            <th class="px-5 py-3 text-left">Temat</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="!alertLogs.length">
                            <td colspan="5" class="px-5 py-10 text-center text-xs text-slate-400 font-medium">
                                Nie wysłano jeszcze żadnych alertów operacyjnych.
                            </td>
                        </tr>
                        <tr v-for="log in alertLogs" :key="log.id" class="hover:bg-slate-50/70 transition">
                            <td class="px-5 py-3 text-xs font-mono text-slate-500 whitespace-nowrap">
                                {{ log.sent_at }}
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <span
                                    class="inline-flex items-center space-x-1 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase border"
                                    :class="log.severity === 'critical'
                                        ? 'bg-red-50 text-red-700 border-red-200'
                                        : 'bg-amber-50 text-amber-800 border-amber-200'"
                                >
                                    <AlertTriangle class="w-3 h-3" />
                                    <span>{{ log.severity === 'critical' ? 'Krytyczny' : 'Uwaga' }}</span>
                                </span>
                            </td>
                            <td class="px-5 py-3 text-xs font-semibold text-slate-700 whitespace-nowrap">
                                {{ getEventLabel(log.event_type) }}
                            </td>
                            <td class="px-5 py-3 text-xs font-mono text-slate-600 whitespace-nowrap">
                                {{ log.recipient_email }}
                            </td>
                            <td class="px-5 py-3 text-xs text-slate-800">
                                {{ log.subject }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>