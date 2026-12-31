<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/src/exchanges.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectError(int $status, callable $act): void
{
    try {
        $act();
    } catch (RequestError $error) {
        check($error->getCode() === $status, 'Unexpected error status.');
        return;
    }
    throw new RuntimeException("Expected request error $status.");
}

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gift-net-' . bin2hex(random_bytes(12));
if (!mkdir($directory, 0700)) {
    throw new RuntimeException('Could not create the test data directory.');
}
putenv("GIFT_NET_DATA_DIR=$directory");
try {
    expectError(422, static fn () => exchangeRequest(['action' => 'create', 'title' => 'Cabin', 'roster' => "Éloïse\néloïse"], ''));
    $input = ['action' => 'create', 'title' => 'Cabin', 'roster' => "Ada\r\nJun\r\nMila"];
    $first = exchangeRequest($input, '');
    $organizer = $first['organizer'];
    $roster = ['Ada', 'Jun', 'Mila'];
    $pairs = $first['rounds'][0]['matches'];
    $receivers = array_column($pairs, 'recipient');
    sort($receivers);
    check($receivers === $roster, 'Each participant must receive once.');
    foreach ($pairs as $pair) {
        check($pair['giver'] !== $pair['recipient'], 'No self-matches.');
        check(exchangeRequest(['action' => 'claim'], $pair['claim']) === [
            'title' => 'Cabin', 'giver' => $pair['giver'], 'recipient' => $pair['recipient'],
        ], 'Participant response must contain only their own assignment.');
        expectError(404, static fn () => exchangeRequest(['action' => 'organize'], $pair['claim']));
    }
    expectError(404, static fn () => exchangeRequest(['action' => 'claim'], $organizer));
    $second = exchangeRequest(['action' => 'draw', 'title' => 'Next year', 'roster' => "ADA\nJun\nMila"], $organizer);
    check($second['rounds'][0]['repeats'] === 0, 'The next round should avoid every historical match, even when letter case changed.');
    $third = exchangeRequest(['action' => 'draw'] + $input, $organizer);
    check($third['rounds'][0]['repeats'] === 3, 'When everyone has given to everybody else, repeats must be reported.');
    check($third['rounds'][2]['matches'] === $pairs, 'Previous assignments and links must remain stable.');
    check(exchangeRequest(['action' => 'organize'], $organizer) === $third, 'Another request must see all saved rounds.');
    check(exchangeRequest(['action' => 'claim'], $pairs[0]['claim'])['title'] === 'Cabin', 'Old participant links must keep resolving.');

    $two = drawMatches(['A', 'B'], []);
    check($two['matches'] === [
        ['giver' => 'A', 'recipient' => 'B'],
        ['giver' => 'B', 'recipient' => 'A'],
    ], 'Two participants must be paired with each other.');
    echo "Gift Net tests passed.\n";
} finally {
    if (is_dir($directory)) {
        foreach (new FilesystemIterator($directory) as $file) {
            unlink($file->getPathname());
        }
        rmdir($directory);
    }
}
