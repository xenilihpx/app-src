<?php
/**
 * Helper for the shipping-translation-checker agent (src/.claude/agents/shipping-translation-checker.md).
 * Lives in the src submodule at src/.claude/scripts/ and finds the shipping folder relative to itself
 * (<src>/shipping), so it works from any working directory: the main repo root
 * (php src/.claude/scripts/shipping-translations.php ...) or the src repo root
 * (php .claude/scripts/shipping-translations.php ...).
 *
 *   php <this script> check [cc ...] [--lang=de,ja] [--out=file.json]
 *       Lists every key shipping/shipping-address-<cc>.php uses that is missing (or empty) in
 *       shipping/localize/<lang>/checkout-shipping.json, plus every key of
 *       localize/en/checkout.json missing from localize/<lang>/checkout.json.
 *       No cc = all partials. Prints JSON (or writes it to --out).
 *
 *   php <this script> apply <translations.json>
 *       Adds translations: a JSON list of {"lang", "file", "key", "value"}.
 *       Never overwrites an existing non-empty value. New keys are appended at the end and
 *       files are written exactly like JsonCollector writes them (json_encode PRETTY_PRINT).
 */

const SOURCE_LANG = 'en';
$shippingDir = dirname(__DIR__, 2) . '/shipping'; // <src>/.claude/scripts -> <src>/shipping
if (!is_dir("$shippingDir/localize")) {
    fwrite(STDERR, "Shipping folder not found at $shippingDir\n");
    exit(1);
}
$localizeDir = "$shippingDir/localize";

function readJson(string $file): ?array {
    if (!is_file($file)) return null;
    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) ? $data : null;
}

function writeJson(string $file, array $data): void {
    if (!is_dir(dirname($file))) mkdir(dirname($file), 0755, true);
    $json = json_encode($data, JSON_PRETTY_PRINT);
    // Keep the file's existing line endings (CRLF/LF) and trailing newline so the diff only shows new keys.
    $original = is_file($file) ? (string) file_get_contents($file) : '';
    if ($json !== false && str_contains($original, "\r\n")) $json = str_replace("\n", "\r\n", $json);
    if ($json !== false && preg_match('/\R$/', $original, $m)) $json .= $m[0];
    if ($json === false || file_put_contents($file, $json, LOCK_EX) === false) {
        fwrite(STDERR, "Failed to write $file\n");
        exit(1);
    }
}

function isFilled(array $data, string $key): bool {
    return isset($data[$key]) && is_string($data[$key]) && trim($data[$key]) !== '';
}

function unquote(string $literal, string $quote): string {
    if ($quote === "'") return strtr($literal, ["\\'" => "'", '\\\\' => '\\']);
    return strtr($literal, ['\\"' => '"', '\\\\' => '\\', '\\$' => '$', '\\n' => "\n", '\\t' => "\t"]);
}

/**
 * Keys used by a partial: ->translate("key", "text") and ->translate("prefix_".$var, "text"),
 * with $var resolved from a plain string assignment in the same file ($country="at";).
 * Returns [keys => [key => English text], unresolved => [snippets the agent must read by hand]].
 */
function partialKeys(string $file): array {
    $source = (string) file_get_contents($file);

    $vars = [];
    if (preg_match_all('/\$(\w+)\s*=\s*("|\')([^"\'\\\\]*)\2\s*;/', $source, $m, PREG_SET_ORDER)) {
        foreach ($m as $match) $vars[$match[1]] ??= $match[3];
    }

    $re = <<<'RE'
/->translate\(\s*("|')((?:\\.|(?!\1)[^\\])*)\1(?:\s*\.\s*\$(\w+))?\s*,\s*("|')((?:\\.|(?!\4)[^\\])*)\4\s*[,)]/s
RE;
    $keys = [];
    $matchedOffsets = [];
    if (preg_match_all($re, $source, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($m as $match) {
            $key = unquote($match[2][0], $match[1][0]);
            if (!empty($match[3][0])) {
                if (!isset($vars[$match[3][0]])) continue;
                $key .= $vars[$match[3][0]];
            }
            $matchedOffsets[$match[0][1]] = true;
            $text = trim(unquote($match[5][0], $match[4][0]));
            if ($key !== '' && $text !== '' && !isset($keys[$key])) $keys[$key] = $text;
        }
    }

    // translate( calls the pattern couldn't read (dynamic key or non-literal text).
    $unresolved = [];
    if (preg_match_all('/->translate\(/', $source, $all, PREG_OFFSET_CAPTURE)) {
        foreach ($all[0] as [$text, $offset]) {
            if (!isset($matchedOffsets[$offset])) {
                $line = substr_count($source, "\n", 0, $offset) + 1;
                $unresolved[] = ['line' => $line, 'code' => trim(substr($source, $offset, 160))];
            }
        }
    }
    return ['keys' => $keys, 'unresolved' => $unresolved];
}

function languages(string $localizeDir, ?array $only): array {
    $langs = [];
    foreach (scandir($localizeDir) ?: [] as $entry) {
        if ($entry[0] !== '.' && is_dir("$localizeDir/$entry")) $langs[] = $entry;
    }
    if ($only) $langs = array_values(array_intersect($langs, $only));
    usort($langs, fn($a, $b) => ($b === SOURCE_LANG) <=> ($a === SOURCE_LANG) ?: strcmp($a, $b));
    return $langs;
}

$args = array_slice($argv, 1);
$command = array_shift($args);

if ($command === 'check') {
    $countries = [];
    $onlyLangs = null;
    $out = null;
    foreach ($args as $arg) {
        if (str_starts_with($arg, '--lang=')) $onlyLangs = array_filter(explode(',', substr($arg, 7)));
        elseif (str_starts_with($arg, '--out=')) $out = substr($arg, 6);
        else $countries[] = strtolower(preg_replace('/^shipping-address-|\.php$/', '', basename($arg)));
    }
    $partials = $countries
        ? array_map(fn($cc) => "$shippingDir/shipping-address-$cc.php", $countries)
        : glob("$shippingDir/shipping-address-*.php");

    $langs = languages($localizeDir, $onlyLangs);
    $enShipping = readJson("$localizeDir/" . SOURCE_LANG . "/checkout-shipping.json") ?? [];
    $enCheckout = array_filter(readJson("$localizeDir/" . SOURCE_LANG . "/checkout.json") ?? [], fn($v) => is_string($v) && trim($v) !== '');

    // key => English source (en json value wins over the literal in the partial)
    $shippingKeys = [];
    $keyPartials = [];
    $unresolved = [];
    foreach ($partials as $partial) {
        if (!is_file($partial)) {
            fwrite(STDERR, "Not found: $partial\n");
            exit(1);
        }
        $found = partialKeys($partial);
        foreach ($found['keys'] as $key => $text) {
            $shippingKeys[$key] ??= isFilled($enShipping, $key) ? $enShipping[$key] : $text;
            $keyPartials[$key][] = basename($partial);
        }
        foreach ($found['unresolved'] as $u) $unresolved[] = ['partial' => basename($partial)] + $u;
    }

    $missing = [];
    foreach ($langs as $lang) {
        $files = [
            'checkout-shipping.json' => $shippingKeys,
            'checkout.json' => $enCheckout,
        ];
        foreach ($files as $file => $sources) {
            $data = readJson("$localizeDir/$lang/$file");
            if ($data === null && is_file("$localizeDir/$lang/$file")) {
                $missing[] = ['lang' => $lang, 'file' => $file, 'error' => 'invalid JSON - fix by hand'];
                continue;
            }
            foreach ($sources as $key => $en) {
                if (!isFilled($data ?? [], $key)) {
                    $missing[] = ['lang' => $lang, 'file' => $file, 'key' => $key, 'en' => $en]
                        + ($file === 'checkout-shipping.json' ? ['partial' => implode(',', array_unique($keyPartials[$key]))] : []);
                }
            }
        }
    }

    $perLang = [];
    foreach ($missing as $item) $perLang[$item['lang']] = ($perLang[$item['lang']] ?? 0) + 1;
    $result = [
        'partials' => array_map('basename', $partials),
        'languages' => $langs,
        'keysChecked' => ['checkout-shipping.json' => count($shippingKeys), 'checkout.json' => count($enCheckout)],
        'missingCount' => count($missing),
        'missingPerLanguage' => $perLang,
        'unresolvedTranslateCalls' => $unresolved,
        'missing' => $missing,
    ];
    $json = json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($out) {
        file_put_contents($out, $json);
        echo "missing: {$result['missingCount']} (written to $out)\n";
        echo json_encode($perLang) . "\n";
    } else {
        echo $json . "\n";
    }
    exit(0);
}

if ($command === 'apply') {
    $input = $args[0] ?? '';
    $items = is_file($input) ? json_decode((string) file_get_contents($input), true) : null;
    if (!is_array($items)) {
        fwrite(STDERR, "Usage: apply <translations.json>  (a JSON list of {lang, file, key, value})\n");
        exit(1);
    }
    $allowedFiles = ['checkout-shipping.json', 'checkout.json'];
    $langs = languages($localizeDir, null);
    $pending = [];
    $skipped = [];
    foreach ($items as $i => $item) {
        $lang = $item['lang'] ?? '';
        $file = $item['file'] ?? '';
        $key = $item['key'] ?? '';
        $value = $item['value'] ?? null;
        if (!in_array($lang, $langs, true) || !in_array($file, $allowedFiles, true) || $key === '' || !is_string($value) || trim($value) === '') {
            $skipped[] = "#$i invalid entry: " . json_encode($item, JSON_UNESCAPED_UNICODE);
            continue;
        }
        $pending["$localizeDir/$lang/$file"][$key] = $value;
    }

    $added = 0;
    foreach ($pending as $path => $values) {
        $data = readJson($path);
        if ($data === null && is_file($path)) {
            $skipped[] = "$path is invalid JSON - not touched";
            continue;
        }
        $data ??= [];
        $changed = false;
        foreach ($values as $key => $value) {
            if (isFilled($data, $key)) {
                $skipped[] = "$path: $key already translated - kept existing value";
                continue;
            }
            $data[$key] = $value;
            $changed = true;
            $added++;
        }
        if ($changed) writeJson($path, $data);
    }
    echo "added: $added, files: " . count($pending) . ", skipped: " . count($skipped) . "\n";
    foreach ($skipped as $s) echo "  skipped $s\n";
    exit(0);
}

$self = $argv[0];
fwrite(STDERR, "Usage:\n  php $self check [cc ...] [--lang=de,ja] [--out=file.json]\n  php $self apply <translations.json>\n");
exit(1);
