let clock,active=null,paused=false,media={},previous='Home',tracks={},variants={},hideTimer
const key=(i,e)=>i+':'+e
const openEp=(i,e)=>e<=cat[i].free||s.vip||s.passes.includes(i)||s.grants.includes(key(i,e))
const valid=(i,e)=>all().includes(i)&&Number.isInteger(e)&&e>=1&&e<=cat[i].count
const position=(i,e)=>s.positions?.[key(i,e)]||(s.history[i]?.e===e?s.history[i]:null)
const stamp=t=>Math.floor(t/60)+':'+String(Math.floor(t%60)).padStart(2,'0')
const priceText=n=>n+' coin'+(n===1?'':'s')
function episodes(i,current=s.history[i]?.e,group=Math.floor(((current||1)-1)/30)){
 const c=cat[i],count=Math.ceil(c.count/30),start=group*30+1
 const pages=Array.from({length:count},(_,j)=>B((j*30+1)+'–'+Math.min(c.count,(j+1)*30),'rangePage(this,'+i+','+(current||0)+','+j+')','tab '+(group===j?'on':''))).join('')
 const keys=Array.from({length:Math.min(c.count-start+1,30)},(_,j)=>{
  const e=start+j,pos=position(i,e),locked=!openEp(i,e),seen=pos?.t>=pos?.duration*.9
  const state=locked?'Locked':seen?'Watched':e<=c.free?'Free':'Unlocked'
  return B(e,'watch('+i+','+e+')',current===e?'primary':'btn '+(locked?'locked':'available'),locked?'LockKeyhole':seen?'Check':'','Episode '+e+' · '+state+(current===e?' · Current':''))
 }).join('')
 return `<div class="episodeBlock">${count>1?'<div class="tabs">'+pages+'</div>':''}<div class="episodes">${keys}</div></div>`
}
function rangePage(el,i,e,j){el.closest('.episodeBlock').outerHTML=episodes(i,e,j)}
function share(i){
 const episode=active?.i===i?active.e:null
 const url=location.href.split('#')[0]+(episode?'#play/'+i+'/'+episode:'#series/'+i)
 modal(episode?'Share episode '+episode:'Share series','<input readonly id="link" value="'+esc(url)+'">'+B('Copy link','copyLink()','primary','Copy'))
}
function watch(i,e=resumeEpisode(i)){
 e=Math.max(1,Math.min(e,cat[i].count))
 if(!valid(i,e))return say('No longer available')
 if(!openEp(i,e))return lock(i,e)
 if(active?.i===i&&active.e===e){dlg.close();if(active.finished){seekTo(0);pause(false)}return}
 if(route()[0]!=='play'){rememberBrowse();previous=location.hash.slice(1).replaceAll('%20',' ')||'Home'}
 go('play/'+i+'/'+e)
}
function exitPlayer(){restoreBrowse=true;go(previous)}
function persist(){
 if(!active||active.blocked||!active.loaded)return
 const v=$('video')
 if(v&&Number.isFinite(v.currentTime)&&!active.finished)active.t=v.currentTime
 let {i,e,t,d}=active
 const h={e,t,asset:cat[i].clips?.[e-1]?.id,duration:d,done:e===cat[i].count&&t>=d*.9,at:Date.now()}
 s.positions??={};s.positions[key(i,e)]=h;s.history[i]=h;save()
}
function holdVideo(){const v=$('video');if(v)v.pause()}
function stop(){clearInterval(clock);clearTimeout(hideTimer);persist();holdVideo();active?.hls?.destroy();active=null}
window.addEventListener('pagehide',persist)
document.addEventListener('visibilitychange',()=>{if(document.hidden&&active&&!active.blocked){pause(true);persist()}})
function wake(){
 const frame=$('.screen')
 if(!frame?.classList)return
 frame.classList.remove('clean')
 clearTimeout(hideTimer)
 if(!paused&&!dlg.open)hideTimer=setTimeout(()=>{if(!paused&&!dlg.open&&!frame.querySelector(':focus-visible'))frame.classList.add('clean')},3000)
}
function pause(v){
 if(!active)return
 if(active.blocked)return lock(active.i,active.e)
 const movie=$('video')
 if(!v&&(active.finished||active.t>=active.d))seekTo(0)
 paused=v
 if(movie){
  if(v){movie.pause();persist()}
  else if(!dlg.open){
   const view=active
   movie.play().catch(async err=>{
    if(active!==view||dlg.open||paused)return
    if(err.name==='NotAllowedError'&&!movie.muted){
      movie.muted=true;audioState(movie)
      try{await movie.play();return}catch{}
    }
    if(active===view&&!dlg.open){$('.waiting').textContent='';pause(true)}
   })
  }
 }
 if($('#pause'))$('#pause').innerHTML=I(v?'Play':'Pause')
 if($('.tap'))$('.tap').innerHTML=v?'<span class="bigPlay solid">'+I('Play')+'</span>':''
 wake()
}
function player(i,e){
 const c=cat[i],id=key(i,e),blocked=!openEp(i,e),h=position(i,e)
 const builtIn=!!((c.sample||c.clips)&&!media[id])
 const url=blocked?null:(media[id]||(c.clips?'/media/'+c.clips[e-1].id:builtIn?'samples/'+c.sample+e+'.mp4':null))
 const poster=c.sample&&builtIn?'samples/'+c.sample+e+'.webp':c.img
 active={i,e,t:h&&h.t<h.duration-.25?h.t:0,d:url?(c.sample&&builtIn?c.durations[e-1]:h?.duration||20):20,blocked,builtIn,loaded:!url,finished:false}
 if(!url&&active.t>=20)active.t=0
 paused=blocked||!!url
 const artwork=`<img src="${c.img}" style="object-position:${i?50:74}% 35%" alt="">`
 const top=`<div class="filmTop row">${X('ArrowLeft','exitPlayer()','Back')}<div class="grow"><b>${esc(c.name)}</b><br><small>Episode ${e} of ${c.count} ${c.clips?'· '+esc(c.clips[e-1].label):builtIn?'· Trailer clip':url||blocked?'':'· Storyboard demo'}</small></div>${blocked?'':X('Settings2','settings()','Playback settings')}</div>`
 const lockView=`<div class="lockedView stack"><h2>${I('LockKeyhole')} Episode ${e}</h2><p>Unlock this episode to keep watching.</p>${B('Unlock episode','lock('+i+','+e+')','primary')+B('Choose another episode','drawer()','btn','LayoutGrid')}</div>`
 const nav=`<div class="side stack">${X('ChevronUp','stepEpisode(-1)','Previous episode')+X('ChevronDown','stepEpisode(1)','Next episode')+B(flag(i,'liked'),"toggle("+i+",'liked')",'liked'+i)+B(flag(i,'saved'),'toggle('+i+')','saved'+i)+X('Share2','share('+i+')','Share episode')}</div>`
 const ctrl=`<button class="tap" aria-label="Toggle playback" onclick="pause(!paused)"></button>${nav}<div class="controls">
 <input aria-label="Seek" type="range" min="0" max="20" step=".1" id="seek" oninput="seekTo(+this.value)">
 <div class="row"><button id="pause" aria-label="Play or pause" onclick="pause(!paused)">${I('Pause')}</button>
 ${X('RotateCcw','seekTo(active.t-10)','Rewind 10 seconds','')}<small id="time" class="grow"></small>
 ${B(s.speed+'×','settings()','rate')+(builtIn?X('Maximize','fitVideo()','Change video framing','framing'):X('Captions','captions()','Captions',''))+(url?X(s.muted?'VolumeX':'Volume2','mute(this)','Toggle audio','audio'):'')+X('Maximize','expandStage()','Toggle full screen','expand')}</div>
 ${B('Episodes · '+e+' / '+c.count,'drawer()','mobile wide episodeLink','LayoutGrid')}</div><p id="line"></p><span class="waiting" role="status"></span>${builtIn?B('Tap for sound','mute()','soundHint','VolumeX'):''}`
 app.innerHTML=header('')+`<main class="cinema ${builtIn&&!blocked?'withFilm':''}"><img class="backdrop" src="${poster}" alt=""><div class="screen">${url?'<video playsinline preload="metadata" poster="'+poster+'"></video>':artwork}${top}${blocked?lockView:ctrl}</div>${episodePanel(i,e)}</main>`
 if(blocked){lock(i,e);return}
 const v=$('video'),frame=$('.screen')
 if(v){
  const view=active
  v.muted=!!s.muted
  if(builtIn)frame.classList.toggle('fillVideo',s.fill??false)
  audioState(v)
  $('.waiting').textContent='Loading video…'
  v.onvolumechange=()=>{if(active===view)audioState(v)}
  if(tracks[id]){let track=document.createElement('track');track.kind='subtitles';track.src=tracks[id];track.default=true;track.label='Local captions';v.append(track)}
  v.onloadedmetadata=()=>{
   if(v!==$('video')||active!==view)return
   active.loaded=true;active.d=Number.isFinite(v.duration)?v.duration:active.d
   v.currentTime=Math.min(active.t,active.d);v.playbackRate=s.speed
   if(v.textTracks[0])v.textTracks[0].mode=s.cc?'showing':'disabled'
   paint();if(document.hidden)pause(true);else pause(false)
  }
  v.onwaiting=()=>{if(v===$('video'))$('.waiting').textContent='Buffering…'}
  v.onplaying=()=>{if(v===$('video'))$('.waiting').textContent=''}
  v.onended=()=>{if(active===view&&!view.finished){active.t=active.d;paint();if(v.webkitDisplayingFullscreen&&v.webkitExitFullscreen)v.webkitExitFullscreen();end()}}
  v.onpause=()=>{if(active===view&&!paused&&!dlg.open&&!v.ended&&v.paused&&v.currentTime<active.d-.05)pause(true)}
  v.onseeked=()=>{if(active===view&&v.readyState>=2)$('.waiting').textContent=''}
  v.onerror=()=>{
   if(v!==$('video'))return
   pause(true);$('.waiting').textContent=''
   modal('Video unavailable','<p>Your progress is saved. Retry playback or return to the episode list.</p>'+B('Retry','render()','primary')+B('Episodes','drawer()')+B('Back to browsing','exitPlayer()'))
  }
  if(c.clips?.[e-1].stream_state==='ready'&&!media[id]){
   attachStream(v,c.clips[e-1].id,()=>v.onerror(),instance=>{view.hls=instance})
  }else v.src=url
 }
 let y
 frame.onpointermove=wake
 frame.onfocusin=wake
 frame.ontouchstart=ev=>{y=ev.touches[0].clientY;wake()}
 frame.ontouchend=ev=>{let dy=y-ev.changedTouches[0].clientY;if(Math.abs(dy)>80&&ev.target.tagName!=='INPUT'){if(ev.cancelable)ev.preventDefault();stepEpisode(Math.sign(dy))}}
 paint();wake()
 let lastSave=Date.now()
 clock=setInterval(()=>{
  if(dlg.open||paused)return
  active.t=v?v.currentTime:Math.min(active.d,active.t+.25*s.speed)
  paint()
  if(!active.finished&&(v?v.ended:active.t>=active.d))end()
  else if(Date.now()-lastSave>=5000){persist();lastSave=Date.now()}
 },250)
}
function expandStage(){
 if(document.fullscreenElement)return document.exitFullscreen()
 if(document.documentElement.requestFullscreen)document.documentElement.requestFullscreen().catch(()=>say('Full screen unavailable'))
 else if($('video')?.webkitEnterFullscreen)$('video').webkitEnterFullscreen()
 else document.body.classList.toggle('theater')
}
dlg.addEventListener('close',()=>{
 if(!active||dlg.open||active.blocked)return
 const v=$('video')
 if(v)v.playbackRate=s.speed
 if(!paused&&v&&v.paused&&!v.ended&&active.loaded)pause(false)
 wake()
})
function audioState(v){
 const el=$('.audio'),hint=$('.soundHint')
 if(el){el.innerHTML=I(v.muted?'VolumeX':'Volume2');el.setAttribute('aria-label',v.muted?'Unmute':'Mute')}
 if(hint)hint.hidden=!v.muted
}
function mute(){
 const v=$('video');v.muted=!v.muted;s.muted=v.muted;save();audioState(v)
 if(v.paused&&!v.ended&&!v.muted)pause(false)
}
function fitVideo(){
 s.fill=!s.fill;save()
 $('.screen').classList.toggle('fillVideo',s.fill)
 say(s.fill?'Fill screen · edges cropped':'Original framing')
}
function credits(i){
 if(!cat[i].sample)return ''
 const source=cat[i].sample==='s'?'www.sintel.org':'www.bigbuckbunny.org'
 return '<small class="source">Trailer excerpts · © Blender Foundation · '+source+' · <a href="https://creativecommons.org/licenses/by/3.0/" target="_blank" rel="noopener">CC BY 3.0</a> · Split and resized for playback.</small>'
}
function captions(){
 const v=$('video')
 if(v&&!v.textTracks.length)return settings()
 s.cc=!s.cc;save()
 if(v)v.textTracks[0].mode=s.cc?'showing':'disabled'
 paint();say(s.cc?'Captions on':'Captions off')
}
function paint(){
 let {i,e,t,d}=active
 $('#seek').max=d;$('#seek').value=t
 $('#time').textContent=stamp(t)+' / '+stamp(d)
 let lines=[cat[i].name+' · '+e,cat[i].plot,'“You knew all along?”','“I wanted you to hear it from me.”','“Then tell me the truth.”']
 $('#line').textContent=s.cc&&!$('video')?lines[Math.min(4,Math.floor(t/4))]:''
}
function seekTo(t){active.finished=false;active.t=Math.min(active.d,Math.max(t,0));if($('video'))$('video').currentTime=active.t;paint();wake()}
function stepEpisode(delta){
 const {i,e}=active
 if(e+delta<1||e+delta>cat[i].count)return say(delta>0?'Last episode':'First episode')
 watch(i,e+delta)
}
function drawer(){
 const {i,e}=active
 modal(cat[i].name,'<small>Episode '+e+' of '+cat[i].count+' · '+cat[i].free+' free</small>'+episodes(i,e)+summary(i)+credits(i))
 dlg.className='drawer'
}
function settings(){
 const id=key(active.i,active.e)
 const options=variants[id]||{}
 modal('Playback settings',credits(active.i)+pref('autoplay','Autoplay unlocked episodes')+
 '<label>Speed<select onchange="s.speed=+this.value;save();$(\'.rate\').textContent=s.speed+\'×\'">'+[.75,1,1.25,1.5,2].map(x=>'<option '+(s.speed===x?'selected':'')+' value="'+x+'">'+x+'×</option>').join('')+'</select></label>'+
 (Object.keys(options).length?'<label>Quality<select onchange="switchTrack(this.value)">'+Object.keys(options).map(x=>'<option '+(options[x]===media[id]?'selected':'')+'>'+x+'</option>').join('')+'</select></label>':'')+
 '<label>Load a local video or several resolutions<input type="file" multiple accept="video/*" onchange="localClip(this)"></label>'+
 (media[id]?'<label>Load WebVTT captions<input type="file" accept=".vtt" onchange="loadText(this)"></label>':'')+
 '<small>Files stay on this device until reload. Quality choices reflect the files you load.</small>')
}
function localClip(input){
 const id=key(active.i,active.e)
 if(!input.files.length)return
 const options=variants[id]={}
 for(const [index,f] of Array.from(input.files).entries()){
  const match=f.name.match(/(360|480|540|720|1080|1440|2160)p?/i)
  const label=match?match[1]+'p':'Source '+(index+1)
  options[label in options?label+' · '+(index+1):label]=URL.createObjectURL(f)
 }
 seekTo(0);switchTrack(Object.keys(options)[0])
}
function switchTrack(label){const id=key(active.i,active.e);media[id]=variants[id][label];render()}
function loadText(input){if(input.files[0]){tracks[key(active.i,active.e)]=URL.createObjectURL(input.files[0]);s.cc=true;render()}}

function details(i){let c=cat[i],h=s.history[i];modal(c.name,`<img class="cover" style="object-position:${i?'50':'75'}% 30%" src="${c.img}" alt="">${meta(i)}<p>${esc(c.plot)}</p><div class="actions">${B(h&&!h.done?'Resume E'+resumeEpisode(i):'Watch now','watch('+i+')','primary solid','Play')+B(flag(i,'saved'),'toggle('+i+')','btn saved'+i)+X('Share2','share('+i+')','Share')}</div>${summary(i)}<h3>Episodes</h3>${episodes(i)}${credits(i)}`)}
function summary(i){let c=cat[i];if(c.clips)return '<div class="panel">All episodes are free</div>';let left=Array.from({length:c.count},(_,j)=>j+1).filter(e=>!openEp(i,e)).length,h=s.history[i],mins=Math.ceil((c.count-(h?.e||1)+1-(h?.t||0)/(h?.duration||20))/3);return `<div class="panel"><b>Finish this story</b><p>${c.sample?Math.ceil(remaining(i))+'s':Math.max(0,mins)+' min'} left · ${c.free} free episode${c.free===1?"":"s"}</p><small>${left?left+' locked'+(s.offers[1]?' · '+left*s.price+' coins':'')+(s.offers[2]?' · $2.99 series pass':''):'All episodes unlocked'}</small></div>`}
async function copyLink(){try{await navigator.clipboard.writeText($('#link').value);say('Link copied')}catch{$('#link').select();say('Copy the selected link')}}
function end(final=false){if(active.finished)return;active.finished=true;pause(true);persist();let {i,e}=active;if(e===cat[i].count||final){let rec=all().find(j=>j!==i&&cat[i].sample&&cat[j].sample)??all().find(j=>j!==i&&cat[j].genre===cat[i].genre)??all().find(j=>j!==i);modal('Series complete',credits(i)+(rec!==undefined?item('Up next · '+cat[rec].name,'Play','watch('+rec+')'):'')+B('Replay',"dlg.close();seekTo(0);pause(false)") +B('Share','share('+i+')')+B('Find another story',"browse('All')",'primary'));return}
if(!openEp(i,e+1))return lock(i,e+1)
modal('Episode complete',B('Next episode','stepEpisode(1)','primary','Play')+'<small id="countdown"></small>'+B('Stop watching','exitPlayer()'))
if(s.autoplay){let count=3,el=$('#countdown');el.textContent='Playing in 3…';let id=setInterval(()=>{if(!dlg.open||!el.isConnected)return clearInterval(id);if(document.hidden)return;if(--count===0){clearInterval(id);stepEpisode(1)}else el.textContent='Playing in '+count+'…'},1000)}}
function rewards(){let claimed=s.claim===today();return `<div class="profile stack wide"><h1>Rewards</h1><div class="panel between"><h2 class="gold">${balance()}</h2>${B('Wallet','wallet()','btn','Coins')}</div><div class="panel stack"><h2>Daily check-in</h2><p>Collect bonus coins every day. Resets at midnight UTC.</p><div class="tabs">${[10,10,15,15,20,20,30].map((x,j)=>'<div class="tab '+(j<(s.streak||0)?'on':'')+'">Day '+(j+1)+' · +'+x+'</div>').join('')}</div>${claimed?'<b>Claimed today</b>':B('Claim daily reward','claim()','primary','Gift')}</div>${B('Explore dramas',"browse('All')")}</div>`}
function claim(){if(s.claim===today())return;s.streak=s.claim===new Date(Date.now()-86400000).toISOString().slice(0,10)?(s.streak||0)%7:0;let n=[10,10,15,15,20,20,30][s.streak++];s.bonus+=n;s.claim=today();s.ledger.unshift('Check-in · +'+n);save();render();say('+'+n+' coins')}

function episodePanel(i,e){
 const c=cat[i]
 return `<aside class="episodePanel">
 <button class="mut" onclick="exitPlayer()">${I('ArrowLeft')} Back to browsing</button>
 <small>EPISODE ${e} OF ${c.count}</small>
 <h2>${esc(c.name)}</h2>
 <p>${esc(c.plot)}</p>
 <div class="tabs">${[c.genre,castTags[i],arcs[i]].filter(Boolean).map(t=>'<span>'+esc(t)+'</span>').join('')}</div>
 <div class="between engagement">
 ${B(flag(i,'liked'),"toggle("+i+",'liked')",'liked'+i)}
 ${B(flag(i,'saved'),'toggle('+i+')','saved'+i)}
 ${B('Share','share('+i+')','','Share2')}</div>
 <div class="between"><h3>Episodes</h3><small>${c.free} free</small></div>
 ${episodes(i,e)}
 ${summary(i)}
 ${credits(i)}
 </aside>`
}


const funds=()=>s.coins+s.bonus
function lock(i,e){
 if(!valid(i,e))return
 if(guest){
  const play=encodeURIComponent(i+'/'+e)
  modal('Unlock episode '+e,`<p>${esc(cat[i].name)}</p>
  <p>Create an account to keep watching. You’ll get 30 free test coins. This episode costs ${priceText(s.price)}.</p>
  <small>No payment needed. You’ll confirm before spending coins.</small>
  ${B('Create free account',"location.assign('/login?join=1&play="+play+"')",'primary')}
  ${B('Already registered? Sign in',"location.assign('/login?play="+play+"')")}
  ${B('Watch episode 1 again','watch('+i+',1)','mut','Play')}`)
  dlg.className='unlock'
  return
 }
 modal('Unlock episode '+e,`<p>${esc(cat[i].name)} · ${balance()} available</p>
 <small>Test coins only. No real charges.</small>
 ${B('Unlock for '+priceText(s.price),'reviewSpend('+i+','+e+')','primary','LockKeyhole')}`)
 dlg.className='unlock'
}
async function spend(i,e){
 const clip=cat[i].sample+e
 const button=dlg.querySelector('.primary')
 if(button.disabled)return
 button.disabled=true
 try{
  const response=await fetch('/unlock/'+clip,{method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content}})
  if([401,419].includes(response.status))return location.reload()
  if(!response.ok)throw new Error('Could not confirm unlock. Refresh and retry.')
  const result=await response.json()
  s.coins=result.coins
  if(!openEp(i,e))s.grants.push(key(i,e))
  if(button.isConnected && dlg.open)grant(i,e)
 }catch(err){say('Could not confirm unlock. Refresh and retry.')}
 finally{button.disabled=false}
}
function grant(i,e){
 if(!valid(i,e))return say('Title unavailable')
 if(!openEp(i,e))s.grants.push(key(i,e))
 save()
 if(active?.blocked&&active.i===i&&active.e===e){render();return}
 watch(i,e)
}
function reviewSpend(i,e){
 if(funds()<s.price)return say('Insufficient coins')
 modal('Confirm episode unlock',`<p>${esc(cat[i].name)} · Episode ${e}</p>
 <div class="panel stack"><div class="between">Balance <b>${balance()}</b></div>
 <div class="between">Episode price <b>−${s.price}</b></div>
 <div class="between">After unlock <b>${priceText(funds()-s.price)}</b></div></div>
 <small>No automatic spending on the next episode.</small>
 ${B('Spend '+priceText(s.price)+' and play','spend('+i+','+e+','+s.price+')','primary','Play')+B('Back to options','lock('+i+','+e+')')}`)
}
