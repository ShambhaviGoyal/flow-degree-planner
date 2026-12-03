import urllib.request, urllib.parse, urllib.error, http.cookiejar, json, os
BASE=os.environ.get('FLOW_PARTNER_TEST_URL','http://127.0.0.1:5558')
if urllib.parse.urlparse(BASE).hostname not in ('127.0.0.1','localhost'): raise RuntimeError('Use a local disposable test server.')
P='/CSE442/2026-Fall/cse-442d/schools/'
checks=0
def client(): return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
def req(c,path,status=200,data=None,headers=None):
 global checks
 r=urllib.request.Request(BASE+path,data=None if data is None else (json.dumps(data).encode() if (headers or {}).get('Content-Type')=='application/json' else urllib.parse.urlencode(data).encode()),headers=headers or {})
 try: response=c.open(r)
 except urllib.error.HTTPError as e: response=e
 body=response.read().decode(); assert response.code==status,(path,response.code,body)
 out=json.loads(body);checks+=1;return out
