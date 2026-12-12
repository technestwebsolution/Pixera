import { ref } from 'vue';
import { platformEndpoint, platformNavigation } from './platformApi.js';
export function usePlatformConsole({api,enabled=false,initialPath='/platform/login',onNavigate=()=>{}}) {
    const path=ref(initialPath),identity=ref(null),data=ref(null),members=ref(null),busy=ref(false),checking=ref(false),error=ref(''),notice=ref(''),fields=ref({}),logoutPending=ref(false);
    let epoch=0,disposed=false;
    function clear(){identity.value=null;data.value=null;members.value=null;}
    function report(e){error.value=e.message || 'The platform request could not be completed.';fields.value=e.fields||{};if([401,419].includes(e.status)){clear();path.value='/platform/login';onNavigate(path.value);}}
    async function load(next=path.value,filters={}) {
        const ticket=++epoch;path.value=next;data.value=null;members.value=null;error.value='';fields.value={};onNavigate(next);
        if(!enabled||next==='/platform/login'){checking.value=false;return;}
        checking.value=true;
        try {
            const me=await api.me(); if(ticket!==epoch||disposed)return;
            if(!me.data?.user||!Array.isArray(me.data.capabilities))throw Error('Platform identity could not be confirmed.');
            identity.value=me.data;
            const result=await api.get(platformEndpoint(next,filters));if(ticket!==epoch||disposed)return;
            data.value=result;
            const match=next.match(/^\/platform\/agencies\/([^/]+)$/);
            if(match&&identity.value.capabilities.includes('platform.memberships.view')){
                const page=await api.get('/agencies/'+encodeURIComponent(match[1])+'/memberships');
                if(ticket===epoch&&!disposed)members.value=page;
            }
        } catch(e){if(ticket===epoch&&!disposed)report(e);}
        finally{if(ticket===epoch&&!disposed)checking.value=false;}
    }
    async function login(email,password) {
        if(busy.value||!enabled)return;busy.value=true;error.value='';
        const ticket=++epoch;
        try {
            const result=await api.login(email,password);
            if(ticket!==epoch||disposed)return;
            if(!result.data?.user||!Array.isArray(result.data.capabilities))throw Error('Platform sign-in could not be confirmed.');
            identity.value=result.data;
            const destination=platformNavigation.find(([, ,cap])=>result.data.capabilities.includes(cap));
            if(!destination)throw Error('No platform operation is authorized.');
            await load(destination[0]);
        } catch(e){if(!disposed)report(e);}finally{if(!disposed)busy.value=false;}
    }
    async function mutate(endpoint,method,input,agency=null) {
        if(busy.value||!enabled)return false;
        const ticket=epoch;const origin=path.value;busy.value=true;error.value='';notice.value='';fields.value={};
        try {
            await api.mutate(endpoint,method,input,agency);
            if(ticket!==epoch||disposed||origin!==path.value)return false;
            notice.value='Changes saved by the server.';await load(origin);return true;
        } catch(e){if(ticket===epoch&&!disposed)report(e);return false;}finally{if(!disposed)busy.value=false;}
    }
    async function logout() {
        if(busy.value)return;epoch++;clear();busy.value=true;error.value='';logoutPending.value=true;
        try{await api.logout();logoutPending.value=false;path.value='/platform/login';onNavigate(path.value);notice.value='Signed out.';}
        catch(e){if(!disposed)error.value=e.message||'Sign-out is not confirmed. Retry.';}finally{if(!disposed)busy.value=false;}
    }
    async function loadMembers(page) {
        const ticket=epoch; const original=path.value; const agency=original.match(/^\/platform\/agencies\/([^/]+)$/)?.[1];
        if(!agency||!enabled)return;
        try{const result=await api.get('/agencies/'+encodeURIComponent(agency)+'/memberships?page='+page);if(ticket===epoch&&!disposed&&path.value===original)members.value=result;}catch(e){if(ticket===epoch&&!disposed)report(e);}
    }
    function dispose(){disposed=true;epoch++;clear();}
    return {path,identity,data,members,busy,checking,error,notice,fields,logoutPending,load,loadMembers,login,mutate,logout,dispose};
}
