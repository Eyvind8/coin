CREATE TABLE IF NOT EXISTS olx_ads (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    olx_id VARCHAR(255) NOT NULL UNIQUE,
    title VARCHAR(500) NOT NULL,
    price INT NOT NULL,
    currency VARCHAR(10) DEFAULT 'UAH',
    description LONGTEXT,
    raw_data JSON,
    url VARCHAR(1000) NOT NULL,
    photos_count INT DEFAULT 0,
    category VARCHAR(255),
    seller_id VARCHAR(255),
    seller_name VARCHAR(255),
    seller_ads_count INT DEFAULT 0,
    seller_rating DECIMAL(3,2) DEFAULT 0,
    status ENUM('active','sold','removed') DEFAULT 'active',
    urgency_flags JSON,
    published_at TIMESTAMP NULL,
    first_seen_at TIMESTAMP NULL,
    last_updated_at TIMESTAMP NULL,
    removed_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_status (status),
    INDEX idx_price (price),
    INDEX idx_created (created_at),
    INDEX idx_seller (seller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS seller_profiles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    seller_id VARCHAR(255) NOT NULL UNIQUE,
    seller_name VARCHAR(255),
    seller_rating DECIMAL(3,2) DEFAULT 0,
    olx_ads_count INT DEFAULT 0,
    db_ads_count INT DEFAULT 0,
    analyzed_count INT DEFAULT 0,
    skip_count INT DEFAULT 0,
    pass_count INT DEFAULT 0,
    ok_count INT DEFAULT 0,
    good_count INT DEFAULT 0,
    gold_count INT DEFAULT 0,
    avg_base_score DECIMAL(5,2) DEFAULT 0,
    is_dealer TINYINT(1) DEFAULT 0,
    last_seen_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_is_dealer (is_dealer),
    INDEX idx_gold_count (gold_count DESC),
    INDEX idx_db_ads_count (db_ads_count DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS coin_analyses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    olx_ad_id BIGINT UNSIGNED NOT NULL,
    base_score INT DEFAULT 0,
    score_breakdown JSON,
    ai_analysis JSON,
    price_comparison JSON,
    verdict ENUM('SKIP','PASS','OK','GOOD','PLATINUM','UNKNOWN','ERROR') DEFAULT 'UNKNOWN',
    margin_percent DECIMAL(8,2) DEFAULT 0,
    profit_uah INT DEFAULT 0,
    risk_score INT DEFAULT 0,
    status ENUM('pending','analyzing','completed','failed','skipped') DEFAULT 'pending',
    prices JSON,
    is_fresh_deal TINYINT(1) DEFAULT 0,
    analyzed_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    FOREIGN KEY (olx_ad_id) REFERENCES olx_ads(id) ON DELETE CASCADE,
    INDEX idx_verdict (verdict),
    INDEX idx_status (status),
    INDEX idx_margin (margin_percent)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS price_sources (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    coin_analysis_id BIGINT UNSIGNED NOT NULL,
    platform ENUM('ebay','catawiki','numista','amazon','other') NOT NULL,
    title VARCHAR(500),
    price DECIMAL(10,2),
    currency VARCHAR(10),
    url VARCHAR(1000),
    raw_data JSON,
    fetched_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    FOREIGN KEY (coin_analysis_id) REFERENCES coin_analyses(id) ON DELETE CASCADE,
    INDEX idx_platform (platform),
    INDEX idx_analysis (coin_analysis_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS telegram_alerts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    coin_analysis_id BIGINT UNSIGNED NOT NULL,
    message TEXT NOT NULL,
    sent_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    FOREIGN KEY (coin_analysis_id) REFERENCES coin_analyses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS jobs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    queue VARCHAR(255) NOT NULL,
    payload LONGTEXT NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL,
    reserved_at INT UNSIGNED NULL,
    available_at INT UNSIGNED NOT NULL,
    created_at INT UNSIGNED NOT NULL,
    INDEX idx_queue_reserved (queue, reserved_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS failed_jobs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid VARCHAR(255) NOT NULL UNIQUE,
    connection TEXT NOT NULL,
    queue TEXT NOT NULL,
    payload LONGTEXT NOT NULL,
    exception LONGTEXT NOT NULL,
    failed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cache (
    `key` VARCHAR(255) NOT NULL PRIMARY KEY,
    value MEDIUMTEXT NOT NULL,
    expiration INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cache_locks (
    `key` VARCHAR(255) NOT NULL PRIMARY KEY,
    owner VARCHAR(255) NOT NULL,
    expiration INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
