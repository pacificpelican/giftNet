<?php
declare(strict_types=1);

function namePattern(string $name): string
{
    return '~\A' . preg_quote($name, '~') . '\z~iu';
}

function drawMatches(array $names, array $history): array
{
    $random = new Random\Randomizer();
    $givers = $random->shuffleArray($names);
    $receivers = $random->shuffleArray($names);
    $n = count($names);
    $patterns = array_map('namePattern', $names);
    $canonical = static function (string $name) use ($patterns): ?int {
        foreach ($patterns as $i => $pattern) {
            if (preg_match($pattern, $name) === 1) {
                return $i;
            }
        }
        return null;
    };
    $counts = array_fill(0, $n, array_fill(0, $n, 0));
    foreach ($history as $round) {
        foreach ($round['matches'] as $match) {
            $from = $canonical($match['giver']);
            $to = $canonical($match['recipient']);
            if ($from !== null && $to !== null) {
                $counts[$from][$to]++;
            }
        }
    }

    // Hungarian assignment, with shuffled rows and columns to vary equal-cost draws.
    $costs = [[]];
    $receiverIds = array_map($canonical, $receivers);
    $repeatPenalty = $n * count($history) + 1;
    $blocked = $n * ($repeatPenalty + count($history)) + 1;
    foreach ($givers as $giver) {
        $from = $canonical($giver);
        $row = [0];
        foreach ($receiverIds as $to) {
            $previous = $counts[$from][$to];
            $row[] = $from === $to ? $blocked : ($previous === 0 ? 0 : $repeatPenalty + $previous);
        }
        $costs[] = $row;
    }
    $u = $v = $assigned = $way = array_fill(0, $n + 1, 0);
    for ($i = 1; $i <= $n; $i++) {
        $assigned[0] = $i;
        $j = 0;
        $best = array_fill(0, $n + 1, PHP_INT_MAX);
        $used = array_fill(0, $n + 1, false);
        do {
            $used[$j] = true;
            $row = $assigned[$j];
            $delta = PHP_INT_MAX;
            $next = 0;
            for ($col = 1; $col <= $n; $col++) {
                if ($used[$col]) {
                    continue;
                }
                $reduced = $costs[$row][$col] - $u[$row] - $v[$col];
                if ($reduced < $best[$col]) {
                    $best[$col] = $reduced;
                    $way[$col] = $j;
                }
                if ($best[$col] < $delta) {
                    $delta = $best[$col];
                    $next = $col;
                }
            }
            for ($col = 0; $col <= $n; $col++) {
                if ($used[$col]) {
                    $u[$assigned[$col]] += $delta;
                    $v[$col] -= $delta;
                } else {
                    $best[$col] -= $delta;
                }
            }
            $j = $next;
        } while ($assigned[$j] !== 0);
        do {
            $previous = $way[$j];
            $assigned[$j] = $assigned[$previous];
            $j = $previous;
        } while ($j !== 0);
    }
    $matches = [];
    $repeats = 0;
    for ($j = 1; $j <= $n; $j++) {
        $i = $assigned[$j];
        $matches[] = ['giver' => $givers[$i - 1], 'recipient' => $receivers[$j - 1]];
        $repeats += (int) ($costs[$i][$j] > 0);
    }
    usort($matches, static fn (array $a, array $b): int => strnatcasecmp($a['giver'], $b['giver']));
    return ['matches' => $matches, 'repeats' => $repeats];
}
