<?php

// Joins the PNG frames from frames.mjs into one looping animated GIF (GD only, no extra tools).
// Usage: php tools/email-banner/assemble.php <frames-folder> <out.gif> [width=900]
// Each frame is scaled, turned into a 256-colour GIF by GD, then its image block is copied into one file with a
// loop marker (NETSCAPE2.0) and a delay before it. Frame 0 is held longer so the sweep feels calm.

[$script, $dir, $out] = $argv + [null, null, null];
$width = (int) ($argv[3] ?? 900);
if (! $dir || ! $out) {
    fwrite(STDERR, "Usage: php assemble.php <frames-folder> <out.gif> [width]\n");
    exit(1);
}
$files = glob(rtrim($dir, '/\\').'/f*.png') ?: [];
sort($files);
if ($files === []) {
    fwrite(STDERR, "No frames in {$dir}\n");
    exit(1);
}

/** The smallest box [x, y, w, h] where two same-size true-colour images differ (the whole image when there is no previous). */
function changed(?GdImage $prev, GdImage $img): array
{
    $w = imagesx($img);
    $h = imagesy($img);
    if ($prev === null) {
        return [0, 0, $w, $h];
    }
    [$x0, $y0, $x1, $y1] = [$w, $h, -1, -1];
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            if (imagecolorat($prev, $x, $y) !== imagecolorat($img, $x, $y)) {
                [$x0, $y0, $x1, $y1] = [min($x0, $x), min($y0, $y), max($x1, $x), max($y1, $y)];
            }
        }
    }

    return $x1 < 0 ? [0, 0, 1, 1] : [$x0, $y0, $x1 - $x0 + 1, $y1 - $y0 + 1];
}

// Each frame after the first stores only the box that changed (the sweep and the dot), placed over the previous one.
$gifs = [];
$boxes = [];
$prev = null;
foreach ($files as $file) {
    $src = imagecreatefrompng($file);
    $h = (int) round(imagesy($src) * $width / imagesx($src));
    $img = imagescale($src, $width, $h, IMG_BICUBIC);
    $box = changed($prev, $img);
    $part = imagecrop($img, ['x' => $box[0], 'y' => $box[1], 'width' => $box[2], 'height' => $box[3]]);
    // No dithering: the smooth gradient then compresses well (dithered noise changes every frame and triples the size).
    imagetruecolortopalette($part, false, 256);
    ob_start();
    imagegif($part);
    $gifs[] = ob_get_clean();
    $boxes[] = $box;
    $prev = $img;
}
$fullW = $width;
$fullH = imagesy($prev);

/** The parts of one GD GIF: logical screen descriptor, global colour table and the image block. */
function parts(string $gif): array
{
    $flags = ord($gif[10]);
    $tableSize = ($flags & 0x80) ? 3 * (2 ** (($flags & 0x07) + 1)) : 0;
    $screen = substr($gif, 6, 7);
    $table = substr($gif, 13, $tableSize);
    $rest = substr($gif, 13 + $tableSize);
    // Skip any extension blocks GD wrote, keep from the image descriptor (0x2C) up to the trailer.
    $pos = 0;
    while ($rest[$pos] === "\x21") {
        $pos += 2;
        while (($len = ord($rest[$pos])) > 0) {
            $pos += $len + 1;
        }
        $pos++;
    }

    return [$screen, $table, $flags, substr($rest, $pos, -1)];
}

// No global table: each frame brings its own local table, so every frame keeps its best 256 colours.
$data = 'GIF89a'.pack('vv', $fullW, $fullH).chr(0x70)."\x00\x00";
$data .= "\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00";
foreach ($gifs as $i => $gif) {
    [, $table, $flags, $image] = parts($gif);
    $delay = $i === 0 ? 120 : 6; // hundredths of a second
    $data .= "\x21\xF9\x04\x04".pack('v', $delay)."\x00\x00";
    $sizeBits = $flags & 0x07;
    // Image descriptor: position of this frame's box, its size, then the local colour table flag and size.
    $packed = (ord($image[9]) & 0x40) | 0x80 | $sizeBits;
    $data .= "\x2C".pack('vvvv', ...$boxes[$i]).chr($packed).$table.substr($image, 10);
}
$data .= "\x3B";
if (! is_dir(dirname($out))) {
    mkdir(dirname($out), 0775, true);
}
file_put_contents($out, $data);
printf("%s: %d frames, %d KB\n", $out, count($gifs), (int) (strlen($data) / 1024));
