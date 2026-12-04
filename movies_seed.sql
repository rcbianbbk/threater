-- Run this in phpMyAdmin after selecting the application's database.
-- The guarded DDL also supports the older project schema.
SET @movie_seed_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movies' AND COLUMN_NAME = 'language') = 0,
    'ALTER TABLE movies ADD COLUMN language VARCHAR(50) DEFAULT NULL',
    'SELECT 1'
);
PREPARE movie_seed_stmt FROM @movie_seed_ddl;
EXECUTE movie_seed_stmt;
DEALLOCATE PREPARE movie_seed_stmt;

SET @movie_seed_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movies' AND COLUMN_NAME = 'release_date') = 0,
    'ALTER TABLE movies ADD COLUMN release_date DATE DEFAULT NULL',
    'SELECT 1'
);
PREPARE movie_seed_stmt FROM @movie_seed_ddl;
EXECUTE movie_seed_stmt;
DEALLOCATE PREPARE movie_seed_stmt;

SET @movie_seed_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movies' AND COLUMN_NAME = 'show_times') = 0,
    'ALTER TABLE movies ADD COLUMN show_times VARCHAR(255) DEFAULT ''10:30 AM, 02:00 PM, 05:30 PM, 08:45 PM''',
    'SELECT 1'
);
PREPARE movie_seed_stmt FROM @movie_seed_ddl;
EXECUTE movie_seed_stmt;
DEALLOCATE PREPARE movie_seed_stmt;

SET @movie_seed_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movies' AND COLUMN_NAME = 'poster_url') = 0,
    'ALTER TABLE movies ADD COLUMN poster_url VARCHAR(500) DEFAULT NULL',
    'SELECT 1'
);
PREPARE movie_seed_stmt FROM @movie_seed_ddl;
EXECUTE movie_seed_stmt;
DEALLOCATE PREPARE movie_seed_stmt;

SET @movie_seed_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movies' AND COLUMN_NAME = 'trailer_url') = 0,
    'ALTER TABLE movies ADD COLUMN trailer_url VARCHAR(500) DEFAULT NULL',
    'SELECT 1'
);
PREPARE movie_seed_stmt FROM @movie_seed_ddl;
EXECUTE movie_seed_stmt;
DEALLOCATE PREPARE movie_seed_stmt;

SET @movie_seed_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movies' AND COLUMN_NAME = 'status') = 0,
    'ALTER TABLE movies ADD COLUMN status VARCHAR(50) DEFAULT ''now_showing''',
    'SELECT 1'
);
PREPARE movie_seed_stmt FROM @movie_seed_ddl;
EXECUTE movie_seed_stmt;
DEALLOCATE PREPARE movie_seed_stmt;

SET @movie_seed_ddl = IF(
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movies' AND COLUMN_NAME = 'rating') = 0,
    'ALTER TABLE movies ADD COLUMN rating DECIMAL(3,1) DEFAULT 4.5',
    'SELECT 1'
);
PREPARE movie_seed_stmt FROM @movie_seed_ddl;
EXECUTE movie_seed_stmt;
DEALLOCATE PREPARE movie_seed_stmt;

ALTER TABLE movies
    MODIFY COLUMN status VARCHAR(50) DEFAULT 'now_showing';
ALTER TABLE movies
    MODIFY COLUMN rating DECIMAL(3,1) DEFAULT 4.5;

UPDATE movies
SET status = 'now_showing'
WHERE status IS NULL
   OR TRIM(status) = ''
   OR LOWER(TRIM(status)) = 'now showing'
   OR LOWER(TRIM(status)) NOT IN ('now_showing', 'now showing', 'coming_soon', 'coming soon');

UPDATE movies
SET status = 'coming_soon'
WHERE LOWER(TRIM(status)) = 'coming soon';

DROP TEMPORARY TABLE IF EXISTS theater_movie_seed;
CREATE TEMPORARY TABLE theater_movie_seed (
    title VARCHAR(200) PRIMARY KEY,
    genre VARCHAR(100) NOT NULL,
    language VARCHAR(50) DEFAULT NULL,
    duration INT NOT NULL,
    release_date DATE DEFAULT NULL,
    description TEXT DEFAULT NULL,
    rating DECIMAL(3,1) DEFAULT 4.5,
    price DECIMAL(10,2) DEFAULT 350.00,
    show_times VARCHAR(255) DEFAULT NULL,
    poster_url VARCHAR(500) DEFAULT NULL,
    trailer_url VARCHAR(500) DEFAULT NULL,
    status VARCHAR(50) DEFAULT 'now_showing'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO theater_movie_seed
    (title, genre, language, duration, release_date, description, rating, price, show_times, poster_url, trailer_url, status)
VALUES
    ('Ramayana', 'Epic / Fantasy / Drama', 'Hindi', 195, '2026-11-05', 'A sweeping mythological epic retelling the journey of Rama.', 8.7, 450.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1500530855697-b586d89ba3ee?w=600', 'https://www.youtube.com/results?search_query=Ramayana+official+trailer', 'now_showing'),
    ('Batulo Jun', 'Romance / Family Drama', 'Nepali', 154, '2026-11-12', 'A Nepali romance about family, connection, and belonging.', 7.8, 350.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1516589178581-6cd7833ae3b2?w=600', 'https://www.youtube.com/results?search_query=Batulo+Jun+official+trailer', 'now_showing'),
    ('Chhakka Panja 5', 'Comedy / Drama', 'Nepali', 150, '2024-10-03', 'A Nepali comedy-drama bringing familiar characters into a new story.', 7.0, 350.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1524985069026-dd778a71c7b4?w=600', 'https://www.youtube.com/results?search_query=Chhakka+Panja+5+official+trailer', 'now_showing'),
    ('12 Gaun', 'Action / Drama', 'Nepali', 145, '2024-10-10', 'An action drama rooted in village life and family ties.', 7.2, 350.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1500534623283-312aade485b7?w=600', 'https://www.youtube.com/results?search_query=12+Gaun+official+trailer', 'now_showing'),
    ('Purna Bahadur Ko Sarangi', 'Drama / Family', 'Nepali', 138, '2024-10-31', 'A heartfelt family drama celebrating music and Nepali culture.', 8.5, 350.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1470252649378-9c29740c9fa8?w=600', 'https://www.youtube.com/results?search_query=Purna+Bahadur+Ko+Sarangi+official+trailer', 'now_showing'),
    ('Pushpa 2', 'Action / Crime / Drama', 'Hindi', 200, '2024-12-05', 'A high-stakes action drama about power, ambition, and a smuggling empire.', 7.8, 400.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1519608487953-e999c86e7455?w=600', 'https://www.youtube.com/results?search_query=Pushpa+2+official+trailer', 'now_showing'),
    ('Singham Again', 'Action / Crime / Drama', 'Hindi', 144, '2024-11-01', 'An action-packed police drama with a team of heroes facing a powerful adversary.', 6.5, 400.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1485846234645-a62644f84728?w=600', 'https://www.youtube.com/results?search_query=Singham+Again+official+trailer', 'now_showing'),
    ('Bhool Bhulaiyaa 3', 'Comedy / Horror', 'Hindi', 158, '2024-11-01', 'A supernatural comedy returns with mysteries inside a haunted mansion.', 6.8, 350.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?w=600', 'https://www.youtube.com/results?search_query=Bhool+Bhulaiyaa+3+official+trailer', 'now_showing'),
    ('Avengers: Doomsday', 'Action / Sci-Fi / Adventure', 'English', 150, '2026-12-18', 'Earth heroes unite against a new threat to the multiverse.', 8.0, 500.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1536440136628-849c177e76a1?w=600', 'https://www.youtube.com/results?search_query=Avengers%3A+Doomsday+official+trailer', 'coming_soon'),
    ('Dune: Part Three', 'Sci-Fi / Adventure / Drama', 'English', 165, '2026-12-18', 'The next chapter of a sweeping science-fiction saga on Arrakis.', 8.2, 500.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?w=600', 'https://www.youtube.com/results?search_query=Dune%3A+Part+Three+official+trailer', 'coming_soon'),
    ('Moana 2', 'Animation / Adventure / Family', 'English', 100, '2024-11-27', 'Moana and Maui set sail on a new voyage across the ocean.', 7.0, 350.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1473116763249-2faaef81ccda?w=600', 'https://www.youtube.com/results?search_query=Moana+2+official+trailer', 'now_showing'),
    ('Mufasa', 'Animation / Adventure / Family', 'English', 118, '2024-12-20', 'A journey through the origins and early life of Mufasa.', 7.5, 350.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1546182990-dffeafbe841d?w=600', 'https://www.youtube.com/results?search_query=Mufasa+official+trailer', 'now_showing'),
    ('The Angry Birds Movie 3', 'Animation / Comedy / Family', 'English', 100, '2026-12-23', 'Red, Chuck, and the flock return for another animated adventure.', 7.0, 350.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1635805737707-575885ab0820?w=600', 'https://www.youtube.com/results?search_query=The+Angry+Birds+Movie+3+official+trailer', 'coming_soon'),
    ('Jumanji: Open World', 'Action / Adventure / Comedy', 'English', 125, '2026-12-25', 'A new game draws its players into an unpredictable world.', 7.2, 400.00, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'https://images.unsplash.com/photo-1489599849927-2ee91cede3ba?w=600', 'https://www.youtube.com/results?search_query=Jumanji%3A+Open+World+official+trailer', 'coming_soon');

UPDATE movies AS m
JOIN theater_movie_seed AS s ON s.title = m.title
SET m.genre = s.genre,
    m.language = s.language,
    m.duration = s.duration,
    m.release_date = s.release_date,
    m.description = s.description,
    m.rating = s.rating,
    m.price = s.price,
    m.show_times = s.show_times,
    m.poster_url = s.poster_url,
    m.trailer_url = CASE WHEN m.trailer_url IS NULL OR TRIM(m.trailer_url) = '' THEN s.trailer_url ELSE m.trailer_url END,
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
FROM theater_movie_seed AS s
WHERE NOT EXISTS (
    SELECT 1
    FROM movies AS m
    WHERE m.title = s.title
);

DROP TEMPORARY TABLE theater_movie_seed;

UPDATE movies
SET trailer_url = CONCAT(
    'https://www.youtube.com/results?search_query=',
    REPLACE(REPLACE(REPLACE(TRIM(title), '&', '%26'), ' ', '+'), ':', '%3A'),
    '+official+trailer'
)
WHERE trailer_url IS NULL OR TRIM(trailer_url) = '';
