import { usePage } from '@inertiajs/vue3';

const CURRENCY_LOCALES = {
    KES: 'en-KE',
    USD: 'en-US',
    EUR: 'de-DE',
    GBP: 'en-GB',
    TZS: 'sw-TZ',
    UGX: 'en-UG',
    ZAR: 'en-ZA',
    CAD: 'en-CA',
    AUD: 'en-AU',
    JPY: 'ja-JP',
    INR: 'en-IN',
};

export function getCurrencyLocale(currency) {
    if (!currency) return 'en-KE';
    return CURRENCY_LOCALES[currency.toUpperCase()] || 'en-US';
}

/**
 * Format an amount using native Intl.NumberFormat according to selected currency.
 *
 * @param {number|string} amount
 * @param {string|null} currencyCode
 * @param {string|null} locale
 * @returns {string}
 */
export function formatCurrency(amount, currencyCode = null, locale = null) {
    if (amount === null || amount === undefined || amount === '') {
        amount = 0;
    }
    const num = Number(amount);
    const validNum = isNaN(num) ? 0 : num;

    let targetCurrency = currencyCode;
    if (!targetCurrency) {
        try {
            const page = usePage();
            targetCurrency = page?.props?.settings?.currency || 'KES';
        } catch {
            targetCurrency = 'KES';
        }
    }
    targetCurrency = (targetCurrency || 'KES').toUpperCase();

    const targetLocale = locale || getCurrencyLocale(targetCurrency);

    try {
        return new Intl.NumberFormat(targetLocale, {
            style: 'currency',
            currency: targetCurrency,
            minimumFractionDigits: 0,
            maximumFractionDigits: 2,
        }).format(validNum);
    } catch (e) {
        return `${targetCurrency} ${validNum.toLocaleString()}`;
    }
}

export function useCurrency() {
    return {
        formatCurrency,
        getCurrencyLocale,
    };
}

export default formatCurrency;
