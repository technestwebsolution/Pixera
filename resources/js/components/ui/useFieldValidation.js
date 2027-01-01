import { computed, nextTick, ref, watch } from 'vue';

function focusField(field) {
    field?.focus({ preventScroll: true });
    field?.scrollIntoView({ block: 'center' });
}

export function focusFirstError(container) {
    focusField(container?.querySelector(':is(input, select, textarea):enabled[aria-invalid="true"]'));
}

export function useFieldValidation(props) {
    const localError = ref('');
    const message = computed(() => localError.value || props.error || '');
    const labelText = computed(() => props.label + (props.required ? ' (Required)' : ' (Optional)'));

    function updateMessage(target) {
        const { validity } = target;
        if (validity.valueMissing) localError.value = target.tagName === 'SELECT' ? 'Select an option to continue.' : 'Enter a value to continue.';
        else if (target.type === 'date' && validity.rangeUnderflow) localError.value = 'Choose ' + target.min + ' or later.';
        else if (target.type === 'date' && validity.rangeOverflow) localError.value = 'Choose ' + target.max + ' or earlier.';
        else localError.value = target.validationMessage;
    }

    function invalid(event) {
        event.preventDefault();
        const { target } = event;
        updateMessage(target);
        if (target.form?.querySelector('input:invalid, select:invalid, textarea:invalid') !== target) return;
        nextTick(() => focusField(target));
    }

    function changed(event) {
        if (localError.value && !event.target.validity.valid) updateMessage(event.target);
        else localError.value = '';
    }

    watch(() => props.required, () => { localError.value = ''; });
    return { labelText, message, invalid, changed };
}
