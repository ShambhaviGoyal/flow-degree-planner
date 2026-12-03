import test from 'node:test';import assert from 'node:assert/strict';
globalThis.window={location:{href:'https://flow.test/team/app/#/profile'},dispatchEvent:()=>{}};
const {resumeError,resumeLimit,internshipError,monthLabel,saveExperience}=await import('../../frontend/pages/student-profile/profileExperience.js');
test('resume picker rejects invalid types, zero bytes and files larger than five MB',()=>{
 assert.equal(resumeError({name:'resume.pdf',type:'application/pdf',size:resumeLimit}), '');
 for(const file of [null,{name:'fake.html',type:'application/pdf',size:10},{name:'resume.pdf',type:'text/html',size:10},{name:'resume.pdf',type:'application/pdf',size:0},{name:'resume.pdf',type:'application/pdf',size:resumeLimit+1}])assert(resumeError(file));
});
test('internship date, field and length validation matches the backend contract',()=>{
 const row={company:'Example',role:'Intern',description:'Research',start:'2025-06',end:'2025-08'};
 assert.equal(internshipError(row,'2026-11'),'');assert(monthLabel(row.start));assert.equal(monthLabel('bad'),'');
 for(const update of [{end:'2025-05'},{end:'2027-01'},{start:'2025-13'},{company:' '},{role:''},{description:'x'.repeat(2001)}])assert(internshipError({...row,...update},'2026-11'));
});
test('resume upload uses multipart, current revision, same-school endpoint and CSRF',async()=>{
 const original=globalThis.fetch;let options;
 globalThis.fetch=async(url,opts)=>{options=opts;assert.equal(String(url),'https://flow.test/team/backend/controllers/student-profile/experience.php');return{ok:true,status:200,json:async()=>({success:true,revision:3})};};
 try{const result=await saveExperience('upload_resume',2,'server-token',{file:new Blob(['%PDF-fixture'])});assert.equal(result.revision,3);assert.equal(options.credentials,'same-origin');assert.equal(options.headers['X-CSRF-Token'],'server-token');assert(options.body instanceof FormData);assert.equal(options.body.get('revision'),'2');assert.equal(await options.body.get('resume').text(),'%PDF-fixture');assert.equal(options.headers['Content-Type'],undefined);}finally{globalThis.fetch=original;}
});
test('internship save serializes stable IDs and preserves server conflict messages',async()=>{
 const original=globalThis.fetch;const row={id:'0123456789abcdef',company:'Example',role:'Intern',start:'2025-06',end:'2025-08',description:''};
 globalThis.fetch=async(url,opts)=>{assert.deepEqual(JSON.parse(opts.body.get('internships')),[row]);return{ok:false,status:409,json:async()=>({error:'Your profile changed in another tab.'})};};
 try{await assert.rejects(saveExperience('save_internships',3,'server-token',{internships:[row]}),e=>e.status===409&&e.message==='Your profile changed in another tab.');}finally{globalThis.fetch=original;}
});
