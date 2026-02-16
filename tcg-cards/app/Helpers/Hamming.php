<?php

if (!function_exists('hammingHex')) {
    function hammingHex(string $a, string $b): int
    {
        $dist = 0;
        $len = strlen($a);

        for ($i = 0; $i < $len; $i++) {
            $dist += substr_count(
                decbin(hexdec($a[$i]) ^ hexdec($b[$i])),
                '1'
            );
        }

        return $dist;
    }
}
