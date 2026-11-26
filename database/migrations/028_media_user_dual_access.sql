-- Acceso dual Plex + Jellyfin en la misma ficha (uno, el otro o ambos).
ALTER TABLE `media_users`
    ADD COLUMN `jellyfin_server_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `server_id`,
    ADD COLUMN `jellyfin_external_id` VARCHAR(191) NULL DEFAULT NULL AFTER `external_id`,
    ADD KEY `idx_media_users_jellyfin_server` (`jellyfin_server_id`),
    ADD KEY `idx_media_users_jellyfin_external` (`jellyfin_external_id`);
