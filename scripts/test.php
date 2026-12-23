<?php
/* SPDX-License-Identifier: AGPL-3.0-or-later */
require_once __DIR__ . '/reference.php';

$passed = 0;
function check(bool $condition, string $name): void {
    global $passed;
    if (!$condition) throw new RuntimeException("FAIL: $name");
    ++$passed;
    echo "PASS: $name\n";
}
function delete_tree(string $path): void {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        @chmod($item->getPathname(), 0777); // Git marks its objects read-only, and Windows won't delete those.
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($path);
}
function rejects(callable $operation, string $name): void {
    try { $operation(); } catch (Throwable $error) { check(true, $name); return; }
    check(false, $name);
}

try {
    $root = dirname(__DIR__);
    $data = load_reference($root);
    $info = dataset_info($data, '2026-01-31');
    check($info['packages'] >= 5000, 'No list lost most of its records');
    check(array_sum($info['files']) === $info['packages'] && array_sum($info['levels']) === $info['packages'], 'File and level counts add up to the total');
    check($info['with_device_result'] + $info['with_link_only'] + $info['without_source'] === $info['packages'], 'Every record has exactly one evidence state');
    $paths = package_paths($data['all']);
    check(count(array_unique(array_map('strtolower', array_values($paths)))) === $info['packages'], 'All package paths remain unique on case-insensitive filesystems');
    check($paths['com.sec.android.kies'] !== $paths['com.sec.android.Kies'], 'Capitalization-only IDs keep separate records');
    check($paths['com.android.systemui'] === 'com.android.systemui', 'Unambiguous package URLs remain unchanged');
    check(preg_match('/^\d{4}-\d{2}-\d{2}$/D', dataset_date($root)) === 1, 'Data date comes from the repository');
    $small = ['categories' => ['aosp' => [['id' => 'a.b', 'description' => '', 'removal' => 'unsafe']]], 'suggestions' => ['clocks' => []]];
    $small['all'] = validate_reference($small['categories'], $small['suggestions']);
    $smallInfo = dataset_info($small, '2026-01-31');
    check([$smallInfo['packages'], $smallInfo['missing_labels'], $smallInfo['unsafe_without_warning'], $smallInfo['empty_descriptions'], $smallInfo['empty_suggestion_lists'], $smallInfo['date']] === [1, 1, 1, 1, 1, '2026-01-31'], 'Counts follow the data');

    // The date follows the data: not another file's commit, and today while an edit isn't committed.
    $temporary = sys_get_temp_dir() . '/adl-date-' . bin2hex(random_bytes(6));
    mkdir($temporary);
    try {
        if (git_output($temporary, ['--version']) === null) {
            echo "SKIP: Data date from Git (Git isn't installed)\n";
        } else {
            rejects(fn() => dataset_date($temporary), 'No data date without a Git history or a DATASET_DATE file');
            $commit = function (string $file, string $text, string $day) use ($temporary): void {
                file_put_contents("$temporary/$file", $text);
                putenv("GIT_AUTHOR_DATE={$day}T12:00:00Z");
                putenv("GIT_COMMITTER_DATE={$day}T12:00:00Z");
                foreach ([['add', $file], ['-c', 'user.name=Test', '-c', 'user.email=test@example.org', '-c', 'commit.gpgsign=false', '-c', "core.hooksPath=$temporary/none", 'commit', '-qm', $file]] as $arguments) {
                    if (git_output($temporary, $arguments) === null) throw new RuntimeException("git $arguments[0] failed in $temporary");
                }
            };
            git_output($temporary, ['init', '-q']);
            $commit('oem.json', '[]', '2020-01-02');
            $commit('README.md', 'Later', '2021-03-04');
            check(dataset_date($temporary) === '2020-01-02', 'Data date is the day of the last data commit');
            file_put_contents("$temporary/oem.json", '[ ]');
            putenv('GIT_COMMITTER_DATE');
            check(abs(strtotime(dataset_date($temporary)) - time()) < 2 * 86400, 'Data date is today while a data edit is uncommitted');
            foreach (['GIT_COMMITTER_NAME=Test', 'GIT_COMMITTER_EMAIL=test@example.org', 'GIT_COMMITTER_DATE=2026-12-22T20:30:00-0500'] as $setting) putenv($setting);
            check(dataset_date($temporary) === '2026-12-22', "An evening edit gets the committer's own date, not tomorrow's in UTC");
        }
        file_put_contents("$temporary/DATASET_DATE", "2019-05-06\n");
        check(dataset_date($temporary) === '2019-05-06', 'Source archive uses its recorded data date');
        file_put_contents("$temporary/DATASET_DATE", "soon\n");
        rejects(fn() => dataset_date($temporary), 'Unreadable data date rejected');
    } finally {
        putenv('GIT_AUTHOR_DATE');
        foreach (['GIT_COMMITTER_DATE', 'GIT_COMMITTER_NAME', 'GIT_COMMITTER_EMAIL'] as $setting) putenv($setting);
        delete_tree($temporary);
    }

    // The counts and the date on the hand-written pages and the replacement index have to follow the data.
    foreach ([[$info, number_format($info['packages'])], [$smallInfo, '1']] as [$values, $packages]) {
        $overview = fill_page((string)file_get_contents("$root/browser/README.md"), $values, '0.1.0');
        check(str_contains($overview, "<strong>$packages</strong><span>package records") && str_contains($overview, "last changed on **2026-01-31**. Of its $packages records, " . number_format($values['with_device_result']) . ' have'), "Overview shows the data date and $packages records");
        check(str_contains(render_suggestion_index(['clocks' => []], $values), "has $packages package records, and its data last changed on 2026-01-31."), "Replacement index shows the data date and $packages records");
    }
    check(str_contains(fill_page((string)file_get_contents("$root/browser/reading-guide.md"), $info, '0.1.0'), number_format($info['without_source']) . ' of the ' . number_format($info['packages']) . ' records'), 'Reading guide counts the records without a source');
    rejects(fn() => fill_page('{{PACKAGE_COUNT}}', $info, '0.1.0'), 'Misspelled value on a page rejected');

    // Packages owners asked for, with the phone each report names. None has a report of a clean removal and restart.
    $requested = [
        '/66' => ['com.google.android.apps.pixel.health' => 'Pixel 8'],
        '/68' => ['com.android.service.ims.presence' => 'Virtual Master'],
        '/74' => ['com.transsion.aichargeprovider' => 'POVA 6 Neo', 'com.google.android.devicelockcontroller' => 'POVA 6 Neo'],
        '/80' => ['com.sec.android.providers.iwlansettings' => 'SM-J327P', 'com.sec.android.app.SamsungContentsAgent' => 'SM-J327P', 'com.sec.sprint.wfc' => 'SM-J327P', 'com.sec.android.app.camera.plb' => 'SM-J327P', 'com.sec.android.app.easylauncher' => 'SM-J327P'],
        '/85' => array_fill_keys(['com.motorola.motosecurecore', 'com.motorola.smartfeed', 'com.motorola.account', 'com.motorola.hce', 'com.motorola.iotservice', 'com.motorola.playautoinstallext', 'com.inmobi.weather'], 'Moto G57 Power'),
        '/92' => ['com.nothing.games' => 'CMF'] + array_fill_keys(['com.nothing.aiwidget', 'com.nothing.audioeffect', 'com.nothing.essentialapps', 'com.nothing.essentialintelligence', 'com.nothing.experience', 'com.nothing.gallery', 'com.nothing.games', 'com.nothing.glyph', 'com.nothing.glyphnotification',
            'com.nothing.launcher', 'com.nothing.ntessentialrecorder', 'com.nothing.ntessentialspace', 'com.nothing.ntfactorytest', 'com.nothing.ntscreenshot', 'com.nothing.sarservicevendor', 'com.nothing.universal.search', 'com.nothing.user.center', 'com.nothing.userguide',
            'com.nothing.wallpaper', 'com.nothing.wallpapersstub'], 'Nothing'),
    ];
    $wrong = [];
    foreach ($requested as $report => $ids) foreach ($ids as $id => $device) {
        $item = $data['all'][$id] ?? null;
        $before = in_array($id, ['com.sec.android.app.camera.plb', 'com.sec.android.app.easylauncher'], true); // listed before the report, at a level it doesn't question
        if (!$item || !str_contains($item['description'] . ($item['warning'] ?? ''), $device) || !array_filter($item['web'] ?? [], fn($url) => str_contains($url, 'android-debloat-list/') && str_ends_with($url, $report))
            || (!$before && !in_array($item['removal'], ['caution', 'unsafe'], true))) $wrong[] = $id;
    }
    check($wrong === [], 'Requested phone packages name their device and report' . ($wrong ? ': ' . implode(', ', $wrong) : ''));

    // Android TV packages were tested by turning off a whole list, so each needs more than one TV and a word about the restart.
    $tv = array_filter($data['all'], fn($item) => (bool)array_filter($item['device_results'] ?? [], fn($result) => $result['outcome'] === 'works' && str_contains($result['source'], '/cleanyourtv/')));
    $wrong = array_keys(array_filter($tv, function ($item) {
        $worked = array_filter($item['device_results'], fn($result) => $result['outcome'] === 'works');
        return count(array_unique(array_column($worked, 'device'))) < 2
            || array_filter($worked, fn($result) => !str_contains($result['note'] ?? '', 'restart') || !preg_match('/(Android|Google TV|Fire OS)[^0-9]* \d/', $result['os']));
    }));
    check(count($tv) >= 181 && $wrong === [], 'Android TV packages name two TVs, their Android version and the restart' . ($wrong ? ': ' . implode(', ', $wrong) : ''));
    $input = ['fusion.android.tv.demo', 'com.cltv.fast', 'com.tcl.channelplus', 'com.mediatek.androidbox', 'com.smartdevice.leanbacklauncher.customizer', 'com.sony.dtv.tvlaunchercustomizer', 'com.tcl.partnercustomizer', 'com.tcl.dashboard', 'com.tcl.keyhelp', 'com.tcl.micmanager', 'com.tcl.interactive', 'com.smartdevice.myapp', 'com.mediatek.tv.retaildemo', 'com.tcl.waterfall.overseas'];
    $soft = array_filter($tv, fn($item, $id) => $item['removal'] === 'delete' && (in_array($id, $input, true) || preg_match('/leanbacklauncher|tvlauncher|tvinput|tuner/', $id)), ARRAY_FILTER_USE_BOTH);
    check(array_diff($input, array_keys($tv)) === [] && $soft === [], 'No tuner, input, remote or home screen package on a TV is listed for removal');

    // The search data has to find every package by any part of its name, warning, device or CVE number.
    $lookup = lookup_data($data, $paths, (string)file_get_contents("$root/browser/reading-guide.md"));
    $rows = array_column($lookup['packages'], null, 0);
    check(count($lookup['packages']) === $info['packages'] && count($rows) === $info['packages'], 'Search data has every package once');
    $wrong = array_filter($data['all'], fn($item, $id) => [$rows[$id][2], $rows[$id][3], $rows[$id][5] ?? $id] !== [$item['removal'], $item['category'], $paths[$id]], ARRAY_FILTER_USE_BOTH);
    check($wrong === [], 'Search data has the level, category and page of every package');
    $sample = ['a.b' => ['id' => 'a.b', 'label' => 'a.b', 'description' => "First line\nSecond `line`", 'removal' => 'caution', 'category' => 'oem', 'warning' => 'It locks the phone.',
        'device_results' => [['device' => 'Pixel 9', 'os' => 'Android 17', 'action' => 'disabled', 'outcome' => 'broken', 'note' => 'No sound.', 'date' => '2026-01-01', 'source' => 'https://example.org/']],
        'vulnerabilities' => [['id' => 'CVE-2026-0001', 'effect' => 'Any app can read messages', 'affected' => 'All', 'source' => 'https://example.org/']]]];
    $row = lookup_data(['all' => $sample, 'suggestions' => []], ['a.b' => 'a.b'])['packages'][0];
    check($row === ['a.b', '', 'caution', 'oem', 'It locks the phone. First line. Second line. Pixel 9, Android 17. No sound. CVE-2026-0001: Any app can read messages'], 'Search text covers the warning, description, device results and vulnerabilities');
    check(in_array('suggestions/keyboards.html', array_column($lookup['pages'], 1), true) && in_array('reading-guide.html#undo-a-change', array_column($lookup['pages'], 1), true), 'Search data has the replacement notes and the guide sections');

    // The contents and the search filters are written out in the page template, so they can fall behind the data.
    $template = (string)file_get_contents("$root/browser/theme/index.hbs");
    $options = function (string $id) use ($template): array {
        preg_match('~<select id="' . $id . '">(.*?)</select>~s', $template, $select);
        preg_match_all('~<option value="([^"]+)">([^<]+)</option>~', $select[1] ?? '', $found);
        return array_combine($found[1], $found[2]);
    };
    check($options('adl-level') === ADL_REMOVALS && $options('adl-category') === ADL_CATEGORIES, 'Search filters offer every level and category');
    check(array_filter(array_keys(ADL_CATEGORIES), fn($type) => !str_contains($template, "{{ path_to_root }}categories/$type.html\"")) === [], 'Contents link to every category');
    check(str_contains(render_package('oem', $sample['a.b'], $sample, ['a.b' => 'a.b'], [], '2026-01-31'), '<a href="../categories/oem.html">'), 'A package page links to its category');

    // These records were listed for removal until owners reported a locked phone, a boot loop or a lost setting.
    $reported = [
        'jp.co.omronsoft.iwnnime.ml' => ['unsafe', 'lock screen', '/1333'],
        'com.google.android.overlay.gmsconfig.photos' => ['unsafe', 'Blackview Tab 60 WiFi', '/1168'],
        'com.lenovo.ue.device' => ['unsafe', 'TB-J606', '/713'],
        'com.oplus.exsystemservice' => ['unsafe', 'Realme 10 4G', '/1104'],
        'com.oplus.safecenter' => ['unsafe', 'OnePlus phones with Android 14', 'uad_lists.json'],
        'com.android.networkstack.tethering.inprocess' => ['unsafe', 'lock screen loop', '/1401'],
        'com.miui.miservice' => ['caution', '24094RAG', '/91'],
        'com.xiaomi.touchservice' => ['caution', '24094RAG', '/91'],
        'com.samsung.oda.service' => ['caution', 'SIM card manager', '/88'],
        'com.motorola.appforecast' => ['caution', 'Moto G57 Power', '/84'],
        'com.motorola.aiservices' => ['caution', 'Moto G57 Power', '/84'],
        'com.motorola.actions' => ['caution', 'Moto G57 Power', '/84'],
        'com.google.android.apps.wallpaper' => ['caution', 'Moto G57 Power', '/84'],
        'com.transsion.batterylab' => ['caution', 'TECNO POVA 6 Neo', '/73'],
        'com.transsion.zahooc' => ['caution', 'TECNO POVA 6 Neo', '/73'],
        'com.samsung.android.smartsuggestions' => ['caution', 'Galaxy A57', '/1394'],
        'com.motorola.setup' => ['caution', 'Google Play system updates', 'uad_lists.json'],
        'com.unisoc.phone' => ['caution', 'RMX3834', '/67'],
        'com.android.location.fused' => ['unsafe', 'com.google.android.apps.work.oobconfig', '/1107'],
        'com.android.uwb.resources' => ['unsafe', 'One UI 8', '/1353'],
        'com.samsung.android.timezone.data_R' => ['unsafe', 'SM-A505N', '/1302'],
        'com.google.android.carrier' => ['unsafe', 'Pixel 7 Pro', '/441'],
        'com.google.android.packageinstaller' => ['unsafe', 'Motorola E40', '/157'],
        'com.zte.linkspeedup' => ['unsafe', 'Blade V50 Design', '/1101'],
        'com.google.android.overlay.gmsconfig.searchselector' => ['unsafe', 'most other apps crash', '/1091'],
        'com.google.android.overlay.modules.healthfitness.forframework' => ['unsafe', 'Settings crash', '/1373'],
        'com.google.android.networkstack.tethering' => ['unsafe', 'USB debugging', 'uad_lists.json'],
        'miui.systemui.plugin' => ['caution', 'Redmi Note 11', 'uad_lists.json'],
        'tech.palm.id' => ['caution', 'Settings crash', 'uad_lists.json'],
        'com.android.phone' => ['unsafe', 'SIM card', '/1168'],
        'com.samsung.android.scpm' => ['caution', 'uninstalled or disabled', '/1334'],
        'com.hoffnung' => ['unsafe', 'Infinix HOT 12 Play', '/486'],
        'com.amazon.imp' => ['unsafe', 'stayed black', 'amazon-fire-tv-stick-4k-2023'],
        'com.amazon.ftvspatial' => ['caution', 'Fire TV Stick 4K Plus', '/2950'],
        'com.google.android.leanbacklauncher.partnercustomizer' => ['caution', 'crashes over and over', 'chiq-ai-pont'],
        'com.tcl.xian.StartandroidService' => ['caution', 'update check fails', 'tcl-43s434'],
        'com.mediatek.tv.retaildemo' => ['caution', 'Input button', 'wanbo-vali-1-pro'],
        'com.tcl.waterfall.overseas' => ['caution', "On a TCL 75T8C, TCL's Live TV source lost its channel list", 'tcl-65c7k-google-tv'],
        'com.tcl.channelplus' => ['caution', "On a TCL 75T8C, TCL's Live TV source lost its channel list", 'tcl-65c7k-google-tv'],
    ];
    // A reader who only sees the warning box, or a tool that only reads `warning`, must not miss a known failure.
    $states = '/\bcauses? (?:a )?boot ?loop(?!\?)|\bboot ?loop (?:your|the) |\bcrash|\bbricks?\b|unbootable|lock you out|\b(?:will not|won.t) (?:work|boot|start)|\bbreaks\b/i';
    $buried = array_keys(array_filter($data['all'], fn($item) => $item['removal'] === 'unsafe' && trim($item['warning'] ?? '') === '' && preg_match($states, $item['description'])));
    check($buried === [], 'An unsafe record states its known failure in the warning, not only in the notes: ' . implode(', ', $buried));

    // The same goes for a boot loop, a lockout or lost calls at any level. Another app can't prevent those, so `delete` and
    // `replace` are too soft, except for a launcher, where installing another one first is all it takes.
    $severe = '/boot ?loop|' . "\\" . 'bbrick|lock(?:ed|s|ing)? (?:you |me |them )?out|no keyboard|stuck at boot|on the maker.s logo|breaks? (?:\w+ ){0,3}calls|calls? (?:\w+ ){0,2}stopped working/i';
    $says = fn(string $text): bool => (bool) array_filter(preg_split('/(?<=[.!?])\s+|\n/', $text), fn($line) => preg_match($severe, $line) && !preg_match('/\b(?:not?|never)\b(?! keyboard)|n.t\b|\?$/i', trim($line)));
    foreach (['Causes BOOTLOOP on Chinese ROM', 'You will brick it.', 'It can lock you out.', 'It broke. Breaks calls.', 'No keyboard shows up.'] as $line) check($says($line), "Recognized as a severe failure: $line");
    foreach (["Doesn't bootloop on MIUI 13.", 'Removal does not brick performance mode.', 'I never saw a bootloop.', 'Cause bootloop?', 'Video calling works.'] as $line) check(!$says($line), "Not a severe failure: $line");
    $quiet = array_keys(array_filter($data['all'], fn($item) => $says($item['description']) && !$says($item['warning'] ?? '')));
    check($quiet === [], 'A boot loop, lockout or lost calls in the notes is in the warning too: ' . implode(', ', $quiet));
    $soft = array_keys(array_filter($data['all'], fn($item) => in_array($item['removal'], ['delete', 'replace'], true) && ($item['suggestions'] ?? '') !== 'launchers' && $says($item['warning'] ?? '')));
    check($soft === [], 'A package whose warning names a boot loop, a lockout or lost calls is at least `caution`: ' . implode(', ', $soft));
    foreach (['com.android.phone', 'com.android.phone.product.res.overlay', 'com.android.unisoc.telephony.server', 'com.vzw.apnlib', 'com.lge.ims', 'com.huawei.harmonyos.foundation', 'com.samsung.android.providers.contacts'] as $id)
        check($data['all'][$id]['removal'] === 'unsafe' && preg_match('/\bcall/i', $data['all'][$id]['warning'] ?? '') === 1, "Package that calls depend on is unsafe: $id");

    // Another app can't bring back VoLTE, Wi-Fi calling or text messages either. A virtual SIM counts, because some people have no other.
    $network = '/\b(?:needed|vital)\b(?: \S+){0,6} (?:IMS|VoLTE|VoWifi|calls|SMS|SIM)\b|\bneeded for (?:IMS )?wi-?fi[ -]calling/i';
    $needs = fn(string $text): bool => (bool) array_filter(preg_split('/(?<=[.!?])\s+|\n/', $text), fn($line) => preg_match($network, $line) && !preg_match('/\bnot needed\b|\?$/i', trim($line)));
    foreach (['Needed for wifi-calling.', 'It have only notification stuff and needed for ims wifi calling.', 'Vital package for making calls.'] as $line) check($needs($line), "Recognized as needed for calls: $line");
    $lost = array_keys(array_filter($data['all'], fn($item) => $needs($item['description']) && (in_array($item['removal'], ['delete', 'replace'], true) || trim($item['warning'] ?? '') === '')));
    check($lost === [], 'A package that calls or texts need is at least `caution` and says so in the warning: ' . implode(', ', $lost));
    $bare = array_keys(array_filter($data['all'], fn($item) => $item['removal'] === 'unsafe' && trim($item['warning'] ?? '') === '' && preg_match('/\b(?:needed|required) (?:for|when)\b|\bvital\b/i', $item['description'])));
    check($bare === [], 'An unsafe record says what needs the package in the warning too: ' . implode(', ', $bare));
    $homeless = array_keys(array_filter($data['all'], fn($item) => ($item['suggestions'] ?? '') === 'launchers' && !preg_match('/\banother\b/', $item['warning'] ?? '')));
    check($homeless === [], 'A home screen says to install another one first: ' . implode(', ', $homeless));

    // Every published flaw stays on its package.
    $flaws = [
        'com.transsion.agingfunction' => ['CVE-2024-10576'], 'com.rlk.weathers' => ['CVE-2024-12993'], 'com.evenwell.fqc' => ['CVE-2023-38290'],
        'com.transsion.autotest.factory' => ['CVE-2023-38294'], 'com.tcl.screenrecorder' => ['CVE-2023-38295'], 'com.tcl.sos' => ['CVE-2023-38295'],
        'com.factory.mmigroup' => ['CVE-2023-38297'], 'com.sprd.engineermode' => ['CVE-2025-67264'], 'com.motorola.motocit' => ['CVE-2026-5804'],
        'com.transsion.kolun.aiservice' => ['CVE-2024-3701'], 'com.transsion.aivoiceassistant' => ['CVE-2024-10018', 'CVE-2025-4737'],
        'com.transsion.phoenix' => ['CVE-2024-11206'], 'com.transsion.applock' => ['CVE-2024-12603'], 'com.transsion.videocallenhancer' => ['CVE-2024-4988'],
        'com.transsion.carlcare' => ['CVE-2024-5163', 'CVE-2024-7697', 'CVE-2025-0590', 'CVE-2025-1298', 'CVE-2025-3698'],
        'com.hihonor.phoneservice' => ['CVE-2025-1532'], 'com.vivo.hybrid' => ['CVE-2026-89226'], 'com.transsion.audiosmartconnect' => ['CVE-2025-9056'],
    ];
    foreach ($flaws as $id => $numbers) check(array_column($data['all'][$id]['vulnerabilities'] ?? [], 'id') === $numbers, "Published vulnerabilities stay recorded: $id");
    foreach (['com.android.permissioncontroller', 'com.insulet.myblue.pdm', 'com.insulet.myblue.pdmsystem'] as $id) check($data['all'][$id]['removal'] === 'unsafe' && isset($data['all'][$id]['warning']), "Critical package stays unsafe: $id");

    foreach ($reported as $id => [$level, $detail, $link]) {
        $record = $data['all'][$id];
        check($record['removal'] === $level && str_contains($record['warning'] ?? '', $detail) && str_contains(implode(' ', $record['web'] ?? []), $link), "Reported failure stays recorded: $id");
    }

    // A Fire TV stopped opening Settings after an update with these off, and nobody knows which one did it.
    $update = ['ceviche', 'media.recommendations', 'shoptv.client', 'systemnotices', 'tv.acr', 'tv.easyupgrade', 'uxnotification', 'wifilocker'];
    $silent = array_filter($update, fn($id) => !str_contains($data['all']["com.amazon.$id"]['warning'] ?? '', 'before a Fire OS update'));
    check($silent === [], 'Amazon packages from the failed Fire OS update say so: ' . implode(', ', $silent));
    $disabled = array_filter($data['all']['com.samsung.android.scpm']['device_results'], fn($result) => $result['action'] === 'disabled');
    check(array_column($disabled, 'outcome') === ['broken'], 'A crash that came back after a restart counts as broken');

    $fixture = ['id' => 'com.example.package', 'description' => 'Example notes', 'removal' => 'delete'];
    check(count(validate_reference(['aosp' => [$fixture]], [])) === 1, 'Optional label and warning are optional');
    rejects(fn() => validate_reference(['aosp' => [$fixture, $fixture]], []), 'Duplicate ID in one list rejected');
    rejects(fn() => validate_reference(['aosp' => [$fixture], 'oem' => [$fixture]], []), 'Duplicate ID across lists rejected');
    foreach (['../escape', 'x/y', 'x\\y', 'x..y', '', 123] as $id) {
        rejects(fn() => validate_reference(['aosp' => [array_replace($fixture, ['id' => $id])]], []), 'Unsafe or invalid output ID rejected: ' . json_encode($id));
    }
    rejects(fn() => validate_reference(['other' => [$fixture]], []), 'Unknown category rejected');
    rejects(fn() => validate_reference(['aosp' => [array_replace($fixture, ['removal' => 'guaranteed-safe'])]], []), 'Unknown classification rejected');
    rejects(fn() => validate_reference(['aosp' => [array_replace($fixture, ['description' => null])]], []), 'Missing description rejected');
    rejects(fn() => validate_reference(['aosp' => [array_replace($fixture, ['label' => []])]], []), 'Invalid optional label rejected');
    rejects(fn() => validate_reference(['aosp' => [array_replace($fixture, ['dependencies' => 'wrong'])]], []), 'Invalid dependency array rejected');
    rejects(fn() => validate_reference(['aosp' => [array_replace($fixture, ['web' => [123]])]], []), 'Non-string reference rejected');
    rejects(fn() => validate_reference(['aosp' => [array_replace($fixture, ['suggestions' => 'missing'])]], []), 'Missing suggestion link rejected');
    rejects(fn() => validate_reference([], ['../escape' => []]), 'Unsafe suggestion filename rejected');

    // Each broken record must fail lint with a message that names it.
    $result = ['device' => 'Example Phone (EX-1)', 'os' => 'Android 16', 'action' => 'disabled', 'outcome' => 'broken', 'note' => 'The camera stopped opening.', 'date' => '2026-01-31', 'source' => 'https://example.org/1'];
    $fails = function (array $change, string $expected, string $name) use ($fixture): void {
        $errors = reference_errors(['aosp' => [array_replace($fixture, $change)]], []);
        check(count(array_filter($errors, fn($e) => str_contains($e, 'com.example.package') && str_contains($e, $expected))) > 0, $name);
    };
    $fails(['lable' => 'Typo'], 'unknown field `lable`', 'Misspelled field rejected');
    foreach (['nhttps://example.org', "https://example.org\nhttps://example.com", 'ftp://example.org', 'example.org', '', 'https://example.orghttps://example.com', 'https://example.org,https://example.com', 'https://example.org/<b>', 'https://-',
        'https://example.orgHTTPS://example.com', 'https://example.org;HTTPS://example.com', 'https://example.orgftp://example.com', 'https://example.org/ahttps://example.com', 'https://example.org/aHTTP://example.com', 'https://example.org:99999/', 'https://example.org:port/', 'https://example.org.',
        'https://a..b/', 'https://example-.org/', 'https://-example.org/', 'https://example.org-/', 'https://https//example.org/a', 'https://999.999.999.999/', 'https://example.org:0/', 'https://example.org:080/', 'https://localhost/'] as $url) $fails(['web' => [$url]], '`web` 0', 'Malformed reference rejected: ' . json_encode($url));
    foreach (['https://web.archive.org/web/2024/https://example.org/a?b=1', 'https://example.org/?to=https://example.com&from=http://example.net',
        'https://example.org/?https://example.com/a', 'https://example.org/search?q=cache:https://example.com/a', 'https://example.org/#https://example.com', 'https://example.org?a=1', 'http://example.org:65535/a', 'https://a-b.xn--p1ai:8080/', 'https://1.example.org/'] as $url) check(reference_errors(['aosp' => [$fixture + ['web' => [$url]]]], []) === [], "Link that contains another address accepted: $url");
    preg_match_all('~"pattern": "\^\(?(https\?://.*?)(?:\$"|\|\(\?!\.\*)~', file_get_contents("$root/schema/bloatware_list.json") . file_get_contents("$root/schema/suggestion_list.json"), $patterns);
    check(count($patterns[1]) === 5 && count(array_unique($patterns[1])) === 1, 'Every link field follows the same rule');
    $fails(['web' => ['https://example.org', 'https://example.org']], 'repeated', 'Repeated reference rejected');
    $fails(['dependencies' => ['not.listed']], 'not.listed', 'Dependency on an unlisted package without a note rejected');
    check(reference_errors(['aosp' => [array_replace($fixture, ['dependencies' => ['not.listed'], 'warning' => 'Needs not.listed, which ships in the same APEX.'])]], []) === [], 'Explained unlisted dependency accepted');
    foreach (['Needs not.listed.extra.', 'Needs also.not.listed.', 'Needs not.listed_2.', 'Needs not.listed.*', 'Needs not.listed*.'] as $note) $fails(['dependencies' => ['not.listed'], 'warning' => $note], 'not.listed in `dependencies`', "A longer ID doesn't explain a dependency: $note");
    foreach ([['label' => "Two\nlines"], ['label' => 'Radio', 'label_source' => "Phone\r\nAndroid 16"], ['device_results' => [array_replace($result, ['device' => "Phone\n\n<b>"])]], ['device_results' => [array_replace($result, ['os' => "Android\n16"])]]] as $change) $fails($change, 'invalid value', 'Line break in a one-line field rejected: ' . json_encode($change));
    foreach (["\v", "\f", "\u{85}", "\u{2028}", "\u{2029}"] as $break) foreach ([['label' => "Two{$break}lines"], ['label' => 'Radio', 'label_source' => "Phone{$break}Android 16"],
        ['device_results' => [array_replace($result, ['device' => "Phone{$break}EX-1"])]], ['device_results' => [array_replace($result, ['os' => "Android{$break}16"])]]] as $change) $fails($change, 'invalid value', 'Less common line break rejected: ' . json_encode($change));
    foreach (["\n", "\r", "\v", "\f", "\u{85}", "\u{2028}", "\u{2029}"] as $break) {
        $app = [['id' => 'com.example.package', 'label' => "Two{$break}lines", 'repo' => 'https://example.org']];
        check(count(array_filter(reference_errors([], ['clocks' => $app]), fn($e) => str_contains($e, '`label` has an invalid value'))) === 1, 'Line break in the name of a suggested app rejected: ' . json_encode($break));
    }
    $fails(['description' => 'See https://example.org/page.'], 'https://example.org/page', 'Link that only a description has is rejected');
    check(reference_errors(['aosp' => [array_replace($fixture, ['description' => 'See https://example.org/a_(b).', 'web' => ['https://example.org/a_(b)']])]], []) === [], 'Link in both places accepted without its punctuation');
    foreach (array_keys($result) as $field) $fails(['device_results' => [array_diff_key($result, [$field => 1])]], $field === 'note' ? "doesn't say what happened" : "missing `$field`", "Device result without $field rejected");
    $fails(['device_results' => [array_replace($result, ['date' => '2026-02-30'])]], 'impossible date', 'Impossible device result date rejected');
    $fails(['device_results' => [array_replace($result, ['action' => 'frozen'])]], 'must be one of', 'Unknown device result action rejected');
    $flaw = ['id' => 'CVE-2024-10576', 'effect' => 'Any app can reset the phone.', 'affected' => 'Version 13.', 'source' => 'https://example.org/advisory'];
    foreach (array_keys($flaw) as $field) $fails(['vulnerabilities' => [array_diff_key($flaw, [$field => 1])]], "missing `$field`", "Vulnerability without $field rejected");
    $fails(['vulnerabilities' => [array_replace($flaw, ['id' => 'CVE-24-1'])]], '`id`', 'Malformed CVE number rejected');
    $suggested = [['id' => 'com.example.package', 'label' => 'Example', 'repo' => 'https://example.org']];
    $conflict = fn(string $removal): int => count(array_filter(reference_errors(['aosp' => [array_replace($fixture, ['removal' => $removal])]], ['clocks' => $suggested]), fn($e) => str_contains($e, 'also listed as')));
    check($conflict('delete') === 1 && $conflict('replace') === 1 && $conflict('caution') === 0, 'A suggested app cannot be listed for removal');
    foreach (['com.topjohnwu.magisk', 'org.adaway', 'org.schabi.newpipe', 'com.x8bit.bitwarden', 'org.fdroid.fdroid', 'com.aurora.store'] as $id) check(!isset($data['all'][$id]), "App that people install on purpose isn't listed: $id");
    check(count(reference_errors(['notes' => []], [])) === 1, 'Unexpected data file in the repository root rejected');

    $unsafe = array_replace($fixture, ['removal' => 'unsafe']);
    $page = render_package('aosp', $unsafe, [], null, null, '2026-01-31');
    check(str_contains($page, 'Keep this package installed.'), 'Unsafe record without warning gets general guidance');
    check(!str_contains($page, 'Recorded warning'), 'Missing package warning is not fabricated');
    check(str_contains($page, '<h1>com.example.package</h1>'), 'Missing label falls back to exact ID');
    check(str_contains($page, 'Data last changed: 2026-01-31.'), 'Page footer shows the data date');
    check(str_contains(render_package('aosp', $unsafe, $data['all'], $paths, [], '2026-01-31'), ' ' . number_format($info['packages']) . ' packages are recorded.'), 'Page footer shows the number of packages');
    check(str_contains($page, 'href="../reading-guide.html#undo-a-change"'), 'Package page links to the undo instructions');
    check(str_contains($page, 'No device result and no reference link is recorded.'), 'Page says when a record has no source');
    check(str_contains(render_package('aosp', $unsafe + ['web' => ['https://example.org']], []), 'Reference links only.'), 'Page says when a record only has links');
    $page = render_package('aosp', $unsafe + ['label' => 'Example', 'label_source' => 'https://example.org/'], []);
    check(str_contains($page, 'Only the name has a source.') && !str_contains($page, 'no reference link is recorded'), "Page with a source for the name doesn't say that it has no link");
    $page = render_package('aosp', $unsafe + ['device_results' => [$result]], []);
    check(str_contains($page, 'One device result is recorded below.') && str_contains($page, '<strong>Example Phone (EX-1)</strong>, Android 16. Disabled: something stopped working. The camera stopped opening.') && str_contains($page, 'Report from 2026-01-31'), 'Device result is listed with its source');
    $page = render_package('aosp', $unsafe + ['vulnerabilities' => [$flaw, $flaw + ['fixed' => 'Version 14.']]], []);
    check(str_contains($page, 'The advisories below back the published vulnerabilities, not these notes.') && !str_contains($page, 'no reference link is recorded'), "Page with an advisory doesn't say that it has no link");
    $counts = dataset_info(['all' => ['a.b' => ['vulnerabilities' => [$flaw], 'label_source' => 'Phone'] + $unsafe], 'categories' => [], 'suggestions' => []], '2026-01-31');
    check([$counts['with_link_only'], $counts['without_source'], $counts['only_name_sourced']] === [1, 0, 0], 'A record with an advisory counts as one with a link');
    check(str_contains($page, 'CVERecord?id=CVE-2024-10576">CVE-2024-10576</a>: Any app can reset the phone.<br>Affected: Version 13.<br>Fixed: no fixed version is named. <a href="https://example.org/advisory">'), 'Vulnerability is listed with its affected versions and advisory');
    check(str_contains($page, 'Fixed: Version 14.'), 'Published fix is listed');
    $html = render_package('aosp', array_replace($fixture, ['label' => '<script>alert(1)</script>', 'description' => '<img src="https://example.invalid/pixel">', 'warning' => '<iframe></iframe>']), []);
    check(!str_contains($html, '<script>') && !str_contains($html, '<img ') && !str_contains($html, '<iframe>'), 'Record text cannot inject active HTML or remote images');
    check(str_contains($html, '&lt;script&gt;'), 'Escaped source text remains readable');
    check(html_lines("First\n\nSecond") === 'First<br><br>Second', 'Blank lines cannot split an HTML block during Markdown rendering');
    // Markdown ends an HTML block at a blank line, and mdBook includes a file wherever it reads this.
    $trap = "One\n\n<b>{{#include ../../LICENSE}}";
    $html = render_package('aosp', array_replace($fixture, ['label' => $trap, 'label_source' => $trap, 'description' => $trap, 'warning' => $trap, 'device_results' => [array_replace($result, ['device' => $trap, 'os' => $trap, 'note' => $trap])]]), [], null, null, null,
        array_fill_keys(ADL_TRANSLATED, ['es' => ['name' => $trap, 'direction' => 'ltr', 'text' => $trap, 'outdated' => false]]));
    $html .= render_suggestions('clocks', [['id' => 'org.example.clock', 'label' => $trap, 'repo' => 'https://example.org/', 'reason' => $trap]]) . markdown_label($trap);
    check(!str_contains($html, "\n\n") && !str_contains($html, '{{') && !str_contains($html, '<b>') && substr_count($html, '&#123;&#123;#include') >= 14, 'Recorded text cannot end its block or include a file');
    check(!str_contains(render_package('aosp', $fixture, []), 'Safe to delete'), 'Removal label does not promise safety');
    check(!str_contains(external_link('javascript:alert(1)', 'Reference'), 'href='), 'Executable reference URL is not linked');
    check(str_contains(external_link('https://example.org/?a=1&b=2', 'Reference'), '&amp;'), 'Reference attributes are escaped');
    check(str_contains(render_package('aosp', $fixture, []), 'template=request_change.yml&amp;package=com.example.package"'), 'Package page opens the report form with its own ID');

    $english = ['id' => 'com.example.package', 'label' => 'Radio', 'warning' => 'It breaks calls.', 'description' => 'Handles the modem.', 'removal' => 'unsafe', 'category' => 'aosp'];
    $entry = fn(string $english, string $text): array => ['english' => $english, 'text' => $text];
    $arabic = fn(array $fields, array $file = []): array => ['ar' => $file + ['name' => 'العربية', 'direction' => 'rtl', 'packages' => [['id' => 'com.example.package'] + $fields]]];
    $report = fn(array $translations): array => translation_report($translations, ['com.example.package' => $english]);
    foreach (["\n", "\r", "\v", "\f", "\u{85}", "\u{2028}", "\u{2029}"] as $break) {
        $broken = [$arabic(['label' => $entry('Radio', "Two{$break}lines")]), $arabic(['label' => $entry('Radio', 'Radio')], ['name' => "Two{$break}lines", 'direction' => 'rtl'])];
        foreach ($broken as $file) check(count(array_filter($report($file)['errors'], fn($e) => str_contains($e, 'has an invalid value'))) === 1, 'Line break in a translated name or language name rejected: ' . json_encode($break));
    }
    $page = fn(array $translations): string => render_package('aosp', $english, [], null, null, null, package_translations($translations, ['com.example.package' => $english])['com.example.package'] ?? []);
    $translated = $arabic(['label' => $entry('Radio', 'راديو'), 'warning' => $entry("It breaks calls.\n", 'يعطل المكالمات.')]);
    check($report($translated) === ['errors' => [], 'outdated' => []], 'Translation of the current English text accepted');
    $html = $page($translated);
    check(str_contains($html, '<h2>Recorded warning</h2><div class="translated"><details lang="en" open><summary>English original</summary><div class="package-description">It breaks calls.</div></details><details lang="ar" dir="rtl"><summary>العربية</summary><div class="package-description">يعطل المكالمات.</div></details></div>'), 'Translated warning is shown beside its English original');
    check(str_contains($html, '<h1>Radio</h1>') && str_contains($html, '<bdi lang="ar" dir="rtl">راديو</bdi>'), 'Translated name is shown under the English one');
    check(str_contains($html, '<h2>Recorded notes</h2><div class="package-description">Handles the modem.</div>'), 'Text without a translation stays in English');
    check($page([]) === render_package('aosp', $english, []) && !str_contains($page([]), 'translated'), 'Page without translations is unchanged');
    $old = $arabic(['label' => $entry('Phone', 'هاتف'), 'warning' => $entry('It is harmless.', 'لا ضرر منه.')]);
    check(count($report($old)['outdated']) === 2 && $report($old)['errors'] === [] && str_contains($report($old)['outdated'][1], 'translations/ar.json: the English warning of com.example.package changed'), 'Changed English text is reported');
    check(str_contains($page($old), '<details lang="ar" dir="rtl" data-outdated>') && str_contains($page($old), '(older than the English text)') && str_contains($page($old), 'older than the English name'), 'Page marks an outdated translation');
    foreach (['unlisted package' => [$arabic([], ['packages' => [['id' => 'not.listed']]]), "isn't listed"], 'field the record lacks' => [$arabic(['label' => $entry('x', 'y')]), 'has none'], 'missing English copy' => [$arabic(['label' => ['text' => 'y']]), 'missing `english`'],
        'English file' => [['en-GB' => $arabic([])['ar']], 'other than English'], 'misspelled field' => [$arabic(['warnings' => $entry('x', 'y')]), 'unknown field'], 'repeated package' => [$arabic([], ['packages' => [['id' => 'com.example.package'], ['id' => 'com.example.package']]]), 'twice']] as $case => [$file, $message]) {
        $all = ['com.example.package' => $case === 'field the record lacks' ? array_diff_key($english, ['label' => 1]) : $english];
        check(str_contains(implode("\n", translation_report($file, $all)['errors']), $message), "Translation rejected: $case");
    }
    check($report($arabic(['label' => ['text' => 'y']]))['errors'] === ['translations/ar.json com.example.package `label` is missing `english`'], 'Translation error names the package');
    foreach ([['label' => 'x'], 'com.example.package', ['id' => 5]] as $entryWithoutId) check(str_contains($report($arabic([], ['packages' => [$entryWithoutId]]))['errors'][0] ?? '', 'translations/ar.json `packages` 0'), 'Translation error without a readable ID gives the position');
    check(!str_contains($page($arabic(['warning' => $entry('It breaks calls.', '<script>alert(1)</script>')])), '<script>'), 'Translated text cannot inject active HTML');
    check(count($report($arabic(['label' => $entry('Radio', "Ra\ndio")], ['name' => "Two\nlines"]))['errors']) === 2, 'Line break in a translated name or language name rejected');
    $row = lookup_data(['all' => ['com.example.package' => $english], 'suggestions' => [], 'translations' => $translated], ['com.example.package' => 'com.example.package'])['packages'][0];
    check(str_contains($row[4], 'راديو'), 'Search finds a package by its translated name');

    $fails(['label_source' => 'https://example.org/'], 'no label', 'Label source without a label rejected');
    $fails(['label' => 'Example', 'label_source' => 'ftp://example.org/'], '`label_source`', 'Label source with another kind of link rejected');
    check(str_contains(render_package('aosp', $fixture + ['label' => 'Example', 'label_source' => 'Example Phone (EX-1), Android 16'], []), 'Name shown on Example Phone (EX-1), Android 16.'), 'Page names the phone a label was read on');
    check(str_contains(render_package('aosp', $fixture + ['label' => 'Example', 'label_source' => 'https://play.google.com/store/apps/details?id=com.example.package'], []), 'Name from <a href="https://play.google.com/store/apps/details?id=com.example.package">its store page</a>.'), 'Page links to the page a label was read on');
    $wrong = array_keys(array_filter($data['all'], fn($item) => isset($item['label_source']) && ($item['label'] === $item['id'] || str_contains($item['label_source'], 'play.google.com') && !str_ends_with($item['label_source'], "?id={$item['id']}"))));
    check($wrong === [], "A label with a source is a real name, and a store link is the package's own" . ($wrong ? ': ' . implode(', ', $wrong) : ''));

    $dep = array_replace($fixture, ['dependencies' => ['com.android.systemui', 'not.in.snapshot']]);
    $html = render_package('aosp', $dep, $data['all']);
    check(str_contains($html, 'href="com.android.systemui.html"'), 'Known dependency gets a working local target');
    check(str_contains($html, 'not listed in this snapshot'), 'Unknown dependency is clearly labelled');
    $pair = ['a.one' => ['id' => 'a.one', 'dependencies' => ['b.two']] + $fixture, 'b.two' => ['id' => 'b.two'] + $fixture];
    $page = render_package('aosp', $pair['b.two'], $pair);
    check(str_contains($page, 'Required by') && str_contains($page, 'href="a.one.html"'), 'Dependent is listed even when only the other record names it');
    check(str_contains(render_suggestions('clocks', []), 'No replacement is listed'), 'Empty replacement category is explicit');
    $clock = ['id' => 'org.example.clock', 'label' => 'Clock', 'repo' => 'https://example.org/clock', 'source' => 'fg', 'reason' => 'No <b>timer</b>.'];
    check(str_contains(render_suggestions('clocks', [$clock]), 'Nobody has recorded an availability check.'), 'A suggestion nobody checked says so');
    $page = render_suggestions('clocks', [$clock + ['checked' => '2026-01-31']]);
    check(str_contains($page, 'Availability last checked on 2026-01-31.') && str_contains($page, 'Stores: F-Droid, Google Play.') && str_contains($page, 'No &lt;b&gt;timer'), 'A suggestion shows its check date, stores and limits');
    rejects(fn() => validate_reference([], ['clocks' => [$clock + ['checked' => '31 January']]]), 'A check date in another format is rejected');
    rejects(fn() => validate_reference([], ['clocks' => [$clock + ['checked' => '2026-02-30']]]), 'An impossible check date is rejected');
    $suggested = array_merge(...array_values($data['suggestions']));
    check(array_intersect(array_column($suggested, 'id'), ['com.iven.musicplayergo', 'com.shadow.blackhole', 'com.bnyro.recorder', 'dev.octoshrimpy.quik']) === [], 'Discontinued apps and the ID F-Droid never had are not suggested');
    check(array_filter($suggested, fn($app) => !isset($app['checked'])) === [], 'Every suggestion has an availability check');
    foreach (['clocks', 'contacts', 'dialers', 'launchers', 'music_apps'] as $name) check(count($data['suggestions'][$name]) > 0 && isset($data['suggestions'][$name][0]['reason']), "Records that need a replacement can name one, with its limits: $name");
    check(str_contains(render_package('aosp', array_replace($fixture, ['description' => '']), []), 'No description is recorded'), 'Empty description is explicit');

    $schema = json_decode(file_get_contents("$root/schema/bloatware_list.json"), true, 512, JSON_THROW_ON_ERROR);
    check(!in_array('label', $schema['items']['required'], true), 'Formal schema agrees with optional labels');
    $version = trim(file_get_contents("$root/VERSION"));
    check(preg_match('/^\d+\.\d+\.\d+$/D', $version) === 1, 'Version format');
    check(str_contains(file_get_contents("$root/README.md"), 'version-' . $version . '-'), 'README version matches');
    check(str_contains(file_get_contents("$root/browser/book.toml"), "Android Debloat List v$version"), 'Browser version matches');
    check(str_contains(file_get_contents("$root/CHANGELOG.md"), "Android Debloat List v$version"), 'Changelog version matches');
    check(hash_file('sha256', "$root/LICENSE") === hash_file('sha256', "$root/COPYING"), 'Original AGPL license retained exactly');
    echo "$passed tests passed.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
