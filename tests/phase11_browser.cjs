// Actual Chromium UI actions against the guarded loopback synthetic environment.
const fs=require('fs'), cp=require('child_process'), crypto=require('crypto');
const task=process.argv[2], env=JSON.parse(fs.readFileSync(task+'/env.json')), fix=JSON.parse(fs.readFileSync(task+'/browser.json'));
if(env.APP_ENV!=='test'||!/^evsu_phase11_test_[a-f0-9]{10}$/.test(env.DB_DATABASE))throw Error('Test environment required');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE);
const base='http://127.0.0.1:8111', checks=[], contexts=[];
function sql(q){if(!/^SELECT /i.test(q))throw Error('Read-only browser SQL');return cp.execFileSync('/opt/lampp/bin/mysql',['-h127.0.0.1','-u'+env.DB_USERNAME,'-N',env.DB_DATABASE,'-e',q],{env:{...process.env,MYSQL_PWD:env.DB_PASSWORD},stdio:['ignore','pipe','ignore']}).toString().trim();}
function check(ok,name){if(!ok)throw Error(name);checks.push({status:'PASS',name});console.log('PASS: '+name);fs.writeFileSync(task+'/evidence/browser-results.json',JSON.stringify(checks,null,2));}
(async()=>{
const browser=await chromium.launch({headless:true});let active;
async function login(role,port=8111){
 const c=await browser.newContext({viewport:{width:1440,height:1000},acceptDownloads:true});contexts.push(c);
 await c.route('**/*',route=>{const u=new URL(route.request().url());return u.hostname==='127.0.0.1'&&['8111','8112'].includes(u.port)?route.continue():route.abort();});
 const p=await c.newPage();active=p;
 p.on('response',async r=>{if(r.request().method()==='POST'&&r.url().endsWith('/student/student_apply.php')){const text=await r.text().catch(()=>'');fs.writeFileSync(task+'/evidence/submission-response.json',text);}});
 const student=role.startsWith('student'),origin=`http://127.0.0.1:${port}`;
 await p.goto(origin+(student?'/student/student_login.php':'/employee/employee_login.php'));
 await p.locator(student?'#student_number':'#user').fill(student?(role==='student2'?'SYNTH-002':'SYNTH-001'):'synthetic_'+role);
 await p.locator('#password').fill('SyntheticE2E!20261203');
 await Promise.all([p.waitForNavigation(),p.getByRole('button',{name:student?'LOGIN':'Login',exact:true}).click()]);
 check(!p.url().includes('login.php'),role+' authenticated through normal login on '+port);return p;
}
async function click(p,locator){active=p;await Promise.all([p.waitForNavigation(),locator.click()]);}
try{
 check(sql('SELECT DATABASE()')===env.DB_DATABASE,'Browser runtime database identity');
 const student=await login('student2');
 let group=sql(`SELECT group_id FROM petitions WHERE subject_id=${fix.subject} ORDER BY petition_id DESC LIMIT 1`);
 if(!group){
  await student.goto(base+'/student/student_apply.php');
  await student.locator('#subject_search').fill('SYN 111');
  await student.getByRole('option').filter({hasText:'SYN 111'}).click();
  await student.locator('#file-upload').setInputFiles(task+'/target.pdf');
  await student.locator('#submit_petition_button').waitFor();
  await student.waitForFunction(()=>!document.querySelector('#submit_petition_button').disabled,{},{timeout:60000});
  await student.screenshot({path:task+'/evidence/01-student-ready.png',fullPage:true});
  await click(student,student.locator('#submit_petition_button'));
  group=sql(`SELECT group_id FROM petitions WHERE subject_id=${fix.subject} ORDER BY petition_id DESC LIMIT 1`);
  check(Number(group)>0,'Actual browser evidence check and petition submission persisted');
 }
 fix.group=Number(group);fs.writeFileSync(task+'/browser.json',JSON.stringify(fix));
 const endpoint=(id=group,v=6,port=8111)=>`http://127.0.0.1:${port}/paos_document.php?group_id=${id}&version=${v}&mode=download`;
 const stage=()=>Number(sql(`SELECT COALESCE(MAX(sequence_no),0) FROM petition_approvals WHERE group_id=${group} AND status='approved'`));
 if(stage()<5)check((await student.request.get(endpoint())).status()===404,'Student denied before final approval');
 const dh=await login('department_head');
 if(stage()<1){
  await dh.goto(base+'/department_head/view_petition.php?id='+group);
  await dh.locator('#faculty_id').selectOption(String(fix.faculty));
  await click(dh,dh.locator('#assignInstructorBtn'));
  const review=dh.locator('[data-evidence-modal-open]').first();
  if(await review.count())await review.click();
  const verify=dh.locator('button[title="Mark as Verified"]').first();
  if(!await verify.isVisible()) {const buttons=await dh.locator('button').allTextContents();console.log('REVIEW_BUTTONS',buttons);}
  await click(dh,verify);
  await click(dh,dh.locator('button[name="decision"][value="approved"]'));
  check(stage()===1,'Department Head evidence review, instructor assignment and approval UI');
 }
 check(Number(sql(`SELECT current_version FROM paos_documents WHERE group_id=${group}`))>=1,'Browser group has PAOS V1');
 const accountant=await login('accounting');
 if(stage()<2){
  await accountant.goto(base+'/accounting/accounting_assessments.php?id='+group);
  if(await accountant.locator('#weeksInput').count()){
   await accountant.locator('#weeksInput').fill('6');
   await click(accountant,accountant.getByRole('button',{name:'Calculate & Save Draft',exact:true}));
   await click(accountant,accountant.getByRole('button',{name:'Publish Assessment to Students',exact:true}));
  }
  check(sql(`SELECT status FROM group_assessments WHERE group_id=${group}`)==='issued','Accounting assessment publication UI persists');
  await accountant.goto(base+'/accounting/accounting_payment.php?group_id='+group);
  const forms=accountant.locator('form.or_form');
  if(await forms.count()){
   await forms.first().locator('[name="or_number"]').fill('SYNTHETIC-P11-'+group);
   await click(accountant,forms.first().getByRole('button',{name:'Verify',exact:true}));
  }
  check(Number(sql(`SELECT COUNT(*) FROM payments pay JOIN fee_assessments f USING(assessment_id) JOIN petitions p USING(petition_id) WHERE p.group_id=${group} AND pay.status='paid' AND pay.verified_at IS NOT NULL`))===1,'Existing manual payment verified through Accounting UI');
 }
 for(const [role,step] of [['accounting',2],['campus_director',3],['vpaa',4],['university_president',5]]){
  const p=role==='accounting'?accountant:await login(role);
  if(stage()<step){
   await p.goto(base+'/workflow.php?group_id='+group);
   const form=p.locator('form').filter({has:p.locator(`input[name="group_id"][value="${group}"]`)});
   await click(p,form.locator('button[name="decision"][value="approved"]'));
   check(stage()===step,role+' manual browser approval persisted');
  }
  await p.screenshot({path:task+'/evidence/approval-'+role+'.png',fullPage:true});
 }
 check(sql(`SELECT current_version FROM paos_documents WHERE group_id=${group}`)==='6','Browser approvals generated V6');
 const notificationCount=()=>Number(sql(`SELECT COUNT(*) FROM notifications WHERE group_id=${group} AND notification_type='paos_final_approval'`));
 check(notificationCount()===1,'Final approval automatically creates one notification before any student recovery visit');
 const petition=sql(`SELECT petition_id FROM petitions WHERE group_id=${group} LIMIT 1`);
 check(sql(`SELECT COUNT(*) FROM notifications n JOIN petitions p ON p.petition_id=n.petition_id JOIN students s ON s.student_id=p.student_id WHERE n.group_id=${group} AND n.notification_type='paos_final_approval' AND n.user_id=s.user_id`)==='1','Automatic notification belongs to the correct petitioner');
 await student.goto(base+'/student/student_myPetition.php');
 await student.getByRole('button',{name:'Student account menu',exact:true}).click();
 await student.locator('.account_notifications summary').click();
 const notificationLink=student.locator(`.notification_link[href$="id=${petition}"]`);
 check(await notificationLink.isVisible() && (await notificationLink.innerText()).includes('Your Petition Has Been Fully Approved!'),'Final notification visible in authenticated student inbox');
 await student.screenshot({path:task+'/evidence/03-final-notification.png',fullPage:true});
 await click(student,notificationLink);
 check(student.url().endsWith('/student/view_petition.php?id='+petition) && (await student.locator('body').innerText()).includes('SYN 111'),'Notification link opens correct authenticated petition details');
 await student.goto(base+'/student/student_myPetition.php');
 await student.reload();
 check(notificationCount()===1,'Repeated student recovery visits do not duplicate final notification');
 const download=student.locator(`a[href*="group_id=${group}&"][href*="mode=download"]`);
 const view=student.locator(`a[href*="group_id=${group}&"][href*="mode=view"]`);
 const [popup]=await Promise.all([student.waitForEvent('popup'),view.click()]);await popup.close();
 check(true,'Actual student PAOS preview link opens');
 const [file]=await Promise.all([student.waitForEvent('download'),download.click()]);await file.saveAs(task+'/evidence/final-paos.pdf');
 const r=await student.request.get(endpoint());const bytes=await r.body();
 check(r.status()===200&&bytes.subarray(0,5).toString()==='%PDF-','Authorized member downloads final PDF');
 check(crypto.createHash('sha256').update(bytes).digest('hex')===r.headers()['x-paos-sha256'],'HTTP PDF SHA-256 equals stored response hash');
 await student.screenshot({path:task+'/evidence/02-member-final.png',fullPage:true});
 for(const version of [1,5,7,-1])check((await student.request.get(endpoint(group,version))).status()===404,'Student rejects stale/invalid version '+version);
 check((await student.request.get(endpoint(fix.regression_group))).status()===404,'Member cannot access another finalized group');
 const outsider=await login('student');check((await outsider.request.get(endpoint())).status()===404,'Nonmember student cannot access final group');
 check(await outsider.locator(`.notification_link[href$="id=${petition}"]`).count()===0,'Unrelated student inbox excludes final notification');
 const disabled=await login('student2',8112);check((await disabled.request.get(endpoint(group,6,8112))).status()===404,'Distribution-disabled server denies authorized member');
 const faculty=await login('faculty');check((await faculty.request.get(endpoint())).status()===403,'Faculty document access denied');
 check((await student.request.get(base+'/accounting/accounting_assessments.php?id='+group)).status()===403,'Student cannot enter Accounting');
 const anon=await browser.newContext();check((await anon.request.get(endpoint(),{maxRedirects:0})).status()===303,'Anonymous request requires authentication');await anon.close();
 console.log('BROWSER_COMPLETE '+checks.length);
}catch(e){checks.push({status:'FAIL',name:e.message});fs.writeFileSync(task+'/evidence/browser-results.json',JSON.stringify(checks,null,2));if(active){await active.screenshot({path:task+'/evidence/failure.png',fullPage:true}).catch(()=>{});console.log((await active.locator('body').innerText()).slice(-3500));}console.error(e);process.exitCode=1;}
finally{for(const c of contexts)await c.close();await browser.close();}
})();
