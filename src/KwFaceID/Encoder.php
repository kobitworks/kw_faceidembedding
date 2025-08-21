<?php
declare(strict_types=1);

namespace KwFaceID;

use InvalidArgumentException;

final class Encoder
{
    private int $size;
    private int $gridX;
    private int $gridY;
    private array $uniformMap; // 256 -> bin index
    private int $bins;         // 59 (uniform 58 + non-uniform 1)

    public function __construct(int $size = 128, int $gridX = 8, int $gridY = 8)
    {
        if (!extension_loaded('gd')) {
            throw new \RuntimeException('GD extension is required.');
        }
        $this->size   = $size;
        $this->gridX  = $gridX;
        $this->gridY  = $gridY;
        $this->uniformMap = $this->buildUniformMap();
        $this->bins   = max($this->uniformMap) + 1; // should be 59
    }

    /**
     * Encode image file into LBPH feature vector (float array)
     * @return float[]
     */
    public function encodeFromFile(string $path): array
    {
        if (!is_file($path)) {
            throw new InvalidArgumentException("File not found: {$path}");
        }
        $im = $this->loadImageGrayscale($path);
        if (!$im) {
            throw new \RuntimeException("Failed to load image: {$path}");
        }
        $im = $this->preprocess($im);
        $vec = $this->lbph($im);
        imagedestroy($im);
        return $vec;
    }

    /**
     * GD image -> preprocessing: center-crop square, resize, histogram equalization
     */
    private function preprocess($im)
    {
        $w = imagesx($im);
        $h = imagesy($im);

        // Center-crop square
        $side = min($w, $h);
        $srcX = (int) floor(($w - $side) / 2);
        $srcY = (int) floor(($h - $side) / 2);

        $crop = imagecreatetruecolor($side, $side);
        imagecopy($crop, $im, 0, 0, $srcX, $srcY, $side, $side);
        imagedestroy($im);

        // Resize to target
        $dst = imagecreatetruecolor($this->size, $this->size);
        imagecopyresampled($dst, $crop, 0, 0, 0, 0, $this->size, $this->size, $side, $side);
        imagedestroy($crop);

        // Histogram equalization
        $this->equalizeHistogram($dst);

        return $dst;
    }

    /**
     * Compute LBPH feature vector (uniform 59-bin per grid cell, concatenated), then L2 normalize
     * @return float[]
     */
    private function lbph($im): array
    {
        $w = imagesx($im);
        $h = imagesy($im);

        // build grayscale matrix for speed
        $gray = [];
        for ($y = 0; $y < $h; $y++) {
            $row = [];
            for ($x = 0; $x < $w; $x++) {
                $rgb = imagecolorat($im, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                // luminance
                $row[] = (int)round(0.299 * $r + 0.587 * $g + 0.114 * $b);
            }
            $gray[] = $row;
        }

        $cellsX = $this->gridX;
        $cellsY = $this->gridY;
        $bins   = $this->bins;
        $hist   = array_fill(0, $cellsX * $cellsY * $bins, 0.0);

        // Avoid borders for LBP (need 8 neighbors)
        $w1 = $w - 1;
        $h1 = $h - 1;

        for ($y = 1; $y < $h1; $y++) {
            for ($x = 1; $x < $w1; $x++) {
                $c = $gray[$y][$x];
                $p = 0;
                // neighbors (clockwise starting at top-left)
                $p |= (($gray[$y-1][$x-1] >= $c) ? 1 : 0) << 7;
                $p |= (($gray[$y-1][$x  ] >= $c) ? 1 : 0) << 6;
                $p |= (($gray[$y-1][$x+1] >= $c) ? 1 : 0) << 5;
                $p |= (($gray[$y  ][$x+1] >= $c) ? 1 : 0) << 4;
                $p |= (($gray[$y+1][$x+1] >= $c) ? 1 : 0) << 3;
                $p |= (($gray[$y+1][$x  ] >= $c) ? 1 : 0) << 2;
                $p |= (($gray[$y+1][$x-1] >= $c) ? 1 : 0) << 1;
                $p |= (($gray[$y  ][$x-1] >= $c) ? 1 : 0) << 0;

                $bin = $this->uniformMap[$p];

                // grid cell index using proportional mapping
                $cx = intdiv($x * $cellsX, $w); // 0..cellsX-1
                $cy = intdiv($y * $cellsY, $h); // 0..cellsY-1
                if ($cx === $cellsX) $cx = $cellsX - 1;
                if ($cy === $cellsY) $cy = $cellsY - 1;

                $cellIndex = ($cy * $cellsX + $cx) * $bins;
                $hist[$cellIndex + $bin] += 1.0;
            }
        }

        // normalize each cell histogram (L1)
        for ($cy = 0; $cy < $cellsY; $cy++) {
            for ($cx = 0; $cx < $cellsX; $cx++) {
                $cellIndex = ($cy * $cellsX + $cx) * $bins;
                $sum = 0.0;
                for ($b = 0; $b < $bins; $b++) {
                    $sum += $hist[$cellIndex + $b];
                }
                if ($sum > 0.0) {
                    for ($b = 0; $b < $bins; $b++) {
                        $hist[$cellIndex + $b] /= $sum;
                    }
                }
            }
        }

        // L2 normalize whole vector
        $norm = 0.0;
        $n = count($hist);
        for ($i = 0; $i < $n; $i++) $norm += $hist[$i] * $hist[$i];
        $norm = sqrt($norm);
        if ($norm > 0.0) {
            for ($i = 0; $i < $n; $i++) $hist[$i] /= $norm;
        }

        return $hist;
    }

    /**
     * Build mapping 0..255 -> [0..58] where 0..58 are uniform pattern bins, (last) bin is non-uniform fallback.
     * Deterministic order by ascending pattern id.
     */
    private function buildUniformMap(): array
    {
        $map = array_fill(0, 256, 0);
        $uniformIndex = 0;
        for ($p = 0; $p < 256; $p++) {
            if ($this->isUniformPattern($p)) {
                $map[$p] = $uniformIndex++;
            } else {
                // mark placeholder
                $map[$p] = -1;
            }
        }
        $nonUniformBin = $uniformIndex;
        for ($p = 0; $p < 256; $p++) {
            if ($map[$p] === -1) $map[$p] = $nonUniformBin;
        }
        return $map;
    }

    /**
     * A pattern is "uniform" if the number of bit transitions in the circular 8-bit sequence is <= 2.
     */
    private function isUniformPattern(int $p): bool
    {
        $bits = [];
        for ($i = 0; $i < 8; $i++) $bits[$i] = ($p >> $i) & 1;
        $transitions = 0;
        for ($i = 0; $i < 8; $i++) {
            $next = $bits[($i + 1) % 8];
            if ($bits[$i] !== $next) $transitions++;
        }
        return $transitions <= 2;
    }

    private function loadImageGrayscale(string $path)
    {
        [$w, $h, $type] = getimagesize($path);
        switch ($type) {
            case IMAGETYPE_JPEG: $src = imagecreatefromjpeg($path); break;
            case IMAGETYPE_PNG:  $src = imagecreatefrompng($path);  break;
            case IMAGETYPE_GIF:  $src = imagecreatefromgif($path);  break;
            default: throw new InvalidArgumentException('Unsupported image type');
        }
        // Convert to truecolor grayscale
        $w = imagesx($src); $h = imagesy($src);
        $dst = imagecreatetruecolor($w, $h);
        imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
        imagedestroy($src);
        // ensure grayscale palette
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgb = imagecolorat($dst, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $gray = (int)round(0.299 * $r + 0.587 * $g + 0.114 * $b);
                $col = imagecolorallocate($dst, $gray, $gray, $gray);
                imagesetpixel($dst, $x, $y, $col);
            }
        }
        return $dst;
    }

    /**
     * Histogram equalization in-place (simple global HE).
     */
    private function equalizeHistogram($im): void
    {
        $w = imagesx($im);
        $h = imagesy($im);
        $hist = array_fill(0, 256, 0);
        $gray = [];

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgb = imagecolorat($im, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $gval = (int)round(0.299 * $r + 0.587 * $g + 0.114 * $b);
                $gray[$y * $w + $x] = $gval;
                $hist[$gval]++;
            }
        }

        $cdf = [];
        $sum = 0;
        for ($i = 0; $i < 256; $i++) {
            $sum += $hist[$i];
            $cdf[$i] = $sum;
        }
        $mincdf = 0;
        for ($i = 0; $i < 256; $i++) {
            if ($cdf[$i] > 0) { $mincdf = $cdf[$i]; break; }
        }
        $total = $w * $h;
        if ($total == 0) return;

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $gval = $gray[$y * $w + $x];
                $eq = (int)round( ($cdf[$gval] - $mincdf) / max(1, ($total - $mincdf)) * 255 );
                $col = imagecolorallocate($im, $eq, $eq, $eq);
                imagesetpixel($im, $x, $y, $col);
            }
        }
    }

    public function getConfig(): array
    {
        return [
            'size' => $this->size,
            'gridX' => $this->gridX,
            'gridY' => $this->gridY,
            'bins'  => $this->bins,
        ];
    }
}
