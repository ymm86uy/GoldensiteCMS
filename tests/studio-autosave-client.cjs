'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict'),path=require('node:path');
const code=fs.readFileSync(path.join(__dirname,'../public/assets/admin/studio-guided.js'),'utf8');let checks=0;
function check(value,label){checks++;assert.ok(value,label)}
function setup(){
 const element=(extra={})=>Object.assign({value:'',listeners:{},addEventListener(type,fn){this.listeners[type]=fn},focus(){this.focused=true}},extra);
 const revision=element({value:'a'.repeat(64)}),password=element({value:'fixture-only-password'}),token=element({value:'fixture-csrf'});
 const fields={revision,current_password:password,csrf_token:token};
 const form=element({action:'clobbered-by-buttons',elements:{namedItem:name=>fields[name]},getAttribute:name=>name==='action'?'/admin/ai-builder':null,querySelectorAll:()=>[],requestSubmit(button){submitted.push({button,revision:revision.value});this.listeners.submit({submitter:button,preventDefault(){throw Error('Unexpected prevention')}})}});
 const status=element(),autoStatus=element(),toggle=element({checked:true,disabled:false}),review=element({hidden:true}),upload=element(),button=element();
 const nodes={'[data-guided-studio]':form,'[data-guided-status]':status,'[data-upload-status]':upload,'[data-studio-autosave]':toggle,'[data-autosave-status]':autoStatus,'[data-autosave-review]':review,'[data-preview-page]':null,'[data-studio-upload-button]':button};
 const timers=new Map(),requests=[],submitted=[],windowEvents={},documentEvents={};let timerId=0;
 class Data{constructor(){this.values={revision:revision.value,current_password:password.value,replace_draft:'1',csrf_token:token.value}}delete(key){delete this.values[key]}set(key,value){this.values[key]=value}}
 vm.runInNewContext(code,{document:{querySelector:key=>nodes[key],dispatchEvent(){},addEventListener:(type,fn)=>documentEvents[type]=fn},window:{addEventListener:(type,fn)=>windowEvents[type]=fn},FormData:Data,AbortController,CustomEvent:class{},Date,Error,
 setTimeout:(fn,delay)=>{timers.set(++timerId,{fn,delay});return timerId},clearTimeout:id=>timers.delete(id),fetch:(url,options)=>new Promise((resolve,reject)=>requests.push({url,options,resolve,reject}))});
 return{form,revision,toggle,autoStatus,review,requests,submitted,inline(){documentEvents['goldensite:studio-inline-change']()},change(){form.listeners.input({target:{name:'headline'}})},run(){const entry=[...timers].find(([,v])=>v.delay===3000);if(!entry)return false;timers.delete(entry[0]);entry[1].fn();return true},ack(index,rev,status=200){requests[index].resolve({ok:status===200,status,json:async()=>status===200?{revision:rev}:{error:'Conflicto detectado'}})},unload(){let warned=false;windowEvents.beforeunload({preventDefault(){warned=true}});return warned}};
}
const flush=()=>new Promise(resolve=>setImmediate(resolve));
(async()=>{
 const w=setup();check(w.requests.length===0,'No guarda al abrir la página');w.form.listeners.change({target:{name:''}});check(!w.run(),'Cambiar controles sin datos no modifica el borrador');w.change();check(w.run(),'Programa un guardado tras editar');
 check(w.requests[0].url==='/admin/ai-builder'&&w.requests[0].options.body.values.action==='autosave_guided','Usa el destino declarado y la acción de borrador');
 check(!('current_password'in w.requests[0].options.body.values)&&!('replace_draft'in w.requests[0].options.body.values),'No envía contraseña ni confirmación de reemplazo');
 w.change();check(!w.run()&&w.requests.length===1,'No inicia dos guardados simultáneos');w.ack(0,'b'.repeat(64));await flush();
 check(w.unload(),'Los cambios escritos durante el envío siguen pendientes');check(w.run(),'Encola los cambios posteriores');
 check(w.requests[1].options.body.values.revision==='b'.repeat(64),'El siguiente guardado usa la revisión confirmada');w.ack(1,'c'.repeat(64));await flush();
 check(!w.unload(),'La confirmación del último cambio quita el aviso de salida');
 w.change();w.run();w.ack(2,'',409);await flush();check(w.toggle.disabled&&!w.toggle.checked&&!w.review.hidden,'El conflicto detiene el autoguardado y ofrece revisión');
 w.change();check(!w.run()&&w.unload(),'Conserva los cambios sin repetir un conflicto');
 const m=setup();m.change();m.run();let prevented=false;const publish={value:'publish_guided'};
 m.form.listeners.submit({submitter:publish,preventDefault(){prevented=true}});check(prevented&&m.submitted.length===0,'Publicar espera el guardado en curso');m.ack(0,'d'.repeat(64));await flush();
 check(m.submitted.length===1&&m.submitted[0].revision==='d'.repeat(64),'Reanuda la acción manual con la revisión confirmada');
 const n=setup();n.change();n.run();n.requests[0].reject(new Error('Offline'));await flush();check(!n.toggle.checked&&n.unload(),'Un error de red pausa y mantiene el aviso de cambios');
 const p=setup();p.change();p.toggle.checked=false;p.toggle.listeners.change();check(!p.run(),'Pausar cancela el guardado pendiente');
 const inline=setup();inline.inline();check(inline.run(),'Editar en la vista previa también programa el guardado');check(inline.requests.length===1,'La edición en línea reutiliza el autoguardado existente');
 console.log(`OK: ${checks} comprobaciones de concurrencia y estados del autoguardado.`);
})().catch(error=>{console.error(error);process.exitCode=1});
