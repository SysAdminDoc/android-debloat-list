<?php
/* SPDX-License-Identifier: AGPL-3.0-or-later */

const ADL_CATEGORIES = ['aosp' => 'AOSP', 'carrier' => 'Carrier', 'google' => 'Google', 'misc' => 'Other packages', 'oem' => 'Device makers'];
const ADL_REMOVALS = ['delete' => 'Listed for removal', 'replace' => 'Replacement needed', 'caution' => 'Caution', 'unsafe' => 'Unsafe to remove'];
const ADL_ACTIONS = ['uninstalled' => 'Uninstalled', 'disabled' => 'Disabled'];
const ADL_OUTCOMES = ['works' => 'No problem reported', 'broken' => 'Something stopped working', 'unusable' => 'Phone unusable'];
const ADL_DATA_PATHS = ['aosp.json', 'carrier.json', 'google.json', 'misc.json', 'oem.json', 'suggestions', 'translations'];
const ADL_TRANSLATED = ['label', 'warning', 'description'];
const ADL_REPORT_FORM = 'https://github.com/SysAdminDoc/android-debloat-list/issues/new?template=request_change.yml';

/** Recorded text on one line. A blank line would end the HTML block it sits in, and mdBook runs `{{#include ...}}` wherever it finds one. */
function html(string $value): string {
    return str_replace(["\r\n", "\r", "\n", '{'], [' ', ' ', ' ', '&#123;'], htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

function html_lines(string $value): string {
    return implode('<br>', array_map(fn(string $line): string => preg_replace('/`([^`]+)`/', '<code>$1</code>', html($line)), preg_split('/\r\n|\r|\n/', $value)));
}

function markdown_label(string $value): string {
    return str_replace(['\\', '[', ']'], ['\\\\', '\[', '\]'], html($value));
}

function read_records(string $file): array {
    $data = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data) || !array_is_list($data)) throw new RuntimeException("$file must contain a JSON array");
    return $data;
}

/** Check a value against the parts of JSON Schema that schema/ uses. An unknown keyword is an error, never skipped. */
function schema_errors(mixed $value, array $schema, string $path): array {
    static $known = ['$schema', '$id', 'title', 'description', 'type', 'enum', 'pattern', 'minLength', 'items', 'minItems', 'uniqueItems', 'properties', 'required', 'additionalProperties'];
    if ($unknown = array_diff(array_keys($schema), $known)) throw new RuntimeException('Unsupported schema keyword: ' . implode(', ', $unknown));
    $type = $schema['type'];
    $matches = match ($type) {
        'string' => is_string($value),
        'array' => is_array($value) && array_is_list($value),
        'object' => is_array($value) && ($value === [] || !array_is_list($value)),
        default => throw new RuntimeException("Unsupported schema type: $type"),
    };
    if (!$matches) return ["$path must be " . ($type === 'string' ? 'text' : ($type === 'array' ? 'a list' : 'an object'))];
    $errors = [];
    if ($type === 'string') {
        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) $errors[] = "$path must be one of: " . implode(', ', $schema['enum']);
        if (isset($schema['pattern']) && preg_match('~' . str_replace('~', '\\~', $schema['pattern']) . '~Du', $value) !== 1) $errors[] = "$path has an invalid value: " . json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (strlen($value) < ($schema['minLength'] ?? 0)) $errors[] = "$path is empty";
    } elseif ($type === 'array') {
        if (count($value) < ($schema['minItems'] ?? 0)) $errors[] = "$path is an empty list";
        if (($schema['uniqueItems'] ?? false) && count(array_unique(array_map('serialize', $value))) !== count($value)) $errors[] = "$path has a repeated entry";
        foreach ($value as $index => $entry) array_push($errors, ...schema_errors($entry, $schema['items'], "$path $index"));
    } else {
        foreach ($schema['required'] ?? [] as $key) if (!array_key_exists($key, $value)) $errors[] = "$path is missing `$key`";
        foreach ($value as $key => $entry) {
            if (isset($schema['properties'][$key])) array_push($errors, ...schema_errors($entry, $schema['properties'][$key], "$path `$key`"));
            elseif (($schema['additionalProperties'] ?? true) === false) $errors[] = "$path has an unknown field `$key`";
        }
    }
    return $errors;
}

/** Links written inside text, without the punctuation that follows them. */
function text_links(string $text): array {
    preg_match_all('~https?://[^\s<>"\'`]+~u', $text, $found);
    return array_map(function (string $url): string {
        while ($url !== '' && (str_contains('.,;:!?*', $url[-1]) || ($url[-1] === ')' && substr_count($url, '(') < substr_count($url, ')')) || ($url[-1] === ']' && substr_count($url, '[') < substr_count($url, ']')))) $url = substr($url, 0, -1);
        return $url;
    }, $found[0]);
}

/** Whether a text names this exact package, and not only a longer ID that contains it or a group such as a.b.*. */
function names_package(string $text, string $id): bool {
    return preg_match('/(?<![\w.])' . preg_quote($id, '/') . '(?!\w|\*|\.[\w*])/u', $text) === 1;
}

function record_schema(string $name): array {
    static $schemas = [];
    if (!isset($schemas[$name])) {
        $schema = json_decode(file_get_contents(dirname(__DIR__) . "/schema/$name.json"), true, 512, JSON_THROW_ON_ERROR);
        $schemas[$name] = $schema['items'] ?? $schema;
    }
    return $schemas[$name];
}

/** Every problem in the data, each naming its record. The linter, the tests and the page generator all use this. */
function reference_errors(array $categories, array $suggestions): array {
    $errors = [];
    $all = [];
    foreach ($categories as $type => $items) {
        if (!isset(ADL_CATEGORIES[$type])) { $errors[] = "$type.json isn't a package list. Keep other data files out of the repository root."; continue; }
        if (!array_is_list($items)) { $errors[] = "$type.json must contain a list"; continue; }
        foreach ($items as $index => $item) {
            $id = is_array($item) && is_string($item['id'] ?? null) && $item['id'] !== '' ? $item['id'] : "$type.json record $index";
            if ($found = schema_errors($item, record_schema('bloatware_list'), $id)) { array_push($errors, ...$found); continue; }
            if (isset($all[$id])) $errors[] = "$id is listed twice";
            $all[$id] = $item;
            if (isset($item['label_source']) && !isset($item['label'])) $errors[] = "$id has a `label_source` but no label";
            if (isset($item['suggestions']) && !array_key_exists($item['suggestions'], $suggestions)) $errors[] = "$id points at a missing suggestion list: {$item['suggestions']}";
            foreach ($item['device_results'] ?? [] as $result) {
                if ($result['outcome'] !== 'works' && !isset($result['note'])) $errors[] = "$id has a device result for {$result['device']} that doesn't say what happened";
                if (!checkdate((int) substr($result['date'], 5, 2), (int) substr($result['date'], 8, 2), (int) substr($result['date'], 0, 4))) $errors[] = "$id has a device result with an impossible date: {$result['date']}";
            }
        }
    }
    foreach ($all as $id => $item) {
        $notes = $item['description'] . ' ' . ($item['warning'] ?? '');
        foreach (array_diff(text_links($notes), $item['web'] ?? []) as $url) $errors[] = "$id mentions a link that isn't in `web`: $url";
        foreach (['dependencies', 'required_by'] as $field) {
            foreach ($item[$field] ?? [] as $other) {
                if (!isset($all[$other]) && !names_package($notes, $other)) $errors[] = "$id names $other in `$field`, but that package isn't listed. List it, or explain it in the description or warning.";
            }
        }
    }
    foreach ($suggestions as $name => $items) {
        if (!preg_match('/^[a-z0-9_]+$/D', $name)) { $errors[] = "Invalid suggestion list name: $name"; continue; }
        if (!array_is_list($items)) { $errors[] = "suggestions/$name.json must contain a list"; continue; }
        $seen = [];
        foreach ($items as $index => $item) {
            $label = "suggestions/$name.json " . (is_array($item) && is_string($item['id'] ?? null) ? $item['id'] : "entry $index");
            if ($found = schema_errors($item, record_schema('suggestion_list'), $label)) { array_push($errors, ...$found); continue; }
            if (isset($seen[$item['id']])) $errors[] = "$label is listed twice";
            if (isset($item['checked']) && !checkdate((int) substr($item['checked'], 5, 2), (int) substr($item['checked'], 8, 2), (int) substr($item['checked'], 0, 4))) $errors[] = "$label has an impossible date: {$item['checked']}";
            $seen[$item['id']] = true;
            $removal = $all[$item['id']]['removal'] ?? '';
            if (in_array($removal, ['delete', 'replace'], true)) $errors[] = "{$item['id']} is suggested in suggestions/$name.json but also listed as `$removal`";
        }
    }
    return $errors;
}

function read_translations(string $root): array {
    $translations = [];
    foreach (glob("$root/translations/*.json") as $file) $translations[basename($file, '.json')] = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    return $translations;
}

/** Mistakes in the translation files, and separately the entries whose English text changed after they were written. */
function translation_report(array $translations, array $all): array {
    $errors = $outdated = [];
    foreach ($translations as $language => $file) {
        $name = "translations/$language.json";
        if (!preg_match('/^(?!en(-|$))[a-z]{2,3}(-[A-Z][a-z]{3})?(-[A-Z]{2}|-\d{3})?$/D', $language)) { $errors[] = "$name has to be named after a language other than English, such as es.json or pt-BR.json"; continue; }
        if ($found = schema_errors($file, record_schema('translation'), $name)) {
            // A translator knows the package, not its position in the file.
            foreach ($found as $error) $errors[] = preg_replace_callback('/^(\S+) `packages` (\d+)/', function (array $match) use ($file): string {
                $id = $file['packages'][(int) $match[2]]['id'] ?? null;
                return is_string($id) && $id !== '' ? "$match[1] $id" : $match[0];
            }, $error);
            continue;
        }
        $seen = [];
        foreach ($file['packages'] as $entry) {
            $id = $entry['id'];
            if (isset($seen[$id])) $errors[] = "$name has $id twice";
            $seen[$id] = true;
            if (!isset($all[$id])) { $errors[] = "$name translates $id, which isn't listed"; continue; }
            foreach (ADL_TRANSLATED as $field) {
                if (!isset($entry[$field])) continue;
                if (trim($all[$id][$field] ?? '') === '') $errors[] = "$name translates the $field of $id, but the record has none";
                elseif (translation_outdated($entry[$field], $all[$id][$field])) $outdated[] = "$name: the English $field of $id changed after it was translated";
            }
        }
    }
    return ['errors' => $errors, 'outdated' => $outdated];
}

function translation_outdated(array $translation, string $english): bool {
    return trim($translation['english']) !== trim($english);
}

/** The translations of each package, by field and then by language. */
function package_translations(array $translations, array $all): array {
    $packages = [];
    foreach ($translations as $language => $file) {
        foreach ($file['packages'] as $entry) {
            foreach (ADL_TRANSLATED as $field) {
                if (!isset($entry[$field])) continue;
                $packages[$entry['id']][$field][$language] = ['name' => $file['name'], 'direction' => $file['direction'] ?? 'ltr', 'text' => $entry[$field]['text'],
                    'outdated' => translation_outdated($entry[$field], $all[$entry['id']][$field])];
            }
        }
    }
    return $packages;
}

function validate_reference(array $categories, array $suggestions): array {
    if ($errors = reference_errors($categories, $suggestions)) throw new RuntimeException(implode("\n", array_slice($errors, 0, 20)));
    $all = [];
    foreach ($categories as $type => $items) foreach ($items as $item) $all[$item['id']] = $item + ['category' => $type];
    return $all;
}

function load_reference(string $root): array {
    $categories = [];
    foreach (ADL_CATEGORIES as $type => $label) $categories[$type] = read_records("$root/$type.json");
    $suggestions = [];
    foreach (glob("$root/suggestions/*.json") as $file) $suggestions[basename($file, '.json')] = read_records($file);
    $all = validate_reference($categories, $suggestions);
    $translations = read_translations($root);
    if ($errors = translation_report($translations, $all)['errors']) throw new RuntimeException(implode("\n", array_slice($errors, 0, 20)));
    return ['categories' => $categories, 'suggestions' => $suggestions, 'all' => $all, 'translations' => $translations];
}

/** Run a read-only Git command, or return null when Git or the history isn't available. */
function git_output(string $root, array $arguments): ?string {
    $process = @proc_open(['git', '-C', $root, ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) return null;
    $output = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    foreach ($pipes as $pipe) fclose($pipe);
    return proc_close($process) === 0 ? trim($output) : null;
}

/** The day the package data last changed: today for uncommitted edits, otherwise the date of the last data commit. */
function dataset_date(string $root): string {
    // Release archives have no Git history, so the builder records the date in this file.
    if (is_file("$root/DATASET_DATE")) {
        $date = trim(file_get_contents("$root/DATASET_DATE"));
    } else {
        $changes = git_output($root, ['status', '--porcelain', '--', ...ADL_DATA_PATHS]);
        // An edit that isn't committed yet gets the date a commit would get now, in the same time zone.
        $now = $changes ? (string) git_output($root, ['var', 'GIT_COMMITTER_IDENT']) : '';
        $today = preg_match('/ (\d+) ([+-]\d{4})$/D', $now, $time) ? (new DateTimeImmutable("@$time[1]"))->setTimezone(new DateTimeZone($time[2]))->format('Y-m-d') : gmdate('Y-m-d');
        $date = $changes ? $today : ($changes === null ? null : git_output($root, ['log', '-1', '--format=%cs', '--', ...ADL_DATA_PATHS]));
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date ?? '')) throw new RuntimeException('Cannot tell when the data last changed. Build from a Git checkout or a source archive with DATASET_DATE.');
    return $date;
}

/** Every number the reference states about the data comes from here. */
function dataset_info(array $data, string $date): array {
    $count = fn(callable $test) => count(array_filter($data['all'], $test));
    $unsourced = fn(array $i): bool => empty($i['device_results']) && empty($i['web']) && empty($i['vulnerabilities']);
    return [
        'date' => $date,
        'packages' => count($data['all']),
        'files' => array_map('count', $data['categories']),
        'levels' => array_map(fn($level) => $count(fn($i) => $i['removal'] === $level), array_combine(array_keys(ADL_REMOVALS), array_keys(ADL_REMOVALS))),
        'suggestion_lists' => count($data['suggestions']),
        'empty_suggestion_lists' => count(array_filter($data['suggestions'], fn($items) => $items === [])),
        'missing_labels' => $count(fn($i) => !isset($i['label'])),
        'unsafe_without_warning' => $count(fn($i) => $i['removal'] === 'unsafe' && trim($i['warning'] ?? '') === ''),
        'empty_descriptions' => $count(fn($i) => trim($i['description']) === ''),
        'with_device_result' => $count(fn($i) => !empty($i['device_results'])),
        'with_link_only' => $count(fn($i) => empty($i['device_results']) && (!empty($i['web']) || !empty($i['vulnerabilities']))),
        'without_source' => $count($unsourced),
        'only_name_sourced' => $count(fn($i) => $unsourced($i) && isset($i['label_source'])),
    ];
}

/** Put the version, the counts and the data date into one of the hand-written pages. */
function fill_page(string $content, array $info, string $version): string {
    $values = ['{{VERSION}}' => $version, '{{DATA_DATE}}' => $info['date']];
    foreach ($info as $name => $value) if (is_int($value)) $values['{{' . strtoupper($name) . '}}'] = number_format($value);
    $content = strtr($content, $values);
    if (preg_match('/\{\{\w+\}\}/', $content, $unknown)) throw new RuntimeException("Unknown value $unknown[0]");
    return $content;
}

/** Read each relation from both sides, because most records only state it on one. */
function package_relations(array $all): array {
    $relations = ['dependencies' => [], 'required_by' => []];
    foreach ($all as $id => $item) {
        foreach (['dependencies' => 'required_by', 'required_by' => 'dependencies'] as $field => $reverse) {
            foreach ($item[$field] ?? [] as $other) {
                $relations[$field][$id][$other] = true;
                $relations[$reverse][$other][$id] = true;
            }
        }
    }
    foreach ($relations as $field => $items) {
        foreach ($items as $id => $others) {
            $others = array_map('strval', array_keys($others));
            sort($others);
            $relations[$field][$id] = $others;
        }
    }
    return $relations;
}

function external_link(string $url, string $label): string {
    $parsed = parse_url($url);
    if (!$parsed || !isset($parsed['host']) || !in_array(strtolower($parsed['scheme'] ?? ''), ['http', 'https'], true)) return html($label);
    return '<a href="' . html($url) . '">' . html($label) . '</a>';
}

function package_paths(array $all): array {
    $counts = array_count_values(array_map('strtolower', array_keys($all)));
    $paths = [];
    foreach ($all as $id => $item) {
        $paths[$id] = $counts[strtolower($id)] > 1 ? $id . '--' . substr(hash('sha256', $id), 0, 10) : $id;
    }
    return $paths;
}

/** Say plainly whether anyone's phone is behind this record. */
function render_evidence(array $item): string {
    $results = count($item['device_results'] ?? []);
    if ($results) $text = $results === 1 ? 'One device result is recorded below.' : "$results device results are recorded below.";
    elseif (!empty($item['web'])) $text = 'Reference links only. No device result is recorded.';
    elseif (!empty($item['vulnerabilities'])) $text = 'No device result is recorded. The advisories below back the published vulnerabilities, not these notes.';
    elseif (isset($item['label_source'])) $text = 'No device result or link backs these notes. Only the name has a source.';
    else $text = 'No device result and no reference link is recorded.';
    return '<p class="evidence"><strong>Evidence:</strong> ' . $text . ' <a href="../reading-guide.html#what-the-evidence-line-means">What this means</a></p>' . "\n";
}

function render_device_results(array $results): string {
    $content = "<h2>Device results</h2>\n<ul>\n";
    foreach ($results as $result) {
        $content .= '<li><strong>' . html($result['device']) . '</strong>, ' . html($result['os']) . '. ' . ADL_ACTIONS[$result['action']] . ': ' . lcfirst(ADL_OUTCOMES[$result['outcome']]) . '.';
        if (isset($result['note'])) $content .= ' ' . html_lines($result['note']);
        $content .= ' <span class="result-source">' . external_link($result['source'], 'Report from ' . $result['date']) . "</span></li>\n";
    }
    return $content . "</ul>\n";
}

function render_vulnerabilities(array $vulnerabilities): string {
    $content = "<h2>Published vulnerabilities</h2>\n<ul>\n";
    foreach ($vulnerabilities as $entry) {
        $content .= '<li>' . external_link('https://www.cve.org/CVERecord?id=' . $entry['id'], $entry['id']) . ': ' . html_lines($entry['effect']) . '<br>Affected: ' . html_lines($entry['affected']);
        $content .= '<br>Fixed: ' . (isset($entry['fixed']) ? html_lines($entry['fixed']) : 'no fixed version is named.') . ' ' . external_link($entry['source'], 'Advisory') . "</li>\n";
    }
    return $content . "</ul>\n<p>Install system and app updates first. Removing the app isn't a fix unless the advisory says so.</p>\n";
}

/** A recorded text with its translations. The English starts open, and lookup.js opens the reader's own language where there is one. */
function render_text(string $english, array $translations = []): string {
    $original = '<div class="package-description">' . html_lines($english) . '</div>';
    if (!$translations) return "$original\n";
    $content = '<div class="translated"><details lang="en" open><summary>English original</summary>' . $original . '</details>';
    foreach ($translations as $language => $entry) {
        $content .= '<details lang="' . html($language) . '" dir="' . $entry['direction'] . '"' . ($entry['outdated'] ? ' data-outdated' : '') . '><summary>' . html($entry['name'])
            . ($entry['outdated'] ? ' <span lang="en" dir="ltr">(older than the English text)</span>' : '') . '</summary><div class="package-description">' . html_lines($entry['text']) . '</div></details>';
    }
    return "$content</div>\n";
}

function render_translated_labels(array $translations): string {
    $names = [];
    foreach ($translations as $language => $entry) {
        $attributes = ' lang="' . html($language) . '" dir="' . $entry['direction'] . '"';
        $names[] = "<strong><bdi$attributes>" . html($entry['text']) . "</bdi></strong> (<bdi$attributes>" . html($entry['name']) . '</bdi>' . ($entry['outdated'] ? ', older than the English name' : '') . ')';
    }
    return $names ? '<p class="translated-names">Name in other languages: ' . implode(', ', $names) . "</p>\n" : '';
}

function render_label_source(string $source): string {
    $kind = match (parse_url($source, PHP_URL_HOST) ?: '') { '' => '', 'play.google.com' => 'its store page', 'android.googlesource.com', 'github.com' => 'its source code', default => 'this page' };
    return '<p class="label-source">' . ($kind === '' ? 'Name shown on ' . html($source) : 'Name from ' . external_link($source, $kind)) . ".</p>\n";
}

function render_package(string $type, array $item, array $all, ?array $paths = null, ?array $relations = null, ?string $date = null, array $translations = []): string {
    $paths ??= package_paths($all);
    $relations ??= package_relations($all + [$item['id'] => $item]);
    $id = html($item['id']);
    $name = html($item['label'] ?? $item['id']);
    $removal = $item['removal'];
    $status = ADL_REMOVALS[$removal];
    $category = ADL_CATEGORIES[$type];
    $description = trim($item['description']);
    $description = $description === '' ? 'No description is recorded in this snapshot.' : $description;
    $content = '<p class="eyebrow">Package reference</p>' . "\n<h1>$name</h1>\n";
    $content .= '<p class="package-id"><code>' . $id . "</code></p>\n";
    if (isset($item['label_source'])) $content .= render_label_source($item['label_source']);
    $content .= render_translated_labels($translations['label'] ?? []);
    $content .= '<div class="tags"><a href="../categories/' . $type . '.html">' . $category . '</a><span data-tag="' . $removal . '">' . $status . "</span></div>\n";
    $undo = ' <a href="../reading-guide.html#undo-a-change">How to undo a change</a>';
    if ($removal === 'unsafe') {
        $content .= '<aside class="risk-note danger"><strong>Keep this package installed.</strong><p>General guidance: this entry is marked unsafe. Removal can break device functions. This reference has not tested your phone or ROM.' . $undo . '</p></aside>' . "\n";
    } elseif ($removal === 'caution') {
        $content .= '<aside class="risk-note"><strong>Investigate before changing it.</strong><p>Read the recorded notes and check device-specific dependencies. Missing information is not evidence of safety.' . $undo . '</p></aside>' . "\n";
    } else {
        $content .= '<aside class="risk-note"><strong>A recorded classification, not a device-safety guarantee.</strong><p>Check your exact package, ROM and recovery options before considering removal or replacement.' . $undo . '</p></aside>' . "\n";
    }
    $content .= render_evidence($item);
    if (trim($item['warning'] ?? '') !== '') $content .= '<h2>Recorded warning</h2>' . render_text($item['warning'], $translations['warning'] ?? []);
    if (!empty($item['device_results'])) $content .= render_device_results($item['device_results']);
    if (!empty($item['vulnerabilities'])) $content .= render_vulnerabilities($item['vulnerabilities']);
    $content .= '<h2>Recorded notes</h2>' . render_text($description, $translations['description'] ?? []);
    foreach (['dependencies' => 'Depends on', 'required_by' => 'Required by'] as $field => $heading) {
        if (empty($relations[$field][$item['id']])) continue;
        $content .= "<h2>$heading</h2>\n<ul>\n";
        foreach ($relations[$field][$item['id']] as $dependency) {
            $link = isset($all[$dependency]) ? '<a href="' . html($paths[$dependency]) . '.html"><code>' . html($dependency) . '</code></a>' : '<code>' . html($dependency) . '</code> (not listed in this snapshot)';
            $content .= "<li>$link</li>\n";
        }
        $content .= "</ul>\n";
    }
    if (isset($item['suggestions'])) {
        $label = suggestion_title($item['suggestions']);
        $content .= '<h2>Replacement notes</h2><p><a href="../suggestions/' . html($item['suggestions']) . '.html">' . html($label) . "</a>. It shows each app's known limits and the day its availability was last checked. The list may be empty, and nothing on it was tested on your phone.</p>\n";
    }
    if (!empty($item['web'])) {
        $content .= "<h2>Recorded references</h2>\n<ul>\n";
        foreach ($item['web'] as $url) $content .= '<li>' . external_link($url, $url) . "</li>\n";
        $content .= "</ul>\n";
    }
    $content .= '<div class="record-footer"><p>Source: <a href="https://github.com/SysAdminDoc/android-debloat-list/blob/master/' . $type . '.json">' . $type . '.json</a>.' . ($date === null ? '' : " Data last changed: $date. " . number_format(count($all)) . ' packages are recorded.') . '</p>';
    $content .= '<p><a href="' . html(ADL_REPORT_FORM . '&package=' . rawurlencode($item['id'])) . '">Report a problem with this record</a>. The form opens on GitHub with this package ID filled in.</p>';
    $content .= '<p><a href="app-manager://details?id=' . rawurlencode($item['id']) . '">Open in App Manager</a> requires a compatible app on your device. This reference cannot remove packages.</p>';
    return $content . '<p><a href="../index.html">Reference overview</a> · <a href="../reading-guide.html">How to read an entry</a></p></div>' . "\n";
}

function suggestion_title(string $name): string {
    return ucwords(str_replace('_', ' ', $name));
}

/** Everything the package search and the list checker need, so they never have to open a page. */
function lookup_data(array $data, array $paths, string $guide = ''): array {
    $plain = fn(array $parts): string => trim(preg_replace(['/(?<![.!?:;,\s])[ \t\r]*\n\s*/', '/\s+/'], ['. ', ' '], str_replace('`', '', implode("\n", array_filter(array_map('trim', $parts), 'strlen')))));
    $packages = [];
    $translations = package_translations($data['translations'] ?? [], $data['all']);
    foreach ($data['all'] as $id => $item) {
        $text = [$item['warning'] ?? '', $item['description']];
        foreach ($item['device_results'] ?? [] as $result) array_push($text, "{$result['device']}, {$result['os']}.", $result['note'] ?? '');
        foreach ($item['vulnerabilities'] ?? [] as $entry) $text[] = "{$entry['id']}: {$entry['effect']}";
        foreach ($translations[$id]['label'] ?? [] as $entry) $text[] = "{$entry['name']}: {$entry['text']}";
        $label = $item['label'] ?? '';
        $row = [$id, $label === $id ? '' : $label, $item['removal'], $item['category'], $plain($text)];
        if ($paths[$id] !== $id) $row[] = $paths[$id];
        $packages[] = $row;
    }
    $pages = [];
    foreach ($data['suggestions'] as $name => $items) {
        $text = ['Replacement notes.'];
        foreach ($items as $item) array_push($text, "{$item['label']} ({$item['id']}).", $item['reason'] ?? '');
        $pages[] = [suggestion_title($name), "suggestions/$name.html", $plain($text)];
    }
    foreach (array_slice(preg_split('/^## /m', $guide), 1) as $section) {
        [$heading, $body] = explode("\n", $section, 2);
        $anchor = preg_replace('/[^a-z0-9_-]/', '', str_replace(' ', '-', strtolower($heading)));
        $body = preg_replace(['/\[([^\]]*)\]\([^)]*\)/', '/^\|[ |-]+\|$/m', '/^```\w*$/m', '/[*|]/'], ['$1', '', '', ' '], $body);
        $pages[] = [$heading, "reading-guide.html#$anchor", $plain([$body])];
    }
    return ['levels' => ADL_REMOVALS, 'categories' => ADL_CATEGORIES, 'packages' => $packages, 'pages' => $pages];
}

function render_suggestion_index(array $suggestions, array $info): string {
    $content = "# Replacement categories\n\nOpen-source alternatives in {$info['suggestion_lists']} categories. {$info['empty_suggestion_lists']} lists are empty. Read each entry's limitations and check current availability before installing an app.\n\n";
    foreach ($suggestions as $name => $items) $content .= '- [' . suggestion_title($name) . "]($name.md): " . count($items) . " recorded alternatives\n";
    return $content . "\nThis snapshot has " . number_format($info['packages']) . " package records, and its data last changed on {$info['date']}.\n";
}

function render_suggestions(string $name, array $items): string {
    $title = html(suggestion_title($name));
    $content = "<h1>$title</h1>\n<p>Open-source apps that can take over from a built-in one. Being listed isn't an endorsement. Read the limits, install the new app and try it before you change the old one.</p>\n";
    if (!$items) return $content . '<p class="risk-note">No replacement is listed for this category. An empty list is not a recommendation.</p>';
    foreach ($items as $item) {
        $content .= '<h2>' . html($item['label']) . '</h2><p><code>' . html($item['id']) . "</code></p>\n";
        if (isset($item['reason'])) $content .= '<div class="package-description">' . html_lines($item['reason']) . "</div>\n";
        $content .= '<p>' . external_link($item['repo'], 'Source repository') . "</p>\n";
        $stores = [];
        foreach (['f' => 'F-Droid', 'g' => 'Google Play', 'a' => 'Amazon Appstore', 's' => 'Samsung Galaxy Store'] as $code => $label) {
            if (str_contains($item['source'] ?? '', $code)) $stores[] = $label;
        }
        if ($stores) $content .= '<p>Stores: ' . implode(', ', $stores) . '.</p>';
        $content .= '<p>' . (isset($item['checked']) ? "Availability last checked on {$item['checked']}." : 'Nobody has recorded an availability check.') . "</p>\n";
    }
    return $content;
}
