<?php
declare(strict_types=1);

require_once __DIR__ . '/draw.php';

final class RequestError extends RuntimeException {}

function parseRound(array $input): array
{
    $title = is_string($input['title'] ?? null) ? trim($input['title']) : '';
    $roster = $input['roster'] ?? null;
    if ($title === '' || strlen($title) > 120 || preg_match('/\p{C}/u', $title)) {
        throw new RequestError('Enter an exchange name (up to 120 bytes).', 422);
    }
    if (!is_string($roster)) {
        throw new RequestError('Enter one participant name per line.', 422);
    }
    $names = array_values(array_filter(array_map('trim', preg_split('/\R/u', $roster)), 'strlen'));
    if (count($names) < 2 || count($names) > 60) {
        throw new RequestError('Enter between 2 and 60 participants.', 422);
    }
    foreach ($names as $i => $name) {
        if (strlen($name) > 80 || preg_match('/\p{C}/u', $name)) {
            throw new RequestError('Use printable names up to 80 bytes each.', 422);
        }
        $pattern = namePattern($name);
        for ($j = 0; $j < $i; $j++) {
            if (preg_match($pattern, $names[$j]) === 1) {
                throw new RequestError('Each participant needs a distinct name. Try adding a last initial.', 422);
            }
        }
    }
    return [$title, $names];
}

function participantToken(string $organizer, string $round, int $index): string
{
    return hash_hmac('sha256', "participant:$round:$index", $organizer);
}

function organizerView(array $rounds, string $organizer): array
{
    $group = hash('sha256', $organizer);
    return array_map(static function (array $round) use ($organizer, $group): array {
        $round['matches'] = array_map(static function (array $match, int $i) use ($organizer, $group, $round): array {
            unset($match['claimHash']);
            $match['claim'] = $group . '.' . participantToken($organizer, $round['id'], $i);
            return $match;
        }, $round['matches'], array_keys($round['matches']));
        return $round;
    }, $rounds);
}

function exchangeDataDirectory(): string
{
    $configured = getenv('GIFT_NET_DATA_DIR');
    $default = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
    if ($configured !== false && $configured !== '') {
        $dir = realpath($configured);
        if ($dir === false || !is_dir($dir)) {
            throw new RuntimeException('GIFT_NET_DATA_DIR must point to an existing directory.');
        }
    } else {
        $dir = realpath($default) ?: $default;
    }

    if (PHP_SAPI !== 'cli') {
        $root = $_SERVER['DOCUMENT_ROOT'] ?? '';
        $root = $root === '' ? false : realpath($root);
        if ($root === false) {
            throw new RuntimeException('Could not resolve the document root to verify exchange data is private.');
        }
        $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $candidate = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (DIRECTORY_SEPARATOR === '\\') {
            $prefix = strtolower($prefix);
            $candidate = strtolower($candidate);
        }
        if (str_starts_with($candidate, $prefix)) {
            throw new RuntimeException('Set GIFT_NET_DATA_DIR to a directory outside the document root.');
        }
    }
    return $dir;
}

function withGroup(string $group, bool $write, bool $create, callable $action): array
{
    $dir = exchangeDataDirectory();
    if (!is_dir($dir) && !$create) {
        throw new RequestError('This link is not valid or no longer available.', 404);
    }
    if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) {
        throw new RuntimeException('Could not create the data directory.');
    }
    $file = $dir . DIRECTORY_SEPARATOR . $group . '.json';
    if (!$create && !is_file($file)) {
        throw new RequestError('This link is not valid or no longer available.', 404);
    }
    $lock = fopen($file . '.lock', 'c');
    if ($lock === false) {
        throw new RuntimeException('Could not open the exchange lock.');
    }
    try {
        if (!flock($lock, $write ? LOCK_EX : LOCK_SH)) {
            throw new RuntimeException('Could not lock the exchange.');
        }
        clearstatcache(true, $file);
        if (is_file($file)) {
            $raw = file_get_contents($file);
            if ($raw === false) {
                throw new RuntimeException('Could not read the exchange.');
            }
            $rounds = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        } elseif ($create) {
            $rounds = [];
        } else {
            throw new RequestError('This link is not valid or no longer available.', 404);
        }
        $result = $action($rounds);
        if ($write) {
            $json = json_encode($rounds, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $temp = tempnam($dir, 'exchange-');
            if ($temp === false) {
                throw new RuntimeException('Could not allocate temporary storage.');
            }
            try {
                if (file_put_contents($temp, $json) !== strlen($json) || !rename($temp, $file)) {
                    throw new RuntimeException('Could not save the exchange.');
                }
            } finally {
                if (is_file($temp)) {
                    unlink($temp);
                }
            }
        }
        return $result;
    } finally {
        fclose($lock);
    }
}

function exchangeRequest(array $input, string $token): array
{
    $action = $input['action'] ?? null;
    if ($action === 'claim') {
        if (!preg_match('/\A([a-f0-9]{64})\.([a-f0-9]{64})\z/', $token, $parts)) {
            throw new RequestError('This participant link is not valid.', 404);
        }
        return withGroup($parts[1], false, false, static function (array $rounds) use ($parts): array {
            $hash = hash('sha256', $parts[2]);
            foreach ($rounds as $round) {
                foreach ($round['matches'] as $match) {
                    if (hash_equals($match['claimHash'], $hash)) {
                        return ['title' => $round['title'], 'giver' => $match['giver'], 'recipient' => $match['recipient']];
                    }
                }
            }
            throw new RequestError('This participant link is not valid or no longer available.', 404);
        });
    }
    if (!in_array($action, ['create', 'organize', 'draw'], true)) {
        throw new RequestError('Unknown exchange action.', 400);
    }
    $create = $action === 'create';
    if (!$create && !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
        throw new RequestError('This organizer link is not valid.', 404);
    }
    if ($action === 'organize') {
        return withGroup(hash('sha256', $token), false, false, static fn (array $rounds): array => [
            'rounds' => organizerView($rounds, $token),
        ]);
    }

    [$title, $names] = parseRound($input);
    $organizer = $create ? bin2hex(random_bytes(32)) : $token;
    return withGroup(hash('sha256', $organizer), true, $create, static function (array &$rounds) use ($title, $names, $organizer, $create): array {
        if (count($rounds) >= 100) {
            throw new RequestError('This group has reached 100 exchanges. Start a new group for future draws.', 422);
        }
        $id = bin2hex(random_bytes(16));
        $draw = drawMatches($names, $rounds);
        foreach ($draw['matches'] as $i => &$match) {
            $match['claimHash'] = hash('sha256', participantToken($organizer, $id, $i));
        }
        unset($match);
        array_unshift($rounds, ['id' => $id, 'title' => $title, 'date' => gmdate(DATE_ATOM), 'roster' => $names] + $draw);
        $result = ['rounds' => organizerView($rounds, $organizer)];
        return $create ? ['organizer' => $organizer] + $result : $result;
    });
}
