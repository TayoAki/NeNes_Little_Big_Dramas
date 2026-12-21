"""Local only. Use a throwaway, migrated database. aiohttp required."""
import asyncio, aiohttp, time, re, collections, math, random
origin='http://127.0.0.1:8799'
samples=collections.defaultdict(list)
errors=collections.Counter()
async def visitor(n):
    async with aiohttp.ClientSession(cookie_jar=aiohttp.CookieJar(unsafe=True),timeout=aiohttp.ClientTimeout(total=15)) as s:
        async def request(method,path,expected,**kwargs):
            then=time.monotonic()
            async with s.request(method,origin+path,allow_redirects=False,**kwargs) as r:
                data=await r.read()
                samples[path].append((time.monotonic()-then)*1000)
                if r.status!=expected: errors[(path,r.status)]+=1
                return data
        body=await request('GET','/',200)
        token=re.search(b'csrf-token" content="([^"]+)',body)[1].decode()
        headers={'X-CSRF-TOKEN':token,'Accept':'application/json'}
        if n%2==0:await request('GET','/catalog?page=1',200)
        await request('GET','/samples/w1.mp4',206,headers={'Range':'bytes=0-255'})
        await asyncio.sleep(24)
        await request('POST','/viewing',200,headers=headers,json={'clip':'w1','duration':24000,'ranges':[[0,24000]],'cursor':24000})
        await request('GET','/samples/w2.mp4',403)
        if n%4==0:await request('GET','/login?join=1&play=15%2F2',200)
async def main():
    start=time.monotonic()
    tasks=[]
    for n in range(100):
        tasks.append(asyncio.create_task(visitor(n)))
        await asyncio.sleep(.1)
    for result in await asyncio.gather(*tasks,return_exceptions=True):
        if isinstance(result,Exception):errors[type(result).__name__]+=1
    print('seconds',round(time.monotonic()-start,2))
    for path,values in samples.items():
        print(path,len(values),'p50/p95/max ms',*[round(sorted(values)[math.ceil(len(values)*p)-1],1) for p in (.5,.95,1)])
    print('unexpected',errors)
    if errors or sum(map(len,samples.values()))!=475:raise SystemExit(1)
asyncio.run(main())
