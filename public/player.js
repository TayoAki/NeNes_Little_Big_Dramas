let clock,active=null,paused=false,previous='Home',hideTimer
const key=(i,e)=>i+':'+e
const openEp=(i,e)=>e<=cat[i].free||s.grants.includes(key(i,e))
const valid=(i,e)=>all().includes(i)&&Number.isInteger(e)&&e>=1&&e<=cat[i].count
const position=(i,e)=>s.positions?.[key(i,e)]||(s.history[i]?.e===e?s.history[i]:null)
const stamp=t=>Math.floor(t/60)+':'+String(Math.floor(t%60)).padStart(2,'0')
const priceText=n=>n+' coin'+(n===1?'':'s')
function episodes(i,current=s.history[i]?.e,group=Math.floor(((current||1)-1)/30)){
 const c=cat[i],count=Math.ceil(c.count/30),start=group*30+1
 const pages=Array.from({length:count},(_,j)=>B((j*30+1)+'–'+Math.min(c.count,(j+1)*30),'rangePage(this,'+i+','+(current||0)+','+j+')','tab '+(group===j?'on':''))).join('')
 const keys=Array.from({length:Math.min(c.count-start+1,30)},(_,j)=>{
  const e=start+j,pos=position(i,e),locked=!openEp(i,e),seen=pos?.watched
  const state=locked?'Locked':seen?'Watched':e<=c.free?'Free':'Unlocked'
  return B(e,'watch('+i+','+e+')',current===e?'primary':'btn '+(locked?'locked':'available'),locked?'LockKeyhole':seen?'Check':'','Episode '+e+' · '+state+(current===e?' · Current':''))
 }).join('')
 return `<div class="episodeBlock">${count>1?'<div class="tabs">'+pages+'</div>':''}<div class="episodes">${keys}</div></div>`
}
function rangePage(el,i,e,j){el.closest('.episodeBlock').outerHTML=episodes(i,e,j)}
function share(i){
 const episode=active?.i===i?active.e:null
 const url=(viewer.shareUrl && viewer.shareUrl.replace(/\/+$/, '')+'/' || location.origin+'/')+(episode?'#play/'+i+'/'+episode:'#series/'+i)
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
// Only count the browser's played ranges. A seek changes the cursor, not coverage.
function rangesSince(video,view){
 const ranges=[]
 for(let j=0;j<video.played.length;j++){
  let start=Math.round(video.played.start(j)*1000)
  const end=Math.min(Math.round(view.d*1000),Math.round(video.played.end(j)*1000))
  for(const [a,b] of view.sent||[]){
   if(b<=start || a>=end)continue
   if(a>start)ranges.push([start,a])
   start=Math.max(start,b)
  }
  while(start<end){
   const to=Math.min(start+30000,end)
   ranges.push([start,to]);start=to
  }
 }
 return ranges.slice(0,32)
}
// Stagger periodic checkpoints. Pauses, exits and episode ends still save immediately.
function checkpointDelay(){return 30000+Math.random()*15000}
async function sendCheckpoint(payload,current){
 const request={method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':$('meta[name=csrf-token]').content},body:JSON.stringify(payload),keepalive:true}
 for(let attempt=0;attempt<3;attempt++){
  if(!current())throw Error('Superseded checkpoint')
  let response
  try{response=await fetch('/viewing',request)}catch{}
  if(response?.ok)return response.json()
  if(response && ![408,429,500,502,503,504].includes(response.status))break
  if(attempt===2||document.hidden)break
  const retry=Number(response?.headers.get('Retry-After'))||0
  if(retry>30)break
  await new Promise(resolve=>setTimeout(resolve,retry*1000+500*(2**attempt)*(1+Math.random())))
 }
 throw Error('Progress sync interrupted')
}
function persist(){
 if(!active||active.blocked||!active.loaded)return
 const v=$('video'), view=active
 if(!v||!Number.isFinite(v.duration)||v.duration<=0)return
 if(!active.finished)active.t=v.currentTime
 const {i,e,t,d}=active
 const ranges=rangesSince(v,view)
 const cursor=Math.round(Math.min(t,d)*1000)
 if(!ranges.length && (view.cursor===cursor||view.cursor==null))return
 view.cursor=cursor
 const previous=position(i,e)
 const watched=!!previous?.watched
 const h={e,t,asset:cat[i].clips?.[e-1]?.id,duration:d,watched,at:Date.now()}
 if(guest){
  h.coverage=mergeRanges([...(previous?.coverage||[]),...ranges]).slice(-256)
  h.watched ||= h.coverage.reduce((n,[a,b])=>n+b-a,0)>=d*900
 }
 s.positions[key(i,e)]=h;s.history[i]=h
 const complete=()=>Array.from({length:cat[i].count},(_,j)=>s.positions[key(i,j+1)]?.watched).every(Boolean)
 h.done=complete();save()
 const sent=view.sent??=[]
 sent.push(...ranges)
 const payload={clip:clipId(i,e),duration:Math.round(d*1000),cursor,ranges}
 const current=()=>s.positions[key(i,e)]===h
 sendCheckpoint(payload,current)
 .then(result=>{
  view.sent=mergeRanges(view.sent)
  if(result.completed&&s.positions[key(i,e)]){
   s.positions[key(i,e)].watched=true
   if(s.history[i])s.history[i].done=complete()
   save()
  }
 }).catch(()=>{
  view.sent=[];view.cursor=null
  if(!current())return
  if(!guest&&!view.warned){view.warned=true;say('Progress saved locally. Sync interrupted.')}
 })
}
function mergeRanges(ranges){
 const merged=[]
 for(const [start,end] of [...ranges].sort((a,b)=>a[0]-b[0])){
  const last=merged.at(-1)
  if(last && last[1]>=start)last[1]=Math.max(last[1],end)
  else merged.push([start,end])
 }
 return merged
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
 const c=cat[i],blocked=!openEp(i,e),h=position(i,e)
 const url=blocked?null:(c.clips?'/media/'+c.clips[e-1].id:'samples/'+c.sample+e+'.mp4')
 const poster=c.img
 active={i,e,t:h&&h.t<h.duration-.25?h.t:0,d:url?(c.sample?c.durations[e-1]:h?.duration||20):20,blocked,loaded:!url,finished:false}
 if(!url&&active.t>=20)active.t=0
 paused=blocked||!!url
 const artwork=`<img src="${c.img}" style="object-position:${i?50:74}% 35%" alt="">`
 const top=`<div class="filmTop row">${X('ArrowLeft','exitPlayer()','Back')}<div class="grow"><b>${esc(c.name)}</b><br><small>Episode ${e} of ${c.count} ${c.clips?'· '+esc(c.clips[e-1].label):teaser(c)?'· Teaser':c.preview?'· Story preview':'· Trailer clip'}</small></div>${blocked?'':X('Settings2','settings()','Playback settings')}</div>`
 const lockView=early?`<div class="lockedView stack"><h2>Coming soon</h2>${B('Get '+launchCoins+' free coins at launch','earlyAccess('+i+')','primary')+B('Keep exploring','browse()','btn')}</div>`:`<div class="lockedView stack"><h2>${I('LockKeyhole')} Episode ${e}</h2><p>Unlock for ${priceText(s.price)} · Test coins only</p>${B('Unlock episode','lock('+i+','+e+')','primary')+B('Choose another episode','drawer()','btn','LayoutGrid')}</div>`
 const nav=`<div class="side stack">${X('ChevronUp','stepEpisode(-1)','Previous episode')+X('ChevronDown','stepEpisode(1)','Next episode')+B(flag(i,'liked'),"toggle("+i+",'liked')",'liked'+i)+B(flag(i,'saved'),'toggle('+i+')','saved'+i)+X('Share2','share('+i+')','Share episode')}</div>`
 const ctrl=`<button class="tap" aria-label="Toggle playback" onclick="pause(!paused)"></button>${nav}<div class="controls">
 <input aria-label="Seek" type="range" min="0" max="20" step=".1" id="seek" oninput="seekTo(+this.value)">
 <div class="row"><button id="pause" aria-label="Play or pause" onclick="pause(!paused)">${I('Pause')}</button>
 ${X('RotateCcw','seekTo(active.t-10)','Rewind 10 seconds','')}<small id="time" class="grow"></small>
 ${B(s.speed+'×','settings()','rate')+X('Maximize','fitVideo()','Change video framing','framing')+(url?X(s.muted?'VolumeX':'Volume2','mute(this)','Toggle audio','audio'):'')+X('Maximize','expandStage()','Toggle full screen','expand')}</div>
 ${B('Episodes · '+e+' / '+c.count,'drawer()','mobile wide episodeLink','LayoutGrid')+B('•••','playerActions()','mobile moreActions','','More actions')}</div><p id="line"></p><span class="waiting" role="status"></span>${B('Tap for sound','mute()','soundHint','VolumeX')}`
 app.innerHTML=header('')+`<main class="cinema ${!blocked?'withFilm':''}"><img class="backdrop" src="${poster}" alt=""><div class="screen">${url?'<video playsinline preload="metadata" poster="'+poster+'"></video>':artwork}${top}${blocked?lockView:ctrl}</div>${episodePanel(i,e)}</main>`
 if(blocked){lock(i,e);return}
 const v=$('video'),frame=$('.screen')
 if(v){
  const view=active
  v.muted=!!s.muted
  frame.classList.toggle('fillVideo',s.fill??false)
  audioState(v)
  $('.waiting').textContent='Loading video…'
  v.onvolumechange=()=>{if(active===view)audioState(v)}
  const episode=c.clips?.[e-1]
  for(const language of trackLanguages(c,e)){
   const track=document.createElement('track')
   track.kind='subtitles';track.srclang=track.label=language
   track.src=c.sample?'/samples/'+c.sample+e+'.vtt':'/captions/'+episode.id+'/'+language+'.vtt'
   v.append(track)
  }
  v.onloadedmetadata=()=>{
   if(v!==$('video')||active!==view)return
   active.loaded=true;active.d=Number.isFinite(v.duration)?v.duration:active.d
   v.currentTime=Math.min(active.t,active.d);v.playbackRate=s.speed
   selectTrack(v)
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
  if(c.clips?.[e-1].stream_state==='ready'){
   attachStream(v,c.clips[e-1].id,()=>v.onerror(),instance=>{view.hls=instance;instance.on(Hls.Events.MANIFEST_PARSED,()=>applyQuality(instance))})
  }else v.src=url
 }
 let y
 frame.onpointermove=wake
 frame.onfocusin=wake
 frame.ontouchstart=ev=>{y=ev.touches[0].clientY;wake()}
 frame.ontouchend=ev=>{let dy=y-ev.changedTouches[0].clientY;if(Math.abs(dy)>80&&ev.target.tagName!=='INPUT'){if(ev.cancelable)ev.preventDefault();stepEpisode(Math.sign(dy))}}
 paint();wake()
 let nextSave=Date.now()+(e===1?1500+Math.random()*1000:checkpointDelay())
 clock=setInterval(()=>{
  if(dlg.open||paused)return
  active.t=v?v.currentTime:Math.min(active.d,active.t+.25*s.speed)
  paint()
  if(!active.finished&&(v?v.ended:active.t>=active.d))end()
  else if(Date.now()>=nextSave){persist();nextSave=Date.now()+checkpointDelay()}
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
 if(cat[i].preview)return '<small class="source">Fictional story preview · AI artwork with original text and music</small>'
 return ''
}
function selectTrack(video){
 const tracks=Array.from(video.textTracks).filter(t=>t.kind==='subtitles')
 const selected=s.language==='off'||(s.language==='auto'&&cat[active.i].sample==='w')?null:tracks.find(t=>t.language===s.language)||tracks[0]
 for(const track of tracks)track.mode=track===selected?'showing':'disabled'
}
function applyQuality(hls){
 if(!hls?.levels.length)return
 const levels=hls.levels
 const lowest=levels.reduce((idx,x,i)=>x.bitrate<levels[idx].bitrate?i:idx,0)
 hls.autoLevelCapping=s.quality==='saver'?lowest:-1
 hls.nextLevel=s.quality==='saver'?lowest:levels.findIndex(x=>String(x.height)===s.quality)
}
function chooseQuality(value){s.quality=value;save();applyQuality(active.hls)}
function chooseLanguage(value){s.language=value;save();selectTrack($('video'))}
function paint(){
 let {i,e,t,d}=active
 $('#seek').max=d;$('#seek').value=t
 $('#time').textContent=stamp(t)+' / '+stamp(d)

}
function seekTo(t){active.finished=false;active.t=Math.min(active.d,Math.max(t,0));if($('video'))$('video').currentTime=active.t;paint();wake()}
function stepEpisode(delta){
 const {i,e}=active
 if(e+delta<1||e+delta>cat[i].count)return say(delta>0?'Last episode':'First episode')
 watch(i,e+delta)
}
function playerActions(){
 const {i,e}=active
 modal(cat[i].name+' · Episode '+e,
  B(flag(i,'liked'),"toggle("+i+",'liked')",'btn liked'+i)+
  B(flag(i,'saved'),'toggle('+i+')','btn saved'+i)+
  B('Share episode','share('+i+')','btn','Share2'))
}
function drawer(){
 const {i,e}=active
 modal(cat[i].name,'<small>Episode '+e+' of '+cat[i].count+' · '+cat[i].free+' free</small>'+episodes(i,e)+summary(i)+credits(i))
 dlg.className='drawer'
}
function trackLanguages(c,e){return c.sample==='w'?['en']:c.clips?.[e-1]?.languages||[]}
function settings(){
 const {i,e,hls}=active
 const episode=cat[i].clips?.[e-1]
 const languages=trackLanguages(cat[i],e)
 const heights=[...new Set((hls?.levels||[]).map(x=>x.height).filter(Boolean))]
 const choice=(value,label,current)=>'<option value="'+esc(value)+'" '+(current===value?'selected':'')+'>'+esc(label)+'</option>'
 const quality=heights.length?'<label>Video quality<select onchange="chooseQuality(this.value)">'+choice('auto','Auto',s.quality)+choice('saver','Data saver',s.quality)+heights.map(n=>choice(String(n),n+'p',s.quality)).join('')+'</select></label>':
 '<small>'+(episode?.stream_state==='ready'?'Quality adjusts automatically in this player.':'Original video · single quality')+'</small>'
 const captions=languages.length?'<label>Subtitles<select onchange="chooseLanguage(this.value)">'+choice('off','Off',s.language)+choice('auto','Default',languages.includes(s.language)?s.language:s.language==='off'?'off':'auto')+languages.map(x=>choice(x,x,s.language)).join('')+'</select></label>':'<small>No subtitles for this episode.</small>'
 modal('Playback settings',quality+captions+pref('autoplay','Autoplay unlocked episodes')+
 '<label>Speed<select onchange="changeSpeed(this.value)">'+[.75,1,1.25,1.5,2].map(x=>choice(x,x+'×',s.speed)).join('')+'</select></label>'+credits(i))
}
function changeSpeed(value){s.speed=Number(value);save();$('.rate').textContent=s.speed+'×'}

function details(i){
 const c=cat[i],h=s.history[i],e=resumeEpisode(i),locked=!openEp(i,e)
 const cover=teaser(c)?'<div class="artCover">'+art(c)+'</div>':'<img class="cover" src="'+esc(c.img)+'" alt="">'
 const label=locked?(early?'Join early':'Unlock episode '+e):h&&!h.done?'Resume episode '+e:teaser(c)?'Play teaser':h?.done?'Watch again':guest?'Watch free':'Watch now'
 const description=teaser(c)?'Free illustrated teaser · '+lengthText(c.durations[0]):episodesText(c)+(c.sample?' · Illustrated story':'')
 const choices=c.sample==='w'?c.durations.map((dur,j)=>{
  const ep=j+1,pos=position(i,ep),available=openEp(i,ep)
  const status=available?(pos?.watched?'Watched':ep<=c.free?'Free':'Unlocked'):early?'Coming soon':priceText(s.price)+' · Test credits'
  return B('<span>Episode '+ep+' · '+lengthText(dur)+'</span><small>'+status+'</small>','watch('+i+','+ep+')','episodeChoice',available?'CirclePlay':'LockKeyhole')
 }).join(''):episodes(i)
 modal(c.name,`${cover}<div class="showFacts">${esc(c.genre)} · ${description}</div>
 <p>${esc(c.plot)}</p>
 <div class="actions">${B(label,'watch('+i+')','primary',locked?'LockKeyhole':'Play')+listAction(i)+X('Share2','share('+i+')','Share')}</div>
 ${teaser(c)?'':(c.sample?'':summary(i))+'<h3>Episodes</h3><div class="choices">'+choices+'</div>'}
 ${early?B('Get '+launchCoins+' free coins at launch','earlyAccess('+i+')','launchOffer'):''}
 ${credits(i)}`)
 dlg.className='showDetails'
}
function summary(i){
 if(early)return B('Get '+launchCoins+' free coins at launch','earlyAccess('+i+')','launchOffer')
 const c=cat[i],left=Array.from({length:c.count},(_,j)=>j+1).filter(e=>!openEp(i,e)).length
 return `<div class="panel"><b>Finish this story</b><p>${c.sample?Math.ceil(remaining(i))+'s left · ':''}${c.free} free episode${c.free===1?'':'s'}</p><small>${left?left+' locked · '+priceText(left*s.price)+' total':c.count===c.free?'All episodes are free':'All episodes unlocked'}</small></div>`
}
async function copyLink(){try{await navigator.clipboard.writeText($('#link').value);say('Link copied')}catch{$('#link').select();say('Copy the selected link')}}
function end(final=false){if(active.finished)return;active.finished=true;pause(true);persist();let {i,e}=active;if(early&&(e===cat[i].count||final))return earlyAccess(i);if(e===cat[i].count||final){let rec=all().find(j=>j!==i&&cat[i].sample&&cat[j].sample)??all().find(j=>j!==i&&cat[j].genre===cat[i].genre)??all().find(j=>j!==i);modal(teaser(cat[i])?'Teaser complete':'Series complete',credits(i)+(rec!==undefined?item('Up next · '+cat[rec].name,'Play','watch('+rec+')'):'')+B('Replay',"dlg.close();seekTo(0);pause(false)") +B('Share','share('+i+')')+B('Find another story',"browse('All')",'primary'));return}
if(!openEp(i,e+1))return lock(i,e+1)
modal('Episode complete',B('Next episode','stepEpisode(1)','primary','Play')+'<small id="countdown"></small>'+B('Stop watching','exitPlayer()'))
if(s.autoplay){let count=3,el=$('#countdown');el.textContent='Playing in 3…';let id=setInterval(()=>{if(!dlg.open||!el.isConnected)return clearInterval(id);if(document.hidden)return;if(--count===0){clearInterval(id);stepEpisode(1)}else el.textContent='Playing in '+count+'…'},1000)}}
function episodePanel(i,e){
 const c=cat[i]
 return `<aside class="episodePanel">
 <button class="mut" onclick="exitPlayer()">${I('ArrowLeft')} Back to browsing</button>
 <small>EPISODE ${e} OF ${c.count}</small>
 <h2>${esc(c.name)}</h2>
 <p>${esc(c.plot)}</p>
 <div class="tabs">${[c.genre,c.rating==='18+'?'18+':''].filter(Boolean).map(t=>'<span>'+esc(t)+'</span>').join('')}</div>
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
 if(early)return earlyAccess(i)
 if(guest){
  const play=encodeURIComponent(i+'/'+e)
  modal('Unlock episode '+e,`<p>${esc(cat[i].name)}</p>
  <p>Get 30 free test coins when you join. This episode costs ${priceText(s.price)}.</p>
  <small>No payment needed. You’ll confirm before spending coins.</small>
  ${B('Create free account',"location.assign('/login?join=1&play="+play+"')",'primary')}
  ${B('Sign in',"location.assign('/login?play="+play+"')")}
  ${B('Replay episode 1','watch('+i+',1)','mut','Play')}`)
  dlg.className='unlock'
  return
 }
 modal('Unlock episode '+e,`<p>${esc(cat[i].name)} · ${balance()} available</p>
 <small>Test coins only. No real charges.</small>
 ${B('Review unlock · '+priceText(s.price),'reviewSpend('+i+','+e+')','primary','LockKeyhole')}`)
 dlg.className='unlock'
}
async function spend(i,e){
 const clip=clipId(i,e)
 const button=dlg.querySelector('.primary')
 if(button.disabled)return
 button.disabled=true
 try{
  const response=await fetch('/unlock/'+clip,{method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content}})
  if([401,419].includes(response.status))return location.reload()
  if(response.status===409)return say('Insufficient coins')
  if(response.status===404)return say('Episode unavailable. Refresh the catalog.')
  if(!response.ok)throw new Error('Could not confirm unlock. Refresh and retry.')
  const result=await response.json()
  s.coins=result.coins
  if(!openEp(i,e))s.grants.push(key(i,e))
  if(button.isConnected && dlg.open){grant(i,e);say('Unlocked · '+balance()+' left')}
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
