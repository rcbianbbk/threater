<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
session_start();
include 'db.php';

if (!theaterIsAdminSession()) {
    theaterRedirect('admin_login.php');
}

$success = "";
$error = "";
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
    $poster_url = trim((string)($_POST['poster_url'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $status = trim((string)($_POST['status'] ?? ''));
    $trailer_url = trim((string)($_POST['trailer_url'] ?? ''));
    $release_date = trim((string)($_POST['release_date'] ?? ''));
    $release_date = $release_date === '' ? null : $release_date;

    if ($title === '' || strlen($title) > 200 || $genre === '' || strlen($genre) > 100
        || $duration === false || $duration < 1 || $price === false || $price < 0
        || !in_array($status, ['Now Showing', 'Coming Soon'], true)
        || !theaterIsValidReleaseDate($release_date)
        || ($trailer_url !== '' && !theaterYouTubeVideoId($trailer_url))
        || strlen($poster_url) > 500 || strlen($description) > 65535) {
        $error = 'Enter valid movie details and a direct YouTube trailer URL.';
    } else {
        try {
            if (theaterDuplicateMovieTitle($conn, $title)) {
                $error = 'A movie with this title already exists. Review the existing title before adding another copy.';
            } else {
                $uploadedPoster = theaterMoviePosterUpload($_FILES['poster_file'] ?? null);
                if ($uploadedPoster !== null) {
                    $poster_url = $uploadedPoster;
                }
                $stmt = $conn->prepare("INSERT INTO movies (title, genre, duration, price, release_date, poster_url, description, trailer_url, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssidsssss", $title, $genre, $duration, $price, $release_date, $poster_url, $description, $trailer_url, $status);
                if ($stmt->execute()) {
                    $success = "Movie successfully added!";
                } else {
                    error_log('Movie creation failed: ' . $stmt->error);
                    $error = "Failed to add movie. Please try again.";
                }
                $stmt->close();
            }
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        } catch (mysqli_sql_exception $exception) {
            error_log('Movie creation failed: ' . $exception->getMessage());
            $error = 'Failed to add movie. Please try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <base href="<?= htmlspecialchars(theaterPageBaseUrl(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Add Movie - CineWorld</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body style="background: #080808; color: #fff; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; padding: 20px;">

    <div style="background: #141414; border: 1px solid rgba(229,9,20,0.3); padding: 35px; border-radius: 16px; width: 100%; max-width: 500px; box-shadow: 0 20px 40px rgba(0,0,0,0.8);">
        <h2 style="margin-top: 0; color: #e50914; margin-bottom: 20px; font-size: 24px; font-weight: 700;"><i class="fa-solid fa-film"></i> Add New Movie</h2>
        
        <?php if($success): ?>
            <div style="background: rgba(46, 204, 113, 0.2); color: #2ecc71; padding: 12px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; font-weight: 600;"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if($error): ?>
            <div style="background: rgba(229, 9, 20, 0.2); color: #e50914; padding: 12px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; font-weight: 600;"><i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
            <div style="margin-bottom: 15px;">
                <label style="font-size: 13px; color: #aaa; display: block; margin-bottom: 6px; font-weight: 600;">Movie Title</label>
                <input type="text" name="title" required placeholder="e.g. Inception" style="width: 100%; padding: 11px 14px; background: #1f1f1f; border: 1px solid rgba(255,255,255,0.1); color: #fff; border-radius: 8px; outline: none; font-size: 14px;">
            </div>

            <div style="margin-bottom: 15px;">
                <label style="font-size: 13px; color: #aaa; display: block; margin-bottom: 6px; font-weight: 600;">Genre (e.g. Action / Sci-Fi)</label>
                <input type="text" name="genre" required placeholder="e.g. Action / Sci-Fi" style="width: 100%; padding: 11px 14px; background: #1f1f1f; border: 1px solid rgba(255,255,255,0.1); color: #fff; border-radius: 8px; outline: none; font-size: 14px;">
            </div>

            <div style="display: flex; gap: 12px; margin-bottom: 15px;">
                <div style="flex: 1;">
                    <label style="font-size: 13px; color: #aaa; display: block; margin-bottom: 6px; font-weight: 600;">Duration</label>
                    <input type="number" name="duration" min="1" required placeholder="148" style="width: 100%; padding: 11px 14px; background: #1f1f1f; border: 1px solid rgba(255,255,255,0.1); color: #fff; border-radius: 8px; outline: none; font-size: 14px;">
                </div>
                <div style="flex: 1;">
                    <label style="font-size: 13px; color: #aaa; display: block; margin-bottom: 6px; font-weight: 600;">Price (Rs.)</label>
                    <input type="number" step="0.01" name="price" required placeholder="400.00" style="width: 100%; padding: 11px 14px; background: #1f1f1f; border: 1px solid rgba(255,255,255,0.1); color: #fff; border-radius: 8px; outline: none; font-size: 14px;">
                </div>
            </div>

            <div style="margin-bottom: 15px;">
                <label style="font-size: 13px; color: #aaa; display: block; margin-bottom: 6px; font-weight: 600;">Poster Image URL (IMDb / Direct Link)</label>
                <input type="url" id="posterUrlInput" name="poster_url" placeholder="Optional direct image URL" style="width: 100%; padding: 11px 14px; background: #1f1f1f; border: 1px solid rgba(255,255,255,0.1); color: #fff; border-radius: 8px; outline: none; font-size: 14px;">
                <input type="file" id="posterFileInput" name="poster_file" accept="image/jpeg,image/png,image/webp" style="width:100%;margin-top:8px;">
                <small>JPG, JPEG, PNG, or WEBP up to 5 MB. Uploaded files are saved as new files; existing posters are not overwritten.</small>
                <img id="posterPreview" src="assets/images/movie-poster-placeholder.svg" alt="Poster preview" style="display:block;width:90px;height:128px;object-fit:cover;margin-top:10px;border-radius:8px;">
            </div>

            <div style="margin-bottom: 15px;">
                <label style="font-size: 13px; color: #aaa; display: block; margin-bottom: 6px; font-weight: 600;">Status</label>
                <select name="status" style="width: 100%; padding: 11px 14px; background: #1f1f1f; border: 1px solid rgba(255,255,255,0.1); color: #fff; border-radius: 8px; outline: none; font-size: 14px;">
                    <option value="Now Showing">Now Showing</option>
                    <option value="Coming Soon">Coming Soon</option>
                </select>
            </div>

            <div style="margin-bottom: 15px;">
                <label style="font-size: 13px; color: #aaa; display: block; margin-bottom: 6px; font-weight: 600;">Screening / Release Date</label>
                <input type="date" name="release_date" style="width: 100%; padding: 11px 14px; background: #1f1f1f; border: 1px solid rgba(255,255,255,0.1); color: #fff; border-radius: 8px; outline: none; font-size: 14px;">
            </div>

            <div style="margin-bottom: 15px;">
                <label style="font-size: 13px; color: #aaa; display: block; margin-bottom: 6px; font-weight: 600;">YouTube Trailer URL</label>
                <input type="url" name="trailer_url" placeholder="Optional YouTube trailer URL" style="width: 100%; padding: 11px 14px; background: #1f1f1f; border: 1px solid rgba(255,255,255,0.1); color: #fff; border-radius: 8px; outline: none; font-size: 14px;">
            </div>

            <div style="margin-bottom: 22px;">
                <label style="font-size: 13px; color: #aaa; display: block; margin-bottom: 6px; font-weight: 600;">Description</label>
                <textarea name="description" rows="3" placeholder="Enter short movie plot..." style="width: 100%; padding: 11px 14px; background: #1f1f1f; border: 1px solid rgba(255,255,255,0.1); color: #fff; border-radius: 8px; outline: none; font-size: 14px; resize: vertical;"></textarea>
            </div>

            <button type="submit" style="width: 100%; background: #e50914; color: #fff; border: none; padding: 13px; border-radius: 8px; font-weight: 700; cursor: pointer; font-size: 14px; transition: background 0.2s;">Add Movie</button>
        </form>

        <div style="text-align: center; margin-top: 20px;">
            <a href="index.php" style="color: #888; text-decoration: none; font-size: 13px; font-weight: 600;"><i class="fa-solid fa-arrow-left"></i> Back to Home</a>
        </div>
    </div>
    <script>
        const posterFile = document.getElementById('posterFileInput');
        const posterUrl = document.getElementById('posterUrlInput');
        const posterPreview = document.getElementById('posterPreview');
        posterFile.addEventListener('change', () => {
            if (posterFile.files && posterFile.files[0]) posterPreview.src = URL.createObjectURL(posterFile.files[0]);
        });
        posterUrl.addEventListener('input', () => {
            if (!posterFile.files.length && posterUrl.value) posterPreview.src = posterUrl.value;
        });
    </script>
</body>
</html>