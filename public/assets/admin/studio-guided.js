(()=>{
    const form=document.querySelector('[data-guided-studio]');if(!form)return;
    const status=document.querySelector('[data-guided-status]'),uploadStatus=document.querySelector('[data-upload-status]');let dirty=false,timer,controller,sequence=0,uploading=false;
    const autoToggle=document.querySelector('[data-studio-autosave]'),autoStatus=document.querySelector('[data-autosave-status]'),review=document.querySelector('[data-autosave-review]');
    let saveTimer,saving=false,generation=0,conflict=false,pendingSubmit=null;
    const token=form.elements.namedItem('csrf_token').value;
    const endpoint=form.getAttribute('action');
    const pagePicker=document.querySelector('[data-preview-page]');
    const message=text=>{status.textContent=text};
    async function preview(){
        const serial=++sequence;controller?.abort();controller=new AbortController();
        const data=new FormData(form);data.delete('current_password');data.set('action','preview_guided');
        message('Actualizando vista previa…');
        try{const response=await fetch(endpoint,{method:'POST',body:data,credentials:'same-origin',signal:controller.signal,headers:{Accept:'application/json'}});const result=await response.json().catch(()=>{throw new Error("No se pudo completar la solicitud. Revisa la conexión y el WAF.")});
            if(serial!==sequence)return;if(!response.ok||!result.html)throw new Error(result.error||'No se pudo actualizar la vista previa.');
            document.dispatchEvent(new CustomEvent('goldensite:studio-preview',{detail:{html:result.html}}));message((dirty?'Cambios sin guardar · ':'')+'Vista previa actualizada');
        }catch(error){if(error.name!=='AbortError'&&serial===sequence)message(error.message||'No se pudo actualizar la vista previa.')}
    }
    function queueSave(){clearTimeout(saveTimer);if(autoToggle?.checked&&dirty&&!conflict&&!saving&&!uploading)saveTimer=setTimeout(autosave,3000)}
    async function autosave(){
        if(!autoToggle?.checked||!dirty||conflict||saving||uploading)return;
        saving=true;const sentGeneration=generation;let succeeded=false;
        const data=new FormData(form);data.delete('current_password');data.delete('replace_draft');data.set('action','autosave_guided');
        autoStatus.textContent='Guardando borrador…';
        try{
            const response=await fetch(endpoint,{method:'POST',body:data,credentials:'same-origin',headers:{Accept:'application/json'}});
            const result=await response.json().catch(()=>{throw new Error('No se confirmó el guardado. Revisa tu sesión y la conexión.')});
            if(response.status===409){conflict=true;autoToggle.disabled=true;review.hidden=false}
            if(!response.ok||typeof result.revision!=='string'||!/^[a-f0-9]{64}$/.test(result.revision))throw new Error(result.error||'No se confirmó el guardado.');
            form.elements.namedItem('revision').value=result.revision;
            dirty=generation!==sentGeneration;succeeded=true;
            autoStatus.textContent=dirty?'Borrador guardado. Quedan cambios recientes por guardar.':'Borrador guardado · '+new Date().toLocaleTimeString();
            if(!dirty)message('Borrador guardado · la publicación es manual');
        }catch(error){autoToggle.checked=false;autoStatus.textContent=(error.message||'No se confirmó el guardado.')+' Tus cambios siguen en esta pestaña. El autoguardado quedó pausado.'}
        finally{saving=false;const button=pendingSubmit;pendingSubmit=null;if(succeeded&&button)form.requestSubmit(button);else if(succeeded)queueSave()}
    }
    function changed(inline=false){dirty=true;generation++;message('Cambios sin guardar');clearTimeout(timer);if(!inline)timer=setTimeout(preview,850);queueSave()}
    document.addEventListener('goldensite:studio-inline-change',()=>changed(true));
    document.addEventListener('goldensite:studio-inline-finish',()=>{clearTimeout(timer);preview()});
    autoToggle?.addEventListener('change',()=>{clearTimeout(saveTimer);autoStatus.textContent=autoToggle.checked?'Autoguardado activo. La publicación es manual.':'Autoguardado pausado. Usa Guardar mi borrador.';queueSave()});
    pagePicker?.addEventListener('change',()=>{clearTimeout(timer);preview()});
    form.querySelectorAll('[name="sections[]"]').forEach(input=>input.addEventListener('change',()=>{if(!input.checked&&pagePicker?.value===input.value)pagePicker.value='home';if(pagePicker){const option=Array.from(pagePicker.options).find(option=>option.value===input.value);if(option)option.disabled=!input.checked}}));
    const affectsDraft=target=>target.name&&!['current_password','replace_draft','preview_page'].includes(target.name);
    form.addEventListener('input',event=>{if(affectsDraft(event.target))changed()});
    form.addEventListener('change',event=>{if(affectsDraft(event.target))changed()});
    form.querySelectorAll('[data-move-section]').forEach(button=>button.addEventListener('click',()=>{const section=button.closest('[data-studio-section]'),parent=section.parentElement;if(button.dataset.moveSection==='up'&&section.previousElementSibling)parent.insertBefore(section,section.previousElementSibling);if(button.dataset.moveSection==='down'&&section.nextElementSibling)parent.insertBefore(section.nextElementSibling,section);button.focus();changed()}));
    document.querySelector('[data-studio-upload-button]').addEventListener('click',async()=>{
        const input=document.querySelector('[data-studio-upload]'),file=input.files[0];
        if(!file){uploadStatus.textContent='Selecciona primero una imagen.';return}if(file.size>5242880){uploadStatus.textContent='Elige una imagen de hasta 5 MB.';return}
        if(uploading)return;uploading=true;uploadStatus.textContent='Validando y subiendo imagen…';
        try{const data=new FormData();data.set('csrf_token',token);data.set('action','upload_image');data.set('studio_image',file);
            const response=await fetch(endpoint,{method:'POST',body:data,credentials:'same-origin',headers:{Accept:'application/json'}});const result=await response.json().catch(()=>{throw new Error("No se pudo completar la solicitud. Revisa la conexión y el WAF.")});
            if(!response.ok||!result.url)throw new Error(result.error||'La protección de cargas no permitió subir la imagen. Revisa el WAF.');
            const target=document.querySelector('[data-studio-upload-target]').value;
            for(const select of form.querySelectorAll('[data-studio-image-select]')){const option=document.createElement('option');option.value=result.url;option.textContent=file.name;select.append(option);if(select.name===target)select.value=result.url}
            uploadStatus.textContent='Imagen guardada en tu biblioteca. Revisa su descripción antes de publicar.';input.value='';const focusField=target==='image'?'image_alt':target==='logo'?'name':target.replace(/\[image\]$/,'[image_alt]');(form.elements.namedItem(focusField)||form.elements.namedItem(target.replace(/\[image\]$/,'[alt]')))?.focus();changed();
        }catch(error){uploadStatus.textContent=error.message||'No se pudo subir la imagen.'}finally{uploading=false;queueSave()}
    });
    form.addEventListener('submit',event=>{
        if(uploading){event.preventDefault();message('Espera a que termine la subida.');return}
        if(event.submitter?.value==='publish_guided'&&!form.elements.namedItem('current_password').value){event.preventDefault();form.elements.namedItem('current_password').focus();message('Introduce tu contraseña actual para publicar.');return}
        if(saving){event.preventDefault();pendingSubmit=event.submitter;message('Esperando la confirmación del borrador…');return}
        if(conflict){event.preventDefault();review.focus();autoStatus.textContent='Conserva tus cambios y abre la versión guardada para revisar el conflicto.';return}
        dirty=false;clearTimeout(timer);clearTimeout(saveTimer);controller?.abort();
    });
    window.addEventListener('beforeunload',event=>{if(dirty){event.preventDefault();event.returnValue=''}});
})();
