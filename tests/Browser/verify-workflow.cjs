const {chromium}=require(process.env.WCMS_PLAYWRIGHT || 'playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const base='http://127.0.0.1:8098';
(async()=>{
    const browser=await chromium.launch({headless:true});
    const report=[];
    const login=async(role)=>{
        const context=await browser.newContext({viewport:{width:1366,height:900},locale:'id-ID'});
        const page=await context.newPage();
        await page.goto(base+'/login');
        await page.locator('input').first().fill(`${role}@wcms.test`);
        await page.locator('input[type=password]').fill('test123');
        await Promise.all([page.waitForURL('**/dashboard'),page.locator('button[type=submit]').click()]);
        return {context,page};
    };
    const submit=async(page,button)=>{
        const navigation=page.waitForNavigation();
        await button.click();
        if(await page.locator('[data-wcms-confirm-dialog]').isVisible()) await page.locator('[data-wcms-confirm-accept]').click();
        await navigation;
    };
    try {
        const pl=await login('3pl');
        await pl.page.goto(base+'/3pl/complaints/3/review');
        const accept=pl.page.getByRole('button',{name:'Tangani Complaint'});
        if(await accept.isVisible()) await submit(pl.page,accept);
        const action=await pl.page.locator('#plHandlingAction option').evaluateAll(options=>options.find(o=>o.value && o.value!=='Lainnya').value);
        await pl.page.locator('#plHandlingAction').selectOption(action);
        await pl.page.locator('#plHandlingInvestigation').fill('Hasil pengecekan browser: paket telah diperiksa dan informasi pengiriman dikonfirmasi.');
        await submit(pl.page,pl.page.locator('button[name=intent][value=progress]'));
        await pl.page.goto(base+'/3pl/complaints/3/review');
        assert.match(await pl.page.locator('#plHandlingInvestigation').inputValue(),/paket telah diperiksa/);
        report.push('3PL draft tersimpan dan dapat dibuka kembali');
        await submit(pl.page,pl.page.locator('button[name=intent][value=submit]'));
        assert(!await pl.page.locator('.wcms-field-error').count());
        report.push('3PL mengirim hasil penanganan ke VM');
        await pl.context.close();
        const vm=await login('vm');
        await vm.page.goto(base+'/vm/complaints/3/review');
        assert.match(await vm.page.locator('.wcms-content').innerText(),/paket telah diperiksa/);
        await vm.page.locator('[data-open-action=accept]').click();
        assert(await vm.page.locator('[data-action-dialog=accept]').isVisible());
        await vm.page.locator('#accept-handling-note').fill('Hasil penanganan telah diperiksa dalam pengujian UI.');
        await submit(vm.page,vm.page.locator('[data-action-dialog=accept] button[type=submit]'));
        assert(new URL(vm.page.url()).pathname==='/vm/monitoring');
        await vm.page.goto(base+'/reports?search=WCM-UI-00003');
        assert.match(await vm.page.locator('.wcms-content').innerText(),/WCM-UI-00003/);
        report.push('VM membaca penanganan, melakukan Final Close, dan tiket tampil pada riwayat');
        await vm.context.close();
    } finally {
        await browser.close();
        fs.writeFileSync('storage/app/ui-review/workflow.json',JSON.stringify(report,null,2));
    }
    console.log(JSON.stringify(report,null,2));
})().catch(e=>{console.error(e);process.exit(1)});
