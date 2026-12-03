"""Actual controllers; requires meetup_publication_http_setup.php and the local session router.
Never run this fixture router or test against shared/deployed applications.
"""
import http.cookiejar,json,os,urllib.request,urllib.error,urllib.parse
BASE=os.environ.get('FLOW_PUBLICATION_TEST_URL','http://127.0.0.1:18083')
if urllib.parse.urlparse(BASE).hostname not in ('127.0.0.1','localhost'):raise SystemExit('Local disposable server required')
ROOT='/backend/controllers/interest-groups/';N=0
class Client:
 def __init__(self,user=None,role='student'):
  self.op=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()));self.token=''
  if user:
   self.req('/__test/session?'+urllib.parse.urlencode({'user':user,'role':role}))
   if role=='student':self.token=self.req(ROOT+'groups.php')[1]['csrfToken']
 def req(self,path,method='GET',data=None,csrf=True):
  headers={}
  if data is not None:headers['Content-Type']='application/json';data=json.dumps(data).encode()
  if csrf and self.token:headers['X-CSRF-Token']=self.token
  try:r=self.op.open(urllib.request.Request(BASE+path,data=data,headers=headers,method=method),timeout=15)
  except urllib.error.HTTPError as e:r=e
  return r.status,json.loads(r.read())
def check(ok,label):
 global N
 assert ok,label
 N+=1;print('[PASS]',label)
a=Client(1);member=Client(2);outside=Client(3);anon=Client();advisor=Client(1,'advisor')
body={'group_id':1,'slot_id':1,'title':'Robot workshop','location':'Capen 101','publisher_student_id':103,'recipients':[3]}
for client,csrf,expected in [(anon,True,401),(advisor,True,403),(member,True,403),(outside,True,403),(a,False,403)]:check(client.req(ROOT+'meetups.php','POST',body,csrf)[0]==expected,'publication authentication/role/membership/CSRF guard '+str(expected))
check(a.req(ROOT+'meetups.php','POST',{**body,'title':''})[0]==422,'invalid details rejected')
check(a.req(ROOT+'meetups.php?group_id=1')[1]['meetups']==[] and a.req(ROOT+'posts.php?group_id=1')[1]['posts']==[],'rejected attempts create no meetup or announcement')
status,d=a.req(ROOT+'meetups.php','POST',body);m=d['meetup'];pid=m['announcement']['post_id'];check(status==201 and not d['replayed'] and d['source_slot_state']=='consumed','actual POST response supplies compatible publication plus destination')
status,replayed=a.req(ROOT+'meetups.php','POST',body);check(status==200 and replayed['replayed'] and replayed['meetup']['announcement']==m['announcement'],'actual replay returns same announcement with 200')
check(a.req(ROOT+'meetups.php','POST',{**body,'location':'Different'})[0]==409,'conflicting publication retry returns 409')
posts=member.req(ROOT+'posts.php?group_id=1')[1]['posts'];check(len(posts)==1 and posts[0]['post_id']==pid and posts[0]['author_student_id']==101 and not posts[0]['can_manage'],'ordinary post API returns managed announcement attributed from session')
check(outside.req(ROOT+'posts.php?group_id=1')[1]['posts']==[],'Public outsider cannot read member-only announcement')
for client,expected in [(a,1),(member,1),(outside,0)]:
 status,notices=client.req('/backend/controllers/notifications/notifications.php');check(status==200 and len(notices['notifications'])==expected,'notification recipient isolation '+str(expected))
 if expected:check(notices['notifications'][0]['type']=='group-meetup' and notices['notifications'][0]['link']==m['announcement']['link'] and not notices['notifications'][0]['read'],'normal notification retrieval returns unread group publication destination')
rsvp={'group_id':1,'meetup_id':m['meetup_id'],'student_id':103}
for client,csrf,expected in [(anon,True,401),(advisor,True,403),(outside,True,403),(member,False,403)]:
 check(client.req(ROOT+'meetup-rsvps.php','POST',rsvp,csrf)[0]==expected,'RSVP controller auth/member/CSRF '+str(expected))
status,first=member.req(ROOT+'meetup-rsvps.php','POST',rsvp)
check(status==200 and first['rsvp']['attending'] and first['rsvp']['count']==1 and first['rsvp']['attendees'][0]['student_id']==102,'RSVP uses session rather than spoofed identity')
check(member.req(ROOT+'meetup-rsvps.php','POST',rsvp)[1]==first,'controller repeated RSVP deduplicates')
check(a.req(ROOT+'meetup-rsvps.php?group_id=1&meetup_id='+str(m['meetup_id']))[1]['rsvp']['count']==1,'other member sees authoritative attendance')
check(member.req(ROOT+'meetup-rsvps.php','DELETE',rsvp)[1]['rsvp']['count']==0,'controller RSVP cancellation')
change={'group_id':1,'post_id':pid,'body':'independent edit'}
check(a.req(ROOT+'posts.php','PATCH',change)[0]==403 and a.req(ROOT+'posts.php','DELETE',change)[0]==403,'ordinary post mutation cannot alter or remove official announcement')
update={'group_id':1,'meetup_id':m['meetup_id'],'version':1,'title':'Updated workshop','location':'Room 2','starts_at':'2099-06-01T12:00:00Z','ends_at':'2099-06-01T13:00:00Z'}
check(a.req(ROOT+'meetups.php','PATCH',update)[0]==200 and 'Updated workshop' in member.req(ROOT+'posts.php?group_id=1')[1]['posts'][0]['body'],'controller edit synchronizes normal post retrieval')
check(a.req(ROOT+'meetups.php','DELETE',{**update,'version':2})[0]==200,'controller meetup deletion succeeds')
p=member.req(ROOT+'posts.php?group_id=1')[1]['posts'][0];check(p['meetup_announcement']['state']=='cancelled' and p['meetup_announcement']['meetup_id'] is None and p['body'].startswith('Cancelled meetup:'),'cancelled announcement remains at stable destination')
check(a.req(ROOT+'meetups.php','POST',body)[0]==409,'cancelled publication cannot be replayed into existence')
status,d=a.req(ROOT+'meetups.php','POST',{**body,'group_id':2,'slot_id':2});check(status==201,'private publication succeeds')
check(outside.req(ROOT+'posts.php?group_id=2')[0]==403 and outside.req(ROOT+'meetups.php?group_id=2')[0]==403,'pending applicant cannot open private destination/content')
check(member.req(ROOT+'posts.php?group_id=2')[0]==403,'other group member cannot open private announcement')
check(outside.req('/backend/controllers/notifications/notifications.php')[1]['notifications']==[],'pending applicant receives no private publication notification')
print('Publication HTTP assertions:',N)
check(outside.req(ROOT+'meetup-rsvps.php?group_id=2&meetup_id='+str(d['meetup']['meetup_id']))[0]==403,'pending applicant denied attendee data')
check(a.req(ROOT+'membership-requests.php?group_id=2')[1]['actions']==['approve','deny'],'admin list declares supported review actions')
denial={'group_id':2,'student_id':103,'action':'deny'}
check(a.req(ROOT+'membership-requests.php','POST',denial,False)[0]==403,'denial requires CSRF')
check(outside.req(ROOT+'membership-requests.php','POST',denial)[0]==403,'denial requires current admin')
check(a.req(ROOT+'membership-requests.php','POST',denial)[1]['denied'],'denial removes pending via real controller')
check(a.req(ROOT+'membership-requests.php?group_id=2')[1]['requests']==[],'denied applicant no longer pending')
check(a.req(ROOT+'membership-requests.php','POST',denial)[0]==404,'stale denial returns not found')
print('Expanded HTTP assertions:',N)
