async (page) => {
    const origin='http://127.0.0.1:8097', evidence='/opt/lampp/htdocs/SMART-PETITION-BACKUP/docs/screenshots/campus_director_profile/';
    if(!page.url().startsWith(origin+'/')) throw Error('Isolated profile server required.');
    const browser=page.context().browser(), contexts=[],checks=[],errors=[];
    const check=(ok,label)=>{if(!ok)throw Error(label);checks.push(label);};
    async function login(username,password){
        const c=await browser.newContext();contexts.push(c);const p=await c.newPage();
        p.on('pageerror',e=>errors.push(e.message));
        await p.goto(origin+'/employee/employee_login.php');await p.locator('#user').fill(username);await p.locator('#password').fill(password);
        await Promise.all([p.waitForNavigation(),p.getByRole('button',{name:'Login',exact:true}).click()]);return p;
    }
    async function clickPost(p,button){await Promise.all([p.waitForNavigation(),button.click()]);}
    async function post(p,path,data){const csrf=await p.locator('[name="csrf"]').first().inputValue();return p.context().request.post(origin+path,{form:{csrf,...data},maxRedirects:0});}
    try{
        const accounting=await login('synthetic_accounting10','AccountingSynthetic!20261203');
        await accounting.goto(origin+'/accounting/accounting_payment.php?group_id=101');
        check((await post(accounting,'/accounting/process_payment.php',{assessment_id:'14',amount:'13392.00',or_number:'SYN-PROFILE-101'})).status()===303,'Prepare synthetic paid group through Accounting service');
        await accounting.goto(origin+'/workflow.php');
        const approval=accounting.locator('form').filter({has:accounting.locator('[name="group_id"][value="101"]')});
        await clickPost(accounting,approval.getByRole('button',{name:'Approve',exact:true}));
        const director=await login('outside_director','VisibilityChanged!20261203');
        check(!(await director.locator('body').innerText()).includes('SYN-FIN-G101'),'Initial department-9 dashboard excludes department-1 petition');
        await director.locator('#profileButton .student_container').click();
        check(await director.locator('#profileDropdown').getByRole('link',{name:'My Profile',exact:true}).count()===1,'One My Profile entry appears above Logout');
        check(await director.getByRole('button',{name:'Logout',exact:true}).isVisible(),'Logout remains in existing dropdown');
        await director.getByRole('link',{name:'My Profile',exact:true}).click();
        check(director.url().endsWith('/campusdirector/my_profile.php'),'Actual header My Profile click opens profile');
        check(await director.locator('#username').inputValue()==='outside_director' && await director.locator('#employee_number').inputValue()==='SYN-outside_director','Current username and employee number load');
        check(await director.locator('#department').inputValue()==='Synthetic Other Department' && await director.locator('#role').inputValue()==='Campus Director' && await director.locator('#status').inputValue()==='Active','Role, department and active status load');
        check(await director.locator('img[alt="Default profile picture"]').evaluate(i=>i.complete && i.naturalWidth>0),'Existing default profile picture loads');
        const options=await director.locator('#requested_department_id option').evaluateAll(items=>items.map(i=>({value:i.value,text:i.textContent})));
        check(options.some(i=>i.value==='1' && i.text==='Synthetic Computer Department') && options.some(i=>i.value==='9' && i.text==='Synthetic Other Department'),'Department selector reads actual isolated database departments');
        await director.locator('#first_name').fill('Bern');await director.locator('#last_name').fill('Synthetic Director');
        await clickPost(director,director.getByRole('button',{name:'Save personal information',exact:true}));await director.reload();
        check(await director.locator('#first_name').inputValue()==='Bern' && await director.locator('#last_name').inputValue()==='Synthetic Director','Authorized personal name changes persist after refresh');
        for(const extra of [{department_id:'1'},{role:'superadmin'},{is_active:'0'},{user_id:'108'},{employee_number:'OVERRIDE'},{email:'override@example.test'}]){
            const denied=await post(director,'/campusdirector/my_profile.php',{action:'save_personal',first_name:'Bern',last_name:'Synthetic Director',...extra});
            check(denied.status()===200 && (await denied.text()).includes('cannot be changed through My Profile'),'Protected self-modification rejected: '+Object.keys(extra)[0]);
        }
        const badDepartment=await post(director,'/campusdirector/my_profile.php',{action:'request_department',requested_department_id:'999999',reason:''});
        check((await badDepartment.text()).includes('Select an existing department'),'Nonexistent department request rejected');
        const missingCsrf=await director.context().request.post(origin+'/campusdirector/my_profile.php',{form:{action:'save_personal',first_name:'Invalid',last_name:'CSRF'}});
        check(missingCsrf.status()===419,'Profile POST without CSRF is rejected');
        await director.setViewportSize({width:1440,height:1050});
        await director.screenshot({path:evidence+'01_profile_desktop.png',fullPage:true});
        await director.locator('#requested_department_id').selectOption('1');await director.locator('#correctionReason').fill('Computer Department needed for synthetic BSIT approval testing.');
        await clickPost(director,director.getByRole('button',{name:'Request department correction',exact:true}));
        check(await director.locator('#department').inputValue()==='Synthetic Other Department' && (await director.locator('body').innerText()).includes('Pending'),'Request is pending and does not change effective department');
        const duplicate=await post(director,'/campusdirector/my_profile.php',{action:'request_department',requested_department_id:'1'});
        check((await duplicate.text()).includes('already awaiting Super Admin review'),'Duplicate pending correction request rejected');
        check((await director.context().request.get(origin+'/paos_document.php?group_id=101&mode=view')).status()===404,'Pending request does not grant PAOS access');
        await director.goto(origin+'/campusdirector/campusdirector_dashboard.php');
        check(!(await director.locator('body').innerText()).includes('SYN-FIN-G101'),'Pending request does not grant petition visibility');
        await director.goto(origin+'/campusdirector/my_profile.php');await director.setViewportSize({width:390,height:844});
        check(await director.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Profile has no mobile horizontal overflow');
        await director.locator('#correctionTitle').scrollIntoViewIfNeeded();await director.screenshot({path:evidence+'02_profile_mobile_pending.png'});
        const admin=await login('synthetic_superadmin12','AccountingSynthetic!20261203');await admin.goto(origin+'/superadmin/management.php?section=users');
        const requestRow=admin.locator('[data-correction-id]').filter({hasText:'outside_director'});
        check(await requestRow.count()===1 && (await requestRow.innerText()).includes('Synthetic Computer Department'),'Existing Super Admin employee page shows requested department and requesting employee');
        const requestId=await requestRow.getAttribute('data-correction-id');
        await requestRow.screenshot({path:evidence+'03_superadmin_correction_review.png'});
        const deniedAdmin=await post(director,'/superadmin/management_action.php',{action:'review_employee_department_correction',request_id:requestId,decision:'approved'});
        check(deniedAdmin.status()===403,'Director cannot call Super Admin correction handler');
        await clickPost(admin,requestRow.getByRole('button',{name:'Apply department',exact:true}));
        check((await admin.locator('body').innerText()).includes('Department correction applied'),'Actual Super Admin Apply button commits correction');
        const repeated=await post(admin,'/superadmin/management_action.php',{action:'review_employee_department_correction',section:'users',request_id:requestId,decision:'approved'});
        check(repeated.status()===303,'Repeated admin review returns through managed response');
        await admin.goto(origin+'/superadmin/management.php?section=users');
        check((await admin.locator('body').innerText()).includes('already reviewed'),'Repeated correction is rejected without a second application');
        await director.goto(origin+'/campusdirector/campusdirector_dashboard.php');
        check(director.url().includes('employee_login.php'),'Committed scope change invalidates old Director session');
        await director.locator('#user').fill('outside_director');await director.locator('#password').fill('VisibilityChanged!20261203');
        await clickPost(director,director.getByRole('button',{name:'Login',exact:true}));
        check((await director.locator('body').innerText()).includes('SYN-FIN-G101'),'Reauthenticated corrected Director sees eligible Stage-3 group');
        const detail=await director.goto(origin+'/campusdirector/view_petition.php?id=101');
        check(detail.status()===200 && await director.getByRole('button',{name:'Approve',exact:true}).isVisible(),'Corrected Director accesses pending Stage-3 details without approving');
        check((await director.context().request.get(origin+'/paos_document.php?group_id=101&mode=view')).status()===200,'Corrected Director gains authorized PAOS access');
        await director.goto(origin+'/campusdirector/my_profile.php');
        check(await director.locator('#department').inputValue()==='Synthetic Computer Department' && (await director.locator('body').innerText()).includes('Approved'),'Profile shows committed department and approved request');
        await director.locator('#requested_department_id').selectOption('9');await clickPost(director,director.getByRole('button',{name:'Request department correction',exact:true}));
        await admin.goto(origin+'/superadmin/management.php?section=users');
        const declineRow=admin.locator('[data-correction-id]').filter({hasText:'outside_director'});
        await clickPost(admin,declineRow.getByRole('button',{name:'Decline',exact:true}));
        await director.reload();
        check(await director.locator('#department').inputValue()==='Synthetic Computer Department' && (await director.locator('body').innerText()).includes('Rejected'),'Declining later request preserves current authorized department and session');
        await director.locator('#profileButton .student_container').click();await clickPost(director,director.getByRole('button',{name:'Logout',exact:true}));
        await director.goto(origin+'/campusdirector/my_profile.php');
        check(director.url().includes('employee_login.php'),'Actual Logout ends access to My Profile');
        const otherRole=await accounting.context().request.get(origin+'/campusdirector/my_profile.php');
        check(otherRole.status()===403,'Other employee roles cannot access Director profile');
        check(errors.length===0,'No application JavaScript exceptions');
        return {passed:checks.length,checks,errors,scope:'Authenticated synthetic accounts only; production accounts untouched.'};
    }finally{for(const c of contexts)await c.close();}
}
