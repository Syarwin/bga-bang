-- BGA's own tables, created before the game's dbmodel.sql. `player`, `global`,
-- `stats` and `gamelog` are SHOW CREATE TABLE from a Studio table (2026-11-15).
-- Studio also has `bga_globals`, `bga_user_preferences` and `replaysavepoint`;
-- only `bga_globals` is here, with the harness's own columns (Studio's are
-- not seen yet).

CREATE TABLE `player` (
  `player_no` int unsigned NOT NULL AUTO_INCREMENT,
  `player_id` int unsigned NOT NULL COMMENT 'Reference to metagame player id',
  `player_canal` varchar(32) DEFAULT NULL COMMENT 'Player comet d "secret" canal (deprecated)',
  `player_name` varchar(32) NOT NULL,
  `player_avatar` varchar(10) DEFAULT NULL COMMENT 'player avatar id (deprecated)',
  `player_color` varchar(6) NOT NULL,
  `player_score` int NOT NULL DEFAULT '0',
  `player_score_aux` int NOT NULL DEFAULT '0',
  `player_zombie` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1 = player is a zombie',
  `player_ai` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1 = player is an AI',
  `player_eliminated` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1 = player has been eliminated',
  `player_next_notif_no` int unsigned NOT NULL DEFAULT '1' COMMENT 'Next notification no to be sent to player',
  `player_enter_game` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1 = player load game view at least once',
  `player_over_time` tinyint(1) NOT NULL DEFAULT '0',
  `player_is_multiactive` tinyint(1) NOT NULL DEFAULT '0',
  `player_start_reflexion_time` datetime DEFAULT NULL COMMENT 'Time when the player reflexion time starts. NULL if its not this player turn',
  `player_remaining_reflexion_time` int DEFAULT NULL COMMENT 'Remaining reflexion time. This does not include reflexion time for current move.',
  `player_beginner` varbinary(32) DEFAULT NULL,
  `player_state` int unsigned DEFAULT NULL,
  PRIMARY KEY (`player_no`),
  UNIQUE KEY `player_id` (`player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Row 1: current state id. Row 2: active player id. Row 3: move id.
-- Option values under their option id. Studio has more rows (0, 4-9, 200+)
-- that the game never reads.
CREATE TABLE `global` (
  `global_id` int unsigned NOT NULL,
  `global_value` bigint NOT NULL,
  PRIMARY KEY (`global_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `stats` (
  `stats_id` int unsigned NOT NULL AUTO_INCREMENT,
  `stats_type` smallint unsigned NOT NULL,
  `stats_player_id` int unsigned DEFAULT NULL COMMENT 'if NULL: stat global to table',
  `stats_value` float NOT NULL,
  PRIMARY KEY (`stats_id`),
  UNIQUE KEY `stats_table_id` (`stats_type`,`stats_player_id`),
  KEY `stats_player_id` (`stats_player_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `gamelog` (
  `gamelog_packet_id` int unsigned NOT NULL AUTO_INCREMENT,
  `gamelog_move_id` int unsigned DEFAULT NULL,
  `gamelog_private` tinyint(1) NOT NULL,
  `gamelog_time` datetime NOT NULL,
  `gamelog_player` int unsigned DEFAULT NULL COMMENT 'null if main channel',
  `gamelog_current_player` int unsigned DEFAULT NULL COMMENT 'player that sent the request that leads to this notif',
  `gamelog_notification` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  PRIMARY KEY (`gamelog_packet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- The harness's own: every packet as it was sent, with its `gamelog` packet id. BGA pushes a packet to
-- the clients when it is sent, and a game may delete it from `gamelog` afterwards (an undo does: the
-- "restart turn" packets); the local client, which has no push, reads what was sent from here.
CREATE TABLE `harness_sent` (
  `gamelog_packet_id` int unsigned NOT NULL,
  `gamelog_move_id` int unsigned DEFAULT NULL,
  `gamelog_private` tinyint(1) NOT NULL,
  `gamelog_time` datetime NOT NULL,
  `gamelog_player` int unsigned DEFAULT NULL,
  `gamelog_notification` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
  PRIMARY KEY (`gamelog_packet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE `bga_globals` (
  `name` varchar(100) NOT NULL,
  `value` mediumtext NOT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
