import TextInput from '@/Components/TextInput';

export function normalizeDecimal(value, decimals = 2) {
    if (value === null || value === undefined) {
        return '';
    }

    let text = String(value).trim();

    if (text === '') {
        return '';
    }

    const lastComma = text.lastIndexOf(',');
    const lastDot = text.lastIndexOf('.');

    if (lastComma > lastDot) {
        text = text.replace(/\./g, '').replace(',', '.');
    } else {
        text = text.replace(/,/g, '');
    }

    const number = Number(text);

    return Number.isFinite(number) ? number.toFixed(decimals) : text;
}

export function formatDecimal(value, decimals = 2) {
    if (value === null || value === undefined || String(value).trim() === '') {
        return '';
    }

    const normalized = normalizeDecimal(value, decimals);

    if (!/^-?\d+(\.\d+)?$/.test(normalized)) {
        return String(value);
    }

    return normalized.replace('.', ',');
}

export default function NumericInput({
    value,
    onChange,
    onBlur,
    decimals = 2,
    ...props
}) {
    const handleBlur = (event) => {
        const formatted = formatDecimal(event.target.value, decimals);

        if (formatted !== event.target.value) {
            event.target.value = formatted;
            onChange?.(event);
        }

        onBlur?.(event);
    };

    return (
        <TextInput
            {...props}
            type="text"
            inputMode="decimal"
            value={value}
            onChange={onChange}
            onBlur={handleBlur}
        />
    );
}
