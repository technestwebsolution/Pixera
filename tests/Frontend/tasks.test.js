import test from 'node:test';
import assert from 'node:assert/strict';
import {createSSRApp} from 'vue';
import {renderToString} from '@vue/server-renderer';
import {createServer} from 'vite';
import vue from '@vitejs/plugin-vue';
import {visibleStudioNavigation,isStudioRouteActive} from '../../resources/js/components/layout/studioNavigation.js';
import {workspacePath} from '../../resources/js/features/administration/administration.js';
import {createIdentityApi} from '../../resources/js/services/identityApi.js';
test('Tasks sidebar opens the protected mounted route and remains active for task details',()=>{
 const link=visibleStudioNavigation(['tasks.view']).flatMap(g=>g.items).find(i=>i.label==='Tasks');
 assert.equal(link.path,'/tasks');assert.equal(isStudioRouteActive(link,'/tasks/12345678-1234-4234-8234-123456789abc'),true);
 assert.equal(workspacePath('/tasks',['tasks.view']),'/tasks');assert.notEqual(workspacePath('/tasks',[]),'/tasks');
});
test('disabled Tasks mounts its availability state without business requests',async()=>{
 const server=await createServer({configFile:false,plugins:[vue()],appType:'custom',server:{middlewareMode:true,hmr:false,ws:false,watch:{ignored:['**/*']}},logLevel:'error'});
 try{const {default:Page}=await server.ssrLoadModule('/resources/js/features/tasks/TasksWorkspace.vue');let calls=0;
 const html=await renderToString(createSSRApp(Page,{enabled:false,page:'/tasks',agency:{id:'synthetic'},capabilities:['tasks.view'],api:{tasksRequest:()=>{calls++;}}}));assert.match(html,/Tasks unavailable/);assert.equal(calls,0);
 }finally{await server.close();}
});
test('task transport carries agency and CSRF and rejects unsafe private photograph paths',async()=>{
 const calls=[];const api=createIdentityApi({enabled:true,cookie:()=> 'XSRF-TOKEN=synthetic',fetchImpl:async(path,options)=>{calls.push([path,options]);return new Response(null,{status:204});}});
 await api.tasksRequest('','POST',{title:'Synthetic task'},'synthetic');assert.equal(calls[1][0],'/api/v1/tasks');assert.equal(calls[1][1].headers['X-Pixera-Agency'],'synthetic');assert.equal(calls[1][1].headers['X-XSRF-TOKEN'],'synthetic');assert.throws(()=>api.tasksBlob('../private','synthetic'));
});

test('task detail presents start and review actions only in their authorized workflow states',async()=>{
 const server=await createServer({configFile:false,plugins:[vue()],appType:'custom',server:{middlewareMode:true,hmr:false,ws:false,watch:{ignored:['**/*']}},logLevel:'error'});
 try{const {default:Detail}=await server.ssrLoadModule('/resources/js/features/tasks/TaskDetail.vue');
 const base={id:'synthetic',title:'Synthetic task',description:'Synthetic work',deadline:'2027-01-01',priority:'normal',documents:[],documents_page:{current_page:1,last_page:1,total:0},history:{data:[],current_page:1,last_page:1,total:0},can_work:true,can_review:true};
 const render=status=>renderToString(createSSRApp(Detail,{task:{...base,status},agency:{id:'synthetic'},capabilities:['tasks.view','tasks.submit','tasks.review'],api:{}}));
 assert.match(await render('todo'),/Start task/);assert.doesNotMatch(await render('todo'),/Approve work/);
 assert.match(await render('submitted'),/Approve work/);assert.match(await render('submitted'),/Request revision/);
 assert.doesNotMatch(await render('approved'),/Start task|Submit for review|Approve work/);
 }finally{await server.close();}
});
