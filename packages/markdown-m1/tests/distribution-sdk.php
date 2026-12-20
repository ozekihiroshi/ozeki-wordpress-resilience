<?php
// Run in the disposable Composer stage. No credentials or network required.
require 'vendor/autoload.php';
$base = 'vendor/aws/aws-sdk-php/src/';
$manifest = require $base . 'data/manifest.json.php';
$kept = ['S3','Kms','Sts','SSO','SSOOIDC','Signin'];
foreach ($manifest as $model => $service) {
    $name = $service['namespace'];
    $want = in_array($name, $kept, true);
    if (is_dir($base . $name) !== $want || is_dir($base . 'data/' . $model) !== $want) {
        throw new RuntimeException("Unexpected AWS package contents for $name");
    }
}
foreach ($kept as $name) {
    $class = "Aws\\$name\\{$name}Client";
    if (!class_exists($class)) {
        throw new RuntimeException("Missing $class");
    }
}
$client = new Aws\S3\S3Client(['version'=>'latest','region'=>'ap-northeast-1','credentials'=>false]);
foreach (['GetBucketVersioning','PutObject','GetObject','GetObjectRetention','PutObjectRetention','ListObjectsV2'] as $operation) {
    $client->getApi()->getOperation($operation);
}
