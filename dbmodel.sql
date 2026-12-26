CREATE TABLE IF NOT EXISTS `log` (
  `log_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `turn` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `card_id` int(11),
  `action` varchar(16) NOT NULL,
  `action_arg` json,
  PRIMARY KEY (`log_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=1;

ALTER TABLE `player` ADD `player_unconscious` TINYINT NOT NULL DEFAULT 0;
ALTER TABLE `player` ADD `player_role` INT(1) UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE `player` ADD `player_character` INT(1) UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE `player` ADD `player_alt_character` INT(1) NOT NULL DEFAULT 0;
ALTER TABLE `player` ADD `player_character_chosen` TINYINT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE `player` ADD `player_bullets` INT(1) UNSIGNED NULL;
ALTER TABLE `player` ADD `player_activate` TINYINT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE `player` ADD `player_hp` TINYINT;
ALTER TABLE `player` ADD `player_autopick_general_store` TINYINT NOT NULL DEFAULT 0;
ALTER TABLE `player` ADD `player_agreed_to_disclaimer` TINYINT NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS `card` (
  `card_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `card_location` varchar(32) NOT NULL,
  `card_state` int(10),
  `type` int(10),
  `value` varchar(2) NOT NULL,
  `color` varchar(2) NOT NULL,
  PRIMARY KEY (`card_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `rules` (
    `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
    `player_id` int(11) NOT NULL,
    `phase_one_amount_to_draw_beginning` int(1) NOT NULL,
    `phase_one_player_ability_draw` int(1) NOT NULL,
    `phase_one_event_draw` int(1) NOT NULL,
    `phase_one_amount_to_draw_end` int(1) NOT NULL,
    `ability_available` int(1) NOT NULL,
    `beer_availability` int(1) NOT NULL,
    `bangs_amount_left` int(1) NOT NULL,
    PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `events` (
    `card_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
    `card_location` varchar(32) NOT NULL,
    `card_state` int(10),
    `type` int(10),
    PRIMARY KEY (`card_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `global_variables` (
  `name` varchar(255) NOT NULL,
  `value` json,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

CREATE TABLE IF NOT EXISTS `bang_snapshot` (
  `snapshot_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `data` mediumtext NOT NULL,
  PRIMARY KEY (`snapshot_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
