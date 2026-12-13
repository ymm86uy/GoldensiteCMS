const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const events={},notifications=[],classes=()=>({add(){},remove(){}});
function field(name,value='',select=false){let stored=value;const input={name,tagName:select?'SELECT':'INPUT',options:select?[{value:''},{value}]:[],append(option){this.options.push(option)}};Object.defineProperty(input,'value',{get:()=>stored,set:next=>stored=!select||input.options.some(option=>option.value===next)?next:''});return input;}
function row(index){
  const controls={columns:field('columns','2'),title:field('title','Fila '+index)},label={};
  const cells=Array.from({length:4},(_,cellIndex)=>{
    const inputs=['title','text','image','alt','cta','url'].map(key=>field(`block_rows[${index}][cells][${cellIndex}][${key}]`,'',key==='image'));
    return {dataset:{blockCell:String(cellIndex)},querySelectorAll:()=>inputs,inputs};
  });
  return {cells,controls,label,classList:classes(),querySelectorAll(selector){return selector==='[name]'?cells.flatMap(cell=>cell.inputs):selector==='[data-block-cell]'?cells:[];},querySelector(selector){if(selector.includes('data-block-move'))return {};if(selector==='[data-block-label]')return label;const key=selector.match(/data-block-field="([a-z]+)"/);if(key)return controls[key[1]];const cell=selector.match(/data-block-cell="(\d+)"/);return cell?cells[Number(cell[1])]:null;}};
}
const source=row(0),target=row(1),rows=[source,target];
const message={},undo={},cancel={},follow={dispatchEvent:event=>notifications.push(event.type)};
const list={querySelectorAll:selector=>selector.startsWith(':scope')?rows:[],addEventListener:()=>{},contains:item=>rows.includes(item)};
const root={querySelector:selector=>({'[data-block-rows]':list,'template':{},'[data-block-message]':message,'[data-block-undo-remove]':undo,'[data-block-cancel-cell]':cancel,'[name="follow_theme"]':follow}[selector]),addEventListener:(name,fn)=>events['root:'+name]=fn};
const document={querySelector:selector=>selector==='[data-guided-studio]'?{querySelector:()=>root,querySelectorAll:()=>[],addEventListener:(name,fn)=>events['form:'+name]=fn}:null,addEventListener:(name,fn)=>events[name]=fn,dispatchEvent:event=>notifications.push(event.type),createElement:()=>({})};
vm.runInNewContext(fs.readFileSync('public/assets/admin/studio-blocks.js','utf8'),{document,Event:class{constructor(type){this.type=type}},CustomEvent:class{constructor(type){this.type=type}}});
const values=cell=>Object.fromEntries(cell.inputs.map(input=>[input.name.match(/\[([a-z_]+)\]$/)[1],input.value]));
function set(cell,data){for(const input of cell.inputs){const key=input.name.match(/\[([a-z_]+)\]$/)[1],value=data[key]||'';if(input.tagName==='SELECT')input.options.push({value});input.value=value;}}
const left={title:'Diseño',text:'Texto A',image:'/uploads/source.jpg',alt:'Imagen A',cta:'Contacto',url:'/contacto'};
const right={title:'Equipo',text:'Texto B',image:'/uploads/target.jpg',alt:'Imagen B',cta:'Equipo',url:'/page/equipo'};
set(source.cells[0],left);set(target.cells[1],right);
events['goldensite:block-drop']({detail:{row:0,cell:0,targetRow:1,targetCell:1}});
let checks=0;const check=(ok,label)=>{checks++;assert.ok(ok,label)};
check(JSON.stringify(values(source.cells[0]))===JSON.stringify(right),'Conserva todos los campos del destino');
check(JSON.stringify(values(target.cells[1]))===JSON.stringify(left),'Conserva texto, imagen, descripción y botón del origen');
check(target.cells[1].inputs.find(input=>input.tagName==='SELECT').options.some(option=>option.value===left.image),'Traslada imágenes ausentes del selector de destino');
check(notifications.includes('change')&&notifications.includes('goldensite:blocks-structure'),'Reutiliza guardado y vista existentes');
const before=JSON.stringify(rows.map(item=>item.cells.map(values)));
for(const detail of [{row:0,cell:0,targetRow:1,targetCell:3},{row:12,cell:0,targetRow:0,targetCell:0},{row:0,cell:0,targetRow:0,targetCell:0},{row:0,cell:-1,targetRow:1,targetCell:1}]){events['goldensite:block-drop']({detail});check(JSON.stringify(rows.map(item=>item.cells.map(values)))===before,'No altera columnas ocultas o destinos inválidos');}
events['goldensite:block-drop']({detail:{row:1,cell:1,targetRow:0,targetCell:1}});
check(JSON.stringify(values(source.cells[1]))===JSON.stringify(left),'Mover a columna vacía conserva contenido');
check(Object.values(values(target.cells[1])).every(value=>value===''),'El origen queda vacío tras mover a un destino vacío');
console.log(`OK: ${checks} comprobaciones de intercambio sin pérdida de contenido.`);
