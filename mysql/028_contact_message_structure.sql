-- Struktur der Kontaktnachrichten-Tabelle

CREATE TABLE `cms__contact_message`
(
  `contact_message_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `fk_module_id`       INT UNSIGNED NOT NULL,
  `input`              MEDIUMTEXT   NOT NULL,
  `email_sent`         TINYINT(1)   NOT NULL DEFAULT 0,
  `is_read`            TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

  CONSTRAINT `pk_contact_message` PRIMARY KEY (`contact_message_id`),
  CONSTRAINT `fk_contact_message_module` FOREIGN KEY (`fk_module_id`) REFERENCES `cms__module` (`module_id`)
    ON UPDATE CASCADE
    ON DELETE CASCADE,
  INDEX `ix_contact_message_created_at` (`fk_module_id`, `created_at`)
);
