async(page)=>{
    const origin='http://127.0.0.1:8098',browser=page.context().browser(),contexts=[],checks=[];
    const check=(ok,label)=>{if(!ok)throw Error(label);checks.push(label);};
    const login=async(username,password)=>{const c=await browser.newContext();contexts.push(c);const p=await c.newPage();await p.goto(origin+'/employee/employee_login.php');await p.locator('#user').fill(username);await p.locator('#password').fill(password);await Promise.all([p.waitForNavigation(),p.getByRole('button',{name:'Login',exact:true}).click()]);return p;};
    const click=async(p,b)=>{await Promise.all([p.waitForNavigation(),b.click()]);};
    try{
        const admin=await login('synthetic_superadmin12','AccountingSynthetic!20261203');await admin.goto(origin+'/superadmin/management.php?section=users');
        const f=admin.locator('form.js_management_password_form').first();
        for(const [key,value] of Object.entries({employee_number:'DYN-DIRECTOR',first_name:'Dynamic',last_name:'Campus Director',email:'dynamic_director@example.test',username:'dynamic_director',password:'DynamicInitial!20261203',confirm_password:'DynamicInitial!20261203'}))await f.locator('[name="'+key+'"]').fill(value);
        await f.locator('[name="role"]').selectOption('campus_director');
        check(await f.locator('[data-employee-department]').isHidden(),'New Director creation requires no department');
        await click(admin,f.getByRole('button',{name:'Save User',exact:true}));check((await admin.locator('body').innerText()).includes('Management record saved successfully'),'Authenticated Super Admin creates new stakeholder after existing petitions');
        const director=await login('dynamic_director','DynamicInitial!20261203');check(director.url().includes('employee_changepass.php'),'Mandatory temporary password change preserved');
        await director.locator('[name="newpass"]').fill('DynamicChanged!20261203');await director.locator('[name="confirmnewpass"]').fill('DynamicChanged!20261203');await click(director,director.getByRole('button',{name:'Change Password',exact:true}));
        check((await director.locator('body').innerText()).includes('SYN-FIN-G101'),'New stakeholder receives an older eligible pending petition');
        const groups=[];
        for(const [program,identity,term] of [[1,101,1],[9,110,2]]){
            await admin.goto(origin+'/superadmin/subject_prerequisite_management.php?program_id='+program);
            const csrf=await admin.locator('[name=csrf]').first().inputValue();
            const r=await admin.context().request.post(origin+'/superadmin/subject_prerequisite_management.php',{form:{csrf,action:'create_petition_batch',program_id:String(program),program_subject_identity_id:String(identity),semester_id:String(term)}});
            const text=await r.text(),match=text.match(/Open petition batch #(\d+) created/);
            check(r.status()===200 && Boolean(match),'Super Admin authorizes new open batch for program '+program+', term '+term);
            groups.push(Number(match[1]));
        }
        return {passed:checks.length,checks,groups};
    }finally{for(const c of contexts)await c.close();}
}
