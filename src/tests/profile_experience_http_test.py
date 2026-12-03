"""Exercise actual endpoints on the disposable localhost profile fixture server."""
import http.cookiejar
import json
import os
import urllib.error
import urllib.parse
import urllib.request

BASE = os.environ.get('FLOW_PROFILE_HTTP_URL', 'http://127.0.0.1:5261')
if urllib.parse.urlparse(BASE).hostname not in ('127.0.0.1', 'localhost'):
    raise RuntimeError('Use the disposable localhost fixture server, never a live site.')
count = 0

class Client:
    def __init__(self):
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    def request(self, path, status=200, fields=None, token=None, method=None, file=None, binary=False):
        global count
        headers = {}
        data = None
        if token: headers['X-CSRF-Token'] = token
        if file:
            boundary = 'flow-profile-fixture-boundary'
            chunks = []
            for key, value in (fields or {}).items():
                chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode())
            name, content = file
            chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="resume"; filename="{name}"\r\nContent-Type: application/pdf\r\n\r\n'.encode() + content + b'\r\n')
            chunks.append(f'--{boundary}--\r\n'.encode())
            data = b''.join(chunks); headers['Content-Type'] = 'multipart/form-data; boundary=' + boundary
        elif fields is not None:
            data = urllib.parse.urlencode(fields).encode(); headers['Content-Type'] = 'application/x-www-form-urlencoded'
        request = urllib.request.Request(BASE + path, data=data, headers=headers, method=method)
        try: response = self.opener.open(request)
        except urllib.error.HTTPError as error: response = error
        body = response.read()
        assert response.status == status, (path, response.status, body[:500])
        count += 1
        if binary: return body, response.headers
        assert 'application/json' in response.headers.get('Content-Type', ''), (path, body)
        return json.loads(body)
    def actor(self, actor):
        self.request('/__profile-test-session?' + urllib.parse.urlencode({'actor':actor}))

path = '/backend/controllers/student-profile/experience.php'
resume = '/backend/controllers/student-profile/resume.php'
advisor_path = '/backend/controllers/advisor-profile/profile.php'
s = Client(); s.actor('student'); a = Client(); a.actor('advisor')
other = Client(); other.actor('other-student'); foreign = Client(); foreign.actor('other-advisor')
anon = Client()
for endpoint in [path, resume, advisor_path]: anon.request(endpoint, 401)
a.request(path, 403); s.request(advisor_path, 403)
x = s.request(path); token = x['csrfToken']; revision = x['revision']
assert x['experience']['currentClasses'][0]['code'] == 'MAT 161'
assert x['experience']['joinedGroups'][0]['name'] == 'Data Analytics Society'
assert x['experience']['advisor']['name'] == 'Emily Chen'
s.request(path, 403, {'action':'remove_resume','revision':revision}, 'wrong')
s.request(path, 405, method='DELETE')
s.request(path, 422, {'action':'save_internships','revision':revision,'internships':'{'}, token)
pdf = b'%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Count 0 /Kids [] >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n'
x = s.request(path, fields={'action':'upload_resume','revision':revision}, token=token, file=('resume.pdf',pdf))
assert x['experience']['resume']['bytes'] == len(pdf); revision = x['revision']
raw, headers = s.request(resume, binary=True); assert raw == pdf
assert headers.get('Content-Type') == 'application/pdf' and headers.get('X-Content-Type-Options') == 'nosniff'
assert 'sandbox' in headers.get('Content-Security-Policy') and 'no-store' in headers.get('Cache-Control')
a.request(resume + '?studentId=101', binary=True)
other.request(resume + '?studentId=101', 404); foreign.request(resume + '?studentId=101', 404)
s.request(resume + '?studentId=102', 404)
s.request(resume + '?studentId=-1', 422)
s.request(path, 422, {'action':'upload_resume','revision':revision}, token, file=('fake.pdf',b'<html>not a pdf</html>'))
assert s.request(path)['revision'] == revision
row = {'id': None,'company':'HTTP Example','role':'Research Intern','start':'2025-06','end':'2025-08','description':'Profile endpoint test'}
x = s.request(path, fields={'action':'save_internships','revision':revision,'internships':json.dumps([row])}, token=token)
assert x['experience']['internships'][0]['company'] == 'HTTP Example'
s.request(path, 409, {'action':'remove_resume','revision':revision}, token)
revision=x['revision']
x = a.request(advisor_path); at=x['csrfToken']; ar=x['profile']['revision']
assert [v['id'] for v in x['profile']['students']] == [101]
assert x['profile']['students'][0]['resume']['url'].endswith('studentId=101')
assert x['profile']['students'][0]['internships'][0]['company']=='HTTP Example'
a.request(advisor_path, 403, {'action':'publish_message','revision':ar,'message':'No token'})
a.request(advisor_path, 422, {'action':'publish_message','revision':ar,'message':' '}, at)
x=a.request(advisor_path, fields={'action':'publish_message','revision':ar,'message':'HTTP encouragement'}, token=at)
assert s.request(path)['experience']['advisor']['inspiration']['message']=='HTTP encouragement'
assert other.request(path)['experience']['advisor']['inspiration'] is None
x=a.request(advisor_path, fields={'action':'hide_message','revision':x['profile']['revision']}, token=at)
assert x['profile']['message']=='HTTP encouragement'
assert s.request(path)['experience']['advisor']['inspiration'] is None
# Leave the human-review fixture in its published state.
a.request(advisor_path, fields={'action':'publish_message','revision':x['profile']['revision'],'message':'Your progress matters. Take one small step today.'}, token=at)
s.request(path, fields={'action':'remove_resume','revision':revision}, token=token)
s.request(resume,404)
x=s.request(path)
s.request(path, fields={'action':'save_internships','revision':x['revision'],'internships':'[]'}, token=token)
print(count, 'profile HTTP, multipart, privacy, conflict and publication checks passed')
