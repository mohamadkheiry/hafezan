CREATE TABLE IF NOT EXISTS `{{prefix}}ai_prompt_templates` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(150) NOT NULL,
  `type` ENUM('article','image','seo') NOT NULL,
  `template_text` TEXT NOT NULL,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{prefix}}ai_settings` (
  `id` TINYINT UNSIGNED NOT NULL,
  `api_key` TEXT NULL,
  `base_url` VARCHAR(255) NOT NULL DEFAULT 'https://api.openai.com/v1',
  `text_model` VARCHAR(100) NOT NULL DEFAULT 'gpt-4o-mini',
  `image_model` VARCHAR(100) NOT NULL DEFAULT 'gpt-image-1',
  `max_tokens` INT UNSIGNED NOT NULL DEFAULT 2000,
  `temperature` DECIMAL(3,2) NOT NULL DEFAULT 0.70,
  `default_language` VARCHAR(5) NOT NULL DEFAULT 'fa',
  `timeout_seconds` SMALLINT UNSIGNED NOT NULL DEFAULT 90,
  `retry_count` TINYINT UNSIGNED NOT NULL DEFAULT 2,
  `auto_publish` TINYINT(1) NOT NULL DEFAULT 0,
  `default_images_per_article` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `system_prompt` TEXT NULL,
  `article_prompt_template` TEXT NULL,
  `seo_prompt_template` TEXT NULL,
  `image_prompt_template` TEXT NULL,
  `updated_by` INT UNSIGNED NULL,
  `updated_at` DATETIME NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{prefix}}ai_generation_jobs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `topic_queue_id` INT UNSIGNED NULL,
  `blog_article_id` INT UNSIGNED NULL,
  `status` ENUM('pending','processing','completed','failed','cancelled','needs_review') NOT NULL DEFAULT 'pending',
  `prompt_used` LONGTEXT NULL,
  `response_snapshot` LONGTEXT NULL,
  `images_requested` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `images_generated` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `error_message` TEXT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `started_at` DATETIME NULL,
  `finished_at` DATETIME NULL,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ai_job_status` (`status`),
  CONSTRAINT `fk_ai_job_topic` FOREIGN KEY (`topic_queue_id`) REFERENCES `{{prefix}}blog_topic_queue` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ai_job_article` FOREIGN KEY (`blog_article_id`) REFERENCES `{{prefix}}blog_articles` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{{prefix}}ai_generation_images` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `job_id` INT UNSIGNED NOT NULL,
  `media_file_id` INT UNSIGNED NULL,
  `prompt_used` TEXT NULL,
  `status` ENUM('pending','completed','failed') NOT NULL DEFAULT 'pending',
  `error_message` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_ai_image_job` FOREIGN KEY (`job_id`) REFERENCES `{{prefix}}ai_generation_jobs` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ai_image_media` FOREIGN KEY (`media_file_id`) REFERENCES `{{prefix}}media_files` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
