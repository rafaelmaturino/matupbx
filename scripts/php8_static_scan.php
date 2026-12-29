<?php
/**
 * PHP 8 static-call scanner for SNEP.
 *
 * Finds instance methods that are called statically (fatal on PHP 8) and
 * reports whether the method body uses $this (fixable by adding "static" or
 * requiring a call-site change).
 *
 * Usage: php php8_static_scan.php /path/to/source
 * Output: CSV  class,method,static,uses_this,calls,file,line
 */

$root = isset($argv[1]) ? rtrim($argv[1], '/') : '.';
$methods = array();
$calls = array();

function iter_php_files($root) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
    foreach ($it as $file) {
        $path = (string) $file;
        if (!preg_match('/\.(php|phtml)$/', $path)) continue;
        if (strpos($path, '/lib/Zend/') !== false || strpos($path, '/lib/linfo/') !== false) continue;
        yield $path;
    }
}

foreach (iter_php_files($root) as $path) {
    $tokens = token_get_all(file_get_contents($path));
    $count = count($tokens);
    $class = null;

    for ($i = 0; $i < $count; $i++) {
        $t = $tokens[$i];

        if (is_array($t) && $t[0] === T_CLASS) {
            for ($j = $i + 1; $j < $count; $j++) {
                if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) {
                    $class = $tokens[$j][1];
                    break;
                }
                if ($tokens[$j] === '{') break;
            }
        }

        if (is_array($t) && $t[0] === T_FUNCTION) {
            // function name
            $name = null;
            for ($j = $i + 1; $j < $count; $j++) {
                if ($tokens[$j] === '(') break;
                if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) { $name = $tokens[$j][1]; break; }
            }
            if ($name === null || $class === null) continue;

            // static modifier (look back until previous ; { })
            $static = false;
            for ($j = $i - 1; $j >= 0; $j--) {
                $b = $tokens[$j];
                if (is_array($b) && $b[0] === T_STATIC) { $static = true; break; }
                if ($b === ';' || $b === '}' || $b === '{') break;
            }

            // find body start and matching end
            $k = $i;
            while ($k < $count && $tokens[$k] !== '{' && $tokens[$k] !== ';') $k++;
            if ($k >= $count || $tokens[$k] === ';') continue; // abstract/interface

            $depth = 0;
            $usesThis = false;
            $line = 0;
            for (; $k < $count; $k++) {
                $b = $tokens[$k];
                if ($b === '{') { $depth++; continue; }
                if ($b === '}') { $depth--; if ($depth === 0) break; continue; }
                if (is_array($b) && $b[0] === T_VARIABLE && $b[1] === '$this') $usesThis = true;
                if (is_array($b) && $b[0] === T_FUNCTION) { // nested function/closure
                    // keep scanning; $this inside closure still matters
                }
                if (is_array($b) && $b[0] === T_STRING && $b[1] === $name && $line === 0) {
                    // approximate declaration line
                }
            }

            $methods[$class][$name] = array(
                'static' => $static,
                'this' => $usesThis,
                'file' => $path,
                'line' => 0,
            );
        }
    }
}

// second pass: static call sites
foreach (iter_php_files($root) as $path) {
    $tokens = token_get_all(file_get_contents($path));
    $count = count($tokens);
    for ($i = 0; $i + 2 < $count; $i++) {
        $a = $tokens[$i];
        if (!is_array($a) || $a[0] !== T_STRING) continue;
        if (!is_array($tokens[$i + 1]) || $tokens[$i + 1][0] !== T_DOUBLE_COLON) continue;
        $b = $tokens[$i + 2];
        if (!is_array($b) || $b[0] !== T_STRING) continue;
        $class = $a[1];
        $method = $b[1];
        if (in_array(strtolower($class), array('self', 'parent', 'static'))) continue;
        if (isset($methods[$class][$method])) {
            $key = $class . '::' . $method;
            if (!isset($calls[$key])) $calls[$key] = 0;
            $calls[$key]++;
        }
    }
}

foreach ($methods as $class => $list) {
    foreach ($list as $method => $info) {
        $key = $class . '::' . $method;
        $n = isset($calls[$key]) ? $calls[$key] : 0;
        if ($n > 0 && !$info['static']) {
            printf("%s,%s,%d,%d,%d,%s\n", $class, $method, $info['static'] ? 1 : 0,
                $info['this'] ? 1 : 0, $n, $info['file']);
        }
    }
}
