<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { ShoppingBag } from 'lucide-vue-next';

import CartStep1Cart from './Partials/CartStep1Cart.vue';
import CartStep2Delivery from './Partials/CartStep2Delivery.vue';
import CartStep3Payment from './Partials/CartStep3Payment.vue';

const props = defineProps({
    cart: { type: Array, required: true },
    products: { type: Array, default: () => [] },
    minOrderAmount: { type: Number, default: 40.00 },
    freeDeliverySettings: { type: Object, default: () => ({ enabled: true, minAmount: 60.00 }) },
    packagingFeeSettings: { type: Object, default: () => ({ enabled: false, amount: 0 }) },
    upsellSettings: { type: Object, default: () => ({ enabled: true }) },
    selectedLocation: { type: Object, default: null },
    hasOnlinePayment: { type: Boolean, default: false },
    themeMode: { type: String, default: 'dark' }
});

const emit = defineEmits(['remove-item', 'add-to-cart', 'clear-cart', 'open-privacy']);

const page = usePage();
const isLight = computed(() => props.themeMode === 'light');

// Sprawdzenie, czy lokal ma wykupiony płatny moduł QR Ordering
const tenantFeatures = computed(() => page.props.auth?.tenant_features || page.props.tenant_modules || []);
const hasQrOrdering = computed(() => Array.isArray(tenantFeatures.value) && tenantFeatures.value.includes('qr_ordering'));

// Numer stolika zeskanowany z kodu QR (?table=5)
const detectedTableNumber = ref(null);

// Nawigacja krokowa
const currentStep = ref(1);

const isStep2Valid = computed(() => {
    if (form.type === 'lokal') {
        return Boolean(form.table_number);
    }
    if (!form.phone) return false;
    if (form.type === 'dostawa' && !form.delivery_address) return false;
    return true;
});

const goToStep = (step) => {
    if (step === 2 && props.cart.length === 0) return;
    if (step === 3 && !isStep2Valid.value) return;
    currentStep.value = step;
};

// Automatyczne promocje
const autoDiscount = ref(0.00);
const freeItemsFromPromo = ref([]);

watch(() => props.cart, async (newCart) => {
    if (!newCart || newCart.length === 0) {
        autoDiscount.value = 0.00;
        freeItemsFromPromo.value = [];
        return;
    }

    try {
        const payload = newCart.map(item => ({
            product_variant_id: item.variantId,
            quantity: item.quantity,
            price: item.price
        }));

        const response = await axios.post(route('promotions.calculate'), { items: payload });
        autoDiscount.value = parseFloat(response.data.discount_amount || 0);
        freeItemsFromPromo.value = response.data.free_items || [];
    } catch (e) {
        autoDiscount.value = 0.00;
        freeItemsFromPromo.value = [];
    }
}, { deep: true, immediate: true });

// Obliczenia finansowe
const subtotal = computed(() => props.cart.reduce((sum, item) => sum + (item.price * item.quantity), 0));

const freeDeliveryRemaining = computed(() => {
    if (!props.freeDeliverySettings?.enabled) return 0;
    return Math.max(0, props.freeDeliverySettings.minAmount - subtotal.value);
});

const freeDeliveryProgress = computed(() => {
    if (!props.freeDeliverySettings?.enabled) return 0;
    const target = props.freeDeliverySettings.minAmount;
    if (target <= 0) return 100;
    return Math.min(100, Math.round((subtotal.value / target) * 100));
});

const upsellProducts = computed(() => {
    if (!props.upsellSettings?.enabled) return [];
    const categoriesToSuggest = ['sos', 'nap', 'doda', 'deser', 'sałat', 'pasta', 'drink'];

    let matched = props.products.filter(p => {
        const catName = p.category?.toLowerCase() || '';
        const hasRequiredOptions = (p.active_option_groups || p.option_groups || []).some(g => g.is_required);
        return !hasRequiredOptions && categoriesToSuggest.some(c => catName.includes(c)) && p.variants?.length > 0;
    });

    if (matched.length === 0) {
        matched = props.products.filter(p => {
            const hasRequiredOptions = (p.active_option_groups || p.option_groups || []).some(g => g.is_required);
            return !hasRequiredOptions && p.category?.toLowerCase() !== 'pizza' && p.variants?.length > 0;
        });
    }

    return matched.slice(0, 6);
});

const addUpsellItem = (product) => {
    const variant = product.variants[0];
    if (!variant) return;

    emit('add-to-cart', {
        variantId: variant.id,
        name: product.name,
        size: variant.size_name,
        price: parseFloat(variant.price),
        quantity: 1,
        locationId: props.selectedLocation?.id || null,
        selected_options: [],
        modifiers: []
    });
};

// Formularz zamówienia (domyślnie PayU gdy płatności online są włączone)
const form = useForm({
    type: 'dostawa',
    table_number: null,
    payment_method: props.hasOnlinePayment ? 'payu' : 'gotówka',
    location_id: props.selectedLocation?.id || null,
    phone: '',
    delivery_address: '',
    notes: '',
    nip: '',
    discount_code: '',
    loyalty_discount: 0,
    items: []
});

watch(() => props.selectedLocation, (loc) => {
    form.location_id = loc?.id || null;
});

watch(() => props.hasOnlinePayment, (enabled) => {
    if (!enabled) {
        form.payment_method = 'gotówka';
    } else if (form.payment_method === 'gotówka') {
        form.payment_method = 'payu';
    }
});

// Program lojalnościowy
const earnRate = ref(1.00);
const isLoyaltyEligible = ref(false);
const showOtpInput = ref(false);
const otpCode = ref('');
const loyaltyDiscountAmount = ref(0);
const loyaltyMessage = ref('');
const isSendingOtp = ref(false);
const isVerifyingOtp = ref(false);

onMounted(() => {
    // 1. Odczyt parametru stolika z QR (?table=5) lub sessionStorage
    if (hasQrOrdering.value && typeof window !== 'undefined') {
        const params = new URLSearchParams(window.location.search);
        const urlTable = params.get('table');
        const storedTable = sessionStorage.getItem('ingastro_qr_table');
        const resolvedTable = parseInt(urlTable || storedTable || '', 10);

        if (!Number.isNaN(resolvedTable) && resolvedTable > 0) {
            detectedTableNumber.value = resolvedTable;
            sessionStorage.setItem('ingastro_qr_table', String(resolvedTable));
            form.type = 'lokal';
            form.table_number = resolvedTable;
        }
    }

    // 2. Sprawdzenie punktów lojalnościowych
    if (form.phone && form.phone.replace(/\D/g, '').length >= 9) {
        checkPhoneLoyalty(form.phone);
    }
});

const checkPhoneLoyalty = async (phoneVal) => {
    const cleaned = (phoneVal || '').replace(/\D/g, '');
    if (cleaned.length < 9) {
        isLoyaltyEligible.value = false;
        showOtpInput.value = false;
        return;
    }

    try {
        const res = await axios.post(route('loyalty.check'), { phone: phoneVal });
        isLoyaltyEligible.value = res.data.eligible;
        if (res.data.earn_rate) earnRate.value = parseFloat(res.data.earn_rate);
    } catch (e) {
        isLoyaltyEligible.value = false;
    }
};

watch(() => form.phone, (newPhone) => {
    checkPhoneLoyalty(newPhone);
});

const handleSendOtp = async () => {
    if (!form.phone) return;
    isSendingOtp.value = true;
    loyaltyMessage.value = '';
    try {
        const res = await axios.post(route('loyalty.send-otp'), { phone: form.phone });
        showOtpInput.value = true;
        loyaltyMessage.value = res.data.message;
    } catch (e) {
        loyaltyMessage.value = e.response?.data?.message || 'Błąd wysyłki kodu SMS.';
    } finally {
        isSendingOtp.value = false;
    }
};

const handleVerifyOtp = async () => {
    if (!otpCode.value) return;
    isVerifyingOtp.value = true;
    loyaltyMessage.value = '';
    try {
        const res = await axios.post(route('loyalty.verify-otp'), {
            phone: form.phone,
            code: otpCode.value
        });
        loyaltyDiscountAmount.value = parseFloat(res.data.discount_amount);
        form.loyalty_discount = loyaltyDiscountAmount.value;
        loyaltyMessage.value = res.data.message;
        showOtpInput.value = false;
    } catch (e) {
        loyaltyMessage.value = e.response?.data?.message || 'Nieprawidłowy kod SMS.';
    } finally {
        isVerifyingOtp.value = false;
    }
};

// Kody rabatowe
const discountCodeInput = ref('');
const appliedDiscount = ref(null);
const discountError = ref(null);
const isValidatingCode = ref(false);

const discountValue = computed(() => {
    if (!appliedDiscount.value) return 0.00;
    if (appliedDiscount.value.type === 'percent') {
        return Math.round((subtotal.value * (appliedDiscount.value.value / 100)) * 100) / 100;
    }
    return Math.min(appliedDiscount.value.value, subtotal.value);
});

const cartTotal = computed(() => {
    const totalAfterDiscounts = subtotal.value - autoDiscount.value - discountValue.value - loyaltyDiscountAmount.value;
    return Math.max(0, totalAfterDiscounts);
});

const packagingFee = computed(() => {
    if (!props.packagingFeeSettings?.enabled || !['wynos', 'dostawa'].includes(form.type)) return 0;
    return Math.max(0, Number(props.packagingFeeSettings.amount) || 0);
});

const pointsToEarn = computed(() => Math.floor(cartTotal.value * earnRate.value));

const minOrderWarning = computed(() => {
    if (form.type !== 'dostawa') return null;
    if (cartTotal.value < props.minOrderAmount) {
        const missing = (props.minOrderAmount - cartTotal.value).toFixed(2);
        return `Minimalna wartość zamówienia w dostawie wynosi ${props.minOrderAmount.toFixed(2)} zł. Dołóż do koszyka dania za jeszcze ${missing} zł.`;
    }
    return null;
});

const applyDiscountCode = async () => {
    if (!discountCodeInput.value) return;
    discountError.value = null;
    isValidatingCode.value = true;

    try {
        const response = await axios.post(route('discount.validate'), {
            code: discountCodeInput.value,
            subtotal: subtotal.value
        });
        appliedDiscount.value = response.data;
        form.discount_code = response.data.code;
    } catch (error) {
        appliedDiscount.value = null;
        form.discount_code = '';
        discountError.value = error.response?.data?.message || 'Wystąpił błąd podczas weryfikacji kodu.';
    } finally {
        isValidatingCode.value = false;
    }
};

const removeDiscountCode = () => {
    appliedDiscount.value = null;
    discountCodeInput.value = '';
    form.discount_code = '';
    discountError.value = null;
};

const checkout = () => {
    if (props.cart.length === 0 || minOrderWarning.value) return;

    if (!props.hasOnlinePayment) {
        form.payment_method = 'gotówka';
    }

    if (form.type !== 'lokal') {
        form.table_number = null;
    }

    form.items = props.cart.map(item => ({
        product_variant_id: item.variantId,
        quantity: item.quantity,
        selected_options: item.selected_options || [],
        modifiers: (item.modifiers || []).map(m => ({
            ingredient_id: m.ingredient_id,
            action: m.action
        }))
    }));

    form.post(route('order.store'), {
        onSuccess: () => {
            localStorage.removeItem('savona_cart');
            localStorage.removeItem('ingastro_cart');
            emit('clear-cart');

            form.reset('delivery_address', 'notes', 'nip', 'discount_code', 'phone', 'loyalty_discount');
            if (detectedTableNumber.value && hasQrOrdering.value) {
                form.type = 'lokal';
                form.table_number = detectedTableNumber.value;
            }
            form.payment_method = props.hasOnlinePayment ? 'payu' : 'gotówka';
            appliedDiscount.value = null;
            discountCodeInput.value = '';
            loyaltyDiscountAmount.value = 0;
            isLoyaltyEligible.value = false;
            autoDiscount.value = 0;
            freeItemsFromPromo.value = [];
            currentStep.value = 1;
        },
        onError: () => {
            currentStep.value = 3;
        }
    });
};
</script>

<template>
    <div
        :class="isLight
            ? 'bg-white border-slate-200 shadow-xl'
            : 'bg-slate-900 border-slate-800 shadow-2xl'"
        class="border rounded-2xl p-6 sticky top-24 space-y-4 transition-colors duration-200"
    >
        <!-- BANER AKTYWNEGO STOLIKA Z KODU QR -->
        <div
            v-if="hasQrOrdering && detectedTableNumber && form.type === 'lokal'"
            class="bg-amber-500/15 border border-amber-500/40 text-amber-700 dark:text-amber-300 rounded-xl px-3.5 py-2 text-xs font-bold flex items-center justify-between"
        >
            <span>Zamawiasz do stolika nr {{ detectedTableNumber }}</span>
            <span class="text-[10px] uppercase tracking-wider bg-amber-500 text-slate-950 px-2 py-0.5 rounded-full font-black">
                W lokalu
            </span>
        </div>

        <!-- NAGŁÓWEK KOSZYKA Z PASEM KROKÓW -->
        <div
            :class="isLight ? 'border-slate-200' : 'border-slate-800'"
            class="border-b pb-3 space-y-2"
        >
            <h3
                :class="isLight ? 'text-slate-800' : 'text-slate-300'"
                class="text-sm font-bold uppercase tracking-wider flex items-center justify-between"
            >
                <span>Twoje Zamówienie</span>
                <ShoppingBag class="w-4 h-4 text-amber-500" />
            </h3>

            <div class="grid grid-cols-3 gap-1.5 pt-1">
                <button 
                    type="button"
                    @click="goToStep(1)"
                    :class="currentStep === 1
                        ? 'bg-amber-500 text-slate-950 font-black shadow-sm'
                        : (currentStep > 1
                            ? (isLight ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-emerald-500/20 text-emerald-400 border border-emerald-500/40')
                            : (isLight ? 'bg-slate-100 text-slate-500 border border-slate-200' : 'bg-[#0B0F19] text-slate-500 border border-slate-800'))"
                    class="py-1.5 rounded-lg text-[10px] uppercase font-bold transition flex items-center justify-center space-x-1 cursor-pointer"
                >
                    <span>1. Koszyk</span>
                </button>

                <button 
                    type="button"
                    @click="goToStep(2)"
                    :disabled="cart.length === 0"
                    :class="currentStep === 2
                        ? 'bg-amber-500 text-slate-950 font-black shadow-sm'
                        : (currentStep > 2
                            ? (isLight ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-emerald-500/20 text-emerald-400 border border-emerald-500/40')
                            : (isLight ? 'bg-slate-100 text-slate-500 border border-slate-200' : 'bg-[#0B0F19] text-slate-500 border border-slate-800'))"
                    class="py-1.5 rounded-lg text-[10px] uppercase font-bold transition flex items-center justify-center space-x-1 cursor-pointer disabled:opacity-40"
                >
                    <span>2. {{ form.type === 'lokal' ? 'Stolik' : 'Dostawa' }}</span>
                </button>

                <button 
                    type="button"
                    @click="goToStep(3)"
                    :disabled="!isStep2Valid"
                    :class="currentStep === 3
                        ? 'bg-amber-500 text-slate-950 font-black shadow-sm'
                        : (isLight ? 'bg-slate-100 text-slate-500 border border-slate-200' : 'bg-[#0B0F19] text-slate-500 border border-slate-800')"
                    class="py-1.5 rounded-lg text-[10px] uppercase font-bold transition flex items-center justify-center space-x-1 cursor-pointer disabled:opacity-40"
                >
                    <span>3. Płatność</span>
                </button>
            </div>
        </div>

        <!-- WIDOK KROKU 1 -->
        <CartStep1Cart 
            v-if="currentStep === 1"
            :cart="cart"
            :subtotal="subtotal"
            :free-delivery-settings="freeDeliverySettings"
            :free-delivery-remaining="freeDeliveryRemaining"
            :free-delivery-progress="freeDeliveryProgress"
            :auto-discount="autoDiscount"
            :free-items-from-promo="freeItemsFromPromo"
            :upsell-settings="upsellSettings"
            :upsell-products="upsellProducts"
            :points-to-earn="pointsToEarn"
            :theme-mode="themeMode"
            @remove-item="$emit('remove-item',$event)"
            @add-upsell="addUpsellItem"
            @go-to-step2="goToStep(2)"
        />

        <!-- WIDOK KROKU 2 -->
        <CartStep2Delivery 
            v-if="currentStep === 2"
            :form="form"
            :min-order-warning="minOrderWarning"
            :detected-table-number="hasQrOrdering ? detectedTableNumber : null"
            :theme-mode="themeMode"
            @go-to-step1="goToStep(1)"
            @go-to-step3="goToStep(3)"
        />

        <!-- WIDOK KROKU 3 -->
        <CartStep3Payment 
            v-if="currentStep === 3"
            :form="form"
            :has-online-payment="hasOnlinePayment"
            :is-loyalty-eligible="isLoyaltyEligible"
            :loyalty-discount-amount="loyaltyDiscountAmount"
            :show-otp-input="showOtpInput"
            v-model:otp-code="otpCode"
            :is-sending-otp="isSendingOtp"
            :is-verifying-otp="isVerifyingOtp"
            :loyalty-message="loyaltyMessage"
            :applied-discount="appliedDiscount"
            v-model:discount-code-input="discountCodeInput"
            :is-validating-code="isValidatingCode"
            :points-to-earn="pointsToEarn"
            :cart-total="cartTotal"
            :packaging-fee="packagingFee"
            :min-order-warning="minOrderWarning"
            :theme-mode="themeMode"
            @send-otp="handleSendOtp"
            @verify-otp="handleVerifyOtp"
            @apply-discount="applyDiscountCode"
            @remove-discount="removeDiscountCode"
            @go-to-step2="goToStep(2)"
            @open-privacy="$emit('open-privacy')"
            @checkout="checkout"
        />
    </div>
</template>