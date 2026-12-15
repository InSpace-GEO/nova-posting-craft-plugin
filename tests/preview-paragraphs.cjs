// Run from the repository root with jsdom 26 available on NODE_PATH.
// Exercise the preview handlers in isolation. Geometry is stubbed because jsdom has no layout engine.
const {JSDOM}=require('jsdom');
const assert=require('node:assert/strict');
const src=require('fs').readFileSync('src/resources/preview.js','utf8');
const code=src.slice(src.indexOf('function setup(form)'),src.indexOf('  const shells ='));
const values={title:'Garden',intro:{formattedText:'First.Second.'},'rich:intro:p:1':'First.','rich:intro:p:2':'Second.'};
function render(html,samples=values,types={}){
 const {window:w}=new JSDOM('<form><select name="entry"></select><select name="field"></select><div data-rule-inputs></div><div><iframe></iframe></div><p class="nova-status"></p><span data-preview-mixed></span></form>',{runScripts:'outside-only'});
 const f=w.document.forms[0],field=f.elements.field,frame=f.querySelector('iframe'),d=frame.contentDocument;
 for(const k in samples){const opt=new w.Option(k,k);opt.dataset.valueType=types[k]||'text';field.add(opt);}
 d.body.innerHTML=html.startsWith('<main>')?html:'<main><h1>Garden</h1>'+html+'</main>';
 d.defaultView.Element.prototype.getClientRects=()=>[{}];
 frame.contentWindow.scrollBy=()=>{};
 w.eval('function setupRules(){} function setupExampleSearch(){} class ResizeObserver {observe(){}} function setupExampleFrame(){return {isReady:()=>true}} function previewRegion(doc){return doc.querySelector("main")} '+code+';setup(document.forms[0]);');
 for(const [name,detail] of [['values',samples],['states',Object.fromEntries(Object.keys(samples).map(k=>[k,'unmapped']))]])f.dispatchEvent(new w.CustomEvent('nova-preview-'+name,{detail}));
 return {d,field,f};
}
const block='<div class="copy">First.<br>Second.</div>';
const {d,field,f}=render('<div>First.Second.</div><div>First.Second.</div>'+block);
assert.equal(d.querySelector('h1').dataset.novaPreviewMark,'selected');
for(let i=0;i<4;i++){
 const spans=d.querySelectorAll('.copy span');
 assert.equal(spans.length,2);
 spans[i%2].click();
 assert.equal(field.value,'rich:intro:p:'+(i%2+1));
 assert.equal(spans[i%2].dataset.novaPreviewMark,'selected');
 f.querySelector('button[value=intro]').click();
 assert.equal(d.querySelector('.copy').dataset.novaPreviewMark,'selected');
}
for(const html of [block+block,'<div>Second.<br>First.</div>','<div>First.<br>Second.<br>Extra</div>','<nav>'+block+'</nav>','<div hidden>'+block+'</div>']){
 assert.equal(render(html).d.querySelectorAll('[data-nova-preview-paragraph]').length,0);
}
assert.equal(render(block,{...values,intro:{formattedText:'First. Second.'}}).d.querySelectorAll('[data-nova-preview-paragraph]').length,2);
const native=render('<div><p>First.</p><p>Second.</p></div>');
native.d.querySelector('p').click();
assert.equal(native.field.value,'rich:intro:p:1');
console.log('Preview selection, repeated clicks, parent choice, exclusions, ambiguity, native paragraphs passed');
{
const ancestor='matrix:groups:one:title',heading='matrix:groups:one:columns:two:heading';
const headingValues={[ancestor]:'Example heading',[heading]:{formattedText:'Example heading'},['rich:'+heading+':p:1']:'Example heading'};
const column=render('<h2>Example heading</h2>',headingValues);
column.d.querySelector('h2').click();
assert.equal(column.field.value,'rich:'+heading+':p:1');
assert(column.f.querySelector('button[value="'+heading+'"]'));
assert.equal(render('<h2>Example heading</h2><h2>Example heading</h2>',headingValues).d.querySelectorAll('h2[data-nova-preview-mark]').length,0);
}
const generic=render('<h1>Custom heading</h1>',{title:'Internal name',customTitle:{formattedText:'Custom heading'},'rich:customTitle:p:1':'Custom heading'});
generic.d.querySelectorAll('h1')[1].click();
assert.equal(generic.field.value,'rich:customTitle:p:1');
const column='matrix:columns:abc:body';
const nested=render('<section><h2>Section heading</h2><p>Text</p></section>',{
 [column]:{formattedText:'Section headingText'},['rich:'+column+':h2:1']:'Section heading',['rich:'+column+':p:1']:'Text'});
nested.d.querySelector('h2').click();
assert.equal(nested.field.value,'rich:'+column+':h2:1');
const article=render('<p>Before</p><a href="/visit">Book</a><p>After</p>',{title:'Garden',body:{
 formattedText:'BeforeAfter',embeddedBlocks:[{tag:'p',text:'Before'},{tag:'p',text:'After'}]}});
article.d.querySelector('p').click();
assert.equal(article.field.value,'body');
assert.equal(article.d.querySelectorAll('p[data-nova-preview-mark="selected"]').length,2);
assert.equal(article.d.querySelector('a').hasAttribute('data-nova-preview-mark'),false);
console.log('Custom title, nested heading and embedded article preview passed');
if(process.argv.includes('--native')){
 const records=require('node:fs').readFileSync(0,'utf8').split(/\r?\n/).filter(line=>line.startsWith('DOM '));
 assert.equal(records.length,2);
 for(const line of records){
  const [kind,markup,samples,types]=JSON.parse(line.slice(4));
  const {d,field}=render(markup,samples,types);
  d.querySelector('h1').click();
  assert.equal(field.value,'title');
  d.querySelector(kind==='service'?'.summary [data-nova-preview-paragraph]':'div p').click();
  assert.equal(field.value,'rich:sampleIntro:p:1');
  if(kind==='service'){
   d.querySelector('.section-title').click();
   assert.match(field.value,/:sampleHeading:p:1$/);
   d.querySelector('section h2:not(.section-title)').click();
   assert.match(field.value,/^rich:matrix:(?:sampleColumns|sampleSectionsMixed:[^:]+:sampleCells):[^:]+:sampleCopy:h2:1$/);
   d.querySelector('a').click();
   assert.match(field.value,/^(label:)?matrix:sampleSectionsMixed:[^:]+:sampleCells:[^:]+:sampleContactButtons:[^:]+:demoHyperCta$/);
   d.querySelector('a[href^="mailto:"]').click();
   assert.match(field.value,/sampleEmail$/);
   d.querySelector('a[href*="themas"]').click();
   assert.equal(field.value,'adviesThemas');
   d.querySelector('img').click();
   assert.equal(field.value,'sampleGallery');
  }else{
   d.querySelector('article p').click();
   assert.equal(field.value,'sampleArticle');
   assert.equal(d.querySelectorAll('article p[data-nova-preview-mark=selected]').length,2);
  }
  console.log(kind+' native preview matched');
 }
}
