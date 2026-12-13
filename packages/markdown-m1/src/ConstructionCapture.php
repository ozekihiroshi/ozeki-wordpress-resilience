<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
require_once __DIR__.'/RecordingState.php';
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/ConstructionOperations.php';
require_once __DIR__.'/ReceiptMaterials.php';
require_once __DIR__.'/ConstructionResultReferences.php';
require_once __DIR__.'/ConstructionInput.php';
require_once __DIR__.'/AdminControl.php';

/** Observer of authenticated normal operations; protection controls capture. */
final class ConstructionCapture {
    private static bool $booted=false;
    private ?int $active=null;
    private array $effects=[];
    private ?string $kind=null;
    private bool $redirect=false;
    private string $redirectUrl='';
    private ?int $restRequest=null;
    private array $importedGroups=[];
    private ?array $markdownExpected=null;
    private array $optionExpected=[];
    /** A preservation failure is not a rejection by WordPress/the owning plugin. */
    private function guarded(string $method): callable {
        return function(...$args)use($method){
            try{return $this->$method(...$args);}
            catch(\Throwable $e){
                $this->active=null;$this->kind=null;
                try{
                    ConstructionJournal::gap('recording_failed',['handler'=>$method]);
                    update_option(ConstructionStream::key('ozeki_resilience_construction_preservation_v2').'_notice','incomplete',false);
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Last-resort fixed diagnostic when the durable failure record cannot be written; no input, credential or exception text is logged.
                }catch(\Throwable $recordError){error_log('Ozeki Resilience: preservation interruption could not be recorded');}
                return in_array($method,['restBefore','restDispatch','restAfter','receiptBefore','optionBefore'],true)?($args[0]??null):null;
            }
        };
    }
    public function boot(): void {
        if(self::$booted)return;self::$booted=true;
        // WordPress calls this only AFTER the endpoint's permission callback.
        add_filter('rest_dispatch_request',$this->guarded('restDispatch'),PHP_INT_MAX,4);
        add_filter('rest_request_after_callbacks',$this->guarded('restAfter'),PHP_INT_MAX,3);
        add_action('ozeki_resilience_before_save_rejected',$this->guarded('beforeSaveRejected'));
        add_filter('pre_update_option',$this->guarded('optionBefore'),PHP_INT_MAX,3);
        // Observe the owning handler's standard nonce verification, not init.
        // Failed checks also fire these hooks: the result must be successful.
        add_action('check_admin_referer',$this->guarded('adminBefore'),PHP_INT_MAX,2);
        add_action('check_ajax_referer',$this->guarded('adminBefore'),PHP_INT_MAX,2);
        add_action('wp_after_insert_post',function($id,$p,$update,$before){
            // Block-theme styles/navigation belong to the prepared environment,
            // not this stream (classic nav_menu_item is covered separately).
            // Core can create these posts on the first ordinary frontend view.
            // Flamingo's derived address book is explicitly outside the inbound
            // adapter. CF7 updates it before the preserved inbound-input hook.
            if(in_array($p->post_type,['wp_global_styles','wp_navigation','flamingo_contact'],true))return;
            if($p->post_type==='revision'||$p->post_status==='auto-draft')return;
            if($this->active===null&&!in_array($p->post_status,['publish','private','inherit'],true)&&(!$before||!in_array($before->post_status,['publish','private','inherit'],true)))return;
            $this->effect('post',['id'=>$id,'post_type'=>$p->post_type]);
        },PHP_INT_MAX,4);
        add_action('delete_attachment',fn($id)=>$this->effect('attachment-delete-attempt',['id'=>$id]),PHP_INT_MAX);
        add_action('deleted_post',function($id,$p){if($p&&!in_array($p->post_type,['revision','wp_global_styles','wp_navigation','flamingo_contact'],true))$this->effect('post-delete',['id'=>$id,'post_type'=>$p->post_type]);},PHP_INT_MAX,2);
        add_action('user_register',fn($id)=>$this->effect('user',['id'=>$id]),PHP_INT_MAX);
        add_action('profile_update',fn($id)=>$this->effect('user',['id'=>$id]),PHP_INT_MAX);
        add_action('acf/import_field_group',[$this,'acfImported'],PHP_INT_MAX);
        // The admin import tool has already consumed/verified its nonce here.
        // This public ACF filter precedes its normal database registration.
        add_filter('acf/prepare_field_group_for_import',function($group){
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ACF consumes its verified nonce to boolean false before this import hook; boolean sentinel only, never persisted as input or used without action/capability checks.
            if(($_POST['_acf_nonce']??null)===false)$this->guarded('adminBefore')('acf.import.validated',true);
            return $group;
        },PHP_INT_MAX);
        add_action('tablepress_event_saved_table',fn($id)=>$this->effect('table-saved',['id'=>(string)$id]),PHP_INT_MAX);
        foreach(['added_option','updated_option'] as $hook)add_action($hook,function($key){if(in_array($key,['wpmembers_settings','wpmembers_fields'],true))$this->effect('option',['name'=>$key]);},PHP_INT_MAX);
        foreach(['created_term','edited_term','delete_term'] as $hook)add_action($hook,function($id,$tt,$taxonomy){
            if(in_array($taxonomy,['category','post_tag','nav_menu'],true))$this->effect('taxonomy',['id'=>(int)$id,'taxonomy'=>$taxonomy]);
        },PHP_INT_MAX,3);
        add_action('set_object_terms',function($id,$terms,$tt,$taxonomy){
            if($this->active===null&&in_array(get_post_status($id),['publish','private','inherit'],true)&&in_array($taxonomy,['category','post_tag','nav_menu'],true))$this->effect('term-relationship',['id'=>(int)$id,'taxonomy'=>$taxonomy]);
        },PHP_INT_MAX,4);
        foreach(['added_user_meta','updated_user_meta','deleted_user_meta'] as $hook)add_action($hook,function($unused,$id,$key){
            if($this->active!==null||in_array($key,['session_tokens','community-events-location','dismissed_wp_pointers'],true)||str_starts_with($key,'_ozeki_resilience'))return;
            $keys=['first_name','last_name','nickname','description','active','wpmem_block'];
            foreach((array)get_option('wpmembers_fields',[]) as $f)if(is_array($f)&&isset($f[2]))$keys[]=$f[2];
            if(in_array($key,$keys,true))$this->effect('member-meta',['id'=>(int)$id,'key'=>$key]);
        },PHP_INT_MAX,3);
        foreach(['added_post_meta','updated_post_meta','deleted_post_meta'] as $hook)add_action($hook,function($unused,$id,$key){
            if(str_starts_with($key,'_ozeki_resilience')||in_array($key,['_edit_lock','_edit_last'],true))return;
            // CF7 creates its local channel-ID cache before the inbound-input
            // hook. The receipt records the form reference and channel input;
            // this derived local ID is not a separate authoring operation.
            if($key==='_flamingo'&&get_post_type($id)==='wpcf7_contact_form')return;
            // Normal frontend rendering regenerates these from the preserved
            // Markdown source. A cache fill is not an authoring operation.
            if(get_post_type($id)==='ozmd_document'&&in_array($key,['_ozmd_rendered_html','_ozmd_render_hash'],true))return;
            if(!in_array(get_post_type($id),['post','page','attachment','ozmd_document','wpcf7_contact_form','flamingo_inbound','acf-field','acf-field-group'],true))return;
            if(!in_array(get_post_status($id),['publish','private','inherit'],true))return;
            if($this->active===null)$this->effect('unrecorded-meta',['id'=>(int)$id,'key'=>(string)$key]);
        },PHP_INT_MAX,3);
        add_filter('wp_redirect',function($url){if($this->active!==null){$this->redirect=true;$this->redirectUrl=$url;}return $url;},PHP_INT_MAX);
        add_action('shutdown',$this->guarded('shutdown'),PHP_INT_MAX);
        add_filter('wpcf7_flamingo_inbound_message_parameters',$this->guarded('receiptBefore'),PHP_INT_MAX);
        add_action('wpcf7_after_flamingo',$this->guarded('receiptAfter'),PHP_INT_MAX);
    }
    private static function withoutCredentials(array $p): array {
        // post_password is a content access condition, not an account credential.
        foreach(array_keys($p) as $key)if(preg_match('/nonce|^password$|^pass[12]$|^pwd$|^user_pass$|^_wp_http_referer$/i',(string)$key))unset($p[$key]);
        return $p;
    }
    private function effect(string $type,array $data): void {
        if($this->active!==null){$this->effects[]=['type'=>$type]+$data;return;}
        // A prepared recovery destination is not yet a protected source. Its
        // normal preparation is covered by a NEW baseline before source use.
        $config=(array)get_option('ozeki_resilience_m1_config',[]);
        $protected=get_option(ConstructionStream::key('ozeki_resilience_construction_preservation_v2'),null)!==null||get_option(ConstructionStream::key('ozeki_resilience_construction_preservation_v2').'_capture',null)!==null;
        if(ConstructionJournal::enabled()&&$protected&&($config['setup_role']??'source')==='source'){
            try{ConstructionJournal::gap('unrecorded_change',['type'=>$type]+$data);}
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Last-resort fixed diagnostic when the durable failure record cannot be written; no input, credential or exception text is logged.
            catch(\Throwable $e){error_log('Ozeki Resilience: unrecorded-change notice could not be persisted');}
        }
    }
    public function acfImported(array $group): void {
        if($this->active===null||$this->kind!=='admin'||empty($group['ID'])||empty($group['key']))return;
        $this->importedGroups[$group['key']]=(int)$group['ID'];
        $this->effect('acf-import',['id'=>(int)$group['ID'],'key'=>$group['key']]);
    }
    private function importCompleted(): bool {
        if(!$this->importedGroups||$this->active===null)return false;
        $entry=ConstructionOperations::read()['entries'][$this->active-1];$i=$entry['input'];
        if(($i['query']['page']??'')!=='acf-tools'||($i['body']['import_type']??'')!=='json')return false;
        $raw=base64_decode($i['files']['acf_import_file']['base64']??'',true);
        $groups=$raw===false?null:json_decode($raw,true);if(!is_array($groups)||!$groups)return false;
        $keys=[];foreach($groups as $group){if(!is_array($group)||empty($group['key'])||isset($keys[$group['key']]))return false;$keys[$group['key']]=true;}
        $expected=array_keys($keys);$actual=array_keys($this->importedGroups);sort($expected);sort($actual);return $expected===$actual;
    }
    public function restDispatch($result,$request,$route,$handler) {
        return $this->restBefore($result,$handler,$request);
    }
    public function restBefore($response,$handler,$request) {
        if(!RecordingState::recording() || $this->active!==null || $response!==null || !current_user_can('manage_options') || !in_array($request->get_method(),['POST','PUT','PATCH','DELETE'],true))return $response;
        $route=$request->get_route();
        if(!preg_match('~^/(wp/v2/(posts|pages|media|categories)(/\d+)?|wp/v2/media/\d+/edit|contact-form-7/v1/contact-forms(/\d+)?)$~D',$route))return $response;
        $this->kind='rest';$this->restRequest=spl_object_id($request);$this->effects=[];$p=$request->get_json_params()??$request->get_body_params();
        $body=ConstructionInput::rest($p,$route,$handler['args']??[]);
        $input=['actor'=>get_current_user_id(),'route'=>$route,'method'=>$request->get_method(),'body'=>$body];
        if ($request->get_method()==='DELETE') {
            $input['query']=ConstructionInput::select($request->get_query_params(),['force']);
            if (array_key_exists('force',$input['query'])) {
                ConstructionInput::validateRestControl('force',$input['query']['force'],['type'=>'boolean']);
            }
        }
        if($route==='/wp/v2/media'){
            $raw=$request->get_body();$disposition=$request->get_header('content-disposition');
            if(strlen($raw)>5*1024*1024)throw new \RuntimeException('Media capture limit');
            $input['upload']=['base64'=>base64_encode($raw),'content_type'=>ConstructionInput::uploadHeader($request->get_header('content-type')),'content_disposition'=>ConstructionInput::uploadHeader($disposition)];
        }
        $this->active=ConstructionOperations::begin('rest',$input);return $response;
    }
    public function optionBefore($value,string $name,$old) {
        if($this->active!==null&&$this->kind==='admin'&&in_array($name,['wpmembers_settings','wpmembers_fields'],true))$this->optionExpected[$name]=$value;
        return $value;
    }
    public function beforeSaveRejected(): void {
        if($this->active===null||$this->effects||!in_array($this->kind,['rest','admin'],true))return;
        ConstructionOperations::finish($this->active,['response'=>null,'effects'=>[],'reason'=>'protected_save_rejected_before_write'],false);
        $this->active=null;$this->kind=null;
    }
    public function restAfter($response,$handler,$request) {
        if($this->kind!=='rest'||$this->active===null||$this->restRequest!==spl_object_id($request))return $response;
        $ok=!is_wp_error($response);$r=$ok?rest_ensure_response($response):null;
        $ok=$ok&&$r->get_status()<400;
        // A failed response after a write is not proof that nothing happened.
        // Keep the attempt unresolved rather than discarding a partial operation.
        if(!$ok&&$this->effects){$this->active=null;$this->kind=null;return $response;}
        $data=$ok?$r->get_data():null;
        ConstructionOperations::finish($this->active,['response'=>$data,'effects'=>$this->effects,'reference_values'=>$ok&&is_array($data)?ConstructionResultReferences::read($request->get_route(),$data):[]],$ok);
        $this->active=null;$this->kind=null;return $response;
    }
    public function adminBefore($verifiedAction=null,$verified=false): void {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Observer runs only after the owning handler reports successful nonce verification; exact route/action, object ID and capability checks follow before capture.
        if(!RecordingState::recording()||$this->active!==null||!in_array($verified,[true,1,2],true)||!is_string($verifiedAction)||(($_SERVER['REQUEST_METHOD']??'')!=='POST')||!current_user_can('manage_options'))return;
        // Read routing controls only after the owner's verification notification.
        $action=AdminControl::read('action','');
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Observer runs only after the owning handler reports successful nonce verification; exact route/action, object ID and capability checks follow before capture.
        if (!isset($_SERVER['SCRIPT_NAME']) || !is_string($_SERVER['SCRIPT_NAME'])) return;
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- adminScript compares the unmodified path against exact site-local routes and returns only a fixed screen name.
        $script = $_SERVER['SCRIPT_NAME']; // Compare the full server path verbatim; only a matching constant is recorded.
        $base = wp_parse_url(admin_url(), PHP_URL_PATH);
        if (!is_string($base)) return;
        $path = ConstructionInput::adminScript($script, $base);
        if ($path === '') return;
        $page='';
        if (isset($_GET['page'])) {
            if (!is_string($_GET['page'])) return;
            $rawPage=filter_var(wp_unslash($_GET['page']),FILTER_VALIDATE_REGEXP,[
                'options'=>['regexp'=>'/^[a-z0-9_-]*$/D'],
            ]);
            if ($rawPage===false) return;
            $page=$rawPage;
        }
        $operation = ConstructionInput::operation($path, $page, $action, AdminControl::read('wpmem_admin_a'), AdminControl::read('import_type'));
        if ($operation === '') return;
        $expected=null;$capability=null;$object=null;
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Observer runs only after the owning handler reports successful nonce verification; exact route/action, object ID and capability checks follow before capture.
        $postId=$_POST['post_ID']??null;$userId=$_POST['user_id']??null;
        if($operation==='editpost'&&(is_string($postId)||is_int($postId))&&ctype_digit((string)$postId)){$object=(int)$postId;$expected='update-post_'.$object;$capability='edit_post';}
        elseif($operation==='ozmd_import_document'){$expected='ozmd_import_document';$capability='edit_posts';}
        elseif(in_array($operation,['update_settings','add_field','edit_field'],true))$expected=match($operation){'update_settings'=>'wpmem-update-settings','add_field','edit_field'=>'wpmem_add_field',default=>null};
        elseif($operation==='createuser'){$expected='create-user';$capability='create_users';}
        elseif($operation==='update'&&(is_string($userId)||is_int($userId))&&ctype_digit((string)$userId)){$object=(int)$userId;$expected='update-user_'.$object;$capability='edit_user';}
        elseif($operation==='tablepress_import'&&class_exists('TablePress')){$expected=\TablePress::nonce('import');$capability='tablepress_import_tables';}
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Owner verification has succeeded; tableId rejects standard-sanitizer changes and validates the TablePress ID format before nonce construction.
        elseif($operation==='tablepress_save_table'&&is_string($_POST['tablepress']['id']??null)&&class_exists('TablePress')){$object=ConstructionInput::tableId(wp_unslash($_POST['tablepress']['id']));$expected=\TablePress::nonce('edit',$object);$capability='tablepress_edit_table';}
        elseif($operation==='acf_import'){$expected='acf.import.validated';$capability=function_exists('acf_get_setting')?acf_get_setting('capability'):'manage_options';}
        if($expected===null||$verifiedAction!==$expected||($capability&&!current_user_can($capability,$object)))return;
        // Core's post nonce does not authorize another plugin's metabox input.
        // Use WordPress's verifier, without calling/consuming the plugin helper.
        foreach(['ozmd_source'=>['ozmd_source_nonce','ozmd_save_markdown_source'],'acf'=>['_acf_nonce','post'],'wpmem_block'=>['wpmem_block_meta_nonce','wpmem_block_meta_nonce']] as $field=>[$nonce,$nonceAction]){
            if($path==='post.php'&&isset($_POST[$field])&&(!is_string($_POST[$nonce]??null)||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[$nonce])),$nonceAction)))return;
        }
        $memberFields=[];if(in_array($path,['user-new.php','user-edit.php'],true))foreach((array)get_option('wpmembers_fields',[]) as $f)if(is_array($f)&&isset($f[2],$f[3])&&array_key_exists($f[2],$_POST))$memberFields[$f[2]]=['type'=>$f[3]];
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- admin selects allowed route fields BEFORE unslashing, validates controls and original-material structure without changing original text.
        $body=ConstructionInput::body($_POST,$operation,$memberFields,true);
        $this->markdownExpected=$operation==='editpost'&&isset($body['ozmd_source'])?['id'=>(int)$postId,'source'=>$body['ozmd_source']]:null;
        $fileKeys=match($operation){'ozmd_import_document'=>['ozmd_file'],'acf_import'=>['acf_import_file'],default=>[]};
        $files=[];foreach(array_intersect_key($_FILES,array_flip($fileKeys)) as $key=>$f){if(is_array($f)&&is_string($f['name']??null)&&is_string($f['tmp_name']??null)&&($f['error']??1)===UPLOAD_ERR_OK&&is_uploaded_file($f['tmp_name'])){
            if(filesize($f['tmp_name'])>5*1024*1024)throw new \RuntimeException('Construction upload exceeds supported limit');
            $name=sanitize_file_name(wp_basename($f['name']));
            if($name===''||!preg_match($key==='ozmd_file'?'/\.(md|markdown)$/iD':'/\.json$/iD',$name))throw new \RuntimeException('Invalid import filename');
            $bytes=file_get_contents($f['tmp_name']);if($bytes===false)throw new \RuntimeException('Cannot read captured upload');
            $files[$key]=['name'=>$name,'base64'=>base64_encode($bytes)];
        }}
        $memberFields=array_intersect_key($memberFields,$body);
        $fields=[];if($operation==='editpost'&&isset($body['acf'])&&function_exists('acf_get_field'))foreach($body['acf'] as $key=>$unused){if(!ConstructionInput::fieldKey($key))throw new \RuntimeException('Invalid ACF field key');$field=acf_get_field($key);if($field)$fields[$key]=['key'=>$field['key'],'type'=>$field['type']];}
        $nonceFields=[];foreach(['_wpnonce','_ajax_nonce','_wpnonce_create-user','_acf_nonce','ozmd_source_nonce','wpmem_block_meta_nonce'] as $key)if(array_key_exists($key,$_POST))$nonceFields[]=$key;
        $query=in_array($operation,['acf_import','update_settings','add_field','edit_field'],true)?['page'=>$page]:[];
        $this->kind='admin';$this->active=ConstructionOperations::begin('admin',['actor'=>get_current_user_id(),'path'=>$path,'query'=>$query,'body'=>$body,'files'=>$files,'field_contracts'=>$fields,'member_fields'=>$memberFields,'nonce_fields'=>$nonceFields]);
    }
    public function shutdown(): void {
        if($this->active===null || $this->kind!=='admin')return;
        $last=error_get_last();if($last&&in_array($last['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR],true))return;
        // update_option intentionally emits no updated_option when the value
        // is unchanged. Observe the normal handler's requested value and read
        // it back; do not confuse a successful no-op with an unknown outcome.
        foreach($this->optionExpected as $name=>$expected)if(get_option($name)!==$expected)return;
        foreach($this->optionExpected as $name=>$expected)if(!array_filter($this->effects,fn($e)=>$e['type']==='option'&&$e['name']===$name))$this->effect('option',['name'=>$name,'read_back'=>true]);
        // A core post update/redirect is not proof that the Markdown handler
        // accepted the source. Preserve an unresolved attempt on mismatch.
        if($this->markdownExpected!==null){
            $id=$this->markdownExpected['id'];
            if(!$id||get_post_type($id)!=='ozmd_document'||get_post_meta($id,'_ozmd_source',true)!==$this->markdownExpected['source'])return;
        }
        // No success inferred from a 200 response. Saves without observed
        // effects or matching requested option values stay pending.
        $optionSaved=(bool)array_filter($this->effects,fn($e)=>$e['type']==='option');
        if($this->effects&&($this->redirect||wp_doing_ajax()||$optionSaved||$this->importCompleted())){
            ConstructionOperations::finish($this->active,['effects'=>$this->effects,'redirect'=>$this->redirectUrl,'reference_values'=>ConstructionResultReferences::effects($this->effects)]);$this->active=null;
        }
    }
    public function receiptBefore(array $input): array {
        if(!RecordingState::recording())return $input;
        if($this->active!==null)throw new \RuntimeException('Nested construction receipt');
        $form=\WPCF7_ContactForm::get_current();if(!$form)throw new \RuntimeException('Missing form identity');
        $dependencies=[];foreach(['contact-form-7/wp-contact-form-7.php','flamingo/flamingo.php'] as $file)$dependencies[$file]=get_file_data(WP_PLUGIN_DIR.'/'.$file,['Version'=>'Version'])['Version'];
        $this->kind='receipt';$this->active=ConstructionOperations::begin('flamingo-add',['form_id'=>$form->id(),'arguments'=>$input,'dependencies'=>$dependencies]);return $input;
    }
    public function receiptAfter(array $result): void {
        if($this->kind!=='receipt'||$this->active===null)return;
        $id=(int)($result['flamingo_inbound_id']??0);if(!$id)return;
        ConstructionOperations::finish($this->active,['id'=>$id,'receipt'=>ReceiptMaterials::result($id)]);$this->active=null;
    }
}
