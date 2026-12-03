import http_client as h
from http_client import client, req, P
import urllib.parse
for school in ['buffalo-state','stony-brook','binghamton']:
 for role in ['advisor','student']:
  c=client(); req(c,'/test-session?'+urllib.parse.urlencode(dict(school=school,role=role)))
  root=P+school+'/backend/controllers/'
  paths=['auth/session.php','notifications/notifications.php','todos/todos.php','curriculum/view.php']
  paths+=['courses/list-courses.php','courses/requirements.php','degree-program-editor/programs.php','advisor-dashboard/advisor-home.php','appointments/advisor-availability.php','meeting-records/advisor.php'] if role=='advisor' else ['student-dashboard/student-home.php','degree-plan/plan.php','student-flowsheet/save.php','courses/student-catalog.php','student-profile/student-profile.php','student-flowsheet/student-flowsheet.php','interest-groups/groups.php','appointments/student-appointments.php']
  for path in paths:
   print(school,role,path,flush=True)
   req(c,root+path)
print(h.checks,'packaged feature HTTP checks passed')
