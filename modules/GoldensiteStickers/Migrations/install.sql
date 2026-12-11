CREATE TABLE IF NOT EXISTS goldensite_sticker_packs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    active TINYINT NOT NULL DEFAULT 1,
    source_archive VARCHAR(64) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS goldensite_stickers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pack_id INT UNSIGNED NOT NULL,
    sticker_key VARCHAR(80) NOT NULL,
    label VARCHAR(100) NOT NULL,
    image_url VARCHAR(255) NOT NULL,
    sha256 CHAR(64) NOT NULL,
    active TINYINT NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    UNIQUE KEY pack_sticker (pack_id,sticker_key),
    FOREIGN KEY (pack_id) REFERENCES goldensite_sticker_packs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS goldensite_sticker_reactions (
    subject_kind VARCHAR(12) NOT NULL,
    subject_id BIGINT UNSIGNED NOT NULL,
    user_id INT NOT NULL,
    sticker_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (subject_kind,subject_id,user_id),
    INDEX sticker_counts (subject_kind,subject_id,sticker_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (sticker_id) REFERENCES goldensite_stickers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
