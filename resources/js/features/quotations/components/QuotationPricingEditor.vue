<script setup>
import UiSelect from '../../../components/ui/UiSelect.vue';
import TextInput from '../../../components/ui/TextInput.vue';
import {quotationMoney} from '../pricing.js';
defineProps({
        definition:Object,
        totals:Object,
        fields:{type:Object,default:()=>({})}
    });
</script>
<template>
<div class="settings-form">
    <UiSelect id="quote-pricing-mode" label="Pricing mode" v-model="definition.pricing_mode" required :error="fields['definition.pricing_mode']?.[0]">
        <option value="package">
            One package price
        </option>
        <option value="lines">
            Price each line
        </option>
    </UiSelect>
    <TextInput v-if="definition.pricing_mode==='package'" id="quote-package-price" :error="fields['definition.package_price']?.[0]||fields['package_price']?.[0]" label="Package price" v-model="definition.package_price" required inputmode="decimal"/>
    <UiSelect id="quote-discount-mode" label="Discount type" v-model="definition.discount_mode" required :error="fields['definition.discount_mode']?.[0]">
        <option value="fixed">
            Fixed amount
        </option>
        <option value="percent">
            Percentage
        </option>
    </UiSelect>
    <TextInput id="quote-discount" :error="fields['definition.discount']?.[0]||fields['discount']?.[0]" label="Discount" v-model="definition.discount" required inputmode="decimal"/>
    <UiSelect id="quote-tax-mode" label="Tax calculation" v-model="definition.tax_mode" required :error="fields['definition.tax_mode']?.[0]">
        <option value="exclusive">
            Tax exclusive
        </option>
        <option value="inclusive">
            Tax inclusive
        </option>
    </UiSelect>
    <TextInput id="quote-tax-rate" :error="fields['definition.tax_rate']?.[0]||fields['tax_rate']?.[0]" label="Explicit tax percentage (0 means no GST)" v-model="definition.tax_rate" required inputmode="decimal"/>
    <p class="workforce-muted">
        No tax rate or registration is assumed. A quotation is not a tax invoice.
    </p>
    <p v-if="totals.error" class="field-error">
        {{totals.error}}
    </p>
    <dl v-else class="leads-overview">
        <div v-for="key in ['subtotal_minor','discount_minor','net_minor','tax_minor','total_minor']" :key="key">
            <dt>
                {{key.replace('_minor','').replaceAll('_',' ')}}
            </dt>
            <dd>
                {{quotationMoney(totals[key],definition.currency)}}
            </dd>
        </div>
    </dl>
</div>
</template>

