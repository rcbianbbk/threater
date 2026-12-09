<?php
require_once __DIR__ . '/../../includes/session.php';
theaterConfigureSession();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../db.php';

if (!theaterIsAdminSession()) {
    theaterRedirect('admin_login.php');
}

$movieRows = $conn->query("SELECT id, title, genre, release_date, status, poster_url, poster_image, trailer_url
    FROM movies ORDER BY LOWER(TRIM(title)), id");
$bookingCounts = [];
$bookingRows = $conn->query('SELECT movie_id, COUNT(*) AS total FROM bookings GROUP BY movie_id');
while ($bookingRows && $row = $bookingRows->fetch_assoc()) {
    $bookingCounts[(int)$row['movie_id']] = (int)$row['total'];
}
$ratingCounts = [];
$ratingRows = $conn->query('SELECT movie_id, COUNT(*) AS total FROM movie_ratings GROUP BY movie_id');
while ($ratingRows && $row = $ratingRows->fetch_assoc()) {
    $ratingCounts[(int)$row['movie_id']] = (int)$row['total'];
}

$groups = [];
while ($movieRows && $movie = $movieRows->fetch_assoc()) {
    $titleKey = function_exists('mb_strtolower')
        ? mb_strtolower(trim((string)$movie['title']), 'UTF-8')
        : strtolower(trim((string)$movie['title']));
    $titleKey = preg_replace('/\s+/', ' ', $titleKey);
    $groups[$titleKey][] = $movie;
}
$duplicates = array_filter($groups, static function ($group) {
    return count($group) > 1;
});
$escape = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?= $escape(theaterPageBaseUrl()) ?>">
    <title>Duplicate Movie Review</title>
    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .duplicate-review { width:min(1120px,calc(100% - 32px)); margin:42px auto; }
        .duplicate-group { margin:18px 0; padding:22px; border:1px solid rgba(245,196,81,.16); border-radius:16px; background:#101827; }
        .duplicate-group h2 { margin:0 0 6px; color:#f8fafc; font-size:20px; }
        .duplicate-group > p { margin:0 0 16px; color:#94a3b8; font-size:13px; }
        .duplicate-row { display:grid; grid-template-columns:58px minmax(160px,1fr) repeat(3,minmax(80px,.4fr)) minmax(110px,.6fr); align-items:center; gap:12px; padding:12px 0; border-top:1px solid rgba(255,255,255,.07); }
        .duplicate-row img { width:48px; height:68px; border-radius:7px; object-fit:cover; background:#0b1120; }
        .duplicate-row small { color:#9aa8bc; }
        .duplicate-row a { color:#f5c451; font-size:12px; font-weight:700; }
        @media(max-width:720px) { .duplicate-row { grid-template-columns:48px 1fr 1fr; } .duplicate-row > span:nth-of-type(3),.duplicate-row > span:nth-of-type(4) { display:none; } }
    </style>
</head>
<body>
<main class="duplicate-review">
    <a class="btn btn-outline btn-sm" href="<?= $escape(theaterUrl('dashboard.php?tab=moviesTab')) ?>"><i class="fa-solid fa-arrow-left"></i> Back to movie management</a>
    <p class="home-eyebrow" style="margin-top:24px;"><span></span> READ-ONLY REVIEW</p>
    <h1>Repeated movie titles</h1>
    <p style="max-width:760px;color:#94a3b8;line-height:1.7;">These rows are preserved as-is. Do not merge or delete records until their bookings, ratings, showtimes, poster, and trailer relationships have been reviewed. The storefront chooses one representative row per title without changing database records.</p>
    <?php if (!$duplicates): ?>
        <div class="duplicate-group">No repeated titles found.</div>
    <?php else: ?>
        <?php foreach ($duplicates as $movieGroup): ?>
            <section class="duplicate-group">
                <h2><?= $escape($movieGroup[0]['title']) ?></h2>
                <p><?= count($movieGroup) ?> records · all records and linked history are retained</p>
                <?php foreach ($movieGroup as $movie):
                    $poster = theaterMoviePosterUrl($movie);
                    $movieId = (int)$movie['id'];
                ?>
                    <div class="duplicate-row">
                        <img src="<?= $escape($poster) ?>" alt="<?= $escape($movie['title']) ?> poster" loading="lazy">
                        <span><strong>#<?= $movieId ?> · <?= $escape($movie['title']) ?></strong><br><small><?= $escape($movie['genre']) ?></small></span>
                        <span><small><?= $escape($movie['status'] ?: 'Unspecified status') ?></small></span>
                        <span><small><?= $bookingCounts[$movieId] ?? 0 ?> bookings</small></span>
                        <span><small><?= $ratingCounts[$movieId] ?? 0 ?> ratings</small></span>
                        <span><small><?= theaterYouTubeVideoId((string)$movie['trailer_url']) !== '' ? 'Trailer set' : 'No valid trailer' ?></small><br><a href="<?= $escape(theaterUrl('movie.php?id=' . $movieId)) ?>">Open details</a></span>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</main>
</body>
</html>
