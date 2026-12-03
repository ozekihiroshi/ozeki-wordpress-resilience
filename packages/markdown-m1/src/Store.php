<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;

/** S3 is the authority. The database is never used to discover recovery history. */
final class Store
{


    public function __construct(private object $s3, private array $config) {}

    private function requireWriter(): void {
        if (($this->config['setup_role']??'source')==='recovery') {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Localized diagnostic; escaped by admin renderers.
            throw new \RuntimeException(SetupReadiness::text('This recovery destination only reads S3. Create or manage recovery points on the source site.','復旧先ではS3を読み取るだけです。復旧ポイントの作成・管理は保存元で行ってください。'));
        }
    }
    private function args(string $key = ''): array {
        $a = ['Bucket'=>$this->config['bucket']];
        if ($key !== '') $a['Key']=$this->config['prefix'].$key;
        if (!empty($this->config['owner'])) $a['ExpectedBucketOwner']=$this->config['owner'];
        return $a;
    }
    /** Read-only: no probe objects, retention changes or deletion permissions. */
    public function checkSetupStorage(): void {
        try {
            $version=$this->s3->getBucketVersioning($this->args());
            $this->s3->listObjectsV2($this->args()+['Prefix'=>$this->config['prefix'],'MaxKeys'=>1]);
        } catch (\Throwable $e) {
            // Never expose SDK exception messages (which may contain request details).
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal diagnostic data; the admin output escapes the message at its HTML sink.
            throw new \RuntimeException(SetupReadiness::text('AWS/server administrator: check bucket, region, owner, web PHP credentials, network access and permissions (s3:GetBucketVersioning, s3:ListBucket for this prefix), then retry.','AWS・サーバー管理者：バケット名・リージョン・所有者、Web側PHPの認証情報、通信、権限（s3:GetBucketVersioningと指定prefixのs3:ListBucket）を確認し、再実行してください。'));
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal diagnostic data; the admin output escapes the message at its HTML sink.
        if(($version['Status']??'')!=='Enabled')throw new \RuntimeException(SetupReadiness::text('AWS administrator: enable S3 bucket versioning, then check storage again.','AWS管理者：S3バケットのバージョン管理を有効にしてから、保存先を再確認してください。'));
    }
    public static function json(array $value): string {
        return json_encode($value, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }
    /** Only an absent lock configuration is optional; the fixed object version must exist. */

    /** Disabled retention remains explicit; never silently claim deletion protection. */
    public function requiredRetentionUntil(): ?string {
        $days=(int)($this->config['retention_days']??0);
        if($days<=0)return null;
        // Five minutes to finish confirmation; a longer operation must be retried.
        return gmdate('c',time()+$days*86400+300);
    }
    public function assertRetentionWindow(?string $until): void {
        if($until===null)return;
        $days=(int)($this->config['retention_days']??0);
        if(strtotime($until)<time()+$days*86400)throw new \RuntimeException('Retention confirmation window expired; retry the operation.');
    }
    /** Extend only this fixed version; never shorten, change an existing mode or bypass Governance. */
    public function ensureRetention(array $ref,?string $until): void {
        if($until===null)return;
        $this->requireWriter();
        if(empty($ref['key'])||empty($ref['version'])||$ref['version']==='null'||str_contains($ref['key'],'..')||str_starts_with($ref['key'],'/'))throw new \RuntimeException('Invalid retention reference.');
        $target=strtotime($until);if($target===false||$target<=time())throw new \RuntimeException('Invalid required retention deadline.');
        $args=$this->args($ref['key'])+['VersionId'=>$ref['version']];
        $read=function()use($args): array{
            $r=$this->s3->getObjectRetention($args);$ret=$r['Retention']??[];$mode=$ret['Mode']??null;$date=$ret['RetainUntilDate']??null;
            if(!$ret)return [null,0];
            $time=$date instanceof \DateTimeInterface?$date->getTimestamp():(is_string($date)?strtotime($date):false);
            if(!in_array($mode,['GOVERNANCE','COMPLIANCE'],true)||$time===false)throw new \RuntimeException('Invalid stored retention information.');
            return [$mode,$time];
        };
        try{
            [$mode,$current]=$read();if($current>=$target)return;
            $this->s3->putObjectRetention($args+['Retention'=>['Mode'=>$mode??'GOVERNANCE','RetainUntilDate'=>new \DateTimeImmutable($until)]]);
            [, $actual]=$read();if($actual<$target)throw new \RuntimeException('Retention remains shorter than required after extension.');
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception text is stored as data; admin renderers escape it and REST responses encode it.
        }catch(\Throwable $e){throw new \RuntimeException('Retention check/extension failed: '.$ref['key'].' — '.$e->getMessage(),0,$e);}
    }
    /** References in original indexes and structured adapter payloads share the same policy. */

    public function put(string $key, string $body, string $type, ?string $until=null): array {
        $this->requireWriter();
        $args=$this->args($key)+['Body'=>$body,'ContentType'=>$type,'IfNoneMatch'=>'*',
            'ServerSideEncryption'=>'AES256','ChecksumSHA256'=>base64_encode(hash('sha256',$body,true))];
        if (!empty($this->config['retention_days'])) {
            $args['ObjectLockMode']='GOVERNANCE';
            $args['ObjectLockRetainUntilDate']=new \DateTimeImmutable($until??'+'.(int)$this->config['retention_days'].' days');
        }
        $reused=false;
        try { $r=$this->s3->putObject($args); }
        catch (\Throwable $error) {
            // A lost response is not permission to overwrite or duplicate an operation.
            try { $r=$this->s3->getObject($this->args($key)); }
            catch (\Throwable $readError) { throw $error; }
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception text is stored as data; admin renderers escape it and REST responses encode it.
            if ((string)$r['Body'] !== $body) throw new \RuntimeException('S3 write failed or key conflict.',0,$error);
            $reused=true;
        }
        $version=(string)($r['VersionId']??'');
        if ($version==='' || $version==='null') throw new \RuntimeException('S3 versioning must be enabled.');
        $ref=['key'=>$key,'version'=>$version,'sha256'=>hash('sha256',$body)];
        if($reused&&!empty($this->config['retention_days']))$this->ensureRetention($ref,$args['ObjectLockRetainUntilDate']->format('c'));
        return $ref;
    }
    public function get(array $ref): string {
        if (!isset($ref['key'],$ref['version'],$ref['sha256']) || str_contains($ref['key'],'..') || str_starts_with($ref['key'],'/')) throw new \RuntimeException('Invalid S3 reference.');
        $r=$this->s3->getObject($this->args($ref['key'])+['VersionId'=>$ref['version']]);
        $body=(string)$r['Body'];
        if (!hash_equals($ref['sha256'],hash('sha256',$body))) throw new \RuntimeException('S3 content mismatch.');
        return $body;
    }
}
