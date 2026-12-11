async (page) => {
    // Run through Playwright MCP against the dedicated synthetic server only.
    const origin = 'http://127.0.0.1:8094';
    if (!page.url().startsWith(origin + '/')) throw new Error('Isolated server required');
    const evidence = '/opt/lampp/htdocs/SMART-PETITION-BACKUP/docs/screenshots/accounting_subject_type/';
    const checks = [], http = [], errors = [];
    const check = (ok,label) => { if (!ok) throw new Error(label); checks.push(label); };
    page.on('pageerror', error => errors.push(error.message));
    const save = () => page.getByRole('button',{name:'Calculate & Save Draft',exact:true});
    async function open(id) { await page.goto(origin+'/accounting/accounting_assessments.php?id='+id); }
    async function clickPost(button) {
        const response = page.waitForResponse(r => r.request().method()==='POST' && r.url().includes('accounting_assessments.php'));
        await Promise.all([page.waitForNavigation(),button.click()]);
        const result = await response;
        http.push({url:result.url(),status:result.status()});
        return result;
    }
    await page.setViewportSize({width:1440,height:1050});
    await open(100);
    check(await page.locator('#subjectTypeInput').inputValue()==='', 'Unresolved type has a selector with no automatic default');
    check(await save().isVisible() && !await save().isEnabled(), 'Calculate button remains visible and disabled without required inputs');
    await page.locator('#weeksInput').fill('6');
    check(!await save().isEnabled(), 'Weeks alone cannot bypass explicit classification');
    await page.locator('#subjectTypeInput').selectOption('LEC');
    check(await page.locator('#subjectMultiplier').innerText()==='1.15' && await page.locator('#totalPreview').innerText()==='₱12,834.00', 'Lecture preview applies 1.15 and PHP 12,834.00');
    await page.locator('#subjectTypeInput').selectOption('LAB');
    check(await page.locator('#subjectMultiplier').innerText()==='1.20' && await page.locator('#totalPreview').innerText()==='₱13,392.00', 'Changing type updates Laboratory preview to 1.20 and PHP 13,392.00');
    await page.locator('#subjectTypeInput').selectOption('LEC');
    for (const value of ['', '0','-1','1.5','65536']) {
        await page.locator('#weeksInput').fill(value);
        check(!await save().isEnabled(),'Invalid weeks blocked in browser: '+JSON.stringify(value));
    }
    await page.locator('#weeksInput').fill('6');
    check(await save().isEnabled(),'Valid financial inputs enable Calculate & Save Draft');
    await page.screenshot({path:evidence+'01_lecture_preview_desktop.png',fullPage:true});
    await page.setViewportSize({width:390,height:844});
    check(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth),'Financial computation has no mobile horizontal overflow');
    await page.screenshot({path:evidence+'02_lecture_preview_mobile.png',fullPage:true});
    await page.setViewportSize({width:1440,height:1050});
    await page.evaluate(() => {
        const form=document.getElementById('assessmentForm');
        for(const [name,value] of Object.entries({subject_multiplier:'9.99',total_amount:'0.01',rate_amount:'0.01',subject_units:'999.9',student_count:'999'})) {
            const input=document.createElement('input'); input.type='hidden'; input.name=name; input.value=value; form.appendChild(input);
        }
    });
    check((await clickPost(save())).status()===303,'Actual Calculate & Save Draft click returns HTTP 303');
    check((await page.locator('body').innerText()).includes('Formula-based assessment draft saved.'),'Actual save displays successful committed draft confirmation');
    await page.reload();
    check(await page.locator('#subjectTypeInput').inputValue()==='LEC' && await page.locator('#weeksInput').inputValue()==='6' && await page.locator('#totalPreview').innerText()==='₱12,834.00','Saved classification and server-computed values persist after refresh despite tampered client amounts');
    await page.screenshot({path:evidence+'03_saved_draft.png',fullPage:true});
    check((await clickPost(page.getByRole('button',{name:'Publish Assessment to Students',exact:true}))).status()===303,'Actual Publish Assessment click returns HTTP 303');
    check((await page.locator('body').innerText()).includes('Assessment published and PAOS financial fields updated.'),'Assessment publication succeeds');
    await page.screenshot({path:evidence+'04_published_lecture.png',fullPage:true});
    const pdfLink = page.getByRole('link',{name:'View PAOS',exact:true});
    const pdfUrl = await pdfLink.getAttribute('href');
    const popupPromise=page.context().waitForEvent('page');
    await pdfLink.click();
    const popup=await popupPromise;
    await popup.waitForLoadState('load').catch(()=>{});
    check(popup.url().includes('paos_document.php?group_id=100'),'Actual View PAOS click opens the authenticated document');
    // Headless Chromium may not paint its PDF viewer; verify delivery and downloaded content separately.
    const pdf=await page.context().request.get(origin+pdfUrl);
    const bytes=await pdf.body();
    check(pdf.status()===200 && pdf.headers()['content-type'].includes('application/pdf') && bytes.subarray(0,5).toString()==='%PDF-','Authenticated PAOS returns HTTP 200 with valid PDF bytes');
    await popup.close();
    const downloadPromise=page.waitForEvent('download');
    await page.getByRole('link',{name:'Download PDF',exact:true}).click();
    const download=await downloadPromise;
    await download.saveAs(evidence+'07_lecture_paos.pdf');
    for(const [id,type,total] of [[101,'LAB','₱13,392.00'],[102,'LEC','₱4,149.11']]) {
        await open(id);
        await page.locator('#subjectTypeInput').selectOption(type);
        await page.locator('#weeksInput').fill('6');
        check(await page.locator('#totalPreview').innerText()===total,'Exact browser total for group '+id);
        if(id===101) await page.screenshot({path:evidence+'06_laboratory_preview.png',fullPage:true});
        if(id===102) check(await page.locator('#allocationPreview').innerText()==='₱518.64 × 7; ₱518.63 × 1','Multiple-petitioner preview preserves remainder cents');
        await clickPost(save());
        await page.reload();
        check(await page.locator('#subjectTypeInput').inputValue()===type,'Saved type persists for group '+id);
        await clickPost(page.getByRole('button',{name:'Publish Assessment to Students',exact:true}));
        check((await page.locator('body').innerText()).includes('Assessment published and PAOS financial fields updated.'),'Browser publication succeeds for group '+id);
    }
    await open(103);
    check(!await save().isEnabled() && (await page.locator('#calculationHelp').innerText()).includes('both lecture and laboratory'),'Mixed subjects remain blocked for policy clarification');
    await open(104);
    check(await page.locator('#subjectTypeInput').count()===0 && await page.locator('#confirmedSubjectType').innerText()==='LEC','Existing valid component classification cannot be overridden through a selector');
    await open(105);
    check(!await save().isEnabled() && (await page.locator('#calculationHelp').innerText()).includes('positive instructor hourly rate'),'Missing instructor rate blocks browser calculation');
    await open(107);
    check(!await save().isEnabled() && (await page.locator('#calculationHelp').innerText()).includes('eligible petitioner'),'Zero eligible petitioners block browser calculation');
    await open(108);
    check(!await save().isEnabled() && (await page.locator('#calculationHelp').innerText()).includes('valid exact subject identity'),'Missing program association remains blocked');
    await open(106);
    const rejected=await page.evaluate(async()=> {
        const form=document.getElementById('assessmentForm');
        const payload=new FormData(form); payload.set('subject_type','LEC'); payload.set('weeks','0');
        const response=await fetch(location.href,{method:'POST',body:payload});
        return {status:response.status,text:await response.text()};
    });
    check(rejected.status===200 && rejected.text.includes('Enter a positive whole number of weeks'),'Manipulated invalid POST displays the exact server validation error');
    // Login as a different synthetic role; the normal authentication/authorization guards remain active.
    await page.goto(origin+'/employee/employee_login.php');
    const separate = await page.context().browser().newContext();
    const deniedPage=await separate.newPage();
    await deniedPage.goto(origin+'/employee/employee_login.php');
    await deniedPage.locator('#user').fill('synthetic_department_head11');
    await deniedPage.locator('#password').fill('AccountingSynthetic!20261203');
    await Promise.all([deniedPage.waitForNavigation(),deniedPage.getByRole('button',{name:'Login',exact:true}).click()]);
    const denial=await deniedPage.goto(origin+'/accounting/accounting_assessments.php?id=106');
    check(denial.status()===403,'Authenticated non-Accounting role is denied HTTP 403');
    await separate.close();
    check(errors.length===0,'No application JavaScript exceptions during authenticated checks');
    await open(100);
    return {passed:checks.length,checks,http,errors};
}
