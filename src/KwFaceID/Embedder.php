<?php
declare(strict_types=1);

namespace KwFaceID;

/**
 * Random Projection embedder (Johnson–Lindenstrauss). 
 * Projects LBPH vector (D=3776 by default) to k dimensions (128..512).
 * Uses a pseudo-random normal-ish matrix generated from a fixed seed.
 */
final class Embedder
{
    private int $dim;
    private int $srcDim;
    private int $seed;
    private array $proj; // flattened row-major [k][D]

    public function __construct(int $dim = 256, int $seed = 12345, int $srcDim = null)
    {
        if ($dim < 16 || $dim > 2048) {
            throw new \InvalidArgumentException('dim must be 16..2048');
        }
        $this->dim = $dim;
        $this->seed = $seed;
        $this->srcDim = $srcDim ?? (8*8*59); // default 3776 (LBPH default in Encoder.php)
        $this->proj = $this->generateProjection($this->srcDim, $this->dim, $this->seed);
    }

    /**
     * Project source vector to target dimension and L2-normalize.
     * @param float[] $v length=D
     * @return float[] length=k
     */
    public function project(array $v): array
    {
        if (count($v) !== $this->srcDim) {
            throw new \InvalidArgumentException('source vector length mismatch: expected ' . $this->srcDim);
        }
        $k = $this->dim;
        $D = $this->srcDim;
        $out = array_fill(0, $k, 0.0);
        $P = $this->proj;

        // y = R * x
        for ($i = 0; $i < $k; $i++) {
            $sum = 0.0;
            $rowOff = $i * $D;
            for ($j = 0; $j < $D; $j++) {
                $sum += $P[$rowOff + $j] * (float)$v[$j];
            }
            $out[$i] = $sum;
        }

        // L2 normalize
        $norm = 0.0;
        for ($i = 0; $i < $k; $i++) $norm += $out[$i] * $out[$i];
        $norm = sqrt($norm);
        if ($norm > 0.0) for ($i = 0; $i < $k; $i++) $out[$i] /= $norm;
        return $out;
    }

    /**
     * Generate R ~ N(0, 1/sqrt(k)) approximately using a fast LCG + Box-Muller.
     * Scaled to 1/sqrt(k) to stabilize magnitudes.
     */
    private function generateProjection(int $D, int $k, int $seed): array
    {
        $scale = 1.0 / sqrt($k);
        $n = $k * $D;
        $R = array_fill(0, $n, 0.0);

        $state = $seed & 0x7fffffff;
        $a = 1103515245;
        $c = 12345;
        $m = 1 << 31;

        $i = 0;
        while ($i < $n) {
            // LCG to (0,1)
            $state = (int)(($a * $state + $c) % $m);
            $u1 = (($state & 0x7fffffff) / $m);
            if ($u1 <= 1e-12) $u1 = 1e-12;
            $state = (int)(($a * $state + $c) % $m);
            $u2 = (($state & 0x7fffffff) / $m);

            // Box-Muller
            $r = sqrt(-2.0 * log($u1));
            $theta = 2.0 * M_PI * $u2;
            $z0 = $r * cos($theta) * $scale;
            $z1 = $r * sin($theta) * $scale;

            $R[$i++] = $z0;
            if ($i < $n) $R[$i++] = $z1;
        }
        return $R;
    }

    public function getDim(): int { return $this->dim; }
    public function getSeed(): int { return $this->seed; }
    public function getSrcDim(): int { return $this->srcDim; }
}
