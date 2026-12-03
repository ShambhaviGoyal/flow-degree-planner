import urllib.request,urllib.error,json,http.cookies,os
B=os.environ.get('FLOW_PARTNER_TEST_URL','http://127.0.0.1:5558');
if urllib.parse.urlparse(B).hostname not in ('127.0.0.1','localhost'):raise RuntimeError('Use a disposable local test server.')
P='/CSE442/2026-Fall/cse-442d/';n=0
class Client:
 def __init__(self):self.cookies={}
 def req(self,path,expected=200,data=None,csrf=None):
  global n
  h={'Cookie':'; '.join(k+'='+v for k,v in self.cookies.items())}
  if csrf:h['X-CSRF-Token']=csrf
  if data is not None:h['Content-Type']='application/json'
  r=urllib.request.Request(B+path,headers=h,data=None if data is None else json.dumps(data).encode())
  try:o=urllib.request.urlopen(r)
  except urllib.error.HTTPError as e:o=e
  for cookie in o.headers.get_all('Set-Cookie',[]):
   parsed=http.cookies.SimpleCookie();parsed.load(cookie)
   for k,v in parsed.items():self.cookies[k]=v.value
  raw=o.read().decode();assert o.code==expected,(path,o.code,raw)
  result=json.loads(raw);n+=1;return result
for school,domain in {'buffalo-state':'buffalostate.edu','stony-brook':'stonybrook.edu','binghamton':'binghamton.edu'}.items():
 c=Client();login=P+'backend/controllers/partner-auth/login.php';token=c.req(login)['csrfToken']
 c.req(login,401,{'school':school,'email':'release-student@'+domain,'password':'Incorrect123!','role':'student'},token)
 x=c.req(login,200,{'school':school,'email':'release-student@'+domain,'password':'LocalTestOnly123!','role':'student'},token);assert x['runtimeReady']
 token=c.req(P+'backend/controllers/partner-auth/session.php')['csrfToken']
 other='binghamton' if school!='binghamton' else 'buffalo-state'
 c.req(P+'schools/'+other+'/backend/controllers/school-runtime/entry.php',403,{},token)
 x=c.req(P+'schools/'+school+'/backend/controllers/school-runtime/entry.php',200,{},token);assert '/schools/'+school+'/app/' in x['destination']
 c.req(P+'schools/'+school+'/backend/controllers/auth/session.php')
 c.req(P+'backend/controllers/partner-curriculum/workspace.php',409,{'action':'save-plan'},token)
 c.req(P+'schools/'+school+'/backend/controllers/auth/logout.php',200,{})
 c.req(P+'schools/'+school+'/backend/controllers/auth/session.php',401)
 c.req(P+'backend/controllers/partner-auth/session.php',401)
print(n,'real authentication, school-entry, archive and logout HTTP checks passed')
