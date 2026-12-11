// Focused UI acceptance for Phase 2 rates and petition-batch creation.
const fs = require('fs'), cp = require('child_process');
const task = process.argv[2], env = JSON.parse(fs.readFileSync(task + '/env.json'));
const fixture = JSON.parse(fs.readFileSync(task + '/browser22.json'));
if (env.APP_ENV !== 'test' || !/^evsu_phase11_test_[a-f0-9]{10}$/.test(env.DB_DATABASE)) throw Error('Verified isolated test environment required');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE);
const base = 'http://127.0.0.1:8111', results = [], contexts = [];
function sql(query) {
  if (!/^SELECT /i.test(query)) throw Error('Browser test SQL is read-only');
  return cp.execFileSync('/opt/lampp/bin/mysql', ['-h127.0.0.1', '-u' + env.DB_USERNAME, '-N', env.DB_DATABASE, '-e', query],
    { env: { ...process.env, MYSQL_PWD: env.DB_PASSWORD }, stdio: ['ignore', 'pipe', 'ignore'] }).toString().trim();
}
function check(ok, name) {
  if (!ok) throw Error(name);
  results.push({ status: 'PASS', name }); console.log('PASS: ' + name);
  fs.writeFileSync(task + '/evidence/phase22-browser-results.json', JSON.stringify(results, null, 2));
}
(async () => {
  const browser = await chromium.launch({ headless: true }); let page;
  async function login(role) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, acceptDownloads: true }); contexts.push(context);
    await context.route('**/*', route => { const u = new URL(route.request().url()); return u.hostname === '127.0.0.1' && ['8111','8112'].includes(u.port) ? route.continue() : route.abort(); });
    page = await context.newPage();
    const student = role.startsWith('student');
    await page.goto(base + (student ? '/student/student_login.php' : '/employee/employee_login.php'));
    await page.locator(student ? '#student_number' : '#user').fill(student ? (role === 'student2' ? 'SYNTH-002' : 'SYNTH-001') : 'synthetic_' + role);
    await page.locator('#password').fill('SyntheticE2E!20261203');
    await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: student ? 'LOGIN' : 'Login', exact: true }).click()]);
    check(!page.url().includes('login.php'), role + ' authenticated through isolated browser login');
    return page;
  }
  try {
    check(sql('SELECT DATABASE()') === env.DB_DATABASE, 'Browser SQL identity remains on private test database');
    const faculty = fixture.faculty;
    const employeeNumber = sql(`SELECT employee_number FROM employees WHERE employee_id=${faculty}`);
    const oldRate = sql(`SELECT COALESCE(hourly_rate,'NULL') FROM faculty_profiles WHERE faculty_id=${faculty}`);
    const admin = await login('superadmin');
    await admin.goto(base + '/superadmin/admin.php');
    await admin.getByRole('link', { name: /Instructor Rates/ }).click();
    await admin.waitForURL('**/superadmin/instructor_rates.php');
    check(await admin.getByRole('heading', { name: 'Instructor Rate Management', exact: true }).isVisible(), 'Super Admin sidebar opens Instructor Rates');
    await admin.screenshot({ path: task + '/evidence/phase22-rates-page.png', fullPage: true });
    await admin.locator('input[name="instructor_search"]').fill(employeeNumber);
    await admin.getByRole('button', { name: 'Search Rates' }).click();
    await admin.waitForLoadState('domcontentloaded');
    const row = admin.locator('tr').filter({ has: admin.locator(`#rate-${faculty}`) });
    check(await row.count() === 1 && (await row.innerText()).includes(employeeNumber), 'Super Admin instructor search finds the synthetic instructor');
    const nextRate = oldRate === 'NULL' ? '987.65' : (Number(oldRate) + 1.27).toFixed(2);
    const reason = 'Phase 2.2 isolated browser verification';
    await admin.locator(`#rate-${faculty}`).fill(nextRate);
    await row.locator(`input[name="reason"]`).fill(reason);
    await Promise.all([admin.waitForNavigation(), row.getByRole('button', { name: 'Save Rate' }).click()]);
    check((await admin.locator('body').innerText()).includes(reason) && sql(`SELECT hourly_rate FROM faculty_profiles WHERE faculty_id=${faculty}`) === nextRate,
      'Valid browser rate change persists and appears in rate history with reason');
    await admin.screenshot({ path: task + '/evidence/phase22-rate-history.png', fullPage: true });
    const historyCount = Number(sql(`SELECT COUNT(*) FROM instructor_rate_history WHERE faculty_id=${faculty}`));
    await admin.locator(`#rate-${faculty}`).fill('12.345');
    const form = admin.locator(`#rate-${faculty}`).locator('xpath=ancestor::form');
    await Promise.all([admin.waitForNavigation(), form.evaluate(f => HTMLFormElement.prototype.submit.call(f))]);
    check((await admin.locator('body').innerText()).includes('Enter a valid non-negative amount')
      && sql(`SELECT hourly_rate FROM faculty_profiles WHERE faculty_id=${faculty}`) === nextRate
      && Number(sql(`SELECT COUNT(*) FROM instructor_rate_history WHERE faculty_id=${faculty}`)) === historyCount,
      'Server rejects over-precision rate and leaves profile/history unchanged');

    const accounting = await login('accounting');
    await accounting.goto(base + '/accounting/accounting_dashboard.php');
    check((await accounting.locator('body').innerText()).includes('Read-only'), 'Accounting rate view is explicitly read-only');
    await accounting.screenshot({ path: task + '/evidence/phase22-accounting-readonly.png', fullPage: true });
    const csrf = await accounting.locator('input[name="csrf"]').first().getAttribute('value');
    const beforeAttack = sql(`SELECT hourly_rate FROM faculty_profiles WHERE faculty_id=${faculty}`);
    const denied = await accounting.request.post(base + '/superadmin/instructor_rates.php', { form: { csrf, action: 'save_rate', faculty_id: String(faculty), hourly_rate: '999.99', reason: 'unauthorized browser request' } });
    check(denied.status() === 403 && sql(`SELECT hourly_rate FROM faculty_profiles WHERE faculty_id=${faculty}`) === beforeAttack,
      'Accounting direct rate-modification request is forbidden and leaves data unchanged');

    await admin.goto(base + `/superadmin/subject_prerequisite_management.php?program_id=${fixture.program}&search=${encodeURIComponent(fixture.code)}&identity_id=${fixture.identity}&semester_id=${fixture.semester}&manage=0`);
    const manage = admin.locator(`button[data-manage-subject="${fixture.identity}"]`);
    await manage.click();
    const dialog = admin.locator(`[data-subject-management-dialog="${fixture.identity}"]`);
    await dialog.locator('[data-subject-tab="batches"]').click();
    await Promise.all([admin.waitForNavigation(), dialog.locator('[data-create-batch] button').click()]);
    const reference = sql(`SELECT reference_no FROM petition_groups WHERE program_subject_identity_id=${fixture.identity} ORDER BY group_id DESC LIMIT 1`);
    check(/^PET-\d{4}-\d{4}$/.test(reference), 'Super Admin creates a petition batch through the browser and receives a unique PET reference');
    check(Number(sql(`SELECT COUNT(*) FROM petition_groups WHERE reference_no='${reference}'`)) === 1, 'New PET reference is unique in the isolated database');
    await admin.goto(base + `/superadmin/subject_prerequisite_management.php?program_id=${fixture.program}&search=${encodeURIComponent(fixture.code)}&identity_id=${fixture.identity}&semester_id=${fixture.semester}&ui_tab=batches`);
    await admin.screenshot({ path: task + '/evidence/phase22-petition-batch-reference.png', fullPage: true });
    check((await admin.locator('body').innerText()).includes(reference), 'Created PET group reference is visible in the authenticated employee UI');
    const student = await login('student2');
    await student.goto(base + '/student/student_myPetition.php');
    await student.screenshot({ path: task + '/evidence/phase22-student-petition-reference.png', fullPage: true });
    const memberReference = sql(`SELECT g.reference_no FROM petition_group_members gm JOIN students s ON s.student_id=gm.student_id JOIN petition_groups g ON g.group_id=gm.group_id WHERE s.student_number='SYNTH-002' ORDER BY g.group_id DESC LIMIT 1`);
    check(Boolean(memberReference) && (await student.locator('body').innerText()).includes(memberReference), 'Student sees the group reference for an authorized petition membership');
    check(!(await student.locator('body').innerText()).includes(reference), 'Student does not see a petition group outside their membership');
    console.log('PHASE22_BROWSER_COMPLETE ' + results.length);
  } catch (error) {
    results.push({ status: 'FAIL', name: error.message });
    fs.writeFileSync(task + '/evidence/phase22-browser-results.json', JSON.stringify(results, null, 2));
    if (page) await page.screenshot({ path: task + '/evidence/phase22-browser-failure.png', fullPage: true }).catch(() => {});
    console.error(error); process.exitCode = 1;
  } finally { for (const context of contexts) await context.close(); await browser.close(); }
})();
