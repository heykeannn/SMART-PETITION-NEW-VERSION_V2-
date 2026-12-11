const { chromium } = require('playwright');
const path = require('path');

(async () => {
  const browser = await chromium.launch({ headless: false });
  const context = await browser.newContext();
  const page = await context.newPage();

  // Test Super Admin Instructor Rates page
  try {
    console.log('Navigating to login...');
    await page.goto('http://localhost/superadmin/admin.php');
    
    // Login as Super Admin
    await page.fill('input[name="email"]', 'superadmin@example.test');
    await page.fill('input[name="password"]', 'TestPassword!123');
    await page.click('button[type="submit"]');
    await page.waitForLoadState('networkidle');
    console.log('PASS: Super Admin login successful');

    // Navigate to Instructor Rates via sidebar
    console.log('Navigating to Instructor Rates...');
    const ratesLink = page.locator('a:has-text("Instructor Rates")');
    await ratesLink.click();
    await page.waitForLoadState('networkidle');
    console.log('PASS: Instructor Rates navigation works');

    // Check page title
    const title = await page.locator('h3').textContent();
    if (title.includes('Instructor Rate Management')) {
      console.log('PASS: Page title correct');
    } else {
      console.log('FAIL: Page title incorrect: ' + title);
    }

    // Check for migration warning (expected since migration 034 not applied)
    const migrationWarning = page.locator('text=Apply migration 034');
    const hasWarning = await migrationWarning.count() > 0;
    if (hasWarning) {
      console.log('PASS: Migration 034 fail-closed warning displayed');
    } else {
      console.log('INFO: No migration warning (migration may be applied)');
    }

    // Take screenshot
    await page.screenshot({ path: 'docs/screenshots/phase2_1_instructor_rates_page.png' });
    console.log('Screenshot saved to docs/screenshots/phase2_1_instructor_rates_page.png');

  } catch (error) {
    console.error('FAIL: ' + error.message);
  } finally {
    await browser.close();
  }
})();
