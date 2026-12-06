<script setup>
import { useForm } from '@inertiajs/vue3';
import { MapPin, ShoppingBag, Truck, Sparkles, Save, PackageCheck } from 'lucide-vue-next';

const props = defineProps({
    restaurantName: { type: String, default: 'Lokal' },
    restaurantPhone: { type: String, default: '' },
    restaurantAddress: { type: String, default: '' },
    restaurantNip: { type: String, default: '' },
    minOrderAmount: { type: [Number, String], default: 40.00 },
    packagingFeeEnabled: { type: Boolean, default: false },
    packagingFeeAmount: { type: [Number, String], default: 0 },
    isEcommerceActive: { type: Boolean, default: true },
    freeDeliveryEnabled: { type: Boolean, default: false },
    freeDeliveryMinAmount: { type: [Number, String], default: 60.00 },
    upsellEnabled: { type: Boolean, default: true },
    halfHalfEnabled: { type: Boolean, default: true },
    currentGateway: { type: String, default: 'simulation' },
    payuEnv: { type: String, default: 'sandbox' },
    payuPosId: { type: String, default: '' },
    payuClientId: { type: String, default: '' },
    payuClientSecret: { type: String, default: '' },
    payuSecondKey: { type: String, default: '' },
});

const form = useForm({
    restaurant_name: props.restaurantName || '',
    restaurant_phone: props.restaurantPhone || '',
    restaurant_address: props.restaurantAddress || '',
    restaurant_nip: props.restaurantNip || '',
    min_order_amount: Number(props.minOrderAmount ?? 40.00),
    packaging_fee_enabled: Boolean(props.packagingFeeEnabled),
    packaging_fee_amount: Number(props.packagingFeeAmount ?? 0),
    is_ecommerce_active: Boolean(props.isEcommerceActive),
    free_delivery_enabled: Boolean(props.freeDeliveryEnabled),
    free_delivery_min_amount: Number(props.freeDeliveryMinAmount ?? 60.00),
    upsell_enabled: Boolean(props.upsellEnabled),
    half_half_enabled: Boolean(props.halfHalfEnabled),
    payment_gateway: props.currentGateway || 'simulation',
    payu_env: props.payuEnv || 'sandbox',
    payu_pos_id: props.payuPosId || '',
    payu_client_id: props.payuClientId || '',
    payu_client_secret: props.payuClientSecret || '',
    payu_second_key: props.payuSecondKey || '',
});

const submit = () => {
    form.post(route('admin.settings.save'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <form @submit.prevent="submit" class="space-y-6">
        
        <!-- SEKCJA 1: DANE WIZYTÓWKI I WYDRUKU -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 space-y-5 shadow-lg transition-colors">
            <div class="border-b border-slate-100 dark:border-slate-800 pb-4 flex items-center space-x-3">
                <div class="p-2.5 bg-amber-500/10 border border-amber-500/20 rounded-xl text-amber-600 dark:text-amber-500">
                    <MapPin class="w-5 h-5" />
                </div>
                <div>
                    <h2 class="text-sm font-black text-slate-900 dark:text-white uppercase tracking-wider">
                        Dane Lokalu & Nagłówek Bonów
                    </h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Informacje wyświetlane w sklepie online oraz w nagłówku wydruków termicznych 80mm.
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <div>
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1.5">
                        Nazwa Lokalu <span class="text-red-500">*</span>
                    </label>
                    <input
                        v-model="form.restaurant_name"
                        type="text"
                        required
                        placeholder="np. Pizzeria Napoli"
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-medium focus:border-amber-500 focus:outline-none"
                    />
                    <span v-if="form.errors.restaurant_name" class="text-red-500 block mt-1">{{ form.errors.restaurant_name }}</span>
                </div>

                <div>
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1.5">
                        Telefon Kontaktowy
                    </label>
                    <input
                        v-model="form.restaurant_phone"
                        type="text"
                        placeholder="np. +48 500 600 700"
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-mono focus:border-amber-500 focus:outline-none"
                    />
                    <span v-if="form.errors.restaurant_phone" class="text-red-500 block mt-1">{{ form.errors.restaurant_phone }}</span>
                </div>

                <div>
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1.5">
                        Adres Lokalu
                    </label>
                    <input
                        v-model="form.restaurant_address"
                        type="text"
                        placeholder="np. ul. Kościuszki 12, 16-400 Suwałki"
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white focus:border-amber-500 focus:outline-none"
                    />
                    <span v-if="form.errors.restaurant_address" class="text-red-500 block mt-1">{{ form.errors.restaurant_address }}</span>
                </div>

                <div>
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1.5">
                        NIP Lokalu (na wydruk 80mm)
                    </label>
                    <input
                        v-model="form.restaurant_nip"
                        type="text"
                        maxlength="20"
                        placeholder="np. 844-000-00-00"
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-mono focus:border-amber-500 focus:outline-none"
                    />
                    <span v-if="form.errors.restaurant_nip" class="text-red-500 block mt-1">{{ form.errors.restaurant_nip }}</span>
                </div>
            </div>
        </div>

        <!-- SEKCJA 2: ZASADY ZAMÓWIEŃ ONLINE I DOSTAW -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 space-y-5 shadow-lg transition-colors">
            <div class="border-b border-slate-100 dark:border-slate-800 pb-4 flex items-center space-x-3">
                <div class="p-2.5 bg-emerald-500/10 border border-emerald-500/20 rounded-xl text-emerald-600 dark:text-emerald-400">
                    <ShoppingBag class="w-5 h-5" />
                </div>
                <div>
                    <h2 class="text-sm font-black text-slate-900 dark:text-white uppercase tracking-wider">
                        Zasady Sklepu Online & Dostawy
                    </h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Kontroluj dostępność zamówień internetowych, progi kwotowe i funkcje koszyka.
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 flex items-center justify-between gap-4">
                    <div class="flex items-start gap-2.5">
                        <ShoppingBag class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" />
                        <div>
                            <div class="font-bold text-slate-900 dark:text-white uppercase">Przyjmowanie zamówień online</div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                Wyłączenie blokuje składanie nowych zamówień ze strony WWW (tryb Tabaka).
                            </p>
                        </div>
                    </div>
                    <input
                        v-model="form.is_ecommerce_active"
                        type="checkbox"
                        class="h-5 w-5 rounded border-slate-300 dark:border-slate-700 text-amber-500 focus:ring-0 cursor-pointer shrink-0"
                    />
                </div>

                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800">
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1.5">
                        Minimalna wartość zamówienia (zł) <span class="text-red-500">*</span>
                    </label>
                    <input
                        v-model.number="form.min_order_amount"
                        type="number"
                        step="0.01"
                        min="0"
                        required
                        class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-2 text-slate-900 dark:text-white font-mono font-bold focus:border-amber-500 focus:outline-none"
                    />
                    <span v-if="form.errors.min_order_amount" class="text-red-500 block mt-1">{{ form.errors.min_order_amount }}</span>
                </div>

                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 flex items-center justify-between gap-4">
                    <div class="flex items-start gap-2.5">
                        <PackageCheck class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" />
                        <div>
                            <div class="font-bold text-slate-900 dark:text-white uppercase">Opłata za opakowanie</div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                Dolicza ustaloną kwotę do każdego zamówienia na wynos lub z dostawą.
                            </p>
                        </div>
                    </div>
                    <input
                        v-model="form.packaging_fee_enabled"
                        type="checkbox"
                        class="h-5 w-5 rounded border-slate-300 dark:border-slate-700 text-amber-500 focus:ring-0 cursor-pointer shrink-0"
                    />
                </div>

                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800">
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1.5">
                        Opłata za opakowanie (zł / zamówienie)
                    </label>
                    <input
                        v-model.number="form.packaging_fee_amount"
                        type="number"
                        step="0.01"
                        min="0"
                        max="9999.99"
                        :disabled="!form.packaging_fee_enabled"
                        class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-2 text-slate-900 dark:text-white font-mono font-bold focus:border-amber-500 focus:outline-none disabled:opacity-50"
                    />
                    <span v-if="form.errors.packaging_fee_amount" class="text-red-500 block mt-1">{{ form.errors.packaging_fee_amount }}</span>
                </div>

                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 flex items-center justify-between gap-4">
                    <div class="flex items-start space-x-2.5">
                        <Truck class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" />
                        <div>
                            <div class="font-bold text-slate-900 dark:text-white uppercase">Darmowa dostawa od kwoty</div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                Pokazuje pasek postępu do darmowej dostawy w koszyku klienta.
                            </p>
                        </div>
                    </div>
                    <input
                        v-model="form.free_delivery_enabled"
                        type="checkbox"
                        class="h-5 w-5 rounded border-slate-300 dark:border-slate-700 text-amber-500 focus:ring-0 cursor-pointer shrink-0"
                    />
                </div>

                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800">
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1.5">
                        Próg darmowej dostawy (zł)
                    </label>
                    <input
                        v-model.number="form.free_delivery_min_amount"
                        type="number"
                        step="0.01"
                        min="0"
                        :disabled="!form.free_delivery_enabled"
                        class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-2 text-slate-900 dark:text-white font-mono font-bold focus:border-amber-500 focus:outline-none disabled:opacity-50"
                    />
                    <span v-if="form.errors.free_delivery_min_amount" class="text-red-500 block mt-1">{{ form.errors.free_delivery_min_amount }}</span>
                </div>

                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 flex items-center justify-between gap-4">
                    <div class="flex items-start space-x-2.5">
                        <Sparkles class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" />
                        <div>
                            <div class="font-bold text-slate-900 dark:text-white uppercase">Rekomendacje w koszyku (Upselling)</div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                Proponuje napoje i sosy jednym kliknięciem przed finalizacją zamówienia.
                            </p>
                        </div>
                    </div>
                    <input
                        v-model="form.upsell_enabled"
                        type="checkbox"
                        class="h-5 w-5 rounded border-slate-300 dark:border-slate-700 text-amber-500 focus:ring-0 cursor-pointer shrink-0"
                    />
                </div>

                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 flex items-center justify-between gap-4">
                    <div>
                        <div class="font-bold text-slate-900 dark:text-white uppercase">Kreator Pół na Pół</div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                            Pozwala łączyć dwa różne smaki pizzy na jednym placku.
                        </p>
                    </div>
                    <input
                        v-model="form.half_half_enabled"
                        type="checkbox"
                        class="h-5 w-5 rounded border-slate-300 dark:border-slate-700 text-amber-500 focus:ring-0 cursor-pointer shrink-0"
                    />
                </div>
            </div>

            <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex justify-end">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-6 py-3 bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 text-white font-bold rounded-xl text-xs uppercase tracking-wider shadow-lg transition flex items-center space-x-2 cursor-pointer disabled:opacity-50"
                >
                    <Save class="w-4 h-4" />
                    <span>{{ form.processing ? 'Zapisywanie...' : 'Zapisz ustawienia lokalu' }}</span>
                </button>
            </div>
        </div>

    </form>
</template>