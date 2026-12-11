async(page)=>{
    const origin='http://127.0.0.1:8098',screenshots='/opt/lampp/htdocs/SMART-PETITION-BACKUP/docs/screenshots/dynamic_stakeholder_visibility/';
    const groups=[110,111]; // IDs of this isolated fixture's Super Admin-created batches only.
    const contexts=[],checks=[],errors=[],http=[],browser=page.context().browser();
    const check=(ok,label)=>{if(!ok)throw Error(label);checks.push(label);};
    async function login(username,password){const c=await browser.newContext();contexts.push(c);const p=await c.newPage();p.on('pageerror',e=>errors.push(e.message));await p.goto(origin+'/employee/employee_login.php');await p.locator('#user').fill(username);await p.locator('#password').fill(password);await click(p,p.getByRole('button',{name:'Login',exact:true}));return p;}
    async function click(p,button){const pending=p.waitForResponse(r=>r.request().method()==='POST',{timeout:10000});const [,,r]=await Promise.all([p.waitForNavigation({timeout:10000}),button.click({timeout:10000}),pending]);http.push({path:new URL(r.url()).pathname,status:r.status()});return r;}
    async function post(p,path,data){const csrf=await p.locator('[name=csrf]').first().inputValue();return p.context().request.post(origin+path,{form:{csrf,...data},maxRedirects:0});}
    const card=async(p,id)=>{ await p.locator('.skeleton_content').waitFor({state:'visible'}); await p.waitForFunction(key=>!document.querySelector('#'+key+' h2')?.hasAttribute('aria-label'),id); return Number(await p.locator('#'+id+' h2').innerText()); };
    const pending=async(p,n,affected,label)=>{check(await card(p,'card2')===n && await card(p,'card4')===affected,label);};
    const rowFor=(p,id)=>p.locator('.reports_table tbody tr').filter({has:p.locator('a[href$="='+id+'"]')});
    async function queue(p,id){await p.goto(origin+'/workflow.php?group_id='+id);return p.locator('form[data-approval-form]').filter({has:p.locator('[name=group_id][value="'+id+'"]')});}
    try{
        const director=await login('dynamic_director','DynamicChanged!20261203');
        await pending(director,1,1,'Initial Director counters show only eligible older Accounting-approved group');
        const vpaa=await login('visibility_vpaa','VisibilityChanged!20261203');await pending(vpaa,0,0,'VPAA starts with no premature pending groups');
        const president=await login('visibility_president','VisibilityChanged!20261203');await pending(president,0,0,'President starts with no premature pending groups');
        const dh=await login('synthetic_department_head11','AccountingSynthetic!20261203');
        const dhOther=await login('dynamic_department_head','DynamicSynthetic!20261203');
        const accounting=await login('synthetic_accounting10','AccountingSynthetic!20261203');
        for(const [id,head,faculty] of [[groups[0],dh,20],[groups[1],dhOther,40]]){
            await head.goto(origin+'/department_head/view_petition.php?id='+id);
            const pre=await director.context().request.get(origin+'/campusdirector/view_petition.php?id='+id);check(pre.status()===403,'Director cannot open new batch before preceding approvals: '+id);
            const verify=head.locator('form').filter({has:head.locator('[name=action][value=verify_document]')}).first();
            const documentId=await verify.locator('[name=document_id]').inputValue();
            check((await post(head,'/department_head/view_petition.php?id='+id,{action:'assign_instructor',faculty_id:String(faculty)})).status()===303,'Department Head assigns authorized instructor: '+id);
            check((await post(head,'/department_head/view_petition.php?id='+id,{action:'verify_document',document_id:documentId,doc_status:'verified'})).status()===303,'Department Head verifies synthetic original evidence: '+id);
            await head.reload();
            const form=head.locator('form').filter({has:head.locator('[name=action][value=decide_group]')});
            check((await click(head,form.getByRole('button',{name:'Approve Petition Group',exact:true}))).status()===303,'Actual Department Head approval creates independent PAOS V1: '+id);
            await accounting.goto(origin+'/accounting/accounting_assessments.php?id='+id);
            if(await accounting.locator('#subjectTypeInput').count())await accounting.locator('#subjectTypeInput').selectOption('LEC');
            await accounting.locator('#weeksInput').fill('6');
            check((await click(accounting,accounting.getByRole('button',{name:'Calculate & Save Draft',exact:true}))).status()===303,'Existing Accounting draft saves: '+id);
            check((await click(accounting,accounting.getByRole('button',{name:'Publish Assessment to Students',exact:true}))).status()===303,'Existing Accounting publication creates PAOS V2: '+id);
            await director.reload();check(await card(director,'card2')===1+groups.indexOf(id),'Assessment publication alone does not route prematurely: '+id);
            await accounting.goto(origin+'/accounting/accounting_payment.php?group_id='+id);
            const payment=accounting.locator('form.or_form');await payment.locator('[name=or_number]').fill('DYN-OR-'+id);
            check((await click(accounting,payment.getByRole('button'))).status()===303,'Authorized Accounting payment verification succeeds: '+id);
            const af=await queue(accounting,id);
            check((await click(accounting,af.getByRole('button',{name:'Approve',exact:true}))).status()===303,'Explicit Accounting approval creates PAOS V3 and routes automatically: '+id);
            await director.goto(origin+'/campusdirector/campusdirector_dashboard.php');
            check(await rowFor(director,id).count()===1,'New future batch appears dynamically after Accounting commit: '+id);
        }
        await pending(director,3,3,'Director counts all three independent pending batches across departments/programs/terms');
        check(await card(director,'card3')===1,'Director history count includes pre-existing acted-on batch');
        const tableRows=director.locator('.reports_table tbody tr').filter({has:director.locator('.ref_code')});
        check(await tableRows.count()===4,'Director list agrees with pending plus historical counters');
        const search=director.getByRole('textbox',{name:'Search reference or subject'});await search.fill('DYN-110');
        check(await tableRows.filter({visible:true}).count()===1,'Subject search narrows authorized rows');await search.fill('');
        await director.locator('#statusFilter').selectOption('AWAITING MY APPROVAL');check(await tableRows.filter({visible:true}).count()===3,'Pending status filter agrees with counter');
        await director.locator('#statusFilter').selectOption('FULLY APPROVED');check(await tableRows.filter({visible:true}).count()===1,'History status filter remains available');await director.locator('#statusFilter').selectOption('');
        check((await director.locator('.footer_info').innerText()).includes('4 of 4') && await director.locator('.page_num').innerText()==='1 / 1','Footer reports actual eligible count and page total');
        await director.setViewportSize({width:1440,height:1050});await director.screenshot({path:screenshots+'01_director_multiple_pending.png',fullPage:true});
        await director.goto(origin+'/workflow.php');check(await director.locator('form[data-approval-form]').count()===3,'Shared Director queue uses same three pending groups');
        for(const id of groups){
            for(const mode of ['view','download']){const r=await director.context().request.get(origin+'/paos_document.php?group_id='+id+'&mode='+mode);check(r.status()===200 && r.headers()['content-type'].includes('application/pdf'),'Director PAOS '+mode+' authorized for batch '+id);}
        }
        check((await dh.context().request.get(origin+'/department_head/view_petition.php?id='+groups[1])).status()===404,'Department Head cannot open another department');
        check((await dh.context().request.get(origin+'/paos_document.php?group_id='+groups[1]+'&mode=view')).status()===404,'Department Head PAOS boundary remains enforced');
        await dh.goto(origin+'/workflow.php');
        const cross=await post(dh,'/workflow.php',{group_id:String(groups[1]),decision:'approved',remarks:'Synthetic unauthorized attempt'});check((await cross.text()).includes('not authorized to review petitions for this department'),'Forged Department Head cross-department approval is rejected');
        await president.goto(origin+'/workflow.php');
        const premature=await post(president,'/workflow.php',{group_id:String(groups[0]),decision:'approved',remarks:'Synthetic premature attempt'});check((await premature.text()).includes('not awaiting your approval stage'),'President cannot skip Director or VPAA');
        check((await vpaa.context().request.get(origin+'/paos_document.php?group_id='+groups[0]+'&mode=view')).status()===404,'VPAA PAOS remains unavailable before Director approval');
        await director.goto(origin+'/campusdirector/view_petition.php?id='+groups[0]);
        check((await click(director,director.getByRole('button',{name:'Approve',exact:true}))).status()===303,'Actual Director approval click advances new batch to VPAA');
        await director.goto(origin+'/campusdirector/campusdirector_dashboard.php');await pending(director,2,2,'Approved batch leaves Director pending count; other batches remain independent');
        await director.goto(origin+'/workflow.php');check(await director.locator('form[data-approval-form]').count()===2,'Approved batch leaves Director actionable queue');
        const duplicate=await post(director,'/workflow.php',{group_id:String(groups[0]),decision:'approved',remarks:'Synthetic duplicate'});check((await duplicate.text()).includes('not awaiting your approval stage'),'Duplicate executive decision is rejected');
        await vpaa.goto(origin+'/vicepresident/vicepresident_dashboard.php');await pending(vpaa,1,1,'Director commit makes one new batch visible to VPAA');
        await vpaa.setViewportSize({width:1440,height:1050});await vpaa.screenshot({path:screenshots+'02_vpaa_pending.png',fullPage:true});
        const vf=await queue(vpaa,groups[0]);check(await vf.count()===1,'VPAA Open/queue details resolve authorized current stage');
        check((await click(vpaa,vf.getByRole('button',{name:'Approve',exact:true}))).status()===303,'Actual VPAA approval generates V5 and routes to President');
        await vpaa.goto(origin+'/vicepresident/vicepresident_dashboard.php');await pending(vpaa,0,0,'VPAA pending counter clears after committed action');
        await president.goto(origin+'/president/president_dashboard.php');await pending(president,1,1,'VPAA commit makes batch visible to President');
        await president.setViewportSize({width:1440,height:1050});await president.screenshot({path:screenshots+'03_president_pending.png',fullPage:true});
        const pf=await queue(president,groups[0]);check((await click(president,pf.getByRole('button',{name:'Approve',exact:true}))).status()===303,'Actual President final approval completes normal workflow and PAOS V6');
        await president.goto(origin+'/president/president_dashboard.php');await pending(president,0,0,'Final approval clears President pending counter');
        for(const [p,path] of [[director,'campusdirector/campusdirector_dashboard.php'],[vpaa,'vicepresident/vicepresident_dashboard.php'],[president,'president/president_dashboard.php']]){
            await p.goto(origin+'/'+path);check((await rowFor(p,groups[0]).innerText()).includes('FULLY APPROVED'),'Completed action remains in authorized role history: '+path);
            await queue(p,groups[0]);check(await p.locator('form[data-approval-form]').count()===0,'Historical details provide no second decision form: '+path);
            const r=await p.context().request.get(origin+'/paos_document.php?group_id='+groups[0]+'&mode=view&version=6');check(r.status()===200,'Authorized role retains final PAOS access: '+path);
        }
        await director.goto(origin+'/campusdirector/view_petition.php?id='+groups[1]);await director.locator('[name=remarks]').fill('Synthetic authorized rejection after academic and financial review.');
        check((await click(director,director.getByRole('button',{name:'Reject',exact:true}))).status()===303,'Actual authorized Director Reject click affects only its batch');
        await director.goto(origin+'/campusdirector/campusdirector_dashboard.php');await pending(director,1,1,'Rejection clears only that batch; older pending batch remains visible');
        check(errors.length===0,'No JavaScript exceptions during multi-stakeholder dashboard actions');
        return {ok:true,passed:checks.length,checks,http,groups,errors};
    }catch(e){return {ok:false,passed:checks.length,checks,http,groups,error:e.message,errors};}
    finally{for(const c of contexts)await c.close();}
}
