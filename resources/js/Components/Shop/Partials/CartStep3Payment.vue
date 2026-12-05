<script setup>
import { computed } from 'vue';
import {
    Gift, Loader2, ShieldCheck, Coins, ArrowLeft, Send, Banknote
} from 'lucide-vue-next';

const props = defineProps({
    form: { type: Object, required: true },
    hasOnlinePayment: { type: Boolean, default: false },
    isLoyaltyEligible: { type: Boolean, default: false },
    loyaltyDiscountAmount: { type: Number, default: 0 },
    showOtpInput: { type: Boolean, default: false },
    otpCode: { type: String, default: '' },
    isSendingOtp: { type: Boolean, default: false },
    isVerifyingOtp: { type: Boolean, default: false },
    loyaltyMessage: { type: String, default: '' },
    appliedDiscount: { type: Object, default: null },
    discountCodeInput: { type: String, default: '' },
    isValidatingCode: { type: Boolean, default: false },
    pointsToEarn: { type: Number, default: 0 },
    cartTotal: { type: Number, required: true },
    packagingFee: { type: Number, default: 0 },
    minOrderWarning: { type: String, default: null },
    themeMode: { type: String, default: 'dark' }
});

defineEmits([
    'update:otpCode', 'update:discountCodeInput',
    'send-otp', 'verify-otp', 'apply-discount', 'remove-discount',
    'go-to-step2', 'checkout', 'open-privacy'
]);

const isLight = computed(() => props.themeMode === 'light');
const isTableOrder = computed(() => props.form.type === 'lokal');
const totalDue = computed(() => props.cartTotal + props.packagingFee);
</script>

<template>
    <div class="space-y-4">
        <div>
            <label :class="isLight ? 'text-slate-500' : 'text-slate-400'" class="block text-[10px] font-bold uppercase mb-1.5">
                Forma płatności:
            </label>

            <!-- WARIANT A: PŁATNOŚCI ONLINE SKONFIGUROWANE -->
            <div v-if="hasOnlinePayment" class="grid grid-cols-3 gap-1.5">
                <button
                    type="button"
                    @click="form.payment_method = 'blik'"
                    :class="form.payment_method === 'blik'
                        ? (isLight ? 'bg-amber-50 text-amber-700 border-amber-500 font-bold' : 'bg-amber-500/20 text-amber-400 border-amber-500 font-bold')
                        : (isLight ? 'bg-slate-50 text-slate-600 border-slate-200' : 'bg-[#0B0F19] text-slate-400 border-slate-800')"
                    class="py-2 rounded-xl text-[10px] border text-center cursor-pointer transition"
                >BLIK</button>

                <button
                    type="button"
                    @click="form.payment_method = 'payu'"
                    :class="form.payment_method === 'payu'
                        ? (isLight ? 'bg-emerald-50 text-emerald-700 border-emerald-500 font-bold' : 'bg-emerald-500/20 text-emerald-400 border-emerald-500 font-bold')
                        : (isLight ? 'bg-slate-50 text-slate-600 border-slate-200' : 'bg-[#0B0F19] text-slate-400 border-slate-800')"
                    class="py-2 rounded-xl text-[10px] border text-center cursor-pointer transition"
                >Online / Karta</button>

                <button
                    type="button"
                    @click="form.payment_method = 'gotówka'"
                    :class="form.payment_method === 'gotówka'
                        ? (isLight ? 'bg-blue-50 text-blue-700 border-blue-500 font-bold' : 'bg-blue-500/20 text-blue-400 border-blue-500 font-bold')
                        : (isLight ? 'bg-slate-50 text-slate-600 border-slate-200' : 'bg-[#0B0F19] text-slate-400 border-slate-800')"
                    class="py-2 rounded-xl text-[10px] border text-center cursor-pointer transition"
                >{{ isTableOrder ? 'U kelnera / Bar' : 'Przy odbiorze' }}</button>
            </div>

            <!-- WARIANT B: BRAK PŁATNOŚCI ONLINE -> PŁATNOŚĆ NA MIEJSCU / PRZY ODBIORZE -->
            <div
                v-else
                :class="isLight
                    ? 'bg-blue-50/70 border-blue-200'
                    : 'bg-[#0B0F19] border-blue-500/40'"
                class="border rounded-xl p-3 flex items-center space-x-3"
            >
                <div
                    :class="isLight ? 'bg-blue-100 text-blue-600' : 'bg-blue-500/10 text-blue-400'"
                    class="p-2 rounded-lg shrink-0"
                >
                    <Banknote class="w-4 h-4" />
                </div>
                <div>
                    <div :class="isLight ? 'text-slate-900' : 'text-white'" class="text-xs font-bold">
                        {{ isTableOrder ? 'Płatność u kelnera lub przy barze' : 'Gotówka przy odbiorze' }}
                    </div>
                    <div :class="isLight ? 'text-slate-600' : 'text-slate-400'" class="text-[10px]">
                        {{ isTableOrder
                            ? 'Zamówienie trafi prosto na kuchnię, a rachunek opłacisz na miejscu.'
                            : 'Płatność bezpośrednio u kuriera lub przy odbiorze w lokalu.' }}
                    </div>
                </div>
            </div>
        </div>

        <!-- PROGRAM LOJALNOŚCIOWY -->
        <div
            v-if="isLoyaltyEligible && loyaltyDiscountAmount === 0"
            :class="isLight
                ? 'bg-amber-50 border-amber-300'
                : 'bg-amber-500/10 border-amber-500/30'"
            class="border rounded-2xl p-3.5 space-y-2"
        >
            <div
                :class="isLight ? 'text-amber-700' : 'text-amber-400'"
                class="flex items-center space-x-1.5 font-bold text-xs"
            >
                <Gift class="w-4 h-4 text-amber-500" />
                <span>Masz punkty lojalnościowe!</span>
            </div>
            <p :class="isLight ? 'text-slate-600' : 'text-slate-300'" class="text-[10px] leading-relaxed">
                Ten numer posiada punkty kwalifikujące się do rabatu. Wyślij kod SMS, aby odblokować zniżkę.
            </p>

            <button
                v-if="!showOtpInput"
                @click="$emit('send-otp')"
                :disabled="isSendingOtp"
                type="button"
                class="w-full bg-amber-500 hover:bg-amber-600 text-slate-950 font-black text-xs py-2 rounded-xl uppercase cursor-pointer flex items-center justify-center space-x-1 transition"
            >
                <Loader2 v-if="isSendingOtp" class="w-3.5 h-3.5 animate-spin" />
                <span v-else>Wyślij Kod SMS</span>
            </button>

            <div v-else class="space-y-2 pt-1">
                <input
                    :value="otpCode"
                    @input="$emit('update:otpCode', $event.target.value)"
                    type="text"
                    maxlength="4"
                    placeholder="Wpisz 4-cyfrowy kod z SMS"
                    :class="isLight
                        ? 'bg-white border-amber-400 text-slate-900'
                        : 'bg-[#0B0F19] border-amber-500 text-white'"
                    class="w-full border rounded-xl p-2 text-center text-xs font-mono tracking-widest"
                />
                <button
                    @click="$emit('verify-otp')"
                    :disabled="isVerifyingOtp || otpCode.length < 4"
                    type="button"
                    class="w-full bg-emerald-500 hover:bg-emerald-600 text-slate-950 font-black text-xs py-2 rounded-xl uppercase cursor-pointer flex items-center justify-center space-x-1 transition"
                >
                    <Loader2 v-if="isVerifyingOtp" class="w-3.5 h-3.5 animate-spin" />
                    <span v-else>Zastosuj Rabat</span>
                </button>
            </div>

            <p v-if="loyaltyMessage" :class="isLight ? 'text-amber-700' : 'text-amber-400'" class="text-[10px] italic">
                {{ loyaltyMessage }}
            </p>
        </div>

        <div
            v-if="loyaltyDiscountAmount > 0"
            :class="isLight
                ? 'bg-emerald-50 border-emerald-200 text-emerald-700'
                : 'bg-emerald-950/60 border-emerald-900 text-emerald-400'"
            class="border p-2.5 rounded-xl text-xs font-bold flex justify-between items-center"
        >
            <span class="flex items-center space-x-1">
                <ShieldCheck class="w-4 h-4 text-emerald-500" />
                <span>Rabat lojalnościowy:</span>
            </span>
            <span class="font-mono text-sm">-{{ loyaltyDiscountAmount.toFixed(2) }} zł</span>
        </div>

        <!-- KOD RABATOWY -->
        <div
            :class="isLight ? 'bg-slate-50 border-slate-200' : 'bg-[#0B0F19] border-slate-800'"
            class="p-2.5 rounded-xl border space-y-2"
        >
            <div v-if="!appliedDiscount" class="flex space-x-2">
                <input
                    :value="discountCodeInput"
                    @input="$emit('update:discountCodeInput', $event.target.value)"
                    type="text"
                    placeholder="Kod rabatowy"
                    :class="isLight
                        ? 'bg-white border-slate-200 text-slate-900 placeholder-slate-400'
                        : 'bg-slate-900 border-slate-800 text-white placeholder-slate-500'"
                    class="w-2/3 border rounded-xl px-3 py-1.5 text-xs uppercase font-mono"
                />
                <button
                    type="button"
                    @click="$emit('apply-discount')"
                    :disabled="!discountCodeInput || isValidatingCode"
                    :class="isLight
                        ? 'bg-slate-200 hover:bg-red-600 text-slate-800 hover:text-white'
                        : 'bg-slate-800 hover:bg-red-600 text-white'"
                    class="w-1/3 disabled:opacity-50 font-bold rounded-xl text-xs uppercase cursor-pointer flex items-center justify-center transition"
                >
                    <Loader2 v-if="isValidatingCode" class="w-3.5 h-3.5 animate-spin" />
                    <span v-else>Użyj</span>
                </button>
            </div>

            <div v-if="appliedDiscount" class="flex justify-between items-center text-xs">
                <span :class="isLight ? 'text-emerald-600' : 'text-emerald-400'" class="font-mono font-bold uppercase">
                    {{ appliedDiscount.code }}
                </span>
                <button type="button" @click="$emit('remove-discount')" class="text-slate-400 hover:text-red-500 font-bold cursor-pointer">✕</button>
            </div>
        </div>

        <!-- PUNKTY KROK 3 -->
        <div
            :class="isLight
                ? 'bg-amber-50 border-amber-200 text-amber-700'
                : 'bg-amber-500/10 border-amber-500/30 text-amber-400'"
            class="border rounded-xl p-3 flex items-center justify-between text-xs"
        >
            <div class="flex items-center space-x-2 font-bold">
                <Coins class="w-4 h-4 text-amber-500" />
                <span>Zyskasz za to zamówienie:</span>
            </div>
            <span
                :class="isLight
                    ? 'bg-amber-100 border-amber-300 text-amber-800'
                    : 'bg-amber-500/20 border-amber-500/40 text-amber-400'"
                class="font-mono font-black px-2.5 py-1 rounded-lg border text-xs"
            >
                +{{ pointsToEarn }} pkt
            </span>
        </div>

        <div v-if="packagingFee > 0" class="flex justify-between items-center text-xs">
            <span :class="isLight ? 'text-slate-500' : 'text-slate-400'">Opakowanie:</span>
            <span :class="isLight ? 'text-slate-700' : 'text-slate-300'" class="font-mono font-bold">
                {{ packagingFee.toFixed(2) }} zł
            </span>
        </div>

        <!-- DO ZAPŁATY -->
        <div
            :class="isLight ? 'border-slate-200' : 'border-slate-800'"
            class="flex justify-between items-center pt-2 border-t"
        >
            <span :class="isLight ? 'text-slate-700' : 'text-slate-300'" class="text-xs uppercase font-bold">
                Do zapłaty:
            </span>
            <span :class="isLight ? 'text-emerald-600' : 'text-emerald-400'" class="text-2xl font-black font-mono">
                {{ totalDue.toFixed(2) }} zł
            </span>
        </div>

        <!-- INFORMACJA RODO / POLITYKA PRYWATNOŚCI -->
        <p :class="isLight ? 'text-slate-500' : 'text-slate-400'" class="text-[10px] leading-relaxed">
            Składając zamówienie, akceptujesz zasady przetwarzania danych opisane w
            <button type="button" @click="$emit('open-privacy')" class="text-amber-500 underline hover:text-amber-600 cursor-pointer font-medium">
                Polityce Prywatności
            </button>.
        </p>

        <!-- PRZYCISKI AKCJI -->
        <div class="flex space-x-2">
            <button
                type="button"
                @click="$emit('go-to-step2')"
                :class="isLight
                    ? 'bg-slate-100 hover:bg-slate-200 text-slate-700'
                    : 'bg-slate-800 hover:bg-slate-700 text-slate-300'"
                class="w-1/3 font-bold py-3.5 rounded-xl text-xs uppercase cursor-pointer flex items-center justify-center space-x-1 transition"
            >
                <ArrowLeft class="w-4 h-4" />
                <span>Wstecz</span>
            </button>

            <button
                type="button"
                @click="$emit('checkout')"
                :disabled="(form.type !== 'lokal' && !form.phone) || (form.type === 'lokal' && !form.table_number) || (form.type === 'dostawa' && (!form.delivery_address || minOrderWarning)) || form.processing"
                :class="isLight
                    ? 'disabled:bg-slate-200 disabled:text-slate-400'
                    : 'disabled:bg-slate-800 disabled:text-slate-600'"
                class="w-2/3 bg-red-600 hover:bg-red-700 text-white font-bold py-3.5 rounded-xl text-xs uppercase cursor-pointer flex items-center justify-center space-x-2 shadow-lg transition"
            >
                <Send class="w-4 h-4" />
                <span>{{ form.processing ? 'Wysyłanie...' : 'Wyślij zamówienie' }}</span>
            </button>
        </div>
    </div>
</template>