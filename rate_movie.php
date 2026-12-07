<?php
$page_title = 'Rate a Movie';
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'db.php';

$movie_id = filter_var($_GET['movie_id'] ?? $_POST['movie_id'] ?? null, FILTER_VALIDATE_INT);
if ($movie_id === false || $movie_id < 1) {
    http_response_code(400);
    exit('Select a valid movie to rate.');
}

if (empty($_SESSION['user_id'])) {
    $login_redirect = 'rate_movie.php?movie_id=' . $movie_id;
    theaterRedirect('login.php?redirect=' . rawurlencode($login_redirect));
}
theaterRequireActiveUser($conn);

$movie_stmt = $conn->prepare("SELECT m.*,
    (SELECT AVG(r.rating) FROM movie_ratings r WHERE r.movie_id = m.id AND r.is_approved = 1 AND r.review_status = 'approved') AS display_rating,
    (SELECT COUNT(*) FROM movie_ratings r WHERE r.movie_id = m.id AND r.is_approved = 1 AND r.review_status = 'approved') AS rating_count
    FROM movies m WHERE m.id = ?");
$movie_stmt->bind_param('i', $movie_id);
$movie_stmt->execute();
$movie = $movie_stmt->get_result()->fetch_assoc();
$movie_stmt->close();
if (!$movie) {
    http_response_code(404);
    exit('The selected movie could not be found.');
}

$user_id = (int)$_SESSION['user_id'];
$current_rating_stmt = $conn->prepare('SELECT rating, review, is_approved FROM movie_ratings WHERE movie_id = ? AND user_id = ?');
$current_rating_stmt->bind_param('ii', $movie_id, $user_id);
$current_rating_stmt->execute();
$current_rating_row = $current_rating_stmt->get_result()->fetch_assoc();
$current_rating_stmt->close();
$current_rating = $current_rating_row ? (float)$current_rating_row['rating'] : null;
$review_text = (string)($current_rating_row['review'] ?? '');
$review_pending = $current_rating_row && ($current_rating_row['review_status'] ?? 'approved') !== 'approved';
$review_rejected = $current_rating_row && ($current_rating_row['review_status'] ?? '') === 'rejected';

$csrf_token = $_SESSION['movie_rating_csrf'] ?? '';
if (!is_string($csrf_token) || strlen($csrf_token) !== 64) {
    $csrf_token = bin2hex(random_bytes(32));
    $_SESSION['movie_rating_csrf'] = $csrf_token;
}

$error = '';
$success = (($_GET['result'] ?? '') === 'success')
    ? 'Your rating and review were submitted for admin approval.'
    : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf_token, (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        $error = 'Your session expired. Reload this page and try again.';
    } else {
        $rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_FLOAT);
        $submitted_review = is_string($_POST['review'] ?? null) ? trim($_POST['review']) : '';
        $review_text = $submitted_review;
        if (strlen($submitted_review) > 2000) {
            $error = 'Keep your review under 2,000 characters.';
        } elseif ($rating === false || $rating < 0.5 || $rating > 5
            || abs(($rating * 2) - round($rating * 2)) > 0.00001) {
            $error = 'Choose a rating from 0.5 to 5 stars in half-star steps.';
        } else {
            try {
                $save_rating_stmt = $conn->prepare("INSERT INTO movie_ratings (movie_id, user_id, rating, review, is_approved, review_status)
                    VALUES (?, ?, ?, ?, 0, 'pending')
                    ON DUPLICATE KEY UPDATE rating = VALUES(rating), review = VALUES(review),
                        is_approved = 0, review_status = 'pending', updated_at = CURRENT_TIMESTAMP");
                $save_rating_stmt->bind_param('iids', $movie_id, $user_id, $rating, $submitted_review);
                $save_rating_stmt->execute();
                $save_rating_stmt->close();
                theaterRedirect('rate_movie.php?movie_id=' . $movie_id . '&result=success');
            } catch (mysqli_sql_exception $exception) {
                error_log('Movie rating save failed: ' . $exception->getMessage());
                $error = 'Your rating could not be saved. Please try again.';
            }
        }
    }
}

$display_rating = $movie['display_rating'] !== null
    ? max(0, min(5, (float)$movie['display_rating']))
    : null;
$reviews_stmt = $conn->prepare("SELECT r.rating, r.review, r.updated_at, u.name
    FROM movie_ratings r
    JOIN users u ON u.id = r.user_id
    WHERE r.movie_id = ? AND r.is_approved = 1 AND r.review_status = 'approved'
      AND r.review IS NOT NULL AND TRIM(r.review) <> ''
    ORDER BY r.updated_at DESC
    LIMIT 12");
$reviews_stmt->bind_param('i', $movie_id);
$reviews_stmt->execute();
$reviews = $reviews_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$reviews_stmt->close();
$poster = theaterMoviePosterUrl($movie);
include 'includes/header.php';
?>

<main class="container rating-page">
    <section class="glass-card rating-panel">
        <a class="rating-back-link" href="movie.php?id=<?= (int)$movie_id ?>"><i class="fa-solid fa-arrow-left"></i> Back to movie details</a>
        <div class="rating-movie">
            <img src="<?= htmlspecialchars($poster, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($movie['title'], ENT_QUOTES, 'UTF-8') ?>" onerror="this.onerror=null;this.src='assets/images/movie-poster-placeholder.svg'">
            <div>
                <p class="rating-eyebrow">CUSTOMER RATING</p>
                <h1><?= htmlspecialchars($movie['title'], ENT_QUOTES, 'UTF-8') ?></h1>
                <div class="rating-summary">
                    <?php if ($display_rating !== null): ?>
                        <span class="movie-rating-stars"><?= theaterRatingStarsHtml($display_rating) ?></span>
                        <strong><?= number_format($display_rating, 1) ?>/5</strong>
                        <span><?= (int)$movie['rating_count'] ?> approved reviews</span>
                    <?php else: ?>
                        <span>No approved ratings yet</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($success !== ''): ?>
            <div class="alert alert-success" role="status"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($review_pending): ?>
            <p class="rating-moderation-note" role="status"><?= $review_rejected ? 'Your previous review was not approved. Update it and resubmit for admin review.' : 'Your latest review is awaiting admin approval and is visible only to you until reviewed.' ?></p>
        <?php endif; ?>

        <form method="POST" class="rating-form">
            <input type="hidden" name="movie_id" value="<?= (int)$movie_id ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" id="ratingValue" name="rating" value="<?= $current_rating === null ? '' : number_format($current_rating, 1, '.', '') ?>">
            <fieldset>
                <legend><?= $current_rating === null ? 'Your rating' : 'Update your rating' ?></legend>
                <div class="rating-inputs">
                    <?php for ($value = 1; $value <= 5; $value++): ?>
                        <button type="button" class="rating-choice <?= $current_rating !== null && $value <= floor($current_rating) ? 'selected' : '' ?>" data-rating="<?= $value ?>" aria-label="Rate <?= $value ?> <?= $value === 1 ? 'star' : 'stars' ?>">
                            <span><i class="fa-solid fa-star" aria-hidden="true"></i></span>
                        </button>
                    <?php endfor; ?>
                </div>
                <label class="rating-half-step">
                    <span>Or choose a half-star rating</span>
                    <select id="ratingHalfStep" aria-label="Half-star rating">
                        <option value="">Choose rating</option>
                        <?php for ($value = 0.5; $value <= 5; $value += 0.5): ?>
                            <option value="<?= number_format($value, 1, '.', '') ?>" <?= $current_rating !== null && abs($current_rating - $value) < 0.001 ? 'selected' : '' ?>>
                                <?= number_format($value, 1) ?> / 5
                            </option>
                        <?php endfor; ?>
                    </select>
                </label>
                <p class="rating-help">You can rate once per movie and update your rating later.</p>
            </fieldset>
            <label class="rating-review-label" for="movieReview">Share a review <span>(optional)</span></label>
            <textarea id="movieReview" name="review" maxlength="2000" rows="4" placeholder="What did you think of the movie?"><?= htmlspecialchars($review_text, ENT_QUOTES, 'UTF-8') ?></textarea>
            <button type="submit" class="btn btn-primary btn-lg"><i class="fa-solid fa-star"></i> Save Rating</button>
        </form>

        <?php if ($reviews): ?>
            <section class="movie-review-list" aria-labelledby="movieReviewsHeading">
                <h2 id="movieReviewsHeading">Audience reviews</h2>
                <?php foreach ($reviews as $review): ?>
                    <article class="movie-review">
                        <div>
                            <strong><?= htmlspecialchars($review['name'], ENT_QUOTES, 'UTF-8') ?></strong>
                            <span class="movie-rating-stars"><?= theaterRatingStarsHtml((float)$review['rating']) ?></span>
                        </div>
                        <p><?= nl2br(htmlspecialchars($review['review'], ENT_QUOTES, 'UTF-8')) ?></p>
                        <time datetime="<?= htmlspecialchars(date('c', strtotime($review['updated_at'])), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(date('M j, Y', strtotime($review['updated_at'])), ENT_QUOTES, 'UTF-8') ?></time>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <a class="rating-book-link" href="movie.php?id=<?= (int)$movie_id ?>"><i class="fa-solid fa-film"></i> View movie details and showtimes</a>
    </section>
</main>
<script>
document.querySelectorAll('.rating-choice').forEach((choice) => {
    choice.addEventListener('click', () => {
        const rating = Number(choice.dataset.rating);
        document.getElementById('ratingValue').value = rating;
        document.querySelectorAll('.rating-choice').forEach((choice) => {
            choice.classList.toggle('selected', Number(choice.dataset.rating) <= rating);
        });
        document.getElementById('ratingHalfStep').value = '';
    });
});
document.getElementById('ratingHalfStep').addEventListener('change', (event) => {
    if (!event.target.value) return;
    const rating = Number(event.target.value);
    document.getElementById('ratingValue').value = event.target.value;
    document.querySelectorAll('.rating-choice').forEach((choice) => {
        choice.classList.toggle('selected', Number(choice.dataset.rating) <= rating);
    });
});
</script>
<?php include 'includes/footer.php'; ?>
