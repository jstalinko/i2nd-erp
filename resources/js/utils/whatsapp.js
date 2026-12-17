/**
 * Format a phone number into a WhatsApp click-to-chat URL (https://wa.me/...).
 * Defaults local numbers to Indonesian country code (62) without a leading 0.
 *
 * @param {string | null | undefined} phone
 * @returns {string | null}
 */
export function toWhatsAppUrl(phone) {
    if (!phone) {
        return null;
    }

    const trimmed = String(phone).trim();
    const digits = trimmed.replace(/\D/g, '');

    if (!digits) {
        return null;
    }

    let normalized;
    if (trimmed.startsWith('+') && !digits.startsWith('62') && !digits.startsWith('0')) {
        normalized = digits;
    } else if (digits.startsWith('0062')) {
        const rest = digits.slice(4).replace(/^0+/, '');
        normalized = rest ? `62${rest}` : '';
    } else if (digits.startsWith('62')) {
        const rest = digits.slice(2).replace(/^0+/, '');
        normalized = rest ? `62${rest}` : '';
    } else if (digits.startsWith('0')) {
        const rest = digits.replace(/^0+/, '');
        normalized = rest ? `62${rest}` : '';
    } else {
        normalized = `62${digits}`;
    }

    if (!normalized) {
        return null;
    }

    return `https://wa.me/${normalized}`;
}
