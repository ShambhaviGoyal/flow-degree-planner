import http_client as h
from http_client import client,req,P
import time
base=P+'buffalo-state/backend/controllers/'
a=client();s=client();foreign=client()
req(a,'/test-session?school=buffalo-state&role=advisor');req(s,'/test-session?school=buffalo-state&role=student');req(foreign,'/test-session?school=binghamton&role=student')
# Real MySQL integration fixture has an accepted same-school meeting.
x=req(a,base+'meeting-records/advisor.php');meeting=next(m for m in x['meetings'] if m['canWrite']);id=meeting['id']
record=req(a,base+'meeting-records/advisor.php?id='+str(id));token=record['csrfToken']
record=req(a,base+'meeting-records/advisor.php',data={'meetingId':id,'action':'note','revision':record['record']['privateNote']['revision'],'body':'Advisor private isolation fixture'},headers={'X-CSRF-Token':token})
student=req(s,base+'meeting-records/records.php?id='+str(id));assert student['record']['privateNote']['body']!='Advisor private isolation fixture'
record=req(a,base+'meeting-records/advisor.php',data={'meetingId':id,'action':'publish','revision':record['record']['draft']['revision'],'body':'Shared school summary fixture','actions':'Shared action item'},headers={'X-CSRF-Token':token})
student=req(s,base+'meeting-records/records.php?id='+str(id));assert student['record']['summary']['body']=='Shared school summary fixture'
req(s,base+'meeting-records/records.php',403,{'meetingId':id,'action':'publish','revision':0,'body':'Forbidden student publication'},{'X-CSRF-Token':student['csrfToken']})
foreignMeetings=req(foreign,P+'binghamton/backend/controllers/meeting-records/records.php');assert not any(m.get('note')=='Shared school summary fixture' for m in foreignMeetings['meetings'])
groups=req(s,base+'interest-groups/groups.php');token=groups['csrfToken'];name='Isolation fixture '+str(time.time_ns())
req(s,base+'interest-groups/groups.php',403,{'group_name':name,'interest_name':'Testing'},{'Content-Type':'application/json'})
group=req(s,base+'interest-groups/groups.php',201,{'group_name':name,'interest_name':'Testing','visibility':'Public'},{'Content-Type':'application/json','X-CSRF-Token':token})
assert name in str(req(s,base+'interest-groups/groups.php'))
assert name not in str(req(foreign,P+'binghamton/backend/controllers/interest-groups/groups.php'))
todos=req(s,base+'todos/todos.php');token=todos['csrfToken']
task=req(s,base+'todos/todos.php',201,{'action':'create','title':'Private school task fixture','notes':'Do not leak this task'},{'X-CSRF-Token':token})
assert 'Do not leak this task' in str(req(s,base+'todos/todos.php'))
assert 'Do not leak this task' not in str(req(foreign,P+'binghamton/backend/controllers/todos/todos.php'))
req(s,base+'todos/todos.php',data={'action':'delete','todoId':task['todoId']},headers={'X-CSRF-Token':token})
print(h.checks,'meeting notes, summary, group and planner HTTP checks passed')
