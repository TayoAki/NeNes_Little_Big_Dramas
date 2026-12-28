const $=s=>document.querySelector(s), app=$('#app'),dlg=$('dialog'),toast=$('#toast')
const esc=s=>String(s??'').replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;').replaceAll('"','&quot;').replaceAll("'",'&#39;')
const I=n=>n?`<svg aria-hidden="true" viewBox="0 0 24 24">${icons[n]||''}</svg>`:''
const B=(label,act,cl='btn',icon='',title='')=>`<button type="button" class="${cl}" onclick="${act}" ${title?'aria-label="'+esc(title)+'" title="'+esc(title)+'"':''}>${I(icon)}${label}</button>`
const X=(icon,act,title,cl='icon')=>B('',act,cl,icon,title)
// Keep The Plus One at 15 so existing links, saves and history remain valid.
const seed=()=>({catalog:new Array(15),saved:[],liked:[],history:{},positions:{},grants:[],autoplay:true,language:'auto',quality:'auto',speed:1})
const guest=viewer.id==null
const storageKey='nenes-viewer-'+(viewer.id??'guest')
function readPreferences(key){
 try{
  const value=JSON.parse(localStorage.getItem(key))
  return value && typeof value==='object' ? value : {}
 }catch{return {}}
}
const local=readPreferences(storageKey)
let s=seed(), hero=0,filter='All',lib='Continue watching',q='',timer,sort='Featured'
const preferences=['positions','history','saved','liked','speed','muted','fill','autoplay','language','quality']
for(const k of preferences) if(k in local)s[k]=local[k]
Object.assign(s,{coins:viewer.coins,bonus:0,price:viewer.price})

function save(){
 try{
  localStorage.setItem(storageKey,JSON.stringify(Object.fromEntries(preferences.map(k=>[k,s[k]]))))
  return true
 }catch{return false}
}
const cat=s.catalog,all=()=>cat.map((_,i)=>i).filter(i=>cat[i].status==='Published'&&(!cat[i].expiry||cat[i].expiry>=today())),today=()=>new Date().toISOString().slice(0,10)
// Transfer only viewing data, once, after the viewer opts in.
if(!guest && viewer.importGuest){
 const previous=readPreferences('nenes-viewer-guest')
 for(const field of ['saved','liked']){
  if(Array.isArray(previous[field]))s[field]=[...new Set([...s[field],...previous[field].filter(Number.isInteger)])]
 }
 for(const field of ['history','positions']){
  s[field]??={}
  for(const [id,entry] of Object.entries(previous[field]||{})){
   if(!/^\d+(:\d+)?$/.test(id) || !Number.isFinite(entry?.at))continue
   if(!s[field][id] || entry.at>s[field][id].at)s[field][id]=entry
  }
 }
 if(save()){
  try{localStorage.removeItem('nenes-viewer-guest')}catch{}
 }
}
const sampleCatalog=[]
const premiere=[
 ['w','The Plus One','Romance','The bride knew everyone. Except his wife.'],
 ['r','Reunion Rules','Mystery','Five friends. Six place settings. One promise to stay quiet.'],
 ['h','After Hours','Romance','A midnight text turns two sisters into suspects.'],
 ['t','The Last Toast','Drama','An inheritance, two sisters and a secret wedding.'],
 ['d','Double Life','Thriller','Her room key opens the wrong door.'],
 ['f','Family Money','Drama','Two sons are bidding for a company their mother no longer owns.'],
 ['c','Second Chances','Romance','Same beach. Same question. A different answer.']
]
for(const [sample,name,genre,plot] of premiere)sampleCatalog.push({sample,name,genre,plot,preview:true,img:sample==='w'?'/brand/wedding.webp':'/brand/'+sample+'1.webp',durations:sample==='w'?[24,24]:[24]})
const sampleIds=sampleCatalog.map(entry=>{
 let i=cat.findIndex(x=>x?.sample===entry.sample)
 if(i<0)i=cat.push({...entry,count:entry.durations.length,free:1,status:'Published'})-1
 return i
})
for(const id of sampleIds) for(const clip of viewer.grants) {
 if(clip[0]===cat[id].sample)s.grants.push(id+':'+clip[1])
}
const creatorIds=[]
let nextCatalog=viewer.next, fetching=null
function registerShow(show){
 if(cat[100+Number(show.id)])return
 const id=100+Number(show.id)
 // Positions can be reused after an editor replaces the last episode.
 const latest=s.history[id]
 if(latest && (!latest.asset || latest.asset!==show.clips[latest.e-1]?.id))delete s.history[id]
 show.clips.forEach((clip,index)=>{
  const entry=id+':'+(index+1)
  if(s.positions?.[entry]?.asset!==clip.id && s.positions)delete s.positions[entry]
 })
 cat[id]={...show,status:'Published',free:show.free??1}
 show.clips.forEach((clip,j)=>{if(viewer.grants.includes('a'+clip.id))s.grants.push(id+':'+(j+1))})
 creatorIds.push(id)
}
viewer.shows.forEach(registerShow)
function clipId(i,e){return cat[i].sample?cat[i].sample+e:'a'+cat[i].clips[e-1].id}
function restoreHistory(initial){
if(!guest && Array.isArray(viewer.history)){
 const index=new Map()
 for(const i of all())for(let e=1;e<=cat[i].count;e++)index.set(clipId(i,e),[i,e])
 if(initial&&!viewer.importGuest){s.positions={};s.history={}}
 for(const row of viewer.history){
  if(!index.has(row.clip))continue
  const [i,e]=index.get(row.clip)
  const at=Date.parse(row.updated_at.replace(' ','T')+'Z')
  const h={e,t:row.cursor_ms/1000,duration:row.duration_ms/1000,asset:cat[i].clips?.[e-1]?.id,at,watched:!!row.completed_at}
  if(!(s.positions[i+':'+e]?.at>=at))s.positions[i+':'+e]=h
  if(!(s.history[i]?.at>=at))s.history[i]=h
 }
 for(const i of all())if(s.history[i])s.history[i].done=Array.from({length:cat[i].count},(_,j)=>s.positions[i+':'+(j+1)]?.watched).every(Boolean)
}
}
restoreHistory(true)
function moreButton(){return nextCatalog?B('More creator releases','loadReleases(false)','btn moreReleases'):''}
function loadReleases(full){
 if(!nextCatalog)return
 if(!fetching)fetching=(async()=>{
  const res=await fetch('/catalog?page='+nextCatalog,{headers:{Accept:'application/json'}})
  if(!res.ok)throw Error('catalog')
  const data=await res.json()
  data.shows.forEach(registerShow)
  for(const show of data.shows)if(!filters.includes(show.genre))filters.push(show.genre)
  nextCatalog=data.next
  restoreHistory(false)
 })().finally(()=>fetching=null)
 const hash=location.hash, y=window.scrollY
 return fetching.then(()=>{
  if(hash!==location.hash||active||dlg.open)return
  if(full&&nextCatalog)return loadReleases(true)
  const restoreQuery=document.activeElement?.id==='query'
  render()
  if(restoreQuery)document.querySelector('#query')?.focus()
  window.scrollTo(0,y)
 }).catch(()=>say('Could not load releases. Please retry.'))
}
const route=()=>location.hash.slice(1).split('/'),go=p=>{dlg.close();if(location.hash.replaceAll('%20',' ')==='#'+p)render();else location.hash=p}
function say(t){(dlg.open?dlg:document.body).append(toast);toast.textContent=t;toast.className='show';clearTimeout(timer);timer=setTimeout(()=>toast.className='',2600)}
function modal(title,html){dlg.className="";if(active)holdVideo();document.body.append(toast);dlg.innerHTML=`<div class="stack"><div class="between"><h2>${esc(title)}</h2>${X('X','dlg.close()','Close')}</div>${html}</div>`;if(!dlg.open)dlg.showModal();dlg.scrollTop=0}
dlg.onclick=e=>{if(e.target===dlg&&e.clientX<dlg.getBoundingClientRect().left||e.target===dlg&&e.clientX>dlg.getBoundingClientRect().right)dlg.close()}
const logo=()=>B('<span>Bonita</span>',"go('Home')",'logo','','Bonita home')
function header(page){
 const nav=[['Home','House'],['Explore','Compass'],['New Episodes','Clapperboard'],['Collections','LayoutGrid'],['My List','Bookmark']].map(([name,icon])=>
  `<a href="#${encodeURIComponent(name)}" aria-label="${name}" ${name===page?'aria-current="page"':''}>${I(icon)}${name==='New Episodes'?'New<span> Episodes</span>':name}</a>`).join('')
 const access=early?B('Join early','earlyAccess()','earlyLink'):guest?'<a class="worklink" href="/login">Sign in</a>':''
 const account=`<details class="account"><summary aria-label="Account menu">${I('User')}</summary><div class="accountSheet">
 <strong>${guest?'Guest on this device':balance()+' · Test balance'}</strong>
 ${guest?'<small>Your list and progress stay on this device.</small><a href="/login">Sign in</a>':''}
 <a href="#Profile">${guest?'Playback settings':'Profile & settings'}</a>
 ${viewer.role==='admin'?'<a href="/admin">Admin console</a>':viewer.role==='creator'?'<a href="/creator">Creator Studio</a>':''}
 ${guest?'':'<button form="logout">Sign out</button>'}</div></details>`
 return `<header>${logo()}<nav class="viewerNav" aria-label="Main">${nav}</nav><div class="bar">${X('Search','searchBox()','Search dramas')}${access}${account}</div></header>`
}
document.addEventListener('click',ev=>{
 const menu=$('.account[open]')
 if(menu&&(!menu.contains(ev.target)||ev.target.closest('a,button')))menu.open=false
})
document.addEventListener('keydown',ev=>{
 const menu=$('.account[open]')
 if(ev.key==='Escape'&&menu){menu.open=false;menu.querySelector('summary').focus()}
})
window.addEventListener('scroll',()=>document.querySelector('header')?.classList.toggle('scrolled',window.scrollY>32),{passive:true})

const balance=()=>s.coins+s.bonus+' coins',meta=i=>`<div class="meta">${esc(cat[i].genre)} <span>·</span> ${episodesText(cat[i])} <span>·</span> <b>${cat[i].preview?(teaser(cat[i])?'Illustrated teaser':'Illustrated story'):cat[i].free+' free'}</b></div>`
const mark=(i,k='saved')=>s[k].includes(i)
function toggle(i,k='saved'){s[k]=mark(i,k)?s[k].filter(x=>x!==i):[...s[k],i];save();document.querySelectorAll('.'+k+i).forEach(el=>{el.innerHTML=flag(i,k);el.setAttribute('aria-pressed',String(mark(i,k)))});say(mark(i,k)?k==='saved'?'Saved to My List':'Liked':'Removed')}
const flag=(i,k)=>k==='liked'?I('Heart')+(mark(i,k)?'Liked':'Like'):I(mark(i)?'Check':'Plus')+(mark(i)?'Saved':'My List')
function resumeEpisode(i){
 const h=s.history[i]
 if(!h||h.done)return 1
 return Math.min(cat[i].count,h.e+(h.t>=h.duration-.25||h.watched?1:0))
}
function listAction(i){
 return `<button type="button" class="btn saved${i}" onclick="toggle(${i})" aria-label="My List" aria-pressed="${mark(i)}">${flag(i)}</button>`
}
const teaser=c=>c.preview&&c.sample!=='w'
const lengthText=sec=>sec>=60?Math.ceil(sec/60)+' min':Math.ceil(sec)+'s'
const episodesText=c=>c.count+' episode'+(c.count===1?'':'s')
function progressFor(i){
 const e=resumeEpisode(i),c=cat[i],h=position(i,e)
 const duration=h?.duration||c.durations?.[e-1]||0
 const left=Math.max(0,duration-(h?.t||0))
 const label=c.clips?.[e-1]?.label
 return {e,pct:duration?Math.max(0,Math.min(100,(h?.t||0)/duration*100)):0,
  title:'Episode '+e+(label?' · '+esc(label):''),
  time:!openEp(i,e)?'Locked':left?lengthText(left)+' left':'Up next'}
}
const track=p=>`<span class="watchTrack"><span style="width:${p.pct}%"></span></span>`
function heroView(){
 const i=sampleIds[0],c=cat[i],p=progressFor(i),unfinished=historyIds().includes(i)
 const label=unfinished?(!openEp(i,p.e)?'Unlock episode '+p.e:p.pct?'Resume watching':'Watch episode '+p.e):s.history[i]?.done?'Watch again':'Watch free'
 return `<section class="hero premiere">
 <picture><img fetchpriority="high" src="/brand/wedding.webp" alt=""></picture>
 <div class="feature"><div class="eyebrow">${unfinished?'Continue watching':early?'Bonita · Coming soon':'Bonita spotlight'}</div>
 <h1><button onclick="details(${i})" aria-label="The Plus One series details">The <span>Plus One</span></button></h1>
 <p>${esc(c.plot)}</p>
 <div class="meta">Romance · 2 illustrated episodes · 24s each</div>
 ${unfinished?`<div class="heroResume">${p.title} · ${p.time}${track(p)}</div>`:''}
 <div class="actions">${B(label,'watch('+i+')','playpill solid',openEp(i,p.e)?'Play':'LockKeyhole')+B('More info','details('+i+')','btn','Info')+listAction(i)}</div>
 ${early?B('Get '+launchCoins+' free coins at launch →','earlyAccess('+i+')','launchOffer'):guest&&!unfinished?'<small class="startNote">Episode 1 is free. No sign-in needed.</small>':''}
 </div></section>`
}
const titles={r:'Reunion<br>Rules',h:'After Hours',t:'The Last<br>Toast',d:'Double Life',f:'Family<br>Money',c:'Second<br>Chances'}
function art(c){
 if(teaser(c))return `<span class="keyart key-${c.sample}" aria-hidden="true"><span class="still"></span><span class="lettering">${titles[c.sample]}</span></span>`
 return `<img loading="lazy" src="${esc(c.img)}" alt="">${c.sample==='w'?'<span class="storyTitle">The Plus One</span>':''}`
}
function badge(c){
 const age=(Date.parse(today())-Date.parse(c.published))/86400000
 return age>=0&&age<14?'New series':c.free?c.free+' free':'Locked'
}
function card(i,n=0,cont=false){
 const c=cat[i],p=progressFor(i)
 const label=cont?(openEp(i,p.e)?'Resume ':'Unlock '):'Play '
 const sub=cont?p.title+' · '+p.time:esc(c.genre)+' · '+(teaser(c)?lengthText(c.durations[0]):episodesText(c))
 return `<article class="card ${c.preview?'story':''} ${cont?'resumeCard':''}">
 <button class="playCard" aria-label="${label+esc(c.name)}" onclick="watch(${i})">
 <span class="poster">${art(c)}
 ${n?'<span class="rank">'+n+'</span>':''}
 ${!cont&&!c.preview?'<span class="tag">'+badge(c)+'</span>':''}
 <span class="quickPlay solid">${I(openEp(i,p.e)?'Play':'LockKeyhole')}</span>
 ${cont?track(p):'<span class="synopsis">'+esc(c.plot)+'</span>'}</span>
 </button>
 <div class="caption">${B('<strong>'+esc(c.name)+'</strong><small>'+sub+'</small>','details('+i+')','nameLink')+X('Info','details('+i+')','Details for '+c.name,'infoLink')}</div></article>`
}
const grid=(ids,cont=false)=>ids.length?'<div class="grid '+(cont?'resumeGrid':'')+'">'+ids.map(i=>card(i,0,cont)).join('')+'</div>':'<div class="panel center stack"><h3>Nothing here yet</h3>'+B('Browse all stories',"browse('All')",'primary')+'</div>'
const remaining=i=>Math.max(0,cat[i].durations.slice((s.history[i]?.e||1)-1).reduce((x,y)=>x+y,0)-(s.history[i]?.t||0))
function rail(title,ids,rank=false,cont=false,note=''){
 if(!ids.length)return ''
 return `<section class="section ${cont?'resumeShelf':''}"><div class="between"><div><h2>${esc(title)}</h2>${note?'<p class="shelfNote">'+esc(note)+'</p>':''}</div><div class="row">
 ${ids===teaserIds&&title==='Bonita Picks'?'<a class="seeAll" onclick="browse();return false" href="#Explore">See all '+I('ChevronRight')+'</a>':''}
 ${ids.length>(cont?3:4)?X('ChevronLeft','shiftShelf(this,-1)','Scroll left','desktop')+X('ChevronRight','shiftShelf(this,1)','Scroll right','desktop'):''}</div></div>
 <div class="rail">${ids.map((i,j)=>card(i,rank?j+1:0,cont)).join('')}</div></section>`
}
function shiftShelf(el,dir){
 const rail=el.closest('section').querySelector('.rail')
 rail.scrollBy({left:rail.clientWidth*.9*dir,behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'})
}
function resumeShelf(ids){
 if(ids.length!==1)return rail('Continue watching',ids,false,true)
 const i=ids[0],c=cat[i],p=progressFor(i)
 return `<section class="soloResume" aria-label="Continue watching">
 <button class="playCard" onclick="watch(${i})" aria-label="Resume ${esc(c.name)}"><span class="poster">${art(c)}<span class="quickPlay solid">${I(openEp(i,p.e)?'Play':'LockKeyhole')}</span>${track(p)}</span></button>
 <button class="resumeText" onclick="watch(${i})"><small>Continue watching</small><strong>${esc(c.name)}</strong><span>${p.title} · ${p.time}</span></button>
 <p>${esc(c.plot)}</p>${X('Info','details('+i+')','Details for '+c.name)}
 </section>`
}
const teaserIds=sampleIds.slice(1)
function picks(){
 return rail('Bonita Picks',teaserIds,false,false,'Free 24-second teasers')
}
function themed(title,pattern,ids=all()){
 return rail(title,ids.filter(i=>pattern.test(cat[i].genre+' '+cat[i].plot)),false,false,'Illustrated teasers and available episodes')
}
function recommendations(){
 const recent=Object.keys(s.history).map(Number).filter(i=>all().includes(i)&&
  (s.history[i].watched||s.history[i].t>=Math.min(10,s.history[i].duration/2))).sort((a,b)=>s.history[b].at-s.history[a].at)
 for(const i of recent){
  const similar=all().filter(j=>!s.history[j]&&cat[j].genre===cat[i].genre)
  if(similar.length)return rail('Because you watched '+cat[i].name,similar,false,false,'More '+cat[i].genre.toLowerCase()+' stories')
 }
 return ''
}
function home(){
 const unfinished=historyIds().filter(i=>i!==sampleIds[0])
 const trending=creatorIds.filter(i=>cat[i].trend).sort((a,b)=>cat[b].trend-cat[a].trend)
 const long=creatorIds.filter(i=>cat[i].count>=5)
 return heroView()+'<main class="page">'+resumeShelf(unfinished)+picks()+
 (trending.length>=3?rail('Trending Now',trending.slice(0,10),false,false,'Most viewed creator series this week'):'')+
 rail('New Episodes',creatorIds.slice(0,12),false,false,'Latest creator releases')+
 (creatorIds.length?themed('Love, Lies & Betrayal',/romance|betrayal|wedding|love/i,creatorIds):'')+
 recommendations()+rail('Bingeworthy Series',long,false,false,'Five episodes or more')+
 (creatorIds.length>12?rail('More creator releases',creatorIds.slice(12)):'')+moreButton()+
 '<a class="collectionLink" href="#Collections">Browse collections '+I('ChevronRight')+'</a></main>'
}
function collections(){
 const shown=new Set()
 function shelf(title,pattern){
  const ids=all().filter(i=>!shown.has(i)&&pattern.test(cat[i].genre+' '+cat[i].plot))
  ids.forEach(i=>shown.add(i))
  return rail(title,ids,false,false,ids.every(i=>teaser(cat[i]))?'Free illustrated teasers':'Available episodes and teasers')
 }
 return '<h1>Collections</h1><p>Big drama. Bigger secrets.</p>'+
 shelf('Love, Lies & Betrayal',/romance|betrayal|wedding|love/i)+
 shelf('Bonita After Dark',/thriller|mystery|midnight/i)+
 shelf('Family Fortunes',/family|inheritance|company/i)+
 shelf('More stories',/.*/)+moreButton()
}
function releases(){
 const i=sampleIds[0]
 return '<h1>New Episodes</h1>'+rail('Latest creator releases',creatorIds)+moreButton()+
 '<section class="releaseFeature"><img alt="" src="/brand/wedding.webp"><div><h2>The Plus One</h2><p>Two illustrated episodes · Start free</p><div class="episodeRows">'+
 cat[i].durations.map((d,j)=>B('<span>Episode '+(j+1)+' · '+lengthText(d)+'</span><small>'+(openEp(i,j+1)?'Watch':early?'Unlock at launch':'Unlock · '+priceText(s.price))+'</small>','watch('+i+','+(j+1)+')','listItem',openEp(i,j+1)?'Play':'LockKeyhole')).join('')+'</div></div></section>'
}
function browse(){filter='All';q='';sort='Featured';go('Explore')}
const tabs=(arr,val,fn)=>'<div class="tabs">'+arr.map((x,j)=>B(esc(x),fn+'('+j+')','tab '+(x===val?'on':''))).join('')+'</div>'
const filters=['All',...new Set(all().map(i=>cat[i].genre))],libs=['Continue watching','Saved','Liked','Unlocked','History']
function changeFilter(j){filter=filters[j];render()}
function changeLib(j){lib=libs[j];render()}
function filtered(){
 const ids=[...creatorIds,...sampleIds].filter(i=>[cat[i].name,cat[i].genre,cat[i].plot,cat[i].sample==='w'?'wedding marriage groom ceremony':''].join(' ').toLowerCase().includes(q.trim().toLowerCase())&&(filter==='All'||cat[i].genre===filter))
 if(sort==='A–Z')ids.sort((a,b)=>cat[a].name.localeCompare(cat[b].name))
 if(sort==='Fewest episodes')ids.sort((a,b)=>cat[a].count-cat[b].count)
 return ids
}
function results(){
 const ids=filtered()
 const episodes=ids.filter(i=>!teaser(cat[i])), upcoming=ids.filter(i=>teaser(cat[i]))
 return ids.length?(episodes.length?'<h2>Available episodes</h2>'+grid(episodes):'')+(upcoming.length?'<h2>Coming Soon</h2><p>Watch the free illustrated teasers.</p>'+grid(upcoming):''):'<div class="center stack"><h2>No matching dramas</h2>'+(q.trim()?'<p>Try a different title or genre for “'+esc(q.trim())+'”.</p>':'')+B('Clear filters','browse()','primary')+'</div>'
}
function searchBox(){browse();setTimeout(()=>$('#query')?.focus(),100)}
function explore(){
 return `<h1>Explore</h1><div class="row discovery">
 <input id="query" type="search" placeholder="Search stories" aria-label="Search dramas" value="${esc(q)}" oninput="q=this.value;if(nextCatalog&&q.trim())loadReleases(true);$('#results').innerHTML=results()">
 <select aria-label="Sort" onchange="sort=this.value;$('#results').innerHTML=results()">${['Featured','A–Z','Fewest episodes'].map(x=>'<option '+(sort===x?'selected':'')+'>'+x+'</option>').join('')}</select></div>
 ${tabs(filters,filter,'changeFilter')}<div id="results" aria-live="polite">${results()}</div>${moreButton()}`
}
function library(){let ids=[historyIds(),s.saved,s.liked,[...new Set([...s.grants.map(x=>+x.split(':')[0])])],Object.keys(s.history).map(Number)][libs.indexOf(lib)];return '<h1>My List</h1>'+(guest?'<p>Saved on this device. <a href="/login">Sign in</a> to sync viewing progress.</p>':'')+tabs(libs,lib,'changeLib')+(lib==='History'&&ids.length?B('Clear history',"confirmAction('Clear history?',clearHistory)"):'')+libraryCards(ids.filter(i=>all().includes(i)))}
function libraryCards(ids){
 if(!ids.length){
  const tips=['Start an episode to pick up where you left off.','Choose My List on a story to save it.','Choose Like in the player to collect favorites.','Episodes you unlock will appear here.','Your recent stories will appear here.']
  return '<div class="panel center stack"><p>'+tips[libs.indexOf(lib)]+'</p>'+B('Browse all stories','browse()','primary')+'</div>'
 }
 if(lib!=='Unlocked')return grid(ids,lib==='Continue watching')
 return ids.map(i=>'<section class="episodeRows"><h2>'+esc(cat[i].name)+'</h2>'+
  s.grants.filter(x=>x.startsWith(i+':')).map(x=>Number(x.split(':')[1])).filter(e=>valid(i,e)).sort((a,b)=>a-b)
   .map(e=>B('Episode '+e+' · Unlocked','watch('+i+','+e+')','listItem','Play')).join('')+'</section>').join('')
}
async function clearHistory(){
 if(!guest){
  try{if(!(await fetch('/viewing',{method:'DELETE',headers:{Accept:'application/json','X-CSRF-TOKEN':$('meta[name=csrf-token]').content}})).ok)throw Error()}
  catch{return say('Could not clear account history. Try again.')}
 }
 s.history={};s.positions={};save();dlg.close();render()}
function confirmAction(label,fn){modal(label,'<p>This clears your viewing list. Aggregate viewing statistics are retained.</p>'+B('Clear history','','primary')+B('Cancel','dlg.close()'));dlg.querySelector('.primary').onclick=fn}
function pref(key,label){return `<label class="between listItem"><span class="grow">${label}</span><input type="checkbox" ${s[key]?'checked':''} onchange="s['${key}']=this.checked;save()"></label>`}
function profile(){
 const workspace=viewer.role==='admin'?'<a href="/admin">Admin console</a>':viewer.role==='creator'?'<a href="/creator">Creator Studio</a>':''
 return `<div class="profile stack wide"><h1>Profile</h1>
 <section class="panel stack">${guest?'<p>Sign in to sync playback across devices.</p><a class="primary" href="/login">Sign in</a><a href="/login">Sign in</a>':'<p>Member #'+esc(viewer.id)+'</p><p>'+balance()+' · Test coins only</p>'+workspace+'<button form="logout" class="btn">Sign out</button>'}</section>
 <section class="panel stack"><h2>Playback</h2>${pref('autoplay','Autoplay unlocked episodes')}
 <p>18+ titles are ${viewer.adult?'visible':'hidden'} for this session. You can change this here at any time.</p>
 <button class="btn" form="audience">${viewer.adult?'Hide adult titles':'I am 18 or older · Show adult titles'}</button></section>
 <section class="panel stack"><h2>Viewing data</h2><p>Playback progress helps measure completion and next-day returns. Guest history stays on this device. Signed-in progress syncs across devices.</p>
 ${Object.keys(s.history).length?B('Clear watch history',"confirmAction('Clear history?',clearHistory)") : ''}</section></div>`
}
let previousPage=''
function render(){
 const [page,target]=route()
 if(early&&page==='early-access'){app.innerHTML=header('Home')+home();return earlyAccess()}
 if(nextCatalog&&(['My%20List','My List'].includes(page)||(['series','play'].includes(page)&&+target>100&&!cat[+target]))){
  stop();dlg.close();app.innerHTML=header('Home')+'<main class="page">Loading titles… '+moreButton()+'</main>'
  return loadReleases(true)
 }
 let fromPlayer=!!active;stop();dlg.close();let [p,i,e]=route();p=(p||'Home').replaceAll('%20',' ');window.scrollTo(0,0);app.className=p==='Home'?'home':'';if(!['Home','play','series','My List','Profile','Explore','Collections','New Episodes'].includes(p))p='Home';if(p==='My List'&&!historyIds().length&&lib==='Continue watching'&&s.saved.length&&previousPage!=='My List')lib='Saved';previousPage=p;if(p==='play'&&all().includes(+i))return player(+i,Math.min(cat[i].count,Math.max(1,parseInt(e)||1)));let fn={'Explore':explore,'My List':library,'Profile':profile,'Collections':collections,'New Episodes':releases}[p];if(!['Explore','My List','Profile','Collections','New Episodes'].includes(p))fn=null;app.innerHTML=header(fn?p:'Home')+(fn?'<main class="page stack">'+fn()+'</main>':home());if((restoreBrowse||fromPlayer)&&p===previous){restoreBrowse=false;restorePosition()}if(p==='series'&&all().includes(+i))details(+i);if(['play','series'].includes(p)&&!all().includes(+i))say('Series unavailable')}
window.onhashchange=render

window.addEventListener('keydown',ev=>{
 if(dlg.open||!active||ev.target.matches('button,input,textarea,select'))return
 if(ev.key==='Escape'&&!document.fullscreenElement)exitPlayer()
 if(ev.key===' '){ev.preventDefault();pause(!paused)}
 if(ev.key==='ArrowDown')stepEpisode(1)
 if(ev.key==='ArrowUp')stepEpisode(-1)
})
const historyIds=()=>Object.keys(s.history).map(Number).filter(i=>all().includes(i)&&!s.history[i].done).sort((a,b)=>(s.history[b].at||0)-(s.history[a].at||0))
const item=(name,icon,act,desc='')=>B(`<span class="grow">${esc(name)}<small>${esc(desc)}</small></span>${I('ChevronRight')}`,act,'listItem',icon)

let restoreBrowse=false,lastY=0,lastShelves={}
function rememberBrowse(){
 lastY=window.scrollY||0
 lastShelves={}
 document.querySelectorAll('.section').forEach(el=>{
   lastShelves[el.querySelector('h2').textContent]=el.querySelector('.rail').scrollLeft
 })
}
function restorePosition(){
 document.querySelectorAll('.section').forEach(el=>{
   el.querySelector('.rail').scrollLeft=lastShelves[el.querySelector('h2').textContent]||0
 })
 window.scrollTo(0,lastY)
}

const early=viewer.early, launchCoins=viewer.bonus
let reserved=false
function earlyAccess(i){
 if(active){
  i??=active.i
  if(!active.blocked)persist()
 }
 const c=cat[i], source=c?.sample||(c?.id?'a'+c.id:'home')
 const actions=B('Keep exploring','browse()','btn')+(c?B('Replay preview','watch('+i+',1)','mut','Play'):'')
 if(reserved){
  modal('You’re on the list',`<p>We’ll email you when Bonita launches with a link to claim your <b>${launchCoins} free coins</b>.</p><small>One launch bonus per email. No payment needed.</small>${actions}`)
 }else{
  modal('Get '+launchCoins+' free coins',`<div class="launchIntro">Bonita · Coming soon</div>
  <p>${c?'More episodes are coming. ':''}Join the early access list and we’ll email you when Bonita launches.</p>
  <form class="launchForm stack" onsubmit="reserveAccess(event,'${source}',${i??'undefined'})">
  <label>Email address<input type="email" autocomplete="email" name="email" placeholder="you@example.com" required maxlength="254"></label>
  <small role="alert" hidden></small>
  <button class="primary" type="submit">Reserve my ${launchCoins} coins</button>
  <small>One bonus per email, available at launch. No password or payment needed to join.</small></form>${actions}`)
 }
 dlg.className='unlock launchDialog'
}
async function reserveAccess(event,source,i){
 event.preventDefault()
 const form=event.currentTarget, button=form.querySelector('button'), error=form.querySelector('[role=alert]')
 if(button.disabled)return
 error.hidden=true
 button.disabled=true
 button.textContent='Reserving…'
 try{
  const response=await fetch('/early-access',{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:JSON.stringify({email:form.elements.email.value.trim(),source})})
  if(!response.ok||!(await response.json()).reserved){
   error.textContent=({419:'Refresh the page and try again.',422:'Enter a valid email address.',429:'Too many attempts. Please try again in a minute.',410:'Early access has ended. Refresh to browse Bonita.'})[response.status]||'Could not save your email. Please try again.'
   error.hidden=false
   return
  }
  reserved=true
  if(form.isConnected&&dlg.open)earlyAccess(i)
 }catch{
  error.textContent='Could not connect. Check your connection and try again.'
  error.hidden=false
 }finally{
  button.disabled=false
  button.textContent='Reserve my '+launchCoins+' coins'
 }
}
