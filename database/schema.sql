-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Dec 25, 2026 at 05:37 AM
-- Server version: 10.4.28-MariaDB
-- PHP Version: 8.2.4

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `cssd_system`
--

-- --------------------------------------------------------

--
-- Table structure for table `collection_records`
--

CREATE TABLE `collection_records` (
  `collection_id` int(11) NOT NULL,
  `instrument_id` int(11) NOT NULL,
  `collected_by` int(11) DEFAULT NULL,
  `handed_over_by` int(11) NOT NULL,
  `collected_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `damage_records`
--

CREATE TABLE `damage_records` (
  `damage_id` int(11) NOT NULL,
  `instrument_id` int(11) DEFAULT NULL,
  `report_type` enum('Damage','Missing') NOT NULL DEFAULT 'Damage',
  `damage_comment` text NOT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `recorded_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `department_id` int(11) NOT NULL,
  `department_name` varchar(100) NOT NULL,
  `contact_email` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `department_instrument_catalog`
--

CREATE TABLE `department_instrument_catalog` (
  `catalog_id` int(11) NOT NULL,
  `department_id` int(11) NOT NULL,
  `instrument_name` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `department_instrument_names`
--

CREATE TABLE `department_instrument_names` (
  `instrument_name_id` int(11) NOT NULL,
  `department_id` int(11) NOT NULL,
  `instrument_name` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `instruments`
--

CREATE TABLE `instruments` (
  `instrument_id` int(11) NOT NULL,
  `request_batch_id` varchar(64) DEFAULT NULL,
  `instrument_name` varchar(100) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `item_notes` text DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL,
  `received_by` int(11) DEFAULT NULL,
  `sterilization_duration` int(11) DEFAULT NULL,
  `remarks` text DEFAULT NULL,
  `current_status` varchar(50) DEFAULT 'Received',
  `created_at` datetime DEFAULT current_timestamp(),
  `item_type` varchar(50) DEFAULT 'Single Instrument',
  `item_category` varchar(100) DEFAULT NULL,
  `is_urgent` varchar(10) DEFAULT 'No',
  `expected_cycle_time` int(11) DEFAULT NULL,
  `urgency` varchar(20) DEFAULT 'Normal',
  `is_deleted` tinyint(1) NOT NULL DEFAULT 0,
  `deleted_by` int(11) DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `deletion_reason` text DEFAULT NULL,
  `status_before_deletion` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `mobile_push_tokens`
--

CREATE TABLE `mobile_push_tokens` (
  `token_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `expo_push_token` varchar(255) NOT NULL,
  `platform` varchar(20) DEFAULT 'android',
  `device_name` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `notification_id` int(11) NOT NULL,
  `instrument_id` int(11) DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL,
  `recipient_user_id` int(11) DEFAULT NULL,
  `request_type` varchar(20) DEFAULT NULL,
  `request_id` int(11) DEFAULT NULL,
  `message` text NOT NULL,
  `notification_status` varchar(20) DEFAULT 'unread',
  `sent_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `phcc_centers`
--

CREATE TABLE `phcc_centers` (
  `center_id` int(11) NOT NULL,
  `center_name` varchar(150) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `phcc_collection_records`
--

CREATE TABLE `phcc_collection_records` (
  `phcc_collection_id` int(11) NOT NULL,
  `request_id` int(11) NOT NULL,
  `collected_by_name` varchar(150) NOT NULL,
  `handed_over_by` int(11) NOT NULL,
  `collected_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `phcc_issue_reports`
--

CREATE TABLE `phcc_issue_reports` (
  `issue_id` int(11) NOT NULL,
  `request_id` int(11) NOT NULL,
  `report_type` enum('Damage','Missing') NOT NULL,
  `issue_comment` text NOT NULL,
  `recorded_by` int(11) NOT NULL,
  `recorded_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `phcc_requests`
--

CREATE TABLE `phcc_requests` (
  `request_id` int(11) NOT NULL,
  `center_id` int(11) NOT NULL,
  `submitted_by` int(11) NOT NULL,
  `submitted_name` varchar(150) NOT NULL,
  `clinic_number` varchar(50) NOT NULL,
  `is_urgent` varchar(10) NOT NULL DEFAULT 'No',
  `remarks` text DEFAULT NULL,
  `request_status` varchar(50) NOT NULL DEFAULT 'Received',
  `expected_cycle_time` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_deleted` tinyint(1) NOT NULL DEFAULT 0,
  `deleted_by` int(11) DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `deletion_reason` text DEFAULT NULL,
  `status_before_deletion` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `phcc_request_items`
--

CREATE TABLE `phcc_request_items` (
  `request_item_id` int(11) NOT NULL,
  `request_id` int(11) NOT NULL,
  `row_number` int(11) NOT NULL,
  `instrument_name` varchar(150) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `item_notes` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `phcc_status_history`
--

CREATE TABLE `phcc_status_history` (
  `history_id` int(11) NOT NULL,
  `request_id` int(11) NOT NULL,
  `status_name` varchar(50) NOT NULL,
  `changed_by` int(11) NOT NULL,
  `changed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `role_id` int(11) NOT NULL,
  `role_name` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `statuses`
--

CREATE TABLE `statuses` (
  `status_id` int(11) NOT NULL,
  `instrument_id` int(11) DEFAULT NULL,
  `status_name` varchar(50) NOT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `account_status` varchar(20) DEFAULT 'active',
  `role_id` int(11) DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `collection_records`
--
ALTER TABLE `collection_records`
  ADD PRIMARY KEY (`collection_id`),
  ADD KEY `instrument_id` (`instrument_id`),
  ADD KEY `collected_by` (`collected_by`),
  ADD KEY `handed_over_by` (`handed_over_by`);

--
-- Indexes for table `damage_records`
--
ALTER TABLE `damage_records`
  ADD PRIMARY KEY (`damage_id`),
  ADD KEY `instrument_id` (`instrument_id`),
  ADD KEY `recorded_by` (`recorded_by`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`department_id`);

--
-- Indexes for table `department_instrument_catalog`
--
ALTER TABLE `department_instrument_catalog`
  ADD PRIMARY KEY (`catalog_id`),
  ADD UNIQUE KEY `uq_department_instrument` (`department_id`,`instrument_name`),
  ADD KEY `idx_catalog_department_active` (`department_id`,`is_active`),
  ADD KEY `fk_catalog_created_by` (`created_by`);

--
-- Indexes for table `department_instrument_names`
--
ALTER TABLE `department_instrument_names`
  ADD PRIMARY KEY (`instrument_name_id`),
  ADD UNIQUE KEY `unique_department_instrument` (`department_id`,`instrument_name`);

--
-- Indexes for table `instruments`
--
ALTER TABLE `instruments`
  ADD PRIMARY KEY (`instrument_id`),
  ADD KEY `department_id` (`department_id`),
  ADD KEY `received_by` (`received_by`),
  ADD KEY `idx_request_batch_id` (`request_batch_id`);

--
-- Indexes for table `mobile_push_tokens`
--
ALTER TABLE `mobile_push_tokens`
  ADD PRIMARY KEY (`token_id`),
  ADD UNIQUE KEY `unique_expo_push_token` (`expo_push_token`),
  ADD KEY `idx_push_user_id` (`user_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`notification_id`),
  ADD KEY `instrument_id` (`instrument_id`),
  ADD KEY `department_id` (`department_id`),
  ADD KEY `idx_recipient_user_id` (`recipient_user_id`),
  ADD KEY `idx_request_type_id` (`request_type`,`request_id`),
  ADD KEY `idx_notification_status` (`notification_status`);

--
-- Indexes for table `phcc_centers`
--
ALTER TABLE `phcc_centers`
  ADD PRIMARY KEY (`center_id`),
  ADD UNIQUE KEY `center_name` (`center_name`);

--
-- Indexes for table `phcc_collection_records`
--
ALTER TABLE `phcc_collection_records`
  ADD PRIMARY KEY (`phcc_collection_id`),
  ADD KEY `fk_phcc_collection_request` (`request_id`),
  ADD KEY `fk_phcc_collection_handover_user` (`handed_over_by`);

--
-- Indexes for table `phcc_issue_reports`
--
ALTER TABLE `phcc_issue_reports`
  ADD PRIMARY KEY (`issue_id`),
  ADD KEY `fk_phcc_issue_request` (`request_id`),
  ADD KEY `fk_phcc_issue_user` (`recorded_by`);

--
-- Indexes for table `phcc_requests`
--
ALTER TABLE `phcc_requests`
  ADD PRIMARY KEY (`request_id`),
  ADD KEY `fk_phcc_request_center` (`center_id`),
  ADD KEY `fk_phcc_request_user` (`submitted_by`);

--
-- Indexes for table `phcc_request_items`
--
ALTER TABLE `phcc_request_items`
  ADD PRIMARY KEY (`request_item_id`),
  ADD KEY `fk_phcc_item_request` (`request_id`);

--
-- Indexes for table `phcc_status_history`
--
ALTER TABLE `phcc_status_history`
  ADD PRIMARY KEY (`history_id`),
  ADD KEY `fk_phcc_history_request` (`request_id`),
  ADD KEY `fk_phcc_history_user` (`changed_by`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`role_id`);

--
-- Indexes for table `statuses`
--
ALTER TABLE `statuses`
  ADD PRIMARY KEY (`status_id`),
  ADD KEY `instrument_id` (`instrument_id`),
  ADD KEY `updated_by` (`updated_by`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD KEY `role_id` (`role_id`),
  ADD KEY `department_id` (`department_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `collection_records`
--
ALTER TABLE `collection_records`
  MODIFY `collection_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `damage_records`
--
ALTER TABLE `damage_records`
  MODIFY `damage_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `department_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `department_instrument_catalog`
--
ALTER TABLE `department_instrument_catalog`
  MODIFY `catalog_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `department_instrument_names`
--
ALTER TABLE `department_instrument_names`
  MODIFY `instrument_name_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `instruments`
--
ALTER TABLE `instruments`
  MODIFY `instrument_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `mobile_push_tokens`
--
ALTER TABLE `mobile_push_tokens`
  MODIFY `token_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `notification_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phcc_centers`
--
ALTER TABLE `phcc_centers`
  MODIFY `center_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phcc_collection_records`
--
ALTER TABLE `phcc_collection_records`
  MODIFY `phcc_collection_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phcc_issue_reports`
--
ALTER TABLE `phcc_issue_reports`
  MODIFY `issue_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phcc_requests`
--
ALTER TABLE `phcc_requests`
  MODIFY `request_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phcc_request_items`
--
ALTER TABLE `phcc_request_items`
  MODIFY `request_item_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `phcc_status_history`
--
ALTER TABLE `phcc_status_history`
  MODIFY `history_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `role_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `statuses`
--
ALTER TABLE `statuses`
  MODIFY `status_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `collection_records`
--
ALTER TABLE `collection_records`
  ADD CONSTRAINT `collection_records_ibfk_1` FOREIGN KEY (`instrument_id`) REFERENCES `instruments` (`instrument_id`),
  ADD CONSTRAINT `collection_records_ibfk_2` FOREIGN KEY (`collected_by`) REFERENCES `users` (`user_id`),
  ADD CONSTRAINT `collection_records_ibfk_3` FOREIGN KEY (`handed_over_by`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `damage_records`
--
ALTER TABLE `damage_records`
  ADD CONSTRAINT `damage_records_ibfk_1` FOREIGN KEY (`instrument_id`) REFERENCES `instruments` (`instrument_id`),
  ADD CONSTRAINT `damage_records_ibfk_2` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `department_instrument_catalog`
--
ALTER TABLE `department_instrument_catalog`
  ADD CONSTRAINT `fk_catalog_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_catalog_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `department_instrument_names`
--
ALTER TABLE `department_instrument_names`
  ADD CONSTRAINT `department_instrument_names_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`) ON DELETE CASCADE;

--
-- Constraints for table `instruments`
--
ALTER TABLE `instruments`
  ADD CONSTRAINT `instruments_ibfk_1` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`),
  ADD CONSTRAINT `instruments_ibfk_2` FOREIGN KEY (`received_by`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `mobile_push_tokens`
--
ALTER TABLE `mobile_push_tokens`
  ADD CONSTRAINT `fk_push_token_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`instrument_id`) REFERENCES `instruments` (`instrument_id`),
  ADD CONSTRAINT `notifications_ibfk_2` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`);

--
-- Constraints for table `phcc_collection_records`
--
ALTER TABLE `phcc_collection_records`
  ADD CONSTRAINT `fk_phcc_collection_handover_user` FOREIGN KEY (`handed_over_by`) REFERENCES `users` (`user_id`),
  ADD CONSTRAINT `fk_phcc_collection_request` FOREIGN KEY (`request_id`) REFERENCES `phcc_requests` (`request_id`) ON DELETE CASCADE;

--
-- Constraints for table `phcc_issue_reports`
--
ALTER TABLE `phcc_issue_reports`
  ADD CONSTRAINT `fk_phcc_issue_request` FOREIGN KEY (`request_id`) REFERENCES `phcc_requests` (`request_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_phcc_issue_user` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `phcc_requests`
--
ALTER TABLE `phcc_requests`
  ADD CONSTRAINT `fk_phcc_request_center` FOREIGN KEY (`center_id`) REFERENCES `phcc_centers` (`center_id`),
  ADD CONSTRAINT `fk_phcc_request_user` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `phcc_request_items`
--
ALTER TABLE `phcc_request_items`
  ADD CONSTRAINT `fk_phcc_item_request` FOREIGN KEY (`request_id`) REFERENCES `phcc_requests` (`request_id`) ON DELETE CASCADE;

--
-- Constraints for table `phcc_status_history`
--
ALTER TABLE `phcc_status_history`
  ADD CONSTRAINT `fk_phcc_history_request` FOREIGN KEY (`request_id`) REFERENCES `phcc_requests` (`request_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_phcc_history_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `statuses`
--
ALTER TABLE `statuses`
  ADD CONSTRAINT `statuses_ibfk_1` FOREIGN KEY (`instrument_id`) REFERENCES `instruments` (`instrument_id`),
  ADD CONSTRAINT `statuses_ibfk_2` FOREIGN KEY (`updated_by`) REFERENCES `users` (`user_id`);

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`role_id`),
  ADD CONSTRAINT `users_ibfk_2` FOREIGN KEY (`department_id`) REFERENCES `departments` (`department_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
