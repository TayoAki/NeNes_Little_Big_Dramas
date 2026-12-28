const test = require('node:test')
const assert = require('node:assert/strict')
const vm = require('node:vm')
const fs = require('node:fs')
const source = ['app','player'].map(name => fs.readFileSync(__dirname + '/../public/' + name + '.js','utf8')).join('\n')

function openViewer({storage, viewer = {}, hash = ''}) {
  const app = {}, dialog = {
    addEventListener(){}, showModal(){this.open=true}, close(){this.open=false}
  }
  const context = {
    viewer: {id:null, price:10, coins:null, grants:[], shows:[], ...viewer},
    localStorage:storage, icons:{}, location:{hash, search:''},
    window:{addEventListener(){}, scrollTo(){}},
    document:{addEventListener(){}, body:{append(){}}, querySelector(selector){
      return selector === 'dialog' ? dialog : selector === '#app' ? app : null
    }},
    clearInterval, clearTimeout
  }
  vm.runInNewContext(source + '\nrender()', context)
  return {app, dialog, run:code => vm.runInNewContext(code, context)}
}

test('guest can browse and reach signup when storage is blocked', () => {
  const blocked = () => {throw Error('Storage disabled')}
  const {app, dialog, run} = openViewer({storage:{getItem:blocked,setItem:blocked}})
  assert.match(app.innerHTML, /Watch free/)
  run('save(); watch(15,2)')
  assert.match(dialog.innerHTML, /join=1&play=15%2F2/)
  assert.doesNotMatch(app.innerHTML, /w2\.mp4/)
})

test('a replacement upload at the same position starts fresh', () => {
  const previous = {e:1, t:45, duration:60, at:1, asset:45}
  const storage = {getItem:()=>JSON.stringify({history:{101:previous},positions:{'101:1':previous}})}
  const viewer = {shows:[{id:1,name:'New cut',count:1,clips:[{id:46}]}]}
  const {app,run} = openViewer({storage,viewer})
  assert.doesNotMatch(app.innerHTML,/Continue watching/)
  assert.equal(run('position(101,1) == null'),true)
})

test('opted-in registration keeps guest progress and saves without importing wallet data', () => {
  const data = new Map([['nenes-viewer-guest',JSON.stringify({
    saved:[15], history:{15:{e:1,t:8,duration:16,at:1}}, coins:500, grants:['15:2']
  })]])
  const storage={getItem:k=>data.get(k),setItem:(k,v)=>data.set(k,v),removeItem:k=>data.delete(k)}
  const {app,run}=openViewer({storage,viewer:{id:22,coins:30,importGuest:true}})
  assert.match(app.innerHTML,/Continue watching/)
  assert.equal(run("mark(15)"),true)
  assert.equal(run("openEp(15,2)"),false)
  assert.equal(run("balance()"),'30 coins')
  assert.equal(data.has('nenes-viewer-guest'),false)
  assert.match(openViewer({storage,viewer:{id:22,coins:30}}).app.innerHTML,/Continue watching/)
})

test('the home page links to My List and the saved title can be found', () => {
  const {app,run}=openViewer({storage:{getItem:()=>JSON.stringify({saved:[15]})}})
  assert.match(app.innerHTML,/href="#My%20List"/)
  run("location.hash='#My%20List'; render(); changeLib(1)")
  assert.match(app.innerHTML,/Play The Plus One/)
})

test('the lock and confirmation use the price supplied by the server', () => {
  const {dialog,run}=openViewer({storage:{getItem(){}}, viewer:{id:1,coins:30,price:12},hash:'#play/15/2'})
  assert.match(dialog.innerHTML,/Review unlock · 12 coins/)
  run('reviewSpend(15,2)')
  assert.match(dialog.innerHTML,/18 coins/)
})

test('retired films stay out of home, discovery and saved lists', () => {
  const {app,run}=openViewer({storage:{getItem:()=>JSON.stringify({saved:[13,14,15]})}})
  assert.doesNotMatch(app.innerHTML,/Sample films|Sintel|Big Buck Bunny/)
  assert.equal(run("cat[15].name"),'The Plus One')
  assert.equal(run("all().length"),7)
  assert.doesNotMatch(run("results()"),/Sintel|Big Buck Bunny/)
  run("location.hash='#My%20List'; render(); changeLib(1)")
  assert.doesNotMatch(app.innerHTML,/Sintel|Big Buck Bunny/)
  assert.match(app.innerHTML,/Play The Plus One/)
})

test('featured progress stays in the hero, one other resume gets a compact row', () => {
  const storage={getItem:()=>JSON.stringify({history:{15:{e:1,t:8,duration:24,at:1}}})}
  const {app,run}=openViewer({storage})
  assert.match(app.innerHTML,/Resume watching/)
  assert.match(app.innerHTML,/16s left/)
  assert.doesNotMatch(app.innerHTML,/resumeShelf|soloResume|Trending Now/)
  run("s.history[16]={e:1,t:4,duration:24,at:2};render()")
  assert.match(app.innerHTML,/soloResume/)
  assert.match(app.innerHTML,/Episode 1 · 20s left/)
  run("s.history[17]={e:1,t:7,duration:24,at:3};render()")
  assert.match(app.innerHTML,/resumeShelf/)
  assert.doesNotMatch(app.innerHTML,/Because you watched/)
  run("s.history[15].t=11;render()")
  assert.match(app.innerHTML,/Because you watched The Plus One/)
  assert.doesNotMatch(app.innerHTML,/soloResume/)
})

test('discovery separates teasers from episodes and account access from navigation', () => {
  const {app,run}=openViewer({storage:{getItem(){}}})
  assert.match(app.innerHTML,/Account menu/)
  assert.match(app.innerHTML,/Free 24-second teasers/)
  run("location.hash='#Collections';render()")
  assert.match(app.innerHTML,/Love, Lies &amp; Betrayal/)
  run("location.hash='#New%20Episodes';render()")
  assert.match(app.innerHTML,/Episode 2 · 24s/)
  assert.match(app.innerHTML,/Unlock/)
  run("location.hash='#Explore';render()")
  assert.match(app.innerHTML,/Available episodes/)
  assert.match(app.innerHTML,/Coming Soon/)
})

test('wedding search covers the featured title and teaser without duplicate collections', () => {
  const {run}=openViewer({storage:{getItem(){}}})
  assert.equal(run("q='wedding';filtered().join(',')"),'15,18')
  assert.equal(run("collections().split('Play After Hours').length"),2)
  assert.equal(run("collections().split('Play The Last Toast').length"),2)
})

test('empty history has no destructive action and unlocks lead directly to their episodes', () => {
  const {run}=openViewer({storage:{getItem(){}},viewer:{id:1,grants:['w2']}})
  assert.doesNotMatch(run("lib='History';library()"),/Clear history/)
  assert.match(run("lib='Unlocked';library()"),/watch\(15,2\)/)
})

test('checkpoint staggering and played coverage preserve gaps and deduplicate retries', () => {
  const {run}=openViewer({storage:{getItem(){}}})
  assert.ok(run('Array.from({length:100}, checkpointDelay).every(n=>n>=30000&&n<45000)'))
  assert.equal(run("JSON.stringify(mergeRanges([[20,30],[0,10],[5,15],[0,10]]))"),'[[0,15],[20,30]]')
})

test('early access replaces the lock with one email field for guests and members', () => {
  for(const id of [null,23]){
    const {app,dialog,run}=openViewer({storage:{getItem(){}},viewer:{id,early:true,bonus:100}})
    assert.match(app.innerHTML,/Get 100 free coins at launch/)
    run('watch(15,2)')
    assert.match(dialog.innerHTML,/type="email"/)
    assert.doesNotMatch(dialog.innerHTML,/type="password"|Review unlock|join=1/)
    run('reserved=true;earlyAccess(16)')
    assert.match(dialog.innerHTML,/on the list/)
  }
})
