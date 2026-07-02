ALTER TABLE `{{prefix}}ai_settings`
  ADD COLUMN `chat_model` VARCHAR(100) NOT NULL DEFAULT 'gpt-4o-mini' AFTER `image_model`;
