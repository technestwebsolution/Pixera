import {computed,ref,watch,onMounted,onBeforeUnmount} from 'vue';
import {blankQuotation,calculateQuotation,quotationInput} from '../pricing.js';
import {leadRequestKey} from '../../leads/format.js';
export function useQuotationsWorkspace(props,emit){
    const data=ref(null),summary=ref(null),definition=ref(blankQuotation()),options=ref(null),contact=ref(null),leadRecord=ref(null),source=ref(null),loading=ref(false),saving=ref(false),error=ref(''),fields=ref({}),notice=ref(''),search=ref(''),clientId=ref(null),leadId=ref(null),section=ref('Client and event'),dirty=ref(false),action=ref(null),pdfUrl=ref(''),methodOpen=ref(false),templateName=ref(''),templatePrivacy=ref(false),updateLead=ref(false);
    let generation=0,disposed=false,timer,controller,key=leadRequestKey(),hydrating=false;
    const url=computed(()=>new URL(props.page,'http://workspace.test'));
    const path=computed(()=>url.value.pathname);
    const isTemplates=computed(()=>path.value.startsWith('/quotations/templates'));
    const isImport=computed(()=>path.value==='/quotations/import');
    const isEditor=computed(()=>path.value.endsWith('/new')||path.value.endsWith('/edit'));
    const id=computed(()=>{
            const p=path.value.split('/');
            return isTemplates.value?(p[3]&&p[3]!=='new'?p[3]:null):(p[2]&&!['new','import','templates'].includes(p[2])?p[2]:null);
        }
    );
    const isList=computed(()=>!isImport.value&&!isEditor.value&&!id.value);
    const totals=computed(()=>calculateQuotation(definition.value));
    const can=p=>props.capabilities.includes('quotations.'+p);
    const api=(p='',m='GET',body,signal)=>props.api.quotationsRequest(p,m,body,props.agency.id,signal);
    function navigate(changes){
        const params=new URLSearchParams(url.value.search);
        for(const[k,v]of Object.entries(changes)){
            if(v===null||v==='')params.delete(k);
            else params.set(k,v);
        }
        emit('navigate',path.value+(params.size?'?'+params:''));
    }
    function setDirty(value){
        dirty.value=value;
        emit('dirty',value);
    }
    async function prefill(client=clientId.value,lead=leadId.value){
        const ticket=generation;
        try{
            const params=new URLSearchParams(Object.entries({client_id:client,lead_id:lead}).filter(([,v])=>v));
            const response=await api('prefill?'+params);
            if(ticket!==generation||disposed)return;
            leadRecord.value=response.data.lead;
            contact.value=response.data.client||response.data.lead;
            clientId.value=response.data.client?.id||client||response.data.lead?.client_id||null;
            leadId.value=response.data.lead?.id||null;
        }
        catch(e){
            if(ticket===generation)error.value=e.message;
        }
    }
    async function load(){
        const ticket=++generation;
        controller?.abort();
        controller=new AbortController();
        loading.value=true;
        error.value='';
        fields.value={};
        data.value=null;
        source.value=null;
        contact.value=null;
        options.value=null;
        setDirty(false);
        hydrating=true;
        key=leadRequestKey();
        try{
            if(props.enabled===false||isImport.value)return;
            if(isList.value){
                if(isTemplates.value){
                    data.value=(await api('templates?'+url.value.searchParams,'GET',undefined,controller.signal)).data;
                }
                else{
                    const [rows,counts]=await Promise.all([api('?'+url.value.searchParams,'GET',undefined,controller.signal),api('summary','GET',undefined,controller.signal)]);
                    if(ticket!==generation)return;
                    data.value=rows.data;
                    summary.value=counts.data;
                }
                return;
            }
            if(!isEditor.value){
                const result=await api(id.value,'GET',undefined,controller.signal);
                if(ticket===generation)data.value=result.data;
                return;
            }
            const [settings,saved]=await Promise.all([api('options','GET',undefined,controller.signal),id.value?api((isTemplates.value?'templates/':'')+id.value,'GET',undefined,controller.signal):Promise.resolve(null)]);
            if(ticket!==generation)return;
            options.value=settings.data;
            data.value=saved?.data||null;
            definition.value=saved?structuredClone(saved.data.definition):blankQuotation('INR',new Intl.DateTimeFormat('en-CA',{
                        timeZone:settings.data.branding.timezone||'UTC',
                        year:'numeric',
                        month:'2-digit',
                        day:'2-digit'
                    }).format(new Date()));
            if(!saved){
                definition.value.branding.about=settings.data.branding.about||'';
                definition.value.branding.color=settings.data.branding.color||'#191919';
            }
            templateName.value=saved?.data.name||'';
            templatePrivacy.value=false;
            clientId.value=saved?.data.client_id||url.value.searchParams.get('client')||null;
            leadId.value=saved?.data.lead_id||url.value.searchParams.get('lead')||null;
            const savedQuote=url.value.searchParams.get('quotation');
            if(savedQuote&&isTemplates.value){
                const q=await api(savedQuote);
                if(ticket!==generation)return;
                definition.value=structuredClone(q.data.definition);
                templateName.value=q.data.title+' template';
            }
            const template=url.value.searchParams.get('template');
            if(template){
                const t=await api('templates/'+template);
                if(ticket!==generation)return;
                definition.value=structuredClone(t.data.definition);
                definition.value.issue_date=new Intl.DateTimeFormat('en-CA',{
                        timeZone:settings.data.branding.timezone||'UTC',
                        year:'numeric',
                        month:'2-digit',
                        day:'2-digit'
                    }).format(new Date());
            }
            if(clientId.value||leadId.value){
                await prefill();
                if(ticket!==generation)return;
                if(!saved&&leadRecord.value){
                    definition.value.event_name=leadRecord.value.event_name||'';
                    definition.value.event_date=leadRecord.value.event_date||null;
                    if(leadRecord.value.value_minor!=null){
                        definition.value.currency='INR';
                        const scale=100n;
                        const value=BigInt(leadRecord.value.value_minor);
                        definition.value.package_price=(value/scale).toString()+(scale===100n?'.'+(value%100n).toString().padStart(2,'0'):'');
                    }
                }
            }
            const sourceId=url.value.searchParams.get('source')||definition.value.source_document_id;
            if(sourceId){
                const result=await api('documents/'+sourceId);
                if(ticket!==generation)return;
                source.value=result.data;
                definition.value.source_document_id=sourceId;
                if(url.value.searchParams.has('mode'))definition.value.pdf_mode=url.value.searchParams.get('mode');
                if(!saved){
                    const reviewed=source.value.inspection.reviewed_values||{};
                    for(const key of ['title','event_name','event_date','issue_date']){
                        if(reviewed[key])definition.value[key]=reviewed[key];
                    }
                    for(const key of ['package_price','discount','tax_rate']){
                        if(reviewed[key])definition.value[key]=reviewed[key].replace(/(?:INR|USD|GBP|₹|,|%)/g,'').trim();
                    }
                    if(reviewed.discount?.includes('%'))definition.value.discount_mode='percent';
                    if(reviewed.terms)definition.value.terms=reviewed.terms.split('\n').filter(Boolean);
                    if(reviewed.about)definition.value.branding.about=reviewed.about;
                }
            }
        }
        catch(e){
            if(ticket===generation&&!disposed){
                error.value=e.message;
                fields.value=e.fields||{};
            }
        }
        finally{
            if(ticket===generation){
                loading.value=false;
                await Promise.resolve();
                hydrating=false;
                setDirty(false);
            }
        }
    }
    async function save(){
        if(saving.value)return;
        const ticket=generation;
        saving.value=true;
        fields.value={};
        error.value='';
        try{
            let endpoint=id.value||'',method=id.value?'PATCH':'POST';
            let body={
                definition:quotationInput(definition.value),
                client_id:clientId.value||null,
                lead_id:leadId.value||null,
                ...(id.value?{expected_revision:data.value.revision}:{request_key:key})
            };
            if(isTemplates.value){
                endpoint='templates'+(id.value?'/'+id.value:'');
                body={
                    definition:quotationInput(definition.value),
                    name:templateName.value,
                    kind:definition.value.pdf_mode==='mapped'?'pdf':'native',
                    privacy_reviewed:templatePrivacy.value,
                    ...(id.value?{expected_revision:data.value.revision}:{})
                };
            }
            const response=await api(endpoint,method,body);
            if(disposed||ticket!==generation)return;
            setDirty(false);
            notice.value=isTemplates.value?'Template saved.':'Quotation saved.';
            emit('navigate',isTemplates.value?'/quotations/templates':'/quotations/'+response.data.id);
        }
        catch(e){
            if(ticket===generation&&!disposed){
                error.value=e.message;
                fields.value=e.fields||{};
            }
        }
        finally{
            saving.value=false;
        }
    }
    async function transition(){
        if(!action.value||saving.value)return;
        const ticket=generation;
        saving.value=true;
        try{
            const row=action.value.row,kind=action.value.kind;
            let endpoint,body;
            if(isTemplates.value){
                endpoint='templates/'+row.id+'/action';
                body={action:kind,expected_revision:row.revision};
            }
            else{
                endpoint=row.id+(kind==='duplicate'?'/duplicate':'/transition');
                body=kind==='duplicate'?{expected_revision:row.revision,request_key:action.value.requestKey}:{
                    action:kind,
                    expected_revision:row.revision,
                    issued_version:row.issued_version||undefined,
                    update_lead:updateLead.value
                };
            }
            const response=await api(endpoint,'POST',body);
            if(ticket!==generation||disposed)return;
            action.value=null;
            notice.value='Change saved.';
            if(kind==='duplicate'&&!isTemplates.value)emit('navigate','/quotations/'+response.data.id);
            else await load();
        }
        catch(e){
            if(ticket===generation)error.value=e.message;
        }
        finally{
            saving.value=false;
        }
    }
    function requestAction(kind,row=data.value){
        action.value={
            kind,
            row,
            requestKey:leadRequestKey()
        };
        updateLead.value=false;
    }
    async function pdf(version){
        if(saving.value)return;
        saving.value=true;
        error.value='';
        const ticket=generation;
        try{
            if(!id.value)throw Error('Save this template first to generate its PDF preview.');
            const blob=await props.api.quotationsBlob((isTemplates.value?'templates/':'')+id.value+'/pdf'+(version?'?version='+version:''),props.agency.id);
            if(ticket!==generation||disposed)return;
            if(pdfUrl.value)URL.revokeObjectURL(pdfUrl.value);
            pdfUrl.value=URL.createObjectURL(blob);
        }
        catch(e){
            if (ticket === generation && !disposed) {
                error.value = e.status === 503 ? 'PDF generation is unavailable. Try again when the studio PDF service is ready.' : e.message;
            }
        }
        finally{
            saving.value=false;
        }
    }
    function closePdf(){
        if(pdfUrl.value)URL.revokeObjectURL(pdfUrl.value);
        pdfUrl.value='';
    }
    watch(()=>props.page,()=>{
            closePdf();
            search.value=url.value.searchParams.get('search')||'';
            load();
        }
        ,{immediate:true});
    watch(search,value=>{
            clearTimeout(timer);
            if(value!==(url.value.searchParams.get('search')||''))timer=setTimeout(()=>navigate({search:value,page:1}),300);
        }
    );
    watch([definition,clientId,leadId,templateName,templatePrivacy],()=>{
            if(!hydrating&&!loading.value&&isEditor.value)setDirty(true);
        }
        ,{deep:true});
    const unload=e=>{
        if(dirty.value){
            e.preventDefault();
            e.returnValue='';
        }
    }
    ;
    onMounted(()=>window.addEventListener('beforeunload',unload));
    onBeforeUnmount(()=>{
            disposed=true;
            generation++;
            controller?.abort();
            clearTimeout(timer);
            closePdf();
            window.removeEventListener('beforeunload',unload);
            emit('dirty',false);
        }
    );
    return{
        setDirty,
        data,
        summary,
        definition,
        options,
        contact,
        source,
        loading,
        saving,
        error,
        fields,
        notice,
        search,
        clientId,
        leadId,
        section,
        dirty,
        action,
        pdfUrl,
        methodOpen,
        templateName,
        templatePrivacy,
        updateLead,
        url,
        path,
        isTemplates,
        isImport,
        isEditor,
        id,
        isList,
        totals,
        can,
        navigate,
        prefill,
        load,
        save,
        transition,
        requestAction,
        pdf,
        closePdf
    };
}
