(()=>{
 const form=document.querySelector('#stream-upload')
 const file=form.elements.episode, title=form.elements.label
 const output=form.querySelector('output'),progress=form.querySelector('progress')
 const submit=form.querySelector('[type=submit]'),pause=form.querySelector('#pause-transfer')
 const picker=form.querySelector('#select-file'),check=form.querySelector('#check-transfer')
 let asset=form.dataset.pending, upload, timer, busy=false, attempts=0
 const say=msg=>{output.textContent=msg}
 const lock=value=>{busy=value; file.disabled=submit.disabled=value; title.readOnly=value||!!asset}
 async function request(path,data={}){
  const r=await fetch(form.dataset.endpoint+path,{method:'POST',credentials:'same-origin',headers:{
   Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':form.elements._token.value
  },body:JSON.stringify(data)})
  const result=await r.json().catch(()=>null)
  if(!r.ok||!result)throw Error([401,419].includes(r.status)?'Sign in again to resume.':result?.message||'Connection interrupted. Retry when online.')
  return result
 }
 async function status(afterUpload=false){
  clearTimeout(timer)
  check.hidden=true
  try{
   const data=await request('/'+asset)
   if(data.state==='ready'){location.reload();return}
   if(data.state==='failed'){say('Processing failed. Remove this episode and try a different MP4.');picker.hidden=true;return}
   if(data.state==='uploading'&&!afterUpload){picker.hidden=false;lock(false);say('Select the original file to continue.');check.hidden=false;return}
   picker.hidden=true
   say('Bunny is processing your episode. You can safely leave this page.')
   if(++attempts<100)timer=setTimeout(()=>status(true),6000)
   else check.hidden=false
  }catch(e){say(e.message);check.hidden=false}
 }
 check.onclick=()=>{attempts=0;status()}
 function retry(text){say(text);pause.hidden=true;check.hidden=!asset;lock(false);submit.textContent='Retry upload'}
 pause.onclick=async()=>{pause.disabled=true;await upload.abort();pause.disabled=false;retry('Paused. Select Resume upload to continue.');submit.textContent='Resume upload'}
 form.onsubmit=async event=>{
  event.preventDefault()
  if(busy)return
  const source=file.files[0]
  if(!source?.size||!source.name.toLowerCase().endsWith('.mp4')){say('Select a nonempty MP4 file.');return}
  clearTimeout(timer);check.hidden=true;lock(true);say('Preparing secure upload…')
  try{
   const bytes=await new Blob([source.name,String(source.size),String(source.lastModified),source.slice(0,65536),source.slice(-65536)]).arrayBuffer()
   const hash=await crypto.subtle.digest('SHA-256',bytes)
   const fingerprint=Array.from(new Uint8Array(hash),n=>n.toString(16).padStart(2,'0')).join('')
   const auth=await request('',{label:title.value,fingerprint})
   asset=auth.asset
   upload=new tus.Upload(source,{
    endpoint:'https://video.bunnycdn.com/tusupload',chunkSize:8*1024*1024,
    retryDelays:[0,2000,5000,10000,20000],removeFingerprintOnSuccess:true,
    fingerprint:async()=>['nenes',auth.library,auth.video,fingerprint].join('-'),
    headers:{AuthorizationSignature:auth.signature,AuthorizationExpire:String(auth.expires),VideoId:auth.video,LibraryId:String(auth.library)},
    metadata:{title:title.value,filetype:'video/mp4'},
    onError:()=>retry('Upload interrupted. Check your connection and retry.'),
    onProgress:(sent,total)=>{progress.hidden=false;progress.value=100*sent/total;say('Uploading '+Math.floor(progress.value)+'%')},
    onSuccess:()=>{pause.hidden=true;picker.hidden=true;say('Upload complete. Checking processing…');status(true)}
   })
   const previous=await upload.findPreviousUploads().catch(()=>[])
   const match=previous.find(x=>x.uploadUrl?.startsWith('https://video.bunnycdn.com/'))
   if(match)upload.resumeFromPreviousUpload(match)
   upload.start();pause.hidden=false
  }catch(e){retry(e.message)}
 }
 if(!window.tus){say('Could not load the upload library. Reload to retry.');return}
 if(asset){say('Checking episode…');status()}else{lock(false);say('Video uploads go directly to Bunny Stream.')}
})()
