"""Real multipart/controller checks. Only a locally hosted disposable fixture server.
Requires the CLI attachment_http_setup.php and existing group_visibility_router.php;
never point that router or this test at a deployed application.
"""
import base64, http.cookiejar, json, os, urllib.error, urllib.parse, urllib.request
from pathlib import Path
BASE=os.environ.get('FLOW_ATTACHMENT_TEST_URL','http://127.0.0.1:18082')
if urllib.parse.urlparse(BASE).hostname not in ('127.0.0.1','localhost'):
    raise SystemExit('Local isolated fixture server required')
ROOT='/backend/controllers/interest-groups/'
COUNT=0

def check(ok, label):
    global COUNT
    if not ok: raise AssertionError(label)
    COUNT+=1
    print('[PASS]',label)

class Client:
    def __init__(self,user=None,role='student'):
        self.opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.token=''
        if user is not None:
            self.req('/__test/session?'+urllib.parse.urlencode({'user':user,'role':role}))
            if role=='student':self.token=self.req(ROOT+'groups.php')[2]['csrfToken']
    def req(self,path,method='GET',body=None,headers=None):
        req=urllib.request.Request(BASE+path,data=body,headers=headers or {},method=method)
        try:r=self.opener.open(req,timeout=30)
        except urllib.error.HTTPError as error:r=error
        raw=r.read();content=r.headers.get('Content-Type','')
        return r.status,r.headers,json.loads(raw) if 'application/json' in content else raw
    def json(self,file,method,data,csrf=True):
        return self.req(ROOT+file,method,json.dumps(data).encode(),{'Content-Type':'application/json',**({'X-CSRF-Token':self.token} if csrf else {})})
    def upload(self,gid,files,body='Workshop attachment',csrf=True):
        boundary='flow262-isolated-boundary'
        chunks=[]
        for key,value in [('group_id',gid),('body',body)]:chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode())
        for name,contents,mime in files:
            chunks.extend([f'--{boundary}\r\nContent-Disposition: form-data; name="attachments[]"; filename="{name}"\r\nContent-Type: {mime}\r\n\r\n'.encode(),contents,b'\r\n'])
        chunks.append(f'--{boundary}--\r\n'.encode())
        return self.req(ROOT+'posts.php','POST',b''.join(chunks),{'Content-Type':f'multipart/form-data; boundary={boundary}',**({'X-CSRF-Token':self.token} if csrf else {})})

PNG=base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6nWQAAAAASUVORK5CYII=')
PDF=b'%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n'
def pdf_size(n):return b'%PDF-1.4\n'+b' '*(n-16)+b'\n%%EOF\n'
a=Client(1);member=Client(2);outsider=Client(3);anon=Client();advisor=Client(1,'advisor')
pub=1;priv=2
check(a.req(ROOT+'posts.php?group_id=1')[2]['posts'][0]['attachments']==[],'actual migration preserves legacy post with empty attachment list')
status,_,d=a.json('posts.php','POST',{'group_id':pub,'body':'JSON text only'})
check(status==201 and d['post']['attachments']==[],'JSON text-only API preserved')
post_id=d['post']['post_id']
check(a.json('posts.php','PATCH',{'group_id':pub,'post_id':post_id,'body':'Edited JSON'})[0]==200,'JSON text editing preserved')
status,_,text_multipart=a.upload(pub,[],body='Multipart text only')
check(status==201 and text_multipart['post']['attachments']==[],'text-only multipart caller preserved')
check(a.json('posts.php','DELETE',{'group_id':pub,'post_id':text_multipart['post']['post_id']})[0]==200,'text-only multipart fixture cleanup')
status,_,d=a.upload(pub,[('robot.png',PNG,'application/x-php'),('plan.pdf',PDF,'text/plain')])
check(status==201 and len(d['post']['attachments'])==2,'real multipart PNG/PDF upload ignores browser MIME')
post=d['post'];image,document=post['attachments']
check('storage_key' not in json.dumps(post) and 'tmp_name' not in json.dumps(post),'HTTP metadata has no private storage paths')
for meta,mime,disposition,expected in [(image,'image/png','inline;',PNG),(document,'application/pdf','attachment;',PDF)]:
    path=ROOT+'attachments.php?attachment_id='+str(meta['attachment_id'])
    status,headers,bytes_=outsider.req(path)
    check(status==200 and bytes_==expected,'Public nonmember can read '+mime+' under existing post policy')
    check(headers.get('Content-Type')==mime and headers.get('Content-Disposition','').startswith(disposition),'validated type and safe disposition '+mime)
    check(headers.get('X-Content-Type-Options')=='nosniff' and headers.get('Cache-Control')=='private, no-store','private caching/nosniff '+mime)
    check(anon.req(path)[0]==401 and advisor.req(path)[0]==403,'file authentication and Student role enforced')
check(a.json('posts.php','PATCH',{'group_id':pub,'post_id':post['post_id'],'body':'Updated with same files','attachments':[]})[2]['post']['attachments']==post['attachments'],'text PATCH cannot remove attachments')
check(member.json('posts.php','PATCH',{'group_id':pub,'post_id':post['post_id'],'body':'Stolen'})[0]==403,'foreign text edit denied')
check(member.json('posts.php','DELETE',{'group_id':pub,'post_id':post['post_id']})[0]==403,'foreign post delete denied')
check(anon.upload(pub,[('robot.png',PNG,'image/png')])[0]==401,'anonymous upload denied')
check(advisor.upload(pub,[('robot.png',PNG,'image/png')])[0]==403,'advisor upload denied')
check(outsider.upload(pub,[('robot.png',PNG,'image/png')])[0]==403,'Public nonmember cannot upload')
check(a.upload(pub,[('robot.png',PNG,'image/png')],csrf=False)[0]==403,'missing upload CSRF denied')
original_token=a.token;a.token='incorrect-token'
check(a.upload(pub,[('robot.png',PNG,'image/png')])[0]==403,'incorrect upload CSRF denied');a.token=original_token
fixtures=Path(__file__).parent/'fixtures'
status,_,images=a.upload(pub,[('sample.jpg',(fixtures/'attachment-valid.jpg').read_bytes(),'text/plain'),('sample.webp',(fixtures/'attachment-valid.webp').read_bytes(),'text/plain'),('sample.png',PNG,'text/plain')])
check(status==201 and [x['mime_type'] for x in images['post']['attachments']]==['image/jpeg','image/webp','image/png'],'three validated JPEG/WebP/PNG files accepted at count limit')
check(a.json('posts.php','DELETE',{'group_id':pub,'post_id':images['post']['post_id']})[0]==200,'three-image fixture deletion succeeds')

before=len(a.req(ROOT+'posts.php?group_id=1')[2]['posts'])
invalid=[([('robot.png',PNG,'image/png'),('bad.png',b'<?php echo 1;','image/png')],422),([('mismatch.pdf',PNG,'application/pdf')],422),([('script.svg',b'<svg/>','image/svg+xml')],422),([('r.png',PNG,'image/png')]*4,422),([('large.png',PNG+b'x'*2097152,'image/png')],413),([('large.pdf',pdf_size(2097153),'application/pdf')],413),([('a.pdf',pdf_size(4*1048576),'application/pdf'),('b.pdf',pdf_size(4*1048576),'application/pdf'),('c.pdf',pdf_size(3*1048576),'application/pdf')],413)]
# All files fit PHP's 2M setting; the complete 6 MiB batch stays below post_max_size=8M.
exact=pdf_size(2097152)
status,_,maximum=a.upload(pub,[('a.pdf',exact,'application/pdf'),('b.pdf',exact,'application/pdf'),('c.pdf',exact,'application/pdf')])
check(status==201 and len(maximum['post']['attachments'])==3,'three exact 2 MiB PDFs accepted with 2M/8M web PHP and unavailable filesystem')
for meta in maximum['post']['attachments']:
    check(a.req(ROOT+'attachments.php?attachment_id='+str(meta['attachment_id']))[2]==exact,'exact-size MySQL binary delivery matches upload')
check(a.json('posts.php','DELETE',{'group_id':pub,'post_id':maximum['post']['post_id']})[0]==200,'maximum-size attached post deletion succeeds')
for files,expected in invalid:
    check(a.upload(pub,files)[0]==expected,'invalid batch rejected '+files[-1][0]+' with '+str(expected))
check(a.upload(pub,[('robot.png',PNG,'image/png')],body='')[0]==422,'attachment-only creation rejected')
check(a.upload(pub,[],body='x'*2001)[0]==422,'existing text limit enforced')
check(len(a.req(ROOT+'posts.php?group_id=1')[2]['posts'])==before,'invalid multipart submissions leave no partial posts')
status,_,d=a.upload(priv,[('secret.pdf',PDF,'application/pdf')]);check(status==201,'Private member upload succeeds')
secret=d['post'];secret_path=ROOT+'attachments.php?attachment_id='+str(secret['attachments'][0]['attachment_id'])
check(member.req(secret_path)[0]==403 and outsider.req(secret_path)[0]==403,'private nonmember and pending direct file reads denied')
check(outsider.upload(priv,[('robot.png',PNG,'image/png')])[0]==403,'pending applicant cannot upload')
check(a.json('groups.php','PATCH',{'group_id':priv,'version':1,'group_name':'Private Robotics','interest_name':'Robotics','visibility':'Public'})[0]==200,'visibility transition saved')
check(outsider.req(secret_path)[0]==200,'delivery reevaluates newly Public policy')
check(a.json('groups.php','PATCH',{'group_id':priv,'version':2,'group_name':'Private Robotics','interest_name':'Robotics','visibility':'Private'})[0]==200,'Private visibility restored')
check(outsider.req(secret_path)[0]==403,'delivery reevaluates restored Private policy')
check(a.json('posts.php','DELETE',{'group_id':pub,'post_id':post['post_id']})[0]==200,'own attached post deletion succeeds')
check(a.req(ROOT+'attachments.php?attachment_id='+str(image['attachment_id']))[0]==404,'deleted post attachment no longer readable')
check(a.json('groups.php','DELETE',{'group_id':priv,'version':3})[0]==200,'own private group deletion succeeds')
check(a.req(secret_path)[0]==404,'deleted group attachment no longer readable')
# PHP post_max_size discards POST/FILES but leaves the CSRF header; useful 413 required.
status,_,error=a.req(ROOT+'posts.php','POST',b'x'*(8388608+1),{'Content-Type':'multipart/form-data; boundary=too-large','X-CSRF-Token':a.token})
check(status==413 and error['code']=='request_too_large','oversized pre-parse request returns useful JSON 413')
check(a.req(ROOT+'attachments.php?attachment_id=0')[0]==400,'invalid attachment ID rejected')
print('HTTP attachment assertions:',COUNT)
