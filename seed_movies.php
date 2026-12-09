<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();

if (PHP_SAPI !== 'cli') {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!theaterIsAdminSession()) {
        theaterRedirect('admin_login.php');
    }
}

include __DIR__ . '/db.php';

$default_show_times = '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM';
$movies = [
    [
        'title' => 'Batulo Jun',
        'genre' => 'Romance / Drama',
        'language' => 'Nepali',
        'duration' => 154,
        'release_date' => '2026-11-12',
        'description' => 'A Nepali romantic drama directed by Bhuwan K.C. and starring Anmol K.C., Princy Khatiwada, and Garima Panta.',
        'rating' => 4.1,
        'price' => 350.00,
        'poster_url' => 'uploads/posters/batulo-jun.jpg',
        'trailer_url' => 'https://www.youtube.com/watch?v=1HKKPAe-V2k',
        'status' => 'now_showing',
        'show_times' => '10:30 AM, 02:00 PM, 05:30 PM, 08:45 PM',
    ],
    [
        'title' => 'Ramayan',
        'genre' => 'Epic / Fantasy / Drama',
        'language' => 'Hindi',
        'duration' => 195,
        'release_date' => '2026-11-05',
        'description' => 'A sweeping mythological epic retelling the journey of Rama, Sita, Lakshmana, and their fight against Ravana.',
        'rating' => 4.4,
        'price' => 450.00,
        'poster_url' => 'uploads/posters/ramayan-poster.jpg',
        'trailer_url' => 'https://www.youtube.com/watch?v=1zip1rNaNYs',
        'status' => 'now_showing',
        'show_times' => '10:30 AM, 02:00 PM, 05:30 PM, 08:45 PM',
    ],
    [
        'title' => 'Avengers: Doomsday',
        'genre' => 'Action / Sci-Fi / Adventure',
        'language' => 'English',
        'duration' => 150,
        'release_date' => '2026-12-18',
        'description' => 'Earth heroes unite against a new threat to the multiverse.',
        'rating' => 4.0,
        'price' => 500.00,
        'poster_url' => 'uploads/posters/avengers-doomsday.jpg',
        'trailer_url' => 'https://www.youtube.com/watch?v=Wb8Tq_HD4E8',
        'status' => 'coming_soon',
    ],
    [
        'title' => 'Dune: Part Three',
        'genre' => 'Sci-Fi / Adventure / Drama',
        'language' => 'English',
        'duration' => 165,
        'release_date' => '2026-12-18',
        'description' => 'The next chapter of a sweeping science-fiction saga on Arrakis.',
        'rating' => 4.1,
        'price' => 500.00,
        'poster_url' => 'uploads/posters/dune-part-three.jpg',
        'trailer_url' => 'https://www.youtube.com/watch?v=uJqaGLmZpGo',
        'status' => 'coming_soon',
    ],
    [
        'title' => 'The Angry Birds Movie 3',
        'genre' => 'Animation / Comedy / Family',
        'language' => 'English',
        'duration' => 100,
        'release_date' => '2026-12-23',
        'description' => 'Red, Chuck, and the flock return for another animated adventure.',
        'rating' => 3.5,
        'price' => 350.00,
        'poster_url' => 'uploads/posters/angry-birds-movie-3.jpg',
        'trailer_url' => 'https://www.youtube.com/watch?v=FjYzudbOzlY',
        'status' => 'coming_soon',
    ],
    [
        'title' => 'Jumanji: Open World',
        'genre' => 'Action / Adventure / Comedy',
        'language' => 'English',
        'duration' => 125,
        'release_date' => '2026-12-25',
        'description' => 'A new game draws its players into an unpredictable world.',
        'rating' => 3.6,
        'price' => 400.00,
        'poster_url' => 'uploads/posters/jumanji-open-world.jpg',
        'trailer_url' => 'https://www.youtube.com/watch?v=zhApeaHMvfs',
        'status' => 'coming_soon',
    ],
];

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
    $show_times = $movie['show_times'] ?? $default_show_times;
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
