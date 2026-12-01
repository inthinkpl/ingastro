<script setup>
import { ref, computed } from 'vue';
import { QrCode, Printer, Download, X, Copy, Check } from 'lucide-vue-next';

const props = defineProps({
    isOpen: Boolean,
    restaurantName: { type: String, default: 'Nasz Lokal' }
});

defineEmits(['close']);

const tableNumber = ref('');
const copied = ref(false);

const targetUrl = computed(() => {
    const origin = typeof window !== 'undefined' ? window.location.origin : '';
    const base = `${origin}/menu`;
    const cleanTable = String(tableNumber.value || '').trim();
    return cleanTable ? `${base}?table=${encodeURIComponent(cleanTable)}` : base;
});

const qrImageUrl = computed(() => {
    return `https://api.qrserver.com/v1/create-qr-code/?size=400x400&margin=12&data=${encodeURIComponent(targetUrl.value)}`;
});

const copyLink = async () => {
    try {
        await navigator.clipboard.writeText(targetUrl.value);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2000);
    } catch (e) {}
};

const printQrCard = () => {
    const win = window.open('', '_blank', 'width=450,height=600');
    if (!win) return;

    const label = tableNumber.value ? `STOLIK NR ${tableNumber.value}` : 'ZAMÓW ONLINE Z MENU';

    win.document.write(`
        <!DOCTYPE html>
        <html>
        <head>
            <title>Kod QR - ${props.restaurantName}</title>
            <style>
                body { font-family: sans-serif; text-align: center; padding: 30px; color: #0f172a; }
                .card { border: 2px solid #0f172a; border-radius: 20px; padding: 24px; max-width: 320px; margin: 0 auto; }
                h1 { font-size: 18px; margin: 0 0 6px; text-transform: uppercase; letter-spacing: 1px; }
                .badge { display: inline-block; background: #f59e0b; color: #000; font-weight: 800; font-size: 12px; padding: 4px 12px; border-radius: 999px; margin-bottom: 16px; }
                img { width: 220px; height: 220px; display: block; margin: 0 auto 14px; }
                p { font-size: 12px; color: #475569; margin: 0; }
            </style>
        </head>
        <body>
            <div class="card">
                <h1>${props.restaurantName}</h1>
                <div class="badge">${label}</div>
                <img src="${qrImageUrl.value}" onload="window.print(); window.close();" />
                <p>Zeskanuj aparatem telefonu,<br>aby zobaczyć menu i zamówić.</p>
            </div>
        </body>
        </html>
    `);
    win.document.close();
};
</script>

<template>
    <div v-if="isOpen" class="fixed inset-0 bg-slate-900/60 dark:bg-black/80 backdrop-blur-sm flex items-center justify-center p-4 z-50">
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 w-full max-w-md shadow-2xl space-y-5">
            
            <div class="border-b border-slate-100 dark:border-slate-800 pb-3 flex justify-between items-center">
                <h3 class="text-xs font-bold text-amber-600 dark:text-amber-500 uppercase tracking-widest flex items-center space-x-2">
                    <QrCode class="w-4 h-4" />
                    <span>Generator Kodów QR (Stoliki / Ulotki)</span>
                </h3>
                <button type="button" @click="$emit('close')" class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-1 cursor-pointer">
                    <X class="w-5 h-5" />
                </button>
            </div>

            <div class="space-y-4 text-xs">
                <div>
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">
                        Numer stolika (opcjonalnie)
                    </label>
                    <input
                        v-model="tableNumber"
                        type="text"
                        placeholder="np. 5 (zostaw puste dla ogólnego QR na ulotki)"
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white placeholder-slate-400 focus:border-amber-500 focus:outline-none"
                    />
                </div>

                <!-- PODGLĄD KODU QR -->
                <div class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-2xl p-5 flex flex-col items-center space-y-3">
                    <div class="bg-white p-3 rounded-2xl shadow-sm">
                        <img :src="qrImageUrl" alt="Kod QR menu" class="w-44 h-44 object-contain" />
                    </div>
                    <div class="flex items-center space-x-2 max-w-full">
                        <span class="text-[11px] font-mono text-slate-500 dark:text-slate-400 truncate">{{ targetUrl }}</span>
                        <button
                            type="button"
                            @click="copyLink"
                            class="text-amber-600 dark:text-amber-400 hover:underline font-bold flex items-center space-x-1 shrink-0 cursor-pointer"
                        >
                            <Check v-if="copied" class="w-3.5 h-3.5 text-emerald-500" />
                            <Copy v-else class="w-3.5 h-3.5" />
                            <span>{{ copied ? 'Skopiowano' : 'Kopiuj' }}</span>
                        </button>
                    </div>
                </div>

                <div class="flex space-x-2 pt-2">
                    <a
                        :href="qrImageUrl"
                        download="menu-qr.png"
                        target="_blank"
                        class="w-1/2 bg-slate-100 dark:bg-[#0B0F19] hover:bg-slate-200 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 py-3 rounded-xl font-bold uppercase flex items-center justify-center space-x-1.5 transition"
                    >
                        <Download class="w-4 h-4 text-amber-500" />
                        <span>Pobierz PNG</span>
                    </a>
                    <button
                        type="button"
                        @click="printQrCard"
                        class="w-1/2 bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 text-white py-3 rounded-xl font-bold uppercase flex items-center justify-center space-x-1.5 shadow-lg cursor-pointer transition"
                    >
                        <Printer class="w-4 h-4" />
                        <span>Drukuj wizytówkę</span>
                    </button>
                </div>
            </div>

        </div>
    </div>
</template>