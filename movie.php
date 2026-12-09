<?php
$movieId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($movieId === false || $movieId < 1) {
    http_response_code(400);
    exit('Select a valid movie.');
}

$page_title = 'Movie Details';
include 'db.php';
date_default_timezone_set('Asia/Kathmandu');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
theaterRequireActiveUser($conn);

$movieStmt = $conn->prepare("SELECT m.*,
    r.average_rating AS display_rating,
    COALESCE(r.rating_count, 0) AS rating_count
    FROM movies m
    LEFT JOIN (
        SELECT movie_id, AVG(rating) AS average_rating, COUNT(*) AS rating_count
        FROM movie_ratings WHERE is_approved = 1 AND review_status = 'approved'
        GROUP BY movie_id
    ) r ON r.movie_id = m.id
    WHERE m.id = ?
    LIMIT 1");
$movieStmt->bind_param('i', $movieId);
$movieStmt->execute();
$movie = $movieStmt->get_result()->fetch_assoc();
$movieStmt->close();
if (!$movie) {
    http_response_code(404);
    exit('This movie could not be found.');
}
$movie = theaterEnrichMovieAssets($conn, $movie);
if (!empty($_SESSION['user_id'])) {
    $recentViewStmt = $conn->prepare("INSERT INTO user_recently_viewed (user_id, movie_id, viewed_at)
        VALUES (?, ?, NOW())
        ON DUPLICATE KEY UPDATE viewed_at = NOW()");
    $recentUserId = (int)$_SESSION['user_id'];
    $recentViewStmt->bind_param('ii', $recentUserId, $movieId);
    $recentViewStmt->execute();
    $recentViewStmt->close();
}

$timezone = new DateTimeZone('Asia/Kathmandu');
$now = new DateTimeImmutable('now', $timezone);
$today = $now->format('Y-m-d');
$advanceOpenDate = '';
$releaseDate = trim((string)($movie['release_date'] ?? ''));
if ($releaseDate !== '' && theaterIsValidReleaseDate($releaseDate)) {
    $advanceOpenDate = (new DateTimeImmutable($releaseDate, $timezone))->modify('-7 days')->format('Y-m-d');
}
$bookingWindow = theaterGetRollingBookingWindow($now);
$isUpcoming = theaterMovieIsUpcoming($movie, $today);
$isArchived = theaterMovieIsArchived($movie, $today);
$minimumDate = $today;
$screeningSchedule = theaterGetMovieScreeningSchedule(
    $conn,
    $movieId,
    $minimumDate
);
$nextAdvanceShow = $screeningSchedule ? null : theaterGetNextAdvanceScreeningDate($conn, $movieId);
$isArchived = $isArchived && !$screeningSchedule && !$nextAdvanceShow;
$hasPublishedSchedule = (bool)$screeningSchedule;
$screeningDates = [];
foreach (array_keys($screeningSchedule) as $scheduledDate) {
    $screeningDates[] = DateTimeImmutable::createFromFormat('!Y-m-d', $scheduledDate, $timezone);
}
$requestedDate = is_string($_GET['date'] ?? null) ? trim($_GET['date']) : '';
$selectedDate = theaterIsValidReleaseDate($requestedDate) && isset($screeningSchedule[$requestedDate])
    ? $requestedDate
    : ($screeningDates ? $screeningDates[0]->format('Y-m-d') : $minimumDate);
$screeningDateMax = $screeningDates
    ? $screeningDates[count($screeningDates) - 1]->format('Y-m-d')
    : $bookingWindow['end'];
$allShowtimes = array_keys($screeningSchedule[$selectedDate] ?? []);
$hasConfiguredShowtimes = $allShowtimes !== [];
$showtimes = $allShowtimes;
if ($selectedDate === $today && !$isArchived) {
    $showtimes = array_values(array_filter($showtimes, static function ($showtime) use ($now) {
        return theaterShowtimeHasPassed($showtime, $now) !== true;
    }));
}
$screeningSeatCounts = theaterGetScreeningSeatCounts($conn, $movieId, $selectedDate);
$firstAvailableShowtime = null;
foreach ($showtimes as $showtime) {
    $showConfig = $screeningSchedule[$selectedDate][$showtime];
    if (($screeningSeatCounts[strtolower(theaterFormatShowtime($showtime))] ?? 0) < theaterSeatLayoutCapacity($showConfig['seat_layout'])) {
        $firstAvailableShowtime = $showtime;
        break;
    }
}

$poster = theaterMoviePosterUrl($movie);
$rating = $movie['display_rating'] !== null
    ? max(0, min(5, (float)$movie['display_rating']))
    : null;
$isInWishlist = false;
$wishlistCsrf = '';
if (!empty($_SESSION['user_id'])) {
    $wishlistCheck = $conn->prepare('SELECT 1 FROM user_movie_wishlist WHERE user_id = ? AND movie_id = ? LIMIT 1');
    $wishlistUserId = (int)$_SESSION['user_id'];
    $wishlistCheck->bind_param('ii', $wishlistUserId, $movieId);
    $wishlistCheck->execute();
    $isInWishlist = $wishlistCheck->get_result()->num_rows === 1;
    $wishlistCheck->close();
    $wishlistCsrf = theaterSessionCsrfToken('wishlist_csrf');
}
$trailerVideoId = theaterYouTubeVideoId((string)($movie['trailer_url'] ?? ''));
$genreList = array_values(array_filter(array_map(
    'trim',
    explode('/', str_replace(',', '/', (string)$movie['genre']))
)));
$page_title = (string)$movie['title'];
include 'includes/header.php';
?>

<main class="movie-details-page">
    <section class="movie-details-hero">
        <div class="movie-details-backdrop" aria-hidden="true">
            <img src="<?= htmlspecialchars($poster, ENT_QUOTES, 'UTF-8') ?>" alt="" onerror="this.onerror=null;this.src='assets/images/movie-poster-placeholder.svg'">
        </div>
        <div class="container movie-details-layout">
            <div class="movie-details-poster">
                <img src="<?= htmlspecialchars($poster, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($movie['title'], ENT_QUOTES, 'UTF-8') ?>" onerror="this.onerror=null;this.src='assets/images/movie-poster-placeholder.svg'">
            </div>
            <div class="movie-details-copy">
                <a class="movie-details-back" href="index.php#movies"><i class="fa-solid fa-arrow-left"></i> Back to movies</a>
                <p class="home-eyebrow"><span></span> <?= $isUpcoming ? 'COMING SOON' : ($isArchived ? 'FROM THE ARCHIVE' : ($hasPublishedSchedule ? 'NOW SHOWING' : 'SCHEDULE PENDING')) ?></p>
                <h1><?= htmlspecialchars($movie['title'], ENT_QUOTES, 'UTF-8') ?></h1>
                <div class="movie-details-rating">
                    <?php if ($rating !== null): ?>
                        <span class="movie-rating-stars"><?= theaterRatingStarsHtml($rating) ?></span>
                        <strong><?= number_format($rating, 1) ?><small> / 5</small></strong>
                        <span><?= (int)$movie['rating_count'] ?> approved reviews</span>
                    <?php else: ?>
                        <span>No customer ratings yet</span>
                    <?php endif; ?>
                </div>
                <div class="movie-details-tags">
                    <?php foreach ($genreList as $genre): ?>
                        <span><?= htmlspecialchars($genre, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endforeach; ?>
                    <?php if (!empty($movie['language'])): ?>
                        <span><?= htmlspecialchars($movie['language'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                    <span><i class="fa-regular fa-clock"></i> <?= (int)$movie['duration'] ?> min</span>
                </div>
                <p class="movie-details-description"><?= nl2br(htmlspecialchars((string)($movie['description'] ?: 'Movie description is not available yet.'), ENT_QUOTES, 'UTF-8')) ?></p>
                <?php if (!empty($movie['director'])): ?>
                    <p class="movie-details-release"><strong>Director:</strong> <?= htmlspecialchars((string)$movie['director'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
                <?php if (!empty($movie['cast_members'])): ?>
                    <p class="movie-details-release"><strong>Cast:</strong> <?= htmlspecialchars((string)$movie['cast_members'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
                <?php if (!empty($movie['release_date'])): ?>
                    <p class="movie-details-release"><i class="fa-regular fa-calendar"></i> <?= $isUpcoming ? 'Releases' : 'Released' ?> <?= htmlspecialchars(date('F j, Y', strtotime($movie['release_date'])), ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>
                <?php if ($isUpcoming && $advanceOpenDate !== ''): ?>
                    <p class="movie-details-release"><i class="fa-solid fa-ticket"></i> <?= $today < $advanceOpenDate ? 'Coming Soon – Booking opens ' . htmlspecialchars(date('F j, Y', strtotime($advanceOpenDate)), ENT_QUOTES, 'UTF-8') : 'Advance booking is open now' ?></p>
                <?php endif; ?>
                <div class="movie-details-actions">
                    <?php if (!empty($_SESSION['user_id'])): ?>
                        <form method="post" action="wishlist_action.php">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($wishlistCsrf, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="movie_id" value="<?= (int)$movieId ?>">
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="return_to" value="movie.php?id=<?= (int)$movieId ?>">
                            <button class="wishlist-toggle <?= $isInWishlist ? 'is-saved' : '' ?>" type="submit" aria-pressed="<?= $isInWishlist ? 'true' : 'false' ?>"><i class="<?= $isInWishlist ? 'fa-solid' : 'fa-regular' ?> fa-heart"></i> <?= $isInWishlist ? 'Saved' : 'Add to wishlist' ?></button>
                        </form>
                    <?php else: ?>
                        <button class="wishlist-toggle" type="button" onclick="window.location.href='login.php?redirect=<?= rawurlencode('wishlist.php') ?>'"><i class="fa-regular fa-heart"></i> Sign in to save</button>
                    <?php endif; ?>
                    <?php if ($trailerVideoId !== ''): ?>
                        <button class="btn btn-outline btn-lg" type="button" id="movieTrailerOpen"><i class="fa-solid fa-play"></i> Watch trailer</button>
                    <?php else: ?>
                        <span class="movie-trailer-coming">Trailer Coming Soon</span>
                    <?php endif; ?>
                    <?php if (!$isArchived && $hasConfiguredShowtimes): ?>
                        <a class="btn btn-primary btn-lg" href="#showtimes"><i class="fa-solid fa-ticket"></i> <?= $isUpcoming ? 'Pre-order tickets' : 'Choose a show' ?></a>
                    <?php elseif (!$isArchived): ?>
                        <span class="movie-trailer-coming" role="status"><?= $nextAdvanceShow ? 'Advance booking opens when the show enters the 7-day window.' : 'No showtime published yet. An administrator must configure a real schedule before booking opens.' ?></span>
                    <?php endif; ?>
                    <a class="movie-details-rate" href="rate_movie.php?movie_id=<?= (int)$movieId ?>"><i class="fa-regular fa-star"></i> Rate this movie</a>
                </div>
            </div>
        </div>
    </section>

    <section class="container movie-details-showtimes" id="showtimes">
        <div class="movie-details-section-heading">
            <div>
                <p class="home-eyebrow"><span></span> YOUR CINEMA NIGHT</p>
                <h2>Choose a showtime</h2>
                <p>Choose from published screening dates and showtimes. Seat availability is updated from current bookings.</p>
            </div>
            <?php
            $screeningPrices = [];
            foreach ($screeningSchedule as $dateSchedule) {
                foreach ($dateSchedule as $showConfig) {
                    $screeningPrices[] = (float)$showConfig['price'];
                }
            }
            $startingPrice = $screeningPrices ? min($screeningPrices) : (float)$movie['price'];
            ?>
            <?php if ($screeningPrices): ?>
                <span class="movie-details-price">From <strong>Rs. <?= number_format($startingPrice, 2) ?></strong></span>
            <?php else: ?>
                    <span class="movie-details-price">Prices appear with confirmed showtimes</span>
            <?php endif; ?>
        </div>

        <?php if ($isArchived): ?>
            <div class="movie-details-empty"><i class="fa-solid fa-calendar-xmark"></i><strong>This movie is no longer bookable.</strong><span>Browse the current schedule for other films.</span></div>
        <?php else: ?>
            <form class="movie-date-form" method="GET" action="movie.php">
                <input type="hidden" name="id" value="<?= (int)$movieId ?>">
                <label for="movieShowDate">Screening date</label>
                <input id="movieShowDate" type="date" name="date" min="<?= htmlspecialchars($minimumDate, ENT_QUOTES, 'UTF-8') ?>" max="<?= htmlspecialchars($screeningDateMax, ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($selectedDate, ENT_QUOTES, 'UTF-8') ?>" required>
                <button class="btn btn-outline" type="submit"><i class="fa-solid fa-calendar-check"></i> Check date</button>
            </form>

            <div class="screening-date-options" role="group" aria-label="Upcoming screening dates">
                <?php foreach ($screeningDates as $screeningDate):
                    $screeningDateValue = $screeningDate->format('Y-m-d');
                ?>
                    <a class="screening-date-option <?= $screeningDateValue === $selectedDate ? 'active' : '' ?>" href="movie.php?id=<?= (int)$movieId ?>&amp;date=<?= rawurlencode($screeningDateValue) ?>#showtimes" <?= $screeningDateValue === $selectedDate ? 'aria-current="date"' : '' ?>>
                        <small><?= htmlspecialchars($screeningDate->format('D'), ENT_QUOTES, 'UTF-8') ?></small>
                        <strong><?= htmlspecialchars($screeningDate->format('M d'), ENT_QUOTES, 'UTF-8') ?></strong>
                    </a>
                <?php endforeach; ?>
            </div>

            <?php if (!$showtimes): ?>
                <div class="movie-details-empty"><i class="fa-regular fa-clock"></i><strong><?= $nextAdvanceShow ? 'Booking opens when the show enters the 7-day window.' : ($hasConfiguredShowtimes ? 'No showtimes remain for this date.' : ($isUpcoming ? 'Advance booking is not available yet.' : 'No active showtimes are currently listed.')) ?></strong><span><?= $nextAdvanceShow ? 'A real show is scheduled for ' . htmlspecialchars((string)$nextAdvanceShow['show_date'], ENT_QUOTES, 'UTF-8') . '. The current booking window ends ' . htmlspecialchars($bookingWindow['end'], ENT_QUOTES, 'UTF-8') . ' (Nepal time).' : ($hasConfiguredShowtimes ? 'Choose another published screening date.' : 'A cinema administrator must publish a real date, hall, seat layout and price before booking opens.') ?></span></div>
            <?php else: ?>
                <form class="movie-showtime-form" method="GET" action="book.php">
                    <input type="hidden" name="movie_id" value="<?= (int)$movieId ?>">
                    <input type="hidden" name="date" value="<?= htmlspecialchars($selectedDate, ENT_QUOTES, 'UTF-8') ?>">
                    <fieldset>
                        <legend>Available times</legend>
                        <div class="movie-showtime-options">
                            <?php foreach ($showtimes as $showtime):
                                $timeKey = strtolower(theaterFormatShowtime($showtime));
                                $showConfig = $screeningSchedule[$selectedDate][$showtime];
                                $seatCapacity = theaterSeatLayoutCapacity($showConfig['seat_layout']);
                                $seatsRemaining = max(0, $seatCapacity - (int)($screeningSeatCounts[$timeKey] ?? 0));
                                $isSoldOut = $seatsRemaining === 0;
                            ?>
                                <label class="<?= $isSoldOut ? 'sold-out' : '' ?>">
                                    <input type="radio" name="show_time" value="<?= htmlspecialchars($showtime, ENT_QUOTES, 'UTF-8') ?>" <?= $showtime === $firstAvailableShowtime ? 'checked required' : '' ?> <?= $isSoldOut ? 'disabled' : '' ?>>
                                    <span><i class="fa-regular fa-clock"></i> <?= htmlspecialchars(theaterFormatShowtime($showtime), ENT_QUOTES, 'UTF-8') ?><small><?= htmlspecialchars($showConfig['screen_name'], ENT_QUOTES, 'UTF-8') ?> · Rs. <?= number_format((float)$showConfig['price'], 2) ?> · <?= $isSoldOut ? 'Sold out' : $seatsRemaining . ' seats left' ?></small></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                    <button class="btn btn-primary btn-lg" type="submit" <?= $firstAvailableShowtime === null ? 'disabled' : '' ?>><i class="fa-solid fa-arrow-right"></i> <?= $firstAvailableShowtime === null ? 'No seats available' : 'Continue to seat selection' ?></button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</main>

<?php if ($trailerVideoId !== ''): ?>
    <div class="movie-trailer-overlay" id="movieTrailerModal" role="dialog" aria-modal="true" aria-label="Movie trailer" hidden>
        <div class="movie-trailer-dialog">
            <div class="movie-trailer-dialog-head">
                <h2><?= htmlspecialchars($movie['title'], ENT_QUOTES, 'UTF-8') ?> — Official Trailer</h2>
                <button type="button" id="movieTrailerClose" aria-label="Close trailer"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="movie-trailer-video"><iframe id="movieTrailerFrame" title="<?= htmlspecialchars($movie['title'], ENT_QUOTES, 'UTF-8') ?> trailer" src="" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe></div>
            <a href="https://www.youtube.com/watch?v=<?= rawurlencode($trailerVideoId) ?>" target="_blank" rel="noopener noreferrer">Open trailer on YouTube <i class="fa-solid fa-arrow-up-right-from-square"></i></a>
        </div>
    </div>
    <script>
        (() => {
            const modal = document.getElementById('movieTrailerModal');
            const frame = document.getElementById('movieTrailerFrame');
            const openButton = document.getElementById('movieTrailerOpen');
            const closeButton = document.getElementById('movieTrailerClose');
            const videoUrl = 'https://www.youtube.com/embed/<?= htmlspecialchars($trailerVideoId, ENT_QUOTES, 'UTF-8') ?>?autoplay=1&rel=0';
            const close = () => {
                modal.hidden = true;
                frame.src = '';
                openButton.focus();
            };
            openButton.addEventListener('click', () => {
                modal.hidden = false;
                frame.src = videoUrl;
                closeButton.focus();
            });
            closeButton.addEventListener('click', close);
            modal.addEventListener('click', (event) => {
                if (event.target === modal) close();
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !modal.hidden) close();
            });
        })();
    </script>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
