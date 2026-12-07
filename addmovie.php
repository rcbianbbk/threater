<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
session_start();
include 'db.php';

if (!theaterIsAdminSession()) {
    theaterRedirect('admin_login.php');
}

$error = "";
$success = "";
$csrf_token = $_SESSION['add_movie_csrf_token'] ?? '';
if (!is_string($csrf_token) || strlen($csrf_token) !== 64) {
    $csrf_token = bin2hex(random_bytes(32));
    $_SESSION['add_movie_csrf_token'] = $csrf_token;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf_token, (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('Your session expired or this request could not be verified. Reload the page and try again.');
    }

    $title = trim((string)($_POST['title'] ?? ''));
    $genre = trim((string)($_POST['genre'] ?? ''));
    $duration = filter_var($_POST['duration'] ?? null, FILTER_VALIDATE_INT);
    $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
    $status = trim((string)($_POST['status'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $poster_image = trim((string)($_POST['poster_image'] ?? ''));
    $trailer_url = trim((string)($_POST['trailer_url'] ?? ''));
    $show_times = trim((string)($_POST['show_times'] ?? ''));
    $release_date = trim((string)($_POST['release_date'] ?? ''));
    $release_date = $release_date === '' ? null : $release_date;

    if ($title === '' || strlen($title) > 200 || $genre === '' || strlen($genre) > 100
        || $duration === false || $duration < 1 || $price === false || $price < 0
        || !in_array($status, ['now_showing', 'coming_soon'], true)
        || !theaterIsValidReleaseDate($release_date)
        || ($trailer_url !== '' && !theaterYouTubeVideoId($trailer_url))
        || strlen($poster_image) > 500 || strlen($description) > 65535
        || $show_times === '' || strlen($show_times) > 255) {
        $error = 'Enter valid movie details and a direct YouTube trailer URL.';
    } else {
        try {
            if (theaterDuplicateMovieTitle($conn, $title)) {
                $error = 'A movie with this title already exists. Review the existing title before adding another copy.';
            } else {
                $uploadedPoster = theaterMoviePosterUpload($_FILES['poster_file'] ?? null);
                if ($uploadedPoster !== null) {
                    $poster_image = $uploadedPoster;
                }
                $stmt = $conn->prepare("INSERT INTO movies (title, genre, duration, price, release_date, status, description, poster_image, trailer_url, show_times) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssidssssss", $title, $genre, $duration, $price, $release_date, $status, $description, $poster_image, $trailer_url, $show_times);
                if ($stmt->execute()) {
                    $success = "Movie added successfully!";
                } else {
                    error_log('Movie creation failed: ' . $stmt->error);
                    $error = "The movie could not be saved. Please try again.";
                }
                $stmt->close();
            }
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        } catch (mysqli_sql_exception $exception) {
            error_log('Movie creation failed: ' . $exception->getMessage());
            $error = 'The movie could not be saved. Please try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <base href="<?= htmlspecialchars(theaterPageBaseUrl(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Add New Movie - Cinema World</title>
    <!-- Add the site stylesheet and Font Awesome links here -->
    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body style="background: #07090e; color: #fff; font-family: sans-serif;">

<div class="container" style="max-width: 600px; margin: 40px auto; padding: 20px;">
    <div style="background: #0f172a; padding: 30px; border-radius: 16px; border: 1px solid rgba(99,102,241,0.3);">
        <h2 style="margin-bottom: 20px;"><i class="fa-solid fa-film"></i> Add New Movie</h2>

        <?php if(!empty($error)): ?>
            <div style="background: rgba(239,68,68,0.2); border: 1px solid #ef4444; color: #f87171; padding: 12px; border-radius: 8px; margin-bottom: 20px;">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if(!empty($success)): ?>
            <div style="background: rgba(16,185,129,0.2); border: 1px solid #10b981; color: #34d399; padding: 12px; border-radius: 8px; margin-bottom: 20px;">
                <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <!-- Movie details form -->
        <form action="" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
            <div style="margin-bottom: 15px;">
                <label style="display:block; margin-bottom:5px;">Movie Title</label>
                <input type="text" name="title" required style="width:100%; padding:10px; background:#1e293b; border:1px solid #334155; color:#fff; border-radius:6px;">
            </div>

            <div style="margin-bottom: 15px;">
                <label style="display:block; margin-bottom:5px;">Genre</label>
                <input type="text" name="genre" required placeholder="Action / Drama" style="width:100%; padding:10px; background:#1e293b; border:1px solid #334155; color:#fff; border-radius:6px;">
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                <div>
                    <label style="display:block; margin-bottom:5px;">Duration (Mins)</label>
                    <input type="number" name="duration" required style="width:100%; padding:10px; background:#1e293b; border:1px solid #334155; color:#fff; border-radius:6px;">
                </div>
                <div>
                    <label style="display:block; margin-bottom:5px;">Price (Rs.)</label>
                    <input type="number" step="0.01" name="price" required style="width:100%; padding:10px; background:#1e293b; border:1px solid #334155; color:#fff; border-radius:6px;">
                </div>
            </div>

            <div style="margin-bottom: 15px;">
                <label style="display:block; margin-bottom:5px;">Status</label>
                <select name="status" style="width:100%; padding:10px; background:#1e293b; border:1px solid #334155; color:#fff; border-radius:6px;">
                    <option value="now_showing">Now Showing</option>
                    <option value="coming_soon">Coming Soon</option>
                </select>
            </div>

            <div style="margin-bottom: 15px;">
                <label style="display:block; margin-bottom:5px;">Screening / Release Date</label>
                <input type="date" name="release_date" style="width:100%; padding:10px; background:#1e293b; border:1px solid #334155; color:#fff; border-radius:6px;">
            </div>

            <div style="margin-bottom: 15px;">
                <label style="display:block; margin-bottom:5px;">YouTube Trailer URL</label>
                <input type="url" name="trailer_url" placeholder="Optional YouTube trailer URL" style="width:100%; padding:10px; background:#1e293b; border:1px solid #334155; color:#fff; border-radius:6px;">
            </div>

            <div style="margin-bottom: 15px;">
                <label style="display:block; margin-bottom:5px;">Show Times</label>
                <input type="text" name="show_times" value="10:30 AM, 02:00 PM, 05:30 PM, 08:45 PM" required style="width:100%; padding:10px; background:#1e293b; border:1px solid #334155; color:#fff; border-radius:6px;">
            </div>

            <div style="margin-bottom: 15px;">
                <label style="display:block; margin-bottom:5px;">Poster Image URL</label>
                <input type="text" name="poster_image" placeholder="https://image-link.com" style="width:100%; padding:10px; background:#1e293b; border:1px solid #334155; color:#fff; border-radius:6px;">
                <input type="file" id="legacyPosterFile" name="poster_file" accept="image/jpeg,image/png,image/webp" style="width:100%;margin-top:8px;">
                <small>JPG, JPEG, PNG, or WEBP up to 5 MB.</small>
                <img id="legacyPosterPreview" src="assets/images/movie-poster-placeholder.svg" alt="Poster preview" style="display:block;width:90px;height:128px;object-fit:cover;margin-top:10px;border-radius:8px;">
            </div>

            <div style="margin-bottom: 15px;">
                <label style="display:block; margin-bottom:5px;">Description</label>
                <textarea name="description" rows="3" style="width:100%; padding:10px; background:#1e293b; border:1px solid #334155; color:#fff; border-radius:6px;"></textarea>
            </div>

            <button type="submit" style="width:100%; padding: 12px; background: #6366f1; color: #fff; border:none; border-radius:6px; font-weight:bold; cursor:pointer;">
                Add Movie
            </button>
        </form>
    </div>
</div>
<script>
    document.getElementById('legacyPosterFile').addEventListener('change', function () {
        if (this.files && this.files[0]) document.getElementById('legacyPosterPreview').src = URL.createObjectURL(this.files[0]);
    });
</script>

</body>
</html>