CREATE TABLE IF NOT EXISTS llx_contractgen_agreement_doc (
 rowid integer AUTO_INCREMENT PRIMARY KEY,
 fk_agreement integer NOT NULL,
 version integer NOT NULL,
 template varchar(255),
 filename_pdf varchar(255),
 filename_odt varchar(255),
 paperless_task varchar(64),
 paperless_document integer,
 paperless_error varchar(255),
 fk_link integer,
 fk_user_author integer,
 datec datetime NOT NULL,
 UNIQUE KEY uk_contractgen_doc_version (fk_agreement, version),
 INDEX idx_contractgen_doc_agreement (fk_agreement)
) ENGINE=innodb;
