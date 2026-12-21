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
require_once __DIR__.'/SaveOutcome.php';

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
    private array $selected=[], $same=[], $defaults=[];
    private array $optionExpected=[];
    private ?array $pendingInput=null;
    private array $savedPosts=[];
    private array $postWrites=[];
    /** Request-local only. The owner receives its original filter value unchanged. */
    // Request-local candidates only. Never read another request's latest row.
    private array $before=[], $after=[], $userWrites=[], $tableWrites=[], $acfNames=[], $groupsBefore=[];
    private array $optionConfirmed=[], $optionSame=[];
    private array $writeMarks=[];
    // Only comparable for overlapping requests on this host. These are
    // observations at owner hooks, not timestamps of SQL transactions.
    private function markWrite(string $part): void {
        if ($this->active && $this->kind==='admin' && $this->pendingInput) {
            $this->writeMarks[$part]=hrtime(true);
        }
    }
    private function writeOrder(array $material): array {
        $body=$material['body'];
        $target=match($body['action']??'') {
            'tablepress_save_table'=>'table:'.$body['tablepress']['id'],
            'update'=>'member:'.$body['user_id'],
            'editpost'=>isset($body['acf'])?'acf:'.$body['post_ID']:null,
            default=>match($body['wpmem_admin_a']??''){
                'update_settings'=>'settings',
                'edit_field'=>'field:'.$body['field_arr'],
                default=>null
            }
        };
        if ($target===null || empty($this->writeMarks['main'])) return [];
        return ['write_order'=>['target'=>$target,'marks'=>$this->writeMarks]];
    }

    private function observeMeta(string $kind,int $id,string $key,$value,string $event,bool $done): void {
        if (!$this->active || !$this->pendingInput || $this->kind!=='admin') return;
        $input=$this->pendingInput;
        if ($kind==='user') {
            if (!in_array($input['body']['action']??'',['update','createuser'],true)) return;
            if (!in_array($key,['first_name','last_name','nickname','description'],true)
                && !isset($input['member_fields'][$key])) return;
        } elseif (!in_array($key,['_tablepress_table_options','_tablepress_table_visibility','_wpmem_block','_ozmd_source'],true)
            && !isset($this->acfNames[$key])) return;
        $slot="$kind:$id:$key";
        if (!$done && $key==='_wpmem_block' && $event==='delete') {
            global $wpmem;
            $type=get_post_type($id);
            $this->defaults[$id]=is_object($wpmem) && is_array($wpmem->block??null) && is_string($type)
                ? ($wpmem->block[$type]??null) : null;
        }
        if ($done) $this->after[$slot][]=[$event,$value];
        else $this->before[$slot][]=[$event,$value];
    }

    private function outcome(string $slot): string {
        return SaveOutcome::evaluate(true,$this->before[$slot]??[],$this->after[$slot]??[],$this->same[$slot]??[]);
    }

    private function writePair(string $slot): ?array {
        if (!isset($this->before[$slot]) && !isset($this->after[$slot])) return null;
        if ($this->outcome($slot)==='unknown') throw new \RuntimeException('Unconfirmed or ambiguous write');
        return $this->before[$slot][0];
    }

    /** Compare only at the owner's pre-write decision. Never fetch a later value as material. */
    public function beforeMeta($check,$id,$key,$candidate,$previous) {
        if ($check!==null || !$this->active || $this->kind!=='admin' || !empty($previous)
            || (int)($this->pendingInput['body']['post_ID']??0)!==(int)$id
            || !(isset($this->acfNames[$key]) || ($key==='_ozmd_source' && isset($this->selected['ozmd_source'])))) return $check;
        $this->observeSame('post',(int)$id,$key,$candidate);
        return $check;
    }

    public function beforeUserMeta($check,$id,$key,$candidate,$previous) {
        $body=$this->pendingInput['body']??[];
        if ($check===null && $this->active && $this->kind==='admin' && empty($previous)
            && ($body['action']??'')==='update' && (int)($body['user_id']??0)===(int)$id
            && isset($this->selected[$key]) && in_array($key,['nickname','first_name','last_name','description'],true)) {
            $this->observeSame('user',(int)$id,$key,$candidate);
        }
        return $check;
    }

    private function observeSame(string $kind,int $id,string $key,$candidate): void {
        $old=get_metadata_raw($kind,$id,$key,false);
        if (is_array($old) && count($old)===1 && $old[0]===$candidate) {
            $this->same["$kind:$id:$key"][]=[$old[0],$candidate];
        }
    }

    private function tableValues(string $id,bool $import): array {
        if (count($this->tableWrites)!==1) throw new \RuntimeException('Expected one TablePress post');
        [$pid,$name,$description,$data]=$this->tableWrites[0];
        $posts=array_filter($this->savedPosts,static fn($p)=>$p->post_type==='tablepress_table');
        if (count($posts)!==1) throw new \RuntimeException('Missing table post confirmation');
        $post=reset($posts);
        if (($pid && $pid!==(int)$post->ID) || $name!==$post->post_title || $description!==$post->post_excerpt || $data!==$post->post_content
            || ($import && $this->effectId('table-added')!==$id)) throw new \RuntimeException('Different TablePress result');
        $table=['name'=>$name,'description'=>$description,'data'=>json_decode($data,true,512,JSON_THROW_ON_ERROR)];
        foreach (['options','visibility'] as $part) {
            $pair=$this->writePair("post:{$post->ID}:_tablepress_table_".$part);
            if (!$pair && !$import) continue;
            if (!$pair || !is_string($pair[1])) throw new \RuntimeException('Missing imported table metadata');
            $table[$part]=json_decode($pair[1],true,512,JSON_THROW_ON_ERROR);
            if (!is_array($table[$part])) throw new \RuntimeException('Invalid table metadata');
        }
        unset($table['options']['last_editor']);
        return $table;
    }

    private function postInput(array $data,int $id): void {
        if ($this->active && $this->pendingInput && ($data['post_type']??'')==='tablepress_table') {
            $this->tableWrites[]=[$id,$data['post_title'],$data['post_excerpt'],$data['post_content']];
        }
        if (!$this->active || !$this->pendingInput || !in_array($data['post_type']??null,['post','page','ozmd_document'],true)) return;
        $body=$this->kind==='admin'?$this->selected:$this->pendingInput['body'];
        $fields=[];
        foreach (['post_title'=>'title','post_content'=>'content','post_excerpt'=>'excerpt'] as $column=>$key) {
            if (array_key_exists($column,$body) || array_key_exists($key,$body)) {
                if (is_string($data[$column]??null)) $fields[$column]=$data[$column];
            }
        }
        if ($fields) $this->postWrites[$data['post_type']][$id][]=$fields;
    }

    private function startMaterial(string $kind,array $input): int {
        $identity=array_intersect_key($input,array_flip(['actor','path','method','route']));
        $identity['body']=array_intersect_key($input['body'],array_flip(['action','post_ID','user_id','import_type','wpmem_admin_a','field_arr']));
        if (isset($input['body']['tablepress']['id'])) $identity['body']['tablepress']['id']=$input['body']['tablepress']['id'];
        $this->pendingInput=$input;
        $this->writeMarks=[];
        $this->before=$this->after=$this->userWrites=$this->tableWrites=$this->groupsBefore=[];
        $this->optionConfirmed=$this->optionSame=$this->optionExpected=[];
        $this->savedPosts=$this->postWrites=$this->same=$this->defaults=[];
        return ConstructionOperations::start($kind,$identity);
    }

    private function effectId(string $type): string {
        $ids=[];
        foreach ($this->effects as $effect) {
            if ($effect['type']===$type) $ids[]=(string)$effect['id'];
        }
        if (count(array_unique($ids))!==1 || empty($ids[0])) throw new \RuntimeException('Ambiguous registration');
        return $ids[0];
    }

    private ?object $savingForm=null;
    private ?array $formMaterial=null;
    private ?int $savedFormId=null;
    private array $issuedHashes=[];
    private ?array $receiptIdentity=null;

    /** Only the properties in this REST operation, from CF7's sanitized object. */
    private function formValues(object $form): array {
        $properties=$form->get_properties();
        $body=[];
        foreach ($this->pendingInput['body'] as $key=>$unused) {
            $value=match($key) {
                'context'=>'save',
                'title'=>$form->title(),
                'locale'=>$form->locale(),
                'form','additional_settings','mail','mail_2','messages'=>$properties[$key]??null,
                default=>null,
            };
            if (in_array($key,['mail','mail_2','messages'],true)?!is_array($value):!is_string($value)) {
                throw new \RuntimeException('Missing CF7 registration property');
            }
            $body[$key]=$value;
        }
        return ConstructionInput::rest($body,$this->pendingInput['route']);
    }

    public function formBefore($form,$unused,$context): void {
        $route=$this->pendingInput['route']??'';
        $base='/contact-form-7/v1/contact-forms';
        if (!$this->active || $this->kind!=='rest' || !str_starts_with($route,$base) || $context!=='save') return;
        $id=(int)$form->id();
        if ($this->savingForm!==null || ($this->pendingInput['body']['context']??null)!=='save'
            || ($route===$base ? $id>0 : $route!==$base.'/'.$id)) {
            throw new \RuntimeException('Ambiguous CF7 registration');
        }
        $this->savingForm=$form;
        $this->formMaterial=$this->formValues($form);
    }

    public function formAfter($form): void {
        if (!$this->active || $this->kind!=='rest' || !$this->savingForm) return;
        if ($this->savingForm!==$form || $this->savedFormId!==null || $this->formValues($form)!==$this->formMaterial) {
            throw new \RuntimeException('CF7 registration changed');
        }
        $this->savedFormId=(int)$form->id();
    }

    private function acceptedForm(array $response): array {
        $input=$this->pendingInput;
        $id=(int)($response['id']??0);
        if (!$id || $this->savedFormId!==$id || !$this->formMaterial
            || !array_filter($this->effects,static fn($e)=>$e['type']==='post' && $e['id']===$id && $e['post_type']==='wpcf7_contact_form')) {
            throw new \RuntimeException('CF7 save not confirmed');
        }
        $input['body']=$this->formMaterial;
        return $input;
    }

    /** Project the confirmed option onto supported ordinary form controls. */
    private function acceptedMembers(array $requested): array {
        $mode=$requested['wpmem_admin_a'];
        $option=$mode==='update_settings'?'wpmembers_settings':'wpmembers_fields';
        $saved=$this->optionExpected[$option]??null;
        if (!is_array($saved) || empty($this->optionConfirmed[$option]) && empty($this->optionSame[$option])) {
            throw new \RuntimeException('Member option write not confirmed');
        }
        $body=['wpmem_admin_a'=>$mode];
        if ($mode==='update_settings') {
            foreach (['post','page'] as $type) {
                foreach (['block','show_login','show_reg'] as $group) {
                    if (!isset($saved[$group][$type])) throw new \RuntimeException('Missing member visibility');
                    $body["wpmem_{$group}_{$type}"]=(string)$saved[$group][$type];
                }
                foreach (['enabled'=>'','length'=>'_len','text'=>'_text'] as $field=>$suffix) {
                    $control='wpmem_autoex_'.$type.$suffix;
                    if (isset($requested[$control]) || !empty($saved['autoex'][$type][$field])) {
                        $value=(string)($saved['autoex'][$type][$field]??throw new \RuntimeException('Missing excerpt setting'));
                        // The ordinary disabled excerpt form displays an empty length,
                        // which WP-Members stores as zero. Preserve nonzero lengths.
                        $body[$control]=$field==='length' && $value==='0' && empty($saved['autoex'][$type]['enabled'])?'':$value;
                    }
                }
            }
            foreach (['ms'=>'profile','reg'=>'register','log'=>'login'] as $prefix=>$page) {
                $value=(string)($saved['user_pages'][$page]??throw new \RuntimeException('Missing member page'));
                $base='wpmem_settings_'.$prefix;
                $custom=$value!=='' && !ctype_digit($value);
                $body[$base.'page']=$custom?'use_custom':$value;
                if ($custom) $body[$base.'url']=$value;
            }
            foreach (['cssurl'=>'cssurl','captcha'=>'captcha','moderate'=>'mod_reg','act_link'=>'act_link','products'=>'enable_products'] as $key=>$column) {
                $control='wpmem_settings_'.$key;
                if (isset($requested[$control]) || !empty($saved[$column])) {
                    $body[$control]=(string)($saved[$column]??throw new \RuntimeException('Missing member option'));
                }
            }
        } else {
            $matches=array_values(array_filter($saved,static fn($row)=>isset($row[2]) && $row[2]===($requested['add_option']??null)));
            if (count($matches)!==1) throw new \RuntimeException('Missing or ambiguous member field');
            $row=$matches[0];
            foreach (['order_id','name','option','type','display','required'] as $index=>$name) {
                $body['add_'.$name]=(string)($row[$index]??throw new \RuntimeException('Incomplete member field'));
            }
            $body['add_profile']=!empty($row['profile'])?'y':'n';
            if ($mode==='edit_field') $body['field_arr']=$requested['field_arr']??throw new \RuntimeException('Missing edited field');
            foreach (['placeholder','pattern','title','rows','cols','min','max','label_href'=>'terms_check_href'] as $column=>$field) {
                if (is_int($column)) $column=$field;
                if (isset($row[$column])) $body['add_'.$field]=(string)$row[$column];
            }
            if ($row[3]==='checkbox') {
                $body['add_checked_value']=(string)$row[7];
                $body['add_checked_default']=(string)$row[8];
                $body['add_checkbox_label']=(string)$row['checkbox_label'];
            } elseif (in_array($row[3],['radio','select'],true)) {
                $values=$row[7]??null;
                if (!is_array($values) || !$values) throw new \RuntimeException('Missing member choices');
                $csv=implode(',',array_map(static fn($v)=>strpbrk($v,",\"")===false?$v:'"'.str_replace('"','""',$v).'"',$values));
                if (str_getcsv($csv,',','"','\\')!==$values) throw new \RuntimeException('Ambiguous member choices');
                $body[$row[3]==='select'?'add_dropdown_value':'add_radio_value']=$csv;
            }
        }
        return ConstructionInput::body($body,$mode,[]);
    }

    private function acceptedAdmin(): array {
        $input=$this->pendingInput;
        $body=$input['body'];
        $action=$body['action']??'';
        if (isset($body['wpmem_admin_a'])) {
            $input['body']=$this->acceptedMembers($body+$this->selected);
            return $input;
        }
        if (in_array($action,['createuser','update'],true)) {
            $id=(int)$this->effectId('user');
            if (!$id || count($this->userWrites)!==1 || $this->userWrites[0][0]!==($action==='update'?$id:0)
                || (isset($body['user_id']) && (int)$body['user_id']!==$id)) throw new \RuntimeException('Ambiguous account write');
            $columns=$this->userWrites[0][1];
            foreach (['user_login'=>'user_login','email'=>'user_email','url'=>'user_url','display_name'=>'display_name'] as $name=>$column) {
                if (!isset($this->selected[$name])) continue;
                if (isset($columns[$column])) $body[$name]=$columns[$column];
                elseif ($action==='update' && $name==='user_login') unset($body[$name]);
                else throw new \RuntimeException('Missing account column');
            }
            foreach (array_keys($this->selected) as $key) {
                if (in_array($key,['first_name','last_name','nickname','description'],true)
                    || (isset($input['member_fields'][$key]) && !in_array($key,ConstructionInput::USER,true))) {
                    $pair=$this->writePair("user:$id:$key");
                    if ($pair) $body[$key]=$pair[0]==='delete'?'':$pair[1];
                    elseif ($this->outcome("user:$id:$key")==='unchanged') $body[$key]=$this->same["user:$id:$key"][0][1];
                    elseif (isset($this->same["user:$id:$key"])) throw new \RuntimeException('Ambiguous member field');
                    elseif ($action==='update') unset($body[$key]);
                    else throw new \RuntimeException('Missing member creation field');
                }
            }
        } elseif (in_array($action,['tablepress_import','tablepress_save_table'],true)) {
            if ($action==='tablepress_import') {
                parse_str(wp_parse_url($this->redirectUrl??'',PHP_URL_QUERY)??'',$query);
                if (($query['message']??'')!=='success_import' || !is_string($query['table_id']??null)) throw new \RuntimeException('Table import not confirmed');
                $id=ConstructionInput::tableId($query['table_id']);
            } else {
                $id=$this->effectId('table-saved');
            }
            if ($action==='tablepress_save_table' && ($body['tablepress']['id']??null)!==$id) throw new \RuntimeException('Table identity changed');
            $table=$this->tableValues($id,$action==='tablepress_import');
            if ($action==='tablepress_import') {
                $body['import']['form-field']=json_encode($table,JSON_THROW_ON_ERROR);
            } else {
                $body['tablepress']=['id'=>$id];
                foreach ($table as $key=>$value) {
                    $body['tablepress'][$key]=in_array($key,['name','description'],true)?$value:json_encode($value,JSON_THROW_ON_ERROR);
                }
                $body['tablepress']['number']=['rows'=>(string)count($table['data']),'columns'=>(string)count($table['data'][0])];
            }
        } elseif (($input['query']['page']??'')==='acf-tools') {
            if (!$this->importCompleted()) throw new \RuntimeException('Incomplete ACF import');
            $definitions=json_decode(base64_decode($input['files']['acf_import_file']['base64'],true),true,512,JSON_THROW_ON_ERROR);
            $expected=array_column($definitions,null,'key');
            $groups=[];
            foreach ($this->importedGroups as $key=>$id) {
                $group=$this->groupsBefore[$key]??null;
                $keys=array_column($expected[$key]['fields']??[],'key');
                if (!$group || count($keys)!==count($expected[$key]['fields']??[]) || $keys!==array_column($group['fields']??[],'key')
                    || count(array_unique($keys))!==count($keys)) throw new \RuntimeException('Incomplete prepared definition');
                foreach ($keys as $fieldKey) {
                    $posts=array_filter($this->savedPosts,static fn($p)=>$p->post_type==='acf-field' && $p->post_name===$fieldKey && (int)$p->post_parent===$id);
                    if (count($posts)!==1) throw new \RuntimeException('Missing ACF field registration');
                }
                $groups[]=$expected[$key];
            }
            $input['files']['acf_import_file']['base64']=base64_encode(json_encode($groups,JSON_THROW_ON_ERROR));
        } else {
            $id=(int)($body['post_ID']??0);
            if (!$id && count($this->savedPosts)===1) $id=array_key_first($this->savedPosts);
            return $this->acceptedPost($id);
        }
        $input['body']=ConstructionInput::body($body,$action?:'acf_import',$input['member_fields']);
        if ($action==='tablepress_save_table') {
            $input['body']['tablepress']['inherit']=array_values(array_diff(['options','visibility'],array_keys($table)));
        }
        return $input;
    }

    private function acceptedPost(int $id): array {
        $input=$this->pendingInput;
        $post=$this->savedPosts[$id]??null;
        if (!$id || !$post) {
            throw new \RuntimeException('Saved post cannot be attributed to this operation');
        }
        $body=$input['body'];
        $create=isset($input['route']) && in_array($input['route'],['/wp/v2/pages','/wp/v2/posts'],true);
        $writes=$this->postWrites[$post->post_type][$create?0:$id]??[];
        $selected=isset($input['route'])?$body:$this->selected;
        $text=array_intersect_key($selected,array_flip(['title','content','excerpt','post_title','post_content']));
        if ($text && count($writes)!==1) throw new \RuntimeException('Missing or ambiguous post write');
        $columns=['title'=>'post_title','content'=>'post_content','excerpt'=>'post_excerpt'];
        foreach ($text as $key=>$unused) {
            $column=$columns[$key]??$key;
            if (!isset($writes[0][$column])) throw new \RuntimeException('Missing pre-write text');
        }
        if (isset($input['route'])) {
            $route='/wp/v2/'.($post->post_type==='page'?'pages':'posts');
            if (!in_array($post->post_type,['page','post'],true) || !in_array($input['route'],[$route,$route.'/'.$id],true)) {
                throw new \RuntimeException('Saved REST target differs');
            }
            foreach ($body as $key=>$unused) {
                $body[$key]=match($key) {
                    'title','content','excerpt'=>$writes[0][$columns[$key]],
                    'slug'=>$post->post_name, 'status'=>$post->post_status, 'password'=>$post->post_password,
                    'author'=>(int)$post->post_author, 'parent'=>(int)$post->post_parent,
                    'date'=>str_replace(' ','T',$post->post_date),
                    'date_gmt'=>str_replace(' ','T',$post->post_date_gmt),
                    'featured_media'=>(int)get_post_thumbnail_id($id),
                    'categories','tags'=>wp_get_post_terms($id,$key==='tags'?'post_tag':'category',['fields'=>'ids']),
                    'comment_status','ping_status','menu_order'=>$post->$key,
                    default=>throw new \RuntimeException('Unknown saved field'),
                };
            }
            $input['body']=ConstructionInput::rest($body,$input['route']);
            return $input;
        }
        if (isset($body['post_ID']) && (int)$body['post_ID']!==$id) throw new \RuntimeException('Post identity changed');
        foreach (['post_title','post_name','post_status','post_password','post_parent','comment_status','ping_status','post_type',
            'content'=>'post_content','post_content','excerpt'=>'post_excerpt','post_author_override'=>'post_author'] as $key=>$column) {
            if (is_int($key)) $key=$column;
            if (array_key_exists($key,$selected)) $body[$key]=isset($text[$key])?$writes[0][$column]:(string)$post->$column;
        }
        if (!empty($body['edit_date'])) {
            $parts=preg_split('/[- :]/',$post->post_date);
            foreach (['aa','mm','jj','hh','mn','ss'] as $index=>$key) {
                if (isset($selected[$key])) $body[$key]=$parts[$index];
            }
        }
        $import=($body['action']??'')==='ozmd_import_document';
        if ($import || isset($selected['ozmd_source'])) {
            $slot="post:$id:_ozmd_source";
            $state=$this->outcome($slot);
            if ($post->post_type!=='ozmd_document' || !in_array($state,['created','updated','unchanged'],true))
                throw new \RuntimeException('Markdown material missing');
            $source=$state==='unchanged'?$this->same[$slot][0][1]:$this->before[$slot][0][1];
            if (!is_string($source)) throw new \RuntimeException('Invalid document source');
            if ($import) {
                if (base64_encode($source)!==($input['files']['ozmd_file']['base64']??null)) throw new \RuntimeException('Markdown import differs');
            } elseif ($state!=='unchanged') $body['ozmd_source']=$source;
        }
        foreach ($selected['acf']??[] as $key=>$unused) {
            $name=array_search($key,$this->acfNames,true);
            if (!$name) throw new \RuntimeException('Unidentified ACF field');
            $slot="post:$id:$name";
            $state=$this->outcome($slot);
            if ($state==='unchanged') continue;
            if ($state==='unknown') throw new \RuntimeException('No confirmed ACF value');
            $body['acf'][$key]=$state==='deleted'?'':$this->before[$slot][0][1];
        }
        if (isset($selected['wpmem_block'])) {
            $pair=$this->writePair("post:$id:_wpmem_block");
            if ($pair) {
                $status=$pair[0]==='delete'?($this->defaults[$id]??null):$pair[1];
                if (!in_array($status,[0,1,2,'0','1','2'],true)) throw new \RuntimeException('Unknown restriction status');
                $body['wpmem_block']=(string)$status;
            }
        }
        $input['body']=ConstructionInput::select($body,array_keys($body));
        return $input;
    }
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
                return in_array($method,['restBefore','restDispatch','restAfter','receiptBefore','optionBefore','beforeMeta','beforeUserMeta'],true)?($args[0]??null):null;
            }
        };
    }
    public function boot(): void {
        if(self::$booted)return;self::$booted=true;
        add_action('tablepress_event_changed_table_id',function($new,$old){
            $this->effect('table-id-change',['old_id'=>(string)$old,'new_id'=>(string)$new]);
        },PHP_INT_MAX,2);
        if(function_exists('register_deactivation_hook')){
            register_deactivation_hook(dirname(__DIR__).'/ozeki-wordpress-resilience.php',function(){
                $this->effect('monitoring-paused',[]);
            });
        }
        // WordPress calls this only AFTER the endpoint's permission callback.
        add_filter('rest_dispatch_request',$this->guarded('restDispatch'),PHP_INT_MAX,4);
        add_filter('rest_request_after_callbacks',$this->guarded('restAfter'),PHP_INT_MAX,3);
        add_action('ozeki_resilience_before_save_rejected',$this->guarded('beforeSaveRejected'));
        add_filter('pre_update_option',$this->guarded('optionBefore'),PHP_INT_MAX,3);
        // Observe the owning handler's standard nonce verification, not init.
        // Failed checks also fire these hooks: the result must be successful.
        add_action('check_admin_referer',$this->guarded('adminBefore'),PHP_INT_MAX,2);
        add_action('check_ajax_referer',$this->guarded('adminBefore'),PHP_INT_MAX,2);
        add_action('post_updated',function($id,$post){
            $body=$this->pendingInput['body']??[];
            if (($post->post_type==='tablepress_table' && isset($body['tablepress']))
                || ((int)($body['post_ID']??0)===(int)$id && isset($this->selected['acf']))) $this->markWrite('main');
        },PHP_INT_MIN,2);
        add_action('profile_update',function($id){
            if ((int)($this->pendingInput['body']['user_id']??0)===(int)$id) $this->markWrite('main');
        },PHP_INT_MIN);
        add_action('updated_option',function($name){
            if (isset($this->optionExpected[$name])) $this->markWrite('main');
        },PHP_INT_MIN);
        foreach (['added_post_meta','updated_post_meta'] as $hook) {
            add_action($hook,function($mid,$id,$key){
                if ($key==='_tablepress_table_options') $this->markWrite('options');
                if ($key==='_tablepress_table_visibility') $this->markWrite('visibility');
                if (isset($this->acfNames[$key]) && (int)($this->pendingInput['body']['post_ID']??0)===(int)$id) {
                    $this->markWrite('acf:'.$this->acfNames[$key]);
                }
            },PHP_INT_MIN,3);
        }
        add_action('pre_post_update',function($id,$data){$this->postInput($data,(int)$id);},PHP_INT_MAX,2);
        add_filter('wp_insert_post_data',function($data,$postarr,$original,$update){
            if (!$update && $this->active && $this->pendingInput) $this->postInput(wp_unslash($data),0);
            return $data;
        },PHP_INT_MAX,4);
        add_filter('update_post_metadata',$this->guarded('beforeMeta'),PHP_INT_MAX,5);
        add_action('wp_after_insert_post',function($id,$p,$update,$before){
            // Block-theme styles/navigation belong to the prepared environment,
            // not this stream (classic nav_menu_item is covered separately).
            // Core can create these posts on the first ordinary frontend view.
            // Flamingo's derived address book is explicitly outside the inbound
            // adapter. CF7 updates it before the preserved inbound-input hook.
            if(in_array($p->post_type,['wp_global_styles','wp_navigation','flamingo_contact'],true))return;
            if($p->post_type==='revision'||$p->post_status==='auto-draft')return;
            if($this->active===null&&!in_array($p->post_status,['publish','private','inherit'],true)&&(!$before||!in_array($before->post_status,['publish','private','inherit'],true)))return;
            if ($this->pendingInput!==null) $this->savedPosts[$id]=clone $p;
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
            if ($this->active && isset($group['key'])) $this->groupsBefore[$group['key']]=$group;
            return $group;
        },PHP_INT_MAX);
        add_action('tablepress_event_added_table',fn($id)=>$this->effect('table-added',['id'=>(string)$id]),PHP_INT_MAX);
        add_action('tablepress_event_saved_table',fn($id)=>$this->effect('table-saved',['id'=>(string)$id]),PHP_INT_MAX);
        add_action('updated_option',fn($key,$old,$value)=>$this->optionDone($key,$value),PHP_INT_MAX,3);
        add_action('added_option',fn($key,$value)=>$this->optionDone($key,$value),PHP_INT_MAX,2);
        foreach (['post','user'] as $kind) {
            foreach (['add'=>'added','update'=>'updated','delete'=>'deleted'] as $event=>$completed) {
                add_action("{$event}_{$kind}_meta",function(...$args)use($kind,$event){
                    if ($event!=='add') array_shift($args);
                    $this->observeMeta($kind,(int)$args[0],$args[1],$args[2],$event,false);
                },PHP_INT_MAX,4);
                add_action("{$completed}_{$kind}_meta",function($mid,$id,$key,$value)use($kind,$event){
                    $this->observeMeta($kind,(int)$id,$key,$value,$event,true);
                },PHP_INT_MAX,4);
            }
        }
        add_filter('update_user_metadata',$this->guarded('beforeUserMeta'),PHP_INT_MAX,5);
        add_filter('wp_pre_insert_user_data',function($data,$update,$id){
            if ($this->active && in_array($this->pendingInput['body']['action']??'',['createuser','update'],true)) {
                $this->userWrites[]=[(int)$id,array_intersect_key($data,array_flip(['user_login','user_email','user_url','display_name']))];
            }
            return $data;
        },PHP_INT_MAX,3);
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
        add_action('wpcf7_save_contact_form',$this->guarded('formBefore'),PHP_INT_MAX,3);
        add_action('wpcf7_after_save',$this->guarded('formAfter'),PHP_INT_MAX);
        add_action('added_post_meta',function($mid,$id,$key,$value){
            if ($this->active && $key==='_hash' && is_string($value) && ($this->savingForm || $this->kind==='receipt')) {
                $this->issuedHashes[$id]=$value;
            }
        },PHP_INT_MAX,4);
        add_filter('wpcf7_flamingo_inbound_message_parameters',$this->guarded('receiptBefore'),PHP_INT_MAX);
        add_action('wpcf7_after_flamingo',$this->guarded('receiptAfter'),PHP_INT_MAX);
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
        $i=$this->pendingInput??ConstructionJournal::entry($this->active)['input'];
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
        $this->kind='rest';$this->restRequest=spl_object_id($request);$this->effects=[];
        $body=ConstructionInput::requestBody($request,$route,$handler['args']??[]);
        $input=['actor'=>get_current_user_id(),'route'=>$route,'method'=>$request->get_method(),'body'=>$body];
        if ($request->get_method()==='DELETE') {
            $input['query']=ConstructionInput::deleteQuery($request);
        }
        if($route==='/wp/v2/media'){
            $raw=$request->get_body();$disposition=$request->get_header('content-disposition');
            if(strlen($raw)>5*1024*1024)throw new \RuntimeException('Media capture limit');
            $input['upload']=['base64'=>base64_encode($raw),'content_type'=>ConstructionInput::uploadHeader($request->get_header('content-type')),'content_disposition'=>ConstructionInput::uploadHeader($disposition)];
        }
        $this->pendingInput=null;
        $postWrite=$request->get_method()!=='DELETE' && preg_match('~^/wp/v2/(posts|pages)(/[0-9]+)?$~D',$route);
        $formWrite=$request->get_method()!=='DELETE' && str_starts_with($route,'/contact-form-7/');
        $this->savingForm=$this->formMaterial=$this->savedFormId=null;
        $this->issuedHashes=[];
        $this->active=($postWrite||$formWrite)?$this->startMaterial('rest',$input):ConstructionOperations::begin('rest',$input);
        return $response;
    }
    public function optionDone($key,$value): void {
        if (!in_array($key,['wpmembers_settings','wpmembers_fields'],true)) return;
        $this->optionConfirmed[$key]=isset($this->optionExpected[$key]) && $this->optionExpected[$key]===$value;
        $this->effect('option',['name'=>$key]);
    }
    public function optionBefore($value,string $name,$old) {
        if($this->active!==null&&$this->kind==='admin'&&in_array($name,['wpmembers_settings','wpmembers_fields'],true)) {
            $this->optionSame[$name]=$old===$value;
            $this->optionExpected[$name]=$value;
            unset($this->optionConfirmed[$name]);
        }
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
        // Store the same array representation used when reading the journal from JSON.
        // Core may return fresh stdClass instances for empty media metadata.
        $data=$ok?json_decode(json_encode($r->get_data(),JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR):null;
        $material=null;
        if ($ok && $this->pendingInput!==null) {
            $material=str_starts_with($this->pendingInput['route'],'/contact-form-7/')
                ?$this->acceptedForm($data):$this->acceptedPost((int)($data['id']??0));
        }
        if ($material!==null && str_starts_with($request->get_route(),'/wp/v2/')) {
            $data=array_intersect_key($data,array_flip(['id','link']));
        }
        if ($material!==null && $this->savingForm) {
            $data=['id'=>$this->savedFormId];
            $hash=isset($this->issuedHashes[$this->savedFormId])?substr($this->issuedHashes[$this->savedFormId],0,7):$this->savingForm->hash();
            if (!$hash) throw new \RuntimeException('Missing CF7 registration hash');
            $references=['cf7-hash'=>$hash];
        } else {
            $references=$ok&&is_array($data)?ConstructionResultReferences::read($request->get_route(),$data):[];
        }
        ConstructionOperations::finish($this->active,['response'=>$data,'effects'=>$this->effects,'reference_values'=>$references],$ok,$material);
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
        elseif($operation==='tablepress_save_table'&&is_string($_POST['tablepress']['id']??null)&&class_exists('TablePress')){$object=ConstructionInput::tableId(AdminControl::tableControl('tablepress','id'));$expected=\TablePress::nonce('edit',$object);$capability='tablepress_edit_table';}
        elseif($operation==='acf_import'){$expected='acf.import.validated';$capability=function_exists('acf_get_setting')?acf_get_setting('capability'):'manage_options';}
        if($expected===null||$verifiedAction!==$expected||($capability&&!current_user_can($capability,$object)))return;
        // Core's post nonce does not authorize another plugin's metabox input.
        // Use WordPress's verifier, without calling/consuming the plugin helper.
        foreach(['ozmd_source'=>['ozmd_source_nonce','ozmd_save_markdown_source'],'acf'=>['_acf_nonce','post'],'wpmem_block'=>['wpmem_block_meta_nonce','wpmem_block_meta_nonce']] as $field=>[$nonce,$nonceAction]){
            if($path==='post.php'&&isset($_POST[$field])&&(!is_string($_POST[$nonce]??null)||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[$nonce])),$nonceAction)))return;
        }
        $memberFields=[];if(in_array($path,['user-new.php','user-edit.php'],true))foreach((array)get_option('wpmembers_fields',[]) as $f)if(is_array($f)&&isset($f[2],$f[3])&&array_key_exists($f[2],$_POST))$memberFields[$f[2]]=['type'=>$f[3]];
        [$body,$this->selected]=ConstructionInput::intent($operation,$memberFields);
        $fileKeys=match($operation){'ozmd_import_document'=>['ozmd_file'],'acf_import'=>['acf_import_file'],default=>[]};
        $files=[];foreach(array_intersect_key($_FILES,array_flip($fileKeys)) as $key=>$f){if(is_array($f)&&is_string($f['name']??null)&&is_string($f['tmp_name']??null)&&($f['error']??1)===UPLOAD_ERR_OK&&is_uploaded_file($f['tmp_name'])){
            if(filesize($f['tmp_name'])>5*1024*1024)throw new \RuntimeException('Construction upload exceeds supported limit');
            $name=sanitize_file_name(wp_basename($f['name']));
            if($name===''||!preg_match($key==='ozmd_file'?'/\.(md|markdown)$/iD':'/\.json$/iD',$name))throw new \RuntimeException('Invalid import filename');
            $bytes=file_get_contents($f['tmp_name']);if($bytes===false)throw new \RuntimeException('Cannot read captured upload');
            $files[$key]=['name'=>$name,'base64'=>base64_encode($bytes)];
        }}
        $memberFields=array_intersect_key($memberFields,$this->selected);
        $this->acfNames=[];$fields=[];if($operation==='editpost'&&isset($this->selected['acf'])&&function_exists('acf_get_field'))foreach($this->selected['acf'] as $key=>$unused){if(!ConstructionInput::fieldKey($key))throw new \RuntimeException('Invalid ACF field key');$field=acf_get_field($key);if($field)$this->acfNames[$field['name']]=$key;if($field)$fields[$key]=['key'=>$field['key'],'type'=>$field['type']];}
        $nonceFields=[];foreach(['_wpnonce','_ajax_nonce','_wpnonce_create-user','_acf_nonce','ozmd_source_nonce','wpmem_block_meta_nonce'] as $key)if(array_key_exists($key,$_POST))$nonceFields[]=$key;
        $query=in_array($operation,['acf_import','update_settings','add_field','edit_field'],true)?['page'=>$page]:[];
        $this->kind='admin';$input=['actor'=>get_current_user_id(),'path'=>$path,'query'=>$query,'body'=>$body,'files'=>$files,'field_contracts'=>$fields,'member_fields'=>$memberFields,'nonce_fields'=>$nonceFields];
        $this->pendingInput=null;
        $this->active=$this->startMaterial('admin',$input);
    }
    public function shutdown(): void {
        if($this->active===null || $this->kind!=='admin')return;
        $last=error_get_last();if($last&&in_array($last['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR],true))return;
        foreach ($this->optionExpected as $name=>$expected) {
            if (!empty($this->optionConfirmed[$name])) continue;
            if (empty($this->optionSame[$name])) return;
            $this->effect('option',['name'=>$name,'unchanged'=>true]);
        }
        if (isset($this->selected['ozmd_source'])) {
            $id=(int)($this->pendingInput['body']['post_ID']??0);
            if ($this->outcome("post:$id:_ozmd_source")==='unknown') return;
        }
        // No success inferred from a 200 response. Saves without observed
        // effects or matching requested option values stay pending.
        $optionSaved=(bool)array_filter($this->effects,fn($e)=>$e['type']==='option');
        if($this->effects&&($this->redirect||wp_doing_ajax()||$optionSaved||$this->importCompleted())){
            $material=$this->pendingInput!==null?$this->acceptedAdmin():null;
            ConstructionOperations::finish($this->active,['effects'=>$this->effects,'redirect'=>$this->redirectUrl,'reference_values'=>ConstructionResultReferences::effects($this->effects)]+($material?$this->writeOrder($material):[]),true,$material);$this->active=null;
        }
    }
    public function receiptBefore(array $input): array {
        if(!RecordingState::recording())return $input;
        if($this->active!==null)throw new \RuntimeException('Nested construction receipt');
        $form=\WPCF7_ContactForm::get_current();if(!$form)throw new \RuntimeException('Missing form identity');
        $dependencies=[];foreach(['contact-form-7/wp-contact-form-7.php','flamingo/flamingo.php'] as $file)$dependencies[$file]=get_file_data(WP_PLUGIN_DIR.'/'.$file,['Version'=>'Version'])['Version'];
        // The CF7 handoff is itself the source. Persist it before Flamingo
        // normalizes the fields; never derive it from the saved message.
        $this->effects=$this->issuedHashes=[];
        $this->receiptIdentity=['form'=>(int)$form->id(),'hash'=>$input['posted_data_hash']??null];
        $this->kind='receipt';$this->active=ConstructionOperations::begin('flamingo-add',['form_id'=>$form->id(),'arguments'=>$input,'dependencies'=>$dependencies]);return $input;
    }
    public function receiptAfter(array $result): void {
        if($this->kind!=='receipt'||$this->active===null)return;
        $id=(int)($result['flamingo_inbound_id']??0);if(!$id)return;
        $form=\WPCF7_ContactForm::get_current();
        if (!$form || $this->receiptIdentity['form']!==(int)$form->id() || !is_string($this->receiptIdentity['hash'])
            || ($this->issuedHashes[$id]??null)!==$this->receiptIdentity['hash'] || !array_filter($this->effects,static fn($e)=>$e['type']==='post' && $e['id']===$id && $e['post_type']==='flamingo_inbound')) {
            throw new \RuntimeException('Unconfirmed receipt identity');
        }
        // Readback is evidence only. The replay argument is the immutable CF7 handoff.
        $receipt=ReceiptMaterials::result($id);
        if ($receipt['posted_data_hash']!==$this->receiptIdentity['hash']) throw new \RuntimeException('Receipt proof differs');
        ConstructionOperations::finish($this->active,['id'=>$id,'receipt'=>$receipt]);
        $this->active=$this->kind=$this->receiptIdentity=null;
    }
}
