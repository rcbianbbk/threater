<?php
$page_title = 'My Wishlist';
include 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
theaterRequireActiveUser($conn);
if (empty($_SESSION['user_id'])) {
    theaterRedirect('login.php?redirect=' . rawurlencode('wishlist.php'));
}
$userId = (int)$_SESSION['user_id'];
$csrfToken = theaterSessionCsrfToken('wishlist_csrf');
$wishlistStmt = $conn->prepare("SELECT m.*,
        r.average_rating AS display_rating,
        COALESCE(r.rating_count, 0) AS rating_count
    FROM user_movie_wishlist w
    JOIN movies m ON m.id = w.movie_id
    LEFT JOIN (
        SELECT movie_id, AVG(rating) AS average_rating, COUNT(*) AS rating_count
        FROM movie_ratings WHERE is_approved = 1 AND review_status = 'approved' GROUP BY movie_id
    ) r ON r.movie_id = m.id
    WHERE w.user_id = ?
    ORDER BY w.created_at DESC");
$wishlistStmt->bind_param('i', $userId);
$wishlistStmt->execute();
$rows = $wishlistStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$wishlistStmt->close();
$seen = [];
$movies = [];
foreach ($rows as $movie) {
    $title = function_exists('mb_strtolower')
        ? mb_strtolower(preg_replace('/\s+/', ' ', trim((string)$movie['title'])), 'UTF-8')
        : strtolower(preg_replace('/\s+/', ' ', trim((string)$movie['title'])));
    if (isset($seen[$title])) {
        continue;
    }
    $seen[$title] = true;
    $movies[] = theaterEnrichMovieAssets($conn, $movie);
}
include 'includes/header.php';
?>
<main class="container wishlist-page">
    <header class="wishlist-heading">
        <div><p class="home-eyebrow"><span></span> YOUR SAVED MOVIES</p><h1>My Wishlist</h1><p>Movies you’ve saved for your next cinema visit.</p></div>
        <a class="btn btn-outline" href="index.php#movies"><i class="fa-solid fa-film"></i> Explore movies</a>
    </header>
    <?php if (!$movies): ?>
        <section class="wishlist-empty"><i class="fa-regular fa-heart"></i><h2>Your wishlist is waiting</h2><p>Save a movie from its card or details page and it will appear here.</p><a class="btn btn-primary" href="index.php#movies">Browse movies</a></section>
    <?php else: ?>
        <div class="premium-movie-grid">
        <?php foreach ($movies as $movie):
            $poster = theaterMoviePosterUrl($movie);
            $trailerId = theaterYouTubeVideoId((string)($movie['trailer_url'] ?? ''));
            $releaseYear = !empty($movie['release_date']) ? date('Y', strtotime((string)$movie['release_date'])) : '';
            $csrf = htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8');
        ?>
            <article class="premium-movie-card">
                <a class="premium-movie-poster" href="movie.php?id=<?= (int)$movie['id'] ?>">
                    <img src="<?= htmlspecialchars($poster, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($movie['title'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy" onerror="this.onerror=null;this.src='assets/images/movie-poster-placeholder.svg'">
                    <span class="premium-movie-status"><?= htmlspecialchars(theaterMovieIsUpcoming($movie, date('Y-m-d')) ? 'Coming Soon' : 'Now Showing', ENT_QUOTES, 'UTF-8') ?></span>
                </a>
                <div class="premium-movie-copy">
                    <div class="premium-movie-title-row"><h2><a href="movie.php?id=<?= (int)$movie['id'] ?>"><?= htmlspecialchars($movie['title'], ENT_QUOTES, 'UTF-8') ?></a></h2><span class="premium-movie-rating"><?= $movie['display_rating'] !== null ? '<i class="fa-solid fa-star"></i> ' . number_format((float)$movie['display_rating'], 1) : 'Not rated' ?></span></div>
                    <p class="premium-movie-meta"><?= htmlspecialchars((string)$movie['genre'], ENT_QUOTES, 'UTF-8') ?><?= $releaseYear !== '' ? ' · ' . $releaseYear : '' ?><?= !empty($movie['duration']) ? ' · ' . (int)$movie['duration'] . ' min' : '' ?><?= !empty($movie['age_rating']) ? ' · ' . htmlspecialchars((string)$movie['age_rating'], ENT_QUOTES, 'UTF-8') : '' ?></p>
                    <p class="premium-movie-description"><?= htmlspecialchars((string)($movie['description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                    <div class="premium-movie-actions">
                        <?php if ($trailerId !== ''): ?><a class="btn btn-outline" href="movie.php?id=<?= (int)$movie['id'] ?>#trailer"><i class="fa-solid fa-play"></i> Trailer</a><?php endif; ?>
                        <a class="btn btn-primary" href="book.php?movie_id=<?= (int)$movie['id'] ?>"><i class="fa-solid fa-ticket"></i> Book tickets</a>
                        <form method="post" action="wishlist_action.php">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="movie_id" value="<?= (int)$movie['id'] ?>"><input type="hidden" name="action" value="remove"><input type="hidden" name="return_to" value="wishlist.php">
                            <button class="wishlist-toggle is-saved" type="submit" aria-label="Remove <?= htmlspecialchars($movie['title'], ENT_QUOTES, 'UTF-8') ?> from wishlist"><i class="fa-solid fa-heart"></i></button>
                        </form>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<?php include 'includes/footer.php'; ?>
