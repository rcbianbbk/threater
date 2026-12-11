<?php
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

$page_title = "Cine-Hub";
include 'db.php';
date_default_timezone_set('Asia/Kathmandu');

// Start the session if it has not already been started.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

theaterRequireActiveUser($conn);
include 'includes/header.php';

date_default_timezone_set('Asia/Kathmandu');
$theater_timezone = new DateTimeZone('Asia/Kathmandu');
$theater_now = new DateTimeImmutable('now', $theater_timezone);
$booking_window = theaterGetRollingBookingWindow($theater_now);
$theater_today = $booking_window['start'];
$booking_window_start = $booking_window['start'];
$booking_window_end = $booking_window['end'];
$active_schedule_movie_ids = [];
$advance_schedule_movie_ids = [];
$schedule_price_by_movie = [];
$active_schedule_stmt = $conn->prepare("SELECT show_id, movie_id, show_date,
        TIME_FORMAT(show_time, '%H:%i') AS show_time, ticket_price, screen_name, seat_layout,
        advance_booking_enabled, booking_open_date, booking_close_date
    FROM shows
    WHERE show_date >= ?
      AND LOWER(TRIM(COALESCE(status, ''))) IN ('active', 'scheduled')
    ORDER BY show_date, show_time");
$active_schedule_stmt->bind_param('s', $booking_window_start);
$active_schedule_stmt->execute();
$active_schedule_result = $active_schedule_stmt->get_result();
while ($schedule_row = $active_schedule_result->fetch_assoc()) {
    $schedule_time = (string)$schedule_row['show_time'];
    if (!theaterShowIsWithinBookingWindow(
            $schedule_row['show_date'],
            $schedule_row['advance_booking_enabled'],
            $schedule_row['booking_open_date'],
            $schedule_row['booking_close_date'],
            $theater_now
        )
        || (float)$schedule_row['ticket_price'] <= 0
        || trim((string)$schedule_row['screen_name']) === ''
        || trim((string)$schedule_row['seat_layout']) === '') {
        continue;
    }
    try {
        theaterParseSeatLayout((string)$schedule_row['seat_layout']);
    } catch (InvalidArgumentException $exception) {
        error_log('Ignoring show with invalid seat layout, show id ' . (int)$schedule_row['show_id']);
        continue;
    }
    if ($schedule_row['show_date'] === $theater_today
        && theaterShowtimeHasPassed($schedule_time, $theater_now) === true) {
        continue;
    }
    $scheduleMovieId = (int)$schedule_row['movie_id'];
    $active_schedule_movie_ids[$scheduleMovieId] = true;
    if ($schedule_row['show_date'] > $theater_today) {
        $advance_schedule_movie_ids[$scheduleMovieId] = true;
    }
    $schedulePrice = (float)$schedule_row['ticket_price'];
    $schedule_price_by_movie[$scheduleMovieId] = isset($schedule_price_by_movie[$scheduleMovieId])
        ? min($schedule_price_by_movie[$scheduleMovieId], $schedulePrice)
        : $schedulePrice;
}
$active_schedule_stmt->close();
$movie_sections = [
    'coming_soon' => [],
    'now_showing' => [],
];
$all_movies = [];
$rating_user_id = (int)($_SESSION['user_id'] ?? 0);
$wishlist_ids = [];
$recently_viewed_movies = [];
$wishlist_csrf = '';
if ($rating_user_id > 0) {
    $wishlist_stmt = $conn->prepare('SELECT movie_id FROM user_movie_wishlist WHERE user_id = ?');
    $wishlist_stmt->bind_param('i', $rating_user_id);
    $wishlist_stmt->execute();
    foreach ($wishlist_stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $wishlist_row) {
        $wishlist_ids[(int)$wishlist_row['movie_id']] = true;
    }
    $wishlist_stmt->close();
    $wishlist_csrf = theaterSessionCsrfToken('wishlist_csrf');

    $recent_stmt = $conn->prepare("SELECT m.*,
            r.average_rating AS display_rating,
            COALESCE(r.rating_count, 0) AS rating_count,
            0 AS booking_count,
            0 AS user_rated
        FROM user_recently_viewed v
        JOIN movies m ON m.id = v.movie_id
        LEFT JOIN (
            SELECT movie_id, AVG(rating) AS average_rating, COUNT(*) AS rating_count
            FROM movie_ratings WHERE is_approved = 1 AND review_status = 'approved' GROUP BY movie_id
        ) r ON r.movie_id = m.id
        WHERE v.user_id = ?
        ORDER BY v.viewed_at DESC
        LIMIT 8");
    $recent_stmt->bind_param('i', $rating_user_id);
    $recent_stmt->execute();
    $recent_rows = $recent_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $recent_stmt->close();
    $recent_seen = [];
    foreach ($recent_rows as $recent_movie) {
        if (!theaterMovieIsUpcoming($recent_movie, $theater_today)
            && !isset($active_schedule_movie_ids[(int)$recent_movie['id']])) {
            continue;
        }
        $recent_key = function_exists('mb_strtolower')
            ? mb_strtolower(preg_replace('/\s+/', ' ', trim((string)$recent_movie['title'])), 'UTF-8')
            : strtolower(preg_replace('/\s+/', ' ', trim((string)$recent_movie['title'])));
        if (isset($recent_seen[$recent_key])) {
            continue;
        }
        $recent_seen[$recent_key] = true;
        $recently_viewed_movies[] = theaterEnrichMovieAssets($conn, $recent_movie);
    }
}

$all_movies_result = $conn->query("SELECT m.*,
    r.average_rating AS display_rating,
    COALESCE(r.rating_count, 0) AS rating_count,
    COALESCE(r.user_rated, 0) AS user_rated,
    COALESCE(b.booking_count, 0) AS booking_count
    FROM movies m
    LEFT JOIN (
        SELECT movie_id,
            AVG(CASE WHEN is_approved = 1 AND review_status = 'approved' THEN rating END) AS average_rating,
            SUM(CASE WHEN is_approved = 1 AND review_status = 'approved' THEN 1 ELSE 0 END) AS rating_count,
            SUM(CASE WHEN user_id = {$rating_user_id} THEN 1 ELSE 0 END) AS user_rated
        FROM movie_ratings
        GROUP BY movie_id
    ) r ON r.movie_id = m.id
    LEFT JOIN (
        SELECT movie_id, COUNT(*) AS booking_count
        FROM bookings
        WHERE LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled')
          AND LOWER(TRIM(COALESCE(payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')
        GROUP BY movie_id
    ) b ON b.movie_id = m.id
    ORDER BY m.id DESC");
if ($all_movies_result) {
    $movie_groups = [];
    while ($movie = $all_movies_result->fetch_assoc()) {
        $normalized_title = function_exists('mb_strtolower')
            ? mb_strtolower(trim((string)$movie['title']), 'UTF-8')
            : strtolower(trim((string)$movie['title']));
        $normalized_title = preg_replace('/\s+/', ' ', $normalized_title);
        $movie_groups[$normalized_title][] = $movie;
    }

    foreach ($movie_groups as $movie_group) {
        $movie = $movie_group[0];
        $best_score = -1;
        $best_poster = '';
        $best_trailer = '';
        $rating_total = 0.0;
        $rating_count_total = 0;
        $booking_count_total = 0;
        $user_rated_any = false;

        foreach ($movie_group as $candidate) {
            $poster = theaterMoviePosterUrl($candidate);
            $has_poster = $poster !== 'assets/images/movie-poster-placeholder.svg';
            $trailer = theaterYouTubeVideoId((string)($candidate['trailer_url'] ?? ''));
            $candidate_score = ($has_poster ? 4 : 0)
                + ($trailer !== '' ? 4 : 0)
                + (trim((string)($candidate['description'] ?? '')) !== '' ? 1 : 0)
                + (trim((string)($candidate['release_date'] ?? '')) !== '' ? 1 : 0)
                + (trim((string)($candidate['status'] ?? '')) !== '' ? 1 : 0)
                + ((int)$candidate['booking_count'] > 0 ? 2 : 0)
                + (theaterMovieIsUpcoming($candidate, $theater_today) ? 12 : 0)
                + (in_array(strtolower(trim((string)($candidate['status'] ?? ''))), ['now_showing', 'now showing', 'active'], true) ? 6 : 0)
                + (isset($active_schedule_movie_ids[(int)$candidate['id']]) ? 8 : 0);

            if ($candidate_score > $best_score) {
                $best_score = $candidate_score;
                $movie = $candidate;
            }
            if ($best_poster === '' && $has_poster) {
                $best_poster = $poster;
            }
            if ($best_trailer === '' && $trailer !== '') {
                $best_trailer = (string)$candidate['trailer_url'];
            }

            $candidate_ratings = (int)$candidate['rating_count'];
            $rating_total += (float)$candidate['display_rating'] * $candidate_ratings;
            $rating_count_total += $candidate_ratings;
            $booking_count_total += (int)$candidate['booking_count'];
            $user_rated_any = $user_rated_any || (int)$candidate['user_rated'] > 0;
        }

        if ($best_poster !== '') {
            $movie['poster_url'] = $best_poster;
            $movie['poster_image'] = $best_poster;
        }
        if ($best_trailer !== '') {
            $movie['trailer_url'] = $best_trailer;
        }
        if ($rating_count_total > 0) {
            $movie['display_rating'] = $rating_total / $rating_count_total;
        }
        $movie['rating_count'] = $rating_count_total;
        $movie['booking_count'] = $booking_count_total;
        $movie['user_rated'] = $user_rated_any;

        $movie['booking_count'] = (int)$movie['booking_count'];
        $movie['rating_count'] = (int)$movie['rating_count'];
        $movie['user_rated'] = (int)$movie['user_rated'] > 0;
        if (theaterMovieIsUpcoming($movie, $theater_today)) {
            $movie['_display_group'] = 'coming_soon';
        } elseif (isset($active_schedule_movie_ids[(int)$movie['id']])
            || in_array(strtolower(trim((string)($movie['status'] ?? ''))), ['now_showing', 'now showing', 'active'], true)) {
            $movie['_display_group'] = 'now_showing';
        } else {
            continue;
        }

        $movie['_starting_price'] = $schedule_price_by_movie[(int)$movie['id']] ?? null;
        $all_movies[] = $movie;
        $movie_sections[$movie['_display_group']][] = $movie;
    }
}

$popular_movies = array_values(array_filter($all_movies, static function ($movie) {
    return $movie['booking_count'] > 0;
}));
usort($popular_movies, static function ($first, $second) {
    return $second['booking_count'] <=> $first['booking_count'];
});
$popular_movies = array_slice($popular_movies, 0, 8);

$top_rated_movies = array_values(array_filter($all_movies, static function ($movie) {
    return $movie['rating_count'] > 0;
}));
usort($top_rated_movies, static function ($first, $second) {
    $rating_order = (float)$second['display_rating'] <=> (float)$first['display_rating'];
    return $rating_order !== 0 ? $rating_order : $second['rating_count'] <=> $first['rating_count'];
});
$top_rated_movies = array_slice($top_rated_movies, 0, 8);
$recently_added_movies = $all_movies;
usort($recently_added_movies, static function ($first, $second) {
    return strtotime((string)($second['created_at'] ?? '')) <=> strtotime((string)($first['created_at'] ?? ''));
});
$recently_added_movies = array_slice($recently_added_movies, 0, 8);

$recommended_movies = [];
if ($rating_user_id > 0) {
    $preference_stmt = $conn->prepare("SELECT preferences.genre, COUNT(*) AS preference_count
        FROM (
            SELECT m.genre
            FROM movie_ratings r JOIN movies m ON m.id = r.movie_id
            WHERE r.user_id = ? AND r.rating >= 4 AND r.is_approved = 1 AND r.review_status = 'approved'
            UNION ALL
            SELECT m.genre
            FROM user_movie_wishlist w JOIN movies m ON m.id = w.movie_id
            WHERE w.user_id = ?
        ) preferences
        GROUP BY preferences.genre
        ORDER BY preference_count DESC, preferences.genre ASC
        LIMIT 1");
    $preference_stmt->bind_param('ii', $rating_user_id, $rating_user_id);
    $preference_stmt->execute();
    $preference = $preference_stmt->get_result()->fetch_assoc();
    $preference_stmt->close();

    if ($preference) {
        $preferred_genres = array_values(array_filter(array_map(
            static function ($genre) { return strtolower(trim($genre)); },
            explode('/', str_replace(',', '/', (string)$preference['genre']))
        )));
        foreach ($all_movies as $movie) {
            $movie_genres = array_values(array_filter(array_map(
                static function ($genre) { return strtolower(trim($genre)); },
                explode('/', str_replace(',', '/', (string)$movie['genre']))
            )));
            if (!$movie['user_rated']
                && empty($wishlist_ids[(int)$movie['id']])
                && array_intersect($preferred_genres, $movie_genres)) {
                $recommended_movies[] = $movie;
            }
        }
        usort($recommended_movies, static function ($first, $second) {
            return $second['booking_count'] <=> $first['booking_count'];
        });
        $recommended_movies = array_slice($recommended_movies, 0, 8);
    }
}

$featured_movie = $movie_sections['coming_soon'][0]
    ?? $movie_sections['now_showing'][0]
    ?? null;
$featured_is_coming_soon = $featured_movie && $featured_movie['_display_group'] === 'coming_soon';
$featured_prebook_enabled = $featured_is_coming_soon
    && isset($advance_schedule_movie_ids[(int)$featured_movie['id']])
    && !empty($featured_movie['release_date']);
if ($featured_prebook_enabled) {
    $featured_release = new DateTimeImmutable((string)$featured_movie['release_date'], $theater_timezone);
    $featured_prebook_enabled = $theater_today >= $featured_release->modify('-7 days')->format('Y-m-d');
}
$featured_trailer_url = trim((string)($featured_movie['trailer_url'] ?? ''));
$featured_trailer_video_id = theaterYouTubeVideoId($featured_trailer_url);
$featured_rating = isset($featured_movie['display_rating']) && $featured_movie['display_rating'] !== null
    ? max(0, min(5, (float)$featured_movie['display_rating']))
    : null;
$featured_release_label = '';
if (!empty($featured_movie['release_date'])) {
    $featured_release_timestamp = strtotime($featured_movie['release_date']);
    if ($featured_release_timestamp !== false) {
        $featured_release_label = date('M j, Y', $featured_release_timestamp);
    }
}

// Collect unique genres for filter chips (supports '/' or ',' separators)
$genres = [];
$catalog_languages = [];
$catalog_years = [];
$all_genres_res = $conn->query("SELECT DISTINCT genre FROM movies WHERE genre IS NOT NULL AND genre != ''");
if ($all_genres_res) {
    while($g = $all_genres_res->fetch_assoc()) {
        $normalized = str_replace(',', '/', $g['genre']);
        $parts = explode('/', $normalized);
        foreach($parts as $p) {
            $trimmed = trim($p);
            if ($trimmed && !in_array($trimmed, $genres)) {
                $genres[] = $trimmed;
            }
        }
    }
}
$languages_result = $conn->query("SELECT DISTINCT language FROM movies WHERE language IS NOT NULL AND TRIM(language) <> '' ORDER BY language");
if ($languages_result) {
    while ($language_row = $languages_result->fetch_assoc()) {
        $catalog_languages[] = trim((string)$language_row['language']);
    }
}
$years_result = $conn->query("SELECT DISTINCT YEAR(release_date) AS release_year FROM movies WHERE release_date IS NOT NULL ORDER BY release_year DESC");
if ($years_result) {
    while ($year_row = $years_result->fetch_assoc()) {
        $catalog_years[] = (int)$year_row['release_year'];
    }
}

// Check if user is logged in
$is_logged_in = isset($_SESSION['user_id']) ? 'true' : 'false';

$featured_poster = $featured_movie
    ? theaterMoviePosterUrl($featured_movie)
    : 'assets/images/movie-poster-placeholder.svg';
?>

<main class="home-page">
    <!-- Hero Spotlight Banner -->
    <?php if($featured_movie): ?>
    <section class="container hero-section" style="padding-top: 20px; margin-bottom: 40px;">
        <div class="glass-card hero-spotlight" style="min-height: 440px; display: flex; flex-direction: column; justify-content: flex-end; padding: 40px; position: relative; background-image: linear-gradient(180deg, rgba(12,12,12,0.1) 0%, rgba(12,12,12,0.95) 100%), url('<?= htmlspecialchars($featured_poster, ENT_QUOTES, 'UTF-8') ?>'), url('assets/images/movie-poster-placeholder.svg'); background-position: center, center, center; background-size: cover, cover, cover; background-repeat: no-repeat; border-radius: 16px; border: 1px solid rgba(229,9,20,0.3);">
            
            <div class="hero-badges" style="position: absolute; top: 25px; left: 30px; display: flex; gap: 10px;">
                <span class="<?= $featured_is_coming_soon ? 'hero-preorder-badge' : '' ?>" style="background: rgba(229,9,20,0.9); color: #fff; backdrop-filter: blur(8px); padding: 6px 14px; font-size: 12px; border-radius: 20px; font-weight: 600;">
                    <i class="fa-solid <?= $featured_is_coming_soon ? 'fa-calendar-check' : 'fa-fire' ?>" style="color: #ffd700; margin-right: 4px;"></i>
                    <?= $featured_is_coming_soon ? 'PRE-ORDER' : 'NOW SHOWING' ?>
                </span>
                <?php if ($featured_is_coming_soon): ?>
                    <span class="hero-release-badge"><i class="fa-regular fa-calendar"></i> <?= $featured_release_label ? 'Releases ' . htmlspecialchars($featured_release_label) : 'Coming Soon' ?></span>
                <?php endif; ?>
                <span class="movie-rating-badge">
                    <?php if ($featured_rating !== null): ?>
                        <span class="movie-rating-stars"><?= theaterRatingStarsHtml($featured_rating) ?></span>
                        <span><?= number_format($featured_rating, 1) ?>/5 · <?= (int)($featured_movie['rating_count'] ?? 0) ?> reviews</span>
                    <?php else: ?>
                        <span class="movie-rating-stars">Not rated yet</span>
                    <?php endif; ?>
                </span>
            </div>

            <div class="hero-copy" style="max-width: 680px; position: relative; z-index: 2;">
                <p style="color: #ffd700; font-weight: 700; text-transform: uppercase; letter-spacing: 1.5px; font-size: 13px; margin-bottom: 8px;">
                    <?= htmlspecialchars($featured_movie['genre']) ?> • <?= (int)$featured_movie['duration'] ?> Mins
                </p>
                <h1 style="font-size: clamp(28px, 4vw, 46px); color: #fff; margin-bottom: 14px; line-height: 1.15; font-weight: 800;">
                    <?= htmlspecialchars($featured_movie['title']) ?>
                </h1>
                <p style="color: #b3b3b3; font-size: 15px; line-height: 1.6; margin-bottom: 24px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                    <?= htmlspecialchars($featured_movie['description'] ?: 'Movie description is not available yet.') ?>
                </p>
                <?php if ($featured_is_coming_soon): ?>
                    <p class="hero-preorder-note">Pre-order tickets<?= $featured_release_label ? ' · Releases ' . htmlspecialchars($featured_release_label) : '' ?></p>
                <?php endif; ?>
                
                <div class="hero-ctas" style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center;">
                    <a href="movie.php?id=<?= (int)$featured_movie['id'] ?>" class="btn btn-outline btn-lg"><i class="fa-solid fa-circle-info"></i> Movie details</a>
                    <?php if ($featured_is_coming_soon): ?>
                        <?php if ($featured_prebook_enabled): ?>
                            <a href="book.php?movie_id=<?= (int)$featured_movie['id'] ?>&amp;embed=1&amp;mode=preorder" class="btn btn-accent btn-lg" data-index-booking data-movie-title="<?= htmlspecialchars($featured_movie['title'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Pre-book <?= htmlspecialchars($featured_movie['title'], ENT_QUOTES, 'UTF-8') ?>" style="background: #e50914; color: #fff; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 700; text-decoration: none;">
                                <i class="fa-solid fa-ticket"></i> PRE-BOOK
                            </a>
                        <?php else: ?>
                            <span class="movie-notify-label" role="status"><i class="fa-regular fa-clock"></i> COMING SOON</span>
                        <?php endif; ?>
                    <?php elseif (!empty($featured_movie['_starting_price'])): ?>
                        <a href="book.php?movie_id=<?= (int)$featured_movie['id'] ?>&amp;embed=1" class="btn btn-accent btn-lg" data-index-booking data-movie-title="<?= htmlspecialchars($featured_movie['title'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Book tickets for <?= htmlspecialchars($featured_movie['title'], ENT_QUOTES, 'UTF-8') ?>" style="background: #e50914; color: #fff; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 700; text-decoration: none;">
                            <i class="fa-solid fa-ticket"></i> BOOK TICKETS
                        </a>
                    <?php else: ?>
                        <span class="movie-notify-label" role="status">Schedule pending</span>
                    <?php endif; ?>
                    <?php if ($featured_trailer_video_id !== ''): ?>
                        <button type="button" data-trailer-title="<?= htmlspecialchars($featured_movie['title'], ENT_QUOTES, 'UTF-8') ?>" data-trailer-url="<?= htmlspecialchars($featured_trailer_url, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline btn-lg" style="backdrop-filter: blur(10px); background: rgba(255,255,255,0.08); color: #fff; border: 1px solid rgba(255,255,255,0.2); padding: 12px 24px; border-radius: 8px; cursor: pointer;">
                            <i class="fa-solid fa-play" style="color: #e50914;"></i> Watch Trailer
                        </button>
                    <?php else: ?>
                        <span class="movie-trailer-coming">Trailer Coming Soon</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- Search & Filter Controls -->
    <section class="container explore-section" id="movies" style="margin-bottom: 30px;">
        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 20px; margin-bottom: 25px;">
            <div class="explore-heading">
                <h2 style="font-size: 28px; margin-bottom: 4px; color: #fff;">Explore Movies</h2>
                <p style="color: #999; font-size: 14px;">Select your movie, choose your seats, and enjoy the show</p>
            </div>

            <!-- Live Search Bar -->
            <div class="movie-search-wrap" style="position: relative; min-width: 280px; max-width: 380px; width: 100%;">
                <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: #777;"></i>
                <input type="search" id="movieSearch" placeholder="Search by title, genre, or language..." aria-label="Search movies by title, genre, or language" style="width: 100%; padding: 12px 16px 12px 42px; background: #141414; border: 1px solid rgba(255,255,255,0.15); color: #fff; border-radius: 30px; outline: none;">
            </div>
        </div>
        <div class="catalog-filter-toolbar" role="group" aria-label="Filter and sort movies">
            <label>Rating <select id="ratingFilter"><option value="">Any rating</option><option value="4">4+ stars</option><option value="3">3+ stars</option></select></label>
            <label>Year <select id="yearFilter"><option value="">Any year</option><?php foreach ($catalog_years as $year): ?><option value="<?= (int)$year ?>"><?= (int)$year ?></option><?php endforeach; ?></select></label>
            <label>Language <select id="languageFilter"><option value="">Any language</option><?php foreach ($catalog_languages as $language): ?><option value="<?= htmlspecialchars($language, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($language, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></label>
            <label>Availability <select id="availabilityFilter"><option value="">All movies</option><option value="now_showing">Now Showing</option><option value="coming_soon">Coming Soon</option></select></label>
            <label>Sort <select id="movieSort"><option value="latest">Latest</option><option value="popular">Popular</option><option value="top-rated">Top Rated</option></select></label>
        </div>

        <!-- Filter Chips -->
        <div class="genre-filters" style="display: flex; gap: 10px; overflow-x: auto; padding-bottom: 10px; margin-bottom: 25px;">
            <button class="genre-filter-btn is-active" data-genre-filter="All" type="button">All genres</button>
            <?php foreach(array_slice($genres, 0, 8) as $index => $gn): ?>
                <button class="genre-filter-btn" data-genre-filter="<?= htmlspecialchars($gn, ENT_QUOTES, 'UTF-8') ?>" type="button">
                    <?= htmlspecialchars($gn) ?>
                </button>
            <?php endforeach; ?>
        </div>
    </section>

    <?php
    $collection_sections = [
        ['id' => 'popular', 'title' => 'Trending Movies', 'subtitle' => 'Ranked using real, non-cancelled ticket bookings.', 'movies' => $popular_movies],
        ['id' => 'top-rated', 'title' => 'Top Rated Movies', 'subtitle' => 'Rated using approved customer reviews only.', 'movies' => $top_rated_movies],
        ['id' => 'recommended', 'title' => 'Picked for you', 'subtitle' => 'More films from genres you have rated highly.', 'movies' => $recommended_movies],
        ['id' => 'recently-viewed', 'title' => 'Recently Viewed', 'subtitle' => 'Your private recent movie history on this account.', 'movies' => $recently_viewed_movies],
        ['id' => 'recently-added', 'title' => 'Recently Added', 'subtitle' => 'Latest unique movie records added to the catalog.', 'movies' => $recently_added_movies],
    ];
    foreach ($collection_sections as $collection):
        if (!$collection['movies']) {
            continue;
        }
    ?>
        <section class="container home-collection" id="<?= htmlspecialchars($collection['id'], ENT_QUOTES, 'UTF-8') ?>">
            <div class="home-collection-heading">
                <div>
                    <p class="home-eyebrow"><span></span> CURATED FOR THE BIG SCREEN</p>
                    <h2><?= htmlspecialchars($collection['title'], ENT_QUOTES, 'UTF-8') ?></h2>
                    <p><?= htmlspecialchars($collection['subtitle'], ENT_QUOTES, 'UTF-8') ?></p>
                </div>
                <a href="#movies" class="home-collection-link">Explore all movies <i class="fa-solid fa-arrow-right"></i></a>
            </div>
            <div class="home-collection-grid">
                <?php foreach ($collection['movies'] as $collection_movie):
                    $collection_poster = theaterMoviePosterUrl($collection_movie);
                    $collection_rating = isset($collection_movie['display_rating'])
                        ? max(0, min(5, (float)$collection_movie['display_rating']))
                        : null;
                ?>
                    <a class="home-collection-card" href="movie.php?id=<?= (int)$collection_movie['id'] ?>">
                        <div class="home-collection-poster">
                            <img src="<?= htmlspecialchars($collection_poster, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($collection_movie['title'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy" onerror="this.onerror=null;this.src='assets/images/movie-poster-placeholder.svg'">
                            <span class="home-collection-score"><?= $collection_rating === null ? 'Not rated' : '<i class="fa-solid fa-star"></i> ' . number_format($collection_rating, 1) ?></span>
                            <span class="home-collection-open"><i class="fa-solid fa-arrow-up-right-from-square"></i> View film</span>
                        </div>
                        <div class="home-collection-copy">
                            <h3><?= htmlspecialchars($collection_movie['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <p><?= htmlspecialchars(trim(explode('/', str_replace(',', '/', (string)$collection_movie['genre']))[0]), ENT_QUOTES, 'UTF-8') ?> <span>·</span> <?= (int)$collection_movie['duration'] ?> min</p>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>

    <!-- Now Showing and Coming Soon -->
    <section class="container movie-grid-section" style="margin-bottom: 60px;">
        <div id="moviesGrid" style="display:flex; flex-direction:column; gap:28px;">
            <?php
            $display_sections = [
                ['key' => 'coming_soon', 'title' => 'Coming Soon', 'subtitle' => 'Reserve seats for upcoming releases.', 'movies' => $movie_sections['coming_soon']],
                ['key' => 'now_showing', 'title' => 'Now Showing', 'subtitle' => 'Choose a movie and a remaining showtime.', 'movies' => $movie_sections['now_showing']],
            ];
            $has_display_movies = false;
            foreach ($display_sections as $display_section):
                if (!$display_section['movies']) {
                    continue;
                }
                $has_display_movies = true;
            ?>
                <section class="movie-group" id="<?= $display_section['key'] === 'now_showing' ? 'now-showing' : 'coming-soon' ?>" data-movie-group="<?= htmlspecialchars($display_section['key'], ENT_QUOTES, 'UTF-8') ?>">
                    <div class="movie-group-heading">
                        <div>
                            <h2><?= htmlspecialchars($display_section['title'], ENT_QUOTES, 'UTF-8') ?></h2>
                            <p><?= htmlspecialchars($display_section['subtitle'], ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                        <span><?= count($display_section['movies']) ?> titles</span>
                    </div>
                    <div class="movie-group-grid">
                        <?php foreach ($display_section['movies'] as $m):
                            $is_coming_soon = $display_section['key'] === 'coming_soon';
                            $poster = theaterMoviePosterUrl($m);
                            $rating = isset($m['display_rating']) && $m['display_rating'] !== null
                                ? max(0, min(5, (float)$m['display_rating']))
                                : null;
                            $primary_genre = trim(explode('/', str_replace(',', '/', (string)$m['genre']))[0]);
                            $release_label = '';
                            if (!empty($m['release_date'])) {
                                $release_timestamp = strtotime($m['release_date']);
                                if ($release_timestamp !== false) {
                                    $release_label = date('M j, Y', $release_timestamp);
                                }
                            }
                            $trailer_url = trim((string)($m['trailer_url'] ?? ''));
                            $trailer_video_id = theaterYouTubeVideoId($trailer_url);
                            $movie_language = trim((string)($m['language'] ?? ''));
                            $movie_year = !empty($m['release_date']) ? date('Y', strtotime((string)$m['release_date'])) : '';
                            $movie_status_filter = $is_coming_soon ? 'coming_soon' : 'now_showing';
                            $movie_description = trim((string)($m['description'] ?? ''));
                            if (strlen($movie_description) > 160) {
                                $movie_description = substr($movie_description, 0, 157) . '...';
                            }
                            $prebook_enabled = $is_coming_soon
                                && isset($advance_schedule_movie_ids[(int)$m['id']])
                                && !empty($m['release_date']);
                            if ($prebook_enabled) {
                                $release = new DateTimeImmutable((string)$m['release_date'], $theater_timezone);
                                $prebook_enabled = $theater_today >= $release->modify('-7 days')->format('Y-m-d');
                            }
                        ?>
                            <article class="movie-card premium-movie-card" role="link" tabindex="0" data-detail-url="movie.php?id=<?= (int)$m['id'] ?>" onclick="if (!event.target.closest('a,button,form,input')) window.location.href=this.dataset.detailUrl;" onkeydown="if ((event.key==='Enter'||event.key===' ') && event.target===this) { event.preventDefault(); window.location.href=this.dataset.detailUrl; }" data-movie-id="<?= (int)$m['id'] ?>" data-title="<?= htmlspecialchars(mb_strtolower((string)$m['title'], 'UTF-8'), ENT_QUOTES, 'UTF-8') ?>" data-genre="<?= htmlspecialchars(mb_strtolower((string)$m['genre'], 'UTF-8'), ENT_QUOTES, 'UTF-8') ?>" data-language="<?= htmlspecialchars(mb_strtolower($movie_language, 'UTF-8'), ENT_QUOTES, 'UTF-8') ?>" data-rating="<?= $rating === null ? '' : number_format($rating, 1, '.', '') ?>" data-year="<?= htmlspecialchars($movie_year, ENT_QUOTES, 'UTF-8') ?>" data-status="<?= $movie_status_filter ?>" data-popularity="<?= (int)$m['booking_count'] ?>" data-added="<?= htmlspecialchars((string)($m['created_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                <div class="movie-poster-wrap">
                                    <img class="movie-poster-image" src="<?= htmlspecialchars($poster, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($m['title'], ENT_QUOTES, 'UTF-8') ?>" width="600" height="900" loading="lazy" decoding="async" onerror="this.onerror=null;this.src='assets/images/movie-poster-placeholder.svg'">
                                    <div style="position:absolute; top:12px; left:12px; right:12px; display:flex; justify-content:space-between; align-items:center; gap:6px;">
                                        <span class="movie-status-badge <?= $is_coming_soon ? 'coming-soon' : '' ?>" style="background:<?= $is_coming_soon ? 'rgba(245,158,11,0.95)' : 'rgba(229,9,20,0.9)' ?>; color:#fff; padding:4px 10px; font-size:10px; font-weight:bold; border-radius:4px;">
                                            <?= $is_coming_soon ? 'COMING SOON' : 'NOW SHOWING' ?>
                                        </span>
                                        <span class="movie-rating-badge movie-card-rating">
                                            <?php if ($rating !== null): ?><span class="movie-rating-stars"><?= theaterRatingStarsHtml($rating) ?></span><span><?= number_format($rating, 1) ?>/5</span><small><?= (int)($m['rating_count'] ?? 0) ?> reviews</small><?php else: ?><span>Not rated</span><?php endif; ?>
                                        </span>
                                    </div>
                                    <?php if ($is_coming_soon): ?>
                                        <div class="movie-preorder-ribbon">
                                            <strong><?= isset($advance_schedule_movie_ids[(int)$m['id']]) ? 'ADVANCE BOOKING' : 'COMING SOON' ?></strong>
                                            <span><?= $release_label ? 'Releases ' . htmlspecialchars($release_label, ENT_QUOTES, 'UTF-8') : 'Coming Soon' ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="premium-movie-body">
                                    <div>
                                        <h3 class="premium-movie-title"><a class="movie-title-link" href="movie.php?id=<?= (int)$m['id'] ?>"><?= htmlspecialchars($m['title'], ENT_QUOTES, 'UTF-8') ?></a></h3>
                                        <div class="premium-movie-meta">
                                            <span><?= htmlspecialchars($primary_genre, ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php if ($movie_year !== ''): ?><span>· <?= htmlspecialchars($movie_year, ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                                            <span><i class="fa-regular fa-clock"></i> <?= (int)$m['duration'] ?>m</span>
                                            <?php if (!empty($m['age_rating'])): ?><span><?= htmlspecialchars((string)$m['age_rating'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                                        </div>
                                        <p class="premium-movie-description"><?= htmlspecialchars($movie_description !== '' ? $movie_description : 'Movie description is not available yet.', ENT_QUOTES, 'UTF-8') ?></p>
                                    </div>

                                    <div class="movie-price-actions">
                                        <div class="premium-movie-price">
                                            <?php if ($m['_starting_price'] !== null): ?><small>From Rs.</small> <?= number_format((float)$m['_starting_price'], 2) ?><?php else: ?><small>Schedule pending</small><?php endif; ?>
                                        </div>
                                        <div style="display:flex; gap:6px;">
                                            <?php if ($trailer_video_id !== ''): ?>
                                                <button type="button" data-trailer-title="<?= htmlspecialchars($m['title'], ENT_QUOTES, 'UTF-8') ?>" data-trailer-url="<?= htmlspecialchars($trailer_url, ENT_QUOTES, 'UTF-8') ?>" class="movie-trailer-button" title="Watch Trailer" aria-label="Watch trailer for <?= htmlspecialchars($m['title'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <i class="fa-solid fa-play" style="color:#e50914;"></i>
                                                </button>
                                            <?php else: ?>
                                                <span class="movie-trailer-coming">Trailer Coming Soon</span>
                                            <?php endif; ?>
                                            <a href="rate_movie.php?movie_id=<?= (int)$m['id'] ?>" onclick="return handleProtected(event, this.href)" class="movie-review-link" aria-label="Rate <?= htmlspecialchars($m['title'], ENT_QUOTES, 'UTF-8') ?>">
                                                <i class="fa-regular fa-star"></i> Rate
                                            </a>
                                            <?php if ($is_coming_soon): ?>
                                                <?php if ($prebook_enabled): ?>
                                                    <a class="movie-book-button" href="book.php?movie_id=<?= (int)$m['id'] ?>&amp;embed=1&amp;mode=preorder" data-index-booking data-movie-title="<?= htmlspecialchars($m['title'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Pre-book <?= htmlspecialchars($m['title'], ENT_QUOTES, 'UTF-8') ?>">
                                                        <i class="fa-solid fa-ticket"></i> PRE-BOOK
                                                    </a>
                                                <?php else: ?>
                                                    <span class="movie-notify-label" role="status"><i class="fa-regular fa-clock"></i> Coming Soon</span>
                                                <?php endif; ?>
                                            <?php elseif ($m['_starting_price'] !== null): ?>
                                                <a class="movie-book-button" href="book.php?movie_id=<?= (int)$m['id'] ?>&amp;embed=1" data-index-booking data-movie-title="<?= htmlspecialchars($m['title'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Book tickets for <?= htmlspecialchars($m['title'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <i class="fa-solid fa-ticket"></i> BOOK TICKETS
                                                </a>
                                            <?php else: ?>
                                                <span class="movie-notify-label" role="status">Schedule pending</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($rating_user_id > 0): ?>
                                            <form class="wishlist-card-form" method="post" action="wishlist_action.php">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($wishlist_csrf, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="movie_id" value="<?= (int)$m['id'] ?>">
                                                <input type="hidden" name="action" value="toggle">
                                                <input type="hidden" name="return_to" value="index.php#movies">
                                                <button type="submit" class="wishlist-toggle <?= isset($wishlist_ids[(int)$m['id']]) ? 'is-saved' : '' ?>" aria-label="<?= isset($wishlist_ids[(int)$m['id']]) ? 'Remove from wishlist' : 'Add to wishlist' ?>" aria-pressed="<?= isset($wishlist_ids[(int)$m['id']]) ? 'true' : 'false' ?>"><i class="<?= isset($wishlist_ids[(int)$m['id']]) ? 'fa-solid' : 'fa-regular' ?> fa-heart"></i></button>
                                            </form>
                                        <?php else: ?>
                                            <button type="button" class="wishlist-toggle" onclick="openAuthPrompt('wishlist.php')" aria-label="Sign in to save movie"><i class="fa-regular fa-heart"></i></button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
            <?php if (!$has_display_movies): ?>
                <div style="text-align:center; padding:60px 20px; background:#141414; border-radius:12px;">
                    <i class="fa-solid fa-film" style="font-size:40px; color:#555; margin-bottom:12px;"></i>
                    <h3 style="color:#fff;">No Movies Available</h3>
                </div>
            <?php endif; ?>
        </div>
        <div id="noSearchMatches" style="display:none; text-align:center; padding:50px; background:#141414; border-radius:12px; margin-top:20px;">
            <h3 style="color: #fff;">No matching movies found</h3>
        </div>
    </section>
</main>

<style>
.movie-booking-modal[hidden] { display: none; }
.movie-booking-modal {
    position: fixed;
    inset: 0;
    z-index: 100200;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
    background: rgba(3, 5, 10, .88);
    backdrop-filter: blur(10px);
    opacity: 0;
    visibility: hidden;
    transition: opacity .18s ease, visibility .18s ease;
}
.movie-booking-modal.is-open { opacity: 1; visibility: visible; }
.movie-booking-dialog {
    width: min(1280px, 100%);
    max-height: 94vh;
    overflow: hidden;
    border: 1px solid rgba(212, 175, 55, .55);
    border-radius: 18px;
    background: #080b12;
    box-shadow: 0 28px 90px rgba(0, 0, 0, .8);
    transform: translateY(12px);
    transition: transform .18s ease;
}
.movie-booking-modal.is-open .movie-booking-dialog { transform: translateY(0); }
.movie-booking-heading {
    min-height: 58px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 18px;
    color: #fff;
    border-bottom: 1px solid rgba(212, 175, 55, .25);
}
.movie-booking-heading h2 { margin: 0; font-size: 17px; }
.movie-booking-close {
    width: 38px;
    height: 38px;
    border: 1px solid rgba(212, 175, 55, .35);
    border-radius: 50%;
    background: transparent;
    color: #f5d36a;
    font-size: 20px;
    cursor: pointer;
}
.movie-booking-frame-wrap { position: relative; }
.movie-booking-frame {
    display: block;
    width: 100%;
    height: min(84vh, 920px);
    border: 0;
    background: #080b12;
}
.movie-booking-loading {
    position: absolute;
    inset: 0;
    display: grid;
    place-items: center;
    color: #f5d36a;
    background: #080b12;
}
.movie-booking-loading[hidden] { display: none; }
@media (max-width: 700px) {
    .movie-booking-modal { padding: 6px; }
    .movie-booking-dialog { max-height: 98vh; border-radius: 12px; }
    .movie-booking-frame { height: 88vh; }
    .movie-booking-heading h2 { font-size: 14px; }
}
</style>

<div id="movieBookingModal" class="movie-booking-modal" role="dialog" aria-modal="true" aria-labelledby="movieBookingTitle" aria-hidden="true" hidden>
    <section class="movie-booking-dialog">
        <div class="movie-booking-heading">
            <h2 id="movieBookingTitle">Book movie tickets</h2>
            <button type="button" class="movie-booking-close" id="closeMovieBooking" aria-label="Close booking">×</button>
        </div>
        <div class="movie-booking-frame-wrap">
            <div class="movie-booking-loading" id="movieBookingLoading" role="status">Loading live showtimes and seats…</div>
            <iframe id="movieBookingFrame" class="movie-booking-frame" src="about:blank" title="Movie booking and seat selection"></iframe>
        </div>
    </section>
</div>

<!-- Trailer Modal Popup -->
<div id="trailerModal" style="display: none; position: fixed; inset: 0; width: 100%; height: 100%; padding: 16px; box-sizing: border-box; overflow-y: auto; background: rgba(0,0,0,0.85); z-index: 99999; align-items: center; justify-content: center; backdrop-filter: blur(8px);">
    <div style="position: relative; width: 100%; max-width: 800px; max-height: 90vh; background: #141414; border: 1px solid rgba(229,9,20,0.4); border-radius: 12px; overflow-y: auto;">
        <div style="padding: 14px 20px; background: #1f1f1f; display: flex; justify-content: space-between; align-items: center;">
            <h3 id="trailerTitle" style="color: #fff; font-size: 16px; margin: 0;">Movie Trailer</h3>
            <button type="button" onclick="closeTrailer()" aria-label="Close trailer" style="background: transparent; border: none; color: #fff; font-size: 20px; cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div style="position: relative; padding-bottom: 56.25%; height: 0; overflow: hidden;">
            <iframe id="trailerIframe" src="" title="Movie trailer" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; border: 0;" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>
        </div>
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; padding:12px 16px; color:#aaa; font-size:13px;">
            <span id="trailerFallbackMessage">If playback is unavailable, watch the trailer on YouTube.</span>
            <a id="watchOnYouTubeLink" href="https://www.youtube.com" target="_blank" rel="noopener noreferrer" style="color:#ffd700; font-weight:700;">Watch on YouTube</a>
        </div>
    </div>
</div>

<div class="auth-prompt-overlay" id="authPromptModal" role="dialog" aria-modal="true" aria-labelledby="authPromptTitle" aria-describedby="authPromptMessage" hidden>
    <section class="auth-prompt-card">
        <button type="button" class="auth-prompt-close" id="authPromptClose" aria-label="Close sign-in prompt"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        <span class="auth-prompt-icon"><i class="fa-solid fa-ticket" aria-hidden="true"></i></span>
        <p class="home-eyebrow"><span></span> YOUR CINEMA EXPERIENCE</p>
        <h2 id="authPromptTitle">Sign in to Continue</h2>
        <p id="authPromptMessage">Join our cinema experience to book tickets, manage your bookings, and enjoy exclusive features.</p>
        <div class="auth-prompt-actions">
            <a class="btn btn-primary" id="authPromptLogin" href="<?= htmlspecialchars(theaterUrl('login.php'), ENT_QUOTES, 'UTF-8') ?>">Sign In</a>
            <a class="btn btn-outline" id="authPromptSignup" href="<?= htmlspecialchars(theaterUrl('signup.php'), ENT_QUOTES, 'UTF-8') ?>">Create Account</a>
        </div>
    </section>
</div>

<div id="ageWarningModal" class="age-warning-overlay" role="dialog" aria-modal="true" aria-labelledby="ageWarningTitle" style="display:none;">
    <section class="age-warning-dialog">
        <span class="age-warning-icon"><i class="fa-solid fa-ticket" aria-hidden="true"></i></span>
        <p class="home-eyebrow"><span></span> BEFORE YOU BOOK</p>
        <h2 id="ageWarningTitle">Check the film’s age guidance</h2>
        <p>Please make sure this movie is suitable for everyone attending. You can review the screening details before selecting seats.</p>
        <div>
            <button type="button" class="btn btn-primary" id="confirmAgeBtn"><i class="fa-solid fa-arrow-right"></i> Continue to screening</button>
            <button type="button" class="age-warning-cancel" onclick="closeAgeWarning()">Not now</button>
        </div>
    </section>
</div>

<script>
const isLoggedIn = <?= $is_logged_in ?>;
let pendingBookingUrl = '';
const movieBookingModal = document.getElementById('movieBookingModal');
const movieBookingFrame = document.getElementById('movieBookingFrame');
const movieBookingLoading = document.getElementById('movieBookingLoading');
let movieBookingReturnFocus = null;
let movieBookingCloseTimer = null;

function openIndexBooking(event, link) {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    const destination = new URL(link.href, window.location.href);
    if (destination.origin !== window.location.origin) return;

    const localTarget = destination.pathname + destination.search + destination.hash;
    if (!isLoggedIn) {
        openAuthPrompt(localTarget);
        return;
    }

    window.clearTimeout(movieBookingCloseTimer);
    movieBookingReturnFocus = link;
    document.getElementById('movieBookingTitle').textContent = 'Book tickets · ' + (link.dataset.movieTitle || 'Selected movie');
    movieBookingLoading.hidden = false;
    movieBookingModal.hidden = false;
    movieBookingModal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    movieBookingFrame.onload = () => { movieBookingLoading.hidden = true; };
    window.requestAnimationFrame(() => movieBookingModal.classList.add('is-open'));
    movieBookingFrame.src = destination.pathname + destination.search;
    document.getElementById('closeMovieBooking').focus();
}

function closeIndexBooking() {
    if (movieBookingModal.hidden) return;
    movieBookingModal.classList.remove('is-open');
    movieBookingModal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
    movieBookingCloseTimer = window.setTimeout(() => {
        movieBookingModal.hidden = true;
        movieBookingFrame.src = 'about:blank';
        if (movieBookingReturnFocus && movieBookingReturnFocus.isConnected) movieBookingReturnFocus.focus();
    }, 180);
}

document.querySelectorAll('[data-index-booking]').forEach((link) => {
    link.addEventListener('click', (event) => openIndexBooking(event, link));
});
document.getElementById('closeMovieBooking').addEventListener('click', closeIndexBooking);
movieBookingModal.addEventListener('click', (event) => {
    if (event.target === movieBookingModal) closeIndexBooking();
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !movieBookingModal.hidden) closeIndexBooking();
});

function showCatalogToast(message) {
    let toast = document.getElementById('catalogToast');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'catalogToast';
        toast.className = 'catalog-toast';
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');
        document.body.appendChild(toast);
    }
    toast.textContent = message;
    toast.classList.add('is-visible');
    window.clearTimeout(toast.hideTimer);
    toast.hideTimer = window.setTimeout(() => toast.classList.remove('is-visible'), 2600);
}

function handleBooking(event, targetUrl) {
    event.preventDefault();
    pendingBookingUrl = targetUrl;

    if (!isLoggedIn) {
        const bookingUrl = new URL(targetUrl, window.location.href);
        if (bookingUrl.origin !== window.location.origin) {
            return false;
        }
        const localTarget = bookingUrl.pathname + bookingUrl.search + bookingUrl.hash;
        openAuthPrompt(localTarget);
        return false;
    }

    document.getElementById('ageWarningModal').style.display = 'grid';
    return false;
}

function handleProtected(event, targetUrl) {
    if (isLoggedIn) return true;
    event.preventDefault();
    const destination = new URL(targetUrl, window.location.href);
    if (destination.origin !== window.location.origin) return false;
    openAuthPrompt(destination.pathname + destination.search + destination.hash);
    return false;
}

const authPrompt = document.getElementById('authPromptModal');
const authPromptClose = document.getElementById('authPromptClose');
const authPromptLogin = document.getElementById('authPromptLogin');
const authPromptSignup = document.getElementById('authPromptSignup');
let authPromptReturnFocus = null;
let authPromptCloseTimer = null;
function openAuthPrompt(destination) {
    window.clearTimeout(authPromptCloseTimer);
    authPromptReturnFocus = document.activeElement;
    const redirect = encodeURIComponent(destination);
    authPromptLogin.href = 'login.php?redirect=' + redirect;
    authPromptSignup.href = 'signup.php?redirect=' + redirect;
    authPrompt.hidden = false;
    window.requestAnimationFrame(() => authPrompt.classList.add('is-open'));
    authPromptClose.focus();
}
function closeAuthPrompt() {
    authPrompt.classList.remove('is-open');
    authPromptCloseTimer = window.setTimeout(() => {
        authPrompt.hidden = true;
        if (authPromptReturnFocus && typeof authPromptReturnFocus.focus === 'function') {
            authPromptReturnFocus.focus();
        }
    }, 240);
}
authPrompt.addEventListener('click', (event) => {
    if (event.target === authPrompt) closeAuthPrompt();
});
authPromptClose.addEventListener('click', closeAuthPrompt);
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !authPrompt.hidden) closeAuthPrompt();
    if (event.key === 'Tab' && !authPrompt.hidden) {
        const focusable = [authPromptClose, authPromptLogin, authPromptSignup];
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }
});

document.getElementById('confirmAgeBtn').addEventListener('click', function() {
    document.getElementById('ageWarningModal').style.display = 'none';
    if (pendingBookingUrl) {
        window.location.href = pendingBookingUrl;
    }
});

function closeAgeWarning() {
    document.getElementById('ageWarningModal').style.display = 'none';
    pendingBookingUrl = '';
}

let currentGenre = 'All';

function filterGenre(genre, btnElement) {
    currentGenre = genre;
    document.querySelectorAll('.genre-filter-btn').forEach(btn => {
        btn.classList.toggle('is-active', btn === btnElement);
    });
    filterMovies();
}

document.querySelectorAll('.genre-filter-btn').forEach((button) => {
    button.addEventListener('click', () => filterGenre(button.dataset.genreFilter, button));
});

document.getElementById('movieSearch').addEventListener('input', filterMovies);
['ratingFilter', 'yearFilter', 'languageFilter', 'availabilityFilter', 'movieSort'].forEach((id) => {
    document.getElementById(id).addEventListener('change', filterMovies);
});

document.querySelectorAll('[data-trailer-url]').forEach((button) => {
    button.addEventListener('click', () => openTrailer(button.dataset.trailerTitle, button.dataset.trailerUrl));
});

document.addEventListener('submit', async (event) => {
    const form = event.target.closest('.wishlist-card-form');
    if (!form) return;
    event.preventDefault();
    const button = form.querySelector('button');
    button.disabled = true;
    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: { 'Accept': 'application/json' },
            body: new FormData(form),
            credentials: 'same-origin'
        });
        const result = await response.json();
        if (!response.ok || !result || typeof result.saved !== 'boolean') {
            throw new Error('Wishlist update failed.');
        }
        button.classList.toggle('is-saved', result.saved);
        button.setAttribute('aria-pressed', String(result.saved));
        button.setAttribute('aria-label', result.saved ? 'Remove from wishlist' : 'Add to wishlist');
        button.innerHTML = `<i class="${result.saved ? 'fa-solid' : 'fa-regular'} fa-heart"></i>`;
        form.elements.action.value = 'toggle';
        showCatalogToast(result.saved ? 'Added to your wishlist.' : 'Removed from your wishlist.');
    } catch (error) {
        showCatalogToast('Wishlist could not be updated. Please try again.');
    } finally {
        button.disabled = false;
    }
});

function filterMovies() {
    const query = document.getElementById('movieSearch').value.toLowerCase().trim();
    const minRating = Number(document.getElementById('ratingFilter').value || 0);
    const selectedYear = document.getElementById('yearFilter').value;
    const selectedLanguage = document.getElementById('languageFilter').value.toLowerCase();
    const selectedAvailability = document.getElementById('availabilityFilter').value;
    let cards = document.querySelectorAll('#moviesGrid .movie-card');
    let visibleCount = 0;

    cards.forEach(card => {
        const title = card.dataset.title || '';
        const genre = card.dataset.genre || '';
        const language = card.dataset.language || '';
        const rating = Number(card.dataset.rating || 0);
        const matchQuery = title.includes(query) || genre.includes(query) || language.includes(query);
        const matchGenre = currentGenre === 'All' || genre.includes(currentGenre.toLowerCase());
        const matchRating = minRating === 0 || rating >= minRating;
        const matchYear = selectedYear === '' || card.dataset.year === selectedYear;
        const matchLanguage = selectedLanguage === '' || language === selectedLanguage;
        const matchAvailability = selectedAvailability === '' || card.dataset.status === selectedAvailability;

        if (matchQuery && matchGenre && matchRating && matchYear && matchLanguage && matchAvailability) {
            card.style.display = 'flex';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
    });

    document.querySelectorAll('#moviesGrid .movie-group').forEach(section => {
        const sort = document.getElementById('movieSort').value;
        const groupCards = Array.from(section.querySelectorAll('.movie-card'));
        groupCards.sort((first, second) => {
            if (sort === 'popular') return Number(second.dataset.popularity) - Number(first.dataset.popularity);
            if (sort === 'top-rated') return Number(second.dataset.rating || 0) - Number(first.dataset.rating || 0);
            const addedOrder = (second.dataset.added || '').localeCompare(first.dataset.added || '');
            return addedOrder || Number(second.dataset.movieId || 0) - Number(first.dataset.movieId || 0);
        }).forEach(card => section.querySelector('.movie-group-grid').appendChild(card));
        const hasVisibleCards = Array.from(section.querySelectorAll('.movie-card'))
            .some(card => card.style.display !== 'none');
        section.style.display = hasVisibleCards ? '' : 'none';
    });

    let noMatch = document.getElementById('noSearchMatches');
    if (visibleCount === 0 && cards.length > 0) {
        noMatch.style.display = 'block';
    } else {
        noMatch.style.display = 'none';
    }
}

function openTrailer(title, url) {
    let modal = document.getElementById('trailerModal');
    let iframe = document.getElementById('trailerIframe');
    let titleEl = document.getElementById('trailerTitle');
    let fallbackLink = document.getElementById('watchOnYouTubeLink');
    let fallbackMessage = document.getElementById('trailerFallbackMessage');
    const searchUrl = 'https://www.youtube.com/results?search_query=' + encodeURIComponent(title + ' official trailer');
    let parsedUrl = null;

    try {
        parsedUrl = new URL(url, window.location.href);
    } catch (error) {
        parsedUrl = new URL(searchUrl);
    }

    const youtubeHosts = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtu.be', 'youtube-nocookie.com', 'www.youtube-nocookie.com'];
    const isYouTubeUrl = ['http:', 'https:'].includes(parsedUrl.protocol) && youtubeHosts.includes(parsedUrl.hostname.toLowerCase());
    let videoId = '';
    if (isYouTubeUrl && parsedUrl.hostname.toLowerCase() === 'youtu.be') {
        videoId = parsedUrl.pathname.split('/').filter(Boolean)[0] || '';
    } else if (isYouTubeUrl) {
        if (parsedUrl.pathname === '/watch') {
            videoId = parsedUrl.searchParams.get('v') || '';
        } else {
            videoId = parsedUrl.pathname.match(/^\/(?:embed|shorts|live)\/([^/?]+)/)?.[1] || '';
        }
    }

    videoId = /^[A-Za-z0-9_-]{11}$/.test(videoId) ? videoId : '';
    titleEl.innerText = title + ' - Official Trailer';

    if (videoId) {
        iframe.src = `https://www.youtube.com/embed/${videoId}?autoplay=1&rel=0`;
        fallbackLink.href = `https://www.youtube.com/watch?v=${videoId}`;
        fallbackMessage.textContent = 'If playback is unavailable, watch the trailer on YouTube.';
    } else {
        iframe.src = '';
        fallbackLink.href = isYouTubeUrl ? parsedUrl.href : searchUrl;
        fallbackMessage.textContent = 'No direct video is available to embed yet. Find available trailers on YouTube.';
    }

    modal.style.display = 'flex';
}

function closeTrailer() {
    let modal = document.getElementById('trailerModal');
    let iframe = document.getElementById('trailerIframe');
    iframe.src = '';
    modal.style.display = 'none';
}
</script>

<?php include 'includes/footer.php'; ?>