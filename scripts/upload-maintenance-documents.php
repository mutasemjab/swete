<?php

// Uploads directly from the local ZIP to Bunny. Does not bootstrap Laravel or connect to SQL.
// Documentation: https://github.com/BunnyWay/documentation/blob/main/storage/http.mdx
require __DIR__.'/../vendor/autoload.php';

use GuzzleHttp\Client;
use GuzzleHttp\Pool;

if ($argc !== 4) {
    fwrite(STDERR, "Usage: php scripts/upload-maintenance-documents.php ARCHIVE.zip MANIFEST.json RECEIPT.json\n");
    exit(1);
}
$manifest = json_decode(file_get_contents($argv[2]), true, 512, JSON_THROW_ON_ERROR);
if ($manifest['version'] !== 1 || $manifest['source'] !== 'hvac-documents-20261129') throw new RuntimeException('Unexpected document manifest.');
$env = Dotenv\Dotenv::createArrayBacked(dirname(__DIR__))->safeLoad();
foreach (['BUNNYCDN_STORAGE_ZONE', 'BUNNYCDN_API_KEY', 'BUNNYCDN_PULL_ZONE'] as $key) {
    if (empty($env[$key])) throw new RuntimeException('Configure '.$key.' in local .env.');
}
$region = $env['BUNNYCDN_REGION'] ?? 'de';
$hosts = ['de' => 'storage.bunnycdn.com', 'ny' => 'ny.storage.bunnycdn.com', 'la' => 'la.storage.bunnycdn.com',
    'sg' => 'sg.storage.bunnycdn.com', 'syd' => 'syd.storage.bunnycdn.com', 'uk' => 'uk.storage.bunnycdn.com',
    'se' => 'se.storage.bunnycdn.com', 'br' => 'br.storage.bunnycdn.com', 'jh' => 'jh.storage.bunnycdn.com'];
if (! isset($hosts[$region])) throw new RuntimeException('Unknown Bunny region.');
$zone = $env['BUNNYCDN_STORAGE_ZONE'];
if (! preg_match('/^[a-zA-Z0-9_-]+$/D', $zone)) throw new RuntimeException('Invalid storage zone name.');
$client = new Client(['base_uri' => 'https://'.$hosts[$region].'/'.$zone.'/', 'connect_timeout' => 30,
    'timeout' => 1800, 'allow_redirects' => false, 'headers' => ['AccessKey' => $env['BUNNYCDN_API_KEY']]]);
unset($env['BUNNYCDN_API_KEY']);
$zip = new ZipArchive();
if ($zip->open($argv[1], ZipArchive::RDONLY) !== true) throw new RuntimeException('Cannot open document archive.');
if (hash('sha256', $zip->getFromName('Roadmap.xlsx')) !== $manifest['roadmap_sha256']) throw new RuntimeException('Archive roadmap changed.');
$folder = 'documents/hvac-20261129/';
$listing = function () use ($client, $folder): array {
    $response = $client->get($folder, ['http_errors' => false]);
    if ($response->getStatusCode() === 404) return [];
    if ($response->getStatusCode() !== 200) throw new RuntimeException('Bunny listing HTTP '.$response->getStatusCode());
    $files = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    if (! is_array($files)) throw new RuntimeException('Invalid Bunny inventory.');
    return array_column($files, null, 'ObjectName');
};
$inventory = $listing();
$matches = fn (array $remote, array $document): bool => ! ($remote['IsDirectory'] ?? true)
    && (int) ($remote['Length'] ?? -1) === $document['size']
    && hash_equals(strtoupper($document['sha256']), strtoupper($remote['Checksum'] ?? ''));
$receipt = ['source' => $manifest['source'], 'manifest_sha256' => hash_file('sha256', $argv[2]), 'zone' => $zone,
    'pull_zone' => rtrim($env['BUNNYCDN_PULL_ZONE'], '/'), 'verified' => false, 'documents' => [], 'failures' => []];
$save = function () use (&$receipt, $argv): void {
    file_put_contents($argv[3], json_encode($receipt, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", LOCK_EX);
};
$pending = [];
foreach ($manifest['documents'] as $document) {
    $pattern = '#^documents/hvac-20261129/'.$document['source_id'].'-'.$document['sha256'].'\.(pdf|xlsx|docx)$#D';
    if (! preg_match('/^[a-f0-9]{64}$/D', $document['sha256']) || ! preg_match($pattern, $document['path'])) throw new RuntimeException('Unsafe destination.');
    $entry = $zip->statName($document['archive_path']);
    if (! $entry || $entry['size'] !== $document['size']) throw new RuntimeException('Archive file missing/changed: '.$document['source_id']);
    if (isset($inventory[basename($document['path'])])) {
        if (! $matches($inventory[basename($document['path'])], $document)) throw new RuntimeException('Refusing to overwrite differing remote file: '.$document['source_id']);
        $receipt['documents'][$document['source_id']] = ['path' => $document['path'], 'sha256' => $document['sha256'], 'size' => $document['size'], 'status' => 'already_verified'];
    } else {
        $pending[] = $document;
    }
}
$save();
echo json_encode(['pending' => count($pending), 'already_verified' => count($receipt['documents']), 'bytes_to_upload' => array_sum(array_column($pending, 'size'))]).PHP_EOL;
$lastProgress = 0;
$requests = function () use ($pending, $client, $zip, &$lastProgress) {
    foreach ($pending as $document) {
        yield function () use ($document, $client, $zip, &$lastProgress) {
            $stream = $zip->getStream($document['archive_path']);
            if (! is_resource($stream)) throw new RuntimeException('Cannot stream document '.$document['source_id']);
            return $client->putAsync($document['path'], [
                'body' => $stream, 'headers' => ['Content-Type' => $document['content_type'], 'Content-Length' => $document['size'],
                    'Checksum' => strtoupper($document['sha256'])],
                'progress' => function ($downloadTotal, $downloaded, $uploadTotal, $uploaded) use ($document, &$lastProgress) {
                    if (time() - $lastProgress >= 20) {
                        echo json_encode(['uploading' => $document['source_id'], 'sent_mb' => round($uploaded / 1000000, 1), 'file_mb' => round($document['size'] / 1000000, 1)]).PHP_EOL;
                        $lastProgress = time();
                    }
                },
            ])->then(function ($response) use ($stream) {
                if (is_resource($stream)) fclose($stream);
                if ($response->getStatusCode() !== 201) throw new RuntimeException('Unexpected upload HTTP '.$response->getStatusCode());
                return true;
            }, function ($error) use ($stream) {
                if (is_resource($stream)) fclose($stream);
                throw $error;
            });
        };
    }
};
$pool = new Pool($client, $requests(), ['concurrency' => 3,
    'fulfilled' => function ($result, $index) use ($pending, &$receipt, $save) {
        $document = $pending[$index];
        $receipt['documents'][$document['source_id']] = ['path' => $document['path'], 'sha256' => $document['sha256'], 'size' => $document['size'], 'status' => 'uploaded'];
        $save();
        if (count($receipt['documents']) % 25 === 0) echo 'Completed '.count($receipt['documents'])." documents\n";
    },
    'rejected' => function ($error, $index) use ($pending, &$receipt, $save) {
        $receipt['failures'][$pending[$index]['source_id']] = ['type' => get_class($error), 'code' => $error->getCode()];
        $save();
        echo 'Upload failed for document '.$pending[$index]['source_id'].'; status '.$error->getCode().PHP_EOL;
    },
]);
$pool->promise()->wait();
$inventory = $listing();
foreach ($manifest['documents'] as $document) {
    if (! isset($inventory[basename($document['path'])]) || ! $matches($inventory[basename($document['path'])], $document)) {
        $receipt['failures'][$document['source_id']] = ['type' => 'checksum_or_size_verification_failed'];
    } else {
        unset($receipt['failures'][$document['source_id']]);
        $receipt['documents'][$document['source_id']]['status'] = 'verified';
    }
}
$receipt['verified'] = ! $receipt['failures'] && count($receipt['documents']) === count($manifest['documents']);
$receipt['verified_at'] = gmdate('c');
$save();
$zip->close();
echo json_encode(['verified' => $receipt['verified'], 'documents' => count($receipt['documents']), 'failed' => count($receipt['failures']), 'receipt' => $argv[3]]).PHP_EOL;
exit($receipt['verified'] ? 0 : 2);
