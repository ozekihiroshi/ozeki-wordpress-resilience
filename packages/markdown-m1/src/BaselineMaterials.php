<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/AssetFormat.php';
require_once __DIR__.'/AcfHistory.php';
require_once __DIR__.'/FormHistory.php';
require_once __DIR__.'/MemberHistory.php';
require_once __DIR__.'/TableHistory.php';
require_once __DIR__.'/GfsPolicy.php';
require_once __DIR__.'/ReferenceContext.php';
require_once __DIR__.'/FileScope.php';
require_once __DIR__.'/MediaAccess.php';
require_once __DIR__.'/AttachmentHistory.php';
require_once __DIR__.'/UpdateContract.php';
require_once __DIR__.'/CoreStateHistory.php';
require_once __DIR__.'/ReceiptInputs.php';

/** Portable, complete content baseline. No SQL dump, credentials or source-host dependency. */
class BaselineMaterials
{
    protected const TABLES=['posts','postmeta','terms','term_taxonomy','term_relationships','termmeta','comments','commentmeta'];
    // Daily source settings share the update contract. Remaining entries retain their existing baseline/prepared-site policies.
    protected const OPTIONS=[...UpdateContract::OPTIONS,'WPLANG','template','stylesheet','site_icon','sidebars_widgets'];
    public function __construct(protected Store $store) {}
    public static function safePath(string $p): void {
        if ($p==='' || str_contains($p,'\\') || str_contains($p,"\0") || str_starts_with($p,'/') || preg_match('~(^|/)\.\.?(/|$)|:~',$p)) throw new \RuntimeException('Unsafe resource path.');
    }
    protected function data(): array {
        global $wpdb;
        $data=['tables'=>[],'options'=>[],'authors'=>[],'update_contract'=>UpdateContract::SCHEMA];
        foreach(self::TABLES as $t) {
            $data['tables'][$t]=$wpdb->get_results('SELECT * FROM `'.$wpdb->$t.'`',ARRAY_A);
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception text is stored as data; admin renderers escape it and REST responses encode it.
            if($wpdb->last_error)throw new \RuntimeException('Cannot read content table '.$t);
        }
        $data['tables']['postmeta']=array_values(array_filter($data['tables']['postmeta'],fn($r)=>!in_array($r['meta_key'],['_edit_lock','_edit_last'],true)));
        foreach(self::OPTIONS as $k)$data['options'][$k]=get_option($k);
        $data['options']=array_replace($data['options'],UpdateContract::options());
        foreach($wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'widget_%' OR option_name LIKE 'theme_mods_%'") as $k)$data['options'][$k]=get_option($k);
        foreach(array_unique(array_column($data['tables']['posts'],'post_author')) as $id){$author=UpdateContract::author((int)$id);if($author)$data['authors'][(string)$id]=$author;}
        if(TableHistory::enabled())TableHistory::baseline($data);
        if(MemberHistory::enabled())$data['membership']=MemberHistory::baseline();
        AcfHistory::baseline($data);
        ReceiptInputs::baseline($data);
        $data['media_access']=MediaAccess::current($data);
        $data['deleted_media']=AttachmentHistory::deletedPaths();
        return $data;
    }
    protected function files(string $root,string $prefix,array &$out,array $allowed,array &$excluded): void {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception text is stored as data; admin renderers escape it and REST responses encode it.
        if(!is_dir($root))throw new \RuntimeException('Missing resource root '.$prefix);
        foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS)) as $f){
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception text is stored as data; admin renderers escape it and REST responses encode it.

            if(!$f->isFile())continue;
            $rel=$prefix.'/'.substr($f->getPathname(),strlen($root)+1);
            if(!isset($allowed[$rel])){
                try{$information=self::isInformationFile($rel);}catch(\RuntimeException $e){$information=true;}
                if($information)$excluded[]=['item'=>$rel,'reason'=>FileScope::REASON];continue;
            }
            self::safePath($rel);
            // Guarded registered originals are retained; their contract prevents public placement.
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception data; Plugin::action stores it and the admin renderers escape it at output.
            if($f->isLink())throw new \RuntimeException('Symlink not portable: '.$rel);
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception text is stored as data; admin renderers escape it and REST responses encode it.
            if($f->getSize()>32*1024*1024)throw new \RuntimeException('Resource exceeds 32 MiB: '.$rel);
            $out[$rel]=file_get_contents($f->getPathname());
        }
    }
    /** Only inert information files are written to the destination uploads directory. */
    public static function isInformationFile(string $path): bool {
        self::safePath($path);
        if(!str_starts_with($path,'uploads/'))return false;
        if(preg_match('~(?:^|/)[.]|[.](?:php[0-9]*|phtml|pht|phar|cgi|pl|py|sh|js|mjs|cjs|css|html?|svg|shtml|asp|aspx)(?:[./]|$)~i',$path))return false;
        return (bool)preg_match('~[.](?:jpe?g|png|gif|webp|avif|pdf|txt|csv|docx|xlsx|pptx|odt|ods|odp)$~iD',$path);
    }
    /** Preserve only CF7's exact deny-all guard; never accept arbitrary upload directives. */
    public static function validateUpload(string $path,string $body): void {
        if(!preg_match('~\.(php[0-9]?|phtml|phar|htaccess)$~i',$path))return;
        $deny="# Apache 2.4+\n<IfModule authz_core_module>\n    Require all denied\n</IfModule>\n\n# Apache 2.2\n<IfModule !authz_core_module>\n    Deny from all\n</IfModule>\n";
        if($path==='uploads/wpcf7_uploads/.htaccess'&&str_replace("\r\n","\n",$body)===$deny)return;
        throw new \RuntimeException('Executable upload is outside portable media scope.');
    }
    public function capture(bool $trusted,array $plugins): array {
        if(!$trusted)throw new \RuntimeException('Administrator must trust the initial site and pause editing.');
        if(get_option(CoreStateHistory::PENDING))throw new \RuntimeException('Resume pending core changes before the initial save.');
        if(get_option('ozeki_resilience_m1_pending')||get_option('ozeki_resilience_m1_comment_pending'))throw new \RuntimeException('Resume pending history first.');
        if(get_option(AttachmentHistory::PENDING))throw new \RuntimeException('Attachment preservation is incomplete. Restore missing source files and retry before creating a complete recovery point.');
        // Include active supported runtimes; native-only sites do not require Markdown Documents.
        foreach(array_merge(FormHistory::DEPENDENCIES,['ozeki-markdown-documents/ozeki-markdown-documents.php',MemberHistory::PLUGIN,TableHistory::PLUGIN,AcfHistory::PLUGIN]) as $dependency)if(in_array($dependency,(array)get_option('active_plugins'),true)&&!in_array($dependency,$plugins,true))$plugins[]=$dependency;
        $data=$this->data();$files=[];$software=['themes'=>[],'plugins'=>[]];
        $hasMarkdown=(bool)array_filter($data['tables']['posts'],fn($p)=>$p['post_type']==='ozmd_document')
            ||(bool)array_filter($data['tables']['postmeta'],fn($m)=>$m['meta_key']==='_ozmd_source');
        if($hasMarkdown&&!in_array('ozeki-markdown-documents/ozeki-markdown-documents.php',(array)get_option('active_plugins'),true))
            throw new \RuntimeException('Markdown documents or originals exist. Activate Ozeki Markdown Documents before creating a Baseline.');
        $theme=get_stylesheet();$parent=get_template();
        foreach(array_unique([$theme,$parent]) as $name){self::safePath($name);$t=wp_get_theme($name);$software['themes'][$name]=['name'=>$t->get('Name'),'version'=>$t->get('Version')];}
        foreach($plugins as $plugin){
            self::safePath($plugin);
            if(!in_array($plugin,(array)get_option('active_plugins'),true))throw new \RuntimeException('Dependency must be an active plugin.');
            $dir=dirname($plugin);if($dir==='.')throw new \RuntimeException('Select a directory-based dependency.');
            $header=get_file_data(WP_PLUGIN_DIR.'/'.$plugin,['name'=>'Plugin Name','version'=>'Version']);$software['plugins'][$plugin]=$header;
        }
        $upload=wp_upload_dir();$excluded=[];$this->files($upload['basedir'],'uploads',$files,FileScope::paths($data,true),$excluded);
        foreach($data['media_access'] as $path=>$rule)if($rule['state']!=='public'){
            $held=MediaAccess::heldBody($path);if($held!==null)$files[$path]=$held;
        }
        foreach($files as $path=>$body)if(!self::isInformationFile($path))unset($files[$path]);else self::validateUpload($path,$body);
        AttachmentHistory::assertComplete($data,$files);
        foreach($data['tables']['postmeta'] as $r)if($r['meta_key']==='_ozmd_source')$files['markdown/'.$r['post_id'].'.md']=$r['meta_value'];
        if(Store::json($data)!==Store::json($this->data()))throw new \RuntimeException('Site changed during capture; retry while editing is paused.');
        $files['content.json']=Store::json($data);
        $state=$this->store->latestState();
        $manifest=['schema'=>'owr-site-snapshot-1','origin'=>'administrator_initial','source_url'=>home_url(),'source_upload_url'=>$upload['baseurl'],
            'wordpress'=>$GLOBALS['wp_version'],'php'=>PHP_VERSION,'through'=>$state['through'],'plugins'=>$plugins,
            'excluded_files'=>$excluded,'software_inventory'=>$software,'recovery_mode'=>'information-assets-only','excluded_plugins'=>array_values(array_diff((array)get_option('active_plugins'),$plugins)),
            'excluded'=>'Administrator credentials, sessions, reset tokens, cron queues, mail transport and unsupported plugin settings are excluded; WP-Members subscriber password hashes and configured member fields are included when active.'];
        $origins=ReferenceContext::capture();
        if($origins)$manifest['reference_origins']=ReferenceContext::merge($origins,[['site'=>home_url(),'uploads'=>$upload['baseurl']]]);
        $result=$this->save($files,$manifest);
        // Only a verified, unchanged complete baseline can seed daily media completion.
        if(Store::json($data)===Store::json($this->data()))MediaAccess::baselineComplete($data['media_access'],$this->store->mediaScope());
        return $result;
    }
    public function save(array $files,array $manifest,?array $slot=null): array {
        // The same lossless partition is used for normal structured originals and full baselines.
        $content=json_decode($files['content.json'],true,512,JSON_THROW_ON_ERROR);
        $content['media_access']=MediaAccess::effective($content['media_access']??[],$files);
        AttachmentHistory::assertComplete($content,$files);
        $layout=AssetFormat::split($content);
        foreach($layout['files'] as $path=>$body)$files['assets/'.$path]=$body;
        unset($layout['files'],$files['content.json']);
        $files['assets/metadata.json']=Store::json($layout);
        // Older readers must reject independent-definition checkpoints, not use stale embedded definitions.
        $manifest['asset_format']=isset($content['acf']['definitions_schema'])?AcfHistory::SNAPSHOT_FORMAT:AssetFormat::SCHEMA;
        if(isset($manifest['reference_origins'])){
            $manifest['reference_origins']=ReferenceContext::merge($manifest['reference_origins']);
            if(!$manifest['reference_origins'])throw new \RuntimeException('Empty required snapshot reference context.');
            $manifest['asset_format']=ReferenceContext::SNAPSHOT_FORMAT;
            $manifest['requires_reference_context']=true;
        }
        $manifest['asset_format']=AttachmentHistory::SNAPSHOT_FORMAT;
        if(($content['update_contract']??'')===UpdateContract::SCHEMA)$manifest['asset_format']=UpdateContract::SNAPSHOT_FORMAT;
        if(!empty($content['flamingo_inputs']))$manifest['asset_format']=ReceiptInputs::SNAPSHOT_FORMAT;
        ksort($files);$identity=[];foreach($files as $p=>$body){self::safePath($p);$identity[$p]=hash('sha256',$body);}
        unset($manifest['resources'],$manifest['created_at'],$manifest['gfs'],$manifest['scheduled_at'],$manifest['gfs_timezone']);
        // A new recovery point owns a complete copy even when its content is unchanged.
        $manifest['checkpoint_id']=bin2hex(random_bytes(16));
        $manifest['created_at']=gmdate('c');
        $base='site-snapshots/'.hash('sha256',Store::json([$manifest,$identity])).'/';$refs=[];
        $until=$this->store->requiredRetentionUntil();
        foreach($files as $p=>$body){$type=str_ends_with($p,'.md')?'text/markdown':(str_ends_with($p,'.json')?'application/json':'application/octet-stream');$refs[$p]=$this->store->put($base.'resources/'.$p,$body,$type,$until);}
        // Verify this attempt's fixed versions before making its manifest discoverable.
        foreach($refs as $p=>$resource){
            try{$this->store->get($resource);$this->store->ensureRetention($resource,$until);}
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception text is stored as data; admin renderers escape it and REST responses encode it.
            catch(\Throwable $e){throw new \RuntimeException('Site snapshot resource verification failed: '.$p.' — '.$e->getMessage(),0,$e);}
        }
        $manifest['resources']=$refs;
        $this->store->assertRetentionWindow($until);
        $manifest['created_at']=gmdate('c');
        if($slot!==null){
            $manifest['scheduled_at']=gmdate('c',$slot['at']);$manifest['gfs_timezone']=$slot['timezone'];
            $manifest['gfs']=GfsPolicy::labels($slot['rules'],time(),new \DateTimeZone($slot['timezone']));
        }
        $ref=$this->store->put($base.'manifest.json',Store::json($manifest),'application/json',$until);
        return ['manifest'=>$ref,'files'=>count($files),'through'=>$manifest['through'],'excluded_files'=>$manifest['excluded_files']??[]];
    }
    public function load(array $ref,bool $informationOnly=false): array {
        $m=json_decode($this->store->get($ref),true,512,JSON_THROW_ON_ERROR);
        if(($m['schema']??'')!=='owr-site-snapshot-1'||!is_array($m['resources']??null))throw new \RuntimeException('Invalid site manifest.');
        $base=dirname($ref['key']).'/resources/';$files=[];
        foreach($m['resources'] as $p=>$r){self::safePath($p);if($r['key']!==$base.$p)throw new \RuntimeException('Site snapshot depends on another snapshot.');if($informationOnly&&($p==='software.zip'||str_starts_with($p,'themes/')||str_starts_with($p,'plugins/')))continue;$files[$p]=$this->store->get($r);}
        if(isset($m['asset_format'])){
            if(!in_array($m['asset_format'],[AssetFormat::SCHEMA,AcfHistory::SNAPSHOT_FORMAT,ReferenceContext::SNAPSHOT_FORMAT,MediaAccess::SNAPSHOT_FORMAT,AttachmentHistory::SNAPSHOT_FORMAT,UpdateContract::SNAPSHOT_FORMAT,ReceiptInputs::SNAPSHOT_FORMAT],true)||isset($files['content.json'])||!isset($files['assets/metadata.json']))throw new \RuntimeException('Invalid separated site resources.');
            if(($m['asset_format']===ReferenceContext::SNAPSHOT_FORMAT||!empty($m['requires_reference_context']))&&empty($m['reference_origins']))throw new \RuntimeException('Missing required reference context.');
            if(isset($m['reference_origins']))$m['reference_origins']=ReferenceContext::merge($m['reference_origins']);
            $layout=json_decode($files['assets/metadata.json'],true,512,JSON_THROW_ON_ERROR);$data=[];
            foreach(array_keys($files) as $path)if(str_starts_with($path,'assets/data/')){$data[substr($path,7)]=$files[$path];unset($files[$path]);}
            $files['content.json']=Store::json(AssetFormat::join($layout,$data));unset($files['assets/metadata.json']);
        }
        if(in_array($m['asset_format']??'',[MediaAccess::SNAPSHOT_FORMAT,AttachmentHistory::SNAPSHOT_FORMAT,UpdateContract::SNAPSHOT_FORMAT,ReceiptInputs::SNAPSHOT_FORMAT],true)){
            $content=json_decode($files['content.json'],true,512,JSON_THROW_ON_ERROR);
            if(in_array($m['asset_format'],[UpdateContract::SNAPSHOT_FORMAT,ReceiptInputs::SNAPSHOT_FORMAT],true)&&($content['update_contract']??'')!==UpdateContract::SCHEMA)throw new \RuntimeException('Missing core update snapshot contract.');
            if($m['asset_format']===ReceiptInputs::SNAPSHOT_FORMAT){
                if(empty($content['flamingo_inputs'])||!is_array($content['flamingo_inputs']))throw new \RuntimeException('Missing receipt inputs in snapshot.');
                foreach($content['flamingo_inputs'] as $receipt)ReceiptInputs::validate($receipt);
            }
            if(!is_array($content['media_access']??null))throw new \RuntimeException('Missing mandatory media access contract.');
            MediaAccess::validate($content['media_access']);
            if(in_array($m['asset_format'],[AttachmentHistory::SNAPSHOT_FORMAT,UpdateContract::SNAPSHOT_FORMAT,ReceiptInputs::SNAPSHOT_FORMAT],true))AttachmentHistory::assertComplete($content,$files);
        }
        ksort($files);
        return [$m,$files];
    }
}
