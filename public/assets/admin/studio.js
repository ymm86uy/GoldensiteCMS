(() => {
    const frame=document.getElementById('nx-studio-preview'),code=document.getElementById('nx-studio-code'),status=document.getElementById('nx-studio-preview-status');
    if(!frame||!code||!status)return;
    const blockMode=!!document.querySelector('[data-blocks-mode="1"]');
    let renderSequence=0,selectionToken='',inlineEditing=false,previewDragging=false;
    // This is the only executable code admitted to the opaque preview frame.
    function selectionBridge(token){
        const rows=[...document.querySelectorAll('.gs-block-row')];
        const previous=new WeakMap();
        let draggedCell=null;
        function editable(node,field,label){
            node.dataset.previewField=field;node.contentEditable='plaintext-only';node.setAttribute('role','textbox');node.setAttribute('aria-label',label);node.setAttribute('aria-multiline',field==='text'?'true':'false');
            node.dataset.previewHint=field==='text'?'Escribe tu texto':'Escribe un encabezado';previous.set(node,node.innerText);
        }
        rows.forEach((row,index)=>{
            row.dataset.previewRow=String(index);row.tabIndex=0;row.setAttribute('aria-label','Editar fila '+(index+1));
            let heading=row.querySelector(':scope > h2');if(!heading){heading=document.createElement('h2');row.prepend(heading);}editable(heading,'title','Título de la fila '+(index+1));
            row.querySelectorAll('.gs-block-cell').forEach((cell,cellIndex)=>{
                cell.dataset.previewCell=String(cellIndex);cell.tabIndex=0;cell.setAttribute('aria-label','Editar columna '+(cellIndex+1));
                let title=cell.querySelector(':scope > h3');if(!title){title=document.createElement('h3');cell.prepend(title);}editable(title,'title','Encabezado de columna '+(cellIndex+1)+' de fila '+(index+1));
                let text=cell.querySelector(':scope > p');if(!text){text=document.createElement('p');title.after(text);}editable(text,'text','Texto de columna '+(cellIndex+1)+' de fila '+(index+1));
                const handle=document.createElement('button');handle.type='button';handle.draggable=true;handle.dataset.previewDrag='1';handle.textContent='⠿';handle.setAttribute('aria-label','Arrastrar contenido de columna '+(cellIndex+1));handle.title='Arrastra a otra columna; si tiene contenido se intercambian';cell.prepend(handle);
            });
        });
        function address(node){const row=node.closest('[data-preview-row]'),cell=node.closest('[data-preview-cell]');return {row:Number(row.dataset.previewRow),cell:cell?Number(cell.dataset.previewCell):-1,field:node.dataset.previewField};}
        function content(node){return node.innerText.replace(/\r/g,'').replace(/\u00a0/g,' ');}
        function update(node){
            const text=content(node),limit=node.dataset.previewField==='text'?1500:180;
            if(Array.from(text).length>limit||/[<>\x00-\x08\x0b\x0c\x0e-\x1f]/.test(text)){node.setAttribute('aria-invalid','true');node.title='Usa texto sin etiquetas, hasta '+limit+' caracteres.';return false;}
            node.removeAttribute('aria-invalid');node.removeAttribute('title');previous.set(node,text);
            parent.postMessage({type:'goldensite:block-text',token,...address(node),text},'*');return true;
        }
        document.addEventListener('focusin',event=>{const node=event.target.closest('[data-preview-field]');if(node)parent.postMessage({type:'goldensite:block-editing',token,...address(node),active:true},'*');});
        document.addEventListener('input',event=>{const node=event.target.closest('[data-preview-field]');if(node)update(node);});
        document.addEventListener('paste',event=>{
            const node=event.target.closest('[data-preview-field]');if(!node)return;event.preventDefault();
            const text=event.clipboardData?.getData('text/plain')||'',selection=window.getSelection();if(!selection?.rangeCount)return;
            const range=selection.getRangeAt(0);if(!node.contains(range.commonAncestorContainer))return;
            const inserted=document.createTextNode(node.dataset.previewField==='title'?text.replace(/[\r\n]+/g,' '):text);
            range.deleteContents();range.insertNode(inserted);range.setStartAfter(inserted);range.collapse(true);selection.removeAllRanges();selection.addRange(range);update(node);
        });
        document.addEventListener('drop',event=>{if(event.target.closest('[data-preview-field]'))event.preventDefault();});
        document.addEventListener('focusout',event=>{const node=event.target.closest('[data-preview-field]');if(!node)return;if(!update(node))node.textContent=previous.get(node)||'';parent.postMessage({type:'goldensite:block-editing',token,...address(node),active:false},'*');});
        document.addEventListener('beforeinput',event=>{const node=event.target.closest('[data-preview-field]');if(node&&node.dataset.previewField==='title'&&['insertParagraph','insertLineBreak'].includes(event.inputType))event.preventDefault();});
        function dragState(active){if(draggedCell)parent.postMessage({type:'goldensite:block-dragging',token,row:draggedCell.row,cell:draggedCell.cell,active},'*');}
        function clearDrop(){document.querySelectorAll('[data-preview-drop],[data-preview-dragging]').forEach(node=>{node.removeAttribute('data-preview-drop');node.removeAttribute('data-preview-dragging');});}
        document.addEventListener('dragstart',event=>{
            const handle=event.target.closest('[data-preview-drag]');if(!handle||!event.dataTransfer){event.preventDefault();return;}
            const cell=handle.closest('[data-preview-cell]'),row=cell.closest('[data-preview-row]');draggedCell={row:Number(row.dataset.previewRow),cell:Number(cell.dataset.previewCell)};
            event.dataTransfer.effectAllowed='move';event.dataTransfer.setData('text/plain','goldensite-column');cell.setAttribute('data-preview-dragging','1');dragState(true);
        });
        document.addEventListener('dragover',event=>{
            const cell=event.target.closest('[data-preview-cell]');if(!draggedCell||!cell)return;event.preventDefault();event.dataTransfer.dropEffect='move';
            document.querySelectorAll('[data-preview-drop]').forEach(node=>node.removeAttribute('data-preview-drop'));cell.setAttribute('data-preview-drop','1');
        });
        document.addEventListener('drop',event=>{
            const cell=event.target.closest('[data-preview-cell]');if(!draggedCell||!cell)return;event.preventDefault();
            parent.postMessage({type:'goldensite:block-drop',token,row:draggedCell.row,cell:draggedCell.cell,targetRow:Number(cell.closest('[data-preview-row]').dataset.previewRow),targetCell:Number(cell.dataset.previewCell)},'*');
            dragState(false);draggedCell=null;clearDrop();
        });
        document.addEventListener('dragend',()=>{dragState(false);draggedCell=null;clearDrop();});
        function select(event){
            if(event.target.closest('[data-preview-field],[data-preview-drag]'))return;
            const target=event.target.closest('[data-preview-cell],[data-preview-row]');if(!target)return;
            event.preventDefault();event.stopPropagation();
            const row=target.closest('[data-preview-row]'),cell=target.hasAttribute('data-preview-cell')?Number(target.dataset.previewCell):-1;
            document.querySelectorAll('[data-preview-selected]').forEach(node=>node.removeAttribute('data-preview-selected'));
            target.setAttribute('data-preview-selected','1');
            parent.postMessage({type:'goldensite:block-select',token,row:Number(row.dataset.previewRow),cell},'*');
        }
        document.addEventListener('click',select);
        document.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key===' '){if(event.target.matches('[data-preview-row],[data-preview-cell]'))select(event);}});
    }
    window.addEventListener('message',event=>{
        const value=event.data;
        if(!blockMode||event.source!==frame.contentWindow||event.origin!=='null'||!value||typeof value!=='object'
            ||value.token!==selectionToken||!selectionToken||!Number.isInteger(value.row)||value.row<0||value.row>11
            ||!Number.isInteger(value.cell)||value.cell< -1||value.cell>3)return;
        if(value.type==='goldensite:block-select'&&Object.keys(value).length===4){document.dispatchEvent(new CustomEvent('goldensite:block-select',{detail:{row:value.row,cell:value.cell}}));return;}
        if(value.type==='goldensite:block-dragging'&&Object.keys(value).length===5&&value.cell>=0&&typeof value.active==='boolean'){
            previewDragging=value.active;if(!previewDragging)document.dispatchEvent(new CustomEvent('goldensite:studio-inline-finish'));return;
        }
        if(value.type==='goldensite:block-drop'&&Object.keys(value).length===6&&value.cell>=0&&Number.isInteger(value.targetRow)&&value.targetRow>=0&&value.targetRow<12&&Number.isInteger(value.targetCell)&&value.targetCell>=0&&value.targetCell<4){
            previewDragging=false;document.dispatchEvent(new CustomEvent('goldensite:block-drop',{detail:{row:value.row,cell:value.cell,targetRow:value.targetRow,targetCell:value.targetCell}}));return;
        }
        if(!['title','text'].includes(value.field)||(value.cell===-1&&value.field!=='title'))return;
        if(value.type==='goldensite:block-editing'&&Object.keys(value).length===6&&typeof value.active==='boolean'){
            inlineEditing=value.active;
            if(!inlineEditing)document.dispatchEvent(new CustomEvent('goldensite:studio-inline-finish'));
        }else if(value.type==='goldensite:block-text'&&Object.keys(value).length===6&&typeof value.text==='string'
            &&Array.from(value.text).length<=(value.field==='text'?1500:180)&&!/[<>\x00-\x08\x0b\x0c\x0e-\x1f]/.test(value.text)){
            document.dispatchEvent(new CustomEvent('goldensite:block-text',{detail:{row:value.row,cell:value.cell,field:value.field,text:value.text}}));
        }
    });
    document.addEventListener('goldensite:blocks-structure',()=>{selectionToken='';inlineEditing=false;previewDragging=false;});
    async function render(){
        const serial=++renderSequence;
        const doc=new DOMParser().parseFromString(code.value||'<p>Tu diseño aparecerá aquí.</p>','text/html');
        doc.querySelectorAll('script,base,iframe,object,embed,meta[http-equiv],link').forEach(node=>node.remove());
        doc.querySelectorAll('*').forEach(node=>{for(const attribute of [...node.attributes])if(/^on/i.test(attribute.name)||attribute.name==='srcdoc')node.removeAttribute(attribute.name);});
        doc.querySelectorAll('a,area,form,[ping]').forEach(node=>{for(const attr of ['href','action','ping','target','formaction'])node.removeAttribute(attr)});
        const policy=doc.createElement('meta');policy.httpEquiv='Content-Security-Policy';
        const ownerAssets=doc.documentElement.hasAttribute('data-owner-palette')?' '+location.origin+'/assets/owner-site/':'';
        let scriptPolicy='';let token='';
        if(blockMode&&crypto.subtle){
            token=[...crypto.getRandomValues(new Uint8Array(24))].map(value=>value.toString(16).padStart(2,'0')).join('');
            const source=('('+selectionBridge.toString()+')('+JSON.stringify(token)+');').replace(/\r\n?/g,'\n');
            const digest=await crypto.subtle.digest('SHA-256',new TextEncoder().encode(source));
            const hash=btoa(String.fromCharCode(...new Uint8Array(digest)));
            scriptPolicy="; script-src 'sha256-"+hash+"'";
            const script=doc.createElement('script');script.textContent=source;doc.body.append(script);
            const style=doc.createElement('style');style.textContent='[data-preview-row],[data-preview-cell]{cursor:pointer}[data-preview-row]:hover,[data-preview-cell]:hover{outline:2px dashed #729fdf;outline-offset:3px}[data-preview-selected], [data-preview-row]:focus-visible,[data-preview-cell]:focus-visible{outline:3px solid #397cda!important;outline-offset:4px}[data-preview-field]{cursor:text;min-height:1.4em;white-space:pre-wrap}[data-preview-field]:empty::before{content:attr(data-preview-hint);opacity:.6}[data-preview-field]:focus{outline:2px solid #397cda;outline-offset:3px}[data-preview-field][aria-invalid=true]{outline-color:#be3131}';doc.head.append(style);
            style.textContent+='[data-preview-cell]{position:relative;padding-top:3.5rem!important}[data-preview-drag]{position:absolute;top:.5rem;right:.5rem;min-width:40px;min-height:40px;border:1px solid currentColor;border-radius:.5rem;background:var(--gs-bg,#fff);color:inherit;cursor:grab;font:20px system-ui;z-index:2}[data-preview-dragging]{opacity:.5;transform:none!important}[data-preview-drop]{outline:4px solid #397cda!important;outline-offset:2px;transform:none!important}';
        }
        policy.content="default-src 'none'; style-src 'unsafe-inline'; img-src "+location.origin+"/uploads/"+ownerAssets+" data:; base-uri 'none'; form-action 'none'"+scriptPolicy;
        doc.head.prepend(policy);
        doc.querySelectorAll('.gs-form-slot').forEach(slot=>{if(/^\[goldensite_form id="\d+"\]$/.test(slot.textContent.trim())){slot.textContent='Tu formulario de Form Builder aparecerá aquí al publicar.';slot.classList.add('gs-form-preview')}});
        doc.querySelectorAll('.gs-gallery-slot').forEach(slot=>{if(/^\[goldensite_gallery id="\d+"\]$/.test(slot.textContent.trim())){slot.textContent='Tu carrusel de Gallery & Motion FX aparecerá aquí al publicar.';slot.classList.add('gs-form-preview')}});
        doc.querySelectorAll('.gs-booking-slot').forEach(slot=>{if(slot.textContent.trim()==='[goldensite_booking]'){slot.textContent='El botón abrirá la disponibilidad de Booking & Appointments.';slot.classList.add('gs-form-preview')}});
        if(serial!==renderSequence)return;
        selectionToken=token;
        frame.setAttribute('sandbox',token?'allow-scripts':'');
        frame.srcdoc='<!doctype html>'+doc.documentElement.outerHTML;
        status.textContent=token?'Vista aislada: selecciona una fila o columna para editarla. Los scripts del contenido, enlaces y envíos permanecen bloqueados.':'Vista aislada: imágenes locales permitidas; scripts, enlaces y envío de formularios bloqueados.';
    }
    document.getElementById('nx-studio-update')?.addEventListener('click',render);
    code.addEventListener('input',()=>status.textContent='Cambios en el editor. Actualiza la vista previa para verlos.');
    document.addEventListener('goldensite:studio-preview',event=>{if(!inlineEditing&&!previewDragging&&typeof event.detail?.html==='string'&&event.detail.html.length<=1048576){code.value=event.detail.html;render()}});
    const buttons=document.querySelectorAll('[data-preview-width]');
    buttons.forEach(button=>button.addEventListener('click',()=>{frame.style.width=button.dataset.previewWidth;buttons.forEach(item=>item.setAttribute('aria-pressed',String(item===button)))}));
    render();
})();
