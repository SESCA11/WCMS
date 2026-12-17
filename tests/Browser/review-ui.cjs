const { chromium } = require(process.env.WCMS_PLAYWRIGHT || 'playwright');
const fs = require('node:fs');
const path = require('node:path');
const base = 'http://127.0.0.1:8098';
const out = path.resolve('storage/app/ui-review');
fs.mkdirSync(out, { recursive: true });
const roles = {
    cs: ['/dashboard','/complaints/create','/complaints/monitoring','/complaints/follow-up','/reports','/complaints/1','/complaints/1/edit','/profile','/notifications'],
    vm: ['/dashboard','/complaints/create','/complaints/list','/vm/verification','/vm/monitoring','/vm/activity','/admin/users','/admin/vendors','/admin/sla','/reports','/complaints/2','/vm/complaints/4/review','/profile','/notifications'],
    '3pl': ['/dashboard','/3pl/complaints','/3pl/monitoring','/3pl/evidence','/reports','/3pl/complaints/3/review','/profile','/notifications'],
};
(async () => {
    const browser = await chromium.launch({ headless: true });
    const report = [];
    for (const role of Object.keys(roles)) {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, locale: 'id-ID', reducedMotion: 'reduce' });
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto(base + '/login');
        await page.locator('input').first().fill(`${role}@wcms.test`);
        await page.locator('input[type=password]').fill('test123');
        await Promise.all([page.waitForURL('**/dashboard'), page.locator('button[type=submit]').click()]);
        for (const url of (process.env.WCMS_UI_QUICK ? ['/dashboard'] : roles[role])) {
            const response = await page.goto(base + url, { waitUntil: 'networkidle' });
            for (const width of (process.env.WCMS_UI_QUICK ? [1440,390] : [1920,1440,1366,768,390])) {
                await page.setViewportSize({ width, height: 1000 });
                await page.evaluate(() => document.fonts.ready);
                const result = await page.evaluate(() => {
                    const style = sel => { const e=document.querySelector(sel); return e ? {font:getComputedStyle(e).fontFamily,size:getComputedStyle(e).fontSize,color:getComputedStyle(e).color,bg:getComputedStyle(e).backgroundColor,width:Math.round(e.getBoundingClientRect().width),height:Math.round(e.getBoundingClientRect().height)} : null; };
                    const luminance = rgb => rgb.slice(0,3).map(n=>{n/=255;return n<=.04045?n/12.92:((n+.055)/1.055)**2.4}).reduce((sum,n,i)=>sum+n*[.2126,.7152,.0722][i],0);
                    const rgb = color => (color.match(/[\d.]+/g)||[]).map(Number);
                    const headingIssues = [...document.querySelectorAll('.wcms-content h1,.wcms-content h2,.wcms-content h3,.wcms-content h4')].filter(e=>e.getClientRects().length).flatMap(e=>{
                        const c=getComputedStyle(e); let parent=e,bg=[244,247,252];
                        while(parent){const b=rgb(getComputedStyle(parent).backgroundColor);if(b.length===3||b[3]>=.95){bg=b;break}parent=parent.parentElement}
                        const fg=luminance(rgb(c.color)),back=luminance(bg),ratio=(Math.max(fg,back)+.05)/(Math.min(fg,back)+.05);
                        return ratio<4.5 ? [{text:e.textContent.trim().slice(0,80),contrast:Number(ratio.toFixed(2)),color:c.color,bg}] : [];
                    });
                    const overflow = [...document.querySelectorAll('.wcms-content *')].filter(e => {
                        const r=e.getBoundingClientRect(); return r.width && r.right>document.documentElement.clientWidth+2 && !e.closest('.table-responsive,.cs-chart-scroll,.workflow-card') && getComputedStyle(e).position!=='absolute';
                    }).slice(0,8).map(e => ({tag:e.tagName,cls:e.className,right:Math.round(e.getBoundingClientRect().right)}));
                    return {width:innerWidth,documentWidth:document.documentElement.scrollWidth,overflow,headingIssues,heading:style('.wcms-content h1'),sidebar:style('.wcms-side'),topbar:style('.wcms-top'),cards:[...document.querySelectorAll('.wcms-stat-card')].map(e=>Math.round(e.getBoundingClientRect().height))};
                });
                report.push({role,url,status:response.status(),...result});
                if (url==='/dashboard' || process.env.WCMS_UI_SCREENSHOTS) await page.screenshot({path:path.join(out,`${role}-${url.replaceAll('/','_')}-${width}.png`),fullPage:true});
            }
        }
        await page.setViewportSize({width:1440,height:1000});
        await page.goto(base+'/dashboard');
        await page.locator('.wcms-top [data-sidebar-toggle]').click();
        await page.locator('.wcms-nav a').first().hover();
        report.push({role,interaction:'collapsed sidebar',width:await page.locator('.wcms-side').evaluate(e=>e.getBoundingClientRect().width),tooltip:await page.locator('.wcms-sidebar-tooltip').isVisible()});
        await page.locator('.wcms-header-user').click();
        report.push({role,interaction:'profile dropdown',visible:await page.locator('.wcms-profile-dropdown-menu').isVisible()});
        await page.keyboard.press('Escape');
        await page.locator('[data-notification-button]').click();
        report.push({role,interaction:'notifications',visible:await page.locator('.wcms-notification-dropdown').isVisible()});
        await page.keyboard.press('Escape');
        await page.setViewportSize({width:390,height:844});
        await page.locator('.wcms-top [data-sidebar-toggle]').click();
        report.push({role,interaction:'mobile drawer',open:await page.locator('.wcms-shell').evaluate(e=>e.classList.contains('wcms-sidebar-open'))});
        await page.keyboard.press('Escape');
        report.push({role,interaction:'mobile escape',closed:await page.locator('.wcms-shell').evaluate(e=>!e.classList.contains('wcms-sidebar-open')),errors});
        await context.close();
    }
    fs.writeFileSync(path.join(out,'results.json'), JSON.stringify(report,null,2));
    const issues=report.filter(r=>r.url && (r.status!==200 || r.documentWidth>r.width+2 || r.headingIssues.length));
    console.log(JSON.stringify({pages:report.filter(r=>r.url).length,issues,interactions:report.filter(r=>r.interaction)},null,2));
    await browser.close();
    if(issues.length || report.some(r=>r.errors?.length || r.visible===false || r.open===false || r.closed===false || r.tooltip===false)) process.exitCode=1;
})().catch(error => { console.error(error); process.exit(1); });
