const fs=require('node:fs'),os=require('node:os'),path=require('node:path');
const {spawn,spawnSync}=require('node:child_process');
const assert=require('node:assert/strict');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');

(async()=>{
 const root=path.resolve(__dirname,'../..'),temp=fs.mkdtempSync(path.join(os.tmpdir(),'swete-quotes-browser-'));
 const env={...process.env,APP_ENV:'local',DB_CONNECTION:'sqlite',DB_DATABASE:path.join(temp,'test.sqlite'),DATABASE_URL:'',CACHE_DRIVER:'array',MAIL_MAILER:'array',SESSION_DRIVER:'file',SWETE_BROWSER_TEST_ROOT:temp};
 const setup=spawnSync('php',['tests/browser/setup-quotes.php'],{cwd:root,env,encoding:'utf8',windowsHide:true});
 if(setup.status!==0)throw new Error(setup.stdout+setup.stderr);
 const fixture=JSON.parse(fs.readFileSync(path.join(temp,'quote-fixture.json'),'utf8'));
 const server=spawn('php',['-S','127.0.0.1:9087','tests/browser/router.php'],{cwd:root,env,windowsHide:true,stdio:['ignore','pipe','pipe']});
 let log='';server.stderr.on('data',chunk=>log+=chunk);server.stdout.on('data',()=>{});
 let browser,page;const errors=[];
 try{
  for(let i=0;i<50;i++){try{await fetch('http://127.0.0.1:9087/login');break;}catch{await new Promise(resolve=>setTimeout(resolve,100));}}
  browser=await chromium.launch({headless:true,executablePath:process.env.BROWSER_EXECUTABLE||'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'});
  const context=await browser.newContext({viewport:{width:1280,height:1000}});page=await context.newPage();page.on('pageerror',error=>errors.push(error.message));
  await page.goto('http://127.0.0.1:9087/login');await page.locator('[name=email]').fill('browser@example.test');await page.locator('[name=password]').fill('local-browser-test');await page.locator('button[type=submit]').click();await page.waitForURL('**/m/visits/create');
  await page.goto('http://127.0.0.1:9087/price-quotes/'+fixture.id);
  await page.locator('#customer-version').selectOption(fixture.archive_number);
  await Promise.all([page.waitForNavigation(),page.locator('button[name=selection][value=send]').click()]);
  assert.equal(await page.locator('#customer-version').inputValue(),fixture.archive_number);
  await Promise.all([page.waitForNavigation(),page.locator('button[name=selection][value=accept]').click()]);
  await page.locator('#customer-selection .bg-emerald-50').waitFor();
  await page.screenshot({path:path.join(temp,'quote-selection.png'),fullPage:true});
  for(const lang of ['ar','en']){
   await page.goto('http://127.0.0.1:9087/price-quotes/'+fixture.archive+'/print?lang='+lang);
   assert.equal(await page.locator('.items tbody tr.line').count(),24);
   assert.equal(await page.locator('.items').count(),1);
   assert.equal(await page.locator('.cover .logos img').count(),3);
   assert.equal(await page.locator('.closing .phone').count(),0);
   assert(await page.locator('.toolbar [role=status]').isVisible());
   assert(await page.locator('.stamp').evaluate(img=>img.naturalWidth===343));
   assert((await page.locator('body').innerText()).includes('Original customer notes'));
   assert.equal(await page.locator('html').getAttribute('dir'),lang==='ar'?'rtl':'ltr');
   await page.screenshot({path:path.join(temp,'quote-'+lang+'.png'),fullPage:true});
   await page.emulateMedia({media:'print'});
   assert(await page.locator('.toolbar').isHidden());
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=document.documentElement.clientWidth));
   await page.pdf({path:path.join(temp,'quote-'+lang+'.pdf'),format:'A4',printBackground:true,preferCSSPageSize:true});
   await page.emulateMedia({media:'screen'});
  }
  await page.goto('http://127.0.0.1:9087/maintenance/superheat-calculator?refrigerant=R134a&suction_temp_c=10&suction_pressure=2.92803&pressure_unit=bar&pressure_reference=absolute');
  await page.locator('#superheat-result').getByText('10 K',{exact:true}).waitFor();
  assert.deepEqual(errors,[]);
  console.log(JSON.stringify({ok:true,checks:['historical customer version selection','accepted option highlight','24 line Arabic/English print','PDF export','maintenance calculator'],artifacts:temp}));
 }catch(error){
  console.error(log.slice(-2500));console.error(errors);
  if(page)await page.screenshot({path:path.join(temp,'failure.png'),fullPage:true});
  console.error('Artifacts: '+temp);throw error;
 }finally{await browser?.close();server.kill();}
})().catch(error=>{console.error(error);process.exitCode=1;});
