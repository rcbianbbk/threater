<?php
include __DIR__ . '/db.php';

$default_show_times = '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM';
// Use a YouTube trailer search link until a direct video URL is available.
$movies = [
    [
        'title' => 'Ramayana',
        'genre' => 'Epic / Fantasy / Drama',
        'language' => 'Hindi',
        'duration' => 195,
        'release_date' => '2026-11-05',
        'description' => 'A sweeping mythological epic retelling the journey of Rama.',
        'rating' => 8.7,
        'price' => 450.00,
        'poster_url' => 'https://images.unsplash.com/photo-1500530855697-b586d89ba3ee?w=600',
        'trailer_url' => null,
        'status' => 'now_showing',
    ],
    [
        'title' => 'Batulo Jun',
        'genre' => 'Romance / Family Drama',
        'language' => 'Nepali',
        'duration' => 154,
        'release_date' => '2026-11-12',
        'description' => 'A Nepali romance about family, connection, and belonging.',
        'rating' => 7.8,
        'price' => 350.00,
        'poster_url' => 'https://images.unsplash.com/photo-1516589178581-6cd7833ae3b2?w=600',
        'trailer_url' => null,
        'status' => 'now_showing',
    ],
    [
        'title' => 'Chhakka Panja 5',
        'genre' => 'Comedy / Drama',
        'language' => 'Nepali',
        'duration' => 150,
        'release_date' => '2024-10-03',
        'description' => 'A Nepali comedy-drama bringing familiar characters into a new story.',
        'rating' => 7.0,
        'price' => 350.00,
        'poster_url' => 'https://images.unsplash.com/photo-1524985069026-dd778a71c7b4?w=600',
        'trailer_url' => null,
        'status' => 'now_showing',
    ],
    [
        'title' => '12 Gaun',
        'genre' => 'Action / Drama',
        'language' => 'Nepali',
        'duration' => 145,
        'release_date' => '2024-10-10',
        'description' => 'An action drama rooted in village life and family ties.',
        'rating' => 7.2,
        'price' => 350.00,
        'poster_url' => 'https://images.unsplash.com/photo-1500534623283-312aade485b7?w=600',
        'trailer_url' => null,
        'status' => 'now_showing',
    ],
    [
        'title' => 'Purna Bahadur Ko Sarangi',
        'genre' => 'Drama / Family',
        'language' => 'Nepali',
        'duration' => 138,
        'release_date' => '2024-10-31',
        'description' => 'A heartfelt family drama celebrating music and Nepali culture.',
        'rating' => 8.5,
        'price' => 350.00,
        'poster_url' => 'https://images.unsplash.com/photo-1470252649378-9c29740c9fa8?w=600',
        'trailer_url' => null,
        'status' => 'now_showing',
    ],
    [
        'title' => 'Pushpa 2',
        'genre' => 'Action / Crime / Drama',
        'language' => 'Hindi',
        'duration' => 200,
        'release_date' => '2024-12-05',
        'description' => 'A high-stakes action drama about power, ambition, and a smuggling empire.',
        'rating' => 7.8,
        'price' => 400.00,
        'poster_url' => 'https://images.unsplash.com/photo-1519608487953-e999c86e7455?w=600',
        'trailer_url' => null,
        'status' => 'now_showing',
    ],
    [
        'title' => 'Singham Again',
        'genre' => 'Action / Crime / Drama',
        'language' => 'Hindi',
        'duration' => 144,
        'release_date' => '2024-11-01',
        'description' => 'An action-packed police drama with a team of heroes facing a powerful adversary.',
        'rating' => 6.5,
        'price' => 400.00,
        'poster_url' => 'https://images.unsplash.com/photo-1485846234645-a62644f84728?w=600',
        'trailer_url' => null,
        'status' => 'now_showing',
    ],
    [
        'title' => 'Bhool Bhulaiyaa 3',
        'genre' => 'Comedy / Horror',
        'language' => 'Hindi',
        'duration' => 158,
        'release_date' => '2024-11-01',
        'description' => 'A supernatural comedy returns with mysteries inside a haunted mansion.',
        'rating' => 6.8,
        'price' => 350.00,
        'poster_url' => 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?w=600',
        'trailer_url' => null,
        'status' => 'now_showing',
    ],
    [
        'title' => 'Avengers: Doomsday',
        'genre' => 'Action / Sci-Fi / Adventure',
        'language' => 'English',
        'duration' => 150,
        'release_date' => '2026-12-18',
        'description' => 'Earth heroes unite against a new threat to the multiverse.',
        'rating' => 8.0,
        'price' => 500.00,
        'poster_url' => 'https://images.unsplash.com/photo-1536440136628-849c177e76a1?w=600',
        'trailer_url' => null,
        'status' => 'coming_soon',
    ],
    [
        'title' => 'Dune: Part Three',
        'genre' => 'Sci-Fi / Adventure / Drama',
        'language' => 'English',
        'duration' => 165,
        'release_date' => '2026-12-18',
        'description' => 'The next chapter of a sweeping science-fiction saga on Arrakis.',
        'rating' => 8.2,
        'price' => 500.00,
        'poster_url' => 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?w=600',
        'trailer_url' => null,
        'status' => 'coming_soon',
    ],
    [
        'title' => 'Moana 2',
        'genre' => 'Animation / Adventure / Family',
        'language' => 'English',
        'duration' => 100,
        'release_date' => '2024-11-27',
        'description' => 'Moana and Maui set sail on a new voyage across the ocean.',
        'rating' => 7.0,
        'price' => 350.00,
        'poster_url' => 'https://images.unsplash.com/photo-1473116763249-2faaef81ccda?w=600',
        'trailer_url' => null,
        'status' => 'now_showing',
    ],
    [
        'title' => 'Mufasa',
        'genre' => 'Animation / Adventure / Family',
        'language' => 'English',
        'duration' => 118,
        'release_date' => '2024-12-20',
        'description' => 'A journey through the origins and early life of Mufasa.',
        'rating' => 7.5,
        'price' => 350.00,
        'poster_url' => 'https://images.unsplash.com/photo-1546182990-dffeafbe841d?w=600',
        'trailer_url' => null,
        'status' => 'now_showing',
    ],
    [
        'title' => 'The Angry Birds Movie 3',
        'genre' => 'Animation / Comedy / Family',
        'language' => 'English',
        'duration' => 100,
        'release_date' => '2026-12-23',
        'description' => 'Red, Chuck, and the flock return for another animated adventure.',
        'rating' => 7.0,
        'price' => 350.00,
        'poster_url' => 'https://images.unsplash.com/photo-1635805737707-575885ab0820?w=600',
        'trailer_url' => null,
        'status' => 'coming_soon',
    ],
    [
        'title' => 'Jumanji: Open World',
        'genre' => 'Action / Adventure / Comedy',
        'language' => 'English',
        'duration' => 125,
        'release_date' => '2026-12-25',
        'description' => 'A new game draws its players into an unpredictable world.',
        'rating' => 7.2,
        'price' => 400.00,
        'poster_url' => 'https://images.unsplash.com/photo-1489599849927-2ee91cede3ba?w=600',
        'trailer_url' => null,
        'status' => 'coming_soon',
    ],
];

foreach ($movies as &$movie) {
    if (empty($movie['trailer_url'])) {
        $movie['trailer_url'] = 'https://www.youtube.com/results?search_query=' . rawurlencode($movie['title'] . ' official trailer');
    }
}
unset($movie);

$find_stmt = $conn->prepare('SELECT id FROM movies WHERE title = ? LIMIT 1');
$insert_stmt = $conn->prepare(
    'INSERT INTO movies
        (title, genre, language, duration, release_date, description, rating, price, show_times, poster_url, trailer_url, status, poster_image)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$update_stmt = $conn->prepare(
    'UPDATE movies
     SET genre = ?, language = ?, duration = ?, release_date = ?, description = ?, rating = ?, price = ?,
         show_times = ?, poster_url = ?, trailer_url = CASE WHEN trailer_url IS NULL OR TRIM(trailer_url) = \'\' THEN ? ELSE trailer_url END, status = ?, poster_image = ?
     WHERE id = ?'
);

if (!$find_stmt || !$insert_stmt || !$update_stmt) {
    throw new RuntimeException('Failed to prepare movie seed statements: ' . $conn->error);
}

$find_stmt->bind_result($existing_id);
$inserted_count = 0;
$updated_count = 0;

foreach ($movies as $movie) {
    $title = $movie['title'];
    $genre = $movie['genre'];
    $language = $movie['language'];
    $duration = $movie['duration'];
    $release_date = $movie['release_date'];
    $description = $movie['description'];
    $rating = $movie['rating'];
    $price = $movie['price'];
    $show_times = $default_show_times;
    $poster_url = $movie['poster_url'];
    $trailer_url = $movie['trailer_url'];
    $status = $movie['status'];
    $poster_image = $poster_url;

    $find_stmt->bind_param('s', $title);
    if (!$find_stmt->execute()) {
        throw new RuntimeException('Failed to look up movie "' . $title . '": ' . $find_stmt->error);
    }

    $find_stmt->store_result();
    $movie_exists = $find_stmt->num_rows > 0;
    if ($movie_exists) {
        $find_stmt->fetch();
    }
    $find_stmt->free_result();

    if ($movie_exists) {
        $movie_id = (int)$existing_id;
        $update_stmt->bind_param(
            'ssissddsssssi',
            $genre,
            $language,
            $duration,
            $release_date,
            $description,
            $rating,
            $price,
            $show_times,
            $poster_url,
            $trailer_url,
            $status,
            $poster_image,
            $movie_id
        );
        if (!$update_stmt->execute()) {
            throw new RuntimeException('Failed to update movie "' . $title . '": ' . $update_stmt->error);
        }
        $updated_count++;
    } else {
        $insert_stmt->bind_param(
            'sssissddsssss',
            $title,
            $genre,
            $language,
            $duration,
            $release_date,
            $description,
            $rating,
            $price,
            $show_times,
            $poster_url,
            $trailer_url,
            $status,
            $poster_image
        );
        if (!$insert_stmt->execute()) {
            throw new RuntimeException('Failed to insert movie "' . $title . '": ' . $insert_stmt->error);
        }
        $inserted_count++;
    }
}

$find_stmt->close();
$insert_stmt->close();
$update_stmt->close();

$message = 'Catalog seeding complete: ' . $inserted_count . ' inserted, ' . $updated_count . ' updated.';
if (PHP_SAPI === 'cli') {
    echo $message . PHP_EOL;
} else {
    echo '<h2>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</h2>';
    echo '<p><a href="index.php#movies">View Explore Movies</a></p>';
}
?>
