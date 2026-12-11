async (page) => {
    const origin='http://127.0.0.1:8098', screenshots='/opt/lampp/htdocs/SMART-PETITION-BACKUP/docs/screenshots/campus_director_campus/';
    const browser=page.context().browser(), contexts=[], checks=[], errors=[], http=[];
    const check=(ok,label)=>{if(!ok)throw Error(label);checks.push(label);};
    async function login(username,password){
        const c=await browser.newContext();contexts.push(c);const p=await c.newPage();p.on('pageerror',e=>errors.push(e.message));
        await p.goto(origin+'/employee/employee_login.php');await p.locator('#user').fill(username);await p.locator('#password').fill(password);
        await click(p,p.getByRole('button',{name:'Login',exact:true}));return p;
    }
    async function click(p,button){const pending=p.waitForResponse(r=>r.request().method()==='POST');await Promise.all([p.waitForNavigation(),button.click()]);const r=await pending;http.push({path:new URL(r.url()).pathname,status:r.status()});return r;}
    async function post(p,path,data){const csrf=await p.locator('[name="csrf"]').first().inputValue();return p.context().request.post(origin+path,{form:{csrf,...data},maxRedirects:0});}
    const temporary='CampusInitial!20261203', permanent='CampusChanged!20261203';
    try{
        const admin=await login('synthetic_superadmin12','AccountingSynthetic!20261203');await admin.goto(origin+'/superadmin/management.php?section=users');
        const f=admin.locator('form.js_management_password_form').first();
        await f.locator('[name="role"]').selectOption('campus_director');
        check(await f.locator('[data-employee-department]').isHidden() && await f.locator('[name="department_id"]').isDisabled(),'Campus Director creation hides and disables department');
        for(const [key,value] of Object.entries({employee_number:'SYN-CAMPUS-NEW',first_name:'Synthetic',last_name:'Campus Director',email:'campus_new@example.test',username:'campus_new',password:temporary,confirm_password:temporary}))await f.locator('[name="'+key+'"]').fill(value);
        check((await click(admin,f.getByRole('button',{name:'Save User',exact:true}))).status()===303,'Actual Save User creates Director with no department');
        check((await admin.locator('body').innerText()).includes('Management record saved successfully'),'Creation reports committed success');
        const forged={action:'save_user',section:'users',employee_number:'SYN-CAMPUS-FORGED',first_name:'Synthetic',last_name:'Injected Department',email:'campus_forged@example.test',username:'campus_forged',role:'campus_director',department_id:'9',password:temporary,confirm_password:temporary};
        check((await post(admin,'/superadmin/management_action.php',forged)).status()===303,'Injected department submitted to Director creation for server-side NULL enforcement');
        check((await post(admin,'/superadmin/management_action.php',{...forged,employee_number:'SYN-DH-DENIED',email:'dh_denied@example.test',username:'dh_denied',role:'department_head',department_id:''})).status()===303,'Missing Department Head department receives managed response');
        await admin.reload();check((await admin.locator('body').innerText()).includes('Department Head requires a department'),'Server still rejects Department Head without department');
        await admin.goto(origin+'/superadmin/management.php?section=users&edit_user=109');
        check(await admin.locator('[data-employee-department]').isHidden() && await admin.locator('[name="username"]').inputValue()==='outside_director','Edit existing Director retains identity and hides obsolete department');
        await admin.setViewportSize({width:1440,height:1050});await admin.locator('.mgt_card').first().screenshot({path:screenshots+'01_superadmin_director_edit.png'});
        check((await click(admin,admin.getByRole('button',{name:'Save User',exact:true}))).status()===303,'Actual edit button saves Director with blank password');
        check((await admin.locator('body').innerText()).includes('Management record saved successfully'),'Edit reports committed success');
        const edited=await login('outside_director','VisibilityChanged!20261203');
        check(edited.url().includes('campusdirector_dashboard.php'),'Edited Director authenticates with unchanged password');
        const accounting=await login('synthetic_accounting10','AccountingSynthetic!20261203');
        await accounting.goto(origin+'/accounting/accounting_payment.php?group_id=102');
        for(let assessment=15;assessment<=22;assessment++)check((await post(accounting,'/accounting/process_payment.php',{assessment_id:String(assessment),amount:assessment===22?'518.63':'518.64',or_number:'SYN-CAMPUS-'+assessment})).status()===303,'Existing Accounting payment handler accepts synthetic allocation '+assessment);
        await accounting.goto(origin+'/workflow.php');
        const approval=accounting.locator('form').filter({has:accounting.locator('[name="group_id"][value="102"]')});
        check((await click(accounting,approval.getByRole('button',{name:'Approve',exact:true}))).status()===303,'Accounting approval routes paid department-9 group to Director');
        const director=await login('campus_new',temporary);
        check(director.url().includes('employee_changepass.php'),'New Director must change temporary password');
        await director.locator('[name="newpass"]').fill(permanent);await director.locator('[name="confirmnewpass"]').fill(permanent);
        await click(director,director.getByRole('button',{name:'Change Password',exact:true}));
        await director.goto(origin+'/campusdirector/campusdirector_dashboard.php');
        const dashboard=await director.locator('body').innerText();
        check(dashboard.includes('SYN-FIN-G101') && dashboard.includes('SYN-FIN-G102'),'NULL-department Director sees ready petitions from departments 1 and 9');
        check(!dashboard.includes('SYN-FIN-G103'),'Director dashboard excludes group without Accounting approval/payment');
        await director.setViewportSize({width:1440,height:1050});await director.screenshot({path:screenshots+'02_campus_dashboard.png',fullPage:true});
        await director.locator('#profileButton .student_container').click();
        check(await director.locator('#profileDropdown').getByRole('link',{name:'My Profile',exact:true}).isVisible(),'My Profile opens in existing header dropdown');
        check(await director.getByRole('button',{name:'Logout',exact:true}).isVisible(),'Logout remains in dropdown');
        await director.getByRole('link',{name:'My Profile',exact:true}).click();
        check(director.url().endsWith('/campusdirector/my_profile.php'),'Header My Profile click navigates');
        check(await director.locator('#campus').inputValue()==='Synthetic Campus' && await director.locator('#campus').getAttribute('readonly')!==null,'Assigned campus displays read-only');
        check(await director.locator('select,[name="department_id"],#department,#requested_department_id').count()===0 && !(await director.locator('main').innerText()).toLowerCase().includes('department'),'Profile has no department fields or correction requests');
        check(await director.locator('#username').inputValue()==='campus_new' && await director.locator('#employee_number').inputValue()==='SYN-CAMPUS-NEW','Profile loads account identifiers');
        await director.locator('#first_name').fill('Updated Synthetic');await click(director,director.getByRole('button',{name:'Save personal information',exact:true}));await director.reload();
        check(await director.locator('#first_name').inputValue()==='Updated Synthetic','Authorized personal information persists');
        for(const field of ['department_id','role','campus_id','is_active']){
            const rejected=await post(director,'/campusdirector/my_profile.php',{action:'save_personal',first_name:'Invalid',last_name:'Attempt',[field]:'9'});
            check((await rejected.text()).includes('cannot be changed through My Profile'),'Profile rejects forged '+field);
        }
        const correction=await post(director,'/campusdirector/my_profile.php',{action:'request_department',requested_department_id:'1'});
        check((await correction.text()).includes('Invalid profile action'),'Old department correction action is disabled');
        await director.setViewportSize({width:1440,height:1050});await director.screenshot({path:screenshots+'03_profile_desktop.png',fullPage:true});
        await director.setViewportSize({width:390,height:844});
        check(await director.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Profile has no horizontal overflow on mobile');
        await director.screenshot({path:screenshots+'04_profile_mobile.png',fullPage:true});
        await director.goto(origin+'/workflow.php');
        const queue=await director.locator('body').innerText();check(queue.includes('SYN-FIN-G101') && queue.includes('SYN-FIN-G102'),'Shared approval queue includes both authorized departments');
        for(const id of [101,102]){
            const detail=await director.goto(origin+'/campusdirector/view_petition.php?id='+id);
            check(detail.status()===200 && await director.getByRole('button',{name:'Approve',exact:true}).isVisible(),'Director accesses eligible department petition '+id);
            for(const mode of ['view','download']){
                const pdf=await director.context().request.get(origin+'/paos_document.php?group_id='+id+'&mode='+mode);
                check(pdf.status()===200 && pdf.headers()['content-type'].includes('application/pdf'),'Director PAOS '+mode+' works for '+id);
            }
        }
        const premature=await director.goto(origin+'/campusdirector/view_petition.php?id=103');check(premature.status()===403,'Premature Director details remain blocked');
        await director.goto(origin+'/workflow.php');
        check((await post(director,'/workflow.php',{group_id:'103',decision:'approved',remarks:'Synthetic premature'})).status()===200,'Premature approval receives validation response');
        const dh=await login('synthetic_department_head11','AccountingSynthetic!20261203');
        check((await dh.context().request.get(origin+'/paos_document.php?group_id=102&mode=view')).status()===404,'Department Head cannot view other-department PAOS');
        await dh.goto(origin+'/workflow.php');
        const denied=await post(dh,'/workflow.php',{group_id:'102',decision:'approved',remarks:'Synthetic cross-department attempt'});
        check((await denied.text()).includes('not authorized to review petitions for this department'),'Department Head cross-department approval remains blocked');
        const vpaa=await login('visibility_vpaa','VisibilityChanged!20261203');await vpaa.goto(origin+'/workflow.php');
        check(!(await vpaa.locator('body').innerText()).includes('SYN-FIN-G101'),'VPAA waits for Director decision');
        await director.goto(origin+'/campusdirector/view_petition.php?id=101');await director.locator('[name="remarks"]').fill('Synthetic campus-wide Director decision');
        check((await click(director,director.getByRole('button',{name:'Approve',exact:true}))).status()===303,'Director actual approval click succeeds with NULL department');
        await director.goto(origin+'/workflow.php');
        const duplicate=await post(director,'/workflow.php',{group_id:'101',decision:'approved',remarks:'Synthetic duplicate'});
        check((await duplicate.text()).includes('not awaiting your approval stage'),'Duplicate Director approval remains blocked');
        await vpaa.goto(origin+'/workflow.php?group_id=101');check((await vpaa.locator('body').innerText()).includes('SYN-FIN-G101') && await vpaa.getByRole('button',{name:'Approve',exact:true}).isVisible(),'Director approval routes to existing VPAA queue');
        await director.goto(origin+'/campusdirector/my_profile.php');await director.locator('#profileButton .student_container').click();await click(director,director.getByRole('button',{name:'Logout',exact:true}));
        await director.goto(origin+'/campusdirector/my_profile.php');check(director.url().includes('employee_login.php'),'Actual Logout ends profile access');
        check(errors.length===0,'No JavaScript exceptions during authenticated clicks');
        return {passed:checks.length,checks,http,errors,scope:'Isolated synthetic database; no production approvals or account changes'};
    } finally {for(const context of contexts)await context.close();}
}
