CREATE TABLE IF NOT EXISTS `{{prefix}}custom_fonts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `label` VARCHAR(150) NOT NULL,
  `css_family` VARCHAR(150) NOT NULL,
  `media_file_id` INT UNSIGNED NULL,
  `format` VARCHAR(10) NOT NULL DEFAULT 'woff2',
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_custom_fonts_family` (`css_family`),
  CONSTRAINT `fk_custom_fonts_media` FOREIGN KEY (`media_file_id`) REFERENCES `{{prefix}}media_files` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
