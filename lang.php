<?php
// Use English by default; unsupported locales fall back to the English strings.
$lang = isset($_COOKIE['user_lang']) ? $_COOKIE['user_lang'] : 'en';

$translations = [
    'en' => [
        'welcome' => 'Welcome to Cinema World',
        'select_lang' => 'Please select your language.',
        'featured_premiere' => 'FEATURED PREMIERE',
        'book_tickets' => 'Book Tickets Now',
        'watch_trailer' => 'Watch Trailer',
        'laser_cinema' => '4K Laser Cinema',
        'laser_desc' => 'Crystal ultra-sharp projection',
        'dolby_atmos' => 'Dolby Atmos 360°',
        'dolby_desc' => 'Spatial surround soundscape',
        'luxury_recliners' => 'Luxury Recliners',
        'recliners_desc' => 'Ergonomic VIP comfort',
        'instant_tickets' => 'Instant E-Tickets',
        'tickets_desc' => 'Fast QR contactless check-in',
        'explore_movies' => 'Explore Movies',
        'explore_desc' => 'Select your movie, choose your seats, and enjoy the show',
        'search_placeholder' => 'Search by title, genre...',
        'now_showing' => 'NOW SHOWING',
        'coming_soon' => 'COMING SOON',
        'upcoming_blockbusters' => 'Upcoming Blockbusters',
        'upcoming_desc' => 'Get ready for the most anticipated releases',
        'no_movies' => 'No Movies Currently Showing',
        'check_back' => 'Please check back soon or explore our upcoming titles.',
        'no_match' => 'No matching movies found',
        'try_searching' => 'Try searching with different keywords or clearing the genre filter.',
        'all' => 'All'
    ],
    'np' => []
];

// Return the English string when the requested locale or key is unavailable.
function t($key) {
    global $lang, $translations;
    return isset($translations[$lang][$key]) ? $translations[$lang][$key] : $translations['en'][$key];
}
?>