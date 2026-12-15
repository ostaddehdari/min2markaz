const {test,expect}=require('@playwright/test');
test('counselor calendar keeps one column and fits small viewports',async({page})=>{
 const base=process.env.ENSHA_BROWSER_URL,phone=process.env.ENSHA_COUNSELOR_PHONE,password=process.env.ENSHA_COUNSELOR_PASSWORD;
 test.skip(!base||!phone||!password,'Dedicated counselor test account required');
 await page.goto(base+'/login');await page.locator('[name=phone]').fill(phone);await page.locator('[name=password]').fill(password);
 await Promise.all([page.waitForURL(/dashboard/),page.locator('button[type=submit]').click()]);
 for(const width of [360,390,768,1440]){
  await page.setViewportSize({width,height:850});await page.goto(base+'/counselor/calendar');
  await expect(page.locator('[data-loading]')).toBeHidden();await expect(page.locator('[data-error]')).toHaveText('');
  await expect(page.locator('.calendar_default_colheader_inner')).toHaveCount(1);
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1)).toBeTruthy();
  const response=page.waitForResponse(r=>r.url().includes('/counselor/calendar/events')&&r.ok());await page.locator('[name=mode]').selectOption('virtual');
  const body=await(await response).json();expect(body.every(e=>['video','phone'].includes(e.mode))).toBeTruthy();
  expect(body.every(e=>!('phone' in e)&&!('national_id' in e))).toBeTruthy();
 }
 await page.locator('[data-calendar-focus]').click();await expect(page.locator('body')).toHaveClass(/ensha-calendar-focus/);
 await page.keyboard.press('Escape');await expect(page.locator('body')).not.toHaveClass(/ensha-calendar-focus/);
});
