<?php
use craft\elements\Entry;
use craft\fieldlayoutelements\CustomField;
use craft\models\{EntryType, FieldLayoutTab, Section, Section_SiteSettings};
use InSpace\NovaCraft\controllers\DraftController;
use InSpace\NovaCraft\DraftWriter;

$storage = sys_get_temp_dir().'/nova-discovery-'.bin2hex(random_bytes(6));
putenv('CRAFT_STORAGE_PATH='.$storage);
$_SERVER = ['SCRIPT_NAME'=>'/index.php','REQUEST_URI'=>'/admin/nova','HTTP_HOST'=>'localhost:18751',
    'SERVER_NAME'=>'localhost','REQUEST_METHOD'=>'POST'] + $_SERVER;
$_SERVER['SCRIPT_FILENAME'] = '/app/web/index.php';
require '/app/bootstrap.php';
$app = require CRAFT_VENDOR_PATH.'/craftcms/cms/bootstrap/web.php';
set_exception_handler(static function(Throwable $e) { fwrite(STDERR,$e.PHP_EOL); exit(1); });
$site = $app->getSites()->getSiteByHandle('novaDutchPreview');
if ($site?->getBaseUrl() !== 'http://localhost:18751/nl/') { throw new RuntimeException('Requires the local Dutch fixture.'); }
$entries = $app->getEntries();
$fields = $app->getFields();
$actor = $app->getUsers()->getUserByUsernameOrEmail('editor');
$app->getUser()->setIdentity($actor);
$controller = new DraftController('draft', $app->getPlugins()->getPlugin('nova'));
function ensureSaved(bool $ok,$item): void {
    if (!$ok) { throw new RuntimeException(json_encode($item->getErrors())); }
}
function fixtureType($key,$custom,$automatic=null) {
    global $entries;
    if ($type=$entries->getEntryTypeByHandle($key)) { return $type; }
    $type=new EntryType(['name'=>$key,'handle'=>$key]);
    if ($automatic) {
        $type->hasTitleField=false;
        $type->titleFormat=$automatic;
    }
    $layout=$type->getFieldLayout();
    $tab=new FieldLayoutTab(['name'=>'Content']);
    $tab->setLayout($layout);
    $tab->setElements([...($automatic ? [] : [new \craft\fieldlayoutelements\TitleField()]),...array_map(fn($f)=>new CustomField($f),$custom)]);
    $layout->setTabs([$tab]);
    $type->setFieldLayout($layout);
    ensureSaved($entries->saveEntryType($type),$type);
    return $type;
}
function fixtureField($key,$class,$settings=[]) {
    global $fields;
    if ($field=$fields->getFieldByHandle($key)) { return $field; }
    $field=new $class(['name'=>$key,'handle'=>$key]+$settings);
    ensureSaved($fields->saveField($field),$field);
    return $field;
}
$email=$fields->getFieldByHandle('sampleEmail') ?? throw new RuntimeException('Run tests/hyper.php first.');
$button=fixtureType('sampleContactButton',[$fields->getFieldByHandle('demoHyperCta'),$email]);
$intro=fixtureField('sampleIntro',\craft\ckeditor\Field::class);
$copy=fixtureField('sampleCopy',\craft\ckeditor\Field::class);
$column=fixtureType('sampleColumn',[$copy]);
$builder=fixtureField('sampleColumns',\craft\fields\Matrix::class,['entryTypes'=>[$column]]);
$buttons=fixtureField('sampleContactButtons',\craft\fields\Matrix::class,['entryTypes'=>[$button]]);
$heading=fixtureField('sampleHeading',\craft\ckeditor\Field::class);
$text=fixtureType('sampleCell',[$heading,$copy,$buttons],'{{ sampleHeading|striptags }}');
$nested=fixtureField('sampleCells',\craft\fields\Matrix::class,['entryTypes'=>[$text]]);
$group=fixtureType('samplePanel',[$nested,$fields->getFieldByHandle('sampleInternal')]);
$sharedType=fixtureType('sampleSharedText',[]);
$sharedSection=$entries->getSectionByHandle('sampleSharedText');
if (!$sharedSection) {
    $sharedSection=new Section(['name'=>'Sample shared text','handle'=>'sampleSharedText','type'=>Section::TYPE_CHANNEL,'propagationMethod'=>\craft\enums\PropagationMethod::None]);
    $sharedSection->setEntryTypes([$sharedType]);
    $sharedSection->setSiteSettings([new Section_SiteSettings(['siteId'=>$site->id,'hasUrls'=>false])]);
    ensureSaved($entries->saveSection($sharedSection),$sharedSection);
}
foreach (['invite'=>'Request a consultation','feedback'=>'Helpful advice'] as $slug=>$label) {
    $shared[$slug]=Entry::find()->sectionId($sharedSection->id)->siteId($site->id)->slug($slug)->one();
    if (!$shared[$slug]) {
        $item=new Entry(['title'=>$label,'slug'=>$slug,'siteId'=>$site->id,'typeId'=>$sharedType->id,'sectionId'=>$sharedSection->id,'authorIds'=>[$actor->id]]);
        ensureSaved($app->getElements()->saveElement($item),$item);
        $shared[$slug]=$item;
    }
}
$mode=fixtureField('sampleMode',\craft\fields\Dropdown::class,['options'=>[['label'=>'Action','value'=>'action'],['label'=>'Reviews','value'=>'reviews']]]);
$tone=fixtureField('sampleTone',\craft\fields\Dropdown::class,['options'=>[['label'=>'Light','value'=>'light'],['label'=>'Dark','value'=>'dark']]]);
$related=fixtureField('sampleRelated',\craft\fields\Entries::class,['sources'=>['section:'.$sharedSection->uid],'maxRelations'=>1]);
$insert=fixtureType('sampleInsert',[$mode,$tone,$related],'{sampleMode.label}');
$sections=fixtureField('sampleSectionsMixed',\craft\fields\Matrix::class,['entryTypes'=>[$group,$insert]]);
$articleButton=fixtureType('sampleButton',[$fields->getFieldByHandle('demoHyperCta')]);
$article=fixtureField('sampleArticle',\craft\ckeditor\Field::class,['toolbar'=>['bold','createEntry'],'entryTypes'=>[$articleButton]]);
$cta=[['handle'=>$fields->getFieldByHandle('demoHyperCta')->defaultLinkType,'linkValue'=>'https://example.test/appointment','linkText'=>'Book now','newWindow'=>true]];
$topics=$fields->getFieldByHandle('adviesThemas');
$volume=$app->getVolumes()->getVolumeByHandle('novaDemoMedia');
$pictures=fixtureField('sampleGallery',\craft\fields\Assets::class,['sources'=>['volume:'.$volume->uid],
    'defaultUploadLocationSource'=>'volume:'.$volume->uid,'targetSiteId'=>$app->getSites()->getPrimarySite()->uid,
    'restrictFiles'=>true,'allowedKinds'=>['image']]);
$asset=\craft\elements\Asset::find()->siteId($app->getSites()->getPrimarySite()->id)->volumeId($volume->id)->filename('screen-profiel.png')->one();
$topic=\craft\elements\Category::find()->siteId($site->id)->slug('lichtregeling')->one();
$otherTopic=\craft\elements\Category::find()->siteId($site->id)->slug('houtafwerking')->one();
$variant=getenv('NOVA_LAYOUT_ROUTES') ?: '';
$formats=[
    'native'=>"{{ object.level == 1 ? 'stories' : 'stories/' ~ object.slug }}",
    'flat'=>"{{ object.level == 1 ? 'repairs' : 'repairs/' ~ object.slug }}",
    'nested'=>"{{ object.level == 1 ? 'catalog' : (object.level == 2 ? 'catalog/' ~ object.slug : 'catalog/' ~ object.parent.slug ~ '/' ~ object.slug) }}",
    'generic'=>"{{ object.level == 1 ? object.slug : object.parent.slug ~ '/' ~ object.slug }}",
];
$kinds=match($variant) { 'nested','generic'=>['service'],'native'=>['informative'],default=>['service','informative'] };
foreach ($kinds as $kind) {
    $tree=($kind==='service' || $variant==='native') && isset($formats[$variant]);
    $dynamic=$kind==='informative' && $variant==='flat';
    $format=$tree ? $formats[$variant] : ($dynamic ? 'news/{adviesThemas.one().slug}/{slug}' : $kind.'/{slug}');
    $key='sample'.ucfirst($kind).($kind==='informative'?'Mixed':'MixedSections').ucfirst($variant);
    $type=fixtureType($key,[$intro,...($kind==='service'?[$sections,$topics,$pictures,$article]:[$article,$builder,...($dynamic ? [$topics] : [])])]);
    $section=$entries->getSectionByHandle($key);
    if (!$section) {
        $section=new Section(['name'=>$key,'handle'=>$key,'type'=>$tree ? Section::TYPE_STRUCTURE : Section::TYPE_CHANNEL,'propagationMethod'=>\craft\enums\PropagationMethod::None]);
        if ($tree) { $section->maxLevels=$variant==='generic'?2:3; }
        $section->setEntryTypes([$type]);
        $section->setSiteSettings([new Section_SiteSettings(['siteId'=>$site->id,'hasUrls'=>true,'uriFormat'=>$format,'template'=>'nova-demo/sample'.ucfirst($kind)])]);
        ensureSaved($entries->saveSection($section),$section);
    }
    $slug='sample-'.bin2hex(random_bytes(5));
    $example=new Entry(['title'=>ucfirst($kind).' layout '.substr($slug,-5),'slug'=>$slug,'siteId'=>$site->id,'typeId'=>$type->id,'sectionId'=>$section->id,'authorIds'=>[$actor->id]]);
    if ($dynamic) { $example->setFieldValue('adviesThemas',[$topic->id]); }
    if ($tree) {
        $parent=null;
        foreach ($variant==='generic'?['offices']:['landing','branch'] as $part) {
            $ancestor=Entry::find()->sectionId($section->id)->siteId($site->id)->slug($part)->one();
            if (!$ancestor) {
                $ancestor=new Entry(['title'=>ucfirst($part),'slug'=>$part,'siteId'=>$site->id,'typeId'=>$type->id,'sectionId'=>$section->id,'authorIds'=>[$actor->id]]);
                $ancestor->setParent($parent);
                $ancestor->placeInStructure=true;
                ensureSaved($app->getElements()->saveElement($ancestor),$ancestor);
            }
            $parent=Entry::find()->id($ancestor->id)->siteId($site->id)->one();
            if ($part==='landing' && \InSpace\NovaCraft\TemplateSync::sectionRoute($parent)!==null) {
                throw new LogicException('Fixed landing page accepted for route sync');
            }
        }
        $example->setParent($parent);
        $example->placeInStructure=true;
    }
    $example->setFieldValue('sampleIntro','<p>First.</p><p>Second.</p>');
    if ($kind==='service') {
        $example->setFieldValues(['adviesThemas'=>[$topic->id],'sampleGallery'=>[$asset->id]]);
    }
    $rows=[
            'new1'=>['type'=>'sampleColumn','title'=>'Left','fields'=>['sampleCopy'=>'<h2>Heading</h2><p>Example paragraph</p><p>Remove me</p>']],
            'new2'=>['type'=>'sampleColumn','title'=>'Right','fields'=>['sampleCopy'=>'<p>Second column</p>']]];
    if ($kind==='service') {
        $rows['new1']['fields']['sampleContactButtons']=['new1'=>['type'=>'sampleContactButton','title'=>'Action','fields'=>['demoHyperCta'=>$cta,'sampleEmail'=>[['handle'=>'sampleEmail','linkValue'=>'first@example.test','linkText'=>'Email us']]]]];
        $rows['new1']['fields']['sampleHeading']='<p>Schedule a visit</p>';
        $rows['new2']['fields']['sampleHeading']='<p>Other details</p>';
        $rows['new1']['fields']['sampleCopy'].='<p>- First line<br>- Second line</p>';
        foreach ($rows as &$row) { $row['type']='sampleCell'; unset($row['title']); }
        unset($row);
        $ref=Entry::find()->section('demoHyper')->slug('example')->siteId($app->getSites()->getPrimarySite()->id)->one();
        $example->setFieldValue('sampleSectionsMixed',['new1'=>['type'=>'samplePanel','title'=>'Schedule a visit','fields'=>[
            'sampleCells'=>['new1'=>$rows['new1']],'sampleInternal'=>[['handle'=>'sampleInternal','linkValue'=>[$ref->id],'linkSiteId'=>$ref->siteId,'linkText'=>'Reference']]]],
            'new2'=>['type'=>'sampleInsert','slug'=>'action','fields'=>['sampleMode'=>'action','sampleTone'=>'dark','sampleRelated'=>[$shared['invite']->id]]],
            'new3'=>['type'=>'samplePanel','title'=>'Other details','fields'=>['sampleCells'=>['new1'=>$rows['new2']]]],
            'new4'=>['type'=>'sampleInsert','slug'=>'reviews','fields'=>['sampleMode'=>'reviews','sampleTone'=>'light']],
        ]);
    } else {
        $example->setFieldValue('sampleColumns',$rows);
    }
    ensureSaved($app->getElements()->saveElement($example),$example);
    if ($kind==='informative') {
        $child=new Entry(['siteId'=>$site->id,'fieldId'=>$article->id,'typeId'=>$articleButton->id,'title'=>'Booking','authorIds'=>[$actor->id]]);
        $child->setOwner($example);
        $child->setPrimaryOwner($example);
        $child->setFieldValue('demoHyperCta',$cta);
        ensureSaved($app->getElements()->saveElement($child),$child);
        $secondChild=new Entry(['siteId'=>$site->id,'fieldId'=>$article->id,'typeId'=>$articleButton->id,'title'=>'Visit','authorIds'=>[$actor->id]]);
        $secondChild->setOwner($example);
        $secondChild->setPrimaryOwner($example);
        $secondChild->setFieldValue('demoHyperCta',[['linkText'=>'Visit us','linkValue'=>'https://example.test/visit']+$cta[0]]);
        ensureSaved($app->getElements()->saveElement($secondChild),$secondChild);
        $example->setFieldValue('sampleArticle','<p>Before</p><craft-entry data-entry-id="'.$child->id.'">&nbsp;</craft-entry><p>After</p><craft-entry data-entry-id="'.$secondChild->id.'">&nbsp;</craft-entry>');
        ensureSaved($app->getElements()->saveElement($example),$example);
    }
    $example=Entry::find()->siteId($site->id)->id($example->id)->one();
    $params=['entryId'=>$example->id,'siteId'=>$site->id,'field'=>'title','contentType'=>$kind];
    $call=function(array $request) use ($app,$controller,$params) {
        $app->getRequest()->setBodyParams($request+$params);
        $response=$controller->actionRule();
        if ($response->getStatusCode()!==200) { throw new RuntimeException(json_encode($response->data)); }
        return $response->data;
    };
    $private=$app->getPath()->getStoragePath().'/nova-private';
    if (!str_starts_with($private,$storage.'/')) { throw new RuntimeException('Expected isolated test storage'); }
    $file=$storage.'/template-'.$kind.'.json';
    file_put_contents($file,json_encode(['settings'=>['revision'=>1,'defaults'=>[],'routes'=>[]],'template'=>null]));
    $socket=stream_socket_server('tcp://127.0.0.1:0');
    $address=stream_socket_get_name($socket,false);
    fclose($socket);
    $server=proc_open([PHP_BINARY,'-S',$address,__DIR__.'/template-service.php'],[1=>['file',$file.'.log','a'],2=>['file',$file.'.log','a']],$pipes,null,['NOVA_TEST_TEMPLATE_STATE'=>$file]);
    register_shutdown_function(static function() use ($server) { if (is_resource($server)) { proc_terminate($server); proc_close($server); } });
    for ($i=0;$i<100;$i++) {
        $ready=@stream_socket_client('tcp://'.$address,$errno,$message,0.1);
        if ($ready) { fclose($ready); break; }
        usleep(20000);
    }
    if (!$ready) { throw new RuntimeException('Template fixture did not start'); }
    $credentials=['operation'=>'save','base_url'=>'http://'.$address,'site_id'=>'00000000-0000-4000-8000-000000000001','token'=>'fixture'];
    \InSpace\NovaCraft\Connection::handle($private,$app->getConfig()->getGeneral()->securityKey,$credentials);
    $layout=$call(['operation'=>'read']);
    echo "Example ".$example->getUrl().PHP_EOL;
    if (getenv('NOVA_LAYOUT_DOM_TEST')==='1') {
        $markup=$app->getView()->renderTemplate('nova-demo/sample'.ucfirst($kind),['entry'=>$example],\craft\web\View::TEMPLATE_MODE_SITE);
        echo 'DOM '.json_encode([$kind,$markup,$layout['previewValues'],$layout['matrixTypes']]).PHP_EOL;
    }
    $values=['title'=>'Mapped page','sampleIntro'=>'<p>New introduction</p>'];
    $roles=['title'=>'h1','sampleIntro'=>'intro'];
    $omit=[];
    if ($kind==='service') {
        $values+=['adviesThemas'=>$otherTopic->getUrl(),'sampleGallery'=>$asset->getUrl()];
        $roles+=['adviesThemas'=>'category_url','sampleGallery'=>'image_url'];
        $groupRow=$example->sampleSectionsMixed->one();
        $prefix='matrix:sampleSectionsMixed:'.$groupRow->uid.':sampleCells:';
        $columns=$groupRow->sampleCells->all();
        $first=$prefix.$columns[0]->uid.':sampleCopy';
        $titleKey='rich:'.$prefix.$columns[0]->uid.':sampleHeading:p:1';
        $values[$titleKey]='New section';
        $roles[$titleKey]='h1';
        $values["rich:$first:run-p:2"]='New line';
        $roles["rich:$first:run-p:2"]='intro';
        $later=$example->sampleSectionsMixed->all()[2];
        $second='matrix:sampleSectionsMixed:'.$later->uid.':sampleCells:'.$later->sampleCells->one()->uid.':sampleCopy';
        $link=$prefix.$columns[0]->uid.':sampleContactButtons:'.$columns[0]->sampleContactButtons->one()->uid.':demoHyperCta';
        $mail=$prefix.$columns[0]->uid.':sampleContactButtons:'.$columns[0]->sampleContactButtons->one()->uid.':sampleEmail';
        $values+=[$mail=>'help@example.test','label:'.$mail=>'Write to us'];
        $roles+=[$mail=>'email','label:'.$mail=>'button_text'];
        $values+=["rich:$first:h2:1"=>'New heading',"rich:$first:p:1"=>'New paragraph',$second=>'<p>New body</p>',$link=>'https://example.test/contact','label:'.$link=>'Contact us'];
        $roles+=["rich:$first:h2:1"=>'h1',"rich:$first:p:1"=>'intro',$second=>'content',$link=>'link_url','label:'.$link=>'button_text'];
        $omit[]="rich:$first:p:2";
    } else {
        $columnKey='matrix:sampleColumns:'.$example->sampleColumns->one()->uid.':sampleCopy';
        $values["rich:$columnKey:h2:1"]='New sidebar';
        $roles["rich:$columnKey:h2:1"]='h1';
        $omit[]="rich:$columnKey:p:2";
        $values['sampleArticle']='<p>New opening</p><p>New ending</p>';
        $roles['sampleArticle']='content';
    }
    $changes=[];
    foreach ($roles+array_fill_keys($omit,'omit') as $key=>$purpose) {
        if (!isset($layout['purposes'][$key][$purpose])) { throw new RuntimeException("Missing $purpose for $key"); }
        $changes[$key]=['purpose'=>$purpose];
    }
    $call(['operation'=>'saveLayout','revision'=>(string)$layout['revision'],'layoutOwner'=>$layout['layoutOwner'],'changes'=>json_encode($changes)]);
    $saved=$call(['operation'=>'read']);
    if ($saved['revision']!==$layout['revision']+1) { throw new RuntimeException('Missing saved layout'); }
    $expectedPrefix=match(true) {
        $dynamic=>'news/'.$topic->slug.'/',
        $tree=>['native'=>'stories/','flat'=>'repairs/','nested'=>'catalog/branch/','generic'=>'offices/'][$variant],
        default=>$kind.'/',
    };
    if ($layout['sectionPrefix']!=='/nl/'.$expectedPrefix) { throw new RuntimeException('Unexpected prefix '.json_encode($layout['sectionPrefix'])); }
    $sync=$call(['operation'=>'sync',...($variant ? ['syncPrefix'=>$layout['sectionPrefix']] : []),'revision'=>(string)$saved['revision'],'layoutOwner'=>$saved['layoutOwner']]);
    $template=json_decode(file_get_contents($file),true)['template'];
    proc_terminate($server);
    proc_close($server);
    $config=['id'=>$sync['template_id'],'revision'=>$sync['template_revision'],'name'=>$template['name'],'page_type'=>$kind,'fields'=>$template['definition']['fields'],'groups'=>[]];
    $resolve=function(array $input) use ($private,$credentials,$config) {
        $content=[];
        foreach ($input as $handle=>$value) { $content['field_'.hash('sha256',$handle)]=$value; }
        return \InSpace\NovaCraft\DeliveryPlan::resolve($private,$credentials['base_url'],$credentials['site_id'],[
            'site_id'=>$credentials['site_id'],'configuration'=>$config,'content'=>$content]);
    };
    $plan=$resolve($values);
    $delivery=['id'=>'00000000-0000-4000-8000-000000000001','site_id'=>'00000000-0000-4000-8000-000000000002','client_id'=>'11','domain_id'=>'12','content_item_id'=>'13','version_number'=>1,'url_id'=>'100','content_item_version_id'=>'101','source_sha256'=>str_repeat('e',64),'language'=>$site->language,'url'=>$site->getBaseUrl().$expectedPrefix.'draft-'.$slug,'publication_status'=>'draft'];
    if ($kind==='service') {
        foreach (['https://example.test/unknown',$example->getUrl(),$topic->getUrl().'?x=1'] as $badUrl) {
            try {
                \InSpace\NovaCraft\NativeField::resolveCategory($topics,$plan['category_groups']['adviesThemas'],$badUrl,$actor,$site->id);
                throw new LogicException('An invalid category URL was accepted');
            } catch (RuntimeException $error) {
                if (!str_contains($error->getMessage(),'category')) { throw $error; }
            }
        }
    }
    if ($tree || $dynamic) {
        $wrong=array_replace($delivery,['url'=>$site->getBaseUrl().'wrong/draft-'.$slug]);
        try {
            DraftWriter::create($storage.'/wrong',$wrong,$plan,(string)$actor->id);
            throw new LogicException('Wrong destination accepted');
        } catch (RuntimeException $error) {
            if (!str_contains($error->getMessage(),$tree?'Structure example':'exact URI')) { throw $error; }
        }
        if (Entry::find()->siteId($site->id)->slug('draft-'.$slug)->status(null)->drafts(null)->exists()) {
            throw new LogicException('Unexpected draft after rejected delivery');
        }
        echo "Wrong destination rejected without a retained draft\n";
    }
    foreach (['create','update','replay'] as $phase) {
        if ($phase==='update') {
            $delivery['version_number']=2;
            $delivery['id']='00000000-0000-4000-8000-000000000003';
            $delivery['content_item_version_id']='102';
            $delivery['source_sha256']=str_repeat('f',64);
            if ($kind==='service') { $values[$mail]='second@example.test'; $values['adviesThemas']=$topic->getUrl(); }
            $plan=$resolve(str_replace(['New','Contact us','/contact'],['Updated','Contact again','/again'],$values));
        }
        $id=DraftWriter::create($storage.'/'.$kind,$delivery,$plan,(string)$actor->id,false,false,$updated,$verified);
        if ($phase==='create') { $originalId=$id; }
        $draft=Entry::find()->siteId($site->id)->drafts()->status(null)->id($id)->one();
        if ($tree && ($draft->getParentId()!=$parent->id || $draft->level!==$example->level)) { throw new RuntimeException('Incorrect Structure placement'); }
        if ($id!==$originalId || !$draft->getIsUnpublishedDraft()) { throw new RuntimeException('Unexpected draft identity or state'); }
        $prefix=$phase==='create'?'New':'Updated';
        if ($kind==='service') {
            $panels=$draft->sampleSectionsMixed->all();
            if (count($panels)!==4 || $panels[1]->sampleMode->value!=='action' || $panels[1]->sampleTone->value!=='dark'
                || $panels[1]->sampleRelated->ids()!==[$shared['invite']->id] || $panels[3]->sampleMode->value!=='reviews'
                || $panels[3]->sampleTone->value!=='light' || $panels[3]->sampleRelated->ids()!==[]) {
                throw new RuntimeException('Related action or automatic review settings changed');
            }
            $internal=$draft->sampleSectionsMixed->one()->sampleInternal->first();
            if ((int)((array)$internal->linkValue)[0]!==$ref->id || $internal->linkText!=='Reference') {
                throw new RuntimeException('Related entry link changed');
            }
            $html=$draft->sampleSectionsMixed->one()->sampleCells->one()->sampleCopy->getRawContent();
            $action=$draft->sampleSectionsMixed->one()->sampleCells->one()->sampleContactButtons->one()->demoHyperCta->first();
            if ($html!=="<h2>$prefix heading</h2><p>$prefix paragraph</p><p>- First line<br />$prefix line</p>" || $action->linkValue!==$plan['values'][$link] ||
                !$action->newWindow || $action->linkText!==$plan['values']['label:'.$link] || $panels[2]->sampleCells->one()->sampleCopy->getRawContent()!==$plan['values'][$second]) {
                throw new RuntimeException("Incorrect service output $html");
            }
        } else {
            $html=$draft->sampleArticle->getRawContent();
            $copyChild=Entry::find()->owner($draft)->fieldId($article->id)->siteId($site->id)->status(null)->one();
            if (!$copyChild || $copyChild->id===$child->id || $copyChild->primaryOwnerId!=$draft->id || $copyChild->demoHyperCta->first()->linkText!=='Book now'
                || !str_starts_with($html,"<p>$prefix opening</p><craft-entry") || !str_contains($html,"</craft-entry><p>$prefix ending</p><craft-entry") || $verified['sampleArticle']!==$html) {
                throw new RuntimeException("Incorrect embedded article $html");
            }
        }
        $output=$app->getView()->renderTemplate('nova-demo/sample'.ucfirst($kind),['entry'=>$draft],\craft\web\View::TEMPLATE_MODE_SITE);
        $expected=$kind==='service' ? ["$prefix section","$prefix heading","$prefix paragraph","$prefix line",$plan['values']['label:'.$link],'Request a consultation',"$prefix body",'Helpful advice']
            : ["$prefix opening",'Book now',"$prefix ending",'Visit us',"$prefix sidebar"];
        if ($kind==='service' && (!str_contains($output,'mailto:'.$values[$mail]) || !str_contains($output,'Write to us') || !str_contains($output,$values['adviesThemas']) || !str_contains($output,$asset->getUrl()))) {
            throw new RuntimeException('Mapped category or gallery did not render');
        }
        $cursor=0;
        foreach ($expected as $part) {
            $position=strpos($output,$part,$cursor);
            if ($position===false) { throw new RuntimeException("Unexpected rendering, missing $part"); }
            $cursor=$position+strlen($part);
        }
        if (str_contains($output,'Remove me') || !str_contains($output,"$prefix introduction")) { throw new RuntimeException('Unexpected rendered introduction or omission'); }
        if ($phase==='create') {
            if ($kind==='service') {
                $block=$draft->sampleSectionsMixed->one();
                if ($block->title!=='Schedule a visit') { throw new RuntimeException('Section name overwritten'); }
                $block->title='Editor heading';
                ensureSaved($app->getElements()->saveElement($block),$block);
            } else {
                $copyChild->title='Editor button';
                ensureSaved($app->getElements()->saveElement($copyChild),$copyChild);
            }
        } elseif (($kind==='service' && $draft->sampleSectionsMixed->one()->title!=='Editor heading')
            || ($kind==='informative' && $copyChild->title!=='Editor button')) {
            throw new RuntimeException('An unrelated editorial edit was overwritten');
        }
        echo "$kind $phase draft $id passed\n";
    }
    if ($tree) {
        $stale=$plan;
        $stale['example']['placement']['parents'][0][1]='stale-parent';
        try {
            DraftWriter::create($storage.'/'.$kind,$delivery,$stale,(string)$actor->id);
            throw new LogicException('Stale branch accepted');
        } catch (RuntimeException $error) {
            if (!str_contains($error->getMessage(),'branch or URL changed')) { throw $error; }
        }
        echo "Stale branch rejected\n";
    }
    // An editorial change to a mapped whole field must block the next version.
    $draft->setFieldValue('sampleIntro','<p>Independent edit</p>');
    ensureSaved($app->getElements()->saveElement($draft),$draft);
    $delivery['version_number']=3;
    $delivery['content_item_version_id']='103';
    $delivery['id']='00000000-0000-4000-8000-000000000004';
    try {
        DraftWriter::create($storage.'/'.$kind,$delivery,$plan,(string)$actor->id);
        throw new LogicException('A modified article was overwritten');
    } catch (RuntimeException $error) {
        if (!str_contains($error->getMessage(),'outside NOVA')) { throw $error; }
    }
    $source=Entry::find()->siteId($site->id)->id($example->id)->one();
    if ($source->sampleIntro->getRawContent()!=='<p>First.</p><p>Second.</p>' ||
        ($kind==='service' && $source->sampleSectionsMixed->one()->sampleCells->one()->sampleContactButtons->one()->demoHyperCta->first()->linkText!=='Book now') ||
        ($kind==='informative' && !str_contains($source->sampleArticle->getRawContent(),'data-entry-id="'.$child->id.'"'))) {
        throw new RuntimeException('The source example was modified');
    }
    echo "$kind independent edit and example protection passed\n";
}
