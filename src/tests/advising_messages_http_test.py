"""Real HTTP persistence/authorization/concurrency tests against the disposable fixture server."""
import concurrent.futures
import json
import os
import urllib.error
import urllib.parse
import urllib.request
import uuid

BASE=os.environ.get('FLOW_MESSAGING_HTTP_URL','http://127.0.0.1:5290')
if urllib.parse.urlparse(BASE).hostname not in ('127.0.0.1','localhost'):
    raise RuntimeError('Use the disposable loopback messaging fixture only.')
count=0
class Client:
    def __init__(self,actor=None,school=''):
        self.school=school;self.cookie=None
        if actor:
            value=self.request('/__messaging-fixture?'+urllib.parse.urlencode({'actor':actor,'school':school}))
            self.cookie=value['name']+'='+value['id']
    def endpoint(self,name):return ('/schools/'+self.school if self.school else '')+'/backend/controllers/advising-messages/'+name+'.php'
    def request(self,path,status=200,method='GET',body=None,token=None,raw=None,cookie=None):
        global count
        headers={}
        if cookie or self.cookie:headers['Cookie']=cookie or self.cookie
        if token:headers['X-CSRF-Token']=token
        data=None
        if body is not None:data=json.dumps(body,ensure_ascii=False).encode();headers['Content-Type']='application/json'
        if raw is not None:data=raw;headers['Content-Type']='application/json'
        req=urllib.request.Request(BASE+path,data=data,method=method,headers=headers)
        try:r=urllib.request.urlopen(req,timeout=20)
        except urllib.error.HTTPError as e:r=e
        text=r.read();assert r.status==status,(path,r.status,status,text[:500]);count+=1
        assert 'application/json' in r.headers.get('Content-Type',''),text[:300]
        value=json.loads(text)
        if '/advising-messages/' in path:
            assert 'no-store' in r.headers.get('Cache-Control','')
            assert r.headers.get('X-Content-Type-Options')=='nosniff'
        return value

clients={}
for school in ('','buffalo-state','stony-brook','binghamton'):
    s=Client('student',school);a=Client('advisor',school);b=Client('student-b',school);f=Client('other-advisor',school);u=Client('unassigned',school)
    clients[school]=(s,a)
    threads=s.endpoint('threads');messages=s.endpoint('messages');thread='s101-a10';url=messages+'?thread_id='+thread
    Client(school=school).request(threads,401)
    Client('admin',school).request(threads,403)
    assert u.request(threads)['threads']==[] and f.request(threads)['threads']==[]
    assert [v['id'] for v in a.request(threads)['threads']]==['s101-a10','s102-a10']
    assert s.request(threads)['threads'][0]['participant']['role']=='advisor'
    token=s.request(url)['csrfToken'];at=a.request(url)['csrfToken']
    s.request(threads,405,method='POST',body={})
    s.request(messages,405,method='DELETE')
    s.request(messages+'?thread_id[]=s101-a10',422)
    b.request(url,404);f.request(url,404)
    for method in ('POST','PUT'):
        s.request(messages,403,method=method,body={},token='wrong')
    for raw in (b'{',b'[]',b'null',b'{"body":'+b'"x"'*20000+b'}'):
        s.request(messages,422,method='POST',raw=raw,token=token)
    request_key='http-'+uuid.uuid4().hex
    body={'thread_id':thread,'body':'  <b>'+ (school or 'UB') +' only</b>\nNext line  ','request_key':request_key,'sender_user_id':11,'mine':False}
    sent=s.request(messages,201,method='POST',body=body,token=token)['message']
    assert sent['mine'] and sent['body']==body['body'].strip() and sent['created_at'].endswith('Z')
    assert sent['versions'][0]['body']==sent['body']
    replay=s.request(messages,200,method='POST',body=body,token=token)['message'];assert replay['id']==sent['id']
    s.request(messages,409,method='POST',body={**body,'body':'changed'},token=token)
    s.request(messages,422,method='POST',body={**body,'request_key':'empty','body':' \n\t\u00a0'},token=token)
    s.request(messages,422,method='POST',body={**body,'request_key':'long','body':'🙂'*2001},token=token)
    reply=a.request(messages,201,method='POST',body={'thread_id':thread,'body':'Advisor reply','request_key':request_key},token=at)['message']
    assert reply['mine']
    edit={'thread_id':thread,'message_id':sent['id'],'body':(school or 'UB')+' edited','request_key':'edit-'+uuid.uuid4().hex}
    a.request(messages,403,method='PUT',body=edit,token=at)
    x=s.request(messages,200,method='PUT',body=edit,token=token)['message'];assert x['created_at']==sent['created_at'] and len(x['versions'])==2
    assert len(s.request(messages,200,method='PUT',body=edit,token=token)['message']['versions'])==2
    s.request(messages,409,method='PUT',body={**edit,'body':'another replay'},token=token)
    history=a.request(url)['messages'];saved=next(v for v in history if v['id']==sent['id']);assert not saved['mine'] and saved['versions'][-1]['body']==edit['body']
    # Concurrent retries must create one record, and opposing sends must not deadlock.
    concurrent_body={'thread_id':thread,'body':'Concurrent '+(school or 'UB'),'request_key':'parallel-'+uuid.uuid4().hex}
    def send_same(_):
        req=urllib.request.Request(BASE+messages,data=json.dumps(concurrent_body).encode(),method='POST',headers={'Cookie':s.cookie,'Content-Type':'application/json','X-CSRF-Token':token})
        with urllib.request.urlopen(req,timeout=20) as r:return r.status,json.load(r)['message']['id']
    with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:results=list(pool.map(send_same,range(4)))
    assert sorted(r[0] for r in results)==[200,200,200,201] and len(set(r[1] for r in results))==1;count+=4
    def opposing(client_and_token):
        c,t=client_and_token
        return c.request(messages,201,method='POST',body={'thread_id':thread,'body':'Opposing send','request_key':'opposing-'+uuid.uuid4().hex},token=t)
    with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:list(pool.map(opposing,[(s,token),(a,at)]))
    if school:
        ub=clients[''][0];forged=s.cookie.split('=',1)[0]+'='+ub.cookie.split('=',1)[1]
        s.request(url,401,cookie=forged)
    print('PASS actual HTTP sends/replies/edits/history/guards/concurrent retries for',school or 'UB')
# Verify each school's identical thread IDs return only its own unique edit.
for school,(s,a) in clients.items():
    history=s.request(s.endpoint('messages')+'?thread_id=s101-a10')['messages']
    edited=[v['body'] for v in history if v.get('edited_at')]
    assert (school or 'UB')+' edited' in edited
    assert all(other+' edited' not in edited for other in ['UB','buffalo-state','stony-brook','binghamton'] if other!=(school or 'UB'))
    s.request('/__messaging-fixture?'+urllib.parse.urlencode({'school':school,'action':'revoke'}))
    s.request(s.endpoint('messages')+'?thread_id=s101-a10',404)
    a.request(a.endpoint('messages')+'?thread_id=s101-a10',404)
print(count,'real messaging HTTP checks passed including all school runtimes and concurrent requests')
