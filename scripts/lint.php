<?php
/* SPDX-License-Identifier: AGPL-3.0-or-later */
// Check every package and suggestion record against schema/ and the rules that need more than one record.
require_once __DIR__ . '/reference.php';

$root = dirname(__DIR__);
$errors = [];
$lists = ['categories' => [], 'suggestions' => []];
foreach (['categories' => "$root/*.json", 'suggestions' => "$root/suggestions/*.json"] as $kind => $pattern) {
    foreach (glob($pattern) as $file) {
        try {
            $lists[$kind][basename($file, '.json')] = read_records($file);
        } catch (Throwable $error) {
            $errors[] = basename($file) . ": {$error->getMessage()}";
        }
    }
}
if (!$errors) $errors = reference_errors($lists['categories'], $lists['suggestions']);
$outdated = [];
try {
    ['errors' => $found, 'outdated' => $outdated] = translation_report(read_translations($root), array_column(array_merge(...array_values($lists['categories'])), null, 'id'));
    array_push($errors, ...$found);
} catch (Throwable $error) {
    $errors[] = "translations: {$error->getMessage()}";
}

$missing = 0;
$repeated = [];
foreach ($lists['categories'] as $items) {
    foreach ($items as $item) {
        if (!isset($item['label'])) ++$missing;
        elseif ($item['label'] === ($item['id'] ?? null) && ($item['suppress'] ?? '') !== 'LabelSameAsId') $repeated[] = $item['id'];
    }
}
$notices = ["$missing records have no label.", count($repeated) . ' labels only repeat the ID.', ...$outdated];
$result = [...$errors, $errors ? count($errors) . ' ERRORS.' : 'No errors.'];
fwrite(STDERR, implode("\n", [...$notices, ...$result]) . "\n");
if (!is_dir("$root/build")) mkdir("$root/build");
file_put_contents("$root/build/lint-results.txt", implode("\n", [...$notices, ...$repeated, ...$result]) . "\n");
exit($errors ? 1 : 0);
