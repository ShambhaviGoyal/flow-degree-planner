import http_client as h
from http_client import client, req, P
school='binghamton'; endpoint=P+school+'/backend/controllers/'
a=client();req(a,endpoint+'school-runtime/catalog-drafts.php',401)
req(a,'/test-session?school=binghamton&role=advisor')
x=req(a,endpoint+'school-runtime/catalog-drafts.php');assert len(x['drafts'])==32
req(a,endpoint+'school-runtime/catalog-drafts.php',405,{})
x=req(a,endpoint+'courses/list-courses.php');csrf=x['csrfToken']
record=dict(courseCode='TST 998',title='HTTP isolation test',credits='3',description='Disposable test only')
req(a,endpoint+'courses/add-course.php',403,record)
x=req(a,endpoint+'courses/add-course.php',201,record,{'X-CSRF-Token':csrf});course=x['course'];print(course)
record.update(courseId=course['id'],title='HTTP saved update')
req(a,endpoint+'courses/update-course.php',200,record,{'X-CSRF-Token':csrf})
s=client();req(s,'/test-session?school=binghamton&role=student')
req(s,endpoint+'school-runtime/catalog-drafts.php',403)
x=req(s,endpoint+'courses/student-catalog.php');assert any(c['title']=='HTTP saved update' for c in x['courses'])
req(a,P+'buffalo-state/backend/controllers/courses/list-courses.php',401)
b=client();req(b,'/test-session?school=buffalo-state&role=advisor');x=req(b,P+'buffalo-state/backend/controllers/courses/list-courses.php');assert not any(c['title']=='HTTP saved update' for c in x['courses'])
req(a,endpoint+'courses/delete-course.php',200,{'courseId':course['id']},{'X-CSRF-Token':csrf})
print(h.checks,'HTTP endpoint checks passed')
