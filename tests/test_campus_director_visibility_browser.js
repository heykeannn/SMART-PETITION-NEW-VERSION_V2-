async (page) => {
    const origin='http://127.0.0.1:8096';
    if(!page.url().startsWith(origin+'/')) throw Error('Isolated Director visibility server required.');
    const browser=page.context().browser(), checks=[], contexts=[], http=[];
    const check=(ok,label)=>{if(!ok)throw Error(label);checks.push(label);};
    const temporary='VisibilityInitial!20261203', permanent='VisibilityChanged!20261203';
    async function login(username,password) {
        const context=await browser.newContext(); contexts.push(context);
        const p=await context.newPage();
        await p.goto(origin+'/employee/employee_login.php');
        await p.locator('#user').fill(username); await p.locator('#password').fill(password);
        await Promise.all([p.waitForNavigation(),p.getByRole('button',{name:'Login',exact:true}).click()]);
        return p;
    }
    async function postClick(p,button) {
        const response=p.waitForResponse(r=>r.request().method()==='POST');
        await Promise.all([p.waitForNavigation(),button.click()]);
        const r=await response;http.push({path:new URL(r.url()).pathname,status:r.status()});
        return r;
    }
    async function provision(admin,username,role,department) {
        await admin.goto(origin+'/superadmin/management.php?section=users');
        const f=admin.locator('form.js_management_password_form').first();
        for(const [name,value] of Object.entries({employee_number:'SYN-'+username,first_name:'Synthetic',last_name:username,email:username+'@example.test',username,password:temporary,confirm_password:temporary}))
            await f.locator('[name="'+name+'"]').fill(value);
        await f.locator('[name="role"]').selectOption(role);
        await f.locator('[name="department_id"]').selectOption(String(department));
        check((await postClick(admin,f.getByRole('button',{name:'Save User',exact:true}))).status()===303,'Super Admin creates '+username+' through existing authenticated handler');
        const p=await login(username,temporary);
        check(p.url().includes('employee_changepass.php'),'Mandatory first password change enforced for '+username);
        await p.locator('[name="newpass"]').fill(permanent);await p.locator('[name="confirmnewpass"]').fill(permanent);
        await postClick(p,p.getByRole('button',{name:'Change Password',exact:true}));
        return p;
    }
    try {
        const accounting=await login('synthetic_accounting10','AccountingSynthetic!20261203');
        await accounting.goto(origin+'/accounting/accounting_payment.php?group_id=100');
        const csrf=await accounting.locator('[name="csrf"]').first().inputValue();
        const payment=await accounting.context().request.post(origin+'/accounting/process_payment.php',{
            form:{csrf,assessment_id:'13',amount:'12834.00',or_number:'SYN-VISIBILITY-100'},maxRedirects:0});
        check(payment.status()===303,'Synthetic payment recorded through authorized Accounting service');
        await accounting.goto(origin+'/workflow.php');
        const af=accounting.locator('form').filter({has:accounting.locator('[name="group_id"][value="100"]')});
        check((await postClick(accounting,af.getByRole('button',{name:'Approve',exact:true}))).status()===303,'Accounting explicitly approves synthetic group through real HTTP workflow');
        const admin=await login('synthetic_superadmin12','AccountingSynthetic!20261203');
        const director=await provision(admin,'late_director','campus_director',1);
        await director.goto(origin+'/campusdirector/campusdirector_dashboard.php');
        check((await director.locator('body').innerText()).includes('SYN-FIN-G100'),'Director created after Accounting approval sees existing pending group');
        await director.goto(origin+'/campusdirector/view_petition.php?id=100');
        check((await director.locator('body').innerText()).includes('SYN-FIN-G100'),'Correctly scoped Director accesses petition details');
        const paos=await director.context().request.get(origin+'/paos_document.php?group_id=100&mode=view');
        check(paos.status()===200 && paos.headers()['content-type'].includes('application/pdf'),'Authorized Director accesses existing Accounting PAOS');
        const outside=await provision(admin,'outside_director','campus_director',9);
        await outside.goto(origin+'/campusdirector/campusdirector_dashboard.php');
        check(!(await outside.locator('body').innerText()).includes('SYN-FIN-G100'),'Other-department Director cannot see group on dashboard');
        const detail=await outside.goto(origin+'/campusdirector/view_petition.php?id=100');
        check(detail.status()===404,'Other-department petition details are denied');
        const deniedPdf=await outside.context().request.get(origin+'/paos_document.php?group_id=100&mode=view');
        check(deniedPdf.status()===403 || deniedPdf.status()===404,'Other-department PAOS is denied');
        await outside.goto(origin+'/workflow.php');
        check(!(await outside.locator('body').innerText()).includes('SYN-FIN-G100'),'Shared approval queue applies Director department scope');
        const denialCsrf=await outside.locator('[name="csrf"]').first().inputValue();
        const deniedApproval=await outside.context().request.post(origin+'/workflow.php',{form:{csrf:denialCsrf,group_id:'100',decision:'approved',remarks:'Synthetic out-of-scope attempt'},maxRedirects:0});
        check(deniedApproval.status()===200 && (await deniedApproval.text()).includes('not authorized to review petitions for this department'),'Forged cross-department POST is rejected by server-owned scope');
        const vpaa=await provision(admin,'visibility_vpaa','vpaa',1);
        const president=await provision(admin,'visibility_president','university_president',1);
        await vpaa.goto(origin+'/vicepresident/vicepresident_dashboard.php');
        check(!(await vpaa.locator('body').innerText()).includes('SYN-FIN-G100'),'VPAA cannot act before Campus Director approval');
        await president.goto(origin+'/president/president_dashboard.php');
        check(!(await president.locator('body').innerText()).includes('SYN-FIN-G100'),'President cannot act before VPAA approval');
        await director.goto(origin+'/campusdirector/view_petition.php?id=100');
        const directorCsrf=await director.locator('[name="csrf"]').first().inputValue();
        await director.locator('[name="remarks"]').fill('Synthetic scoped Director review');
        check((await postClick(director,director.getByRole('button',{name:'Approve',exact:true}))).status()===303,'New Director approves through actual authenticated button');
        const duplicate=await director.context().request.post(origin+'/campusdirector/view_petition.php?id=100',{
            form:{csrf:directorCsrf,action:'decide_group',decision:'approved',remarks:'Synthetic duplicate'},maxRedirects:0});
        check(duplicate.status()===200 && (await duplicate.text()).includes('not awaiting your approval stage'),'Duplicate Campus Director decision is rejected');
        await vpaa.goto(origin+'/vicepresident/vicepresident_dashboard.php');
        check((await vpaa.locator('body').innerText()).includes('SYN-FIN-G100'),'Campus Director approval makes group visible to VPAA');
        await vpaa.goto(origin+'/workflow.php?group_id=100');
        check((await postClick(vpaa,vpaa.getByRole('button',{name:'Approve',exact:true}))).status()===303,'VPAA approves through existing authenticated workflow');
        await president.goto(origin+'/president/president_dashboard.php');
        check((await president.locator('body').innerText()).includes('SYN-FIN-G100'),'VPAA approval makes group visible to President');
        await president.goto(origin+'/workflow.php?group_id=100');
        check((await postClick(president,president.getByRole('button',{name:'Approve',exact:true}))).status()===303,'President completes sequential synthetic approval');
        return {passed:checks.length,checks,http,scope:'Synthetic database only; no production approval or payment actions'};
    } finally { for(const context of contexts) await context.close(); }
}
