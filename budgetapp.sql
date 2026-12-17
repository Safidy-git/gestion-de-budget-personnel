-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Hôte : localhost:3306
-- Généré le : mer. 16 déc. 2026 à 18:07
-- Version du serveur : 8.0.30
-- Version de PHP : 8.2.9

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de données : `budgetapp`
--

-- --------------------------------------------------------

--
-- Structure de la table `accounts`
--

CREATE TABLE `accounts` (
  `id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_type` enum('cash','bank','mobile_money','savings','investment','other') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'cash',
  `initial_balance` decimal(15,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'MGA',
  `description` text COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `accounts`
--

INSERT INTO `accounts` (`id`, `user_id`, `name`, `account_type`, `initial_balance`, `currency`, `description`, `is_active`, `created_at`, `updated_at`) VALUES
(2, 12, 'safidy', 'bank', 120000.00, 'MGA', 'portefeuille quotidien', 0, '2026-10-14 11:04:37', '2026-10-27 16:24:20'),
(3, 12, 'vary', 'mobile_money', 50000.00, 'MGA', 'portefeuille quotidien', 0, '2026-10-14 11:05:01', '2026-10-27 16:24:14'),
(4, 12, 'Entreprise', 'bank', 400.00, 'MGA', 'portefeuille quotidien', 0, '2026-10-14 11:26:10', '2026-10-27 16:24:24'),
(5, 12, 'Society', 'bank', 800000.00, 'MGA', 'portefeuille mensuelle', 0, '2026-10-15 05:14:24', '2026-10-27 16:24:28'),
(6, 12, 'Entreprise meilleur taux', 'bank', 1000000.00, 'MGA', 'Reception de mon salaire via compte bancaire', 1, '2026-10-27 16:28:37', '2026-10-27 16:28:37'),
(7, 12, 'Achat de mn pc', 'savings', 0.00, 'MGA', 'epargne', 1, '2026-11-21 04:57:10', '2026-11-21 04:57:10');

-- --------------------------------------------------------

--
-- Structure de la table `budgets`
--

CREATE TABLE `budgets` (
  `id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED NOT NULL,
  `category_id` int UNSIGNED DEFAULT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `alert_threshold` tinyint UNSIGNED NOT NULL DEFAULT '80',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `budgets`
--

INSERT INTO `budgets` (`id`, `user_id`, `category_id`, `name`, `amount`, `start_date`, `end_date`, `alert_threshold`, `notes`, `created_at`, `updated_at`) VALUES
(2, 12, NULL, '373', 70.00, '2025-12-23', '2025-12-29', 53, '234', '2026-10-14 12:10:37', '2026-10-14 12:10:37'),
(7, 12, NULL, 'fourniture des enfants', 50000.00, '2026-10-14', '2026-10-20', 80, NULL, '2026-10-14 12:46:31', '2026-10-14 12:46:31'),
(8, 12, NULL, 'provision du mois', 5000.00, '2026-10-14', '2026-10-20', 80, NULL, '2026-10-14 12:57:16', '2026-10-14 12:57:16'),
(9, 12, NULL, '196', 49.00, '2026-04-26', '2026-05-02', 23, '129', '2026-10-14 12:59:25', '2026-10-14 12:59:25');

-- --------------------------------------------------------

--
-- Structure de la table `calendar_events`
--

CREATE TABLE `calendar_events` (
  `id` int UNSIGNED NOT NULL,
  `user_id` int NOT NULL,
  `title` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `event_type` enum('revenu','depense','paiement','rappel') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'rappel',
  `event_date` date NOT NULL,
  `amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `status` enum('prevu','termine') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'prevu',
  `note` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `calendar_events`
--

INSERT INTO `calendar_events` (`id`, `user_id`, `title`, `event_type`, `event_date`, `amount`, `status`, `note`, `created_at`, `updated_at`) VALUES
(4, 12, 'fdsfsda', 'depense', '2026-10-18', 1000.00, 'prevu', 'fad', '2026-10-17 06:35:12', '2026-10-17 06:35:12'),
(6, 12, 'anniversaire', 'depense', '2026-10-19', 534.00, 'prevu', 'das', '2026-10-17 06:40:01', '2026-10-17 06:40:01'),
(7, 12, 'asdf', 'depense', '2026-10-18', 0.00, 'prevu', NULL, '2026-10-17 06:40:26', '2026-10-17 06:40:26');

-- --------------------------------------------------------

--
-- Structure de la table `categories`
--

CREATE TABLE `categories` (
  `id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `category_type` enum('income','expense') COLLATE utf8mb4_unicode_ci NOT NULL,
  `icon` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `color` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT '#6c757d',
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `categories`
--

INSERT INTO `categories` (`id`, `user_id`, `name`, `description`, `category_type`, `icon`, `color`, `is_default`, `created_at`, `updated_at`) VALUES
(10, 12, 'Salaire entree', NULL, 'income', 'fa-tag', '#b48050', 0, '2026-10-27 16:27:35', '2026-10-27 16:29:56'),
(11, 12, 'Salaire sortie', NULL, 'expense', 'fa-tag', '#635bdb', 0, '2026-10-27 16:30:15', '2026-10-27 16:30:15'),
(12, 12, 'Shopping', NULL, 'expense', 'fa-gamepad', '#635bdb', 0, '2026-11-21 04:54:29', '2026-11-21 04:54:29');

-- --------------------------------------------------------

--
-- Structure de la table `debts`
--

CREATE TABLE `debts` (
  `id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED NOT NULL,
  `account_id` int UNSIGNED DEFAULT NULL,
  `debt_type` enum('borrowed','lent') COLLATE utf8mb4_unicode_ci NOT NULL,
  `person_name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `total_amount` decimal(15,2) NOT NULL,
  `due_date` date DEFAULT NULL,
  `status` enum('active','paid','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `debt_payments`
--

CREATE TABLE `debt_payments` (
  `id` int UNSIGNED NOT NULL,
  `debt_id` int UNSIGNED NOT NULL,
  `transaction_id` int UNSIGNED DEFAULT NULL,
  `amount` decimal(15,2) NOT NULL,
  `payment_date` date NOT NULL,
  `note` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `dettes`
--

CREATE TABLE `dettes` (
  `id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED NOT NULL,
  `nom` varchar(190) COLLATE utf8mb4_unicode_ci NOT NULL,
  `personne` varchar(190) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('dette','credit') COLLATE utf8mb4_unicode_ci NOT NULL,
  `montant_initial` decimal(15,2) NOT NULL,
  `date_echeance` date NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `dettes`
--

INSERT INTO `dettes` (`id`, `user_id`, `nom`, `personne`, `type`, `montant_initial`, `date_echeance`, `description`, `created_at`, `updated_at`) VALUES
(1, 12, 'Dettes', 'jean', 'dette', 100000.00, '2026-10-15', 'asdfasdfasdf', '2026-10-15 06:00:29', '2026-10-15 06:00:29'),
(2, 12, 'Application', 'jean', 'dette', 100000.00, '2026-10-15', NULL, '2026-10-15 06:02:01', '2026-10-15 06:02:01'),
(3, 12, 'test', 'jean', 'dette', 1000.00, '2026-10-17', 'asdffasdsadffdsa', '2026-10-17 05:46:55', '2026-10-17 05:46:55');

-- --------------------------------------------------------

--
-- Structure de la table `dette_paiements`
--

CREATE TABLE `dette_paiements` (
  `id` int UNSIGNED NOT NULL,
  `dette_id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED NOT NULL,
  `compte_id` int UNSIGNED NOT NULL,
  `transaction_id` int UNSIGNED DEFAULT NULL,
  `montant` decimal(15,2) NOT NULL,
  `date_paiement` date NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `dette_paiements`
--

INSERT INTO `dette_paiements` (`id`, `dette_id`, `user_id`, `compte_id`, `transaction_id`, `montant`, `date_paiement`, `created_at`) VALUES
(1, 2, 12, 4, 20, 70000.00, '2026-10-15', '2026-10-15 06:02:30'),
(2, 3, 12, 4, 23, 1000.00, '2026-10-17', '2026-10-17 05:47:16');

-- --------------------------------------------------------

--
-- Structure de la table `financial_events`
--

CREATE TABLE `financial_events` (
  `id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED NOT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `event_type` enum('bill','income','expense','reminder','other') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'reminder',
  `event_date` datetime NOT NULL,
  `amount` decimal(15,2) DEFAULT NULL,
  `is_completed` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `notifications`
--

CREATE TABLE `notifications` (
  `id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED NOT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `notification_type` enum('info','success','warning','danger') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'info',
  `related_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `related_id` int UNSIGNED DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `read_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `objectives`
--

CREATE TABLE `objectives` (
  `id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `category` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `target_amount` decimal(15,2) NOT NULL,
  `current_amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `target_date` date DEFAULT NULL,
  `status` enum('active','completed','paused','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `objectives`
--

INSERT INTO `objectives` (`id`, `user_id`, `name`, `description`, `category`, `target_amount`, `current_amount`, `target_date`, `status`, `created_at`, `updated_at`) VALUES
(3, 12, 'acheter un ordinateur', NULL, 'Informatique', 4000000.00, 10000.00, '2027-10-22', 'active', '2026-11-21 04:56:00', '2026-11-21 04:57:31');

-- --------------------------------------------------------

--
-- Structure de la table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED NOT NULL,
  `token_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `password_resets`
--

INSERT INTO `password_resets` (`id`, `user_id`, `token_hash`, `expires_at`, `used_at`, `created_at`) VALUES
(12, 12, 'ef89d5822c2830648a19eee687f48c534271d8bfd1a9da4b2e269f0a30cf0468', '2026-10-13 19:50:41', '2026-10-13 18:51:05', '2026-10-13 15:50:41'),
(13, 13, 'a10d85cf12a9efe5bbc69332f7e8ea8546a1e9e8b86bb5831029c813c781607d', '2026-11-05 11:19:11', NULL, '2026-11-05 07:19:11');

-- --------------------------------------------------------

--
-- Structure de la table `recurrences`
--

CREATE TABLE `recurrences` (
  `id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED NOT NULL,
  `account_id` int UNSIGNED NOT NULL,
  `category_id` int UNSIGNED DEFAULT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `transaction_type` enum('income','expense') COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `frequency` enum('daily','weekly','monthly','yearly') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'monthly',
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `next_run_date` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `recurrences`
--

INSERT INTO `recurrences` (`id`, `user_id`, `account_id`, `category_id`, `title`, `transaction_type`, `amount`, `frequency`, `start_date`, `end_date`, `next_run_date`, `is_active`, `created_at`, `updated_at`) VALUES
(2, 12, 6, 11, 'loyer mensuelle', 'expense', 10000.00, 'weekly', '2026-10-27', NULL, '2026-11-27', 1, '2026-10-27 16:34:05', '2026-10-27 16:34:05');

-- --------------------------------------------------------

--
-- Structure de la table `transactions`
--

CREATE TABLE `transactions` (
  `id` int UNSIGNED NOT NULL,
  `user_id` int UNSIGNED NOT NULL,
  `account_id` int UNSIGNED NOT NULL,
  `destination_account_id` int UNSIGNED DEFAULT NULL,
  `category_id` int UNSIGNED DEFAULT NULL,
  `recurrence_id` int UNSIGNED DEFAULT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `transaction_type` enum('income','expense','transfer') COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `transaction_date` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `description` text COLLATE utf8mb4_unicode_ci,
  `reference_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `transactions`
--

INSERT INTO `transactions` (`id`, `user_id`, `account_id`, `destination_account_id`, `category_id`, `recurrence_id`, `title`, `transaction_type`, `amount`, `transaction_date`, `description`, `reference_number`, `created_at`, `updated_at`) VALUES
(18, 12, 2, 3, NULL, NULL, 'Épargne - acheter un ordinateur', 'transfer', 1000.00, '2026-10-15 00:00:00', 'Épargne affectée à l’objectif : acheter un ordinateur', NULL, '2026-10-15 05:45:18', '2026-10-15 05:45:18'),
(19, 12, 2, 5, NULL, NULL, 'Épargne - banane', 'transfer', 200.00, '2026-10-15 00:00:00', 'Épargne affectée à l’objectif : banane', NULL, '2026-10-15 05:46:19', '2026-10-15 05:46:19'),
(24, 12, 6, NULL, 11, NULL, 'Achat d\'un ordinateur portable HP', 'expense', 900000.00, '2026-10-27 12:00:00', NULL, NULL, '2026-10-27 16:30:55', '2026-10-27 16:30:55'),
(25, 12, 6, NULL, 11, NULL, 'asdfg', 'expense', 10000.00, '2026-11-27 12:00:00', NULL, NULL, '2026-10-27 16:36:15', '2026-10-27 16:36:15'),
(26, 12, 6, 7, NULL, NULL, 'Épargne - acheter un ordinateur', 'transfer', 10000.00, '2026-11-21 00:00:00', 'Épargne affectée à l’objectif : acheter un ordinateur', NULL, '2026-11-21 04:57:31', '2026-11-21 04:57:31'),
(27, 12, 6, NULL, 10, NULL, 'salaire du mois', 'income', 200000.00, '2026-11-21 12:00:00', NULL, NULL, '2026-11-21 05:01:32', '2026-11-21 05:01:32');

-- --------------------------------------------------------

--
-- Structure de la table `users`
--

CREATE TABLE `users` (
  `id` int UNSIGNED NOT NULL,
  `nom` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `prenom` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(190) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pdp` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT 'default.png',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `users`
--

INSERT INTO `users` (`id`, `nom`, `prenom`, `email`, `password`, `pdp`, `created_at`, `updated_at`) VALUES
(12, 'andria', 'safidy', 'rakotozafysafidy24@gmail.com', '$2y$10$Jvg3cpqZlTypr2.JxdK06e3Ac/YCsw1kvyfOXC8SNnSsLKgTwITK6', 'default.png', '2026-10-13 15:36:55', '2026-10-17 06:46:02'),
(13, 'poundy', 'Ando', 'rajoelinaando73@gmail.com', '$2y$10$J2gUFOAmYi/9sQgGq0Hoz.hMWs/uKMXf6L79XdZFtDAJeTc5LIUV2', 'default.png', '2026-11-05 07:18:06', '2026-11-05 07:18:06');

-- --------------------------------------------------------

--
-- Structure de la table `user_alerts`
--

CREATE TABLE `user_alerts` (
  `id` int UNSIGNED NOT NULL,
  `user_id` int NOT NULL,
  `source_event_id` int UNSIGNED DEFAULT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('paiement','dette','budget','revenu','solde','rappel') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'rappel',
  `priority` enum('urgente','haute','normale','basse') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normale',
  `alert_date` date NOT NULL,
  `alert_time` time NOT NULL DEFAULT '09:00:00',
  `amount` decimal(15,2) NOT NULL DEFAULT '0.00',
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `user_alerts`
--

INSERT INTO `user_alerts` (`id`, `user_id`, `source_event_id`, `title`, `description`, `type`, `priority`, `alert_date`, `alert_time`, `amount`, `is_read`, `created_at`, `updated_at`) VALUES
(6, 12, 4, 'fdsfsda', 'Une dépense est prévue. Vérifie que ton budget est suffisant.', 'budget', 'urgente', '2026-10-18', '09:00:00', 1000.00, 1, '2026-10-17 06:35:20', '2026-10-17 06:39:17'),
(10, 12, 6, 'anniversaire', 'Une dépense est prévue. Vérifie que ton budget est suffisant.', 'budget', 'haute', '2026-10-19', '09:00:00', 534.00, 1, '2026-10-17 06:40:10', '2026-10-17 06:40:42'),
(12, 12, 7, 'asdf', 'Une dépense est prévue. Vérifie que ton budget est suffisant.', 'budget', 'urgente', '2026-10-18', '09:00:00', 0.00, 1, '2026-10-17 06:40:30', '2026-10-17 06:40:42');

-- --------------------------------------------------------

--
-- Structure de la table `user_settings`
--

CREATE TABLE `user_settings` (
  `user_id` int UNSIGNED NOT NULL,
  `currency` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'MGA',
  `timezone` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Indian/Antananarivo',
  `theme` enum('light','dark','system') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'light',
  `language` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'fr',
  `date_format` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'd/m/Y',
  `week_starts_on` tinyint UNSIGNED NOT NULL DEFAULT '1',
  `email_notifications` tinyint(1) NOT NULL DEFAULT '1',
  `budget_alerts` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Déchargement des données de la table `user_settings`
--

INSERT INTO `user_settings` (`user_id`, `currency`, `timezone`, `theme`, `language`, `date_format`, `week_starts_on`, `email_notifications`, `budget_alerts`, `created_at`, `updated_at`) VALUES
(12, 'MGA', 'Indian/Antananarivo', 'light', 'fr', 'd/m/Y', 1, 1, 1, '2026-10-17 06:45:41', '2026-11-26 07:53:08');

--
-- Index pour les tables déchargées
--

--
-- Index pour la table `accounts`
--
ALTER TABLE `accounts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_accounts_user` (`user_id`);

--
-- Index pour la table `budgets`
--
ALTER TABLE `budgets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_budgets_user` (`user_id`),
  ADD KEY `fk_budgets_category` (`category_id`);

--
-- Index pour la table `calendar_events`
--
ALTER TABLE `calendar_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_calendar_user_date` (`user_id`,`event_date`);

--
-- Index pour la table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_user_category` (`user_id`,`name`,`category_type`);

--
-- Index pour la table `debts`
--
ALTER TABLE `debts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_debts_user` (`user_id`),
  ADD KEY `fk_debts_account` (`account_id`);

--
-- Index pour la table `debt_payments`
--
ALTER TABLE `debt_payments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_debt_payments_debt` (`debt_id`),
  ADD KEY `fk_debt_payments_transaction` (`transaction_id`);

--
-- Index pour la table `dettes`
--
ALTER TABLE `dettes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_dettes_user` (`user_id`),
  ADD KEY `idx_dettes_echeance` (`date_echeance`);

--
-- Index pour la table `dette_paiements`
--
ALTER TABLE `dette_paiements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_paiements_dette` (`dette_id`),
  ADD KEY `idx_paiements_user` (`user_id`);

--
-- Index pour la table `financial_events`
--
ALTER TABLE `financial_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_financial_events_user` (`user_id`);

--
-- Index pour la table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_notifications_user` (`user_id`);

--
-- Index pour la table `objectives`
--
ALTER TABLE `objectives`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_objectives_user` (`user_id`);

--
-- Index pour la table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token_hash` (`token_hash`),
  ADD KEY `fk_password_resets_user` (`user_id`);

--
-- Index pour la table `recurrences`
--
ALTER TABLE `recurrences`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_recurrences_user` (`user_id`),
  ADD KEY `fk_recurrences_account` (`account_id`),
  ADD KEY `fk_recurrences_category` (`category_id`);

--
-- Index pour la table `transactions`
--
ALTER TABLE `transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_transactions_user` (`user_id`),
  ADD KEY `fk_transactions_account` (`account_id`),
  ADD KEY `fk_transactions_destination` (`destination_account_id`),
  ADD KEY `fk_transactions_category` (`category_id`),
  ADD KEY `fk_transactions_recurrence` (`recurrence_id`);

--
-- Index pour la table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Index pour la table `user_alerts`
--
ALTER TABLE `user_alerts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_user_event` (`user_id`,`source_event_id`),
  ADD KEY `idx_user_alerts` (`user_id`,`alert_date`,`is_read`);

--
-- Index pour la table `user_settings`
--
ALTER TABLE `user_settings`
  ADD PRIMARY KEY (`user_id`);

--
-- AUTO_INCREMENT pour les tables déchargées
--

--
-- AUTO_INCREMENT pour la table `accounts`
--
ALTER TABLE `accounts`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT pour la table `budgets`
--
ALTER TABLE `budgets`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT pour la table `calendar_events`
--
ALTER TABLE `calendar_events`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT pour la table `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT pour la table `debts`
--
ALTER TABLE `debts`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `debt_payments`
--
ALTER TABLE `debt_payments`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `dettes`
--
ALTER TABLE `dettes`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT pour la table `dette_paiements`
--
ALTER TABLE `dette_paiements`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `financial_events`
--
ALTER TABLE `financial_events`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `objectives`
--
ALTER TABLE `objectives`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT pour la table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT pour la table `recurrences`
--
ALTER TABLE `recurrences`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT pour la table `transactions`
--
ALTER TABLE `transactions`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=28;

--
-- AUTO_INCREMENT pour la table `users`
--
ALTER TABLE `users`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT pour la table `user_alerts`
--
ALTER TABLE `user_alerts`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=29;

--
-- Contraintes pour les tables déchargées
--

--
-- Contraintes pour la table `accounts`
--
ALTER TABLE `accounts`
  ADD CONSTRAINT `fk_accounts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `budgets`
--
ALTER TABLE `budgets`
  ADD CONSTRAINT `fk_budgets_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_budgets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `categories`
--
ALTER TABLE `categories`
  ADD CONSTRAINT `fk_categories_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `debts`
--
ALTER TABLE `debts`
  ADD CONSTRAINT `fk_debts_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_debts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `debt_payments`
--
ALTER TABLE `debt_payments`
  ADD CONSTRAINT `fk_debt_payments_debt` FOREIGN KEY (`debt_id`) REFERENCES `debts` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_debt_payments_transaction` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE SET NULL;

--
-- Contraintes pour la table `dette_paiements`
--
ALTER TABLE `dette_paiements`
  ADD CONSTRAINT `fk_paiements_dette` FOREIGN KEY (`dette_id`) REFERENCES `dettes` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `financial_events`
--
ALTER TABLE `financial_events`
  ADD CONSTRAINT `fk_financial_events_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `objectives`
--
ALTER TABLE `objectives`
  ADD CONSTRAINT `fk_objectives_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `password_resets`
--
ALTER TABLE `password_resets`
  ADD CONSTRAINT `fk_password_resets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `recurrences`
--
ALTER TABLE `recurrences`
  ADD CONSTRAINT `fk_recurrences_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_recurrences_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_recurrences_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `transactions`
--
ALTER TABLE `transactions`
  ADD CONSTRAINT `fk_transactions_account` FOREIGN KEY (`account_id`) REFERENCES `accounts` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_transactions_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_transactions_destination` FOREIGN KEY (`destination_account_id`) REFERENCES `accounts` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_transactions_recurrence` FOREIGN KEY (`recurrence_id`) REFERENCES `recurrences` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_transactions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `user_settings`
--
ALTER TABLE `user_settings`
  ADD CONSTRAINT `fk_user_settings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
