"""Real PHP controllers and disposable MySQL only. No mocked success responses."""
import json, os, urllib.request, urllib.error, urllib.parse, http.cookiejar
BASE=os.environ.get('FLOW_VALIDATION_BACKEND','http://127.0.0.1:8801')
if urllib.parse.urlparse(BASE).hostname not in ('127.0.0.1','localhost'):raise RuntimeError('Local review backend only')
checks=0
def actor(name):
 client=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
 client.open(BASE+'/__review/session?actor='+name).read()
 return client
def call(client,path,data=None,token=None):
 headers={}
 if token:headers['X-CSRF-Token']=token
 req=urllib.request.Request(BASE+'/backend/controllers/'+path,data=urllib.parse.urlencode(data).encode() if data is not None else None,headers=headers)
 try:
  response=client.open(req);return response.status,json.load(response)
 except urllib.error.HTTPError as e:return e.code,json.load(e)
def check(ok,label):
 global checks
 assert ok,label
 checks+=1;print('PASS:',label,flush=True)
s=actor('student');status,p=call(s,'student-profile/student-profile.php')
check(status==200 and p['startedAt']=='2015-01-01','real profile GET reads legacy fixture')
p['summary']='Review HTTP persisted summary'
status,r=call(s,'student-profile/student-profile.php',{'action':'update_profile','profile':json.dumps(p)})
check(status==403,'real profile controller rejects missing CSRF')
status,r=call(s,'student-profile/student-profile.php',{'action':'update_profile','profile':json.dumps(p)},p['csrfToken'])
check(status==200 and r['startedAt']=='2015-01-01','real profile POST preserves unchanged legacy date')
status,p=call(s,'student-profile/student-profile.php');check(p['summary']=='Review HTTP persisted summary','profile save persists across actual GET')
forged=dict(p,startedAt='2014-01-01',saved={'startedAt':'2014-01-01'},legacyValue='2014-01-01')
status,r=call(s,'student-profile/student-profile.php',{'action':'update_profile','profile':json.dumps(forged)},p['csrfToken'])
check(status==422,'real profile controller ignores forged exemption fields')
_,p=call(s,'student-profile/student-profile.php');check(p['startedAt']=='2015-01-01','rejected profile replacement leaves MySQL row unchanged')
other=actor('other');_,o=call(other,'student-profile/student-profile.php')
status,r=call(other,'student-profile/student-profile.php',{'action':'update_profile','profile':json.dumps(dict(p,revision=o['revision']))},o['csrfToken'])
check(status==422,'another student cannot borrow profile legacy exemption')
_,plan=call(s,'degree-plan/plan.php');token=plan['csrfToken']
entry=plan['entries'][0]
data={'action':'update','courseId':str(entry['id']),'term':entry['term'],'year':str(entry['year']),'status':entry['status'],'grade':entry['grade'],'comments':'Review HTTP plan notes'}
status,r=call(s,'degree-plan/plan.php',data,token);check(status==200,'real plan POST preserves legacy course year')
status,r=call(s,'degree-plan/plan.php',dict(data,year='2014',savedYear='2014'),token);check(status==422,'real plan controller rejects changed invalid year')
_,r=call(s,'degree-plan/plan.php');check(r['entries'][0]['year']==2015 and r['entries'][0]['comments']=='Review HTTP plan notes','plan reload preserves saved year and notes')
status,r=call(s,'degree-plan/plan.php',dict(data,action='add',year='2015'),token);check(status==422,'new pre-2016 course cannot use legacy exemption')
status,r=call(s,'degree-plan/plan.php',dict(data,action='add',year='2026',term='Spring',status='planned',grade=''),token);check(status==422,'real plan endpoint rejects past term in current year')
status,t=call(s,'todos/todos.php');token=t['csrfToken']
data={'action':'update','todoId':'1','title':'Review HTTP task','notes':'Kept','dueDate':'2015-12-31'}
status,r=call(s,'todos/todos.php',data,token);check(status==200,'real planner POST preserves legacy due date')
status,r=call(s,'todos/todos.php',dict(data,dueDate='2014-12-31',savedDue='2014-12-31'),token);check(status==422,'real planner controller rejects forged legacy date')
_,t=call(s,'todos/todos.php');check(t['todos'][0]['dueDate']=='2015-12-31' and t['todos'][0]['title']=='Review HTTP task','planner reload confirms persisted MySQL result')
# Registration also reloads the authoritative baseline inside its actual transaction.
_,p=call(s,'student-profile/student-profile.php');old=p['programs'][0]
_,reg=call(s,'student-registration/student-register.php')
payload=dict(p,programs=[dict(old,name='Renamed legacy review program')],interests=[],careerInterests=[])
status,r=call(s,'student-registration/student-register.php',{'profile':json.dumps(payload)},reg['csrfToken'])
check(status==200,'actual registration update keeps legacy catalog year during program rename')
_,p=call(s,'student-profile/student-profile.php');check(p['programs'][0]['catalogYear']=='2015' and p['programs'][0]['name']=='Renamed legacy review program','registration reload confirms saved legacy program')
payload=dict(p,programs=[dict(p['programs'][0],id=999999,catalogYear='2015')])
status,r=call(s,'student-registration/student-register.php',{'profile':json.dumps(payload)},reg['csrfToken'])
check(status==422,'actual registration rejects forged program legacy ID')
print(f'All {checks} real PHP/MySQL HTTP checks passed.')
