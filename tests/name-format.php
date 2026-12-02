<?php
// Names typed in lower case get capitals; names typed with care are left alone.
define('ABSPATH', __DIR__);
require __DIR__ . '/../remote-sync/thegreenbroom/inc/name-format.php';
$cases = [
    'olivia colligan'           => 'Olivia Colligan',
    'Patricia oliveira Antunes' => 'Patricia Oliveira Antunes',
    'Louise kerr'               => 'Louise Kerr',
    'simona'                    => 'Simona',
    "o'brien"                   => "O'Brien",
    'mary smith-jones'          => 'Mary Smith-Jones',
    'maria da silva'            => 'Maria da Silva',
    'Ronald McDonald'           => 'Ronald McDonald',
    'Katie Walker'              => 'Katie Walker',
    '  umeh   francis '         => 'Umeh Francis',
    'élodie durand'             => 'Élodie Durand',
    'dan@example.com'           => 'dan@example.com',
];
foreach ($cases as $in => $want) {
    $got = gb_tidy_person_name($in);
    if ($got !== $want) { throw new RuntimeException("'$in' gave '$got', expected '$want'"); }
}
if (gb_first_name_only('patricia oliveira antunes') !== 'Patricia') { throw new RuntimeException('First name'); }
echo "Name capitalisation checks passed.\n";
