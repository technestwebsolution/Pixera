<script setup>
import {computed} from 'vue';
import UiDocumentPreview from '../../../components/ui/UiDocumentPreview.vue';
import {quotationMoney,calculateQuotation} from '../pricing.js';
const props=defineProps({
        definition:Object,
        snapshot:Object,
        client:Object,
        number:String,
        totals:Object
    });
const d=computed(()=>props.definition||props.snapshot?.definition);
const totals=computed(()=>props.totals||props.snapshot?.totals||calculateQuotation(d.value));
const branding=computed(()=>props.snapshot?.branding||{});
const contact=computed(()=>props.client||props.snapshot?.client||props.snapshot?.lead||{});
const pages=computed(()=>['cover',...(d.value.branding.about?['about']:[]),'pricing','delivery','terms']);
const money=n=>quotationMoney(n,d.value.currency);
</script>
<template>
<UiDocumentPreview v-if="d" :pages="pages.length" label="Quotation layout preview">
    <template #default="{page}">
        <article class="quotation-document" :style="{'--document-brand':d.branding.color||'#191919',fontFamily:d.branding.font||'Arial'}">
            <header>
                <p>
                    {{branding.name||'Your studio'}}
                </p>
                <p>
                    {{number||snapshot?.number||'Draft'}}
                    · Revision
                    {{snapshot?.version||0}}
                    ·
                    {{page}}
                    /
                    {{pages.length}}
                </p>
            </header>
            <template v-if="pages[page-1]==='cover'">
                <img v-if="branding.logo" class="quote-logo" :src="branding.logo" alt="Studio logo"/>
                <h1>
                    {{d.branding.cover_title||d.title}}
                </h1>
                <p>
                    {{d.branding.greeting}}
                </p>
                <p class="leads-note">
                    {{d.branding.intro}}
                </p>
                <img v-if="branding.cover" class="quote-cover" :src="branding.cover" alt="Cover"/>
                <h2>
                    {{contact.name||'Client to be confirmed'}}
                </h2>
            </template>
            <template v-else-if="pages[page-1]==='about'">
                <h1>
                    About us
                </h1>
                <p class="leads-note">
                    {{d.branding.about}}
                </p>
            </template>
            <template v-else-if="pages[page-1]==='pricing'">
                <h1>
                    {{d.title}}
                </h1>
                <p>
                    {{contact.name}}
                    ·
                    {{contact.phone}}
                    ·
                    {{contact.email}}
                </p>
                <p>
                    {{d.event_name}}
                    ·
                    {{d.event_date}}
                    ·
                    {{d.location}}
                </p>
                <p>
                    Issued
                    {{d.issue_date}}
                    · Valid until
                    {{d.valid_until||'Not specified'}}
                </p>
                <h2>
                    Services and crew proposals
                </h2>
                <section v-for="(row,i) in d.services" :key="i">
                    <h3>
                        {{row.title}}
                        ·
                        {{row.date}}
                    </h3>
                    <p class="leads-note">
                        {{row.description}}
                    </p>
                    <p v-if="d.pricing_mode==='lines'">
                        {{row.quantity}}
                        ×
                        {{row.rate}}
                        =
                        {{money(totals.line_amounts?.[i])}}
                    </p>
                </section>
                <p v-if="totals.error" role="alert">
                    {{totals.error}}
                </p>
                <dl v-else>
                    <div v-for="key in ['subtotal_minor','discount_minor','tax_minor','total_minor']" :key="key">
                        <dt>
                            {{key.replace('_minor','').replaceAll('_',' ')}}
                        </dt>
                        <dd>
                            {{money(totals[key])}}
                        </dd>
                    </div>
                </dl>
                <p>
                    {{totals.amount_words}}
                </p>
            </template>
            <template v-else-if="pages[page-1]==='delivery'">
                <h1>
                    Deliverables
                </h1>
                <section v-for="(row,i) in d.deliverables" :key="i">
                    <h3>
                        {{row.heading}}
                    </h3>
                    <p class="leads-note">
                        {{row.description}}
                    </p>
                    <p>
                        {{row.timeline}}
                    </p>
                </section>
                <h2>
                    Proposed payment schedule
                </h2>
                <p v-for="(row,i) in d.payments" :key="i">
                    {{row.label}}
                    ·
                    {{row.due_date}}
                    {{row.milestone}}
                    ·
                    {{money(totals.instalments?.[i])}}
                </p>
                <p v-if="!totals.schedule_valid">
                    Draft payment schedule is incomplete.
                </p>
            </template>
            <template v-else>
                <h1>
                    Terms and conditions
                </h1>
                <ol>
                    <li v-for="(term,i) in d.terms" :key="i" class="leads-note">
                        {{term}}
                    </li>
                </ol>
            </template>
            <footer>
                Quotation only ·
                {{branding.contact_email}}
                {{branding.phone}}
            </footer>
        </article>
    </template>
</UiDocumentPreview>
</template>

