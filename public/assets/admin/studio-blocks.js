(() => {
  'use strict';
  const form = document.querySelector('[data-guided-studio]'), root = form?.querySelector('[data-block-workspace]');
  if (!root) return;
  const desktop = document.querySelector('[data-blocks-mode="1"] [data-preview-width="100%"]');
  if (desktop) desktop.dataset.previewWidth = '1280px';
  const list = root.querySelector('[data-block-rows]'), template = root.querySelector('template'), message = root.querySelector('[data-block-message]');
  const rows = () => [...list.querySelectorAll(':scope > [data-block-row]')];
  let dragging=null,lastRemoval=null,pickedCell=null;
  const undo=root.querySelector('[data-block-undo-remove]');
  const cancelMove=root.querySelector('[data-block-cancel-cell]');
  function refreshActions(editor){
    const row=editor.closest('[data-block-row]'),prefix=row?`block_rows[${rows().indexOf(row)}][buttons]`:editor.dataset.actionPrefix;
    const items=[...editor.querySelector('[data-action-list]').children];
    items.forEach((item,index)=>item.querySelectorAll('[data-action-field]').forEach(field=>{field.name=`${prefix}[${index}][${field.dataset.actionField}]`;}));
    editor.querySelector('[data-action-add]').disabled=items.length>=Number(editor.dataset.actionLimit);
  }
  function cellAt(rowIndex,cellIndex){
    const row=rows()[rowIndex];
    return row&&Number.isInteger(cellIndex)&&cellIndex>=0&&cellIndex<Number(row.querySelector('[data-block-field="columns"]').value)?row.querySelector(`[data-block-cell="${cellIndex}"]`):null;
  }
  const fields=cell=>new Map([...cell.querySelectorAll('[name]')].map(input=>[input.name.match(/\[([a-z_]+)\]$/)[1],input]));
  function exchangeCells(fromRow,fromCell,toRow,toCell){
    if(!Number.isInteger(fromRow)||!Number.isInteger(toRow))return;
    const source=cellAt(fromRow,fromCell),target=cellAt(toRow,toCell);if(!source||!target||source===target)return;
    const left=fields(source),right=fields(target);
    if(left.size!==right.size||[...left.keys()].some(key=>!right.has(key)))return;
    for(const [key,input] of left){
      const other=right.get(key);if(!other)return;
      const before=input.value,after=other.value;
      for(const [field,value] of [[input,after],[other,before]]){
        if(field.tagName==='SELECT'&&![...field.options].some(option=>option.value===value)){const option=document.createElement('option');option.value=value;option.textContent='Imagen del bloque';field.append(option);}
        field.value=value;
      }
    }
    pickedCell=null;refresh();message.textContent='Columnas intercambiadas. Se conservaron sus textos, imágenes y botones.';
  }
  function refresh(notify = true) {
    const target = document.querySelector('[data-studio-upload-target]');
    const selectedUpload = target?.value;
    target?.querySelectorAll('[data-block-upload-option]').forEach(option => option.remove());
    rows().forEach((row, index) => {
      row.querySelector('[data-block-move="up"]').disabled=index===0;
      row.querySelector('[data-block-move="down"]').disabled=index===rows().length-1;
      row.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace(/^block_rows\[[^\]]+\]/, `block_rows[${index}]`); });
      const count = Number(row.querySelector('[data-block-field="columns"]').value);
      row.querySelectorAll('[data-block-cell]').forEach(cell => { cell.hidden = Number(cell.dataset.blockCell) >= count; });
      row.querySelectorAll('[data-block-focus]').forEach(cell => { cell.hidden = Number(cell.dataset.blockFocus) >= count; });
      row.querySelector('[data-block-label]').textContent = row.querySelector('[data-block-field="title"]').value || `Fila ${index + 1}`;
      row.querySelectorAll('[data-studio-image-select]').forEach((select, cellIndex) => {
        if (!target) return;
        const option = document.createElement('option'); option.dataset.blockUploadOption = '1'; option.value = select.name; option.textContent = `Fila ${index + 1} · Columna ${cellIndex + 1}`; target.append(option);
      });
    });
    if (target && [...target.options].some(option => option.value === selectedUpload)) target.value = selectedUpload;
    form.querySelectorAll('[data-studio-actions]').forEach(refreshActions);
    if(pickedCell&&(!list.contains(pickedCell.row)||!cellAt(rows().indexOf(pickedCell.row),pickedCell.index)))pickedCell=null;
    cancelMove.hidden=!pickedCell;
    list.querySelectorAll('[data-block-pick-cell]').forEach(button=>{const cell=button.closest('[data-block-cell]');button.textContent=pickedCell?(pickedCell.row===button.closest('[data-block-row]')&&pickedCell.index===Number(cell.dataset.blockCell)?'Cancelar selección':'Intercambiar aquí'):'Seleccionar contenido para mover';});
    if (notify) {document.dispatchEvent(new CustomEvent('goldensite:blocks-structure'));root.querySelector('[name="follow_theme"]').dispatchEvent(new Event('change', {bubbles:true}));}
  }
  root.addEventListener('click', event => {
    const button = event.target.closest('button'); if (!button) return;
    const row = button.closest('[data-block-row]');
    if(button.hasAttribute('data-block-cancel-cell')){pickedCell=null;refresh(false);message.textContent='Movimiento cancelado.';return;}
    if(button.hasAttribute('data-block-pick-cell')){
      const cell=Number(button.closest('[data-block-cell]').dataset.blockCell);
      if(!pickedCell){pickedCell={row,index:cell};refresh(false);message.textContent='Elige otra columna para intercambiar sus contenidos.';}
      else if(pickedCell.row===row&&pickedCell.index===cell){pickedCell=null;refresh(false);}
      else exchangeCells(rows().indexOf(pickedCell.row),pickedCell.index,rows().indexOf(row),cell);
      return;
    }
    if(button.hasAttribute('data-block-undo-remove')){
      if(!lastRemoval)return;
      if(rows().length>=12){message.textContent='Quita otra fila antes de recuperar la anterior.';return;}
      list.insertBefore(lastRemoval.row,rows()[lastRemoval.index]||null);lastRemoval=null;undo.disabled=true;refresh();return;
    }
    if (button.hasAttribute('data-block-focus')) { row.querySelector(`[data-block-cell="${button.dataset.blockFocus}"] input`).focus(); return; }
    if (button.hasAttribute('data-block-add') || button.hasAttribute('data-block-copy')) {
      if (rows().length >= 12) { message.textContent = 'Llegaste al límite de 12 filas. Puedes seguir editando las existentes.'; return; }
      const next = row ? row.cloneNode(true) : template.content.firstElementChild.cloneNode(true);
      if (row) row.querySelectorAll('input,textarea,select').forEach((input, i) => { next.querySelectorAll('input,textarea,select')[i].value = input.value; });
      list.append(next); next.open = true; next.querySelector('input').focus();
    } else if (button.hasAttribute('data-block-remove')) {lastRemoval={row,index:rows().indexOf(row)};row.remove();undo.disabled=false;}
    else if (button.dataset.blockMove === 'up' && row.previousElementSibling) list.insertBefore(row, row.previousElementSibling);
    else if (button.dataset.blockMove === 'down' && row.nextElementSibling) list.insertBefore(row.nextElementSibling, row);
    else return;
    refresh(); message.textContent = 'Composición actualizada. Revisa el borrador; la publicación es manual.';
  });
  root.addEventListener('change', event => { if (event.target.matches('[data-block-field="columns"]')) refresh(false); });
  root.addEventListener('input', event => { if (event.target.matches('[data-block-field="title"]')) refresh(false); });
  document.addEventListener('goldensite:block-select',event=>{
    const {row:index,cell}=event.detail||{};
    if(!Number.isInteger(index)||!Number.isInteger(cell)||cell< -1||cell>3)return;
    const row=rows()[index];if(!row)return;
    const count=Number(row.querySelector('[data-block-field="columns"]').value);if(cell>=count)return;
    rows().forEach(item=>item.classList.remove('is-selected'));row.classList.add('is-selected');row.open=true;
    const input=cell<0?row.querySelector('[data-block-field="title"]'):row.querySelector(`[data-block-cell="${cell}"] input`);
    input?.focus();message.textContent=`Editando fila ${index+1}${cell>=0?' · columna '+(cell+1):''}. Los cambios se revisan antes de publicar.`;
  });
  document.addEventListener('goldensite:block-text',event=>{
    const {row:index,cell,field,text}=event.detail||{};
    if(!Number.isInteger(index)||!Number.isInteger(cell)||typeof text!=='string'||!['title','text'].includes(field))return;
    const row=rows()[index];if(!row||cell< -1||cell>=Number(row.querySelector('[data-block-field="columns"]').value)||(cell===-1&&field!=='title'))return;
    const input=cell===-1?row.querySelector('[data-block-field="title"]'):row.querySelector(`[data-block-cell="${cell}"] [data-block-cell-field="${field}"]`);
    if(!input||input.value===text)return;
    input.value=text;rows().forEach(item=>item.classList.remove('is-selected'));row.classList.add('is-selected');
    if(cell===-1)row.querySelector('[data-block-label]').textContent=text||`Fila ${index+1}`;
    document.dispatchEvent(new CustomEvent('goldensite:studio-inline-change'));
    message.textContent='Texto actualizado desde el lienzo. La publicación sigue siendo manual.';
  });
  document.addEventListener('goldensite:block-drop',event=>{const value=event.detail||{};exchangeCells(value.row,value.cell,value.targetRow,value.targetCell);});
  list.addEventListener('dragstart',event=>{
    const handle=event.target.closest('[data-block-drag]');if(!handle){event.preventDefault();return;}
    dragging=handle.closest('[data-block-row]');if(!dragging||!event.dataTransfer){event.preventDefault();return;}
    event.dataTransfer.effectAllowed='move';event.dataTransfer.setData('text/plain','goldensite-block-row');dragging.classList.add('is-dragging');
  });
  list.addEventListener('dragover',event=>{
    const target=event.target.closest('[data-block-row]');if(!dragging||!target||target===dragging)return;
    event.preventDefault();event.dataTransfer.dropEffect='move';
    rows().forEach(item=>item.classList.toggle('is-drop-target',item===target));
  });
  list.addEventListener('drop',event=>{
    const target=event.target.closest('[data-block-row]');if(!dragging||!target||target===dragging)return;
    event.preventDefault();const bounds=target.getBoundingClientRect();
    list.insertBefore(dragging,event.clientY>bounds.top+bounds.height/2?target.nextElementSibling:target);
    rows().forEach(item=>item.classList.remove('is-dragging','is-drop-target'));dragging=null;refresh();message.textContent='Orden de filas actualizado. La publicación continúa siendo manual.';
  });
  list.addEventListener('dragend',()=>{rows().forEach(item=>item.classList.remove('is-dragging','is-drop-target'));dragging=null;});
  form.addEventListener('click',event=>{
    const button=event.target.closest('[data-action-add],[data-action-remove]');if(!button)return;
    const editor=button.closest('[data-studio-actions]'),items=editor.querySelector('[data-action-list]');
    if(button.hasAttribute('data-action-add')){if(items.children.length>=Number(editor.dataset.actionLimit))return;const next=editor.querySelector('[data-action-template]').content.firstElementChild.cloneNode(true);items.append(next);editor.open=true;next.querySelector('input').focus();}
    else button.closest('[data-studio-action]').remove();
    refreshActions(editor);editor.querySelector('[data-action-status]').textContent='Botones actualizados. Guarda el borrador y revisa antes de publicar.';
    root.querySelector('[name="follow_theme"]').dispatchEvent(new Event('change',{bubbles:true}));
  });
  refresh(false);
})();
