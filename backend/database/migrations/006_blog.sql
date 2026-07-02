CREATE TABLE IF NOT EXISTS `{{prefix}}blog_categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(255) NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL,
  `deleted_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_blog_cat_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{prefix}}blog_category_translations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `locale` VARCHAR(5) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `description` TEXT NULL,
  `meta_title` VARCHAR(255) NULL,
  `meta_description` VARCHAR(500) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_blog_cat_tr` (`category_id`, `locale`),
  CONSTRAINT `fk_blog_cat_tr` FOREIGN KEY (`category_id`) REFERENCES `{{prefix}}blog_categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{prefix}}blog_tags` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(150) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_blog_tag_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{prefix}}blog_tag_translations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tag_id` INT UNSIGNED NOT NULL,
  `locale` VARCHAR(5) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_blog_tag_tr` (`tag_id`, `locale`),
  CONSTRAINT `fk_blog_tag_tr` FOREIGN KEY (`tag_id`) REFERENCES `{{prefix}}blog_tags` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{prefix}}blog_articles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NULL,
  `slug` VARCHAR(255) NOT NULL,
  `cover_media_id` INT UNSIGNED NULL,
  `status` ENUM('draft','scheduled','published','needs_review') NOT NULL DEFAULT 'draft',
  `publish_at` DATETIME NULL,
  `author_id` INT UNSIGNED NULL,
  `is_ai_generated` TINYINT(1) NOT NULL DEFAULT 0,
  `canonical_url` VARCHAR(500) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL,
  `deleted_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_blog_article_slug` (`slug`),
  KEY `idx_blog_article_status` (`status`),
  CONSTRAINT `fk_blog_article_cat` FOREIGN KEY (`category_id`) REFERENCES `{{prefix}}blog_categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_blog_article_cover` FOREIGN KEY (`cover_media_id`) REFERENCES `{{prefix}}media_files` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{prefix}}blog_article_translations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `article_id` INT UNSIGNED NOT NULL,
  `locale` VARCHAR(5) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `excerpt` VARCHAR(500) NULL,
  `content` LONGTEXT NULL,
  `meta_title` VARCHAR(255) NULL,
  `meta_description` VARCHAR(500) NULL,
  `og_title` VARCHAR(255) NULL,
  `og_description` VARCHAR(500) NULL,
  `keywords` VARCHAR(500) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_blog_article_tr` (`article_id`, `locale`),
  CONSTRAINT `fk_blog_article_tr` FOREIGN KEY (`article_id`) REFERENCES `{{prefix}}blog_articles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{prefix}}blog_article_tags` (
  `article_id` INT UNSIGNED NOT NULL,
  `tag_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`article_id`, `tag_id`),
  CONSTRAINT `fk_bat_article` FOREIGN KEY (`article_id`) REFERENCES `{{prefix}}blog_articles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bat_tag` FOREIGN KEY (`tag_id`) REFERENCES `{{prefix}}blog_tags` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{prefix}}blog_topic_queue` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NULL,
  `topic` VARCHAR(500) NOT NULL,
  `target_languages` VARCHAR(50) NOT NULL DEFAULT 'fa',
  `priority` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `length_target` VARCHAR(20) NOT NULL DEFAULT 'medium',
  `keywords` VARCHAR(500) NULL,
  `tone` VARCHAR(100) NULL,
  `custom_instructions` TEXT NULL,
  `images_count` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `publish_after_generation` ENUM('draft','published') NOT NULL DEFAULT 'draft',
  `status` ENUM('pending','queued','done','failed') NOT NULL DEFAULT 'pending',
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_topic_queue_cat` FOREIGN KEY (`category_id`) REFERENCES `{{prefix}}blog_categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
