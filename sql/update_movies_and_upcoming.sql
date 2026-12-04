-- Run in phpMyAdmin after selecting the application database.
-- Trailer fallbacks open YouTube search results until a verified video URL is supplied.

SET @movie_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movies' AND COLUMN_NAME = 'language') = 0,
    'ALTER TABLE movies ADD COLUMN language VARCHAR(50) DEFAULT NULL',
    'SELECT 1'
);
PREPARE movie_stmt FROM @movie_ddl;
EXECUTE movie_stmt;
DEALLOCATE PREPARE movie_stmt;

SET @movie_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movies' AND COLUMN_NAME = 'release_date') = 0,
    'ALTER TABLE movies ADD COLUMN release_date DATE DEFAULT NULL',
    'SELECT 1'
);
PREPARE movie_stmt FROM @movie_ddl;
EXECUTE movie_stmt;
DEALLOCATE PREPARE movie_stmt;

SET @movie_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movies' AND COLUMN_NAME = 'show_times') = 0,
    'ALTER TABLE movies ADD COLUMN show_times VARCHAR(255) DEFAULT ''10:30 AM, 02:00 PM, 05:30 PM, 08:45 PM''',
    'SELECT 1'
);
PREPARE movie_stmt FROM @movie_ddl;
EXECUTE movie_stmt;
DEALLOCATE PREPARE movie_stmt;

SET @movie_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movies' AND COLUMN_NAME = 'poster_url') = 0,
    'ALTER TABLE movies ADD COLUMN poster_url VARCHAR(500) DEFAULT NULL',
    'SELECT 1'
);
PREPARE movie_stmt FROM @movie_ddl;
EXECUTE movie_stmt;
DEALLOCATE PREPARE movie_stmt;

SET @movie_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movies' AND COLUMN_NAME = 'trailer_url') = 0,
    'ALTER TABLE movies ADD COLUMN trailer_url VARCHAR(500) DEFAULT NULL',
    'SELECT 1'
);
PREPARE movie_stmt FROM @movie_ddl;
EXECUTE movie_stmt;
DEALLOCATE PREPARE movie_stmt;

SET @movie_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movies' AND COLUMN_NAME = 'status') = 0,
    'ALTER TABLE movies ADD COLUMN status VARCHAR(50) DEFAULT ''now_showing''',
    'SELECT 1'
);
PREPARE movie_stmt FROM @movie_ddl;
EXECUTE movie_stmt;
DEALLOCATE PREPARE movie_stmt;

SET @movie_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movies' AND COLUMN_NAME = 'rating') = 0,
    'ALTER TABLE movies ADD COLUMN rating DECIMAL(3,1) DEFAULT 4.5',
    'SELECT 1'
);
PREPARE movie_stmt FROM @movie_ddl;
EXECUTE movie_stmt;
DEALLOCATE PREPARE movie_stmt;

ALTER TABLE movies MODIFY COLUMN status VARCHAR(50) DEFAULT 'now_showing';
ALTER TABLE movies MODIFY COLUMN rating DECIMAL(3,1) DEFAULT 4.5;

UPDATE movies
SET status = 'now_showing'
WHERE status IS NULL
   OR TRIM(status) = ''
   OR LOWER(TRIM(status)) IN ('now showing', 'now_showing');

UPDATE movies
SET status = 'coming_soon'
WHERE LOWER(TRIM(status)) IN ('coming soon', 'upcoming', 'pre_order', 'pre-order');

UPDATE movies
SET trailer_url = CONCAT(
    'https://www.youtube.com/results?search_query=',
    REPLACE(
        REPLACE(
            REPLACE(CONCAT(title, ' official trailer'), ' ', '+'),
            ':', '%3A'
        ),
        '&', '%26'
    )
)
WHERE trailer_url IS NULL OR TRIM(trailer_url) = '';

SET @account_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role') = 0,
    'ALTER TABLE users ADD COLUMN role VARCHAR(30) NOT NULL DEFAULT ''member''',
    'SELECT 1'
);
PREPARE account_stmt FROM @account_ddl;
EXECUTE account_stmt;
DEALLOCATE PREPARE account_stmt;

SET @account_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'account_status') = 0,
    'ALTER TABLE users ADD COLUMN account_status VARCHAR(20) NOT NULL DEFAULT ''active''',
    'SELECT 1'
);
PREPARE account_stmt FROM @account_ddl;
EXECUTE account_stmt;
DEALLOCATE PREPARE account_stmt;

SET @booking_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'status') = 0,
    'ALTER TABLE bookings ADD COLUMN status VARCHAR(30) NOT NULL DEFAULT ''Active''',
    'SELECT 1'
);
PREPARE booking_stmt FROM @booking_ddl;
EXECUTE booking_stmt;
DEALLOCATE PREPARE booking_stmt;

SET @booking_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'payment_status') = 0,
    'ALTER TABLE bookings ADD COLUMN payment_status VARCHAR(50) DEFAULT ''Success''',
    'SELECT 1'
);
PREPARE booking_stmt FROM @booking_ddl;
EXECUTE booking_stmt;
DEALLOCATE PREPARE booking_stmt;

UPDATE users
SET account_status = 'active'
WHERE account_status IS NULL OR TRIM(account_status) = '';

UPDATE bookings
SET status = 'Cancelled',
    payment_status = 'Refunded'
WHERE LOWER(TRIM(COALESCE(status, ''))) IN ('cancelled', 'canceled')
   OR LOWER(TRIM(COALESCE(payment_status, ''))) IN ('cancelled', 'canceled', 'refund', 'refunded');

CREATE TABLE IF NOT EXISTS reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    subject VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('Pending', 'Reviewed', 'Resolved') NOT NULL DEFAULT 'Pending',
    admin_note TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reports_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TEMPORARY TABLE IF EXISTS theater_upcoming_seed;
CREATE TEMPORARY TABLE theater_upcoming_seed (
    title VARCHAR(200) PRIMARY KEY,
    genre VARCHAR(100) NOT NULL,
    language VARCHAR(50) DEFAULT NULL,
    duration INT NOT NULL,
    release_date DATE NOT NULL,
    description TEXT DEFAULT NULL,
    rating DECIMAL(3,1) DEFAULT 4.5,
    price DECIMAL(10,2) DEFAULT 350.00,
    show_times VARCHAR(255) DEFAULT NULL,
    poster_url VARCHAR(500) DEFAULT NULL,
    trailer_url VARCHAR(500) DEFAULT NULL,
    status VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO theater_upcoming_seed
    (title, genre, language, duration, release_date, description, rating, price, show_times, poster_url, trailer_url, status)
VALUES
    ('Avengers: Doomsday', 'Action / Sci-Fi / Adventure', 'English', 150, '2026-12-18', 'Earth heroes unite against a new threat to the multiverse.', 8.0, 500.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1536440136628-849c177e76a1?w=600', 'https://www.youtube.com/results?search_query=Avengers%3A+Doomsday+official+trailer', 'coming_soon'),
    ('Dune: Part Three', 'Sci-Fi / Adventure / Drama', 'English', 165, '2026-12-18', 'The next chapter of a sweeping science-fiction saga on Arrakis.', 8.2, 500.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?w=600', 'https://www.youtube.com/results?search_query=Dune%3A+Part+Three+official+trailer', 'coming_soon'),
    ('The Angry Birds Movie 3', 'Animation / Comedy / Family', 'English', 100, '2026-12-23', 'Red, Chuck, and the flock return for another animated adventure.', 7.0, 350.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1635805737707-575885ab0820?w=600', 'https://www.youtube.com/results?search_query=The+Angry+Birds+Movie+3+official+trailer', 'coming_soon'),
    ('Jumanji: Open World', 'Action / Adventure / Comedy', 'English', 125, '2026-12-25', 'A new game draws its players into an unpredictable world.', 7.2, 400.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1489599849927-2ee91cede3ba?w=600', 'https://www.youtube.com/results?search_query=Jumanji%3A+Open+World+official+trailer', 'coming_soon');

UPDATE movies AS m
JOIN theater_upcoming_seed AS s ON s.title = m.title
SET m.genre = s.genre,
    m.language = s.language,
    m.duration = s.duration,
    m.release_date = s.release_date,
    m.description = s.description,
    m.rating = s.rating,
    m.price = s.price,
    m.show_times = s.show_times,
    m.poster_url = s.poster_url,
    m.trailer_url = COALESCE(NULLIF(s.trailer_url, ''), m.trailer_url),
    m.status = s.status;

INSERT INTO movies
    (title, genre, language, duration, release_date, description, rating, price, show_times, poster_url, trailer_url, status)
SELECT
    s.title,
    s.genre,
    s.language,
    s.duration,
    s.release_date,
    s.description,
    s.rating,
    s.price,
    s.show_times,
    s.poster_url,
    s.trailer_url,
    s.status
FROM theater_upcoming_seed AS s
WHERE NOT EXISTS (
    SELECT 1 FROM movies AS m WHERE m.title = s.title
);

DROP TEMPORARY TABLE theater_upcoming_seed;
