let hlsLibrary
function loadHls(){
 if(!hlsLibrary)hlsLibrary=new Promise((resolve,reject)=>{
  const script=document.createElement('script')
  script.src='/lib/hls-1.7.5.js'
  script.onload=resolve
  script.onerror=()=>{hlsLibrary=null;reject(Error('HLS unavailable'))}
  document.head.appendChild(script)
 })
 return hlsLibrary
}
async function attachStream(video,id,fail,remember){
 try{
  const r=await fetch('/stream/'+id,{headers:{Accept:'application/json'},cache:'no-store'})
  if(!r.ok)throw Error()
  const {url}=await r.json()
  if(!video.isConnected)return
  const native=video.canPlayType('application/vnd.apple.mpegurl')
  if(native&&!window.MediaSource){video.src=url;return}
  try{await loadHls()}catch(e){if(native){video.src=url;return}throw e}
  if(!video.isConnected)return
  if(!Hls.isSupported()){if(native){video.src=url;return}throw Error()}
  const hls=new Hls()
  remember(hls)
  hls.on(Hls.Events.ERROR,(_,data)=>{if(data.fatal&&video.isConnected){hls.destroy();fail()}})
  hls.loadSource(url)
  hls.attachMedia(video)
 }catch{if(video.isConnected)fail()}
}
document.querySelectorAll('[data-preview]').forEach(btn=>{
 const video=document.querySelector('video[data-stream="'+btn.dataset.preview+'"]')
 let instance
 btn.onclick=()=>{
  btn.disabled=true
  instance?.destroy()
  const fail=()=>{btn.disabled=false;btn.hidden=false;btn.textContent='Retry preview'}
  video.onerror=fail
  video.onloadedmetadata=()=>{btn.hidden=true;video.play().catch(()=>{})}
  video.preload='auto'
  attachStream(video,btn.dataset.preview,fail,hls=>{instance=hls})
 }
})
