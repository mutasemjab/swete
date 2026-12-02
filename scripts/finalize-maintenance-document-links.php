<?php

// Build the pending SQL-metadata migration input only after every Bunny object is verified.
if ($argc !== 5) {
    fwrite(STDERR, "Usage: php scripts/finalize-maintenance-document-links.php MANIFEST.json RECEIPT.json MAPPING.json OUTPUT.json\n");
    exit(1);
}
$manifest = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
$receipt = json_decode(file_get_contents($argv[2]), true, 512, JSON_THROW_ON_ERROR);
$mapping = json_decode(file_get_contents($argv[3]), true, 512, JSON_THROW_ON_ERROR);
if (empty($receipt['verified']) || $receipt['manifest_sha256'] !== hash_file('sha256', $argv[1])
    || $mapping['source_sha256'] !== $manifest['source_sha256']) throw new RuntimeException('Upload/source verification is incomplete.');
foreach ($manifest['documents'] as $row) {
    $uploaded = $receipt['documents'][$row['source_id']] ?? [];
    foreach (['path', 'sha256', 'size'] as $key) {
        if (($uploaded[$key] ?? null) !== $row[$key]) throw new RuntimeException('Unverified document '.$row['source_id']);
    }
    if (($uploaded['status'] ?? null) !== 'verified' && ($uploaded['status'] ?? null) !== 'already_verified') throw new RuntimeException('Unverified upload status.');
}
$actorSources = array_keys(array_filter($mapping['users'], fn ($id) => $id === $mapping['actor_user_id']));
if (count($actorSources) !== 1 || empty($mapping['user_emails'][$actorSources[0]])) throw new RuntimeException('Missing reviewed import actor.');
$manifest += ['upload_verified' => true, 'storage_zone' => $receipt['zone'], 'pull_zone' => $receipt['pull_zone'],
    'actor_user_id' => $mapping['actor_user_id'], 'actor_email' => $mapping['user_emails'][$actorSources[0]],
    'verified_at' => $receipt['verified_at']];
if (file_exists($argv[4])) throw new RuntimeException('Refusing to overwrite existing pending metadata.');
if (! is_dir(dirname($argv[4]))) mkdir(dirname($argv[4]), 0775, true);
file_put_contents($argv[4], json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
echo 'Prepared metadata for '.count($manifest['documents'])." documents. No database connection or writes.\n";
