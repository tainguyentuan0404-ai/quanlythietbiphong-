<?php

namespace App\Support;

use InvalidArgumentException;

final class QrCodeSvg
{
    private const BLOCKS = [
        1 => [1, 16, 10],
        2 => [1, 28, 16],
        3 => [1, 44, 26],
        4 => [2, 32, 18],
        5 => [2, 43, 24],
        6 => [4, 27, 16],
    ];

    public static function render(string $payload, int $size = 136, string $label = ''): ?string
    {
        try {
            $matrix = self::matrix($payload);
        } catch (InvalidArgumentException) {
            return null;
        }
        $count = count($matrix);
        $box = $count + 8;
        $path = '';
        foreach ($matrix as $y => $row) {
            foreach ($row as $x => $dark) {
                if ($dark) {
                    $path .= 'M'.($x + 4).' '.($y + 4).'h1v1h-1z';
                }
            }
        }
        $label = $label !== '' ? $label : 'Mã QR '.$payload;

        return '<svg xmlns="http://www.w3.org/2000/svg" class="qr-svg" width="'.$size.'" height="'.$size.'" viewBox="0 0 '.$box.' '.$box.'" role="img" aria-label="'.e($label).'" shape-rendering="crispEdges">'
            .'<rect width="'.$box.'" height="'.$box.'" fill="#fff"/><path fill="#000" d="'.$path.'"/></svg>';
    }

    public static function matrix(string $payload): array
    {
        $bytes = array_values(unpack('C*', $payload) ?: []);
        $version = null;
        foreach (self::BLOCKS as $candidate => [$blocks, $dataPerBlock]) {
            if (count($bytes) * 8 + 12 <= $blocks * $dataPerBlock * 8) {
                $version = $candidate;
                break;
            }
        }
        if ($version === null || $bytes === []) {
            throw new InvalidArgumentException('Nội dung mã QR rỗng hoặc quá dài.');
        }

        $codewords = self::codewords($bytes, $version);
        $size = $version * 4 + 17;
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $function = $modules;
        self::drawFunctionPatterns($modules, $function, $version);
        self::drawCodewords($modules, $function, $codewords);

        $best = null;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $modules;
            self::applyMask($candidate, $function, $mask);
            self::drawFormatBits($candidate, $mask);
            $penalty = self::penalty($candidate);
            if ($penalty < $bestPenalty) {
                $best = $candidate;
                $bestPenalty = $penalty;
            }
        }

        return $best;
    }

    private static function codewords(array $bytes, int $version): array
    {
        [$blockCount, $dataPerBlock, $ecPerBlock] = self::BLOCKS[$version];
        $capacity = $blockCount * $dataPerBlock;
        $bits = [];
        $push = function (int $value, int $length) use (&$bits) {
            for ($i = $length - 1; $i >= 0; $i--) {
                $bits[] = ($value >> $i) & 1;
            }
        };
        $push(0b0100, 4);
        $push(count($bytes), 8);
        foreach ($bytes as $byte) {
            $push($byte, 8);
        }
        $push(0, min(4, $capacity * 8 - count($bits)));
        $push(0, (8 - count($bits) % 8) % 8);
        $data = [];
        foreach (array_chunk($bits, 8) as $chunk) {
            $data[] = (int) bindec(implode('', $chunk));
        }
        for ($pad = 0xEC; count($data) < $capacity; $pad ^= 0xEC ^ 0x11) {
            $data[] = $pad;
        }

        $divisor = self::rsDivisor($ecPerBlock);
        $dataBlocks = array_chunk($data, $dataPerBlock);
        $ecBlocks = array_map(fn ($block) => self::rsRemainder($block, $divisor), $dataBlocks);
        $result = [];
        for ($i = 0; $i < $dataPerBlock; $i++) {
            foreach ($dataBlocks as $block) {
                $result[] = $block[$i];
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($ecBlocks as $block) {
                $result[] = $block[$i];
            }
        }

        return $result;
    }

    private static function drawFunctionPatterns(array &$modules, array &$function, int $version): void
    {
        $size = count($modules);
        $set = function (int $x, int $y, bool $dark) use (&$modules, &$function) {
            $modules[$y][$x] = $dark;
            $function[$y][$x] = true;
        };
        for ($i = 0; $i < $size; $i++) {
            $set(6, $i, $i % 2 === 0);
            $set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$size - 4, 3], [3, $size - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $size && $y >= 0 && $y < $size) {
                        $distance = max(abs($dx), abs($dy));
                        $set($x, $y, $distance !== 2 && $distance !== 4);
                    }
                }
            }
        }
        if ($version > 1) {
            $center = $size - 7;
            for ($dy = -2; $dy <= 2; $dy++) {
                for ($dx = -2; $dx <= 2; $dx++) {
                    $set($center + $dx, $center + $dy, max(abs($dx), abs($dy)) !== 1);
                }
            }
        }
        for ($i = 0; $i < 9; $i++) {
            $function[8][$i] = true;
            $function[$i][8] = true;
        }
        for ($i = 0; $i < 8; $i++) {
            $function[8][$size - 1 - $i] = true;
            $function[$size - 1 - $i][8] = true;
        }
        $set(8, $size - 8, true);
    }

    private static function drawCodewords(array &$modules, array $function, array $codewords): void
    {
        $size = count($modules);
        $total = count($codewords) * 8;
        $i = 0;
        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $y = (($right + 1) & 2) === 0 ? $size - 1 - $vert : $vert;
                    if (!$function[$y][$x] && $i < $total) {
                        $modules[$y][$x] = (($codewords[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private static function applyMask(array &$modules, array $function, int $mask): void
    {
        $size = count($modules);
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($function[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    default => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
                };
                if ($invert) {
                    $modules[$y][$x] = !$modules[$y][$x];
                }
            }
        }
    }

    private static function drawFormatBits(array &$modules, int $mask): void
    {
        $size = count($modules);
        $data = $mask;
        $remainder = $data;
        for ($i = 0; $i < 10; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 9) * 0x537);
        }
        $bits = (($data << 10) | $remainder) ^ 0x5412;
        $bit = fn (int $i) => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $modules[$i][8] = $bit($i);
        }
        $modules[7][8] = $bit(6);
        $modules[8][8] = $bit(7);
        $modules[8][7] = $bit(8);
        for ($i = 9; $i < 15; $i++) {
            $modules[8][14 - $i] = $bit($i);
        }
        for ($i = 0; $i < 8; $i++) {
            $modules[8][$size - 1 - $i] = $bit($i);
        }
        for ($i = 8; $i < 15; $i++) {
            $modules[$size - 15 + $i][8] = $bit($i);
        }
        $modules[$size - 8][8] = true;
    }

    private static function penalty(array $modules): int
    {
        $size = count($modules);
        $penalty = 0;
        $dark = 0;
        $lines = [];
        for ($i = 0; $i < $size; $i++) {
            $lines[] = $modules[$i];
            $lines[] = array_column($modules, $i);
        }
        foreach ($lines as $line) {
            $run = 1;
            for ($i = 1; $i <= $size; $i++) {
                if ($i < $size && $line[$i] === $line[$i - 1]) {
                    $run++;
                    continue;
                }
                if ($run >= 5) {
                    $penalty += $run - 2;
                }
                $run = 1;
            }
            $text = implode('', array_map(fn ($cell) => $cell ? '1' : '0', $line));
            $penalty += 40 * (substr_count($text, '10111010000') + substr_count($text, '00001011101'));
        }
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $dark += $modules[$y][$x] ? 1 : 0;
                if ($x < $size - 1 && $y < $size - 1
                    && $modules[$y][$x] === $modules[$y][$x + 1]
                    && $modules[$y][$x] === $modules[$y + 1][$x]
                    && $modules[$y][$x] === $modules[$y + 1][$x + 1]) {
                    $penalty += 3;
                }
            }
        }
        $total = $size * $size;

        return $penalty + 10 * max(0, (int) ceil(abs($dark * 20 - $total * 10) / $total) - 1);
    }

    private static function rsDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::gfMultiply($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::gfMultiply($root, 0x02);
        }

        return $result;
    }

    private static function rsRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coefficient) {
                $result[$i] ^= self::gfMultiply($coefficient, $factor);
            }
        }

        return $result;
    }

    private static function gfMultiply(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z;
    }
}
