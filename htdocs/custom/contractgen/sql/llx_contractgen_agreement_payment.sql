CREATE TABLE IF NOT EXISTS llx_contractgen_agreement_payment (
 rowid integer AUTO_INCREMENT PRIMARY KEY,
 fk_agreement integer NOT NULL,
 label varchar(128) NOT NULL,
 amount_ht double(24,8) NOT NULL DEFAULT 0,
 due_text varchar(255),
 condition_text varchar(255),
 fk_completioncertificate integer,
 rang integer NOT NULL DEFAULT 0,
 INDEX idx_contractgen_payment_agreement (fk_agreement),
 INDEX idx_contractgen_payment_certificate (fk_completioncertificate)
) ENGINE=innodb;
