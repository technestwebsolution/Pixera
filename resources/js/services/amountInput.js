// Strip valid Indian or international grouping without rounding or guessing decimal separators.
export function amountInput(value) {
    const text = String(value ?? '').trim();
    return /^(?:\d{1,3}(?:,\d{3})+|\d{1,2}(?:,\d{2})+,\d{3})(?:\.\d+)?$/.test(text)
        ? text.replaceAll(',', '')
        : text;
}
