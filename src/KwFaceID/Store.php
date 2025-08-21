<?php
declare(strict_types=1);

namespace KwFaceID;

use PDO;

final class Store
{
    private PDO $pdo;
    private Matcher $matcher;

    public function __construct(string $sqlitePath)
    {
        $dir = dirname($sqlitePath);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $this->pdo = new PDO('sqlite:' . $sqlitePath);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->initSchema();
        $this->matcher = new Matcher();
    }

    private function initSchema(): void
    {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS persons (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                created_at TEXT NOT NULL
            );
        ");
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS samples (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                person_id INTEGER NOT NULL,
                vector_json TEXT NOT NULL,
                created_at TEXT NOT NULL,
                FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE
            );
        ");
    }

    public function addPerson(string $name): int
    {
        $stmt = $this->pdo->prepare("INSERT INTO persons (name, created_at) VALUES (?, datetime('now'))");
        $stmt->execute([$name]);
        return (int)$this->pdo->lastInsertId();
    }

    public function addSample(int $personId, array $vector): int
    {
        $stmt = $this->pdo->prepare("INSERT INTO samples (person_id, vector_json, created_at) VALUES (?, ?, datetime('now'))");
        $stmt->execute([$personId, json_encode($vector)]);
        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Return best match and distance among all samples; optionally aggregate by person (min distance per person)
     */
    public function findNearest(array $vector, int $topK = 1): array
    {
        $stmt = $this->pdo->query("
            SELECT s.id as sample_id, s.person_id, p.name, s.vector_json
            FROM samples s
            JOIN persons p ON p.id = s.person_id
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $results = [];
        foreach ($rows as $row) {
            $vec = json_decode($row['vector_json'], true);
            $dist = $this->matcher->chiSquare($vector, $vec);
            $results[] = [
                'sample_id' => (int)$row['sample_id'],
                'person_id' => (int)$row['person_id'],
                'name'      => $row['name'],
                'distance'  => $dist,
            ];
        }
        usort($results, fn($a, $b) => $a['distance'] <=> $b['distance']);
        return array_slice($results, 0, max(1, $topK));
    }

    /**
     * Recognize with a distance threshold; returns best candidate and flag.
     */
    public function recognize(array $vector, float $threshold = 0.45): array
    {
        $best = $this->findNearest($vector, 1);
        if (!$best) {
            return [
                'is_match' => false,
                'distance' => INF,
                'person_id' => null,
                'name' => null,
            ];
        }
        $b = $best[0];
        $isMatch = ($b['distance'] <= $threshold);
        return [
            'is_match' => $isMatch,
            'distance' => $b['distance'],
            'person_id' => $b['person_id'],
            'name' => $b['name'],
            'sample_id' => $b['sample_id'],
        ];
    }

    public function getPDO(): PDO
    {
        return $this->pdo;
    }
}
