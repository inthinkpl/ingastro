<script setup>
import { ref } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { Edit2, XCircle, Send } from 'lucide-vue-next';

defineProps({
    emailTemplates: Array,
    reminderLogs: {
        type: Array,
        default: () => [],
    },
});

const isEditEmailModalOpen = ref(false);
const isRunningCheck = ref(false);

const editEmailForm = useForm({
    id: '',
    subject: '',
    body: '',
    is_active: true,
    available_variables: {},
    name: ''
});

const testEmailForm = useForm({
    test_email: 'kontakt@ingastro.pl'
});

const openEditEmail = (template) => {
    editEmailForm.id = template.id;
    editEmailForm.name = template.name;
    editEmailForm.subject = template.subject;
    editEmailForm.body = template.body;
    editEmailForm.is_active = !!template.is_active;
    editEmailForm.available_variables = template.available_variables || {};
    isEditEmailModalOpen.value = true;
};

const submitEditEmail = () => {
    editEmailForm.put(route('central.admin.email-templates.update', editEmailForm.id), {
        onSuccess: () => isEditEmailModalOpen.value = false,
    });
};

const sendTestEmail = () => {
    testEmailForm.post(route('central.admin.email-templates.test', editEmailForm.id), {
        preserveScroll: true,
        onSuccess: () => {
            alert(`Wysłano testowy e-mail na adres ${testEmailForm.test_email}!`);
        }
    });
};

const runExpirationCheckNow = () => {
    isRunningCheck.value = true;
    router.post(route('central.admin.reminders.run'), {}, {
        preserveScroll: true,
        onFinish: () => {
            isRunningCheck.value = false;
        },
    });
};
</script>

<template>
    <div class="space-y-6 pt-4">
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-slate-500 border-b border-slate-200 uppercase text-xs font-bold tracking-wider">
                    <tr>
                        <th class="px-6 py-4">Zdarzenie / Powiadomienie</th>
                        <th class="px-6 py-4">Temat Wiadomości</th>
                        <th class="px-6 py-4">Stan wysyłki</th>
                        <th class="px-6 py-4 text-right">Edycja</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="tpl in emailTemplates" :key="tpl.id" class="hover:bg-slate-50 transition">
                        <td class="px-6 py-4">
                            <div class="font-bold text-slate-900">{{ tpl.name }}</div>
                            <div class="text-xs font-mono text-slate-500 mt-0.5">{{ tpl.event_key }}</div>
                        </td>
                        <td class="px-6 py-4 font-medium text-slate-600 truncate max-w-xs">{{ tpl.subject }}</td>
                        <td class="px-6 py-4">
                            <span v-if="tpl.is_active" class="px-3 py-1 bg-emerald-100 text-emerald-800 rounded-full text-xs font-bold uppercase">Włączone</span>
                            <span v-else class="px-3 py-1 bg-slate-100 text-slate-600 rounded-full text-xs font-bold uppercase">Wstrzymane</span>
                        </td>
                        <td class="px-6 py-4 text-right space-x-2">
                            <button @click="openEditEmail(tpl)" class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition cursor-pointer">
                                <Edit2 class="w-4 h-4" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- REJESTR AUTOMATYCZNYCH PRZYPOMNIEŃ SUBSKRYPCYJNYCH (CRON) -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-black uppercase tracking-wider text-slate-900">
                        Logi automatycznych przypomnień subskrypcyjnych (Cron)
                    </h3>
                    <p class="text-xs text-slate-500">
                        Historia wysyłek na 7, 3 i 1 dzień przed końcem ważności oraz po wygaśnięciu konta
                    </p>
                </div>

                <button
                    type="button"
                    @click="runExpirationCheckNow"
                    :disabled="isRunningCheck"
                    class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-sm cursor-pointer shrink-0 disabled:opacity-50"
                >
                    {{ isRunningCheck ? 'Sprawdzanie...' : 'Uruchom sprawdzanie teraz' }}
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/60 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="py-3 px-5">Data wysyłki</th>
                            <th class="py-3 px-4">Lokal (Tenant)</th>
                            <th class="py-3 px-4">Typ powiadomienia</th>
                            <th class="py-3 px-4">Data wygaśnięcia</th>
                            <th class="py-3 px-5">Adres odbiorcy</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        <tr v-if="!reminderLogs || reminderLogs.length === 0">
                            <td colspan="5" class="py-8 text-center text-slate-400 font-bold uppercase tracking-wider">
                                Brak zarejestrowanych wysyłek przypomnień
                            </td>
                        </tr>

                        <tr v-for="log in reminderLogs" :key="log.id" class="hover:bg-slate-50">
                            <td class="py-3 px-5 font-mono text-slate-600 whitespace-nowrap">{{ log.sent_at }}</td>
                            <td class="py-3 px-4 font-mono font-bold text-amber-600">{{ log.tenant_id }}</td>
                            <td class="py-3 px-4">
                                <span
                                    :class="{
                                        'bg-red-100 text-red-800': log.reminder_type === 'expired',
                                        'bg-amber-100 text-amber-800': log.reminder_type === '1_day',
                                        'bg-blue-100 text-blue-800': log.reminder_type === '3_days',
                                        'bg-slate-100 text-slate-700': log.reminder_type === '7_days',
                                    }"
                                    class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase"
                                >
                                    {{
                                        log.reminder_type === 'expired' ? 'Wygasła' :
                                        log.reminder_type === '1_day' ? '1 dzień przed' :
                                        log.reminder_type === '3_days' ? '3 dni przed' : '7 dni przed'
                                    }}
                                </span>
                            </td>
                            <td class="py-3 px-4 font-mono text-slate-700">{{ log.target_end_date }}</td>
                            <td class="py-3 px-5 font-mono text-slate-600">{{ log.sent_to_email }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL: EDYCJA SZABLONU E-MAIL -->
    <div v-if="isEditEmailModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl overflow-hidden max-h-[90vh] flex flex-col">
            <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-white z-10 shrink-0">
                <h3 class="font-black text-lg text-slate-900">Edycja: {{ editEmailForm.name }}</h3>
                <button @click="isEditEmailModalOpen = false"><XCircle class="w-5 h-5 text-slate-400 cursor-pointer" /></button>
            </div>
            
            <div class="flex flex-col md:flex-row overflow-hidden flex-1">
                <form @submit.prevent="submitEditEmail" class="flex-1 p-6 space-y-4 overflow-y-auto border-r border-slate-100">
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Temat Wiadomości</label>
                        <input type="text" v-model="editEmailForm.subject" required class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500" />
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Treść (wspiera HTML)</label>
                        <textarea v-model="editEmailForm.body" rows="10" required class="w-full border-slate-200 rounded-xl text-sm font-mono focus:ring-amber-500 focus:border-amber-500"></textarea>
                    </div>

                    <label class="flex items-center space-x-2 cursor-pointer pt-2">
                        <input type="checkbox" v-model="editEmailForm.is_active" class="w-4 h-4 text-amber-500 border-slate-300 rounded focus:ring-amber-500">
                        <span class="text-sm font-bold text-slate-900">Wysyłka automatyczna aktywna</span>
                    </label>

                    <div class="pt-4 flex justify-end space-x-3">
                        <button type="submit" class="px-5 py-2 text-sm font-bold bg-amber-500 hover:bg-amber-400 text-slate-950 rounded-xl cursor-pointer" :disabled="editEmailForm.processing">Zapisz Szablon</button>
                    </div>
                </form>

                <div class="w-full md:w-72 bg-slate-50 p-6 overflow-y-auto space-y-6">
                    <div>
                        <h4 class="text-xs font-bold uppercase text-slate-500 mb-3 border-b border-slate-200 pb-2">Dostępne zmienne</h4>
                        <ul class="space-y-2">
                            <li v-for="(desc, key) in editEmailForm.available_variables" :key="key" class="text-sm">
                                <code class="bg-amber-100 text-amber-900 px-1.5 py-0.5 rounded font-mono text-xs">{<span v-text="key"></span>}</code>
                                <span class="block text-xs text-slate-500 mt-0.5">{{ desc }}</span>
                            </li>
                        </ul>
                    </div>

                    <div>
                        <h4 class="text-xs font-bold uppercase text-slate-500 mb-3 border-b border-slate-200 pb-2 flex items-center"><Send class="w-4 h-4 mr-2"/> Wyślij Test</h4>
                        <div class="space-y-3">
                            <input type="email" v-model="testEmailForm.test_email" placeholder="Wpisz adres email" required class="w-full border-slate-200 rounded-lg text-sm" />
                            <button @click="sendTestEmail" :disabled="testEmailForm.processing" class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold py-2 rounded-lg transition flex items-center justify-center cursor-pointer">
                                Wyślij test
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>