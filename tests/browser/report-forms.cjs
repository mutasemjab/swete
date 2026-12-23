const fs=require('node:fs'),os=require('node:os'),path=require('node:path');
const {spawn,spawnSync}=require('node:child_process');
const assert=require('node:assert/strict');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');

(async()=>{
 const root=path.resolve(__dirname,'../..'),temp=fs.mkdtempSync(path.join(os.tmpdir(),'swete-report-forms-browser-'));
 const env={...process.env,APP_ENV:'local',DB_CONNECTION:'sqlite',DB_DATABASE:path.join(temp,'test.sqlite'),DATABASE_URL:'',CACHE_DRIVER:'array',MAIL_MAILER:'array',SESSION_DRIVER:'file',SWETE_BROWSER_TEST_ROOT:temp};
 const setup=spawnSync('php',['tests/browser/setup-report-forms.php'],{cwd:root,env,encoding:'utf8',windowsHide:true});
 if(setup.status!==0)throw new Error(setup.stdout+setup.stderr);
 const server=spawn('php',['-S','127.0.0.1:9087','tests/browser/router.php'],{cwd:root,env,windowsHide:true,stdio:['ignore','pipe','pipe']});
 let log='';server.stderr.on('data',chunk=>log+=chunk);server.stdout.on('data',()=>{});
 let browser,page;const errors=[];
 try{
  for(let i=0;i<50;i++){try{await fetch('http://127.0.0.1:9087/login');break;}catch{await new Promise(resolve=>setTimeout(resolve,100));}}
  browser=await chromium.launch({headless:true,executablePath:process.env.BROWSER_EXECUTABLE||'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});
  const context=await browser.newContext({viewport:{width:1280,height:900}});page=await context.newPage();page.on('pageerror',error=>errors.push(error.message));
  await page.goto('http://127.0.0.1:9087/login');await page.locator('[name=email]').fill('browser@example.test');await page.locator('[name=password]').fill('local-browser-test');await page.locator('button[type=submit]').click();await page.waitForURL('**/m/visits/create');
  await page.goto('http://127.0.0.1:9087/report-templates/2/edit');
  await page.locator('select[name=machine_type]').waitFor();
  await page.locator('[x-data^="maintenanceTemplateEditor"] input[x-model="row.label_en"]').first().fill('Phase selected by office');
  await page.locator('button').filter({hasText:'إضافة بند نصي'}).click();
  await page.locator('input[x-model="row.label_ar"]').last().fill('فحص إضافي من المكتب');
  await page.locator('input[x-model="row.label_en"]').last().fill('Office custom inspection');
  await page.locator('form[action$="/report-templates/2"] button[type=submit]').click();await page.waitForURL('**/report-templates');
  await page.goto('http://127.0.0.1:9087/m/visits/create');await page.locator('[data-action=new]').waitFor();
  await page.evaluate(async()=>{await navigator.serviceWorker.ready;});
  await page.locator('[data-action=new]').click();await page.locator('[data-visit=customer_id]').selectOption('1');await page.locator('[data-action=add-report]').click();
  assert.equal(await page.locator('[data-key=machine_type]').inputValue(),'ahu');
  assert.equal(await page.locator('[data-key=template_id]').inputValue(),'1');
  await page.locator('[data-key=equipment_unit_id]').selectOption('3');
  assert.equal(await page.locator('[data-key=machine_type]').inputValue(),'rtu');
  assert.equal(await page.locator('[data-key=template_id]').inputValue(),'2');
  await page.locator('[data-key=pressure_reference]').selectOption('absolute');
  await page.locator('[data-action=step][data-id="3"]').first().click();
  // Field keys are read from the persisted draft, so the test follows configured row order.
  const draft=()=>page.evaluate(async()=>new Promise(resolve=>{const request=indexedDB.open('asee-technician-1');request.onsuccess=()=>{const db=request.result;const get=db.transaction('visits').objectStore('visits').getAll();get.onsuccess=()=>{resolve(get.result[0]);db.close();};};}));
  const set=async(key,value)=>{const r=(await draft()).reports[0];const i=r.fields.findIndex(f=>f.field_key===key);assert(i>=0,key);await page.locator(`[data-field="${i}"]`).selectOption(value);};
  await set('compressor_count','5');await set('circuit_count','3');await set('supply_fan_count','2');await set('extract_fan_count','3');await set('return_fan_count','0');
  let r=(await draft()).reports[0];assert(r.fields.some(f=>f.field_key==='compressor_5_amps_l3'));assert(r.fields.some(f=>f.field_key==='extract_fan_3_amps_l3'));assert(!r.fields.some(f=>/^return_fan_\d/.test(f.field_key)));
  const reading=r.fields.findIndex(f=>f.field_key==='compressor_5_amps_l3');await page.locator(`[data-field="${reading}"]`).fill('12.5');
  await set('compressor_count','1');await set('compressor_count','5');r=(await draft()).reports[0];assert.equal(r.fields.find(f=>f.field_key==='compressor_5_amps_l3').answer,'12.5');
  assert.equal(r.fields.filter(f=>f.field_key.startsWith('custom_')).length,1);
  await set('refrigerant','R134a');
  for(const [key,value] of [['circuit_1_suction_pressure','2.92803'],['circuit_1_suction_temp','10']]){
    const index=(await draft()).reports[0].fields.findIndex(f=>f.field_key===key);assert(index>=0,key);
    await page.locator(`[data-field="${index}"]`).fill(value);
  }
  await page.locator('#report-superheat').getByText('10 K',{exact:true}).waitFor();
  await context.setOffline(true);await page.locator('[data-action=back]').click();await page.reload();await page.locator('[data-action=open]').first().click();await page.locator('[data-action=step][data-id="3"]').first().click();
  await set('unit_phase','Single Phase (1Ph)');r=(await draft()).reports[0];assert(r.fields.some(f=>f.field_key==='compressor_5_amps'));assert(!r.fields.some(f=>f.field_key==='compressor_5_amps_l3'));
  await page.locator('#report-superheat').getByText('10 K',{exact:true}).waitFor();
  await page.screenshot({path:path.join(temp,'dynamic-offline-form.png'),fullPage:true});
  const customIndex=r.fields.findIndex(f=>f.field_key.startsWith('custom_'));
  await page.locator(`[data-field="${customIndex}"]`).fill('Checked while offline');
  await page.locator('[data-action=sign]').click();await page.locator('[data-signature-name=customer]').fill('Test customer');
  for(const key of ['technician','customer']){
    const canvas=page.locator(`[data-signature=${key}]`);await canvas.evaluate(element=>element.scrollIntoView({block:'center'}));const box=await canvas.boundingBox();
    await page.mouse.move(box.x+20,box.y+30);await page.mouse.down();await page.mouse.move(box.x+150,box.y+90,{steps:12});await page.mouse.up();
    assert((await draft())[key+'_signature']?.image,key+' signature saved');
  }
  page.once('dialog',dialog=>dialog.accept());await page.locator('[data-action=sign]').click();await page.locator('[data-action=print]').waitFor();
  await context.setOffline(false);
  await page.locator('a[href*="signed-pdf"]').waitFor({timeout:120000});
  const signed=await draft();assert.equal(signed.state,'synced');
  assert.equal(signed.receipt.reports[0].superheat[0].result.superheat,10);
  const submitted=signed.payload.reports[0].fields;
  assert(submitted.some(f=>f.field_key==='compressor_5_amps'));
  assert(!submitted.some(f=>f.field_key==='compressor_5_amps_l3'));
  assert(submitted.some(f=>f.field_key.startsWith('custom_')&&f.answer==='Checked while offline'));
  await page.goto('http://127.0.0.1:9087/maintenance-reports/create');
  await page.locator('select[name=template_id]').selectOption('2');
  await page.locator('[name="form_answers[compressor_count]"]').selectOption('5');
  await page.locator('[name="form_answers[compressor_5_amps_l3]"]').waitFor();
  await page.locator('[name="form_answers[unit_phase]"]').selectOption('Single Phase (1Ph)');
  await page.locator('[name="form_answers[compressor_5_amps]"]').waitFor();
  assert.equal(await page.locator('[name="form_answers[compressor_5_amps_l3]"]').count(),0);
  await page.screenshot({path:path.join(temp,'office-dynamic-report.png'),fullPage:true});
  assert.deepEqual(errors,[]);
  console.log(JSON.stringify({ok:true,checks:['office editor saved','automatic category template','independent compressor/circuit/fan counts','collapsed values retained','single custom row','live superheat reading','offline superheat retained','offline reload and phase switch','signed sync and PDF','frozen superheat in receipt','office dynamic report'],artifacts:temp}));
 }catch(error){console.error(log.slice(-1800));console.error(errors);if(page){console.error((await page.locator('body').innerText()).slice(0,1000));await page.screenshot({path:path.join(temp,'failure.png'),fullPage:true});}console.error('Artifacts: '+temp);throw error;}
 finally{await browser?.close();server.kill();}
})().catch(error=>{console.error(error);process.exitCode=1;});
