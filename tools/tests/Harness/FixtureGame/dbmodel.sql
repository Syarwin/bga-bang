-- The fixture game keeps everything in BGA's own tables; one table of its own
-- proves dbmodel.sql runs.
CREATE TABLE IF NOT EXISTS `fixture_marker` (
  `id` int(10) unsigned NOT NULL,
  `label` varchar(32) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
