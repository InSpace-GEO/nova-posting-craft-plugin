const {chromium}=require(process.env.NOVA_PLAYWRIGHT_CORE || 'playwright-core');
const assert=require('node:assert/strict');
(async()=>{
 assert(process.env.NOVA_LOCAL_PASSWORD,'Provide the disposable fixture password');
 const browser=await chromium.launch({headless:true});
 try {
 const page=await browser.newPage({viewport:{width:1600,height:1000}});
 page.on('dialog',dialog=>dialog.type()==='confirm' && dialog.message().startsWith('Use this example for the saved design?') ? dialog.accept() : dialog.dismiss());
 page.setDefaultTimeout(7500);
 await page.route('**/*',r=>new URL(r.request().url()).origin==='http://localhost:18751'?r.continue():r.abort());
 page.on('pageerror',e=>console.log('page error',e.message.slice(0,100)));
 await page.goto('http://localhost:18751/admin/login');
 const pw=page.locator('input[type=password]:visible').first();
 await pw.waitFor();
 await page.locator('input[type=email]:visible,input[type=text]:visible').first().fill('editor');
 await pw.fill(process.env.NOVA_LOCAL_PASSWORD);
 await pw.press('Enter');
 await page.waitForURL(u=>!u.pathname.includes('/login'));
 const open=()=>page.goto('http://localhost:18751/admin/nova?novaSite=novaDutchPreview');
 await open();
 const routes=process.env.NOVA_LAYOUT_ROUTES;
 const examples=routes ? [
 ['sampleServiceMixedSectionsFlat','service','/nl/repairs/','Branch'],
 ['sampleServiceMixedSectionsNested','service','/nl/catalog/branch/','Branch'],
 ['sampleServiceMixedSectionsGeneric','service','/nl/offices/','Offices'],
 ['sampleInformativeMixedFlat','informative','/nl/news/lichtregeling/'],
 ] : [['sampleServiceMixedSections','service'],['sampleInformativeMixed','informative']];
 for (const [section,kind,prefix,parent] of examples){
 if(section!==examples[0][0]) await open();
 await page.locator('[data-type]:visible').selectOption(kind);
 await page.getByRole('button',{name:new RegExp('^'+section+' ·')}).click();
 const form=page.locator('form[data-nova-preview]:visible');
 const picker=form.locator('select[name=entryId]');
 const live=await picker.locator('option').evaluateAll((options,kind)=>options.find(o=>o.textContent.toLowerCase().includes(kind+' layout '))?.value,kind);
 assert(live,'Missing public fixture');
 await picker.selectOption(live);
 await form.locator('[data-next]').click();
 const frame=form.frameLocator('iframe');
 await frame.locator('section h2').first().waitFor();
 await form.locator('[data-rule-inputs]:enabled').waitFor();
 if(prefix){
 const sync=form.locator('[data-sync-section]');
 await sync.waitFor({state:'visible'});
 assert.equal(await sync.innerText(),'Sync for '+prefix);
 assert(await form.locator('[data-sync-layout]').isEnabled());
 if(parent) { const note=form.locator('[data-discovery-notes]'); await note.waitFor(); assert.match(await note.textContent(),new RegExp('parent .*'+parent)); }
 }
 for(const [size,width] of [['desktop',1440],['mobile',390]]){
 await form.locator('[data-preview-size='+size+']').click();
 if(kind==='service'){
 await frame.locator('h1').click();
 assert.equal(await frame.locator('h1').evaluate(n=>getComputedStyle(n).opacity),'1');
 assert.equal(await frame.locator('.decoration').evaluate(n=>getComputedStyle(n).opacity),'0');
 await frame.locator('.summary [data-nova-preview-paragraph]').last().click();
 assert.equal(await form.locator('select[name=field]').inputValue(),'rich:sampleIntro:p:2');
 assert.equal(await frame.locator('.intro').evaluate(n=>getComputedStyle(n).opacity),'1');
 }
 if(kind==='service'){
 for(const [selector,expected] of [['.shared-action','Request a consultation'],['.automatic-reviews','Helpful advice']]){
 const shared=frame.locator(selector);
 assert.equal(await shared.innerText(),expected);
 assert.equal(await shared.getAttribute('data-nova-preview-mark'),null);
 const selected=await form.locator('select[name=field]').inputValue();
 await shared.click();
 assert.equal(await form.locator('select[name=field]').inputValue(),selected);
 assert.match(await form.locator('.nova-status').innerText(),/shared or generated/);
 }
 await frame.locator('.section-title').first().click();
 assert.match(await form.locator('select[name=field]').inputValue(),/:sampleHeading:p:1$/);
 await frame.getByText('- Second line',{exact:true}).click();
 assert.match(await form.locator('select[name=field]').inputValue(),/:sampleCopy:run-p:2$/);
 }
 const target=frame.locator('section h2:not(.section-title)').first();
 await target.click();
 const field=form.locator('select[name=field]');
 assert.equal(await target.evaluate(n=>getComputedStyle(n).outlineWidth),'3px');
 console.log(kind,size,await field.inputValue(),await target.evaluate(n=>[n.ownerDocument.defaultView.innerWidth,getComputedStyle(n).outline,n.dataset.novaPreviewMark]));
 assert.match(await field.inputValue(),/^rich:matrix:(?:sampleColumns|sampleSectionsMixed:[^:]+:sampleCells):.*:sampleCopy:h2:1$/);
 assert.equal(await target.evaluate(n=>n.ownerDocument.defaultView.innerWidth),width);
 assert.equal(await target.getAttribute('data-nova-preview-mark'),'selected');
 if(kind==='informative'){await frame.locator('article p').first().click();assert.equal(await field.inputValue(),'sampleArticle')}
 else {await frame.locator('a').first().click();assert.match(await field.inputValue(),/demoHyperCta$/);await frame.locator('a[href^="mailto:"]').click();assert.match(await field.inputValue(),/sampleEmail$/);await frame.locator('a[href*="themas"]').click();assert.equal(await field.inputValue(),'adviesThemas');await frame.locator('img').click();assert.equal(await field.inputValue(),'sampleGallery')}
 if(size==='mobile'){
 const purpose=form.locator('select[name=purpose]');
 await purpose.selectOption(kind==='service'?'image_url':'content');
 await form.locator('[data-save-layout]').click();
 await page.waitForFunction(()=>[...document.querySelectorAll('[data-rule-status]')].some(n=>n.getClientRects().length && /revision|saved/i.test(n.textContent)&& !/unsaved/i.test(n.textContent))).catch(async()=>{throw Error(await form.locator('[data-rule-status]').innerText())});
 console.log(kind,await form.locator('[data-rule-status]').innerText());
}
 if(process.env.NOVA_TEST_ARTIFACTS) await page.screenshot({path:process.env.NOVA_TEST_ARTIFACTS+'/'+kind+'-'+size+'.png'});
 }
}
}finally{await browser.close()}})().catch(e=>{console.error(e.message.slice(0,600));process.exitCode=1})
