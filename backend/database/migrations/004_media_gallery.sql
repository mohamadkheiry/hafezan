CREATE TABLE IF NOT EXISTS `{{prefix}}gallery_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(255) NOT NULL,
  `media_type` ENUM('image','video_upload','external_video') NOT NULL,
  `media_file_id` INT UNSIGNED NULL,
  `external_url` VARCHAR(500) NULL,
  `cover_image_media_id` INT UNSIGNED NULL,
  `description` TEXT NULL,
  `status` ENUM('published','draft') NOT NULL DEFAULT 'published',
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL,
  `deleted_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_gallery_media` FOREIGN KEY (`media_file_id`) REFERENCES `{{prefix}}media_files` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_gallery_cover` FOREIGN KEY (`cover_image_media_id`) REFERENCES `{{prefix}}media_files` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
