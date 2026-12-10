// Native preview bridge checks without a browser, provider or third-party dependency.
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict'),crypto=require('node:crypto');
let checks=0;const check=(value,label)=>{checks++;assert.ok(value,label)};
async function fixture(blockMode){
  const events={},received=[],attrs={},removed=[],documents=[];
  const frame={contentWindow:{},setAttribute:(key,value)=>attrs[key]=value};
  const code={value:'<html><head></head><body></body></html>',addEventListener:()=>{}};
  const status={textContent:''};
  class Parser{parseFromString(){
    const doc={head:{items:[],append(node){this.items.push(node)},prepend(node){this.items.unshift(node)}},body:{items:[],append(node){this.items.push(node)}}};
    const element={attributes:[{name:'onload'},{name:'srcdoc'},{name:'class'}],removeAttribute:name=>removed.push(name)};
    doc.querySelectorAll=selector=>selector==='*'?[element]:selector.startsWith('script,')?[{remove:()=>removed.push('unsafe-script')}]:[];
    doc.createElement=tag=>({tag});doc.documentElement={hasAttribute:()=>false,get outerHTML(){return JSON.stringify({head:doc.head.items,body:doc.body.items})}};
    documents.push(doc);return doc;
  }}
  const document={getElementById:id=>({'nx-studio-preview':frame,'nx-studio-code':code,'nx-studio-preview-status':status}[id]),querySelector:()=>blockMode?{}:null,querySelectorAll:()=>[],addEventListener:(name,fn)=>events[name]=fn,dispatchEvent:event=>received.push(event)};
  const context={document,window:{addEventListener:(name,fn)=>events[name]=fn},DOMParser:Parser,location:{origin:'http://127.0.0.1:18156'},crypto:{getRandomValues:array=>crypto.randomFillSync(array),subtle:{digest:async(_,bytes)=>crypto.createHash('sha256').update(bytes).digest().buffer}},TextEncoder,btoa:text=>Buffer.from(text,'binary').toString('base64'),CustomEvent:class{constructor(type,options={}){this.type=type;this.detail=options.detail}}};
  vm.runInNewContext(fs.readFileSync('public/assets/admin/studio.js','utf8'),context);
  await new Promise(resolve=>setImmediate(resolve));return {events,received,attrs,removed,documents,frame};
}
(async()=>{
  const f=await fixture(true),doc=f.documents[0],script=doc.body.items.find(node=>node.tag==='script');
  check(f.attrs.sandbox==='allow-scripts','La selección permanece en un origen opaco');
  check(!f.attrs.sandbox.includes('same-origin')&&!f.attrs.sandbox.includes('forms'),'No concede acceso a sesión ni formularios');
  const hash=crypto.createHash('sha256').update(script.textContent).digest('base64');
  check(doc.head.items[0].content.includes("script-src 'sha256-"+hash+"'"),'Solo el puente exacto tiene permiso de ejecución');
  check(f.removed.includes('unsafe-script')&&f.removed.includes('onload')&&f.removed.includes('srcdoc'),'Elimina scripts y atributos activos del contenido');
  const token=script.textContent.match(/\("([a-f0-9]{48})"\);$/)[1];
  const data={type:'goldensite:block-select',token,row:0,cell:1};
  const event={source:f.frame.contentWindow,origin:'null',data};
  f.events.message(event);check(f.received.length===1&&f.received[0].detail.cell===1,'Acepta selección válida');
  for(const bad of [{...event,source:{}},{...event,origin:'https://example.test'},{...event,data:{...data,token:'wrong'}},{...event,data:{...data,row:12}},{...event,data:{...data,cell:4}},{...event,data:{...data,row:'0'}},{...event,data:{...data,command:'publish'}}]){f.events.message(bad);check(f.received.length===1,'Rechaza mensaje ajeno o fuera de esquema');}
  f.events['goldensite:studio-preview']({detail:{html:'<html><head></head><body>new</body></html>'}});await new Promise(resolve=>setImmediate(resolve));
  f.events.message(event);check(f.received.length===1,'Rechaza tokens de una vista anterior');
  const classic=await fixture(false);check(classic.attrs.sandbox==='','El editor anterior conserva scripts bloqueados');
  check(!classic.documents[0].body.items.some(node=>node.tag==='script'),'No añade el puente fuera del modo de bloques');
  const inline=await fixture(true),inlineScript=inline.documents[0].body.items.find(node=>node.tag==='script'),frameEvents={},forwarded=[];
  vm.runInNewContext(inlineScript.textContent,{document:{querySelectorAll:()=>[],addEventListener:(name,fn)=>frameEvents[name]=fn},parent:{postMessage:value=>{forwarded.push(value);inline.events.message({source:inline.frame.contentWindow,origin:'null',data:value})}}});
  const field={dataset:{previewField:'title'},innerText:'Título propio',setAttribute:()=>{},removeAttribute:()=>{},closest(selector){return selector==='[data-preview-field]'?this:{dataset:selector==='[data-preview-row]'?{previewRow:'0'}:{previewCell:'1'}}}};
  frameEvents.focusin({target:field});check(forwarded.at(-1).active===true,'Comunica el inicio de escritura');
  const count=inline.documents.length;inline.events['goldensite:studio-preview']({detail:{html:'<html><head></head><body>stale</body></html>'}});await new Promise(resolve=>setImmediate(resolve));
  check(inline.documents.length===count,'No reemplaza el iframe mientras se escribe');
  frameEvents.input({target:field});check(inline.received.at(-1).type==='goldensite:block-text'&&inline.received.at(-1).detail.text==='Título propio','Refleja texto plano en los controles');
  const received=inline.received.length,good=forwarded.at(-1);
  for(const bad of [{...good,field:'url'},{...good,text:'<script>'},{...good,text:'x'.repeat(181)},{...good,cell:-1,field:'text'},{...good,text:'bad\u0001text'},{...good,extra:'publish'}]){inline.events.message({source:inline.frame.contentWindow,origin:'null',data:bad});check(inline.received.length===received,'Rechaza texto o campo fuera del contrato');}
  field.innerText='<script>';const sent=forwarded.length;frameEvents.input({target:field});check(forwarded.length===sent,'El lienzo no envía etiquetas');
  field.innerText='Título final';frameEvents.focusout({target:field});check(inline.received.at(-1).type==='goldensite:studio-inline-finish','Finaliza la edición para refrescar la vista');
  const drop=await fixture(true),dropScript=drop.documents[0].body.items.find(node=>node.tag==='script'),dropToken=dropScript.textContent.match(/\("([a-f0-9]{48})"\);$/)[1];
  const dropData={type:'goldensite:block-drop',token:dropToken,row:0,cell:0,targetRow:1,targetCell:1},dropEvent={source:drop.frame.contentWindow,origin:'null',data:dropData};
  drop.events.message(dropEvent);check(drop.received.length===1&&drop.received[0].type==='goldensite:block-drop','Acepta intercambio entre columnas válidas');
  for(const bad of [{...dropData,targetRow:12},{...dropData,targetCell:4},{...dropData,cell:-1},{...dropData,targetCell:'1'},{...dropData,token:'old'},{...dropData,action:'delete'}]){drop.events.message({...dropEvent,data:bad});check(drop.received.length===1,'Rechaza destino o mensaje de arrastre inválido');}
  drop.events.message({...dropEvent,data:{type:'goldensite:block-dragging',token:dropToken,row:0,cell:0,active:true}});
  const dragCount=drop.documents.length;drop.events['goldensite:studio-preview']({detail:{html:'<html><head></head><body>new</body></html>'}});await new Promise(resolve=>setImmediate(resolve));
  check(drop.documents.length===dragCount,'Conserva el lienzo durante el arrastre');
  // Exercise the installed drag handlers too, rather than only their message contract.
  const native=await fixture(true),nativeScript=native.documents[0].body.items.find(node=>node.tag==='script'),handlers={},messages=[],cells=[];
  const nativeDoc={querySelectorAll:selector=>selector==='.gs-block-row'?[]:cells.filter(cell=>selector.includes('data-preview-drop')&&cell.attrs['data-preview-drop']||selector.includes('data-preview-dragging')&&cell.attrs['data-preview-dragging']),addEventListener:(name,fn)=>(handlers[name]??=[]).push(fn)};
  vm.runInNewContext(nativeScript.textContent,{document:nativeDoc,parent:{postMessage:value=>{messages.push(value);native.events.message({source:native.frame.contentWindow,origin:'null',data:value})}}});
  function cell(row,index){const owner={dataset:{previewRow:String(row)}},node={dataset:{previewCell:String(index)},attrs:{},setAttribute(key,value){this.attrs[key]=value},removeAttribute(key){delete this.attrs[key]},closest(selector){return selector==='[data-preview-row]'?owner:selector==='[data-preview-cell]'?this:null}};cells.push(node);return node}
  const source=cell(0,0),target=cell(1,1),handle={closest:selector=>selector==='[data-preview-drag]'?handle:selector==='[data-preview-cell]'?source:null};
  const transfer={setData(type,value){this.type=type;this.value=value}},emit=(type,target)=>{const event={target,dataTransfer:transfer,preventDefault(){this.prevented=true}};(handlers[type]||[]).forEach(fn=>fn(event));return event};
  const beforeExternal=messages.length;emit('drop',target);check(messages.length===beforeExternal,'Un drop externo no inicia movimientos');
  emit('dragstart',handle);check(transfer.effectAllowed==='move'&&transfer.value==='goldensite-column'&&source.attrs['data-preview-dragging']==='1','El tirador inicia movimiento con estado visual');
  check(messages.at(-1).type==='goldensite:block-dragging'&&messages.at(-1).active,'El arrastre informa al padre antes del drop');
  check(emit('dragover',target).prevented&&target.attrs['data-preview-drop']==='1','El destino acepta el drop y muestra su selección');
  emit('drop',target);const moved=native.received.find(event=>event.type==='goldensite:block-drop');
  check(moved&&moved.detail.row===0&&moved.detail.cell===0&&moved.detail.targetRow===1&&moved.detail.targetCell===1,'El recorrido dragstart-dragover-drop entrega el destino correcto al formulario');
  check(!source.attrs['data-preview-dragging']&&!target.attrs['data-preview-drop']&&messages.at(-1).active===false,'El drop limpia los indicadores y libera la vista');
  const moves=native.received.filter(event=>event.type==='goldensite:block-drop').length;emit('dragend',handle);emit('drop',target);
  check(native.received.filter(event=>event.type==='goldensite:block-drop').length===moves,'Dragend y un drop posterior no duplican el movimiento');
  emit('dragstart',handle);emit('dragover',target);emit('dragend',handle);
  check(!source.attrs['data-preview-dragging']&&!target.attrs['data-preview-drop']&&messages.at(-1).active===false,'Cancelar el arrastre limpia el estado sin mover');
  const afterCancel=native.documents.length;native.events['goldensite:studio-preview']({detail:{html:'<html><head></head><body>after cancel</body></html>'}});await new Promise(resolve=>setImmediate(resolve));
  check(native.documents.length===afterCancel+1,'La vista vuelve a actualizarse después de cancelar');
  check(emit('dragstart',target).prevented,'No inicia un arrastre desde texto o una superficie sin tirador');
  console.log(`OK: ${checks} comprobaciones del aislamiento y selección visual.`);
})().catch(error=>{console.error(error.message);process.exitCode=1});
