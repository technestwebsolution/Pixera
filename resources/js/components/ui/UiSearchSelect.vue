<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import AppIcon from './AppIcon.vue';
import FormError from './FormError.vue';
import ListPagination from './ListPagination.vue';
import UiButton from './UiButton.vue';
import { useFieldValidation } from './useFieldValidation.js';

const props = defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    lookup: { type: Function, required: true },
    placeholder: String,
    selectedLabel: String,
    empty: String,
    error: String,
    required: Boolean,
    requiredMessage: String,
    disabled: Boolean,
});
const model = defineModel({ type: String, default: '' });
const { labelText, message, invalid, changed } = useFieldValidation(props);
const input = ref(null);
const expanded = ref(false);
const search = ref('');
const selected = ref(null);
const page = ref(null);
const active = ref(-1);
const loading = ref(false);
const failure = ref('');
const options = computed(() => page.value?.data || []);
const display = computed(() => {
    if (!model.value) return search.value;
    if (selected.value?.value === model.value) return selected.value.label;
    return options.value.find(row => row.value === model.value)?.label || props.selectedLabel;
});
let timer, controller;

function cancel() {
    clearTimeout(timer);
    controller?.abort();
}

async function load(number = 1) {
    cancel();
    controller = new AbortController();
    const { signal } = controller;
    active.value = -1;
    loading.value = true;
    failure.value = '';
    page.value = null;
    try {
        const result = await props.lookup(search.value.trim(), number, signal);
        if (!signal.aborted) page.value = result;
    } catch (error) {
        if (!signal.aborted) failure.value = error.message;
    } finally {
        if (!signal.aborted) loading.value = false;
    }
}

function open() {
    if (expanded.value || props.disabled) return;
    active.value = -1;
    expanded.value = true;
    if (model.value) input.value.select();
    if (!page.value && !loading.value && !failure.value) void load();
}

function requestPage(number) {
    input.value.focus();
    void load(number);
}

function type(event) {
    cancel();
    search.value = event.target.value;
    selected.value = null;
    if (model.value) model.value = '';
    active.value = -1;
    expanded.value = loading.value = true;
    page.value = null;
    failure.value = '';
    timer = setTimeout(load, 300);
    event.target.setCustomValidity(search.value ? 'Choose a result from the list or clear the search.' : '');
    changed(event);
}

function choose(row) {
    selected.value = row;
    model.value = row?.value || '';
    search.value = '';
    input.value.focus();
    expanded.value = false;
    page.value = null;
    cancel();
    loading.value = false;
    input.value.setCustomValidity('');
    nextTick(() => { if (input.value) changed({ target: input.value }); });
}

function move(step) {
    open();
    const count = options.value.length;
    if (!count) return;
    active.value = active.value < 0 ? (step > 0 ? 0 : count - 1) : (active.value + step + count) % count;
    document.getElementById(props.id + '-option-' + active.value)?.scrollIntoView({ block: 'nearest' });
}

function keydown(event) {
    if (event.isComposing) return;
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        move(event.key === 'ArrowDown' ? 1 : -1);
    } else if (expanded.value && event.key === 'Enter') {
        event.preventDefault();
        if (options.value[active.value]) choose(options.value[active.value]);
    } else if (expanded.value && event.key === 'Escape') {
        event.preventDefault();
        event.stopPropagation();
        expanded.value = false;
    }
}

watch(model, value => {
    if (value && selected.value?.value !== value) {
        search.value = '';
        selected.value = null;
        input.value?.setCustomValidity('');
    }
});
onBeforeUnmount(cancel);
</script>

<template>
    <div class="field search-select" @focusout="!$event.currentTarget.contains($event.relatedTarget) && (expanded = false)">
        <label :for="id">{{ labelText }}</label>
        <div class="input-wrap">
            <input ref="input" :id="id" type="text" role="combobox" autocomplete="off" aria-autocomplete="list"
                :value="display" :placeholder="placeholder" :disabled="disabled" :required="required" maxlength="160"
                :aria-expanded="expanded" :aria-controls="id + '-options'"
                :aria-activedescendant="expanded && active >= 0 ? id + '-option-' + active : undefined"
                :aria-invalid="!!message" :aria-describedby="message ? id + '-error' : undefined"
                @input="type" @focus="open" @click="open" @keydown="keydown" @invalid="invalid" />
            <UiButton v-if="display" variant="ghost" :aria-label="'Clear ' + label" :disabled="disabled"
                @mousedown.prevent @click="choose(null)"><AppIcon name="close" /></UiButton>
            <AppIcon v-else name="chevron" />
        </div>
        <FormError :id="id + '-error'" :message="message" />
        <div v-show="expanded" class="search-results">
            <p v-if="loading" role="status">Searching…</p>
            <template v-else-if="failure">
                <p role="alert">{{ failure }}</p>
                <UiButton variant="secondary" @click="requestPage(1)">Retry</UiButton>
            </template>
            <p v-else-if="!options.length" role="status">{{ search ? 'No matches. Try another search.' : empty }}</p>
            <ul :id="id + '-options'" role="listbox" :aria-label="label">
                <li v-for="(row, index) in options" :id="id + '-option-' + index" :key="row.value"
                    role="option" :aria-selected="model === row.value" :class="{ highlighted: index === active }"
                    @mousedown.prevent @click="choose(row)">{{ row.label }}</li>
            </ul>
            <ListPagination v-if="page?.last_page > 1" :meta="page" @page="requestPage" />
        </div>
    </div>
</template>
