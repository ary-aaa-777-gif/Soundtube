-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 07, 2026 at 05:35 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `soundtube`
--

-- --------------------------------------------------------

--
-- Table structure for table `app_settings`
--

CREATE TABLE `app_settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `parent_id` bigint(20) UNSIGNED DEFAULT NULL,
  `cover_path` varchar(500) NOT NULL DEFAULT '',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `comments`
--

CREATE TABLE `comments` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `video_ref` varchar(255) NOT NULL DEFAULT '',
  `video_id` varchar(80) DEFAULT NULL,
  `video_file` varchar(255) DEFAULT NULL,
  `user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `legacy_user_id` bigint(20) UNSIGNED DEFAULT NULL,
  `username` varchar(80) NOT NULL DEFAULT 'User',
  `content` text NOT NULL,
  `date_label` varchar(50) NOT NULL DEFAULT '',
  `created_at` datetime DEFAULT NULL,
  `imported_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `music_tracks`
--

CREATE TABLE `music_tracks` (
  `id` varchar(80) NOT NULL,
  `file` varchar(255) NOT NULL,
  `title` varchar(255) NOT NULL DEFAULT '',
  `artist` varchar(255) NOT NULL DEFAULT '',
  `cover_path` varchar(255) NOT NULL DEFAULT '',
  `uploader_id` bigint(20) UNSIGNED DEFAULT NULL,
  `uploader_username` varchar(80) DEFAULT NULL,
  `likes_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `date_label` varchar(50) NOT NULL DEFAULT '',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pending_videos`
--

CREATE TABLE `pending_videos` (
  `id` varchar(80) NOT NULL,
  `file` varchar(255) NOT NULL,
  `original_name` varchar(255) NOT NULL DEFAULT '',
  `caption` varchar(500) NOT NULL DEFAULT '',
  `thumbnail` varchar(255) NOT NULL DEFAULT '',
  `category_name` varchar(120) NOT NULL DEFAULT '',
  `subcategory_name` varchar(120) NOT NULL DEFAULT '',
  `duration` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `uploader_id` bigint(20) UNSIGNED DEFAULT NULL,
  `uploader_username` varchar(80) DEFAULT NULL,
  `date_label` varchar(50) NOT NULL DEFAULT '',
  `submitted_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `schema_migrations`
--

CREATE TABLE `schema_migrations` (
  `version` varchar(40) NOT NULL,
  `applied_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `username` varchar(80) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` varchar(20) NOT NULL DEFAULT 'user',
  `profile_image` varchar(500) DEFAULT NULL,
  `remember_token_hash` char(64) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_music_likes`
--

CREATE TABLE `user_music_likes` (
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `music_ref` varchar(255) NOT NULL,
  `music_id` varchar(80) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_music_saves`
--

CREATE TABLE `user_music_saves` (
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `music_ref` varchar(255) NOT NULL,
  `music_id` varchar(80) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_video_likes`
--

CREATE TABLE `user_video_likes` (
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `video_ref` varchar(255) NOT NULL,
  `video_id` varchar(80) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_video_saves`
--

CREATE TABLE `user_video_saves` (
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `video_ref` varchar(255) NOT NULL,
  `video_id` varchar(80) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `videos`
--

CREATE TABLE `videos` (
  `id` varchar(80) NOT NULL,
  `file` varchar(255) NOT NULL,
  `original_name` varchar(255) NOT NULL DEFAULT '',
  `caption` varchar(500) NOT NULL DEFAULT '',
  `thumbnail` varchar(255) NOT NULL DEFAULT '',
  `category_id` bigint(20) UNSIGNED DEFAULT NULL,
  `subcategory_id` bigint(20) UNSIGNED DEFAULT NULL,
  `category_name` varchar(120) NOT NULL DEFAULT '',
  `subcategory_name` varchar(120) NOT NULL DEFAULT '',
  `duration` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `likes_count` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `views_count` bigint(20) UNSIGNED NOT NULL DEFAULT 0,
  `uploader_id` bigint(20) UNSIGNED DEFAULT NULL,
  `uploader_username` varchar(80) DEFAULT NULL,
  `date_label` varchar(50) NOT NULL DEFAULT '',
  `published_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `video_watch_history`
--

CREATE TABLE `video_watch_history` (
  `user_id` bigint(20) UNSIGNED NOT NULL,
  `video_id` varchar(80) NOT NULL,
  `video_file` varchar(255) DEFAULT NULL,
  `watched_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `app_settings`
--
ALTER TABLE `app_settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_categories_parent` (`parent_id`),
  ADD KEY `idx_categories_name` (`name`);

--
-- Indexes for table `comments`
--
ALTER TABLE `comments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_comments_video_id` (`video_id`),
  ADD KEY `idx_comments_video_file` (`video_file`),
  ADD KEY `idx_comments_user` (`user_id`),
  ADD KEY `idx_comments_legacy_user` (`legacy_user_id`);

--
-- Indexes for table `music_tracks`
--
ALTER TABLE `music_tracks`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_music_file` (`file`),
  ADD KEY `idx_music_uploader` (`uploader_id`),
  ADD KEY `idx_music_title` (`title`);

--
-- Indexes for table `pending_videos`
--
ALTER TABLE `pending_videos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pending_videos_file` (`file`),
  ADD KEY `idx_pending_uploader` (`uploader_id`);

--
-- Indexes for table `schema_migrations`
--
ALTER TABLE `schema_migrations`
  ADD PRIMARY KEY (`version`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_username` (`username`),
  ADD KEY `idx_users_role` (`role`);

--
-- Indexes for table `user_music_likes`
--
ALTER TABLE `user_music_likes`
  ADD PRIMARY KEY (`user_id`,`music_ref`),
  ADD KEY `idx_uml_music_id` (`music_id`);

--
-- Indexes for table `user_music_saves`
--
ALTER TABLE `user_music_saves`
  ADD PRIMARY KEY (`user_id`,`music_ref`),
  ADD KEY `idx_ums_music_id` (`music_id`);

--
-- Indexes for table `user_video_likes`
--
ALTER TABLE `user_video_likes`
  ADD PRIMARY KEY (`user_id`,`video_ref`),
  ADD KEY `idx_uvl_video_id` (`video_id`);

--
-- Indexes for table `user_video_saves`
--
ALTER TABLE `user_video_saves`
  ADD PRIMARY KEY (`user_id`,`video_ref`),
  ADD KEY `idx_uvs_video_id` (`video_id`);

--
-- Indexes for table `videos`
--
ALTER TABLE `videos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_videos_file` (`file`),
  ADD KEY `idx_videos_category` (`category_id`),
  ADD KEY `idx_videos_subcategory` (`subcategory_id`),
  ADD KEY `idx_videos_uploader` (`uploader_id`),
  ADD KEY `idx_videos_published` (`published_at`);

--
-- Indexes for table `video_watch_history`
--
ALTER TABLE `video_watch_history`
  ADD PRIMARY KEY (`user_id`,`video_id`),
  ADD KEY `idx_watch_history_watched_at` (`watched_at`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `comments`
--
ALTER TABLE `comments`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `categories`
--
ALTER TABLE `categories`
  ADD CONSTRAINT `fk_categories_parent` FOREIGN KEY (`parent_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `music_tracks`
--
ALTER TABLE `music_tracks`
  ADD CONSTRAINT `fk_music_uploader` FOREIGN KEY (`uploader_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `pending_videos`
--
ALTER TABLE `pending_videos`
  ADD CONSTRAINT `fk_pending_uploader` FOREIGN KEY (`uploader_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `user_music_likes`
--
ALTER TABLE `user_music_likes`
  ADD CONSTRAINT `fk_uml_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `user_music_saves`
--
ALTER TABLE `user_music_saves`
  ADD CONSTRAINT `fk_ums_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `user_video_likes`
--
ALTER TABLE `user_video_likes`
  ADD CONSTRAINT `fk_uvl_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `user_video_saves`
--
ALTER TABLE `user_video_saves`
  ADD CONSTRAINT `fk_uvs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `videos`
--
ALTER TABLE `videos`
  ADD CONSTRAINT `fk_videos_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_videos_subcategory` FOREIGN KEY (`subcategory_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_videos_uploader` FOREIGN KEY (`uploader_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Constraints for table `video_watch_history`
--
ALTER TABLE `video_watch_history`
  ADD CONSTRAINT `fk_watch_history_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
