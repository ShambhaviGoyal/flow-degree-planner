"""Test real packaged partner endpoints on a disposable loopback fixture server."""
import json
import os
import urllib.error
import urllib.parse
import urllib.request

BASE = os.environ.get('FLOW_PROFILE_SCHOOL_HTTP_URL', 'http://127.0.0.1:5263')
if urllib.parse.urlparse(BASE).hostname not in ('127.0.0.1', 'localhost'):
    raise RuntimeError('Only the disposable loopback test server is allowed.')
SCHOOLS = ('buffalo-state', 'stony-brook', 'binghamton')
count = 0

class Client:
    def __init__(self, school, actor=None):
        self.school, self.cookie = school, None
        if actor:
            result = self.call('/__school-profile-session?' + urllib.parse.urlencode({'school':school, 'actor':actor}))
            self.cookie = result['name'] + '=' + result['id']
    def call(self, path, status=200, fields=None, token=None, file=None, binary=False, method=None, cookie=None):
        global count
        headers = {}
        if cookie or self.cookie: headers['Cookie'] = cookie or self.cookie
        if token: headers['X-CSRF-Token'] = token
        data = None
        if file:
            boundary = 'school-profile-test'
            chunks = [f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode() for k,v in fields.items()]
            chunks += [f'--{boundary}\r\nContent-Disposition: form-data; name="resume"; filename="{file[0]}"\r\nContent-Type: application/pdf\r\n\r\n'.encode()+file[1]+b'\r\n',f'--{boundary}--\r\n'.encode()]
            data=b''.join(chunks); headers['Content-Type']='multipart/form-data; boundary='+boundary
        elif fields is not None:
            data=urllib.parse.urlencode(fields).encode()
        request=urllib.request.Request(BASE+path,data=data,headers=headers,method=method)
        try: response=urllib.request.urlopen(request)
        except urllib.error.HTTPError as error: response=error
        body=response.read(); assert response.status==status,(path,response.status,body[:500]);count+=1
        if binary:
            assert response.headers.get('Content-Type')=='application/pdf'
            assert 'no-store' in response.headers.get('Cache-Control','')
            return body
        assert 'application/json' in response.headers.get('Content-Type',''),body[:500]
        return json.loads(body)
    def endpoint(self, name): return f'/schools/{self.school}/backend/controllers/{name}.php'

clients={school:{actor:Client(school,actor) for actor in ('student','other-student','advisor','other-advisor')} for school in SCHOOLS}
pdf=b'%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Count 0 /Kids [] >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n'
for school in SCHOOLS:
    s=clients[school]['student']; a=clients[school]['advisor']; other=clients[school]['other-student']; foreign=clients[school]['other-advisor']
    ep=s.endpoint('student-profile/experience'); ap=a.endpoint('advisor-profile/profile'); resume=s.endpoint('student-profile/resume')
    Client(school).call(ep,401);a.call(ep,403);s.call(ap,403)
    initial_advisor=a.call(ap)
    a.call(ap,fields={'action':'publish_message','revision':initial_advisor['profile']['revision'],'message':school+' encouragement'},token=initial_advisor['csrfToken'])
    x=s.call(ep);assert x['experience']['currentClasses'][0]['title']==school+' class'
    assert x['experience']['joinedGroups'][0]['name']==school+' group'
    assert x['experience']['advisor']['inspiration']['message']==school+' encouragement'
    s.call(ep,403,fields={'action':'remove_resume','revision':x['revision']},token='invalid')
    s.call(ep,405,method='DELETE')
    original=x['revision'];x=s.call(ep,fields={'action':'upload_resume','revision':original},token=x['csrfToken'],file=(school+'.pdf',pdf))
    assert s.call(resume,binary=True)==pdf
    assert a.call(resume+'?studentId=101',binary=True)==pdf
    other.call(resume+'?studentId=101',404);foreign.call(resume+'?studentId=101',404)
    s.call(ep,409,fields={'action':'remove_resume','revision':original},token=x['csrfToken'])
    rows=[{'company':school+' company','role':'Intern','start':'2025-06','end':'2025-08','description':'School profile test'}]
    x=s.call(ep,fields={'action':'save_internships','revision':x['revision'],'internships':json.dumps(rows)},token=x['csrfToken'])
    advisor=a.call(ap);assert advisor['profile']['students'][0]['internships'][0]['company']==school+' company'
    revision=advisor['profile']['revision'];at=advisor['csrfToken']
    advisor=a.call(ap,fields={'action':'save_profile','revision':revision,'aboutMe':school+' advisor','interests':'["Planning"]'},token=at)
    advisor=a.call(ap,fields={'action':'publish_message','revision':advisor['profile']['revision'],'message':school+' published'},token=at)
    assert s.call(ep)['experience']['advisor']['inspiration']['message']==school+' published'
    for another in SCHOOLS:
        if another!=school:
            ox=clients[another]['student'].call(clients[another]['student'].endpoint('student-profile/experience'))
            assert ox['experience']['advisor']['inspiration']['message']!=school+' published'
            assert all(v['company']!=school+' company' for v in ox['experience']['internships'])
    hidden=a.call(ap,fields={'action':'hide_message','revision':advisor['profile']['revision']},token=at)
    assert s.call(ep)['experience']['advisor']['inspiration'] is None
    a.call(ap,fields={'action':'publish_message','revision':hidden['profile']['revision'],'message':school+' published'},token=at)
    # Copy one valid session ID under another school's cookie name: bootstrap must reject it.
    another=next(k for k in SCHOOLS if k!=school);target=clients[another]['student']
    forged=target.cookie.split('=',1)[0]+'='+s.cookie.split('=',1)[1]
    target.call(target.endpoint('student-profile/experience'),401,cookie=forged)
print(count,'packaged school HTTP checks passed across all three schools, including session and data isolation')
