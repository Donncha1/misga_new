<?php
// Content for the home page and the site header/footer.
// Edit this file each season - no need to touch index.php.
// Relative links ("clubs.php") stay on this site; full https:// links open in a new tab.
$M = 'https://misga.org/';

return [
    'org'     => 'Maryland Interclub Seniors Golf Association',
    'short'   => 'MISGA',
    'tagline' => 'Online access to MISGA information for current and prospective members.',

    // Site-wide navigation
    'nav' => [
        ['Home',          'index.php'],
        ['Leadership',    $M . 'leadership.htm'],
        ['Documents',     $M . 'documents.htm'],
        ['The Divisions', $M . 'divisions.htm'],
        ['Club Index',    'clubs.php'],
    ],

    // Highlighted calendar link (hero button + feature card)
    'schedule' => [
        'label' => '2026 MISGA Master Schedule',
        'url'   => 'https://calendar.google.com/calendar/embed?src=10fbc316aafed93cde79cf021b0a426f04989f478b48841c1e274f274478f39a%40group.calendar.google.com&ctz=America%2FNew_York',
    ],

    // Latest newsletter
    'misgagram' => [
        'label' => 'May 2026 MISGAgram',
        'url'   => $M . 'misgagrams/MG-2026-05.pdf',
    ],

    // Important notice banner (set to null to hide)
    'notice' => [
        'title' => 'Attending a mixer your home club isn\'t invited to?',
        'text'  => 'You must contact the hosting club\'s MISGA rep. Do NOT call the pro shop. '
                 . 'Ignoring this procedure results in permanent loss of the privilege.',
    ],

    // "Explore" cards
    'quick' => [
        ['General Info',                     $M . 'Information.htm'],
        ['MISGAgrams',                       $M . 'misgagrams.htm'],
        ['Club Rep\'s Info',                 $M . 'club_reps.htm'],
        ['Tournament Info',                  $M . 'tournaments.htm'],
        ['Frolics and Flings',               $M . 'events.htm'],
        ['2026-2027 Meetings and Events',    $M . 'Schedules/2026_2027_Events.htm'],
    ],

    // Championships, newest year first. Each link: [label, url]
    'championships' => [
        '2026' => [
            ['name' => '2-Player Team Championship', 'links' => [
                ['Report', $M . 'Tournaments/2026_2-player_results.pdf'],
                ['Flyer',  $M . 'Tournaments/2026%20-%202PT%20-%20Website%20Flyer.pdf'],
                ['Poster', $M . 'Tournaments/2026%20-%202PT%20-%20Poster.pdf'],
            ]],
            ['name' => 'Past Presidents (ABCD) Championship', 'links' => [
                ['Report', $M . 'Tournaments/2026_ABCD_results.pdf'],
                ['Flyer',  $M . 'Tournaments/2026%20-%20ABCD%20-%20Website%20Flyer.pdf'],
                ['Poster', $M . 'Tournaments/2026%20-%20ABCD%20-%20Poster.pdf'],
            ]],
        ],
        '2025' => [
            ['name' => '2-Player Team Championship', 'links' => [
                ['Report', $M . 'Tournaments/2025_2-player_results.pdf'],
            ]],
            ['name' => 'Past Presidents (ABCD) Championship', 'links' => [
                ['Report', $M . 'Tournaments/2025_ABCD_results%20Rev%20A.pdf'],
            ]],
        ],
    ],

    // Embedded Google map (set to null to hide)
    'map' => 'https://www.google.com/maps/d/embed?mid=1HSR8-MJidorVcR9k_tTz7XDO1kzCeiI&ehbc=2E312F',

    'resources' => [
        'Rules & Handicap System' => [
            ['USGA 2026 Rules Hub',  'http://www.usga.org/content/usga/home-page/rules-hub/rules-modernization.html'],
            ['USGA Handicapping',    'https://www.usga.org/handicapping.html'],
        ],
        'Pace of Play' => [
            ['MISGA Pace of Play Guidelines',                   $M . 'Guides/MISGA_Pace_of_Play_Guidelines.pdf'],
            ['USGA Tips for Improving Pace of Play',            'https://www.usga.org/content/usga/home-page/pace-of-play-resource-center/tips-and-suggestions-for-improving-pace-of-play.html'],
            ['R&A Pace of Play Manual',                         'https://www.randa.org/pace-of-play/manual/1-introduction'],
        ],
        'Other Sites of Interest' => [
            ['More links', $M . 'other_sites.htm'],
        ],
    ],

    'webmaster' => ['name' => 'Jake Jacobi', 'email' => 'jjacobi4@verizon.net'],
];
