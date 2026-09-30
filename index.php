<?php
$page_title = "Home - Now Showing";
include 'db.php';

// Session start गर्ने (यदि गरिएको छैन भने)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'includes/header.php';

// Fetch movies grouped by status
$now_showing = $conn->query("SELECT * FROM movies WHERE status = 'now_showing' OR status IS NULL ORDER BY id DESC");
$coming_soon = $conn->query("SELECT * FROM movies WHERE status = 'coming_soon' ORDER BY id DESC");

// Featured movie for Hero Banner
$featured_res = $conn->query("SELECT * FROM movies ORDER BY rating DESC, id DESC LIMIT 1");
$featured_movie = ($featured_res && $featured_res->num_rows > 0) ? $featured_res->fetch_assoc() : null;

// Collect unique genres for filter chips
$genres = ['All'];
$all_genres_res = $conn->query("SELECT DISTINCT genre FROM movies");
if ($all_genres_res) {
    while($g = $all_genres_res->fetch_assoc()) {
        $parts = explode('/', $g['genre']);
        foreach($parts as $p) {
            $trimmed = trim($p);
            if ($trimmed && !in_array($trimmed, $genres)) {
                $genres[] = $trimmed;
            }
        }
    }
}

// Check if user is logged in
$is_logged_in = isset($_SESSION['user_id']) ? 'true' : 'false';
?>

<main style="background-color: #0c0c0c; color: #e5e5e5; min-height: 100vh; font-family: 'Inter', sans-serif;">
    <!-- Hero Spotlight Banner -->
    <?php if($featured_movie): ?>
    <section class="container" style="max-width: 1280px; margin: 0 auto; padding: 20px 20px 40px 20px;">
        <div class="glass-card" style="min-height: 480px; display: flex; flex-direction: column; justify-content: flex-end; padding: 50px; position: relative; background: linear-gradient(180deg, rgba(12,12,12,0.1) 0%, rgba(12,12,12,0.95) 100%), url('<?= htmlspecialchars($featured_movie['poster_image'] ?: 'https://images.unsplash.com/photo-1489599849927-2ee91cede3ba?w=1200') ?>') center/cover no-repeat; border-radius: 20px; border: 1px solid rgba(229,9,20,0.4); box-shadow: 0 20px 40px rgba(0,0,0,0.6);">
            
            <div style="position: absolute; top: 30px; left: 30px; display: flex; gap: 12px; flex-wrap: wrap;">
                <span style="background: rgba(229,9,20,0.95); color: #fff; backdrop-filter: blur(10px); padding: 8px 16px; font-size: 12px; border-radius: 30px; font-weight: 700; letter-spacing: 0.5px; display: flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-fire" style="color: #ffd700;"></i> FEATURED PREMIERE
                </span>
                <span style="background: rgba(0,0,0,0.75); color: #ffd700; border: 1px solid rgba(255,215,0,0.4); padding: 8px 14px; font-size: 13px; border-radius: 30px; font-weight: 700; display: flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-star"></i> <?= number_format($featured_movie['rating'] ?: 4.8, 1) ?> / 10
                </span>
            </div>

            <div style="max-width: 720px; position: relative; z-index: 2;">
                <p style="color: #ffd700; font-weight: 700; text-transform: uppercase; letter-spacing: 2px; font-size: 13px; margin-bottom: 10px;">
                    <?= htmlspecialchars($featured_movie['genre']) ?> • <?= $featured_movie['duration'] ?> Mins
                </p>
                <h1 style="font-size: clamp(32px, 4.5vw, 52px); color: #fff; margin-bottom: 16px; line-height: 1.1; font-weight: 800; text-shadow: 0 2px 10px rgba(0,0,0,0.5);">
                    <?= htmlspecialchars($featured_movie['title']) ?>
                </h1>
                <p style="color: #ccc; font-size: 16px; line-height: 1.6; margin-bottom: 28px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;">
                    <?= htmlspecialchars($featured_movie['description'] ?: 'Immerse yourself in breathtaking visuals and cinematic storytelling on our ultra-wide laser screen with Dolby Atmos surround sound.') ?>
                </p>
                
                <div style="display: flex; flex-wrap: wrap; gap: 16px; align-items: center;">
                    <a href="book.php?movie_id=<?= $featured_movie['id'] ?>" onclick="handleBooking(event, this.href)" style="background: #e50914; color: #fff; border: none; padding: 14px 28px; border-radius: 10px; font-weight: 700; text-decoration: none; display: flex; align-items: center; gap: 8px; transition: 0.3s; box-shadow: 0 8px 20px rgba(229,9,20,0.4);">
                        <i class="fa-solid fa-ticket"></i> Book Tickets (Rs. <?= number_format($featured_movie['price'], 2) ?>)
                    </a>
                    <?php if(!empty($featured_movie['trailer_url'])): ?>
                        <button onclick="openTrailer('<?= addslashes(htmlspecialchars($featured_movie['title'])) ?>', '<?= htmlspecialchars($featured_movie['trailer_url']) ?>')" style="backdrop-filter: blur(12px); background: rgba(255,255,255,0.1); color: #fff; border: 1px solid rgba(255,255,255,0.25); padding: 14px 28px; border-radius: 10px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: 0.3s;">
                            <i class="fa-solid fa-play" style="color: #e50914;"></i> Watch Trailer
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- Search & Filter Section -->
    <section class="container" id="movies" style="max-width: 1280px; margin: 0 auto; padding: 0 20px 30px 20px;">
        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 20px; margin-bottom: 25px;">
            <div>
                <h2 style="font-size: 30px; margin-bottom: 6px; color: #fff; font-weight: 800;">Explore Movies</h2>
                <p style="color: #aaa; font-size: 15px;">Choose your movie, select preferred seats, and enjoy the cinematic experience</p>
            </div>

            <!-- Modern Search Bar -->
            <div style="position: relative; min-width: 300px; max-width: 400px; width: 100%;">
                <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 18px; top: 50%; transform: translateY(-50%); color: #888;"></i>
                <input type="text" id="movieSearch" placeholder="Search by movie title, genre..." style="width: 100%; padding: 14px 20px 14px 46px; background: #141414; border: 1px solid rgba(255,255,255,0.15); color: #fff; border-radius: 30px; outline: none; font-size: 14px; transition: 0.3s;" onkeyup="filterMovies()">
            </div>
        </div>

        <!-- Filter Chips -->
        <div style="display: flex; gap: 12px; overflow-x: auto; padding-bottom: 12px; scrollbar-width: none;">
            <?php foreach(array_slice($genres, 0, 10) as $index => $gn): ?>
                <button class="genre-filter-btn" onclick="filterGenre('<?= htmlspecialchars($gn) ?>', this)" style="padding: 10px 20px; border-radius: 25px; font-size: 13px; font-weight: 600; cursor: pointer; white-space: nowrap; border: 1px solid <?= ($index === 0) ? '#e50914' : 'rgba(255,255,255,0.15)' ?>; background: <?= ($index === 0) ? '#e50914' : '#141414' ?>; color: #fff; transition: 0.3s;">
                    <?= htmlspecialchars($gn) ?>
                </button>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Now Showing Movie Grid -->
    <section class="container" style="max-width: 1280px; margin: 0 auto; padding: 0 20px 80px 20px;">
        <div id="moviesGrid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 30px;">
            <?php if ($now_showing && $now_showing->num_rows > 0): ?>
                <?php while($m = $now_showing->fetch_assoc()): 
                    $poster = !empty($m['poster_image']) ? $m['poster_image'] : 'https://images.unsplash.com/photo-1489599849927-2ee91cede3ba?w=600';
                    $rating = !empty($m['rating']) ? $m['rating'] : 4.5;
                ?>
                    <div class="movie-card" data-title="<?= strtolower(htmlspecialchars($m['title'])) ?>" data-genre="<?= strtolower(htmlspecialchars($m['genre'])) ?>" style="background: #141414; border: 1px solid rgba(255,255,255,0.1); border-radius: 16px; overflow: hidden; display: flex; flex-direction: column; transition: transform 0.3s ease, box-shadow 0.3s ease;">
                        <div style="position: relative; height: 380px; overflow: hidden;">
                            <img src="<?= htmlspecialchars($poster) ?>" alt="<?= htmlspecialchars($m['title']) ?>" style="width: 100%; height: 100%; object-fit: cover; transition: transform 0.5s ease;" onerror="this.src='https://images.unsplash.com/photo-1489599849927-2ee91cede3ba?w=600'">
                            
                            <div style="position: absolute; top: 14px; left: 14px; right: 14px; display: flex; justify-content: space-between; align-items: center;">
                                <span style="background: rgba(229,9,20,0.9); color: #fff; padding: 5px 10px; font-size: 10px; font-weight: 800; border-radius: 6px; letter-spacing: 0.5px;">NOW SHOWING</span>
                                <span style="background: rgba(0,0,0,0.8); color: #ffd700; padding: 5px 10px; font-size: 11px; font-weight: 700; border-radius: 6px; display: flex; align-items: center; gap: 4px;"><i class="fa-solid fa-star"></i> <?= number_format($rating, 1) ?></span>
                            </div>
                        </div>

                        <div style="padding: 20px; display: flex; flex-direction: column; flex: 1; justify-content: space-between;">
                            <div>
                                <h3 style="font-size: 19px; color: #fff; margin-bottom: 8px; font-weight: 700;"><?= htmlspecialchars($m['title']) ?></h3>
                                <div style="display: flex; align-items: center; gap: 10px; font-size: 13px; color: #aaa; margin-bottom: 14px;">
                                    <span style="color: #ffd700; font-weight: 600;"><?= htmlspecialchars(explode('/', $m['genre'])[0]) ?></span>
                                    <span>•</span>
                                    <span><i class="fa-regular fa-clock" style="margin-right: 4px;"></i> <?= $m['duration'] ?>m</span>
                                </div>
                            </div>

                            <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 15px;">
                                <div style="color: #fff; font-size: 16px; font-weight: 700;">
                                    <small style="color: #e50914; font-size: 12px;">Rs.</small> <?= number_format($m['price'], 2) ?>
                                </div>
                                
                                <div style="display: flex; gap: 8px;">
                                    <?php if(!empty($m['trailer_url'])): ?>
                                        <button onclick="openTrailer('<?= addslashes(htmlspecialchars($m['title'])) ?>', '<?= htmlspecialchars($m['trailer_url']) ?>')" style="background: #1f1f1f; border: 1px solid rgba(255,255,255,0.2); color: #fff; width: 36px; height: 36px; border-radius: 8px; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: 0.2s;" title="Watch Trailer">
                                            <i class="fa-solid fa-play" style="color: #e50914;"></i>
                                        </button>
                                    <?php endif; ?>
                                    <a href="book.php?movie_id=<?= $m['id'] ?>" onclick="handleBooking(event, this.href)" style="background: #e50914; color: #fff; padding: 8px 16px; border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: 700; display: flex; align-items: center; gap: 6px; transition: 0.2s;">
                                        <i class="fa-solid fa-ticket"></i> Book
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div style="grid-column: 1/-1; text-align: center; padding: 80px 20px; background: #141414; border-radius: 16px; border: 1px solid rgba(255,255,255,0.08);">
                    <i class="fa-solid fa-film" style="font-size: 48px; color: #555; margin-bottom: 16px;"></i>
                    <h3 style="color: #fff; font-size: 20px;">No Movies Currently Showing</h3>
                </div>
            <?php endif; ?>
        </div>

        <div id="noSearchMatches" style="display:none; text-align:center; padding:60px; background:#141414; border-radius:16px; margin-top:20px; border: 1px solid rgba(255,255,255,0.08);">
            <i class="fa-solid fa-face-frown" style="font-size: 40px; color: #e50914; margin-bottom: 12px;"></i>
            <h3 style="color: #fff; font-size: 20px;">No matching movies found</h3>
            <p style="color: #888; font-size: 14px; margin-top: 6px;">Try searching with a different keyword or filter category.</p>
        </div>
    </section>
</main>

<!-- Trailer Modal Popup -->
<div id="trailerModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.9); z-index: 99999; align-items: center; justify-content: center; backdrop-filter: blur(10px); padding: 20px;">
    <div style="position: relative; width: 100%; max-width: 850px; background: #141414; border: 1px solid rgba(229,9,20,0.4); border-radius: 16px; overflow: hidden; box-shadow: 0 25px 50px rgba(0,0,0,0.8);">
        <div style="padding: 16px 24px; background: #1a1a1a; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid rgba(255,255,255,0.08);">
            <h3 id="trailerTitle" style="color: #fff; font-size: 16px; margin: 0; font-weight: 700;">Movie Trailer</h3>
            <button onclick="closeTrailer()" style="background: transparent; border: none; color: #aaa; font-size: 22px; cursor: pointer; transition: 0.2s;" onmouseover="this.style.color='#fff'" onmouseout="this.style.color='#aaa'"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div style="position: relative; padding-bottom: 56.25%; height: 0; overflow: hidden;">
            <iframe id="trailerIframe" src="" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; border: 0;" allowfullscreen></iframe>
        </div>
    </div>
</div>

<!-- Sign In Required Prompt Modal -->
<div id="loginPromptModal" style="display:none; position:fixed; inset:0; z-index:999999; background:rgba(0,0,0,0.85); backdrop-filter:blur(12px); align-items:center; justify-content:center; padding:20px;">
    <div style="background:#111622; border:1px solid rgba(255,255,255,0.15); border-radius:24px; width:100%; max-width:420px; padding:40px; text-align:center; box-shadow:0 25px 50px rgba(0,0,0,0.8);">
        <div style="width:70px; height:70px; background:rgba(229,9,20,0.15); border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 20px auto; color:#e50914; font-size:28px; border: 1px solid rgba(229,9,20,0.3);">
            <i class="fa-solid fa-lock"></i>
        </div>
        <h3 style="color:#fff; font-size:22px; margin:0 0 10px 0; font-weight: 800;">Sign In Required</h3>
        <p style="color:#94a3b8; font-size:14px; margin:0 0 25px 0; line-height:1.6;">टिकट बुक गर्नको लागि कृपया क्लाइन्ट खातामा लगइन गर्नुहोस् वा नयाँ खाता सिर्जना गर्नुहोस्।</p>
        
        <div style="display:flex; gap:12px; flex-direction: column;">
            <button onclick="openClientLoginModal()" style="background:#e50914; color:#fff; border:none; padding:14px; border-radius:12px; font-weight:700; font-size:14px; display:block; width:100%; cursor:pointer; transition: 0.2s; box-shadow: 0 4px 15px rgba(229,9,20,0.4);">
                <i class="fa-solid fa-right-to-bracket" style="margin-right: 6px;"></i> Sign In to Client Portal
            </button>
            <a href="register.php" style="background:rgba(255,255,255,0.06); border:1px solid rgba(255,255,255,0.15); color:#fff; text-decoration:none; padding:14px; border-radius:12px; font-weight:600; font-size:14px; display:block; transition: 0.2s;">
                <i class="fa-solid fa-user-plus" style="margin-right: 6px;"></i> Create Client Account
            </a>
            <button onclick="closeLoginPrompt()" style="background:transparent; border:none; color:#777; font-size:13px; cursor:pointer; margin-top:8px; transition: 0.2s;" onmouseover="this.style.color='#aaa'" onmouseout="this.style.color='#777'">
                Cancel / Close
            </button>
        </div>
    </div>
</div>

<!-- Age Restriction Warning Modal (13+ Warning) -->
<div id="ageWarningModal" style="display:none; position:fixed; inset:0; z-index:9999999; background:rgba(0,0,0,0.85); backdrop-filter:blur(12px); align-items:center; justify-content:center; padding:20px;">
    <div style="background:#141414; border:1px solid rgba(229,9,20,0.5); border-radius:24px; width:100%; max-width:440px; padding:40px; text-align:center; box-shadow:0 25px 50px rgba(0,0,0,0.9);">
        <div style="width:70px; height:70px; background:rgba(229,9,20,0.15); border-radius:50%; display:flex; align-items:center; justify-content:center; margin:0 auto 20px auto; color:#e50914; font-size:28px; border: 1px solid rgba(229,9,20,0.4);">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </div>
        <h3 style="color:#fff; font-size:22px; margin:0 0 10px 0; font-weight: 800;">Age Restriction Notice</h3>
        <p style="color:#ccc; font-size:14px; margin:0 0 25px 0; line-height:1.6;">
            ⚠️ <b>चेतावनी:</b> यो चलचित्र केवल <b>13 वर्ष वा सोभन्दा माथिका</b> दर्शकहरूका लागि मात्र हो। के तपाईंसँग 13+ उमेर पुगेको छ वा अनुमति छ?
        </p>
        
        <div style="display:flex; gap:12px; flex-direction: column;">
            <button id="confirmAgeBtn" style="background:#e50914; color:#fff; border:none; padding:14px; border-radius:12px; font-weight:700; font-size:14px; display:block; width:100%; cursor:pointer; transition: 0.2s; box-shadow: 0 4px 15px rgba(229,9,20,0.4);">
                म 13+ वर्षको छु, अगाडि बढ्नुहोस्
            </button>
            <button onclick="closeAgeWarning()" style="background:rgba(255,255,255,0.06); border:1px solid rgba(255,255,255,0.15); color:#fff; padding:12px; border-radius:12px; font-weight:600; font-size:14px; cursor:pointer; transition: 0.2s;" onmouseover="this.style.background='rgba(255,255,255,0.1)'" onmouseout="this.style.background='rgba(255,255,255,0.06)'">
                रद्द गर्नुहोस् (Cancel)
            </button>
        </div>
    </div>
</div>

<!-- Client Login Popup Modal -->
<div id="clientLoginModal" style="display:none; position:fixed; inset:0; z-index:9999999; background:rgba(0,0,0,0.85); backdrop-filter:blur(12px); align-items:center; justify-content:center; padding:20px;">
    <div style="background:#141414; border:1px solid rgba(212,175,55,0.4); border-radius:20px; width:100%; max-width:400px; padding:40px; box-shadow:0 20px 40px rgba(0,0,0,0.9); position:relative;">
        
        <button onclick="closeClientLoginModal()" style="position:absolute; top:18px; right:18px; background:transparent; border:none; color:#aaa; font-size:18px; cursor:pointer;"><i class="fa-solid fa-xmark"></i></button>

        <div style="text-align:center; margin-bottom:25px;">
            <div style="width:65px; height:65px; background:rgba(212,175,55,0.15); color:#d4af37; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:24px; margin:0 auto 15px auto; border: 1px solid rgba(212,175,55,0.3);">
                <i class="fa-solid fa-user"></i>
            </div>
            <h2 style="color:#fff; font-size:22px; font-weight:800; letter-spacing: 1px; margin-bottom:5px;">CLIENT LOGIN</h2>
            <p style="color:#888; font-size:13px;">Access your movie tickets & history</p>
        </div>

        <form action="login_process.php" method="POST">
            <div style="margin-bottom:18px;">
                <label style="display:block; font-size:13px; color:#aaa; margin-bottom:6px; font-weight:600;">Email Address</label>
                <input type="email" name="email" required placeholder="yourname@gmail.com" style="width:100%; padding:13px 16px; background:#1c1c1c; border:1px solid rgba(255,255,255,0.12); color:#fff; border-radius:10px; outline:none; font-size:14px; transition: 0.2s;">
            </div>

            <div style="margin-bottom:25px;">
                <label style="display:block; font-size:13px; color:#aaa; margin-bottom:6px; font-weight:600;">Password</label>
                <input type="password" name="password" required placeholder="••••••••" style="width:100%; padding:13px 16px; background:#1c1c1c; border:1px solid rgba(255,255,255,0.12); color:#fff; border-radius:10px; outline:none; font-size:14px; transition: 0.2s;">
            </div>

            <button type="submit" style="width:100%; background:linear-gradient(135deg, #d4af37, #aa8c2c); color:#000; border:none; padding:14px; border-radius:10px; font-weight:800; font-size:15px; cursor:pointer; box-shadow: 0 6px 20px rgba(212,175,55,0.35); transition: 0.2s;">
                Login to Account
            </button>
        </form>
    </div>
</div>

<script>
const isLoggedIn = <?= $is_logged_in ?>;
let pendingBookingUrl = '';

function handleBooking(event, targetUrl) {
    event.preventDefault();
    pendingBookingUrl = targetUrl;

    if (!isLoggedIn) {
        document.getElementById('loginPromptModal').style.display = 'flex';
        return false;
    }

    // यदि लगइन छ भने, 13+ उमेरको वार्निङ पपअप देखाउने
    document.getElementById('ageWarningModal').style.display = 'flex';
}

// 13+ वार्निङ कन्फर्म गरेपछि बुक पृष्ठमा जाने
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

function closeLoginPrompt() {
    document.getElementById('loginPromptModal').style.display = 'none';
}

function openClientLoginModal() {
    document.getElementById('loginPromptModal').style.display = 'none';
    document.getElementById('clientLoginModal').style.display = 'flex';
}

function closeClientLoginModal() {
    document.getElementById('clientLoginModal').style.display = 'none';
}

let currentGenre = 'All';

function filterGenre(genre, btnElement) {
    currentGenre = genre;
    document.querySelectorAll('.genre-filter-btn').forEach(btn => {
        btn.style.background = '#141414';
        btn.style.borderColor = 'rgba(255,255,255,0.15)';
    });
    btnElement.style.background = '#e50914';
    btnElement.style.borderColor = '#e50914';
    filterMovies();
}

function filterMovies() {
    let query = document.getElementById('movieSearch').value.toLowerCase().trim();
    let cards = document.querySelectorAll('#moviesGrid .movie-card');
    let visibleCount = 0;

    cards.forEach(card => {
        let title = card.getAttribute('data-title') || '';
        let genre = card.getAttribute('data-genre') || '';

        let matchQuery = (title.includes(query) || genre.includes(query));
        let matchGenre = (currentGenre === 'All' || genre.includes(currentGenre.toLowerCase()));

        if (matchQuery && matchGenre) {
            card.style.display = 'flex';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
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
    
    let embedUrl = url;
    if (url.includes('watch?v=')) {
        embedUrl = url.replace('watch?v=', 'embed/');
    } else if (url.includes('youtu.be/')) {
        embedUrl = url.replace('youtu.be/', 'www.youtube.com/embed/');
    }

    titleEl.innerText = title + ' - Official Trailer';
    iframe.src = embedUrl;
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