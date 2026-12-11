// Run only against the dedicated synthetic PAOS fixture on ports 8098/8099.
async (page) => {
    const browser = page.context().browser(), contexts = [], checks = [], errors = [];
    const screenshots = '/opt/lampp/htdocs/SMART-PETITION-BACKUP/docs/screenshots/student_final_paos/';
    const check = (ok, message) => { if (!ok) throw Error(message); checks.push(message); };
    async function login(number, port = 8098) {
        const context = await browser.newContext({viewport: {width: 1440, height: 1000}, acceptDownloads: true});
        contexts.push(context);
        const p = await context.newPage();
        p.on('pageerror', error => errors.push(error.message));
        await p.goto(`http://127.0.0.1:${port}/student/student_login.php`);
        await p.locator('#student_number').fill(number);
        await p.locator('#password').fill('StudentPaosSynthetic!20261203');
        await Promise.all([p.waitForNavigation(), p.getByRole('button', {name: 'LOGIN', exact: true}).click()]);
        await p.goto(`http://127.0.0.1:${port}/student/student_myPetition.php`);
        check(p.url().endsWith('/student/student_myPetition.php'), `Authenticated synthetic student ${number}, policy port ${port}`);
        return p;
    }
    const endpoint = (group, mode = 'view', version = 6, port = 8098) => `http://127.0.0.1:${port}/paos_document.php?group_id=${group}&mode=${mode}&version=${version}`;
    try {
        const member = await login('SYN-100');
        check(JSON.stringify(await member.locator('thead th').allTextContents()).replace(/\s/g, '') === JSON.stringify(['Reference','Subject','Petitioners','Instructor','Status','Action']).replace(/\s/g, ''), 'Existing six table columns retained');
        const row = member.locator('tbody tr').filter({has: member.locator('a[href="view_petition.php?id=23"]')});
        check(await row.getByRole('link', {name:'Open', exact:true}).count() === 1, 'Existing Open button retained');
        check(await row.locator('td').count() === 6 && await row.locator('td').last().locator('a').count() === 3, 'Only two icon links added beside Open in existing Action cell');
        check(await row.locator('.paos_icon_action').count() === 2, 'Approved member receives both icons');
        check(!(await row.innerText()).includes('privacy authorization'), 'Release warning replaced by icons when authorized');
        const view = row.getByRole('link', {name:'View Final PAOS (opens in a new tab)', exact:true});
        const download = row.getByRole('link', {name:'Download Final PAOS PDF', exact:true});
        check(await view.getAttribute('title') !== null && await download.getAttribute('title') === 'Download Approved PAOS', 'View tooltip and requested Download Approved PAOS tooltip are present');
        check(await download.evaluate(el => getComputedStyle(el).borderTopColor === 'rgb(128, 0, 32)'), 'Download icon button uses the maroon system theme');
        check(await row.locator('.paos_icon_action img').evaluateAll(imgs => imgs.every(img => img.complete && img.naturalWidth > 0)), 'Both local SVG assets load');
        const [popup, pdfResponse] = await Promise.all([
            member.waitForEvent('popup'),
            member.context().waitForEvent('response', {predicate: r => r.url() === endpoint(100)}),
            view.click()
        ]);
        check(pdfResponse.status() === 200 && pdfResponse.headers()['content-type'].includes('application/pdf'), 'Actual Eye click opens authorized PDF in new tab, HTTP 200');
        check(pdfResponse.headers()['content-disposition'].startsWith('inline;'), 'View uses inline PDF disposition');
        await popup.close();
        const [file] = await Promise.all([member.waitForEvent('download'), download.click()]);
        check(file.suggestedFilename() === 'PAOS-EVSU-PAOS-2026-000003-FINAL.pdf', 'Actual Download click returns final PAOS filename');
        await file.saveAs('/home/kean/evsu-student-final-paos-rmp0ro3s/downloaded-final.pdf');
        const response = await member.context().request.get(endpoint(100, 'download'));
        check(response.status() === 200 && response.headers()['content-disposition'].startsWith('attachment;'), 'Download endpoint returns PDF attachment');
        check((await response.body()).slice(0,5).toString() === '%PDF-', 'Authorized response is a PDF');
        check(response.headers()['cache-control'].includes('no-store'), 'Student document is not publicly cached');
        for (const mode of ['view','download']) {
            check((await member.context().request.get(endpoint(101, mode))).status() === 404, `Pending member cannot ${mode} a final PAOS`);
            check((await member.context().request.get(endpoint(110, mode))).status() === 404, `Nonmember cannot ${mode} another approved batch`);
        }
        check(await member.locator('tbody tr').filter({has:member.locator('a[href="view_petition.php?id=24"]')}).locator('.paos_icon_action').count() === 0, 'Pending petition has no final icons');
        for (const version of [1,5]) check((await member.context().request.get(endpoint(100, 'view', version))).status() === 404, `Student cannot request historical V${version}`);
        const newer = await login('DYN-200');
        check(await newer.locator('.paos_icon_action').count() === 2, 'Separate newer approved batch dynamically receives both icons');
        check((await newer.context().request.get(endpoint(110))).status() === 200, 'Newer batch member can access its own V6');
        check((await newer.context().request.get(endpoint(100))).status() === 404, 'Newer batch member cannot access older unrelated group');
        const outsider = await login('DYN-202');
        check(await outsider.locator('.paos_icon_action').count() === 0, 'Rejected petition has no final icons');
        check((await outsider.context().request.get(endpoint(110))).status() === 404, 'Different-program student cannot manipulate group ID to read final PAOS');
        const blocked = await login('SYN-100',8099);
        check(await blocked.locator('.paos_icon_action').count() === 0, 'Disabled institutional release policy hides both icons');
        check((await blocked.locator('body').innerText()).includes('Student PAOS access awaits institutional privacy authorization.'), 'Disabled release policy displays existing authorization warning');
        for (const mode of ['view','download']) check((await blocked.context().request.get(endpoint(100,mode,6,8099))).status() === 404, `Policy-disabled ${mode} endpoint rejects even a valid member`);
        const unauth = await browser.newContext(); contexts.push(unauth);
        check((await unauth.request.get(endpoint(100),{maxRedirects:0})).status() === 303, 'Unauthenticated document request requires login');
        await member.screenshot({path:screenshots+'01_authorized_desktop.png',fullPage:true});
        await member.setViewportSize({width:390,height:844});
        await member.screenshot({path:screenshots+'02_authorized_mobile.png',fullPage:true});
        check(await member.locator('thead th').count() === 6 && await row.locator('.paos_icon_action').count() === 2, 'Mobile preserves existing table and both Action icons');
        await view.scrollIntoViewIfNeeded();
        await member.screenshot({path:screenshots+'04_mobile_action_icons.png',fullPage:true});
        await blocked.screenshot({path:screenshots+'03_policy_disabled_desktop.png',fullPage:true});
        check(errors.length === 0, 'No JavaScript exceptions during actual authenticated browser actions');
        return {ok:true,passed:checks.length,checks,errors,environment:'isolated synthetic; production release policy unchanged'};
    } catch (error) {return {ok:false,passed:checks.length,checks,error:error.message,errors};}
    finally {for (const context of contexts) await context.close();}
}
