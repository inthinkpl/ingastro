<script setup>
import { computed } from 'vue';
import { Truck, Trash2, Sparkles, Plus, Coins, ArrowRight, Gift, ShoppingBag } from 'lucide-vue-next';

const props = defineProps({
    cart: { type: Array, required: true },
    subtotal: { type: Number, required: true },
    freeDeliverySettings: { type: Object, default: () => ({ enabled: true, minAmount: 60.00 }) },
    freeDeliveryRemaining: { type: Number, default: 0 },
    freeDeliveryProgress: { type: Number, default: 0 },
    autoDiscount: { type: Number, default: 0 },
    freeItemsFromPromo: { type: Array, default: () => [] },
    upsellSettings: { type: Object, default: () => ({ enabled: true }) },
    upsellProducts: { type: Array, default: () => [] },
    pointsToEarn: { type: Number, default: 0 },
    themeMode: { type: String, default: 'dark' }
});

defineEmits(['remove-item', 'add-upsell', 'go-to-step2']);

const isLight = computed(() => props.themeMode === 'light');
const isAddModifier = (mod) => (mod?.action || '').toUpperCase() === 'ADD';
</script>

<template>
    <div class="space-y-4">
        <!-- PASEK DARMOWEJ DOSTAWY -->
        <div
            v-if="freeDeliverySettings?.enabled"
            :class="isLight ? 'bg-slate-50 border-slate-200' : 'bg-[#0B0F19] border-slate-800'"
            class="p-3 rounded-xl border space-y-1.5"
        >
            <div class="flex items-center justify-between text-[11px]">
                <span
                    :class="isLight ? 'text-slate-600' : 'text-slate-300'"
                    class="flex items-center space-x-1.5 font-medium"
                >
                    <Truck class="w-3.5 h-3.5 text-amber-500 shrink-0" />
                    <span v-if="freeDeliveryRemaining > 0">
                        Do darmowej dostawy brakuje <strong :class="isLight ? 'text-amber-600' : 'text-amber-400'">{{ freeDeliveryRemaining.toFixed(2) }} zł</strong>
                    </span>
                    <span v-else :class="isLight ? 'text-emerald-600' : 'text-emerald-400'" class="font-bold">
                        Masz DARMOWĄ DOSTAWĘ! 🎉
                    </span>
                </span>
                <span :class="isLight ? 'text-slate-500' : 'text-slate-400'" class="font-mono font-bold text-[10px]">
                    {{ freeDeliveryProgress }}%
                </span>
            </div>
            <div :class="isLight ? 'bg-slate-200' : 'bg-slate-800'" class="w-full h-1.5 rounded-full overflow-hidden">
                <div
                    class="h-full transition-all duration-300 rounded-full"
                    :class="freeDeliveryRemaining <= 0 ? 'bg-emerald-500' : 'bg-amber-500'"
                    :style="{ width: freeDeliveryProgress + '%' }"
                ></div>
            </div>
        </div>

        <!-- PUSTY KOSZYK -->
        <div
            v-if="cart.length === 0"
            :class="isLight ? 'bg-slate-50 border-slate-200 text-slate-500' : 'bg-[#0B0F19]/60 border-slate-800 text-slate-400'"
            class="border border-dashed rounded-2xl p-6 text-center space-y-2"
        >
            <ShoppingBag :class="isLight ? 'text-slate-300' : 'text-slate-600'" class="w-8 h-8 mx-auto" />
            <p class="text-xs font-semibold">Twój koszyk jest pusty</p>
            <p class="text-[11px] opacity-80">Wybierz danie z menu po lewej stronie, aby rozpocząć zamówienie.</p>
        </div>

        <!-- LISTA POZYCJI W KOSZYKU -->
        <div v-else class="space-y-2.5 max-h-64 overflow-y-auto pr-1">
            <div
                v-for="(item, index) in cart"
                :key="index"
                :class="isLight ? 'bg-slate-50 border-slate-200' : 'bg-[#0B0F19] border-slate-800'"
                class="p-3 rounded-xl border flex items-start justify-between gap-2"
            >
                <div class="space-y-1 min-w-0">
                    <div :class="isLight ? 'text-slate-900' : 'text-white'" class="text-xs font-bold truncate">
                        {{ item.quantity }}x {{ item.name }}
                    </div>
                    <div :class="isLight ? 'text-slate-500' : 'text-slate-400'" class="text-[10px]">
                        {{ item.baseSize || item.size }}
                    </div>

                    <!-- WYBRANE OPCJE PRODUKTU (NP. MIĘSO, SOS) -->
                    <div
                        v-if="item.selected_options && item.selected_options.length > 0"
                        class="flex flex-wrap gap-1 pt-0.5"
                    >
                        <span
                            v-for="(opt, oIdx) in item.selected_options"
                            :key="oIdx"
                            :class="isLight
                                ? 'bg-amber-50 text-amber-800 border-amber-200'
                                : 'bg-amber-500/10 text-amber-300 border-amber-500/30'"
                            class="text-[9px] px-1.5 py-0.5 rounded border font-semibold"
                        >
                            <span v-if="opt.group_name" class="opacity-75">{{ opt.group_name }}: </span>{{ opt.name }}<template v-if="Number(opt.price) > 0"> (+{{ Number(opt.price).toFixed(2) }} zł)</template>
                        </span>
                    </div>

                    <!-- MODYFIKATORY BOM (EXTRA / BEZ) -->
                    <div v-if="item.modifiers && item.modifiers.length > 0" class="flex flex-wrap gap-1 pt-0.5">
                        <span
                            v-for="(mod, mIdx) in item.modifiers"
                            :key="mIdx"
                            :class="isAddModifier(mod)
                                ? (isLight ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30')
                                : (isLight ? 'bg-red-50 text-red-700 border-red-200' : 'bg-red-500/10 text-red-400 border-red-500/30')"
                            class="text-[9px] px-1.5 py-0.5 rounded border font-medium"
                        >
                            {{ isAddModifier(mod) ? '+' : '-' }} {{ mod.name }}<template v-if="isAddModifier(mod) && Number(mod.extra_price) > 0"> (+{{ Number(mod.extra_price).toFixed(2) }} zł)</template>
                        </span>
                    </div>
                </div>

                <div class="flex items-center space-x-2 shrink-0">
                    <span :class="isLight ? 'text-amber-600' : 'text-amber-400'" class="font-mono font-bold text-xs">
                        {{ (item.price * item.quantity).toFixed(2) }} zł
                    </span>
                    <button
                        type="button"
                        @click="$emit('remove-item', index)"
                        :class="isLight ? 'text-slate-400 hover:text-red-600' : 'text-slate-500 hover:text-red-400'"
                        class="p-1 transition cursor-pointer"
                        title="Usuń pozycję"
                    >
                        <Trash2 class="w-3.5 h-3.5" />
                    </button>
                </div>
            </div>

            <!-- POZYCJE GRATIS Z AUTOMATYCZNYCH PROMOCJI -->
            <div
                v-for="(freeItem, fIdx) in freeItemsFromPromo"
                :key="'free-' + fIdx"
                :class="isLight ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-emerald-950/50 border-emerald-800/60 text-emerald-300'"
                class="p-2.5 rounded-xl border flex items-center justify-between text-xs"
            >
                <div class="flex items-center space-x-2">
                    <Gift class="w-4 h-4 text-emerald-500 shrink-0" />
                    <span class="font-bold">{{ freeItem.quantity || 1 }}x {{ freeItem.name }}</span>
                </div>
                <span class="text-[10px] font-black uppercase bg-emerald-500 text-slate-950 px-2 py-0.5 rounded-md">
                    GRATIS
                </span>
            </div>
        </div>

        <!-- AUTOMATYCZNY RABAT Z PROMOCJI -->
        <div
            v-if="autoDiscount > 0"
            :class="isLight ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-emerald-950/60 border-emerald-900 text-emerald-400'"
            class="p-2.5 rounded-xl border text-xs font-bold flex justify-between items-center"
        >
            <span class="flex items-center space-x-1.5">
                <Sparkles class="w-4 h-4 text-emerald-500" />
                <span>Rabat z promocji:</span>
            </span>
            <span class="font-mono">-{{ autoDiscount.toFixed(2) }} zł</span>
        </div>

        <!-- UPSELLING / DODATKI -->
        <div
            v-if="upsellSettings?.enabled && upsellProducts.length > 0 && cart.length > 0"
            :class="isLight ? 'border-slate-200' : 'border-slate-800'"
            class="pt-2 border-t space-y-2"
        >
            <span :class="isLight ? 'text-slate-500' : 'text-slate-400'" class="block text-[10px] font-bold uppercase tracking-wider">
                Może dobierzesz coś jeszcze?
            </span>
            <div class="grid grid-cols-2 gap-1.5">
                <button
                    v-for="prod in upsellProducts"
                    :key="prod.id"
                    type="button"
                    @click="$emit('add-upsell', prod)"
                    :class="isLight
                        ? 'bg-slate-50 hover:bg-amber-50 border-slate-200 hover:border-amber-400 text-slate-700'
                        : 'bg-[#0B0F19] hover:bg-slate-800 border-slate-800 hover:border-amber-500/40 text-slate-300'"
                    class="p-2 rounded-xl border text-left transition flex items-center justify-between gap-1 cursor-pointer group"
                >
                    <div class="min-w-0">
                        <div class="text-[11px] font-bold truncate">{{ prod.name }}</div>
                        <div :class="isLight ? 'text-amber-600' : 'text-amber-400'" class="text-[10px] font-mono font-bold">
                            +{{ prod.variants[0].price }} zł
                        </div>
                    </div>
                    <Plus class="w-3.5 h-3.5 text-amber-500 shrink-0 group-hover:scale-110 transition" />
                </button>
            </div>
        </div>

        <!-- PUNKTY LOJALNOŚCIOWE I PODSUMOWANIE KROKU 1 -->
        <div v-if="cart.length > 0" class="space-y-3 pt-2 border-t" :class="isLight ? 'border-slate-200' : 'border-slate-800'">
            <div
                :class="isLight ? 'bg-amber-50 border-amber-200 text-amber-700' : 'bg-amber-500/10 border-amber-500/30 text-amber-400'"
                class="border rounded-xl px-3 py-2 flex items-center justify-between text-[11px]"
            >
                <span class="flex items-center space-x-1.5 font-bold">
                    <Coins class="w-3.5 h-3.5 text-amber-500" />
                    <span>Zyskasz punktów:</span>
                </span>
                <span class="font-mono font-black">+{{ pointsToEarn }} pkt</span>
            </div>

            <div class="flex justify-between items-center">
                <span :class="isLight ? 'text-slate-600' : 'text-slate-400'" class="text-xs font-bold uppercase">Suma częściowa:</span>
                <span :class="isLight ? 'text-slate-900' : 'text-white'" class="text-lg font-black font-mono">
                    {{ Math.max(0, subtotal - autoDiscount).toFixed(2) }} zł
                </span>
            </div>

            <button
                type="button"
                @click="$emit('go-to-step2')"
                class="w-full bg-red-600 hover:bg-red-700 text-white font-bold py-3.5 rounded-xl text-xs uppercase tracking-wider transition flex items-center justify-center space-x-2 shadow-lg shadow-red-600/20 cursor-pointer"
            >
                <span>Przejdź do dostawy</span>
                <ArrowRight class="w-4 h-4" />
            </button>
        </div>
    </div>
</template>