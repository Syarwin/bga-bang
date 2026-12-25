<?php
declare(strict_types=1);

namespace BgaTools\Harness;

/** BGA's `.jsonc` files: JSON with `//` and `/* *\/` comments and trailing commas. */
final class Jsonc
{
    /**
     * `{$dir}/{$name}.jsonc`, else `.json`: BGA accepts either, and a game uses one.
     * `gameinfos` may also be the older `gameinfos.inc.php`, which sets `$gameinfos`.
     */
    public static function game(string $dir, string $name): array
    {
        foreach (['jsonc', 'json'] as $ext) {
            if (is_file("{$dir}/{$name}.{$ext}")) {
                return self::decodeFile("{$dir}/{$name}.{$ext}");
            }
        }
        if (is_file("{$dir}/{$name}.inc.php")) {
            $gameinfos = [];
            require "{$dir}/{$name}.inc.php";

            return $gameinfos;
        }
        throw new \RuntimeException("No {$name}.jsonc, .json or .inc.php in {$dir}");
    }

    public static function decodeFile(string $path): array
    {
        return self::decode(file_get_contents($path) ?: throw new \RuntimeException("Cannot read {$path}"));
    }

    public static function decode(string $text): array
    {
        $out = '';
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $c = $text[$i];
            if ($c === '"') {
                $j = $i + 1;
                while ($j < $len && $text[$j] !== '"') {
                    $j += $text[$j] === '\\' ? 2 : 1;
                }
                $out .= substr($text, $i, $j - $i + 1);
                $i    = $j;
            } elseif ($c === '/' && ($text[$i + 1] ?? '') === '/') {
                while ($i < $len && $text[$i] !== "\n") {
                    $i++;
                }
                $out .= "\n";
            } elseif ($c === '/' && ($text[$i + 1] ?? '') === '*') {
                $end = strpos($text, '*/', $i + 2);
                $i   = $end === false ? $len : $end + 1;
            } else {
                $out .= $c;
            }
        }
        $out = preg_replace('/,(\s*[}\]])/', '$1', $out);

        return json_decode($out, true, flags: JSON_THROW_ON_ERROR);
    }
}
