import { test, expect, Browser, Page } from '@playwright/test';

const BASE_URL = process.env.E2E_TENANT_URL || 'http://alek.pizzeria-erp.test';
const MANAGER_EMAIL = process.env.E2E_MANAGER_EMAIL || 'admin@alek.pl';
const MANAGER_PASSWORD = process.env.E2E_MANAGER_PASSWORD || 'password';

test.describe('Przepływ E2E: Opcje produktu (Manager -> Sklep -> KDS)', () => {
    test('Manager tworzy grupę opcji, klient zamawia produkt, a bon pojawia się na KDS', async ({ browser }: { browser: Browser }) => {
        const suffix = Date.now().toString().slice(-5);
        const groupName = `Sos E2E ${suffix}`;
        const optionFreeName = 'Czosnkowy';
        const optionPaidName = 'Ostry Carolina';
        const customerPhone = `509${suffix}1`;

        const staffContext = await browser.newContext({ baseURL: BASE_URL });
        const customerContext = await browser.newContext({ baseURL: BASE_URL });

        const managerPage: Page = await staffContext.newPage();
        const kdsPage: Page = await staffContext.newPage();
        const shopPage: Page = await customerContext.newPage();

        try {
            // =========================================================================
            // KROK 1: LOGOWANIE MANAGERA
            // =========================================================================
            await managerPage.goto('/login');
            await managerPage.fill('input[type="email"], input[name="email"]', MANAGER_EMAIL);
            await managerPage.fill('input[type="password"], input[name="password"]', MANAGER_PASSWORD);
            await managerPage.click('button[type="submit"]');
            await managerPage.waitForURL((url) => !url.pathname.includes('/login'));

            // =========================================================================
            // KROK 2: UTWORZENIE GRUPY OPCJI W PANELU MANAGERA (/manager/products)
            // =========================================================================
            await managerPage.goto('/manager/products');
            await managerPage.waitForLoadState('networkidle');

            // Otwarcie zakładki lub modala grup opcji
            const optionGroupsTab = managerPage.getByRole('button', { name: /grupy opcji|opcje wyboru/i }).first();
            if (await optionGroupsTab.count() > 0) {
                await optionGroupsTab.click();
            }

            const newGroupBtn = managerPage.getByRole('button', { name: /nowa grupa|dodaj grupę/i }).first();
            await newGroupBtn.click();

            // Wypełnienie nazwy grupy i wymagalności
            await managerPage.fill('input[placeholder*="Sos" i], input[name="name"]', groupName);

            const requiredCheckbox = managerPage.locator('input[type="checkbox"][name="is_required"]');
            if (await requiredCheckbox.count() > 0 && !(await requiredCheckbox.isChecked())) {
                await requiredCheckbox.check();
            }

            // Dodanie dwóch opcji (darmowej i płatnej +3.00 zł)
            const optionInputs = managerPage.locator('input[placeholder*="Nazwa opcji" i]');
            const priceInputs = managerPage.locator('input[placeholder*="Dopłata" i], input[type="number"]');

            if (await optionInputs.count() > 0) {
                await optionInputs.nth(0).fill(optionFreeName);
                if (await priceInputs.count() > 0) {
                    await priceInputs.nth(0).fill('0');
                }

                const addOptionRowBtn = managerPage.getByRole('button', { name: /dodaj opcję|\+ opcja/i }).first();
                if (await addOptionRowBtn.count() > 0) {
                    await addOptionRowBtn.click();
                    await optionInputs.nth(1).fill(optionPaidName);
                    await priceInputs.nth(1).fill('3.00');
                }
            }

            await managerPage.getByRole('button', { name: /zapisz/i }).first().click();
            await expect(managerPage.getByText(groupName)).toBeVisible({ timeout: 5000 });

            // Przypisanie nowo utworzonej grupy opcji do pierwszego produktu (jeśli przypisanie jest w edycji produktu)
            const editFirstProductBtn = managerPage.getByRole('button', { name: /edytuj/i }).first();
            if (await editFirstProductBtn.count() > 0) {
                await editFirstProductBtn.click();
                const groupCheckboxLabel = managerPage.getByText(groupName).first();
                if (await groupCheckboxLabel.count() > 0) {
                    await groupCheckboxLabel.click();
                    await managerPage.getByRole('button', { name: /zapisz/i }).last().click();
                    await managerPage.waitForLoadState('networkidle');
                }
            }

            // =========================================================================
            // KROK 3: OTWARCIE MONITORA KUCHENNEGO KDS (/kds)
            // =========================================================================
            await kdsPage.goto('/kds');
            await kdsPage.waitForLoadState('networkidle');

            // =========================================================================
            // KROK 4: KLIENT WCHODZI DO SKLEPU (/) I ZAMAWIA PRODUKT Z OPCJAMI
            // =========================================================================
            await shopPage.goto('/');
            await shopPage.waitForLoadState('networkidle');

            // Wybór pierwszego produktu w karcie dań
            const orderProductBtn = shopPage.getByRole('button', { name: /wybierz|dodaj do koszyka|\+/i }).first();
            await orderProductBtn.click();

            // Weryfikacja modala wyboru opcji (ProductOptionsModal)
            const modal = shopPage.locator('[role="dialog"], .fixed.inset-0').last();
            await expect(modal.getByText(groupName)).toBeVisible({ timeout: 5000 });

            // Blokada dodania przed wyborem wymaganej opcji
            const confirmAddBtn = modal.getByRole('button', { name: /dodaj do koszyka/i });
            await expect(confirmAddBtn).toBeDisabled();

            // Wybór płatnej opcji (+3.00 zł) i dodanie do koszyka
            await modal.getByText(optionPaidName).click();
            await expect(confirmAddBtn).toBeEnabled();
            await confirmAddBtn.click();

            // Weryfikacja widoczności wybranej opcji w CartStep1Cart.vue
            await expect(shopPage.getByText(optionPaidName)).toBeVisible();

            // Przejście do Kroku 2 (Dostawa / Odbiór)
            await shopPage.getByRole('button', { name: /przejdź do dostawy/i }).click();

            // Odbiór własny (wynos) + numer telefonu
            const pickupBtn = shopPage.getByRole('button', { name: /wynos|odbiór/i }).first();
            if (await pickupBtn.count() > 0) {
                await pickupBtn.click();
            }

            await shopPage.fill('input[type="tel"], input[name="phone"], input[placeholder*="telefon" i]', customerPhone);

            // Płatność gotówką przy odbiorze (trafia od razu na KDS bez bramki online)
            const cashBtn = shopPage.getByRole('button', { name: /gotówka/i }).first();
            if (await cashBtn.count() > 0) {
                await cashBtn.click();
            }

            // Złożenie zamówienia -> POST /order/store
            await shopPage.getByRole('button', { name: /zamawiam|złóż zamówienie/i }).click();

            // Przekierowanie na /payment/order/status/{token}
            await shopPage.waitForURL(/\/payment\/order\/status\//, { timeout: 10000 });
            await expect(shopPage.getByText(optionPaidName)).toBeVisible();

            // =========================================================================
            // KROK 5: WERYFIKACJA BONU NA KDS (/kds)
            // =========================================================================
            const ticketLocator = kdsPage.getByText(optionPaidName).first();
            const appearedRealtime = await ticketLocator.isVisible({ timeout: 4000 }).catch(() => false);

            if (!appearedRealtime) {
                await kdsPage.reload();
            }

            await expect(kdsPage.getByText(optionPaidName).first()).toBeVisible({ timeout: 5000 });
            await expect(kdsPage.getByText(groupName).first()).toBeVisible();

            // Zmiana statusu na "Gotowe" -> POST/PATCH /order/{order}/update-status
            const readyBtn = kdsPage.getByRole('button', { name: /gotowe/i }).first();
            if (await readyBtn.count() > 0) {
                await readyBtn.click();
            }
        } finally {
            await staffContext.close();
            await customerContext.close();
        }
    });
});