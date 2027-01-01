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
        const choice = target.tagName === 'SELECT' || target.getAttribute('role') === 'combobox';
        if (validity.valueMissing) localError.value = props.requiredMessage || (choice
            ? 'Choose an option for “' + props.label + '”.'
            : 'Enter a value for “' + props.label + '”.');
        else if (target.type === 'email' && validity.typeMismatch) localError.value = 'Enter a valid email address, such as name@example.com.';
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
