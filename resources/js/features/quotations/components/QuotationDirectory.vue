<script setup>
import UiDataTable from '../../../components/ui/UiDataTable.vue';
import UiButton from '../../../components/ui/UiButton.vue';
import UiStatusBadge from '../../../components/ui/UiStatusBadge.vue';
import {quotationMoney} from '../pricing.js';
defineProps({rows:Array});
defineEmits(['open']);
</script>
<template>
<UiDataTable label="Quotation directory">
    <thead>
        <tr>
            <th>
                Number
            </th>
            <th>
                Client
            </th>
            <th>
                Title
            </th>
            <th>
                Event date
            </th>
            <th>
                Total
            </th>
            <th>
                Status
            </th>
            <th>
                Valid until
            </th>
            <th>
                Updated
            </th>
            <th>
                Actions
            </th>
        </tr>
    </thead>
    <tbody>
        <tr v-for="row in rows" :key="row.id">
            <th>
                <UiButton variant="secondary" @click="$emit('open',row)">
                    {{row.number}}
                </UiButton>
            </th>
            <td>
                {{row.client_name||'Lead / client to be confirmed'}}
            </td>
            <td>
                {{row.title}}
            </td>
            <td>
                {{row.event_date||'—'}}
            </td>
            <td>
                {{quotationMoney(row.total_minor,row.currency)}}
            </td>
            <td>
                <UiStatusBadge>
                    {{row.effective_status||row.status}}
                </UiStatusBadge>
            </td>
            <td>
                {{row.valid_until||'—'}}
            </td>
            <td>
                {{row.updated_at?.slice(0,10)}}
            </td>
            <td>
                <UiButton variant="secondary" @click="$emit('open',row)">
                    Open
                </UiButton>
            </td>
        </tr>
    </tbody>
</UiDataTable>
</template>

