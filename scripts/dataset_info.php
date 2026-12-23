<?php
/* SPDX-License-Identifier: AGPL-3.0-or-later */
// Print the counts and the data date as JSON, for the release builder and for maintainers.
require_once __DIR__ . '/reference.php';

try {
    $root = dirname(__DIR__);
    echo json_encode(dataset_info(load_reference($root), dataset_date($root)), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
