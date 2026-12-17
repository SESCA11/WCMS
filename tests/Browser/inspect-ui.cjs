const {chromium}=require(process.env.WCMS_PLAYWRIGHT || 'playwright');
(async()=>{
 const browser=await chromium.launch({headless:true});
 const page=await browser.newPage({viewport:{width:Number(process.argv[4]||390),height:900},locale:'id-ID'});
 await page.goto('http://127.0.0.1:8098/login');
 await page.locator('input').first().fill((process.argv[2]||'vm')+'@wcms.test');
 await page.locator('input[type=password]').fill('test123');
 await Promise.all([page.waitForURL('**/dashboard'),page.locator('button[type=submit]').click()]);
 await page.goto('http://127.0.0.1:8098'+(process.argv[3]||'/dashboard'),{waitUntil:'networkidle'});
 console.log(JSON.stringify(await page.evaluate(()=>({width:innerWidth,scroll:document.documentElement.scrollWidth,offenders:[...document.querySelectorAll('body *')].filter(e=>e.getBoundingClientRect().right>innerWidth+1&&e.getBoundingClientRect().width>0).slice(0,30).map(e=>({tag:e.tagName,cls:e.className,x:e.getBoundingClientRect().x,right:e.getBoundingClientRect().right,position:getComputedStyle(e).position,overflow:getComputedStyle(e).overflow,display:getComputedStyle(e).display,parent:e.parentElement.className})),cards:[...document.querySelectorAll('.panel,.vm-dashboard-panel')].map(e=>({cls:e.className,width:e.getBoundingClientRect().width,scroll:e.scrollWidth,overflow:getComputedStyle(e).overflow}))})),null,2));
 await page.screenshot({path:'storage/app/ui-review/inspect.png',fullPage:true});
 await browser.close();
})().catch(e=>{console.error(e);process.exit(1)});
