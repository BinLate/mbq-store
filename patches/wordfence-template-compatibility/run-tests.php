<?php
/**
 * Isolated regression tests for MBQ Store's Wordfence template manager.
 * Run with: php tests/wordfence/run-tests.php
 * No WordPress bootstrap, database, real plugin files, or network access used.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(2);
}

define('ABSPATH', sys_get_temp_dir() . '/mbq-wf-fixture-wp/');
define('WF_TEST_REPO_ROOT', dirname(__DIR__, 2));
$pluginOverride = getenv('MBQ_WF_PLUGIN_DIR');
define('WF_TEST_PLUGIN_DIR', $pluginOverride !== false && $pluginOverride !== ''
    ? rtrim($pluginOverride, '/\\')
    : WF_TEST_REPO_ROOT . '/app/public/wp-content/plugins/mbq-store');

$GLOBALS['wf_test_options'] = [];

function get_option($key, $default = false) {
    return array_key_exists($key, $GLOBALS['wf_test_options']) ? $GLOBALS['wf_test_options'][$key] : $default;
}
function update_option($key, $value, $autoload = null) {
    $GLOBALS['wf_test_options'][$key] = $value;
    return true;
}
function delete_option($key) {
    unset($GLOBALS['wf_test_options'][$key]);
    return true;
}
function wp_parse_args($args, $defaults = []) {
    return array_merge($defaults, is_array($args) ? $args : []);
}
function sanitize_text_field($value) {
    return trim(strip_tags((string) $value));
}
function sanitize_textarea_field($value) {
    return trim(strip_tags((string) $value));
}
function sanitize_hex_color($value) {
    return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : null;
}
function wp_json_encode($value, $flags = 0) {
    return json_encode($value, $flags);
}
function esc_attr($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_url($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_attr__($value, $domain = null) { return esc_attr($value); }
function esc_url_raw($value, $protocols = null) { return (string) $value; }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function get_file_data($file, $headers, $context = '') {
    $contents = file_get_contents($file);
    $result = [];
    foreach ($headers as $key => $header) {
        preg_match('/^[ \t\/*#@]*' . preg_quote($header, '/') . ':[ \t]*(.*)$/mi', $contents, $match);
        $result[$key] = trim($match[1] ?? '');
    }
    if (isset($GLOBALS['wf_test_next_version'])) {
        $result['Version'] = $GLOBALS['wf_test_next_version'];
        unset($GLOBALS['wf_test_next_version']);
    }
    return $result;
}

require WF_TEST_PLUGIN_DIR . '/includes/class-mbq-wordfence-design.php';
require WF_TEST_PLUGIN_DIR . '/includes/class-mbq-wordfence-override-engine.php';

$assertions = 0;
function check($condition, $message) {
    global $assertions;
    ++$assertions;
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function remove_tree($path) {
    if (!is_dir($path)) return;
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($path);
}

function fixture($version) {
	static $root = null;
	if ($root === null) $root = sys_get_temp_dir() . '/mbq-wf-' . bin2hex(random_bytes(8));
    $pluginDir = $root . '/plugins';
    $wfDir = $pluginDir . '/wordfence/lib';
    $storeDir = $pluginDir . '/mbq-store';
    $contentDir = $root . '/content';
	foreach ([$wfDir, $storeDir . '/templates/wordfence-original', $storeDir . '/assets/css', $contentDir] as $dir) {
		if (!is_dir($dir)) mkdir($dir, 0777, true);
    }

    $realStore = WF_TEST_PLUGIN_DIR;
	foreach (['wf503.php', 'wfLockedOut.php'] as $name) {
        $source = $realStore . '/templates/wordfence-original/' . $name;
		copy($source, $storeDir . '/templates/wordfence-original/' . $name);
		copy($source, $wfDir . '/' . $name);
    }
	if (!is_file($storeDir . '/templates/wordfence-block.html')) copy($realStore . '/templates/wordfence-block.html', $storeDir . '/templates/wordfence-block.html');
	if (!is_file($storeDir . '/assets/css/mbq-wordfence.css')) copy($realStore . '/assets/css/mbq-wordfence.css', $storeDir . '/assets/css/mbq-wordfence.css');
    file_put_contents($pluginDir . '/wordfence/wordfence.php', "<?php\n/*\nPlugin Name: Wordfence Security\nVersion: {$version}\n*/\n");

    if (!defined('WP_PLUGIN_DIR')) define('WP_PLUGIN_DIR', $pluginDir);
    if (!defined('MBQ_STORE_DIR')) define('MBQ_STORE_DIR', $storeDir . '/');
    if (!defined('WP_CONTENT_DIR')) define('WP_CONTENT_DIR', $contentDir);

    $GLOBALS['wf_test_options'] = [];
    return ['root' => $root, 'plugin_dir' => $pluginDir, 'wf_dir' => $wfDir, 'content_dir' => $contentDir];
}

function assert_originals_and_unlock_flow($fixture) {
    $sourceDir = WF_TEST_PLUGIN_DIR . '/templates/wordfence-original';
    foreach (['wf503.php', 'wfLockedOut.php'] as $name) {
        $original = file_get_contents($sourceDir . '/' . $name);
        $deployed = file_get_contents($fixture['wf_dir'] . '/' . $name);
        check($original === $deployed, $name . ' did not restore byte-for-byte');
        check(token_get_all($original) === token_get_all($deployed), $name . ' PHP tokens changed');
    }
    $unlock = file_get_contents(WF_TEST_REPO_ROOT . '/app/public/wp-content/plugins/wordfence/lib/wfUnlockMsg.php');
    check(strpos($unlock, "wp_create_nonce('wf-form')") !== false, 'native unlock nonce missing');
    check(strpos($unlock, '?_wfsf=unlockEmail') !== false, 'native unlock endpoint missing');
    foreach (['wf503.php', 'wfLockedOut.php'] as $name) {
        $original = file_get_contents($sourceDir . '/' . $name);
        check(strpos($original, "require(dirname(__FILE__) . '/wfUnlockMsg.php');") !== false, $name . ' no longer includes native unlock form');
    }
}

try {
    foreach (['9.1.1', '9.2.1'] as $version) {
        $fixture = fixture($version);
        $originalHashes = [];
        foreach (['wf503' => 'wf503.php', 'locked_out' => 'wfLockedOut.php'] as $id => $name) {
            $originalHashes[$id] = hash_file('sha256', $fixture['wf_dir'] . '/' . $name);
        }

        $before = MBQ_Wordfence_Override_Engine::inspect();
        check(!empty($before['compatible']), "{$version}: original templates should be compatible");
        check($before['state'] === 'original', "{$version}: expected original state");

        $applied = MBQ_Wordfence_Override_Engine::apply();
        check(!empty($applied['managed']), "{$version}: both templates should apply: " . ($applied['message'] ?? 'no message'));
        foreach (['wf503' => 'mbq_wordfence_override_receipt', 'locked_out' => 'mbq_wordfence_locked_out_override_receipt'] as $id => $receiptKey) {
            $receipt = get_option($receiptKey, []);
            check(($receipt['version'] ?? null) === $version, "{$version}: {$id} receipt must store actual version");
            check(($applied['templates'][$id]['state'] ?? null) === 'applied', "{$version}: {$id} should be applied");
        }

        $reapplied = MBQ_Wordfence_Override_Engine::apply();
        check(!empty($reapplied['managed']), "{$version}: reapply should be idempotent");
        $restored = MBQ_Wordfence_Override_Engine::restore();
        check(!empty($restored['ok']), "{$version}: restore should succeed");
        foreach ($originalHashes as $id => $hash) {
            $filename = $id === 'locked_out' ? 'wfLockedOut.php' : 'wf503.php';
            check(hash_file('sha256', $fixture['wf_dir'] . '/' . $filename) === $hash, "{$version}: {$id} restored hash differs");
        }
        check(get_option('mbq_wordfence_override_receipt', null) === null, "{$version}: wf503 receipt was not cleared");
        check(get_option('mbq_wordfence_locked_out_override_receipt', null) === null, "{$version}: locked-out receipt was not cleared");

        $appliedAgain = MBQ_Wordfence_Override_Engine::apply();
        check(!empty($appliedAgain['managed']), "{$version}: second apply should succeed");
        check(MBQ_Wordfence_Override_Engine::begin_update(true), "{$version}: restore-before-update should succeed");
        check(hash_file('sha256', $fixture['wf_dir'] . '/wf503.php') === $originalHashes['wf503'], "{$version}: update hook did not restore wf503");
        check(hash_file('sha256', $fixture['wf_dir'] . '/wfLockedOut.php') === $originalHashes['locked_out'], "{$version}: update hook did not restore locked_out");
        check(MBQ_Wordfence_Override_Engine::end_update(), "{$version}: update lock did not release");
        assert_originals_and_unlock_flow($fixture);
        fwrite(STDOUT, "PASS {$version}: inspect/apply/reapply/restore/update-restore/native unlock\n");
    }

    $fixture = fixture('9.2.1');
    $target = $fixture['wf_dir'] . '/wf503.php';
    $original = file_get_contents($target);
    $untrusted = $original . "\n// local modification\n";
    file_put_contents($target, $untrusted);
    $beforeHash = hash_file('sha256', $target);
    $status = MBQ_Wordfence_Override_Engine::inspect();
    check(($status['templates']['wf503']['state'] ?? null) === 'modified', 'modified native target must be detected');
    check(empty(MBQ_Wordfence_Override_Engine::apply()['managed']), 'modified target must not be overwritten');
    check(hash_file('sha256', $target) === $beforeHash, 'modified target bytes changed after rejected apply');
    fwrite(STDOUT, "PASS modified target fails closed\n");

    $fixture = fixture('9.8.0');
    $target = $fixture['wf_dir'] . '/wf503.php';
    $status = MBQ_Wordfence_Override_Engine::inspect();
    check(!empty($status['compatible']), 'unknown version with verified native templates must be compatible');
    check(($status['state'] ?? null) === 'original', 'future version with verified native templates must remain original');
    check(!empty(MBQ_Wordfence_Override_Engine::apply()['managed']), 'future version with verified native templates must apply');
    foreach (['mbq_wordfence_override_receipt', 'mbq_wordfence_locked_out_override_receipt'] as $key) {
        check((get_option($key)['version'] ?? null) === '9.8.0', 'receipt must store actual future version');
    }
    fwrite(STDOUT, "PASS future version accepted when native hashes match\n");

    $fixture = fixture('9.8.0');
    $target = $fixture['wf_dir'] . '/wf503.php';
    file_put_contents($target, file_get_contents($target) . "\n// upstream changed\n");
    $beforeHash = hash_file('sha256', $target);
    $status = MBQ_Wordfence_Override_Engine::inspect();
    check(($status['templates']['wf503']['state'] ?? null) === 'modified', 'changed native template must be detected as modified');
    check(empty(MBQ_Wordfence_Override_Engine::apply()['managed']), 'changed native template must not apply');
    check(hash_file('sha256', $target) === $beforeHash, 'changed native template bytes must remain untouched');
    fwrite(STDOUT, "PASS changed future template fails closed\n");

    $fixture = fixture('9.2.1');
    $target = $fixture['wf_dir'] . '/wf503.php';
    $nativeHash = hash_file('sha256', $target);
    check(!empty(MBQ_Wordfence_Override_Engine::apply()['managed']), 'initial verified apply should succeed');
    file_put_contents($fixture['plugin_dir'] . '/wordfence/wordfence.php', "<?php\n/*\nPlugin Name: Wordfence Security\nVersion: 9.3.0\n*/\n");
    $receipt = get_option('mbq_wordfence_override_receipt', []);
    check(($receipt['version'] ?? null) === '9.2.1', 'initial receipt must retain the version actually installed when applied');
    check(($receipt['native_hash'] ?? null) === $nativeHash, 'receipt native hash must bind to the verified native template');
    check(($receipt['patched_hash'] ?? null) === hash_file('sha256', $target), 'receipt patched hash must bind to the managed template');
    check(($receipt['state'] ?? null) === 'applied', 'receipt should represent currently managed template');
    $status = MBQ_Wordfence_Override_Engine::inspect();
    check(($status['templates']['wf503']['state'] ?? null) === 'applied', 'verified cross-version receipt should remain managed after an identical template update');
    $applied = MBQ_Wordfence_Override_Engine::apply();
    check(!empty($applied['managed']), 'valid cross-version managed receipt should be safely reapplied');
    check((get_option('mbq_wordfence_override_receipt')['version'] ?? null) === '9.3.0', 'reapply should refresh receipt with actual version');
    $status = MBQ_Wordfence_Override_Engine::inspect();
    check(($status['templates']['wf503']['state'] ?? null) === 'applied', 'verified cross-version receipt should remain managed');
    $restore = MBQ_Wordfence_Override_Engine::restore();
    check(!empty($restore['ok']), 'valid cross-version receipt should permit safe restore');
    check(hash_file('sha256', $target) === $nativeHash, 'cross-version restore did not return native bytes');
    fwrite(STDOUT, "PASS verified cross-version receipt remains recoverable\n");

    $fixture = fixture('9.2.1');
    $targetsBefore = [
        'wf503' => hash_file('sha256', $fixture['wf_dir'] . '/wf503.php'),
        'locked_out' => hash_file('sha256', $fixture['wf_dir'] . '/wfLockedOut.php'),
    ];
    file_put_contents($fixture['wf_dir'] . '/wfLockedOut.php', file_get_contents($fixture['wf_dir'] . '/wfLockedOut.php') . "\n// local change\n");
    $changedLockedOutHash = hash_file('sha256', $fixture['wf_dir'] . '/wfLockedOut.php');
    $result = MBQ_Wordfence_Override_Engine::apply();
    check(empty($result['managed']), 'modified locked-out target must abort the two-template apply');
    check(hash_file('sha256', $fixture['wf_dir'] . '/wf503.php') === $targetsBefore['wf503'], 'wf503 changed despite locked-out preflight failure');
    check(hash_file('sha256', $fixture['wf_dir'] . '/wfLockedOut.php') === $changedLockedOutHash, 'locked-out target changed after preflight refusal');
    fwrite(STDOUT, "PASS locked-out preflight prevents partial apply\n");

    $fixture = fixture('9.2.1');
    $source = $fixture['root'] . '/plugins/mbq-store/templates/wordfence-original/wf503.php';
    file_put_contents($source, file_get_contents($source) . "\n// tampered bundled source\n");
    $before503 = hash_file('sha256', $fixture['wf_dir'] . '/wf503.php');
    $beforeLocked = hash_file('sha256', $fixture['wf_dir'] . '/wfLockedOut.php');
    $status = MBQ_Wordfence_Override_Engine::inspect();
    check(($status['templates']['wf503']['state'] ?? null) === 'source_mismatch', 'tampered bundled source must be rejected');
    check(empty(MBQ_Wordfence_Override_Engine::apply()['managed']), 'apply must refuse a tampered bundled source');
    check(hash_file('sha256', $fixture['wf_dir'] . '/wf503.php') === $before503, 'source mismatch changed wf503 target');
    check(hash_file('sha256', $fixture['wf_dir'] . '/wfLockedOut.php') === $beforeLocked, 'source mismatch changed locked-out target');
    fwrite(STDOUT, "PASS tampered bundled source fails closed\n");

    $fixture = fixture('9.2.1');
    check(!empty(MBQ_Wordfence_Override_Engine::apply()['managed']), 'apply for receipt corruption test should succeed');
    $target = $fixture['wf_dir'] . '/wf503.php';
    $beforeHash = hash_file('sha256', $target);
    $receipt = get_option('mbq_wordfence_override_receipt');
    $receipt['patched_hash'] = str_repeat('0', 64);
    update_option('mbq_wordfence_override_receipt', $receipt);
    check(empty(MBQ_Wordfence_Override_Engine::restore()['ok']), 'corrupt receipt hash must refuse restore');
    check(hash_file('sha256', $target) === $beforeHash, 'restore with corrupt receipt changed the target');
    fwrite(STDOUT, "PASS corrupt receipt refuses restore\n");

    $fixture = fixture('9.2.1');
    check(!empty(MBQ_Wordfence_Override_Engine::apply()['managed']), 'apply for token forgery test should succeed');
    $target = $fixture['wf_dir'] . '/wf503.php';
    $forged = file_get_contents($target) . "\n<?php echo 'untrusted'; ?>\n";
    file_put_contents($target, $forged);
    $receipt = get_option('mbq_wordfence_override_receipt');
    $receipt['patched_hash'] = hash('sha256', $forged);
    update_option('mbq_wordfence_override_receipt', $receipt);
    $forgedHash = hash_file('sha256', $target);
    check(($status = MBQ_Wordfence_Override_Engine::inspect())['templates']['wf503']['state'] === 'modified', 'receipt hash must not bless changed PHP tokens');
    check(empty(MBQ_Wordfence_Override_Engine::restore()['ok']), 'receipt hash must not authorize restore after PHP token changes');
    check(hash_file('sha256', $target) === $forgedHash, 'token-mismatch restore changed the target');
    fwrite(STDOUT, "PASS forged hash cannot bless changed PHP tokens\n");

    $fixture = fixture('9.2.1');
    check(!empty(MBQ_Wordfence_Override_Engine::apply()['managed']), 'apply for prepared receipt test should succeed');
    $target = $fixture['wf_dir'] . '/wf503.php';
    $receipt = get_option('mbq_wordfence_override_receipt');
    $currentHash = hash_file('sha256', $target);
    $receipt['state'] = 'prepared';
    $receipt['previous_hash'] = $currentHash;
    $receipt['previous_design_hash'] = $receipt['design_hash'];
    $receipt['patched_hash'] = str_repeat('f', 64);
    update_option('mbq_wordfence_override_receipt', $receipt);
    check(($status = MBQ_Wordfence_Override_Engine::inspect())['templates']['wf503']['state'] === 'applied', 'prepared previous_hash should recover current managed template');
    check(!empty(MBQ_Wordfence_Override_Engine::apply()['managed']), 'apply should recover prepared receipt using previous_hash');
    check(($receipt = get_option('mbq_wordfence_override_receipt'))['state'] === 'applied', 'prepared receipt was not finalized after recovery');
    check(!empty(MBQ_Wordfence_Override_Engine::restore()['ok']), 'recovered prepared receipt should remain restorable');
    fwrite(STDOUT, "PASS prepared receipt previous_hash recovery\n");

    $fixture = fixture('9.2.1');
    $target = $fixture['wf_dir'] . '/wf503.php';
    $nativeHash = hash_file('sha256', $target);
    check(!empty(MBQ_Wordfence_Override_Engine::apply()['managed']), 'initial apply for cross-version restore should succeed');
    file_put_contents($fixture['plugin_dir'] . '/wordfence/wordfence.php', "<?php\n/*\nPlugin Name: Wordfence Security\nVersion: 9.4.0\n*/\n");
    check(!empty(MBQ_Wordfence_Override_Engine::restore()['ok']), 'cross-version restore must work without first reapplying');
    check(hash_file('sha256', $target) === $nativeHash, 'direct cross-version restore did not restore native template');
    fwrite(STDOUT, "PASS direct cross-version restore\n");

    $fixture = fixture('9.2.1');
    $target = $fixture['wf_dir'] . '/wf503.php';
    $beforeHash = hash_file('sha256', $target);
    $pathsMethod = new ReflectionMethod('MBQ_Wordfence_Override_Engine', 'paths');
    $pathsMethod->setAccessible(true);
    $paths = $pathsMethod->invoke(null, 'wf503');
    $atomic = new ReflectionMethod('MBQ_Wordfence_Override_Engine', 'atomic_replace');
    $atomic->setAccessible(true);
    $GLOBALS['wf_test_next_version'] = '9.2.2';
    $write = $atomic->invoke(null, $paths, 'replacement', $beforeHash, '9.2.1');
    check(empty($write['ok']), 'version drift during atomic replace must refuse write');
    check(hash_file('sha256', $target) === $beforeHash, 'version drift changed the native target');
    fwrite(STDOUT, "PASS atomic replace refuses version drift\n");

    fwrite(STDOUT, "Assertions: {$assertions}\nALL WORDfENCE FIXTURE TESTS PASSED\n");
    remove_tree($fixture['root']);
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . "\n");
    exit(1);
}
