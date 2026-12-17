const { chromium } = require(process.env.WCMS_PLAYWRIGHT || 'playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const base = 'http://127.0.0.1:8098'; // Isolated database created by prepare-ui.php only.
const results = [];
(async () => {
    const browser = await chromium.launch({headless:true});
    try {
        for (const role of ['cs','vm','3pl']) {
            const context = await browser.newContext({viewport:{width:1440,height:1000},locale:'id-ID',reducedMotion:'reduce'});
            const page = await context.newPage();
            await page.goto(base+'/login');
            await page.locator('input').first().fill(`${role}@wcms.test`);
            await page.locator('input[type=password]').fill('test123');
            await Promise.all([page.waitForURL('**/dashboard'),page.locator('button[type=submit]').click()]);
            const toggle = page.locator('.wcms-top [data-sidebar-toggle]');
            await toggle.click();
            await page.reload();
            assert.equal(await page.locator('.wcms-side').evaluate(e=>e.offsetWidth),80);
            await toggle.click();
            assert.equal(await page.locator('.wcms-side').evaluate(e=>e.offsetWidth),272);
            for (const width of [390,360]) {
                await page.setViewportSize({width,height:844});
                await toggle.click();
                const close = page.locator('.wcms-sidebar-toggle--side');
                assert(await close.isVisible());
                assert(await close.evaluate(e=>e===document.activeElement));
                assert(await page.locator('.wcms-main').evaluate(e=>e.inert));
                await page.keyboard.press('Shift+Tab');
                assert(await page.locator('.wcms-side').evaluate(e=>e.contains(document.activeElement)));
                await close.click();
                assert(await toggle.evaluate(e=>e===document.activeElement));
                await toggle.click();
                await page.screenshot({path:`storage/app/ui-review/${role}-drawer-${width}.png`});
                await page.locator('[data-sidebar-backdrop]').click({position:{x:width-12,y:100}});
                assert.equal(await toggle.getAttribute('aria-expanded'),'false');
            }
            results.push({role,check:'Hamburger, persistence, drawer close, focus trap, backdrop at 360/390/1440',passed:true});
            await page.setViewportSize({width:1440,height:1000});
            await page.locator('.wcms-period-filter select[name=period]').selectOption('7');
            await Promise.all([page.waitForURL('**period=7**'),page.locator('.wcms-period-filter button[type=submit]').first().click()]);
            assert.equal(new URL(page.url()).searchParams.get('period'),'7');
            const download = page.waitForEvent('download');
            await page.locator('.wcms-period-filter a').filter({hasText:'Export Excel'}).click();
            assert.match((await download).suggestedFilename(),/\.xlsx$/);
            results.push({role,check:'Period filter and Excel export',passed:true});
            if (role!=='3pl') {
                await page.goto(base+'/complaints/create');
                await page.locator('#excel-tab').click();
                assert(await page.locator('#excel-panel').isVisible());
                await page.locator('#manual-tab').click();
                assert(await page.locator('#manual-panel').isVisible());
                await page.locator('#waybill_no').fill('UI-SMOKE-123456');
                await page.locator('#third_party_waybill').fill('UI-SMOKE-VENDOR');
                await page.locator('[name=recommended_vendor_id]').selectOption({label:'IDX (IDX)'});
                await page.locator('#category').selectOption({label:'Damage'});
                await page.locator('#description').fill('Pemeriksaan tampilan dan alur penyimpanan.');
                if(role==='cs') {
                    for(const [name,value] of Object.entries({agent_name:'Agen Pengujian',agent_id:'AG-UI',pic:'PIC Uji',office_code:'BKS-01',last_status:'Dalam pengiriman'})) await page.locator(`[name=${name}]`).fill(value);
                    for(const [name,value] of Object.entries({agent_city:'Bekasi',destination:'Semarang'})) {
                        await page.locator(`[name=${name}]`).fill(value);
                        await page.locator(`#${name}-city-list [role=option]`).filter({hasText:value}).first().click();
                    }
                    await page.locator('[name=waybill_date]').fill('2026-11-10');
                }
                await page.locator('.complaint-submit-button[type=submit]').first().click();
                assert(await page.locator('[data-wcms-confirm-dialog]').isVisible());
                await page.locator('[data-wcms-confirm-cancel]').click();
                assert.equal(await page.locator('#waybill_no').inputValue(),'UI-SMOKE-123456');
                // Exercise existing server validation with native browser validation bypassed only in this test.
                if(role==='vm') {
                    await page.locator('#third_party_waybill').fill('');
                    await page.locator('#third_party_waybill').evaluate(e=>e.required=false);
                    await page.locator('.complaint-submit-button[type=submit]').first().click();
                    await Promise.all([page.waitForNavigation(),page.locator('[data-wcms-confirm-accept]').click()]);
                    assert.equal(await page.locator('#third_party_waybill').getAttribute('aria-invalid'),'true');
                    assert(await page.locator('#wcms-error-third_party_waybill').isVisible());
                    assert.equal(await page.locator('#waybill_no').inputValue(),'UI-SMOKE-123456');
                    await page.locator('#third_party_waybill').fill('UI-SMOKE-VENDOR');
                }
                await page.locator('.complaint-submit-button[type=submit]').first().click();
                await Promise.all([page.waitForNavigation(),page.locator('[data-wcms-confirm-accept]').click()]);
                assert(!page.url().endsWith('/create'));
                assert(await page.locator('.wcms-content').innerText().then(t=>t.includes('UI-SMOKE-123456')||t.includes('berhasil')));
                results.push({role,check:'Input/import tabs, cancel confirmation, manual save (shared waybill), validation recovery',passed:true});
            }
            if(role==='vm') {
                await page.goto(base+'/admin/users');
                await page.locator('[data-bs-target="#userEditModal"]').first().click();
                assert(await page.locator('#userEditModal').isVisible());
                await page.locator('#userEditModal [data-bs-dismiss=modal]').first().click();
                await page.waitForFunction(()=>!document.querySelector('#userEditModal').classList.contains('show'));
                results.push({role,check:'User edit modal opens and closes',passed:true});
            }
            await context.close();
        }
    } finally {
        await browser.close();
        fs.writeFileSync('storage/app/ui-review/interactions.json',JSON.stringify(results,null,2));
    }
    console.log(JSON.stringify(results,null,2));
})().catch(e=>{console.error(e);process.exit(1)});
