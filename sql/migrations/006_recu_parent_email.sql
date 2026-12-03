-- 006 : reçu de paiement partageable (jeton public par paiement) + e-mail du parent
ALTER TABLE payments ADD COLUMN receipt_token CHAR(24) NULL;
ALTER TABLE payments ADD UNIQUE KEY uq_receipt_token (receipt_token);
ALTER TABLE parents ADD COLUMN email VARCHAR(150) NULL;
