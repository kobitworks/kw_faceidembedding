<?php
declare(strict_types=1);

namespace KwFaceID;

final class Matcher
{
    /**
     * Chi-square distance (smaller is more similar)
     */
    public function chiSquare(array $a, array $b): float
    {
        $n = count($a);
        if ($n !== count($b)) {
            throw new \InvalidArgumentException('Vector length mismatch');
        }
        $sum = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $ai = (float)$a[$i];
            $bi = (float)$b[$i];
            $den = $ai + $bi + 1e-12;
            $diff = $ai - $bi;
            $sum += ($diff * $diff) / $den;
        }
        return 0.5 * $sum;
    }

    /**
     * Cosine distance (1 - cosine similarity)
     */
    public function cosine(array $a, array $b): float
    {
        $n = count($a);
        if ($n !== count($b)) {
            throw new \InvalidArgumentException('Vector length mismatch');
        }
        $dot = 0.0; $na = 0.0; $nb = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $ai = (float)$a[$i];
            $bi = (float)$b[$i];
            $dot += $ai * $bi;
            $na  += $ai * $ai;
            $nb  += $bi * $bi;
        }
        $den = sqrt($na) * sqrt($nb) + 1e-12;
        return 1.0 - ($dot / $den);
    }
}
