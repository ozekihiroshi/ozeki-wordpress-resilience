<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;

/** Pin each request to its stream so a late completion cannot enter a new one. */
final class ConstructionStream {
    public const KEY='ozeki_resilience_active_stream';
    private static ?string $id=null;
    public static function id(): string {
        if(self::$id===null){
            $id=get_option(self::KEY,'');
            if(!is_string($id)||($id!==''&&!preg_match('/^[a-f0-9]{32}$/D',$id)))throw new \RuntimeException('Invalid recording stream');
            self::$id=$id;
        }
        return self::$id;
    }
    public static function key(string $base): string {return $base.(self::id()===''?'':'_'.self::id());}
    public static function restart(): void {
        ConstructionJournal::exclusive(static function(){self::switchStream();});
    }
    private static function switchStream(): void {
        $lock=self::KEY.'_lock';$owner=wp_generate_uuid4();
        if(!add_option($lock,$owner,'',false))throw new \RuntimeException('Stream change already running');
        try {
            $config=(array)get_option('ozeki_resilience_m1_config',[]);
            if(($config['setup_role']??'source')!=='source')throw new \RuntimeException('A recovery destination does not start source recording streams');
            if(RecordingState::recording())throw new \RuntimeException('Pause protection before starting a new initial save');
            foreach([ConstructionPreservation::key().'_lock',ConstructionPreservation::key().'_capture'] as $key)
                if(get_option($key,null)!==null)throw new \RuntimeException('Inspect the running or interrupted operation before changing streams');
            $old=self::id();$next=bin2hex(random_bytes(16));
            $record=['previous'=>$old,'stream'=>$next,'at'=>gmdate('c'),'actor'=>get_current_user_id()];
            if(!add_option(self::KEY.'_transition_'.$next,$record,'',false))throw new \RuntimeException('Cannot preserve stream transition');
            if(!update_option(self::KEY,$next,false)||get_option(self::KEY)!==$next)throw new \RuntimeException('Cannot select new recording stream');
            self::$id=$next;
        }finally{if(get_option($lock)===$owner)delete_option($lock);}
    }
}
