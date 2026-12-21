<?php
// Isolated synthetic S3 transport for operational stress simulations only.
// Product source files are loaded unmodified; optional fault/delay flags allow
// deterministic transient storage tests without touching real AWS S3.
spl_autoload_register(static function (string $name): void {
    $prefix = 'OzekiResilience\\M1\\';
    if (str_starts_with($name, $prefix)) {
        $file = '/tmp/product/src/' . substr($name, strlen($prefix)) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

final class OperationalStressSyntheticS3 {
    private function applyFaults(string $op): void {
        if (is_file('/tmp/owr-stress-store-delay-ms')) {
            $ms = (int) trim((string) file_get_contents('/tmp/owr-stress-store-delay-ms'));
            if ($ms > 0 && $ms <= 15000) {
                usleep($ms * 1000);
            }
        }
        if ($op === 'putObject' && is_file('/tmp/owr-stress-store-fail')) {
            throw new RuntimeException('Simulated transient S3 503');
        }
    }

    public function getBucketVersioning(array $args): array {
        $this->applyFaults('getBucketVersioning');
        return ['Status' => 'Enabled'];
    }

    private function path(string $key): string {
        return '/tmp/construction-objects/' . hash('sha256', $key) . '.json';
    }

    public function putObject(array $args): array {
        $this->applyFaults('putObject');
        if (!is_dir('/tmp/construction-objects')) {
            mkdir('/tmp/construction-objects', 0700, true);
        }
        $path = $this->path($args['Key']);
        $fp = @fopen($path, 'x');
        if (!$fp) {
            throw new RuntimeException('S3 write failed or key conflict.');
        }
        $record = [
            'key' => $args['Key'],
            'base64' => base64_encode((string) $args['Body']),
            'VersionId' => hash('sha256', (string) $args['Body']),
        ];
        $raw = json_encode($record);
        if ($raw === false || fwrite($fp, $raw) !== strlen($raw)) {
            fclose($fp);
            throw new RuntimeException('Short synthetic write');
        }
        fclose($fp);
        chmod($path, 0600);
        return $record;
    }

    public function getObject(array $args): array {
        $this->applyFaults('getObject');
        $path = $this->path($args['Key']);
        if (!is_file($path)) {
            throw new RuntimeException('missing', 404);
        }
        $record = json_decode((string) file_get_contents($path), true);
        if (isset($args['VersionId']) && $args['VersionId'] !== $record['VersionId']) {
            throw new RuntimeException('version mismatch');
        }
        return [
            'Body' => base64_decode($record['base64'], true),
            'VersionId' => $record['VersionId'],
        ];
    }

    public function listObjectsV2(array $args): array {
        $this->applyFaults('listObjectsV2');
        $rows = [];
        foreach (glob('/tmp/construction-objects/*.json') ?: [] as $path) {
            $record = json_decode((string) file_get_contents($path), true);
            if (str_starts_with($record['key'], $args['Prefix']) && $record['key'] > ($args['StartAfter'] ?? '')) {
                $rows[] = ['Key' => $record['key']];
            }
        }
        return ['Contents' => $rows];
    }
}

class_alias(OperationalStressSyntheticS3::class, 'Aws\\S3\\S3Client');

// Suppress outbound mail delivery in the isolated container while keeping
// WordPress/CF7 mail flow intact.
add_filter('pre_wp_mail', static function ($null, $atts) {
    return true;
}, 10, 2);

// Support explicit plugin-deactivation test without removing the MU synthetic S3
// transport: when this flag exists, do not boot Ozeki Resilience.
add_action('plugins_loaded', static function (): void {
    if (is_file('/tmp/owr-stress-disable-plugin')) {
        return;
    }
    (new OzekiResilience\M1\Plugin())->boot();
});
