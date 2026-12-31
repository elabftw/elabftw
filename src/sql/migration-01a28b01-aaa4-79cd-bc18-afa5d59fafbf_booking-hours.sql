-- migration 01a28b01-aaa4-79cd-bc18-afa5d59fafbf

-- time slots during which a resource can be booked: a resource without any slot has no restriction. See Check::bookingHours()
CREATE TABLE IF NOT EXISTS `items_booking_hours` (
  `entity_id` INT UNSIGNED NOT NULL,
  -- ISO weekday, from 1 (Monday) to 7 (Sunday), see the Weekday enum
  `weekday` TINYINT UNSIGNED NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  PRIMARY KEY (`entity_id`, `weekday`, `start_time`),
  CONSTRAINT `fk_items_booking_hours_item` FOREIGN KEY (`entity_id`) REFERENCES `items` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_items_booking_hours_weekday` CHECK (`weekday` BETWEEN 1 AND 7),
  CONSTRAINT `chk_items_booking_hours_end_after_start` CHECK (`end_time` > `start_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_0900_ai_ci;
